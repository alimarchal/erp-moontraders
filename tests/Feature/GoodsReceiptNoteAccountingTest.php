<?php

use App\Enums\DocumentType;
use App\Models\AccountingPeriod;
use App\Models\AccountType;
use App\Models\ChartOfAccount;
use App\Models\CostCenter;
use App\Models\Currency;
use App\Models\CurrentStock;
use App\Models\CurrentStockByBatch;
use App\Models\GoodsReceiptNote;
use App\Models\InventoryLedgerEntry;
use App\Models\JournalEntry;
use App\Models\LedgerRegister;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\StockValuationLayer;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CartonConversionService;
use App\Services\GrnInvoiceTotalsService;
use App\Services\InventoryService;
use App\Services\LedgerRegisterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    // Create default currency
    $currency = Currency::create([
        'currency_code' => 'PKR',
        'currency_name' => 'Pakistani Rupee',
        'currency_symbol' => 'Rs',
        'is_base_currency' => true,
    ]);

    // Create accounting period
    AccountingPeriod::create([
        'name' => now()->format('F Y'),
        'start_date' => now()->startOfMonth(),
        'end_date' => now()->endOfMonth(),
        'status' => 'open',
    ]);

    // Create cost centers
    $this->warehouseCostCenter = CostCenter::create([
        'code' => 'CC006',
        'name' => 'Warehouse & Inventory',
        'is_active' => true,
    ]);

    $this->procurementCostCenter = CostCenter::create([
        'code' => 'CC010',
        'name' => 'Procurement & Purchasing',
        'is_active' => true,
    ]);

    // Create account types required for COA
    $assetType = AccountType::create([
        'type_name' => 'Assets',
        'report_group' => 'BalanceSheet',
        'category' => 'Asset',
    ]);

    $liabilityType = AccountType::create([
        'type_name' => 'Liabilities',
        'report_group' => 'BalanceSheet',
        'category' => 'Liability',
    ]);

    $incomeType = AccountType::create([
        'type_name' => 'Income',
        'report_group' => 'IncomeStatement',
        'category' => 'Revenue',
    ]);

    // Create required chart of accounts (must match codes in InventoryService)
    $this->inventoryAccount = ChartOfAccount::create([
        'account_type_id' => $assetType->id,
        'currency_id' => $currency->id,
        'account_code' => '1151',
        'account_name' => 'Stock In Hand',
        'normal_balance' => 'debit',
        'is_active' => true,
    ]);

    $this->creditorsAccount = ChartOfAccount::create([
        'account_type_id' => $liabilityType->id,
        'currency_id' => $currency->id,
        'account_code' => '2111',
        'account_name' => 'Creditors',
        'normal_balance' => 'credit',
        'is_active' => true,
    ]);

    // A GRN credits this; the supplier's invoice in the ledger register clears it into Creditors.
    $this->receivedNotBilledAccount = ChartOfAccount::create([
        'account_type_id' => $liabilityType->id,
        'currency_id' => $currency->id,
        'account_code' => '2142',
        'account_name' => 'Stock Received But Not Billed',
        'normal_balance' => 'credit',
        'is_active' => true,
    ]);

    $this->fmrAllowanceAccount = ChartOfAccount::create([
        'account_type_id' => $incomeType->id,
        'currency_id' => $currency->id,
        'account_code' => '4210',
        'account_name' => 'FMR Allowance Liquid',
        'normal_balance' => 'credit',
        'is_active' => true,
    ]);

    $this->fmrAllowancePowderAccount = ChartOfAccount::create([
        'account_type_id' => $incomeType->id,
        'currency_id' => $currency->id,
        'account_code' => '4220',
        'account_name' => 'FMR Allowance Powder',
        'normal_balance' => 'credit',
        'is_active' => true,
    ]);

    $this->gstAccount = ChartOfAccount::create([
        'account_type_id' => $liabilityType->id,
        'currency_id' => $currency->id,
        'account_code' => '2121',
        'account_name' => 'General Sales Tax (GST)',
        'normal_balance' => 'credit',
        'is_active' => true,
    ]);

    $this->advanceTaxAccount = ChartOfAccount::create([
        'account_type_id' => $assetType->id,
        'currency_id' => $currency->id,
        'account_code' => '1171',
        'account_name' => 'Advance Tax',
        'normal_balance' => 'debit',
        'is_active' => true,
    ]);

    $expenseType = AccountType::create([
        'type_name' => 'Expenses',
        'report_group' => 'IncomeStatement',
        'category' => 'Expense',
    ]);

    $this->roundOffAccount = ChartOfAccount::create([
        'account_type_id' => $expenseType->id,
        'currency_id' => $currency->id,
        'account_code' => '5271',
        'account_name' => 'Round Off',
        'normal_balance' => 'debit',
        'is_active' => true,
    ]);

    // Create supporting data
    $this->supplier = Supplier::factory()->create();
    $this->warehouse = Warehouse::factory()->create();
    $this->product = Product::factory()->create();
    $this->uom = Uom::factory()->create();
});

