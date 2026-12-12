<?php

use App\Models\Customer;
use App\Models\CustomerBalanceTransfer;
use App\Models\CustomerEmployeeAccount;
use App\Models\CustomerEmployeeAccountTransaction;
use App\Models\Employee;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CustomerBalanceTransferService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

/*
 * Moving a shop's balance from one salesman's account to another's: the amount taken
 * from A is exactly the amount added to B, B's account opens on its own, and the
 * general ledger is never touched (all shop balances sit in one Debtors account).
 */

beforeEach(function () {
    $this->withoutVite();

    $this->supplier = Supplier::factory()->create(['disabled' => false]);
    $this->otherSupplier = Supplier::factory()->create(['disabled' => false]);

    $this->admin = User::factory()->create(['is_super_admin' => 'Yes']);
    $this->companyUser = User::factory()->create(['supplier_id' => $this->supplier->id]);

    $this->salesmanA = Employee::factory()->create(['name' => 'Shayan Shah', 'supplier_id' => $this->supplier->id, 'is_active' => true]);
    $this->salesmanB = Employee::factory()->create(['name' => 'Adeel Awan', 'supplier_id' => $this->supplier->id, 'is_active' => true]);
    $this->otherCompanySalesman = Employee::factory()->create(['name' => 'Other Co Man', 'supplier_id' => $this->otherSupplier->id, 'is_active' => true]);

    $this->shop = Customer::factory()->create(['customer_name' => 'Madina Store']);

    $this->accountA = CustomerEmployeeAccount::create([
        'account_number' => 'ACC-T00001', 'customer_id' => $this->shop->id, 'employee_id' => $this->salesmanA->id,
        'opened_date' => now()->subMonth(), 'status' => 'active', 'created_by' => $this->admin->id,
    ]);
    CustomerEmployeeAccountTransaction::create([
        'customer_employee_account_id' => $this->accountA->id, 'transaction_date' => now()->subMonth()->toDateString(),
        'transaction_type' => 'opening_balance', 'debit' => 100000, 'credit' => 0, 'description' => 'Opening', 'created_by' => $this->admin->id,
    ]);

    $this->service = app(CustomerBalanceTransferService::class);
    $this->actingAs($this->admin);
});

it('adds the goods return type and transfer permissions', function () {
    expect(Schema::hasColumns('customer_balance_transfers', [
        'transfer_number', 'transfer_date', 'customer_id', 'from_employee_id', 'to_employee_id', 'from_account_id', 'to_account_id',
        'amount', 'is_full_balance', 'from_balance_before', 'reason', 'ticket_id', 'out_transaction_id', 'in_transaction_id', 'created_by',
    ]))->toBeTrue()
        ->and(Schema::hasColumns('stock_adjustments', ['customer_id', 'employee_id', 'customer_transaction_id', 'sale_value']))->toBeTrue()
        ->and(Schema::hasColumn('stock_adjustment_items', 'sale_rate'))->toBeTrue()
        ->and(Permission::where('name', 'customer-balance-transfer-list')->exists())->toBeTrue()
        ->and(Permission::where('name', 'customer-balance-transfer-create')->exists())->toBeTrue();

    $adjustment = StockAdjustment::create([
        'adjustment_number' => 'SA-TEST-1', 'adjustment_date' => now()->toDateString(), 'warehouse_id' => Warehouse::factory()->create()->id,
        'adjustment_type' => 'goods_return', 'status' => 'draft', 'created_by' => $this->admin->id,
    ]);

    expect($adjustment->fresh()->adjustment_type)->toBe('goods_return');
});

