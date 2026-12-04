<?php

namespace App\Services;

use App\Models\ClaimRegister;
use App\Models\Employee;
use App\Models\ExpenseDetail;
use App\Models\InvestmentOpeningBalance;
use App\Models\LedgerRegister;
use App\Models\SalesSettlement;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Figures behind the Investment Summary report (reports/investment-summary), kept in
 * one place so the report and the dashboard show exactly the same numbers.
 */
class InvestmentSummaryService
{
    /**
     * @param  int|array<int, int>|null  $supplierId  one supplier, a list of suppliers (summed), or null for all
     */
    public function getSalesmanCreditData(string $date, int|array|null $supplierId, ?string $designation, array $employeeIds)
    {
        $query = Employee::query()
            ->select('employees.*')
            ->selectSub(function ($query) use ($date) {
                $query->from('customer_employee_account_transactions as ceat')
                    ->join('customer_employee_accounts as cea', 'ceat.customer_employee_account_id', '=', 'cea.id')
                    ->whereColumn('cea.employee_id', 'employees.id')
                    ->where(function ($q) use ($date) {
                        $q->where('ceat.transaction_date', '<', $date)
                            ->orWhere(function ($q2) use ($date) {
                                $q2->where('ceat.transaction_date', '=', $date)
                                    ->whereNotIn('ceat.transaction_type', ['credit_sale', 'recovery']);
                            });
                    })
                    ->whereNull('ceat.deleted_at')
                    ->tap(fn ($q) => $this->excludeRevertedPairs($q))
                    ->selectRaw('COALESCE(SUM(ceat.debit), 0) - COALESCE(SUM(ceat.credit), 0)');
            }, 'opening_credit')
            ->selectSub(function ($query) use ($date) {
                $query->from('customer_employee_account_transactions as ceat')
                    ->join('customer_employee_accounts as cea', 'ceat.customer_employee_account_id', '=', 'cea.id')
                    ->whereColumn('cea.employee_id', 'employees.id')
                    ->where('ceat.transaction_type', 'credit_sale')
                    ->where('ceat.transaction_date', $date)
                    ->whereNull('ceat.deleted_at')
                    ->tap(fn ($q) => $this->excludeRevertedPairs($q))
                    ->selectRaw('COALESCE(SUM(ceat.debit), 0)');
            }, 'credit_amount')
            ->selectSub(function ($query) use ($date) {
                $query->from('customer_employee_account_transactions as ceat')
                    ->join('customer_employee_accounts as cea', 'ceat.customer_employee_account_id', '=', 'cea.id')
                    ->whereColumn('cea.employee_id', 'employees.id')
                    ->where('ceat.transaction_type', 'recovery')
                    ->where('ceat.transaction_date', $date)
                    ->whereNull('ceat.deleted_at')
                    ->tap(fn ($q) => $this->excludeRevertedPairs($q))
                    ->selectRaw('COALESCE(SUM(ceat.credit), 0)');
            }, 'recovery_amount');

        $this->whereSupplier($query, 'supplier_id', $supplierId);

        if ($designation) {
            $query->where('designation', $designation);
        }

        if (! empty($employeeIds)) {
            $query->whereIn('employees.id', $employeeIds);
        }

        $query->orderBy('name');

        return $query->get()->map(function ($employee) {
            $employee->opening_credit = (float) $employee->opening_credit;
            $employee->credit_amount = (float) $employee->credit_amount;
            $employee->recovery_amount = (float) $employee->recovery_amount;
            $employee->total_credit = $employee->opening_credit + $employee->credit_amount - $employee->recovery_amount;

            return $employee;
        });
    }

