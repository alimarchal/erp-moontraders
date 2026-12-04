<?php

use App\Enums\DocumentType;
use App\Enums\TicketType;
use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\GoodsIssue;
use App\Models\GoodsIssueItem;
use App\Models\InventoryLedgerEntry;
use App\Models\JournalEntry;
use App\Models\LedgerRegister;
use App\Models\Product;
use App\Models\SalesSettlement;
use App\Models\SalesSettlementBottleSecurity;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Services\DistributionService;
use App\Services\InvestmentSummaryService;
use App\Services\LedgerRegisterService;
use App\Services\SalesSettlementRevertService;
use App\Services\TicketEntryForms;
use Database\Seeders\EmptyBottleSecurityAccountSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * 2160 Empty Bottle Security Payable, where the security customers pay for empty bottles waits for the supplier.
 */
function seedBottleSecurityPayableAccount(): ChartOfAccount
{
    $template = ChartOfAccount::where('account_code', '2111')->firstOrFail();

    return ChartOfAccount::firstOrCreate(['account_code' => LedgerRegisterService::BOTTLE_SECURITY_PAYABLE_CODE], [
        'account_name' => 'Empty Bottle Security Payable', 'account_type_id' => $template->account_type_id,
        'currency_id' => $template->currency_id, 'is_active' => true, 'normal_balance' => 'credit',
    ]);
}

/** Net of debits minus credits on posted journals for one account. */
function bottleGlBalance(string $code): float
{
    return round((float) DB::table('journal_entry_details as line')
        ->join('journal_entries as je', 'je.id', '=', 'line.journal_entry_id')
        ->join('chart_of_accounts as account', 'account.id', '=', 'line.chart_of_account_id')
        ->where('je.status', 'posted')
        ->where('account.account_code', $code)
        ->selectRaw('COALESCE(SUM(line.debit - line.credit), 0) as balance')
        ->value('balance'), 2);
}

/**
 * The fixture's goods issue settled for cash, for a supplier that takes bottle security, with 5 bottles received and
 * 1 refunded at 1,200 (net 4,800) handed in with the day's cash.
 *
 * @return array{fx: array<string, mixed>, settlement: SalesSettlement, supplier: Supplier, salesTotal: float}
 */
function draftBottleSecuritySettlement(): array
{
    $fx = issueFromTwoBatches();
    $settlement = draftSettlementForIssue($fx, 'SETTLE-BOTTLE-0601');
    $supplier = Supplier::findOrFail($fx['issue']->supplier_id);
    $supplier->update(['has_bottle_security' => true, 'bottle_security_rate' => 1200]);
    seedBottleSecurityPayableAccount();

    $customer = Customer::factory()->create();
    SalesSettlementBottleSecurity::create(['sales_settlement_id' => $settlement->id, 'customer_id' => $customer->id, 'entry_type' => 'received', 'bottles' => 5, 'rate' => 1200, 'amount' => 6000]);
    SalesSettlementBottleSecurity::create(['sales_settlement_id' => $settlement->id, 'customer_id' => $customer->id, 'entry_type' => 'refunded', 'bottles' => 1, 'rate' => 1200, 'amount' => 1200]);

    $salesTotal = (float) $settlement->cash_sales_amount;
    $settlement->update(['supplier_id' => $supplier->id, 'cash_collected' => $salesTotal + 4800]);

    return ['fx' => $fx, 'settlement' => $settlement->fresh(), 'supplier' => $supplier, 'salesTotal' => $salesTotal];
}

