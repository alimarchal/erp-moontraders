<?php

use App\Models\AccountingPeriod;
use App\Models\AccountType;
use App\Models\ChartOfAccount;
use App\Models\CostCenter;
use App\Models\Currency;
use App\Models\CurrentStockByBatch;
use App\Models\Customer;
use App\Models\CustomerEmployeeAccount;
use App\Models\CustomerEmployeeAccountTransaction;
use App\Models\Employee;
use App\Models\JournalEntryDetail;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\StockValuationLayer;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CustomerBalanceTransferService;
use App\Services\GoodsReturnService;
use App\Services\StockAdjustmentService;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

/*
 * Goods taken back from a shop that did not pay: the stock comes back into the chosen warehouse at the
 * batch's cost, and the shop's balance with that salesman goes down by the sale value of the goods.
 */

beforeEach(function () {
    $this->admin = User::factory()->create(['is_super_admin' => 'Yes']);
    $this->actingAs($this->admin);

    $currency = Currency::factory()->base()->create();
    $asset = AccountType::create(['type_name' => 'Asset', 'report_group' => 'BalanceSheet']);
    $income = AccountType::create(['type_name' => 'Income', 'report_group' => 'IncomeStatement']);
    $expense = AccountType::create(['type_name' => 'Expense', 'report_group' => 'IncomeStatement']);

    $account = fn (string $code, string $name, AccountType $type, string $normal) => ChartOfAccount::create([
        'account_code' => $code, 'account_name' => $name, 'account_type_id' => $type->id,
        'currency_id' => $currency->id, 'is_active' => true, 'normal_balance' => $normal,
    ]);
    $this->debtors = $account('1111', 'Debtors', $asset, 'debit');
    $this->stockInHand = $account('1151', 'Stock In Hand', $asset, 'debit');
    $this->sales = $account('4110', 'Sales', $income, 'credit');
    $this->cogs = $account('5111', 'Cost of Goods Sold', $expense, 'debit');

    CostCenter::create(['code' => 'CC006', 'name' => 'Warehouse & Inventory', 'is_active' => true]);
    AccountingPeriod::create(['name' => 'Test Period', 'start_date' => now()->subYear()->toDateString(), 'end_date' => now()->addYear()->toDateString(), 'status' => 'open']);

    $this->supplier = Supplier::factory()->create();
    $this->uom = Uom::factory()->create();
    $this->warehouse = Warehouse::factory()->create(['disabled' => false]);
    $this->product = Product::factory()->create(['supplier_id' => $this->supplier->id, 'uom_id' => $this->uom->id]);
    $this->batch = StockBatch::factory()->create(['product_id' => $this->product->id, 'status' => 'active', 'unit_cost' => 300, 'selling_price' => 400]);
    goodsReturnStockFor($this->batch, $this->warehouse, 20);

    $this->salesman = Employee::factory()->create(['name' => 'Shayan Shah', 'supplier_id' => $this->supplier->id, 'is_active' => true]);
    $this->shop = Customer::factory()->create(['customer_name' => 'Madina Store']);
    $this->shopAccount = CustomerEmployeeAccount::create([
        'account_number' => 'ACC-G00001', 'customer_id' => $this->shop->id, 'employee_id' => $this->salesman->id,
        'opened_date' => now()->subMonth(), 'status' => 'active', 'created_by' => $this->admin->id,
    ]);
    goodsReturnOwes($this, 10000);
});

/**
 * A receipt layer and the stock row a GRN would have left for this batch in this warehouse.
 */
function goodsReturnStockFor(StockBatch $batch, Warehouse $warehouse, float $quantity, ?float $remaining = null): void
{
    $remaining ??= $quantity;
    $receipt = StockMovement::create([
        'movement_type' => 'grn', 'reference_type' => 'App\\Models\\GoodsReceiptNote', 'reference_id' => $batch->id,
        'movement_date' => now()->toDateString(), 'product_id' => $batch->product_id, 'stock_batch_id' => $batch->id,
        'warehouse_id' => $warehouse->id, 'quantity' => $quantity, 'uom_id' => test()->uom->id, 'unit_cost' => 300,
        'total_value' => $quantity * 300, 'created_by' => test()->admin->id,
    ]);
    StockValuationLayer::create([
        'product_id' => $batch->product_id, 'warehouse_id' => $warehouse->id, 'stock_batch_id' => $batch->id,
        'stock_movement_id' => $receipt->id, 'receipt_date' => now()->toDateString(), 'quantity_received' => $quantity,
        'quantity_remaining' => $remaining, 'unit_cost' => 300, 'total_value' => $quantity * 300, 'value_remaining' => $remaining * 300,
        'priority_order' => 99, 'is_depleted' => $remaining <= 0,
    ]);
    CurrentStockByBatch::create([
        'product_id' => $batch->product_id, 'warehouse_id' => $warehouse->id, 'stock_batch_id' => $batch->id,
        'quantity_on_hand' => $remaining, 'unit_cost' => 300, 'total_value' => $remaining * 300, 'selling_price' => 400,
        'status' => $remaining > 0 ? 'active' : 'depleted',
    ]);
}