it('creates journal entry with all accounts when posting GRN with taxes and allowances', function () {
    // Create GRN with all tax and allowance fields
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    // Invoice value = extended - discount + GST + advance tax = 10000 - 500 + 1710 + 92 = 11302.
    // The stock is carried at that cost before FMR; FMR (300) is income, and the supplier is owed 11002.
    // Nothing is left for Round Off.
    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 10000, // Base value
        'discount_value' => 500, // Discount
        'fmr_allowance' => 300, // FMR Allowance
        'sales_tax_value' => 1710, // GST (included in invoice value)
        'advance_income_tax' => 92, // Advance tax (included in invoice value)
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 113.02, // (value with taxes 11002 + FMR 300) / 100: cost before FMR
        'total_cost' => 11302,
    ]);

    // Post GRN
    $inventoryService = app(InventoryService::class);
    $result = $inventoryService->postGrnToInventory($grn->fresh());

    expect($result['success'])->toBeTrue();

    // Verify journal entry was created
    $grn = $grn->fresh();
    expect($grn->journal_entry_id)->not->toBeNull();
    expect($grn->status)->toBe('posted');

    $journalEntry = JournalEntry::find($grn->journal_entry_id);
    expect($journalEntry)->not->toBeNull();
    expect($journalEntry->status)->toBe('posted');

    // Verify journal entry details
    $details = $journalEntry->details;

    // Should have 3 lines: Inventory Dr, FMR Allowance Cr, Stock Received But Not Billed Cr
    // (GST and advance tax are included in invoice value, difference goes to Round Off)
    expect($details)->toHaveCount(3);

    // Dr. Inventory = cost before FMR (11302)
    $inventoryLine = $details->where('chart_of_account_id', $this->inventoryAccount->id)->first();
    expect((float) $inventoryLine->debit)->toBe(11302.00);
    expect((float) $inventoryLine->credit)->toBe(0.00);

    // No Round Off: the lines cost exactly the invoice before FMR
    $roundOffLine = $details->where('chart_of_account_id', $this->roundOffAccount->id)->first();
    expect($roundOffLine)->toBeNull();

    // Cr. FMR Allowance (300) - reduces amount payable
    $fmrLine = $details->where('chart_of_account_id', $this->fmrAllowanceAccount->id)->first();
    expect((float) $fmrLine->debit)->toBe(0.00);
    expect((float) $fmrLine->credit)->toBe(300.00);

    // Cr. Stock Received But Not Billed (11302 - 300 = 11002)
    $creditorsLine = $details->where('chart_of_account_id', $this->receivedNotBilledAccount->id)->first();
    expect((float) $creditorsLine->debit)->toBe(0.00);
    expect((float) $creditorsLine->credit)->toBe(11002.00);

    // Verify debits = credits
    $totalDebits = $details->sum('debit');
    $totalCredits = $details->sum('credit');
    expect((float) $totalDebits)->toBe((float) $totalCredits);
    expect((float) $totalDebits)->toBe(11302.00);
});

it('refuses to post a GRN when the journal entry cannot be written', function () {
    // The Stock Received But Not Billed account the GRN credits is gone.
    $this->receivedNotBilledAccount->delete();

    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 10000,
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 100,
        'total_cost' => 10000,
    ]);

    $result = app(InventoryService::class)->postGrnToInventory($grn->fresh());

    // Posting used to save the GRN with journal_entry_id = null and only a line
    // in the log, so stock moved with no entry in the general ledger.
    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('2142')
        ->and($grn->fresh()->status)->toBe('draft');

    expect(DB::table('stock_movements')->where('reference_id', $grn->id)->count())->toBe(0)
        ->and(DB::table('current_stock_by_batch')->where('product_id', $this->product->id)->count())->toBe(0)
        ->and(DB::table('stock_valuation_layers')->where('product_id', $this->product->id)->count())->toBe(0);
});

it('creates journal entry with only inventory and creditors when no taxes or allowances', function () {
    // Create GRN without taxes and allowances
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 10000,
        'discount_value' => 0,
        'fmr_allowance' => 0,
        'sales_tax_value' => 0,
        'advance_income_tax' => 0,
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 100,
        'total_cost' => 10000,
    ]);

    // Post GRN
    $inventoryService = app(InventoryService::class);
    $result = $inventoryService->postGrnToInventory($grn->fresh());

    expect($result['success'])->toBeTrue();

    $journalEntry = JournalEntry::find($grn->fresh()->journal_entry_id);
    $details = $journalEntry->details;

    // Should have only 2 lines: Inventory Dr, Stock Received But Not Billed Cr
    expect($details)->toHaveCount(2);

    // Dr. Inventory (10000)
    $inventoryLine = $details->where('chart_of_account_id', $this->inventoryAccount->id)->first();
    expect((float) $inventoryLine->debit)->toBe(10000.00);
    expect((float) $inventoryLine->credit)->toBe(0.00);

    // Cr. Stock Received But Not Billed (10000)
    $creditorsLine = $details->where('chart_of_account_id', $this->receivedNotBilledAccount->id)->first();
    expect((float) $creditorsLine->debit)->toBe(0.00);
    expect((float) $creditorsLine->credit)->toBe(10000.00);
});

it('creates correct reversing journal entry when GRN is reversed', function () {
    // Create and post GRN with all components
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    // Same data as posting test
    // - Invoice value = 10000 - 500 + 1710 + 92 = 11302
    // - Stock at 11302 (before FMR), no Round Off
    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 10000,
        'discount_value' => 500,
        'fmr_allowance' => 300,
        'sales_tax_value' => 1710,
        'advance_income_tax' => 92,
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 113.02,
        'total_cost' => 11302,
    ]);

    // Post GRN
    $inventoryService = app(InventoryService::class);
    $inventoryService->postGrnToInventory($grn->fresh());

    $originalJournalEntryId = $grn->fresh()->journal_entry_id;

    // Reverse GRN
    $result = $inventoryService->reverseGrnInventory($grn->fresh());

    expect($result['success'])->toBeTrue();
    expect($grn->fresh()->status)->toBe('reversed');

    // Find the reversing journal entry (should be the most recent one with REVERSAL in description)
    $reversingEntry = JournalEntry::where('description', 'like', '%REVERSAL%')
        ->where('id', '!=', $originalJournalEntryId)
        ->where('status', 'posted')
        ->latest()
        ->first();

    expect($reversingEntry)->not->toBeNull();

    $details = $reversingEntry->details;

    // Should have 3 lines (opposite of posting):
    // Dr. Stock Received But Not Billed, Dr. FMR, Cr. Inventory
    expect($details)->toHaveCount(3);

    // Dr. Stock Received But Not Billed (11002 - reverse the credit)
    $creditorsLine = $details->where('chart_of_account_id', $this->receivedNotBilledAccount->id)->first();
    expect((float) $creditorsLine->debit)->toBe(11002.00);
    expect((float) $creditorsLine->credit)->toBe(0.00);

    // Dr. FMR Allowance (300 - reverse the credit)
    $fmrLine = $details->where('chart_of_account_id', $this->fmrAllowanceAccount->id)->first();
    expect((float) $fmrLine->debit)->toBe(300.00);
    expect((float) $fmrLine->credit)->toBe(0.00);

    // Cr. Inventory (11302, reversing the debit)
    $inventoryLine = $details->where('chart_of_account_id', $this->inventoryAccount->id)->first();
    expect((float) $inventoryLine->debit)->toBe(0.00);
    expect((float) $inventoryLine->credit)->toBe(11302.00);

    // No Round Off to reverse
    $roundOffLine = $details->where('chart_of_account_id', $this->roundOffAccount->id)->first();
    expect($roundOffLine)->toBeNull();

    // Verify debits = credits
    $totalDebits = $details->sum('debit');
    $totalCredits = $details->sum('credit');
    expect((float) $totalDebits)->toBe((float) $totalCredits);
});