    /**
     * Leave out both rows of every settlement-revert pair: the posting that was taken back and the
     * reversal linked to it through reverses_transaction_id. Together they add nothing, but counted
     * on their own they show the reverted posting's credit and recovery next to the re-posted ones,
     * and on a day between the two they hold a balance that was later cancelled.
     */
    private function excludeRevertedPairs(Builder $query): void
    {
        $query->whereNull('ceat.reverses_transaction_id')
            ->whereNotExists(fn ($reversal) => $reversal
                ->from('customer_employee_account_transactions as reversal')
                ->whereColumn('reversal.reverses_transaction_id', 'ceat.id')
                ->whereNull('reversal.deleted_at'));
    }

    public function getPowderExpiry(int|array|null $supplierId, ?string $date = null): float
    {
        $asOfDate = $date ?? now()->toDateString();
        $startOfMonth = Carbon::parse($asOfDate)->startOfMonth()->toDateString();
        $asOfDateTime = Carbon::parse($asOfDate)->endOfDay();

        $query = DB::table('sales_settlement_amr_powders as p')
            ->join('sales_settlements as ss', 'p.sales_settlement_id', '=', 'ss.id')
            ->where('ss.status', 'posted')
            ->whereBetween('ss.settlement_date', [$startOfMonth, $asOfDate])
            ->whereNull('ss.deleted_at')
            ->where(function ($q) use ($asOfDateTime) {
                $q->where('p.is_disposed', false)
                    ->orWhere(function ($q2) use ($asOfDateTime) {
                        $q2->where('p.is_disposed', true)
                            ->where(function ($q3) use ($asOfDateTime) {
                                $q3->where('p.disposed_at', '>', $asOfDateTime)
                                    ->orWhere(function ($q4) use ($asOfDateTime) {
                                        $q4->whereNull('p.disposed_at')
                                            ->where('p.updated_at', '>', $asOfDateTime);
                                    });
                            });
                    });
            });

        $this->whereSupplier($query, 'ss.supplier_id', $supplierId);

        return (float) $query->sum('p.amount');
    }

    public function getLiquidExpiry(int|array|null $supplierId, ?string $date = null): float
    {
        $asOfDate = $date ?? now()->toDateString();
        $startOfMonth = Carbon::parse($asOfDate)->startOfMonth()->toDateString();
        $asOfDateTime = Carbon::parse($asOfDate)->endOfDay();

        $query = DB::table('sales_settlement_amr_liquids as l')
            ->join('sales_settlements as ss', 'l.sales_settlement_id', '=', 'ss.id')
            ->where('ss.status', 'posted')
            ->whereBetween('ss.settlement_date', [$startOfMonth, $asOfDate])
            ->whereNull('ss.deleted_at')
            ->where(function ($q) use ($asOfDateTime) {
                $q->where('l.is_disposed', false)
                    ->orWhere(function ($q2) use ($asOfDateTime) {
                        $q2->where('l.is_disposed', true)
                            ->where(function ($q3) use ($asOfDateTime) {
                                $q3->where('l.disposed_at', '>', $asOfDateTime)
                                    ->orWhere(function ($q4) use ($asOfDateTime) {
                                        $q4->whereNull('l.disposed_at')
                                            ->where('l.updated_at', '>', $asOfDateTime);
                                    });
                            });
                    });
            });

        $this->whereSupplier($query, 'ss.supplier_id', $supplierId);

        return (float) $query->sum('l.amount');
    }

    public function getClaimAmount(int|array|null $supplierId, ?string $date = null): float
    {
        $query = ClaimRegister::whereNotNull('posted_at');

        $this->whereSupplier($query, 'supplier_id', $supplierId);

        if ($date) {
            $query->where('transaction_date', '<=', $date);
        }

        return (float) $query->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as balance')
            ->value('balance');
    }