function goodsReturnOwes(object $t, float $amount): void
{
    CustomerEmployeeAccountTransaction::create([
        'customer_employee_account_id' => $t->shopAccount->id, 'transaction_date' => now()->toDateString(),
        'transaction_type' => $amount >= 0 ? 'credit_sale' : 'recovery_cash', 'debit' => max($amount, 0), 'credit' => max(-$amount, 0),
        'description' => 'Test entry', 'created_by' => $t->admin->id,
    ]);
}

/** @return array<string, mixed> */
function goodsReturn(object $t, array $line = [], array $data = []): array
{
    return $data + [
        'adjustment_date' => now()->toDateString(),
        'warehouse_id' => $t->warehouse->id,
        'customer_id' => $t->shop->id,
        'employee_id' => $t->salesman->id,
        'reason' => 'Shop did not pay',
        'items' => [$line + ['product_id' => $t->product->id, 'stock_batch_id' => $t->batch->id, 'quantity' => 5, 'rate' => 400]],
    ];
}

function goodsReturnGlBalance(ChartOfAccount $account): float
{
    return round((float) JournalEntryDetail::where('chart_of_account_id', $account->id)->sum('debit') - (float) JournalEntryDetail::where('chart_of_account_id', $account->id)->sum('credit'), 2);
}

function goodsReturnPost(StockAdjustment $adjustment): array
{
    return app(StockAdjustmentService::class)->postAdjustment($adjustment->fresh('items'));
}

it('drafts a goods return at batch cost with the sale value from the rates', function () {
    $adjustment = app(GoodsReturnService::class)->draft(goodsReturn($this), $this->admin);
    $line = $adjustment->items->first();

    expect($adjustment->adjustment_type)->toBe('goods_return')
        ->and($adjustment->status)->toBe('draft')
        ->and($adjustment->customer_id)->toBe($this->shop->id)
        ->and($adjustment->employee_id)->toBe($this->salesman->id)
        ->and((float) $adjustment->sale_value)->toBe(2000.0)
        ->and((float) $line->system_quantity)->toBe(20.0)
        ->and((float) $line->actual_quantity)->toBe(25.0)
        ->and((float) $line->adjustment_quantity)->toBe(5.0)
        ->and((float) $line->unit_cost)->toBe(300.0)
        ->and((float) $line->adjustment_value)->toBe(1500.0)
        ->and((float) $line->sale_rate)->toBe(400.0)
        ->and($line->uom_id)->toBe($this->uom->id);
});

it('puts the stock back, credits the shop and writes the four journal lines when posted', function () {
    $adjustment = app(GoodsReturnService::class)->draft(goodsReturn($this), $this->admin);

    $result = goodsReturnPost($adjustment);

    expect($result['success'])->toBeTrue($result['message']);
    $adjustment->refresh();

    expect((float) CurrentStockByBatch::where('stock_batch_id', $this->batch->id)->where('warehouse_id', $this->warehouse->id)->value('quantity_on_hand'))->toBe(25.0)
        ->and((float) StockValuationLayer::where('stock_batch_id', $this->batch->id)->sum('quantity_remaining'))->toBe(25.0)
        ->and(goodsReturnGlBalance($this->stockInHand))->toBe(1500.0)
        ->and(goodsReturnGlBalance($this->cogs))->toBe(-1500.0)
        ->and(goodsReturnGlBalance($this->sales))->toBe(2000.0)
        ->and(goodsReturnGlBalance($this->debtors))->toBe(-2000.0)
        ->and(app(CustomerBalanceTransferService::class)->balance($this->shop->id, $this->salesman->id))->toBe(8000.0);

    $credit = $adjustment->customerTransaction;
    expect($adjustment->status)->toBe('posted')
        ->and($credit->transaction_type)->toBe('return_credit')
        ->and((float) $credit->credit)->toBe(2000.0)
        ->and($credit->reference_number)->toBe($adjustment->adjustment_number)
        ->and($credit->description)->toContain('Goods taken back')->toContain('Shop did not pay')
        ->and($adjustment->journalEntry->reference)->toBe($adjustment->adjustment_number);
});