it('correctly handles discount reducing inventory value', function () {
    // Create GRN with discount only
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 10000,
        'discount_value' => 1000, // 10% discount
        'fmr_allowance' => 0,
        'sales_tax_value' => 0,
        'advance_income_tax' => 0,
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 90, // (10000-1000)/100
        'total_cost' => 9000,
    ]);

    // Post GRN
    $inventoryService = app(InventoryService::class);
    $result = $inventoryService->postGrnToInventory($grn->fresh());

    expect($result['success'])->toBeTrue();

    $journalEntry = JournalEntry::find($grn->fresh()->journal_entry_id);
    $details = $journalEntry->details;

    // Dr. Inventory should be net of discount (9000)
    $inventoryLine = $details->where('chart_of_account_id', $this->inventoryAccount->id)->first();
    expect((float) $inventoryLine->debit)->toBe(9000.00);

    // Cr. Stock Received But Not Billed should also be 9000 (no taxes)
    $creditorsLine = $details->where('chart_of_account_id', $this->receivedNotBilledAccount->id)->first();
    expect((float) $creditorsLine->credit)->toBe(9000.00);
});

it('ensures books remain balanced after posting and reversing', function () {
    // Create and post GRN
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 10000,
        'discount_value' => 500,
        'fmr_allowance' => 300,
        'sales_tax_value' => 1710,
        'advance_income_tax' => 92,
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 113.02,
        'total_cost' => 11302,
    ]);

    // Post GRN
    $inventoryService = app(InventoryService::class);
    $inventoryService->postGrnToInventory($grn->fresh());

    // Get balances after posting
    $postingEntry = JournalEntry::find($grn->fresh()->journal_entry_id);
    $postingDebits = $postingEntry->details->sum('debit');
    $postingCredits = $postingEntry->details->sum('credit');

    // Books should be balanced after posting
    expect((float) $postingDebits)->toBe((float) $postingCredits);

    // Reverse GRN
    $inventoryService->reverseGrnInventory($grn->fresh());

    // Find reversing entry (should have REVERSAL in description)
    $reversingEntry = JournalEntry::where('description', 'like', '%REVERSAL%')
        ->where('id', '!=', $postingEntry->id)
        ->where('status', 'posted')
        ->latest()
        ->first();

    $reversingDebits = $reversingEntry->details->sum('debit');
    $reversingCredits = $reversingEntry->details->sum('credit');

    // Books should be balanced after reversal
    expect((float) $reversingDebits)->toBe((float) $reversingCredits);

    // Posting and reversing amounts should match
    expect($postingDebits)->toBe($reversingDebits);
    expect($postingCredits)->toBe($reversingCredits);
});

it('posts inventory at actual cost (qty × unit_cost) with rounding difference to Round Off account', function () {
    // Simulate scenario where accounting value differs from actual inventory value
    // This happens due to rounding in unit cost calculation
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    // Create GRN item where:
    // - Accounting value (extended - discount + GST) = 10000 - 500 + 1700 = 11200
    // - Actual inventory value (total_cost = qty × unit_cost) = 100 × 111.9952 = 11199.52
    // - Rounding difference = 11200 - 11199.52 = 0.48 (goes to Round Off)
    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 10000, // Base value
        'discount_value' => 500, // Discount
        'fmr_allowance' => 0, // No FMR for simpler test
        'sales_tax_value' => 1700, // GST (capitalized into inventory)
        'advance_income_tax' => 0, // No advance tax for simpler test
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 111.9952, // unit cost rounded to 4 places
        'total_cost' => 11199.52, // 100 × 111.9952
    ]);

    // Post GRN
    $inventoryService = app(InventoryService::class);
    $result = $inventoryService->postGrnToInventory($grn->fresh());

    expect($result['success'])->toBeTrue();

    $journalEntry = JournalEntry::find($grn->fresh()->journal_entry_id);
    $details = $journalEntry->details;

    // Should have 3 lines: Inventory Dr, Round Off Dr, Stock Received But Not Billed Cr
    expect($details)->toHaveCount(3);

    // Dr. Inventory should be ACTUAL cost (11199.52), not accounting value (11200)
    $inventoryLine = $details->where('chart_of_account_id', $this->inventoryAccount->id)->first();
    expect((float) $inventoryLine->debit)->toBe(11199.52);
    expect((float) $inventoryLine->credit)->toBe(0.00);

    // Dr. Round Off should be the difference (11200 - 11199.52 = 0.48)
    $roundOffLine = $details->where('chart_of_account_id', $this->roundOffAccount->id)->first();
    expect((float) $roundOffLine->debit)->toBe(0.48);
    expect((float) $roundOffLine->credit)->toBe(0.00);

    // Cr. Stock Received But Not Billed should be full accounting value (11200)
    $creditorsLine = $details->where('chart_of_account_id', $this->receivedNotBilledAccount->id)->first();
    expect((float) $creditorsLine->debit)->toBe(0.00);
    expect((float) $creditorsLine->credit)->toBe(11200.00);

    // Verify debits = credits (books balanced)
    $totalDebits = $details->sum('debit');
    $totalCredits = $details->sum('credit');
    expect((float) $totalDebits)->toBe((float) $totalCredits);
    expect((float) $totalDebits)->toBe(11200.00); // 11199.52 + 0.48 = 11200
});

it('refuses to post a GRN whose line costs miss the invoice by more than rounding', function () {
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    // Invoice 10000 - 500 + 1700 = 11200, but the line costs 11186: a 14 rupee gap is not rounding.
    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 10000,
        'discount_value' => 500,
        'fmr_allowance' => 0,
        'sales_tax_value' => 1700,
        'advance_income_tax' => 0,
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 111.86,
        'total_cost' => 11186,
    ]);

    $result = app(InventoryService::class)->postGrnToInventory($grn->fresh());

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('does not balance')
        ->and($grn->fresh()->status)->toBe('draft')
        ->and(JournalEntry::count())->toBe(0);
});

