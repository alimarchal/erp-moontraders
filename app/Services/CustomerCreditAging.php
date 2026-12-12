<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ages what a customer account still owes, the way receivables are aged:
 * recoveries settle the oldest credit sales first, so the balance left is made
 * of the newest credit sales, and each part is aged by its own sale date.
 *
 * A customer who cleared everything in June and took Rs 253,600 of new credit
 * on 30 September is therefore 2 days old, not "123 days since last payment".
 */
class CustomerCreditAging
{
    /** @var array<int, string> */
    public const LABELS = ['0-30 days', '31-60 days', '61-90 days', 'Over 90 days'];

    public static function bucketFor(int $days): int
    {
        return match (true) {
            $days <= 30 => 0,
            $days <= 60 => 1,
            $days <= 90 => 2,
            default => 3,
        };
    }

    /**
     * Adds to every account row (needs `account_id` and `balance`):
     *  - buckets: amount owed in each age band [0-30, 31-60, 61-90, 90+]
     *  - oldest_unpaid: date of the oldest credit sale not yet paid off
     *  - days / bucket: age of that oldest unpaid sale (the account's worst band)
     *
     * @param  Collection<int, object>  $accounts
     * @return Collection<int, object>
     */
    public function age(Collection $accounts, ?string $asOfDate = null): Collection
    {
        $asOf = Carbon::parse($asOfDate ?? now()->toDateString())->startOfDay();
        $owing = $accounts->filter(fn ($row) => (float) $row->balance > 0);
        $sales = $this->creditSales($owing->pluck('account_id')->all(), $asOf->toDateString());

        return $accounts->map(function ($row) use ($sales, $asOf) {
            $row->buckets = [0.0, 0.0, 0.0, 0.0];
            $row->oldest_unpaid = null;
            $row->days = 0;
            $row->bucket = 0;

            $left = round((float) $row->balance, 2);
            if ($left <= 0) {
                return $row;
            }

            // Newest sales first: they are what the balance is still made of.
            foreach ($sales->get($row->account_id, collect()) as $sale) {
                if ($left <= 0.004) {
                    break;
                }
                $part = min((float) $sale->debit, $left);
                $left = round($left - $part, 2);
                $days = (int) abs(Carbon::parse($sale->transaction_date)->startOfDay()->diffInDays($asOf));
                $row->buckets[self::bucketFor($days)] += $part;
                $row->oldest_unpaid = $sale->transaction_date;
                $row->days = $days;
            }

            // Balance not explained by any credit sale on record (should not happen): count it as oldest.
            if ($left > 0.004) {
                $row->buckets[3] += $left;
                $row->days = max($row->days, 91);
            }

            $row->buckets = array_map(fn ($amount) => round($amount, 2), $row->buckets);
            $row->bucket = self::bucketFor($row->days);

            return $row;
        });
    }

    /**
     * The credit sales each account's balance is still made of, newest first, keyed by account.
     *
     * @param  array<int, int>  $accountIds
     * @return Collection<int, Collection<int, object>>
     */
    private function creditSales(array $accountIds, string $asOfDate): Collection
    {
        $received = $this->accountsWithTransfersIn($accountIds, $asOfDate);

        $sales = collect(array_diff($accountIds, $received))
            ->chunk(1000)
            ->flatMap(fn (Collection $ids) => $this->unpaidSalesQuery($ids->values()->all(), $asOfDate)->get())
            ->groupBy('customer_employee_account_id');

        foreach ($this->unpaidPiecesFor($received, $asOfDate) as $accountId => $pieces) {
            $sales->put($accountId, collect($pieces)->map(fn (array $piece) => (object) [
                'customer_employee_account_id' => $accountId,
                'transaction_date' => $piece['date'],
                'debit' => $piece['amount'],
            ]));
        }

        return $sales;
    }

    /**
     * The unpaid debt an account's balance is made of, newest first, each part with the date of the
     * sale it comes from. A balance received by transfer counts with the dates of the sales it was moved
     * from, so the oldest part is paid first wherever it now sits.
     *
     * @return array<int, array{date: string, amount: float}>
     */
    public function unpaidPieces(int $accountId, ?string $asOfDate = null): array
    {
        return $this->unpaidPiecesFor([$accountId], $asOfDate ?? now()->toDateString())[$accountId] ?? [];
    }