it('credits only this shop\'s account with this salesman and checks the value against that account alone', function () {
    $otherSalesman = Employee::factory()->create(['supplier_id' => $this->supplier->id, 'is_active' => true]);
    $otherShop = Customer::factory()->create();
    foreach ([[$this->shop, $otherSalesman, 50000, 'ACC-G00010'], [$otherShop, $this->salesman, 7000, 'ACC-G00011']] as [$shop, $salesman, $amount, $number]) {
        $account = CustomerEmployeeAccount::create([
            'account_number' => $number, 'customer_id' => $shop->id, 'employee_id' => $salesman->id,
            'opened_date' => now()->subMonth(), 'status' => 'active', 'created_by' => $this->admin->id,
        ]);
        CustomerEmployeeAccountTransaction::create([
            'customer_employee_account_id' => $account->id, 'transaction_date' => now()->toDateString(),
            'transaction_type' => 'credit_sale', 'debit' => $amount, 'credit' => 0, 'description' => 'Sale', 'created_by' => $this->admin->id,
        ]);
    }
    $balances = app(CustomerBalanceTransferService::class);

    expect(fn () => app(GoodsReturnService::class)->draft(goodsReturn($this, ['quantity' => 30]), $this->admin))
        ->toThrow(ValidationException::class);

    $result = goodsReturnPost(app(GoodsReturnService::class)->draft(goodsReturn($this), $this->admin));

    expect($result['success'])->toBeTrue($result['message'])
        ->and($balances->balance($this->shop->id, $this->salesman->id))->toBe(8000.0)
        ->and($balances->balance($this->shop->id, $otherSalesman->id))->toBe(50000.0)
        ->and($balances->balance($otherShop->id, $this->salesman->id))->toBe(7000.0);
});

it('refuses goods worth more than the shop owes that salesman', function () {
    expect(fn () => app(GoodsReturnService::class)->draft(goodsReturn($this, ['quantity' => 30, 'rate' => 400]), $this->admin))
        ->toThrow(ValidationException::class);

    expect(StockAdjustment::count())->toBe(0);
});

it('refuses to post when the balance dropped below the value after the draft', function () {
    $adjustment = app(GoodsReturnService::class)->draft(goodsReturn($this, ['quantity' => 20]), $this->admin);
    goodsReturnOwes($this, -5000);

    $result = goodsReturnPost($adjustment);

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('5,000.00')
        ->and($adjustment->fresh()->status)->toBe('draft')
        ->and((float) CurrentStockByBatch::where('stock_batch_id', $this->batch->id)->value('quantity_on_hand'))->toBe(20.0)
        ->and(JournalEntryDetail::count())->toBe(0)
        ->and(app(CustomerBalanceTransferService::class)->balance($this->shop->id, $this->salesman->id))->toBe(5000.0);
});

it('brings a depleted batch back to life', function () {
    $depleted = StockBatch::factory()->create(['product_id' => $this->product->id, 'status' => 'depleted', 'is_active' => false, 'unit_cost' => 300, 'selling_price' => 400]);
    goodsReturnStockFor($depleted, $this->warehouse, 10, 0);

    $adjustment = app(GoodsReturnService::class)->draft(goodsReturn($this, ['stock_batch_id' => $depleted->id, 'quantity' => 2]), $this->admin);
    expect(goodsReturnPost($adjustment)['success'])->toBeTrue();

    expect($depleted->fresh()->status)->toBe('active')
        ->and(CurrentStockByBatch::where('stock_batch_id', $depleted->id)->value('status'))->toBe('active')
        ->and((float) CurrentStockByBatch::where('stock_batch_id', $depleted->id)->value('quantity_on_hand'))->toBe(2.0);
});

it('opens the stock row of a batch the chosen warehouse never held', function () {
    $other = Warehouse::factory()->create(['disabled' => false]);

    $adjustment = app(GoodsReturnService::class)->draft(goodsReturn($this, [], ['warehouse_id' => $other->id]), $this->admin);
    expect((float) $adjustment->items->first()->unit_cost)->toBe(300.0)
        ->and((float) $adjustment->items->first()->system_quantity)->toBe(0.0);

    expect(goodsReturnPost($adjustment)['success'])->toBeTrue();

    $row = CurrentStockByBatch::where('stock_batch_id', $this->batch->id)->where('warehouse_id', $other->id)->first();
    expect((float) $row->quantity_on_hand)->toBe(5.0)
        ->and((float) StockValuationLayer::where('stock_batch_id', $this->batch->id)->where('warehouse_id', $other->id)->sum('quantity_remaining'))->toBe(5.0)
        ->and(goodsReturnGlBalance($this->stockInHand))->toBe(1500.0);
});