it('handles negative rounding difference (actual > accounting) by crediting Round Off', function () {
    // Scenario where actual inventory cost is higher than accounting value
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    // Create GRN item where:
    // - Accounting value = 10000 - 500 + 1700 = 11200
    // - Actual inventory value = 100 × 112.0048 = 11200.48
    // - Rounding difference = 11200 - 11200.48 = -0.48 (negative, credit to Round Off)
    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 10000,
        'discount_value' => 500,
        'fmr_allowance' => 0,
        'sales_tax_value' => 1700,
        'advance_income_tax' => 0,
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 112.0048, // Higher unit cost
        'total_cost' => 11200.48, // 100 × 112.0048
    ]);

    // Post GRN
    $inventoryService = app(InventoryService::class);
    $result = $inventoryService->postGrnToInventory($grn->fresh());

    expect($result['success'])->toBeTrue();

    $journalEntry = JournalEntry::find($grn->fresh()->journal_entry_id);
    $details = $journalEntry->details;

    // Should have 3 lines: Inventory Dr, Round Off Cr, Stock Received But Not Billed Cr
    expect($details)->toHaveCount(3);

    // Dr. Inventory should be ACTUAL cost (11200.48)
    $inventoryLine = $details->where('chart_of_account_id', $this->inventoryAccount->id)->first();
    expect((float) $inventoryLine->debit)->toBe(11200.48);

    // Cr. Round Off should be 0.48 (negative difference means credit)
    $roundOffLine = $details->where('chart_of_account_id', $this->roundOffAccount->id)->first();
    expect((float) $roundOffLine->debit)->toBe(0.00);
    expect((float) $roundOffLine->credit)->toBe(0.48);

    // Cr. Stock Received But Not Billed = 11200
    $creditorsLine = $details->where('chart_of_account_id', $this->receivedNotBilledAccount->id)->first();
    expect((float) $creditorsLine->credit)->toBe(11200.00);

    // Verify books balanced
    $totalDebits = $details->sum('debit');
    $totalCredits = $details->sum('credit');
    expect((float) $totalDebits)->toBe((float) $totalCredits);
});

it('splits FMR allowance between liquid and powder accounts based on product type', function () {
    // Create a powder product
    $powderProduct = Product::factory()->create([
        'supplier_id' => $this->supplier->id,
        'is_powder' => true,
    ]);

    // Create a liquid product (default is_powder is false)
    $liquidProduct = Product::factory()->create([
        'supplier_id' => $this->supplier->id,
        'is_powder' => false,
    ]);

    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    // Item 1: Liquid product with 100 FMR
    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $liquidProduct->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 10,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 10,
        'extended_value' => 1000,
        'discount_value' => 0,
        'fmr_allowance' => 100,
        'sales_tax_value' => 0,
        'advance_income_tax' => 0,
        'quantity_received' => 10,
        'quantity_accepted' => 10,
        'unit_cost' => 100,
        'total_cost' => 1000,
    ]);

    // Item 2: Powder product with 250 FMR
    $grn->items()->create([
        'line_no' => 2,
        'product_id' => $powderProduct->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 10,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 10,
        'extended_value' => 2000,
        'discount_value' => 0,
        'fmr_allowance' => 250,
        'sales_tax_value' => 0,
        'advance_income_tax' => 0,
        'quantity_received' => 10,
        'quantity_accepted' => 10,
        'unit_cost' => 200,
        'total_cost' => 2000,
    ]);

    // Post GRN
    $inventoryService = app(InventoryService::class);
    $result = $inventoryService->postGrnToInventory($grn->fresh());

    expect($result['success'])->toBeTrue();

    $journalEntry = JournalEntry::find($grn->fresh()->journal_entry_id);
    $details = $journalEntry->details;

    // Verify FMR Allowance Liquid (4210)
    $liquidFmrLine = $details->where('chart_of_account_id', $this->fmrAllowanceAccount->id)->first();
    expect((float) $liquidFmrLine->credit)->toBe(100.00);

    // Verify FMR Allowance Powder (4220)
    $powderFmrLine = $details->where('chart_of_account_id', $this->fmrAllowancePowderAccount->id)->first();
    expect((float) $powderFmrLine->credit)->toBe(250.00);

    // Verify total creditors (3000 - 350 = 2650)
    $creditorsLine = $details->where('chart_of_account_id', $this->receivedNotBilledAccount->id)->first();
    expect((float) $creditorsLine->credit)->toBe(2650.00);
});

it('keeps the entry balanced when the inventory cost carries a half paisa', function () {
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    // total_cost holds 4 decimals, so 10,000.005 used to reach the ledger as 10,000.01 while
    // a 0.005 round-off line rounded up to 0.01 as well — leaving the entry a paisa out.
    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 10000.01,
        'discount_value' => 0,
        'fmr_allowance' => 0,
        'sales_tax_value' => 0,
        'advance_income_tax' => 0,
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 100.00005,
        'total_cost' => 10000.005,
    ]);

    $result = app(InventoryService::class)->postGrnToInventory($grn->fresh());

    expect($result['success'])->toBeTrue();

    $details = JournalEntry::find($grn->fresh()->journal_entry_id)->details;

    expect((float) $details->sum('debit'))->toBe((float) $details->sum('credit'));
});

it('leaves the books balanced across every posted entry', function () {
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 33,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 33,
        'extended_value' => 3333.34,
        'discount_value' => 0,
        'fmr_allowance' => 11.115,
        'sales_tax_value' => 0,
        'advance_income_tax' => 0,
        'quantity_received' => 33,
        'quantity_accepted' => 33,
        'unit_cost' => 101.0102,
        'total_cost' => 3333.3366,
    ]);

    app(InventoryService::class)->postGrnToInventory($grn->fresh());

    $books = DB::table('journal_entry_details as jed')
        ->join('journal_entries as je', 'je.id', '=', 'jed.journal_entry_id')
        ->where('je.status', 'posted')
        ->selectRaw('COALESCE(SUM(jed.debit), 0) as debits, COALESCE(SUM(jed.credit), 0) as credits')
        ->first();

    expect((float) $books->debits)->toBe((float) $books->credits);
});

