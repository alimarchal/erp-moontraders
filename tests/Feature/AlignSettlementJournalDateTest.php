<?php

use App\Models\AccountingPeriod;
use App\Models\Currency;
use App\Models\InventoryLedgerEntry;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\SalesSettlement;
use App\Models\ScheduledTask;
use App\Services\DayEnd\DayEndRunner;

/**
 * A few settlements were posted under a mistyped date that was later corrected on the settlement but not on its
 * journal entry. The command moves the journal entry, and the settlement's rows still on that date, onto the
 * settlement date.
 */
beforeEach(function () {
    AccountingPeriod::create(['name' => 'July–September 2026', 'start_date' => '2026-07-01', 'end_date' => '2026-09-30', 'status' => 'open']);
    $currency = Currency::firstOrCreate(
        ['currency_code' => 'PKR'],
        ['currency_name' => 'Pakistani Rupee', 'currency_symbol' => 'Rs', 'is_base_currency' => true, 'fx_rate_to_base' => 1]
    );

    $this->settlement = SalesSettlement::factory()->create(['status' => 'posted', 'settlement_date' => '2026-08-24']);
    $this->journal = JournalEntry::forceCreate([
        'currency_id' => $currency->id, 'entry_date' => '2026-09-24', 'reference' => $this->settlement->settlement_number,
        'description' => 'Consolidated Sales Settlement', 'status' => 'posted',
    ]);
    $this->settlement->forceFill(['journal_entry_id' => $this->journal->id])->saveQuietly();

    $this->stockLine = InventoryLedgerEntry::create([
        'date' => '2026-09-24', 'transaction_type' => 'sale', 'product_id' => Product::factory()->create()->id,
        'vehicle_id' => $this->settlement->vehicle_id, 'sales_settlement_id' => $this->settlement->id,
        'debit_qty' => 0, 'credit_qty' => 5, 'unit_cost' => 100, 'running_balance' => 0,
    ]);
});

it('changes nothing on a dry run', function () {
    $this->artisan('sales-settlement:align-journal-date', ['--dry-run' => true])
        ->expectsOutputToContain('2026-09-24 → 2026-08-24')
        ->assertSuccessful();

    expect($this->journal->fresh()->entry_date->toDateString())->toBe('2026-09-24');
});

it('moves the journal entry and the settlement rows on its date onto the settlement date, once', function () {
    $this->artisan('sales-settlement:align-journal-date', ['settlement' => $this->settlement->settlement_number])->assertSuccessful();

    expect($this->journal->fresh()->entry_date->toDateString())->toBe('2026-08-24')
        ->and($this->stockLine->fresh()->date->toDateString())->toBe('2026-08-24');

    $this->artisan('sales-settlement:align-journal-date')
        ->expectsOutputToContain('nothing to do')
        ->assertSuccessful();
});

it('leaves a settlement alone when a closed period covers one of the dates', function () {
    AccountingPeriod::query()->update(['status' => 'closed']);

    $this->artisan('sales-settlement:align-journal-date')
        ->expectsOutputToContain('skipped: a closed accounting period')
        ->assertSuccessful();

    expect($this->journal->fresh()->entry_date->toDateString())->toBe('2026-09-24');
});

it('makes the same repair as a step of the day-end run', function () {
    $runner = app(DayEndRunner::class);
    $run = $runner->execute($runner->queue(ScheduledTask::where('catalog_key', 'align-settlement-journals')->sole(), 'schedule'));

    expect($run->status)->toBe('succeeded')
        ->and($run->output)->toContain('2026-09-24 → 2026-08-24')
        ->and($this->journal->fresh()->entry_date->toDateString())->toBe('2026-08-24')
        ->and($this->stockLine->fresh()->date->toDateString())->toBe('2026-08-24');
});