    public function getStockAmount(int|array|null $supplierId, ?string $date = null): float
    {
        $today = now()->format('Y-m-d');

        // For today or future dates, use current stock
        if (! $date || $date >= $today) {
            $query = DB::table('current_stock_by_batch as csb')
                ->join('products as p', 'csb.product_id', '=', 'p.id')
                ->where('csb.status', 'active')
                ->whereNull('p.deleted_at');

            $this->whereSupplier($query, 'p.supplier_id', $supplierId);

            return (float) $query->selectRaw('COALESCE(SUM(csb.total_value), 0) as total')
                ->value('total');
        }

        // For past dates, use daily inventory snapshots. Warehouse rows only, so a past date
        // is measured the same way as today above, which reads warehouse stock from
        // current_stock_by_batch. The table also carries vehicle rows (warehouse_id null),
        // and counting those here would make history jump above the live figure.
        $query = DB::table('daily_inventory_snapshots as dis')
            ->join('products as p', 'dis.product_id', '=', 'p.id')
            ->where('dis.date', $date)
            ->whereNotNull('dis.warehouse_id')
            ->whereNull('dis.vehicle_id')
            ->whereNull('p.deleted_at');

        $this->whereSupplier($query, 'p.supplier_id', $supplierId);

        // Several suppliers at once: each supplier without a snapshot for the date falls back to
        // the stock ledger on its own, exactly as when they are asked for one by one.
        if (is_array($supplierId)) {
            $bySupplier = (clone $query)
                ->groupBy('p.supplier_id')
                ->selectRaw('p.supplier_id, COALESCE(SUM(dis.total_value), 0) as total')
                ->pluck('total', 'supplier_id');
            $withoutSnapshot = array_values(array_diff(array_map('intval', $supplierId), array_map('intval', $bySupplier->keys()->all())));

            return (float) $bySupplier->sum() + ($withoutSnapshot === [] ? 0.0 : $this->getHistoricalStockFromLedger($withoutSnapshot, $date));
        }

        $snapshotCount = (clone $query)->count();

        if ($snapshotCount > 0) {
            return (float) $query->selectRaw('COALESCE(SUM(dis.total_value), 0) as total')
                ->value('total');
        }

        // Fallback: if snapshot job has not populated this date yet,
        // derive stock value as-of date from stock ledger running balances.
        return $this->getHistoricalStockFromLedger($supplierId, $date);
    }

    public function getHistoricalStockFromLedger(int|array|null $supplierId, string $date): float
    {
        $latestEntryIds = DB::table('stock_ledger_entries as sle')
            ->join('products as p', 'sle.product_id', '=', 'p.id')
            ->whereDate('sle.entry_date', '<=', $date)
            ->whereNull('p.deleted_at');

        $this->whereSupplier($latestEntryIds, 'p.supplier_id', $supplierId);

        $latestEntryIds->selectRaw('MAX(sle.id) as latest_id')
            ->groupBy('sle.product_id', 'sle.warehouse_id', 'sle.stock_batch_id');

        return (float) DB::table('stock_ledger_entries as sle')
            ->joinSub($latestEntryIds, 'latest', function ($join) {
                $join->on('sle.id', '=', 'latest.latest_id');
            })
            ->selectRaw('COALESCE(SUM(sle.stock_value), 0) as total')
            ->value('total');
    }

    public function getLedgerAmount(int|array|null $supplierId, ?string $date = null): float
    {
        $query = LedgerRegister::whereNotNull('posted_at');

        $this->whereSupplier($query, 'supplier_id', $supplierId);

        if ($date) {
            $query->where('transaction_date', '<=', $date);
        }

        return (float) $query->selectRaw(
            'COALESCE(SUM('.LedgerRegister::BALANCE_EXPRESSION.'), 0) as balance'
        )->value('balance');
    }