function postReversibleGrn(object $test): GoodsReceiptNote
{
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $test->supplier->id,
        'warehouse_id' => $test->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $test->product->id,
        'stock_uom_id' => $test->uom->id,
        'purchase_uom_id' => $test->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 9200,
        'discount_value' => 0,
        'fmr_allowance' => 0,
        'sales_tax_value' => 0,
        'advance_income_tax' => 0,
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 92,
        'total_cost' => 9200,
    ]);

    expect(app(InventoryService::class)->postGrnToInventory($grn->fresh())['success'])->toBeTrue();

    return $grn->fresh();
}

it('takes a reversed GRN out of every stock record together', function () {
    $grn = postReversibleGrn($this);

    $result = app(InventoryService::class)->reverseGrnInventory($grn);

    expect($result['success'])->toBeTrue();

    $productId = $this->product->id;
    $warehouseId = $this->warehouse->id;

    expect((float) StockMovement::where('product_id', $productId)->where('warehouse_id', $warehouseId)->sum('quantity'))->toBe(0.0)
        ->and((float) CurrentStockByBatch::where('product_id', $productId)->sum('quantity_on_hand'))->toBe(0.0)
        ->and((float) StockValuationLayer::where('product_id', $productId)->sum('quantity_remaining'))->toBe(0.0)
        ->and((float) CurrentStock::where('product_id', $productId)->value('quantity_on_hand'))->toBe(0.0)
        ->and((float) CurrentStock::where('product_id', $productId)->value('total_value'))->toBe(0.0);

    $ledger = InventoryLedgerEntry::where('product_id', $productId)->where('warehouse_id', $warehouseId);
    expect((float) $ledger->sum('debit_qty') - (float) $ledger->sum('credit_qty'))->toBe(0.0);

    $this->artisan('inventory:verify-consistency')->assertSuccessful();
});

it('refuses to reverse a GRN whose stock has already left the batch', function () {
    $grn = postReversibleGrn($this);

    // 30 of the 100 received have gone out on a goods issue.
    CurrentStockByBatch::where('product_id', $this->product->id)->update(['quantity_on_hand' => 70]);

    $result = app(InventoryService::class)->reverseGrnInventory($grn);

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('already been issued')
        ->and($grn->fresh()->status)->toBe('posted')
        ->and(StockMovement::where('reference_type', 'GRN Reversal')->exists())->toBeFalse()
        ->and(JournalEntry::where('description', 'like', 'REVERSAL%')->exists())->toBeFalse();
});

it('reverses exactly the journal entry the GRN posted', function () {
    $grn = postReversibleGrn($this);

    app(InventoryService::class)->reverseGrnInventory($grn);

    $posted = JournalEntry::find($grn->journal_entry_id)->details;
    $reversal = JournalEntry::where('description', 'like', 'REVERSAL%')->firstOrFail()->details;

    foreach ($posted as $line) {
        $mirror = $reversal->firstWhere('chart_of_account_id', $line->chart_of_account_id);

        expect((float) $mirror->debit)->toBe((float) $line->credit)
            ->and((float) $mirror->credit)->toBe((float) $line->debit);
    }
});

it('refuses to reverse a GRN that has value but no journal entry of its own', function () {
    $grn = postReversibleGrn($this);
    DB::table('goods_receipt_notes')->where('id', $grn->id)->update(['journal_entry_id' => null]);

    $result = app(InventoryService::class)->reverseGrnInventory($grn->fresh());

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('no journal entry of its own')
        ->and($grn->fresh()->status)->toBe('posted')
        ->and((float) CurrentStockByBatch::where('product_id', $this->product->id)->sum('quantity_on_hand'))->toBe(100.0);
});

it('refuses to reverse a GRN whose batch a stock adjustment has revalued', function () {
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 100,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 100,
        'extended_value' => 9200,
        'quantity_received' => 100,
        'quantity_accepted' => 100,
        'unit_cost' => 92,
        'total_cost' => 9200,
    ]);

    $inventoryService = app(InventoryService::class);
    $inventoryService->postGrnToInventory($grn->fresh());

    $receipt = StockMovement::where('movement_type', 'grn')->sole();

    // The zero-quantity movement a cost correction leaves on the batch.
    StockMovement::create([
        'movement_type' => 'adjustment',
        'reference_type' => StockAdjustment::class,
        'reference_id' => 1,
        'movement_date' => now()->toDateString(),
        'product_id' => $this->product->id,
        'stock_batch_id' => $receipt->stock_batch_id,
        'warehouse_id' => $this->warehouse->id,
        'quantity' => 0,
        'uom_id' => $this->uom->id,
        'unit_cost' => 80,
        'total_value' => 0,
        'created_by' => User::factory()->create()->id,
    ]);

    $result = $inventoryService->reverseGrnInventory($grn->fresh());

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('revalued')
        ->and($grn->fresh()->status)->toBe('posted');
});

function postedGrnForReversal(object $test, float $quantity = 100, float $unitCost = 92): GoodsReceiptNote
{
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $test->supplier->id,
        'warehouse_id' => $test->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $test->product->id,
        'stock_uom_id' => $test->uom->id,
        'purchase_uom_id' => $test->uom->id,
        'qty_in_purchase_uom' => $quantity,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => $quantity,
        'extended_value' => $quantity * $unitCost,
        'fmr_allowance' => 0,
        'quantity_received' => $quantity,
        'quantity_accepted' => $quantity,
        'unit_cost' => $unitCost,
        'total_cost' => $quantity * $unitCost,
    ]);

    expect(app(InventoryService::class)->postGrnToInventory($grn->fresh())['success'])->toBeTrue();

    return $grn->fresh();
}

