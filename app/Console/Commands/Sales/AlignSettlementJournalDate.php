<?php

namespace App\Console\Commands\Sales;

use App\Models\AccountingPeriod;
use App\Services\DatabaseTriggerGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class AlignSettlementJournalDate extends Command
{
    /**
     * Posted journal entries are immutable, which is the accounting control. The guard is
     * lifted only for the moment the date is rewritten, and always put back.
     */
    private const JOURNAL_GUARD = 'trg_block_posted_journal_updates';

    protected $signature = 'sales-settlement:align-journal-date
        {settlement? : Settlement id or number. Omit to check every posted settlement}
        {--dry-run : Report what would change without saving}';

    protected $description = 'Move the journal entry of a posted sales settlement onto the settlement date. '
        .'A few settlements were posted under a mistyped date that was corrected afterwards on the settlement, '
        .'but not on its journal entry, so the cash, sales and stock of that day sit in the ledger on another day '
        .'and the daily cash register does not agree with the Cash account.';

    public function handle(): int
    {
        $settlements = $this->misdated();

        if ($settlements->isEmpty()) {
            $this->info('Every posted settlement has its journal entry on the settlement date — nothing to do.');

            return self::SUCCESS;
        }

        if (! $this->option('dry-run')) {
            try {
                app(DatabaseTriggerGuard::class)->assertTriggersCanBeCreated('journal_entries');
            } catch (RuntimeException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }

        $moved = 0;

        foreach ($settlements as $settlement) {
            $from = substr((string) $settlement->entry_date, 0, 10);
            $to = substr((string) $settlement->settlement_date, 0, 10);
            $label = "{$settlement->settlement_number}: journal entry {$settlement->journal_entry_id} {$from} → {$to}";

            if (AccountingPeriod::closedCovering($from) || AccountingPeriod::closedCovering($to)) {
                $this->warn("{$label} skipped: a closed accounting period covers one of the dates.");

                continue;
            }

            $rows = $this->subLedgerRows((int) $settlement->id, $from);

            $this->info($label);
            $this->table(['Table', 'Rows to move'], [
                ['journal_entries', 1],
                ['customer_employee_account_transactions', count($rows['customer'])],
                ['inventory_ledger_entries', count($rows['inventory'])],
                ['stock_movements', count($rows['movements'])],
                ['stock_ledger_entries', count($rows['stock_ledger'])],
            ]);

            if ($this->option('dry-run')) {
                continue;
            }

            DB::transaction(function () use ($rows, $to): void {
                DB::table('customer_employee_account_transactions')->whereIn('id', $rows['customer'])->update(['transaction_date' => $to]);
                DB::table('inventory_ledger_entries')->whereIn('id', $rows['inventory'])->update(['date' => $to]);
                DB::table('stock_movements')->whereIn('id', $rows['movements'])->update(['movement_date' => $to]);
                DB::table('stock_ledger_entries')->whereIn('id', $rows['stock_ledger'])->update(['entry_date' => $to]);
            });

            $this->moveJournalEntry((int) $settlement->journal_entry_id, $to);

            Log::info('Moved a sales settlement journal entry onto the settlement date', [
                'settlement' => $settlement->settlement_number,
                'journal_entry' => $settlement->journal_entry_id,
                'from' => $from,
                'to' => $to,
            ]);

            $moved++;
        }

        if ($this->option('dry-run')) {
            $this->warn('DRY RUN — no data was changed. Re-run without --dry-run to apply.');

            return self::SUCCESS;
        }

        $this->info("Done: {$moved} settlement journal entr".($moved === 1 ? 'y' : 'ies').' moved.');

        if ($moved > 0) {
            $this->newLine();
            $this->line('Rebuild the affected snapshots next, e.g.:');
            $this->line('  php artisan inventory:snapshots:rebuild <earliest date> --with-vans --dry-run');
        }

        return self::SUCCESS;
    }

    /**
     * Posted settlements whose current journal entry is dated differently from the settlement.
     *
     * @return Collection<int, object{id: int, settlement_number: string, settlement_date: string, journal_entry_id: int, entry_date: string}>
     */
    private function misdated(): Collection
    {
        $key = $this->argument('settlement');

        return DB::table('sales_settlements as ss')
            ->join('journal_entries as entry', 'entry.id', '=', 'ss.journal_entry_id')
            ->where('ss.status', 'posted')
            ->whereNull('ss.deleted_at')
            ->where('entry.status', 'posted')
            ->whereRaw('DATE(entry.entry_date) <> DATE(ss.settlement_date)')
            ->when($key !== null, fn ($query) => is_numeric($key)
                ? $query->where('ss.id', $key)
                : $query->where('ss.settlement_number', $key))
            ->orderBy('ss.id')
            ->get(['ss.id', 'ss.settlement_number', 'ss.settlement_date', 'ss.journal_entry_id', 'entry.entry_date']);
    }

    /**
     * The settlement's own sub-ledger rows still on the journal's date (not reversals of an earlier posting).
     *
     * @return array{customer: list<int>, inventory: list<int>, movements: list<int>, stock_ledger: list<int>}
     */
    private function subLedgerRows(int $settlementId, string $journalDate): array
    {
        $movementIds = DB::table('stock_movements')
            ->where('reference_type', 'App\\Models\\SalesSettlement')
            ->where('reference_id', $settlementId)
            ->whereDate('movement_date', $journalDate)
            ->pluck('id')
            ->all();

        return [
            'customer' => DB::table('customer_employee_account_transactions')
                ->where('sales_settlement_id', $settlementId)
                ->whereNull('reverses_transaction_id')
                ->whereDate('transaction_date', $journalDate)
                ->pluck('id')
                ->all(),
            'inventory' => DB::table('inventory_ledger_entries')
                ->where('sales_settlement_id', $settlementId)
                ->whereDate('date', $journalDate)
                ->pluck('id')
                ->all(),
            'movements' => $movementIds,
            'stock_ledger' => DB::table('stock_ledger_entries')->whereIn('stock_movement_id', $movementIds)->pluck('id')->all(),
        ];
    }

    /**
     * The entry's accounting period is left to trg_auto_set_accounting_period_update, which
     * re-resolves it from the new date and refuses a date no open period covers.
     */
    private function moveJournalEntry(int $journalEntryId, string $newDate): void
    {
        $restore = app(DatabaseTriggerGuard::class)->suspend('journal_entries', [self::JOURNAL_GUARD]);

        try {
            DB::table('journal_entries')->where('id', $journalEntryId)->update(['entry_date' => $newDate]);
            $this->line("  journal entry {$journalEntryId} moved to {$newDate}");
        } finally {
            $restore();
        }
    }
}