    /**
     * Empty bottle security still owed to the supplier as of a date: what posted settlements
     * collected (received minus refunded) less what posted month-end BS ledger entries already
     * moved to the supplier's ledger. The salesman's cash carries this money, so the Investment
     * Summary takes it back out; otherwise the deposit would show as an increase in investment.
     *
     * @param  int|array<int, int>|null  $supplierId  one supplier, a list of suppliers (summed), or null for all
     */
    public function getBottleSecurityPayable(int|array|null $supplierId, ?string $date = null): float
    {
        $collected = DB::table('sales_settlement_bottle_securities as b')
            ->join('sales_settlements as ss', 'b.sales_settlement_id', '=', 'ss.id')
            ->where('ss.status', 'posted')
            ->whereNull('ss.deleted_at')
            ->when($date, fn ($query) => $query->where('ss.settlement_date', '<=', $date));

        $this->whereSupplier($collected, 'ss.supplier_id', $supplierId);

        $collectedAmount = (float) $collected->selectRaw(
            "COALESCE(SUM(CASE WHEN b.entry_type = 'refunded' THEN -b.amount ELSE b.amount END), 0) as amount"
        )->value('amount');

        $settled = LedgerRegister::whereNotNull('posted_at')
            ->when($date, fn ($query) => $query->where('transaction_date', '<=', $date));

        $this->whereSupplier($settled, 'supplier_id', $supplierId);

        return round($collectedAmount - (float) $settled->sum('bottle_security_amount'), 2);
    }

    public function getDailyCash(string $date, ?int $supplierId): float
    {
        $query = SalesSettlement::with('cashDenominations')
            ->whereDate('settlement_date', $date);

        $this->whereSupplier($query, 'supplier_id', $supplierId);

        return (float) $query->get()->sum(function ($settlement) {
            $cashDenom = $settlement->cashDenominations->first();

            return ($cashDenom && $cashDenom->total_amount > 0)
                ? (float) $cashDenom->total_amount
                : (float) $settlement->cash_collected;
        });
    }

    public function getBankOnline(string $date, ?int $supplierId): float
    {
        $query = LedgerRegister::whereNotNull('posted_at')
            ->whereDate('transaction_date', $date);

        $this->whereSupplier($query, 'supplier_id', $supplierId);

        return (float) $query->sum('online_amount');
    }

    public function getMonthlyCashReceived(string $upToDate, ?int $supplierId): float
    {
        $startOfMonth = Carbon::parse($upToDate)->startOfMonth()->toDateString();

        $cashQuery = SalesSettlement::with('cashDenominations')
            ->whereBetween('settlement_date', [$startOfMonth, $upToDate]);

        if ($supplierId) {
            $cashQuery->where('supplier_id', $supplierId);
        }

        $cashTotal = (float) $cashQuery->get()->sum(function ($settlement) {
            $cashDenom = $settlement->cashDenominations->first();

            return ($cashDenom && $cashDenom->total_amount > 0)
                ? (float) $cashDenom->total_amount
                : (float) $settlement->cash_collected;
        });

        $slipsQuery = DB::table('sales_settlement_bank_slips as bs')
            ->join('sales_settlements as ss', 'bs.sales_settlement_id', '=', 'ss.id')
            ->whereBetween('ss.settlement_date', [$startOfMonth, $upToDate])
            ->whereNull('ss.deleted_at');

        if ($supplierId) {
            $slipsQuery->where('ss.supplier_id', $supplierId);
        }

        $transfersQuery = DB::table('sales_settlement_bank_transfers as bt')
            ->join('sales_settlements as ss', 'bt.sales_settlement_id', '=', 'ss.id')
            ->whereBetween('ss.settlement_date', [$startOfMonth, $upToDate])
            ->whereNull('ss.deleted_at');

        if ($supplierId) {
            $transfersQuery->where('ss.supplier_id', $supplierId);
        }

        $recoveryTransfersQuery = DB::table('sales_settlement_recoveries as sr')
            ->join('sales_settlements as ss', 'sr.sales_settlement_id', '=', 'ss.id')
            ->whereBetween('ss.settlement_date', [$startOfMonth, $upToDate])
            ->whereNull('ss.deleted_at')
            ->whereNull('sr.deleted_at')
            ->where('sr.payment_method', 'bank_transfer');

        if ($supplierId) {
            $recoveryTransfersQuery->where('ss.supplier_id', $supplierId);
        }

        $chequesQuery = DB::table('sales_settlement_cheques as sc')
            ->join('sales_settlements as ss', 'sc.sales_settlement_id', '=', 'ss.id')
            ->whereBetween('ss.settlement_date', [$startOfMonth, $upToDate])
            ->whereNull('ss.deleted_at');

        if ($supplierId) {
            $chequesQuery->where('ss.supplier_id', $supplierId);
        }

        return $cashTotal
            + (float) $slipsQuery->sum('bs.amount')
            + (float) $transfersQuery->sum('bt.amount')
            + (float) $recoveryTransfersQuery->sum('sr.amount')
            + (float) $chequesQuery->sum('sc.amount');
    }