function grnReversalPermission(object $test, bool $grant = true): void
{
    foreach (['goods-receipt-note-list', 'goods-receipt-note-reverse'] as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    $test->user = auth()->user();
    $test->user->givePermissionTo('goods-receipt-note-list');

    if ($grant) {
        $test->user->givePermissionTo('goods-receipt-note-reverse');
    }
}

it('shows an enabled Reverse GRN button on a posted GRN to a user with the reverse permission', function () {
    grnReversalPermission($this);
    $grn = postedGrnForReversal($this);

    $this->get(route('goods-receipt-notes.show', $grn))
        ->assertSuccessful()
        ->assertSee('Reverse GRN')
        ->assertDontSee('Only a posted GRN');

    expect(app(InventoryService::class)->grnReversalRefusal($grn))->toBeNull();
});

it('hides the Reverse GRN button without the reverse permission', function () {
    grnReversalPermission($this, grant: false);
    $grn = postedGrnForReversal($this);

    $this->get(route('goods-receipt-notes.show', $grn))
        ->assertSuccessful()
        ->assertDontSee('Reverse GRN');
});

it('disables the Reverse GRN button and says why once the received stock has been used', function () {
    grnReversalPermission($this);
    $grn = postedGrnForReversal($this);

    CurrentStockByBatch::query()->where('product_id', $this->product->id)->update(['quantity_on_hand' => 40]);

    $response = $this->get(route('goods-receipt-notes.show', $grn))->assertSuccessful();

    $response->assertSee('Reverse GRN')->assertSee('has already been issued, sold or adjusted');
    expect(app(InventoryService::class)->grnReversalRefusal($grn))->toContain('has 40 of the 100 received');
});

it('reverses a posted GRN from the page after password confirmation and restores stock and ledgers', function () {
    grnReversalPermission($this);

    $stockBefore = (float) CurrentStock::query()->where('product_id', $this->product->id)->sum('quantity_on_hand');
    $grn = postedGrnForReversal($this);

    $this->post(route('goods-receipt-notes.reverse', $grn), ['password' => 'password'])
        ->assertRedirect(route('goods-receipt-notes.show', $grn))
        ->assertSessionHas('success');

    expect($grn->fresh()->status)->toBe('reversed')
        ->and($grn->fresh()->reversed_at)->not->toBeNull()
        ->and((float) CurrentStock::query()->where('product_id', $this->product->id)->sum('quantity_on_hand'))->toBe($stockBefore)
        ->and((float) InventoryLedgerEntry::query()->where('product_id', $this->product->id)->sum('debit_qty'))
        ->toBe((float) InventoryLedgerEntry::query()->where('product_id', $this->product->id)->sum('credit_qty'))
        ->and((float) DB::table('journal_entry_details as d')
            ->join('journal_entries as e', 'e.id', '=', 'd.journal_entry_id')
            ->where('e.status', 'posted')
            ->selectRaw('SUM(d.debit) - SUM(d.credit) as net')
            ->value('net'))->toBe(0.0);
});

it('refuses to reverse with a wrong password or when the stock is already used', function () {
    grnReversalPermission($this);
    $grn = postedGrnForReversal($this);

    $this->post(route('goods-receipt-notes.reverse', $grn), ['password' => 'wrong'])
        ->assertSessionHas('error');
    expect($grn->fresh()->status)->toBe('posted');

    CurrentStockByBatch::query()->where('product_id', $this->product->id)->update(['quantity_on_hand' => 10]);

    $this->post(route('goods-receipt-notes.reverse', $grn), ['password' => 'password'])
        ->assertSessionHas('error');
    expect($grn->fresh()->status)->toBe('posted');
});

it('raises a draft ledger row for a posted GRN with the supplier, invoice details and the 2142 amount', function () {
    $grn = postedGrnForReversal($this);
    $grn->update(['supplier_invoice_number' => 'INV-55', 'supplier_invoice_date' => now()->subDay()->toDateString()]);
    LedgerRegister::query()->delete();
    $entry = app(LedgerRegisterService::class)->createDraftForGrn($grn->fresh());

    expect($entry->supplier_id)->toBe($this->supplier->id)
        ->and($entry->document_type)->toBe(DocumentType::Dr)
        ->and($entry->document_number)->toBe('INV-55')
        ->and($entry->transaction_date->toDateString())->toBe(now()->subDay()->toDateString())
        ->and((float) $entry->invoice_amount)->toBe(9200.0)
        ->and($entry->isPosted())->toBeFalse()
        ->and($entry->goods_receipt_note_id)->toBe($grn->id);

    expect(app(LedgerRegisterService::class)->createDraftForGrn($grn->fresh())->id)->toBe($entry->id)
        ->and(LedgerRegister::where('goods_receipt_note_id', $grn->id)->count())->toBe(1);
});

it('removes the draft ledger row when the GRN is reversed', function () {
    $grn = postedGrnForReversal($this);
    expect(LedgerRegister::where('goods_receipt_note_id', $grn->id)->count())->toBe(1);

    app(InventoryService::class)->reverseGrnInventory($grn->fresh());

    expect(LedgerRegister::where('goods_receipt_note_id', $grn->id)->count())->toBe(0);
});

function ensureLedgerPostingAccounts(object $test): void
{
    // The ledger register books to cost center 1 (Finance & Accounting).
    if (! DB::table('cost_centers')->where('id', 1)->exists()) {
        DB::table('cost_centers')->insert(['id' => 1, 'code' => 'CC001', 'name' => 'Finance & Accounting', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    foreach (['1171' => 'HBL Main Account', '5210' => 'Admin Expenses', '4240' => 'ZA Incentive Income', '1112' => 'Pending Claims Debtors'] as $code => $name) {
        ChartOfAccount::firstOrCreate(['account_code' => $code], [
            'account_type_id' => $test->inventoryAccount->account_type_id,
            'currency_id' => $test->inventoryAccount->currency_id,
            'account_name' => $name,
            'normal_balance' => 'debit',
            'is_active' => true,
        ]);
    }
}

it('reverses the posted ledger invoice row together with the GRN', function () {
    ensureLedgerPostingAccounts($this);
    grnReversalPermission($this);
    $grn = postedGrnForReversal($this);
    $grn->update(['supplier_invoice_number' => 'BLK-1']);

    $row = LedgerRegister::where('goods_receipt_note_id', $grn->id)->first();
    expect(app(LedgerRegisterService::class)->postEntry($row)['success'])->toBeTrue();
    $invoiceEntryId = (int) $row->fresh()->journal_entry_id;

    expect(app(InventoryService::class)->grnReversalRefusal($grn->fresh()))->toBeNull();

    $this->post(route('goods-receipt-notes.reverse', $grn), ['password' => 'password'])->assertSessionHas('success');

    expect($grn->fresh()->status)->toBe('reversed')
        ->and(LedgerRegister::where('goods_receipt_note_id', $grn->id)->count())->toBe(0)
        ->and(JournalEntry::where('reverses_entry_id', $invoiceEntryId)->where('status', 'posted')->exists())->toBeTrue()
        ->and(JournalEntry::where('reverses_entry_id', $grn->journal_entry_id)->where('status', 'posted')->exists())->toBeTrue();
});

it('blocks reversing a GRN whose invoice was posted by hand under the same invoice number', function () {
    ensureLedgerPostingAccounts($this);
    $grn = postedGrnForReversal($this);
    $grn->update(['supplier_invoice_number' => 'HAND-9']);
    LedgerRegister::where('goods_receipt_note_id', $grn->id)->delete();

    $manual = LedgerRegister::create([
        'supplier_id' => $this->supplier->id, 'transaction_date' => now()->toDateString(), 'document_type' => 'DR',
        'document_number' => 'HAND-9', 'invoice_amount' => 9200,
    ]);
    app(LedgerRegisterService::class)->postEntry($manual);

    expect(app(InventoryService::class)->grnReversalRefusal($grn->fresh()))->toContain('HAND-9');
});

it('raises a draft for each part of one invoice delivered in parts, so every part reaches the supplier ledger', function () {
    $postPart = function (float $quantity): GoodsReceiptNote {
        $grn = GoodsReceiptNote::factory()->create([
            'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'status' => 'draft',
            'receipt_date' => now(), 'supplier_invoice_number' => 'SPLIT-1',
        ]);
        $grn->items()->create([
            'line_no' => 1, 'product_id' => $this->product->id, 'stock_uom_id' => $this->uom->id, 'purchase_uom_id' => $this->uom->id,
            'qty_in_purchase_uom' => $quantity, 'uom_conversion_factor' => 1, 'qty_in_stock_uom' => $quantity, 'extended_value' => $quantity * 10,
            'quantity_received' => $quantity, 'quantity_accepted' => $quantity, 'unit_cost' => 10, 'total_cost' => $quantity * 10,
        ]);

        expect(app(InventoryService::class)->postGrnToInventory($grn->fresh())['success'])->toBeTrue();

        return $grn->fresh();
    };

    $first = $postPart(10);
    $second = $postPart(5);

    $drafts = LedgerRegister::whereIn('goods_receipt_note_id', [$first->id, $second->id])->orderBy('id')->get();

    expect($drafts)->toHaveCount(2)
        ->and($drafts[0]->document_number)->toBe('SPLIT-1')
        ->and((float) $drafts[0]->invoice_amount)->toBe(100.0)
        ->and($drafts[1]->document_number)->toBe("SPLIT-1 / {$second->grn_number}")
        ->and((float) $drafts[1]->invoice_amount)->toBe(50.0);
});

it('lists ledger rows already entered under the GRN invoice number and raises no second invoice row', function () {
    grnReversalPermission($this);

    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'status' => 'draft',
        'receipt_date' => now(), 'supplier_invoice_number' => 'MATCH-77',
    ]);
    $grn->items()->create([
        'line_no' => 1, 'product_id' => $this->product->id, 'stock_uom_id' => $this->uom->id, 'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 10, 'uom_conversion_factor' => 1, 'qty_in_stock_uom' => 10, 'extended_value' => 1000,
        'quantity_received' => 10, 'quantity_accepted' => 10, 'unit_cost' => 100, 'total_cost' => 1000,
    ]);

    LedgerRegister::create([
        'supplier_id' => $this->supplier->id, 'transaction_date' => now()->toDateString(), 'document_type' => 'DR',
        'document_number' => 'MATCH-77', 'invoice_amount' => 1000, 'posted_at' => now(),
    ]);
    LedgerRegister::create([
        'supplier_id' => $this->supplier->id, 'transaction_date' => now()->toDateString(), 'document_type' => 'DZ',
        'document_number' => 'MATCH-77', 'online_amount' => 400,
    ]);
    LedgerRegister::create([
        'supplier_id' => Supplier::factory()->create()->id, 'transaction_date' => now()->toDateString(), 'document_type' => 'DR',
        'document_number' => 'MATCH-77', 'invoice_amount' => 5,
    ]);

    expect(app(InventoryService::class)->postGrnToInventory($grn->fresh())['success'])->toBeTrue()
        ->and(LedgerRegister::where('goods_receipt_note_id', $grn->id)->count())->toBe(0)
        ->and($grn->fresh()->matchingLedgerEntries())->toHaveCount(2);

    $this->get(route('goods-receipt-notes.show', $grn))
        ->assertSuccessful()
        ->assertSee('Already in the Ledger Register under invoice no. MATCH-77')
        ->assertSee('Invoices')
        ->assertSee('Online')
        ->assertSee('400.00')
        ->assertSee('No second draft row was raised');
});

it('saves nothing when a step of posting fails: the Ledger Register step rolls the whole post back', function () {
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->warehouse->id, 'status' => 'draft', 'receipt_date' => now(),
    ]);
    $grn->items()->create([
        'line_no' => 1, 'product_id' => $this->product->id, 'stock_uom_id' => $this->uom->id, 'purchase_uom_id' => $this->uom->id,
        'qty_in_purchase_uom' => 10, 'uom_conversion_factor' => 1, 'qty_in_stock_uom' => 10, 'extended_value' => 1000,
        'quantity_received' => 10, 'quantity_accepted' => 10, 'unit_cost' => 100, 'total_cost' => 1000,
    ]);

    $counts = fn () => [
        DB::table('stock_batches')->count(), DB::table('stock_movements')->count(), DB::table('stock_ledger_entries')->count(),
        DB::table('stock_valuation_layers')->count(), DB::table('current_stock_by_batch')->count(), DB::table('inventory_ledger_entries')->count(),
        DB::table('journal_entries')->count(), DB::table('journal_entry_details')->count(), DB::table('supplier_ledger_registers')->count(),
    ];
    $before = $counts();

    $this->mock(LedgerRegisterService::class, fn ($mock) => $mock->shouldReceive('createDraftForGrn')->andThrow(new RuntimeException('ledger step failed')));

    $result = app(InventoryService::class)->postGrnToInventory($grn->fresh());

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('ledger step failed')
        ->and($grn->fresh()->status)->toBe('draft')
        ->and($grn->fresh()->journal_entry_id)->toBeNull()
        ->and($counts())->toBe($before);
});

