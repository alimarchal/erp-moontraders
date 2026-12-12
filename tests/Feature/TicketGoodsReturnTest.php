<?php

use App\Enums\TicketStatus;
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
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\StockValuationLayer;
use App\Models\Supplier;
use App\Models\Ticket;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CustomerBalanceTransferService;

/*
 * "Goods Taken Back from Shop" tickets: raising one moves nothing; approving (with the password) creates
 * and posts the goods return adjustment, so the stock comes back and the shop's balance goes down.
 */

beforeEach(function () {
    $this->withoutVite();

    $currency = Currency::factory()->base()->create();
    $asset = AccountType::create(['type_name' => 'Asset', 'report_group' => 'BalanceSheet']);
    $income = AccountType::create(['type_name' => 'Income', 'report_group' => 'IncomeStatement']);
    $expense = AccountType::create(['type_name' => 'Expense', 'report_group' => 'IncomeStatement']);
    foreach ([['1111', 'Debtors', $asset, 'debit'], ['1151', 'Stock In Hand', $asset, 'debit'], ['4110', 'Sales', $income, 'credit'], ['5111', 'Cost of Goods Sold', $expense, 'debit']] as [$code, $name, $type, $normal]) {
        ChartOfAccount::create(['account_code' => $code, 'account_name' => $name, 'account_type_id' => $type->id, 'currency_id' => $currency->id, 'is_active' => true, 'normal_balance' => $normal]);
    }
    CostCenter::create(['code' => 'CC006', 'name' => 'Warehouse & Inventory', 'is_active' => true]);
    AccountingPeriod::create(['name' => 'Test Period', 'start_date' => now()->subYear()->toDateString(), 'end_date' => now()->addYear()->toDateString(), 'status' => 'open']);

    $this->supplier = Supplier::factory()->create(['disabled' => false]);
    $this->admin = User::factory()->create(['is_super_admin' => 'Yes']);
    $this->companyUser = User::factory()->create(['supplier_id' => $this->supplier->id]);
    $this->companyUser->assignRole('company-user');

    $this->uom = Uom::factory()->create();
    $this->warehouse = Warehouse::factory()->create(['disabled' => false, 'warehouse_name' => 'Main Store']);
    $this->product = Product::factory()->create(['supplier_id' => $this->supplier->id, 'uom_id' => $this->uom->id, 'product_name' => 'Zeera Biscuit']);
    $this->otherProduct = Product::factory()->create(['supplier_id' => Supplier::factory()->create()->id, 'uom_id' => $this->uom->id]);
    $this->batch = StockBatch::factory()->create(['product_id' => $this->product->id, 'status' => 'active', 'unit_cost' => 300, 'selling_price' => 400, 'batch_code' => 'B-ZB-01']);

    $receipt = StockMovement::create([
        'movement_type' => 'grn', 'reference_type' => 'App\\Models\\GoodsReceiptNote', 'reference_id' => $this->batch->id,
        'movement_date' => now()->toDateString(), 'product_id' => $this->product->id, 'stock_batch_id' => $this->batch->id,
        'warehouse_id' => $this->warehouse->id, 'quantity' => 20, 'uom_id' => $this->uom->id, 'unit_cost' => 300, 'total_value' => 6000, 'created_by' => $this->admin->id,
    ]);
    StockValuationLayer::create([
        'product_id' => $this->product->id, 'warehouse_id' => $this->warehouse->id, 'stock_batch_id' => $this->batch->id, 'stock_movement_id' => $receipt->id,
        'receipt_date' => now()->toDateString(), 'quantity_received' => 20, 'quantity_remaining' => 20, 'unit_cost' => 300, 'total_value' => 6000, 'value_remaining' => 6000, 'priority_order' => 99,
    ]);
    CurrentStockByBatch::create([
        'product_id' => $this->product->id, 'warehouse_id' => $this->warehouse->id, 'stock_batch_id' => $this->batch->id,
        'quantity_on_hand' => 20, 'unit_cost' => 300, 'total_value' => 6000, 'selling_price' => 400, 'status' => 'active',
    ]);

    $this->salesman = Employee::factory()->create(['name' => 'Shayan Shah', 'supplier_id' => $this->supplier->id, 'is_active' => true]);
    $this->shop = Customer::factory()->create(['customer_name' => 'Madina Store']);
    $this->shopAccount = CustomerEmployeeAccount::create([
        'account_number' => 'ACC-T00009', 'customer_id' => $this->shop->id, 'employee_id' => $this->salesman->id,
        'opened_date' => now()->subMonth(), 'status' => 'active', 'created_by' => $this->admin->id,
    ]);
    CustomerEmployeeAccountTransaction::create([
        'customer_employee_account_id' => $this->shopAccount->id, 'transaction_date' => now()->subWeek()->toDateString(),
        'transaction_type' => 'credit_sale', 'debit' => 10000, 'credit' => 0, 'description' => 'Credit sale', 'created_by' => $this->admin->id,
    ]);
});