it('moves exactly the amount for a partial transfer and leaves the general ledger alone', function () {
    $journals = DB::table('journal_entries')->count();

    $transfer = $this->service->transfer($this->shop->id, $this->salesmanA->id, $this->salesmanB->id, 30000, 'Route split', $this->admin);

    expect($this->service->balance($this->shop->id, $this->salesmanA->id))->toBe(70000.0)
        ->and($this->service->balance($this->shop->id, $this->salesmanB->id))->toBe(30000.0)
        ->and(CustomerBalanceTransfer::count())->toBe(1)
        ->and((float) $transfer->amount)->toBe(30000.0)
        ->and((float) $transfer->from_balance_before)->toBe(100000.0)
        ->and($transfer->is_full_balance)->toBeFalse()
        ->and($transfer->outTransaction->credit)->toEqual('30000.00')
        ->and($transfer->outTransaction->transaction_type)->toBe('balance_transfer')
        ->and($transfer->outTransaction->description)->toContain('Adeel Awan')->toContain('Route split')
        ->and($transfer->inTransaction->debit)->toEqual('30000.00')
        ->and($transfer->inTransaction->description)->toContain('Shayan Shah')->toContain('Route split')
        ->and($transfer->outTransaction->reference_number)->toBe($transfer->transfer_number)
        ->and($transfer->transfer_number)->toStartWith('CBT-')
        ->and(DB::table('journal_entries')->count())->toBe($journals);
});

it('moves the whole balance and opens the new salesman account for a full transfer', function () {
    expect(CustomerEmployeeAccount::where('employee_id', $this->salesmanB->id)->exists())->toBeFalse();

    $transfer = $this->service->transfer($this->shop->id, $this->salesmanA->id, $this->salesmanB->id, null, 'Salesman left', $this->admin);

    expect(CustomerEmployeeAccount::where('customer_id', $this->shop->id)->where('employee_id', $this->salesmanB->id)->exists())->toBeTrue()
        ->and($this->service->balance($this->shop->id, $this->salesmanA->id))->toBe(0.0)
        ->and($this->service->balance($this->shop->id, $this->salesmanB->id))->toBe(100000.0)
        ->and($transfer->is_full_balance)->toBeTrue();
});

it('reopens the new salesman\'s closed or deleted account for the shop instead of opening a second one', function (string $state) {
    $old = CustomerEmployeeAccount::create([
        'account_number' => 'ACC-T00002', 'customer_id' => $this->shop->id, 'employee_id' => $this->salesmanB->id,
        'opened_date' => now()->subYear(), 'status' => 'closed', 'created_by' => $this->admin->id,
    ]);
    if ($state === 'deleted') {
        $old->delete();
    }

    $transfer = $this->service->transfer($this->shop->id, $this->salesmanA->id, $this->salesmanB->id, 30000, 'Route change', $this->admin);

    $account = CustomerEmployeeAccount::withTrashed()->where('customer_id', $this->shop->id)->where('employee_id', $this->salesmanB->id)->sole();
    expect($transfer->to_account_id)->toBe($old->id)
        ->and($account->trashed())->toBeFalse()
        ->and($account->status)->toBe('active')
        ->and($this->service->balance($this->shop->id, $this->salesmanB->id))->toBe(30000.0);
})->with(['closed', 'deleted']);

it('moves only this shop\'s account with this salesman, leaving their other shops and the shop\'s other salesmen alone', function () {
    $owe = function (Customer $shop, Employee $salesman, float $amount, string $number): CustomerEmployeeAccount {
        $account = CustomerEmployeeAccount::create([
            'account_number' => $number, 'customer_id' => $shop->id, 'employee_id' => $salesman->id,
            'opened_date' => now()->subMonth(), 'status' => 'active', 'created_by' => $this->admin->id,
        ]);
        CustomerEmployeeAccountTransaction::create([
            'customer_employee_account_id' => $account->id, 'transaction_date' => now()->subMonth()->toDateString(),
            'transaction_type' => 'credit_sale', 'debit' => $amount, 'credit' => 0, 'description' => 'Sale', 'created_by' => $this->admin->id,
        ]);

        return $account;
    };
    $salesmanC = Employee::factory()->create(['supplier_id' => $this->supplier->id, 'is_active' => true]);
    $otherShop = Customer::factory()->create();
    $owe($this->shop, $salesmanC, 40000, 'ACC-T00010');
    $owe($otherShop, $this->salesmanA, 25000, 'ACC-T00011');
    $bAccount = $owe($this->shop, $this->salesmanB, 5000, 'ACC-T00012');

    $transfer = $this->service->transfer($this->shop->id, $this->salesmanA->id, $this->salesmanB->id, 30000, 'Route change', $this->admin);

    expect($this->service->balance($this->shop->id, $this->salesmanA->id))->toBe(70000.0)
        ->and($this->service->balance($this->shop->id, $this->salesmanB->id))->toBe(35000.0)
        ->and($transfer->to_account_id)->toBe($bAccount->id)
        ->and(CustomerEmployeeAccount::where('customer_id', $this->shop->id)->where('employee_id', $this->salesmanB->id)->count())->toBe(1)
        ->and($this->service->balance($this->shop->id, $salesmanC->id))->toBe(40000.0)
        ->and($this->service->balance($otherShop->id, $this->salesmanA->id))->toBe(25000.0);
});