it('keeps the GRN posted and untouched when a step of reversing fails', function () {
    $grn = postedGrnForReversal($this);

    $counts = fn () => [
        DB::table('stock_movements')->count(), DB::table('stock_ledger_entries')->count(), DB::table('inventory_ledger_entries')->count(),
        DB::table('journal_entries')->count(), DB::table('supplier_ledger_registers')->whereNull('deleted_at')->count(),
        (float) DB::table('current_stock_by_batch')->sum('quantity_on_hand'),
    ];
    $before = $counts();

    $this->mock(LedgerRegisterService::class, fn ($mock) => $mock->shouldReceive('discardDraftForGrn')->andThrow(new RuntimeException('discard failed')));

    $result = app(InventoryService::class)->reverseGrnInventory($grn->fresh());

    expect($result['success'])->toBeFalse()
        ->and($grn->fresh()->status)->toBe('posted')
        ->and($grn->fresh()->reversed_at)->toBeNull()
        ->and($counts())->toBe($before);
});

it('posts a carton-mode GRN with one correct inventory ledger entry per line and never duplicates it', function () {
    $supplier = Supplier::factory()->create(['qty_entry_mode' => 'carton']);
    $icybr = Product::factory()->create(['supplier_id' => $supplier->id, 'pieces_per_carton' => 120, 'units_per_piece' => 15]);
    $wiwat = Product::factory()->create(['supplier_id' => $supplier->id, 'pieces_per_carton' => 120, 'units_per_piece' => 20]);

    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
    ]);

    $converter = app(CartonConversionService::class);

    foreach ([[$icybr, 2, 10163.58], [$wiwat, 3, 10561.70]] as $line => [$product, $cartons, $rate]) {
        $result = $converter->convert($product, $cartons, 0, $rate);

        $grn->items()->create([
            'line_no' => $line + 1,
            'product_id' => $product->id,
            'stock_uom_id' => $this->uom->id,
            'purchase_uom_id' => $this->uom->id,
            'qty_in_purchase_uom' => $cartons,
            'uom_conversion_factor' => 120,
            'qty_in_stock_uom' => $result['pieces'],
            'entered_cartons' => $cartons,
            'entered_loose_pieces' => 0,
            'rate_per_th' => $rate,
            'extended_value' => $result['total'],
            'quantity_received' => $result['pieces'],
            'quantity_accepted' => $result['pieces'],
            'unit_cost' => $result['unit_cost'],
            'total_cost' => round($result['pieces'] * $result['unit_cost'], 4),
        ]);
    }

    app(InventoryService::class)->postGrnToInventory($grn->fresh());

    $entries = InventoryLedgerEntry::where('goods_receipt_note_id', $grn->id)->orderBy('product_id')->get();

    expect($entries)->toHaveCount(2)
        ->and((float) $entries[0]->debit_qty)->toBe(240.0)
        ->and((float) $entries[0]->running_balance)->toBe(240.0)
        ->and((float) $entries[0]->total_value)->toBe(36588.89)
        ->and((float) $entries[1]->debit_qty)->toBe(360.0)
        ->and((float) $entries[1]->running_balance)->toBe(360.0)
        ->and((float) CurrentStock::where('product_id', $icybr->id)->sum('quantity_on_hand'))->toBe(240.0);

    try {
        app(InventoryService::class)->postGrnToInventory($grn->fresh());
    } catch (Throwable) {
    }

    expect(InventoryLedgerEntry::where('goods_receipt_note_id', $grn->id)->count())->toBe(2);
});