    /**
     * Accounts that have received a balance by transfer: their debt is aged from the moved sale dates.
     *
     * @param  array<int, int>  $accountIds
     * @return array<int, int>
     */
    private function accountsWithTransfersIn(array $accountIds, string $asOfDate): array
    {
        return collect($accountIds)->chunk(1000)->flatMap(fn (Collection $ids) => DB::table('customer_employee_account_transactions')
            ->whereIn('customer_employee_account_id', $ids->values()->all())
            ->where('transaction_type', 'balance_transfer')
            ->where('debit', '>', 0)
            ->whereNull('deleted_at')
            ->where('transaction_date', '<=', $asOfDate)
            ->distinct()
            ->pluck('customer_employee_account_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * The whole ledger of these (few) accounts, read in PHP: each sale, each transferred-in part at its own
     * sale date, filled newest first until the balance is covered.
     *
     * @param  array<int, int>  $accountIds
     * @return array<int, array<int, array{date: string, amount: float}>>
     */
    private function unpaidPiecesFor(array $accountIds, string $asOfDate): array
    {
        if ($accountIds === []) {
            return [];
        }

        $rows = DB::table('customer_employee_account_transactions')
            ->whereIn('customer_employee_account_id', $accountIds)
            ->whereNull('deleted_at')
            ->where('transaction_date', '<=', $asOfDate)
            ->orderBy('id')
            ->get(['id', 'customer_employee_account_id', 'transaction_date', 'transaction_type', 'debit', 'credit', 'reverses_transaction_id']);

        $reversed = $rows->whereNotNull('reverses_transaction_id')->pluck('reverses_transaction_id')->map(fn ($id) => (int) $id)->flip();
        $parts = DB::table('customer_balance_transfers')
            ->whereIn('in_transaction_id', $rows->where('transaction_type', 'balance_transfer')->pluck('id')->all())
            ->pluck('aging_parts', 'in_transaction_id');

        $result = [];

        foreach ($rows->groupBy('customer_employee_account_id') as $accountId => $ledger) {
            $left = round((float) $ledger->sum(fn ($row) => (float) $row->debit - (float) $row->credit), 2);
            $pieces = [];

            foreach ($ledger as $row) {
                if ((float) $row->debit <= 0 || $row->reverses_transaction_id !== null || $reversed->has((int) $row->id)) {
                    continue;
                }

                $moved = $row->transaction_type === 'balance_transfer' && isset($parts[$row->id]) ? json_decode((string) $parts[$row->id], true) : null;

                foreach ($moved ?: [['date' => substr((string) $row->transaction_date, 0, 10), 'amount' => (float) $row->debit]] as $part) {
                    $pieces[] = ['date' => $part['date'], 'amount' => (float) $part['amount'], 'id' => (int) $row->id];
                }
            }

            usort($pieces, fn (array $a, array $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);

            $unpaid = [];
            foreach ($pieces as $piece) {
                if ($left <= 0.004) {
                    break;
                }
                $amount = round(min($piece['amount'], $left), 2);
                $left = round($left - $amount, 2);
                $unpaid[] = ['date' => $piece['date'], 'amount' => $amount];
            }

            $result[(int) $accountId] = $unpaid;
        }

        return $result;
    }

    /**
     * Only the newest sales are fetched: a running total of sales from the newest back
     * stops once it covers the account's balance, so older history never leaves the
     * database however long the ledger grows.
     *
     * A settlement revert offsets each ledger row with a reversal linked through
     * `reverses_transaction_id`. Both rows of a pair are left out: together they add
     * nothing to the balance, and keeping either would misplace it -- a reversed
     * recovery would look like fresh credit, and a reversed sale would stay "unpaid"
     * while its reversal paid off some other, older sale.
     *
     * @param  array<int, int>  $accountIds
     */
    private function unpaidSalesQuery(array $accountIds, string $asOfDate): Builder
    {
        $isSale = 't.debit > 0 AND t.reverses_transaction_id IS NULL AND NOT EXISTS (
            SELECT 1 FROM customer_employee_account_transactions r
            WHERE r.reverses_transaction_id = t.id AND r.deleted_at IS NULL AND r.transaction_date <= ?)';

        $ledger = DB::table('customer_employee_account_transactions as t')
            ->whereIn('t.customer_employee_account_id', $accountIds)
            ->whereNull('t.deleted_at')
            ->where('t.transaction_date', '<=', $asOfDate)
            ->select('t.id', 't.customer_employee_account_id', 't.transaction_date', 't.debit')
            ->selectRaw("CASE WHEN {$isSale} THEN 1 ELSE 0 END AS is_sale", [$asOfDate])
            ->selectRaw('SUM(t.debit - t.credit) OVER (PARTITION BY t.customer_employee_account_id) AS balance')
            ->selectRaw("SUM(CASE WHEN {$isSale} THEN t.debit ELSE 0 END) OVER (
                PARTITION BY t.customer_employee_account_id ORDER BY t.transaction_date DESC, t.id DESC
                ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW) AS newer_sales", [$asOfDate]);

        return DB::query()
            ->fromSub($ledger, 'l')
            ->where('l.is_sale', 1)
            ->whereRaw('l.newer_sales - l.debit < l.balance')
            ->orderBy('l.customer_employee_account_id')
            ->orderByDesc('l.transaction_date')
            ->orderByDesc('l.id')
            ->select('l.customer_employee_account_id', 'l.transaction_date', 'l.debit');
    }
}