    /**
     * @return array<string, float>
     */
    /**
     * @return array<string, float>
     */
    public function getMonthlyExpenses(string $upToDate, ?int $supplierId = null): array
    {
        $startOfMonth = Carbon::parse($upToDate)->startOfMonth()->toDateString();

        $categories = ['stationary', 'tcs', 'tonner_it', 'salaries', 'fuel', 'van_work'];
        $totals = [];

        foreach ($categories as $category) {
            $query = ExpenseDetail::where('category', $category)
                ->whereNotNull('posted_at')
                ->whereBetween('transaction_date', [$startOfMonth, $upToDate]);

            if ($supplierId) {
                $query->where('supplier_id', $supplierId);
            }

            $totals[$category] = (float) $query->sum('amount');
        }

        return $totals;
    }

    public function getMonthlyOnlineAmount(string $upToDate, ?int $supplierId): float
    {
        $startOfMonth = Carbon::parse($upToDate)->startOfMonth()->toDateString();

        $query = LedgerRegister::whereNotNull('posted_at')
            ->whereBetween('transaction_date', [$startOfMonth, $upToDate]);

        $this->whereSupplier($query, 'supplier_id', $supplierId);

        return (float) $query->sum('online_amount');
    }

    public function getMainInvestmentTotal(string $date, ?int $supplierId, ?string $designation, array $employeeIds): float
    {
        return $this->getPowderExpiry($supplierId, $date)
            + $this->getLiquidExpiry($supplierId, $date)
            + $this->getClaimAmount($supplierId, $date)
            + $this->getStockAmount($supplierId, $date)
            + (float) $this->getSalesmanCreditData($date, $supplierId, $designation, $employeeIds)->sum('total_credit')
            + $this->getLedgerAmount($supplierId, $date)
            - $this->getBottleSecurityPayable($supplierId, $date);
    }

    public function getDailyBankSlips(string $date, ?int $supplierId): float
    {
        $query = DB::table('sales_settlement_bank_slips as bs')
            ->join('sales_settlements as ss', 'bs.sales_settlement_id', '=', 'ss.id')
            ->whereDate('ss.settlement_date', $date)
            ->whereNull('ss.deleted_at');

        $this->whereSupplier($query, 'ss.supplier_id', $supplierId);

        return (float) $query->sum('bs.amount');
    }

    public function getDailyBankTransfers(string $date, ?int $supplierId): float
    {
        $query = DB::table('sales_settlement_bank_transfers as bt')
            ->join('sales_settlements as ss', 'bt.sales_settlement_id', '=', 'ss.id')
            ->whereDate('ss.settlement_date', $date)
            ->whereNull('ss.deleted_at');

        $this->whereSupplier($query, 'ss.supplier_id', $supplierId);

        $bankTransfersAmount = (float) $query->sum('bt.amount');

        $recoveryQuery = DB::table('sales_settlement_recoveries as sr')
            ->join('sales_settlements as ss', 'sr.sales_settlement_id', '=', 'ss.id')
            ->whereDate('ss.settlement_date', $date)
            ->whereNull('ss.deleted_at')
            ->whereNull('sr.deleted_at')
            ->where('sr.payment_method', 'bank_transfer');

        if ($supplierId) {
            $recoveryQuery->where('ss.supplier_id', $supplierId);
        }

        $recoveryBankTransferAmount = (float) $recoveryQuery->sum('sr.amount');

        return $bankTransfersAmount + $recoveryBankTransferAmount;
    }