it('checks the amount against this salesman\'s account with the shop, not the shop\'s total', function () {
    $salesmanC = Employee::factory()->create(['supplier_id' => $this->supplier->id, 'is_active' => true]);
    $cAccount = CustomerEmployeeAccount::create([
        'account_number' => 'ACC-T00013', 'customer_id' => $this->shop->id, 'employee_id' => $salesmanC->id,
        'opened_date' => now()->subMonth(), 'status' => 'active', 'created_by' => $this->admin->id,
    ]);
    CustomerEmployeeAccountTransaction::create([
        'customer_employee_account_id' => $cAccount->id, 'transaction_date' => now()->toDateString(),
        'transaction_type' => 'credit_sale', 'debit' => 500000, 'credit' => 0, 'description' => 'Sale', 'created_by' => $this->admin->id,
    ]);

    expect(fn () => $this->service->transfer($this->shop->id, $this->salesmanA->id, $this->salesmanB->id, 150000, 'Route change', $this->admin))
        ->toThrow(ValidationException::class);
    expect(CustomerBalanceTransfer::count())->toBe(0)
        ->and($this->service->balance($this->shop->id, $this->salesmanA->id))->toBe(100000.0);
});

it('refuses to move more than the balance and writes nothing', function () {
    expect(fn () => $this->service->transfer($this->shop->id, $this->salesmanA->id, $this->salesmanB->id, 130000, 'Too much', $this->admin))
        ->toThrow(ValidationException::class);

    expect(CustomerBalanceTransfer::count())->toBe(0)
        ->and(CustomerEmployeeAccountTransaction::count())->toBe(1);
});

it('refuses the same salesman, a zero amount and a missing reason', function (string $case) {
    $args = match ($case) {
        'same' => [$this->salesmanA->id, $this->salesmanA->id, 100, 'x'],
        'zero' => [$this->salesmanA->id, $this->salesmanB->id, 0, 'x'],
        'reason' => [$this->salesmanA->id, $this->salesmanB->id, 100, '  '],
    };

    expect(fn () => $this->service->transfer($this->shop->id, $args[0], $args[1], $args[2], $args[3], $this->admin))
        ->toThrow(ValidationException::class);
    expect(CustomerBalanceTransfer::count())->toBe(0);
})->with(['same', 'zero', 'reason']);

it('refuses a shop with no balance to move', function () {
    $emptyShop = Customer::factory()->create();

    expect(fn () => $this->service->transfer($emptyShop->id, $this->salesmanA->id, $this->salesmanB->id, null, 'x', $this->admin))
        ->toThrow(ValidationException::class);
});

it('keeps a company user to the salesmen of their own company, but not an admin', function () {
    expect(fn () => $this->service->transfer($this->shop->id, $this->salesmanA->id, $this->otherCompanySalesman->id, 1000, 'x', $this->companyUser))
        ->toThrow(ValidationException::class);

    $this->service->transfer($this->shop->id, $this->salesmanA->id, $this->salesmanB->id, 1000, 'Own company', $this->companyUser);
    $this->service->transfer($this->shop->id, $this->salesmanA->id, $this->otherCompanySalesman->id, 1000, 'Cross company', $this->admin);

    expect(CustomerBalanceTransfer::count())->toBe(2)
        ->and($this->service->balance($this->shop->id, $this->otherCompanySalesman->id))->toBe(1000.0);
});