function supplierAdmin(): User
{
    $names = ['supplier-list', 'supplier-create', 'supplier-edit'];
    foreach ($names as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web'])->syncPermissions($names);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    return $admin;
}

/**
 * A goods issue a settlement form can be saved against.
 *
 * @return array{user: User, supplier: Supplier, goodsIssue: GoodsIssue, product: Product, customer: Customer}
 */
function bottleSecurityStorePrerequisites(bool $takesBottleSecurity): array
{
    $supplier = Supplier::factory()->create(['has_bottle_security' => $takesBottleSecurity, 'bottle_security_rate' => $takesBottleSecurity ? 1200 : 0]);
    $user = User::factory()->create(['is_super_admin' => 'Yes']);
    $employee = Employee::factory()->create(['supplier_id' => $supplier->id]);
    $vehicle = Vehicle::factory()->create(['supplier_id' => $supplier->id]);
    $warehouse = Warehouse::factory()->create();
    $product = Product::factory()->create(['supplier_id' => $supplier->id]);
    $goodsIssue = GoodsIssue::factory()->create([
        'status' => 'issued', 'supplier_id' => $supplier->id, 'employee_id' => $employee->id,
        'vehicle_id' => $vehicle->id, 'warehouse_id' => $warehouse->id, 'issued_by' => $user->id,
    ]);
    GoodsIssueItem::factory()->create([
        'goods_issue_id' => $goodsIssue->id, 'line_no' => 1, 'product_id' => $product->id, 'uom_id' => Uom::factory()->create()->id,
        'quantity_issued' => 10, 'unit_cost' => 50, 'selling_price' => 100, 'total_value' => 1000,
    ]);

    return ['user' => $user, 'supplier' => $supplier, 'goodsIssue' => $goodsIssue, 'product' => $product, 'customer' => Customer::factory()->create()];
}

/** @param  array{goodsIssue: GoodsIssue, product: Product, customer: Customer}  $data */
function bottleSecurityStorePayload(array $data): array
{
    return [
        'settlement_date' => now()->toDateString(),
        'goods_issue_id' => $data['goodsIssue']->id,
        'items' => [[
            'product_id' => $data['product']->id, 'goods_issue_item_id' => null, 'quantity_issued' => 10, 'quantity_sold' => 10,
            'quantity_returned' => 0, 'quantity_shortage' => 0, 'unit_cost' => 50, 'selling_price' => 100, 'batches' => [],
        ]],
        // The browser's amount is never trusted: the server works out bottles x rate itself.
        'bottle_securities' => json_encode([
            ['customer_id' => $data['customer']->id, 'entry_type' => 'received', 'bottles' => 3, 'rate' => 1200, 'amount' => 1, 'notes' => 'New house'],
            ['customer_id' => null, 'entry_type' => 'refunded', 'bottles' => 1, 'rate' => 1200, 'notes' => null],
            ['customer_id' => null, 'entry_type' => 'received', 'bottles' => 0, 'rate' => 1200],
        ]),
        'credit_sales' => [], 'recoveries_entries' => [], 'bank_transfers' => [], 'bank_slips' => [], 'cheques' => [],
        'expenses' => [], 'advance_taxes' => [], 'percentage_expenses' => [],
        'denom_5000' => 0, 'denom_1000' => 0, 'denom_500' => 0, 'denom_100' => 0, 'denom_50' => 0, 'denom_20' => 0, 'denom_10' => 0, 'denom_coins' => 0,
    ];
}

it('switches bottle security on and off from the supplier form and needs a rate when on', function () {
    $admin = supplierAdmin();

    $this->actingAs($admin)->get(route('suppliers.create'))->assertSuccessful()->assertSee('empty bottle security', false);

    $this->actingAs($admin)->post(route('suppliers.store'), ['supplier_name' => 'Water Co', 'has_bottle_security' => '1', 'bottle_security_rate' => ''])
        ->assertSessionHasErrors('bottle_security_rate');

    $this->actingAs($admin)->post(route('suppliers.store'), ['supplier_name' => 'Water Co', 'has_bottle_security' => '1', 'bottle_security_rate' => '1200'])
        ->assertRedirect(route('suppliers.index'));

    $supplier = Supplier::where('supplier_name', 'Water Co')->firstOrFail();
    expect($supplier->has_bottle_security)->toBeTrue()->and((float) $supplier->bottle_security_rate)->toBe(1200.0);

    $this->actingAs($admin)->put(route('suppliers.update', $supplier), ['supplier_name' => 'Water Co', 'has_bottle_security' => '0'])
        ->assertRedirect(route('suppliers.index'));

    expect($supplier->fresh()->has_bottle_security)->toBeFalse();
    expect(Supplier::factory()->create()->fresh()->has_bottle_security)->toBeFalse();
});

it('keeps bottle security lines for a supplier that takes it, with the amount worked out on the server', function () {
    $data = bottleSecurityStorePrerequisites(true);

    $this->actingAs($data['user'])->post(route('sales-settlements.store'), bottleSecurityStorePayload($data))->assertRedirect();

    $settlement = SalesSettlement::latest('id')->firstOrFail();
    $lines = $settlement->bottleSecurities()->orderBy('id')->get();

    expect($lines)->toHaveCount(2)
        ->and((float) $lines[0]->amount)->toBe(3600.0)
        ->and($lines[0]->customer_id)->toBe($data['customer']->id)
        ->and($lines[1]->entry_type)->toBe('refunded')
        ->and($settlement->netBottleSecurity())->toBe(2400.0);
});

it('ignores bottle security lines for a supplier that does not take it', function () {
    $data = bottleSecurityStorePrerequisites(false);

    $this->actingAs($data['user'])->post(route('sales-settlements.store'), bottleSecurityStorePayload($data))->assertRedirect();

    expect(SalesSettlementBottleSecurity::count())->toBe(0);
});

it('rejects a bottle security line with an unknown type', function () {
    $data = bottleSecurityStorePrerequisites(true);
    $payload = bottleSecurityStorePayload($data);
    $payload['bottle_securities'] = json_encode([['entry_type' => 'gift', 'bottles' => 1, 'rate' => 1200]]);

    $this->actingAs($data['user'])->post(route('sales-settlements.store'), $payload)
        ->assertSessionHasErrors('bottle_securities.0.entry_type');
});

it('posts bottle security to 2160, not to sales or excess income, and leaves short/excess at zero', function () {
    ['settlement' => $settlement, 'supplier' => $supplier, 'salesTotal' => $salesTotal] = draftBottleSecuritySettlement();

    $result = app(DistributionService::class)->postSalesSettlement($settlement);
    expect($result['success'])->toBeTrue($result['message'] ?? '');

    $settlement->refresh();
    $journal = JournalEntry::with('details.account')->findOrFail($settlement->journal_entry_id);
    $payableLines = $journal->details->filter(fn ($line) => $line->account?->account_code === '2160');

    expect((float) $payableLines->sum('credit'))->toBe(6000.0)
        ->and((float) $payableLines->sum('debit'))->toBe(1200.0)
        ->and(round((float) $journal->details->sum('debit'), 2))->toBe(round((float) $journal->details->sum('credit'), 2))
        ->and(bottleGlBalance('2160'))->toBe(-4800.0)
        ->and(bottleGlBalance('4250'))->toBe(0.0)
        // Sales stay the goods sold; the salesman's clearing account is settled to zero.
        ->and(bottleGlBalance('4110'))->toBe(-$salesTotal)
        ->and(bottleGlBalance('1123'))->toBe(0.0)
        ->and(app(InvestmentSummaryService::class)->getBottleSecurityPayable($supplier->id, now()->toDateString()))->toBe(4800.0);
});

it('takes the bottle security back out when the settlement is reverted', function () {
    ['settlement' => $settlement, 'supplier' => $supplier] = draftBottleSecuritySettlement();
    expect(app(DistributionService::class)->postSalesSettlement($settlement)['success'])->toBeTrue();

    // The revert box warns that the bottle security goes back out of 2160 with the journal.
    $this->actingAs(User::factory()->create(['is_super_admin' => 'Yes']))
        ->get(route('sales-settlements.show', $settlement))
        ->assertSuccessful()
        ->assertSee('Its empty bottle security (net Rs 4,800.00) comes back out of 2160', false)
        ->assertSee('If the BS ledger line for this month is already posted, post the settlement again', false)
        ->assertDontSee('&amp;#039;', false);

    $result = app(SalesSettlementRevertService::class)->revert($settlement->fresh());

    expect($result['success'])->toBeTrue($result['message'] ?? '')
        ->and(bottleGlBalance('2160'))->toBe(0.0)
        ->and(app(InvestmentSummaryService::class)->getBottleSecurityPayable($supplier->id, now()->toDateString()))->toBe(0.0)
        ->and($settlement->fresh()->bottleSecurities()->count())->toBe(2);
});

it('refuses to post bottle security when the 2160 account is missing', function () {
    ['settlement' => $settlement] = draftBottleSecuritySettlement();
    ChartOfAccount::where('account_code', '2160')->delete();

    $result = app(DistributionService::class)->postSalesSettlement($settlement);

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('2160')
        ->and($settlement->fresh()->status)->toBe('draft');
});

it('hands the month\'s bottle security to the supplier with a BS ledger line without moving the investment', function () {
    ['settlement' => $settlement, 'supplier' => $supplier] = draftBottleSecuritySettlement();
    expect(app(DistributionService::class)->postSalesSettlement($settlement)['success'])->toBeTrue();

    // The other accounts a ledger line can post to.
    $template = ChartOfAccount::where('account_code', '2111')->firstOrFail();
    foreach (['5210', '4240', '1112'] as $code) {
        ChartOfAccount::firstOrCreate(['account_code' => $code], [
            'account_name' => "Account {$code}", 'account_type_id' => $template->account_type_id,
            'currency_id' => $template->currency_id, 'is_active' => true, 'normal_balance' => 'debit',
        ]);
    }

    $summary = app(InvestmentSummaryService::class);
    $today = now()->toDateString();
    $before = $summary->getLedgerAmount($supplier->id, $today) - $summary->getBottleSecurityPayable($supplier->id, $today);
    // The fixture's GRNs already left lines in this supplier's ledger and in 2111.
    $creditorsBefore = bottleGlBalance('2111');
    $balanceBefore = (float) LedgerRegister::where('supplier_id', $supplier->id)->orderByDesc('transaction_date')->orderByDesc('id')->value('balance');

    $entry = LedgerRegister::create([
        'supplier_id' => $supplier->id, 'transaction_date' => $today, 'document_type' => DocumentType::Bs,
        'document_number' => 'BS-TEST', 'online_amount' => 0, 'invoice_amount' => 0, 'expenses_amount' => 0,
        'za_point_five_percent_amount' => 0, 'claim_adjust_amount' => 0, 'bottle_security_amount' => 4800,
    ]);
    LedgerRegister::recalculateBalances($supplier->id);

    $result = app(LedgerRegisterService::class)->postEntry($entry->fresh());

    expect($result['success'])->toBeTrue($result['message'])
        ->and((float) $entry->fresh()->balance)->toBe(round($balanceBefore - 4800, 2))
        ->and(bottleGlBalance('2160'))->toBe(0.0)
        ->and(bottleGlBalance('2111'))->toBe(round($creditorsBefore - 4800, 2))
        ->and($summary->getBottleSecurityPayable($supplier->id, $today))->toBe(0.0)
        ->and($summary->getLedgerAmount($supplier->id, $today) - $summary->getBottleSecurityPayable($supplier->id, $today))->toBe($before);
});

it('shows the bottle security card, summary line and Urdu guide on the settlement pages', function () {
    ['settlement' => $settlement, 'fx' => $fx] = draftBottleSecuritySettlement();
    $user = User::factory()->create(['is_super_admin' => 'Yes']);

    $this->actingAs($user)->get(route('sales-settlements.show', $settlement))
        ->assertSuccessful()
        ->assertSee('data-testid="bottle-security-detail"', false)
        ->assertSee('4,800.00')
        ->assertSee('خالی بوتل سیکیورٹی (نیسلے 19 لیٹر)')
        ->assertSee('php artisan migrate --force');

    $this->actingAs($user)->get(route('sales-settlements.create'))
        ->assertSuccessful()
        ->assertSee('data-bottle-security="1"', false)
        ->assertSee('data-testid="bottle-security-card"', false)
        ->assertSee('summary_bottle_security_row', false);
});

it('shows the saved bottle lines on the edit page and replaces them on update', function () {
    $data = bottleSecurityStorePrerequisites(true);
    $this->actingAs($data['user'])->post(route('sales-settlements.store'), bottleSecurityStorePayload($data))->assertRedirect();
    $settlement = SalesSettlement::latest('id')->firstOrFail();

    $edit = $this->actingAs($data['user'])->get(route('sales-settlements.edit', $settlement))->assertSuccessful();
    expect($edit->viewData('bottleSecuritiesDecoded')->all())->toHaveCount(2)
        ->and($edit->viewData('bottleSecuritiesDecoded')[0]['customer_name'])->toBe($data['customer']->customer_name);

    $payload = bottleSecurityStorePayload($data);
    $payload['bottle_securities'] = json_encode([['customer_id' => $data['customer']->id, 'entry_type' => 'refunded', 'bottles' => 2, 'rate' => 1200]]);
    $this->actingAs($data['user'])->put(route('sales-settlements.update', $settlement), $payload)->assertRedirect();

    $lines = $settlement->bottleSecurities()->get();
    expect($lines)->toHaveCount(1)
        ->and($lines[0]->entry_type)->toBe('refunded')
        ->and((float) $lines[0]->amount)->toBe(2400.0)
        ->and($settlement->fresh()->netBottleSecurity())->toBe(-2400.0);
});

it('rejects a bottle line for a customer that does not exist, on save and on update', function () {
    $data = bottleSecurityStorePrerequisites(true);
    $payload = bottleSecurityStorePayload($data);
    $payload['bottle_securities'] = json_encode([
        ['customer_id' => $data['customer']->id, 'entry_type' => 'received', 'bottles' => 1, 'rate' => 1200],
        ['customer_id' => 999999, 'entry_type' => 'received', 'bottles' => 1, 'rate' => 1200],
    ]);

    $this->actingAs($data['user'])->post(route('sales-settlements.store'), $payload)
        ->assertSessionHasErrors('bottle_securities.1.customer_id')
        ->assertSessionDoesntHaveErrors('bottle_securities.0.customer_id');

    $this->actingAs($data['user'])->post(route('sales-settlements.store'), bottleSecurityStorePayload($data))->assertRedirect();
    $settlement = SalesSettlement::latest('id')->firstOrFail();

    $this->actingAs($data['user'])->put(route('sales-settlements.update', $settlement), $payload)
        ->assertSessionHasErrors('bottle_securities.1.customer_id');
    expect($settlement->bottleSecurities()->count())->toBe(2);
});

it('posts again after a revert with the same bottle security and balanced books', function () {
    ['settlement' => $settlement, 'supplier' => $supplier] = draftBottleSecuritySettlement();
    $distribution = app(DistributionService::class);

    expect($distribution->postSalesSettlement($settlement)['success'])->toBeTrue()
        ->and(app(SalesSettlementRevertService::class)->revert($settlement->fresh())['success'])->toBeTrue();

    $result = $distribution->postSalesSettlement($settlement->fresh());
    $totals = DB::table('journal_entry_details as line')
        ->join('journal_entries as je', 'je.id', '=', 'line.journal_entry_id')
        ->where('je.status', 'posted')
        ->selectRaw('SUM(line.debit) as debit, SUM(line.credit) as credit')
        ->first();

    expect($result['success'])->toBeTrue($result['message'] ?? '')
        ->and(bottleGlBalance('2160'))->toBe(-4800.0)
        ->and(bottleGlBalance('1123'))->toBe(0.0)
        ->and(bottleGlBalance('4250'))->toBe(0.0)
        ->and(round((float) $totals->debit, 2))->toBe(round((float) $totals->credit, 2))
        ->and(app(InvestmentSummaryService::class)->getBottleSecurityPayable($supplier->id, now()->toDateString()))->toBe(4800.0);
});

it('opens the settlement, its print sheet and its edit page without lazy loading, with BF worked out per product', function () {
    ['settlement' => $settlement] = draftBottleSecuritySettlement();
    $user = User::factory()->create(['is_super_admin' => 'Yes']);
    $productId = $settlement->items()->value('product_id');
    $batchId = StockBatch::query()->value('id');
    $bankAccountId = BankAccount::factory()->create()->id;

    // Two lines in every section, so a relation the pages read without eager loading shows up.
    foreach (Customer::factory()->count(2)->create() as $index => $customer) {
        $lineFor = ['sales_settlement_id' => $settlement->id];
        DB::table('sales_settlement_amr_powders')->insert($lineFor + ['product_id' => $productId, 'stock_batch_id' => $batchId, 'quantity' => 1, 'amount' => 1]);
        DB::table('sales_settlement_amr_liquids')->insert($lineFor + ['product_id' => $productId, 'stock_batch_id' => $batchId, 'quantity' => 1, 'amount' => 1]);
        DB::table('sales_settlement_percentage_expenses')->insert($lineFor + ['customer_id' => $customer->id]);
        DB::table('sales_settlement_cheques')->insert($lineFor + ['customer_id' => $customer->id, 'cheque_number' => 'CHQ-'.$index, 'amount' => 1, 'bank_name' => 'Bank', 'bank_account_id' => $bankAccountId]);
        DB::table('sales_settlement_bank_transfers')->insert($lineFor + ['customer_id' => $customer->id, 'bank_account_id' => $bankAccountId, 'amount' => 1]);
    }

    Model::preventLazyLoading();

    try {
        $show = $this->actingAs($user)->get(route('sales-settlements.show', $settlement))->assertSuccessful();
        $this->actingAs($user)->get(route('sales-settlements.show', [$settlement, 'layout' => 'print2']))->assertSuccessful();
        $this->actingAs($user)->get(route('sales-settlements.edit', $settlement))->assertSuccessful();
    } finally {
        Model::preventLazyLoading(false);
    }

    // BF (In): the van's stock for each product before this goods issue's own transfer-in line.
    $issue = $settlement->goodsIssue;
    $expected = $settlement->items->pluck('product_id')->unique()->mapWithKeys(function (int $product) use ($issue) {
        $transferIn = InventoryLedgerEntry::where('goods_issue_id', $issue->id)->where('product_id', $product)
            ->where('vehicle_id', $issue->vehicle_id)->where('transaction_type', InventoryLedgerEntry::TYPE_TRANSFER_IN)->min('id');

        return [$product => $transferIn ? (float) InventoryLedgerEntry::where('product_id', $product)->where('vehicle_id', $issue->vehicle_id)
            ->where('id', '<', $transferIn)->sum(DB::raw('debit_qty - credit_qty')) : 0.0];
    })->all();

    expect($show->viewData('bfMap'))->toBe($expected);
});

it('keeps bottle security off opening balance lines, on the ledger screen and in tickets', function () {
    $supplier = Supplier::factory()->create(['has_bottle_security' => true, 'bottle_security_rate' => 1200]);
    $user = User::factory()->create(['is_super_admin' => 'Yes']);
    $line = ['supplier_id' => $supplier->id, 'transaction_date' => now()->toDateString(), 'bottle_security_amount' => 4800];

    $this->actingAs($user)->post(route('reports.supplier-ledger-register.store'), $line + ['document_type' => DocumentType::Ob->value])
        ->assertSessionHasErrors('bottle_security_amount');
    $this->actingAs($user)->post(route('reports.supplier-ledger-register.store'), $line + ['document_type' => DocumentType::Bs->value])
        ->assertSessionHasNoErrors();

    $ticketRules = TicketEntryForms::rules(TicketType::LedgerEntry);
    expect(Validator::make(['data' => $line + ['document_type' => 'OB']], $ticketRules)->errors()->has('data.bottle_security_amount'))->toBeTrue()
        ->and(Validator::make(['data' => $line + ['document_type' => 'BS']], $ticketRules)->errors()->has('data.bottle_security_amount'))->toBeFalse();
});

it('creates the 2160 account on a freshly seeded chart of accounts', function () {
    seedGrnPostingAccounts();
    $template = ChartOfAccount::where('account_code', '2111')->firstOrFail();
    $currentLiabilities = ChartOfAccount::firstOrCreate(['account_code' => '2100'], [
        'account_name' => 'Current Liabilities', 'account_type_id' => $template->account_type_id,
        'currency_id' => $template->currency_id, 'is_group' => true, 'is_active' => true, 'normal_balance' => 'credit',
    ]);
    ChartOfAccount::where('account_code', '2160')->delete();

    $this->seed(EmptyBottleSecurityAccountSeeder::class);
    $this->seed(EmptyBottleSecurityAccountSeeder::class);

    $accounts = ChartOfAccount::where('account_code', '2160')->get();
    expect($accounts)->toHaveCount(1)
        ->and($accounts[0]->parent_id)->toBe($currentLiabilities->id)
        ->and($accounts[0]->is_group)->toBeFalsy();
});

it('brings back the bottle lines the user had on the form after a failed save', function () {
    $data = bottleSecurityStorePrerequisites(true);
    $flashed = [['customer_id' => $data['customer']->id, 'entry_type' => 'refunded', 'bottles' => 2, 'rate' => 1200, 'notes' => 'Returned after the error']];

    $this->actingAs($data['user'])->withSession(['_old_input' => ['bottle_securities' => $flashed]])
        ->get(route('sales-settlements.create'))
        ->assertSuccessful()
        ->assertSee('Returned after the error');

    $this->actingAs($data['user'])->post(route('sales-settlements.store'), bottleSecurityStorePayload($data))->assertRedirect();
    $settlement = SalesSettlement::latest('id')->firstOrFail();

    // A card the user emptied stays empty instead of showing the saved lines again.
    $this->actingAs($data['user'])->withSession(['_old_input' => ['bottle_securities' => '[]']])
        ->get(route('sales-settlements.edit', $settlement))
        ->assertSuccessful()
        ->assertDontSee('New house');
    $this->flushSession();
    $this->actingAs($data['user'])->get(route('sales-settlements.edit', $settlement))->assertSee('New house');
});