    public function getDailyChequePayments(string $date, ?int $supplierId): float
    {
        $query = DB::table('sales_settlement_cheques as sc')
            ->join('sales_settlements as ss', 'sc.sales_settlement_id', '=', 'ss.id')
            ->whereDate('ss.settlement_date', $date)
            ->whereNull('ss.deleted_at');

        $this->whereSupplier($query, 'ss.supplier_id', $supplierId);

        return (float) $query->sum('sc.amount');
    }

    /**
     * @return array<string, float>|null
     */
    public function getOpeningBalanceValues(string $date, ?int $supplierId): ?array
    {
        $records = InvestmentOpeningBalance::where('date', $date)
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->pluck('amount', 'description');

        if ($records->isEmpty()) {
            return null;
        }

        return $records->mapWithKeys(fn ($amount, $desc) => [$desc => (float) $amount])->all();
    }

    /**
     * Returns the saved main investment for a given date if a snapshot exists,
     * preferring the month's own CURRENT_MONTH_MAIN_INVESTMENT and falling back
     * to a stored LAST_MONTH_MAIN_INVESTMENT. Null when no snapshot is saved.
     */
    public function getSavedMainInvestment(string $date, ?int $supplierId): ?float
    {
        $amounts = InvestmentOpeningBalance::where('date', $date)
            ->when($supplierId, fn ($query) => $query->where('supplier_id', $supplierId))
            ->whereIn('description', ['CURRENT_MONTH_MAIN_INVESTMENT', 'LAST_MONTH_MAIN_INVESTMENT'])
            ->pluck('amount', 'description');

        $amount = $amounts['CURRENT_MONTH_MAIN_INVESTMENT'] ?? $amounts['LAST_MONTH_MAIN_INVESTMENT'] ?? null;

        return $amount !== null ? (float) $amount : null;
    }

    /**
     * What the business has tied up as of a date, one supplier or all: the same parts
     * as the report's "main investment" (expiry, claims, stock, market credit, supplier ledger,
     * less the empty bottle security still owed to the supplier).
     *
     * @param  int|array<int, int>|null  $supplierId  one supplier, a list of suppliers (summed, one query per part), or null for all
     * @return array{powder_expiry: float, liquid_expiry: float, claims: float, stock: float, credit: float, ledger: float, bottle_security: float, total: float}
     */
    public function mainInvestment(string $date, int|array|null $supplierId): array
    {
        $parts = [
            'powder_expiry' => $this->getPowderExpiry($supplierId, $date),
            'liquid_expiry' => $this->getLiquidExpiry($supplierId, $date),
            'claims' => $this->getClaimAmount($supplierId, $date),
            'stock' => $this->getStockAmount($supplierId, $date),
            'credit' => (float) $this->getSalesmanCreditData($date, $supplierId, 'Salesman', [])->sum('total_credit'),
            'ledger' => $this->getLedgerAmount($supplierId, $date),
            'bottle_security' => 0.0 - $this->getBottleSecurityPayable($supplierId, $date),
        ];

        return $parts + ['total' => array_sum($parts)];
    }

    /**
     * Limit a query to one supplier or a list of suppliers; null leaves it unfiltered. An empty
     * list matches nothing, like adding up no suppliers.
     *
     * @param  int|array<int, int>|null  $supplierId
     */
    private function whereSupplier(mixed $query, string $column, int|array|null $supplierId): void
    {
        if (is_array($supplierId)) {
            $query->whereIn($column, $supplierId);
        } elseif ($supplierId) {
            $query->where($column, $supplierId);
        }
    }
}