it('credits an invoice-totals GRN to the supplier at the invoice net payable, withholding tax and other charges included', function () {
    $lines = app(GrnInvoiceTotalsService::class)->buildLines([
        ['product_id' => $this->product->id, 'units' => 100, 'net_value' => 10000, 'sales_tax_value' => 1800, 'uom_conversion_factor' => 1],
    ], ['fmr_amount' => 48, 'withholding_tax' => 11.80, 'other_charges' => 5, 'net_payable' => 11816.80]);

    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'status' => 'draft',
        'receipt_date' => now(),
        'invoice_type' => 'UPFL',
        'fmr_amount' => 48,
        'invoice_withholding_tax' => 11.80,
        'invoice_other_charges' => 5,
        'invoice_net_payable' => 11816.80,
    ]);

    $line = $lines[0];
    $grn->items()->create([
        'line_no' => 1,
        'product_id' => $this->product->id,
        'stock_uom_id' => $this->uom->id,
        'purchase_uom_id' => $this->uom->id,
        'total_cost' => round($line['quantity_accepted'] * $line['unit_cost'], 4),
        ...Arr::only($line, ['qty_in_purchase_uom', 'uom_conversion_factor', 'qty_in_stock_uom', 'unit_price_per_case', 'extended_value', 'discount_value', 'fmr_allowance', 'discounted_value_before_tax', 'sales_tax_value', 'other_charges', 'withholding_tax', 'total_value_with_taxes', 'quantity_received', 'quantity_accepted', 'unit_cost']),
    ]);

    expect(app(InventoryService::class)->postGrnToInventory($grn->fresh())['success'])->toBeTrue();

    $details = JournalEntry::find($grn->fresh()->journal_entry_id)->details;

    // Stock: value with taxes and charges, before FMR = 10,000 + 48 + 1,800 + 11.80 + 5.
    expect((float) $details->firstWhere('chart_of_account_id', $this->inventoryAccount->id)->debit)->toBe(11864.80)
        ->and((float) $details->firstWhere('chart_of_account_id', $this->fmrAllowanceAccount->id)->credit)->toBe(48.00)
        ->and((float) $details->firstWhere('chart_of_account_id', $this->receivedNotBilledAccount->id)->credit)->toBe(11816.80)
        ->and($details->firstWhere('chart_of_account_id', $this->roundOffAccount->id))->toBeNull();
});