it('lists the shops a salesman holds a balance for', function () {
    CustomerEmployeeAccount::create([
        'account_number' => 'ACC-T00002', 'customer_id' => Customer::factory()->create()->id, 'employee_id' => $this->salesmanA->id,
        'opened_date' => now(), 'status' => 'active', 'created_by' => $this->admin->id,
    ]);

    $shops = $this->service->shopsWithBalance($this->salesmanA->id);

    expect($shops)->toHaveCount(1)
        ->and($shops->first()['customer_id'])->toBe($this->shop->id)
        ->and($shops->first()['balance'])->toBe(100000.0);
});

// ── Settings page: direct transfer by an admin (password confirmed) ─────────

it('lets an admin transfer from the settings page after the password', function () {
    $this->post(route('customer-balance-transfers.store'), [
        'from_employee_id' => $this->salesmanA->id, 'customer_id' => $this->shop->id, 'to_employee_id' => $this->salesmanB->id,
        'amount' => '30000', 'reason' => 'Route split', 'password' => 'password',
    ])->assertRedirect(route('customer-balance-transfers.index'))->assertSessionHas('success');

    expect($this->service->balance($this->shop->id, $this->salesmanB->id))->toBe(30000.0);

    $this->get(route('customer-balance-transfers.index'))->assertOk()
        ->assertSee('Madina Store')->assertSee('Shayan Shah')->assertSee('Adeel Awan')->assertSee('30,000.00')->assertSee('Route split');
});

it('moves the full balance from the settings page when Full is ticked', function () {
    $this->post(route('customer-balance-transfers.store'), [
        'from_employee_id' => $this->salesmanA->id, 'customer_id' => $this->shop->id, 'to_employee_id' => $this->salesmanB->id,
        'full' => '1', 'reason' => 'Salesman left', 'password' => 'password',
    ])->assertSessionHasNoErrors();

    expect($this->service->balance($this->shop->id, $this->salesmanA->id))->toBe(0.0);
});

it('writes nothing when the password is wrong', function () {
    $this->post(route('customer-balance-transfers.store'), [
        'from_employee_id' => $this->salesmanA->id, 'customer_id' => $this->shop->id, 'to_employee_id' => $this->salesmanB->id,
        'amount' => '30000', 'reason' => 'Route split', 'password' => 'wrong',
    ])->assertSessionHasErrors('password');

    expect(CustomerBalanceTransfer::count())->toBe(0);
});

it('shows the over-balance message on the amount field', function () {
    $this->post(route('customer-balance-transfers.store'), [
        'from_employee_id' => $this->salesmanA->id, 'customer_id' => $this->shop->id, 'to_employee_id' => $this->salesmanB->id,
        'amount' => '200000', 'reason' => 'x', 'password' => 'password',
    ])->assertSessionHasErrors('amount');
});

it('keeps the settings page to users with the transfer permission', function () {
    $this->actingAs($this->companyUser);

    $this->get(route('customer-balance-transfers.index'))->assertForbidden();
    $this->get(route('customer-balance-transfers.create'))->assertForbidden();
    $this->post(route('customer-balance-transfers.store'), [])->assertForbidden();
});

it('opens the transfer form and returns a salesman\'s shops with balances', function () {
    $this->get(route('customer-balance-transfers.create'))->assertOk()->assertSee('Shayan Shah')->assertSee('Adeel Awan');

    $this->getJson(route('customer-balance-transfers.shops', $this->salesmanA))
        ->assertOk()->assertJsonPath('0.customer_id', $this->shop->id)->assertJsonPath('0.balance', 100000);

    $this->getJson(route('customer-balance-transfers.balance', ['customer_id' => $this->shop->id, 'employee_id' => $this->salesmanA->id]))
        ->assertOk()->assertJsonPath('balance', 100000);
});