/** @return array<string, mixed> */
function goodsReturnTicket(object $t, array $line = [], array $data = []): array
{
    return [
        'type' => 'goods_return',
        'title' => 'Take back unpaid biscuits from Madina Store',
        'goods_return' => $data + [
            'adjustment_date' => now()->toDateString(),
            'warehouse_id' => $t->warehouse->id,
            'customer_id' => $t->shop->id,
            'employee_id' => $t->salesman->id,
            'reason' => 'Shop did not pay',
            'items' => [$line + ['product_id' => $t->product->id, 'stock_batch_id' => $t->batch->id, 'quantity' => 5, 'rate' => 400]],
        ],
    ];
}

function shopBalance(object $t): float
{
    return app(CustomerBalanceTransferService::class)->balance($t->shop->id, $t->salesman->id);
}

it('raises a pending goods return ticket without moving stock or money', function () {
    $this->actingAs($this->companyUser)->post(route('tickets.store'), goodsReturnTicket($this))->assertSessionHasNoErrors();

    $ticket = Ticket::firstOrFail();
    $payload = $ticket->items->first()->payload;

    expect($ticket->status)->toBe(TicketStatus::Pending)
        ->and($ticket->supplier_id)->toBe($this->supplier->id)
        ->and($payload['customer_name'])->toBe('Madina Store')
        ->and((float) $payload['sale_value'])->toBe(2000.0)
        ->and(StockAdjustment::count())->toBe(0)
        ->and(shopBalance($this))->toBe(10000.0);
});

it('creates and posts the goods return when an admin approves with the password', function () {
    $this->actingAs($this->companyUser)->post(route('tickets.store'), goodsReturnTicket($this));
    $ticket = Ticket::firstOrFail();

    $this->actingAs($this->admin)->post(route('tickets.approve', $ticket), ['password' => 'wrong'])->assertSessionHasErrors('password');
    expect(StockAdjustment::count())->toBe(0);

    $this->actingAs($this->admin)->post(route('tickets.approve', $ticket), ['password' => 'password'])->assertSessionHasNoErrors();

    $adjustment = StockAdjustment::firstOrFail();
    $payload = $ticket->fresh()->items->first()->payload;
    expect($ticket->fresh()->status)->toBe(TicketStatus::Approved)
        ->and($adjustment->status)->toBe('posted')
        ->and($adjustment->adjustment_type)->toBe('goods_return')
        ->and($payload['stock_adjustment_id'])->toBe($adjustment->id)
        ->and($payload['stock_adjustment_number'])->toBe($adjustment->adjustment_number)
        ->and($ticket->fresh()->review_remarks)->toContain($adjustment->adjustment_number)
        ->and(shopBalance($this))->toBe(8000.0)
        ->and((float) CurrentStockByBatch::where('stock_batch_id', $this->batch->id)->value('quantity_on_hand'))->toBe(25.0);

    $this->actingAs($this->admin)->get(route('tickets.show', $ticket))->assertOk()
        ->assertSee($adjustment->adjustment_number)->assertSee('Madina Store')->assertSee('Zeera Biscuit')->assertSee('2,000.00');
});

it('refuses to approve when the shop now owes less than the goods are worth', function () {
    $this->actingAs($this->companyUser)->post(route('tickets.store'), goodsReturnTicket($this, ['quantity' => 20]));
    $ticket = Ticket::firstOrFail();

    CustomerEmployeeAccountTransaction::create([
        'customer_employee_account_id' => $this->shopAccount->id, 'transaction_date' => now()->toDateString(),
        'transaction_type' => 'recovery_cash', 'debit' => 0, 'credit' => 5000, 'description' => 'Cash recovery', 'created_by' => $this->admin->id,
    ]);

    $this->actingAs($this->admin)->post(route('tickets.approve', $ticket), ['password' => 'password'])->assertSessionHasErrors();

    expect($ticket->fresh()->status)->toBe(TicketStatus::Pending)
        ->and(StockAdjustment::count())->toBe(0)
        ->and(shopBalance($this))->toBe(5000.0);
});

it('refuses a company user another company\'s product, and goods worth more than the balance, when raising', function () {
    $this->actingAs($this->companyUser)
        ->post(route('tickets.store'), goodsReturnTicket($this, ['product_id' => $this->otherProduct->id]))
        ->assertSessionHasErrors('goods_return.items.0.product_id');

    $this->actingAs($this->companyUser)
        ->post(route('tickets.store'), goodsReturnTicket($this, ['quantity' => 30]))
        ->assertSessionHasErrors('goods_return.items');

    expect(Ticket::count())->toBe(0);
});

it('shows the goods return on the form, in the list and on edit', function () {
    $this->actingAs($this->companyUser)->get(route('tickets.create', ['type' => 'goods_return']))->assertOk()->assertSee('Shayan Shah')->assertSee('Main Store');

    $this->actingAs($this->companyUser)->post(route('tickets.store'), goodsReturnTicket($this));
    $ticket = Ticket::firstOrFail();

    $this->actingAs($this->admin)->get(route('tickets.index'))->assertOk()->assertSee('Madina Store');
    $this->actingAs($this->companyUser)->get(route('tickets.edit', $ticket))->assertOk()->assertSee('Shop did not pay');

    $this->actingAs($this->companyUser)->put(route('tickets.update', $ticket), goodsReturnTicket($this, ['quantity' => 3]))->assertSessionHasNoErrors();
    expect((float) $ticket->fresh()->items->first()->payload['sale_value'])->toBe(1200.0);
});