it('rejects a zero quantity, a negative rate, a batch of another product, and another company\'s salesman', function (array $line, array $data, string $key) {
    $companyUser = User::factory()->create(['supplier_id' => $this->supplier->id]);
    $outsider = Employee::factory()->create(['supplier_id' => Supplier::factory()->create()->id]);
    $otherBatch = StockBatch::factory()->create(['product_id' => Product::factory()->create(['supplier_id' => $this->supplier->id])->id]);

    $data = array_map(fn ($value) => $value === 'OUTSIDER' ? $outsider->id : $value, $data);
    $line = array_map(fn ($value) => $value === 'OTHER_BATCH' ? $otherBatch->id : $value, $line);

    try {
        app(GoodsReturnService::class)->draft(goodsReturn($this, $line, $data), $companyUser);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($key);
    }

    expect(StockAdjustment::count())->toBe(0);
})->with([
    'zero quantity' => [['quantity' => 0], [], 'items.0.quantity'],
    'negative rate' => [['rate' => -1], [], 'items.0.rate'],
    'batch of another product' => [['stock_batch_id' => 'OTHER_BATCH'], [], 'items.0.stock_batch_id'],
    'another company\'s salesman' => [[], ['employee_id' => 'OUTSIDER'], 'employee_id'],
]);

it('takes goods back through the Stock Adjustment screens: save a draft, edit it, then post it', function () {
    $this->withoutVite();

    $this->get(route('stock-adjustments.goods-return.create'))->assertOk()->assertSee('Goods taken back from shop');

    $this->post(route('stock-adjustments.goods-return.store'), goodsReturn($this))->assertSessionHasNoErrors()->assertRedirect();
    $adjustment = StockAdjustment::firstOrFail();
    expect($adjustment->adjustment_type)->toBe('goods_return')->and((float) $adjustment->sale_value)->toBe(2000.0);

    $this->get(route('stock-adjustments.goods-return.edit', $adjustment))->assertOk()->assertSee('Shayan Shah')->assertSee('Shop did not pay');
    $this->put(route('stock-adjustments.goods-return.update', $adjustment), goodsReturn($this, ['quantity' => 4, 'rate' => 450]))->assertSessionHasNoErrors();
    expect((float) $adjustment->fresh()->sale_value)->toBe(1800.0)->and($adjustment->items()->count())->toBe(1);

    $this->get(route('stock-adjustments.show', $adjustment))->assertOk()
        ->assertSee('Goods taken back')->assertSee('Madina Store')->assertSee('Shayan Shah')->assertSee('1,800.00');

    $this->post(route('stock-adjustments.post', $adjustment), ['password' => 'password'])->assertSessionHas('success');

    expect($adjustment->fresh()->status)->toBe('posted')
        ->and(app(CustomerBalanceTransferService::class)->balance($this->shop->id, $this->salesman->id))->toBe(8200.0)
        ->and((float) CurrentStockByBatch::where('stock_batch_id', $this->batch->id)->where('warehouse_id', $this->warehouse->id)->value('quantity_on_hand'))->toBe(24.0);

    $this->get(route('stock-adjustments.show', $adjustment))->assertOk()
        ->assertSeeText('Rs 3,000.00')
        ->assertSeeText('Sales and Debtors go down by the value');
});

it('shows a goods return that is too big as a form error and saves nothing', function () {
    $this->post(route('stock-adjustments.goods-return.store'), goodsReturn($this, ['quantity' => 30]))->assertSessionHasErrors('items');

    expect(StockAdjustment::count())->toBe(0);
});

it('lists the salesman\'s shops with a balance, the company\'s products and every batch of a product', function () {
    $depleted = StockBatch::factory()->create(['product_id' => $this->product->id, 'status' => 'depleted', 'selling_price' => 410]);

    $this->getJson(route('goods-returns.shops', $this->salesman))->assertOk()->assertJsonPath('0.customer_id', $this->shop->id);
    $this->getJson(route('goods-returns.products', $this->salesman))->assertOk()->assertJsonPath('0.id', $this->product->id);
    $this->getJson(route('goods-returns.batches', ['product' => $this->product, 'warehouse_id' => $this->warehouse->id]))->assertOk()
        ->assertJsonCount(2)->assertJsonFragment(['id' => $depleted->id])->assertJsonFragment(['id' => $this->batch->id, 'quantity' => 20.0]);
});

it('does not let a user without the post permission post a goods return', function () {
    Permission::findOrCreate('stock-adjustment-post');
    Permission::findOrCreate('stock-adjustment-create');
    $clerk = User::factory()->create();
    $clerk->givePermissionTo('stock-adjustment-create');

    $adjustment = app(GoodsReturnService::class)->draft(goodsReturn($this), $this->admin);

    $this->actingAs($clerk)->post(route('stock-adjustments.post', $adjustment), ['password' => 'password'])->assertForbidden();
    expect($adjustment->fresh()->status)->toBe('draft');
});
