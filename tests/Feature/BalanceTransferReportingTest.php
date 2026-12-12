<?php

use App\Models\Customer;
use App\Models\CustomerEmployeeAccount;
use App\Models\CustomerEmployeeAccountTransaction;
use App\Models\Employee;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CustomerBalanceTransferService;
use App\Services\CustomerCreditAging;
use Spatie\Permission\Models\Permission;

/*
 * A balance transfer is its own kind of entry: it is not a credit sale or a recovery, so sales,
 * recoveries and the day's cash never include it; it can be traced from both accounts; and the
 * moved amount keeps the age of the unpaid sales it came from.
 */

beforeEach(function () {
    $this->withoutVite();

    $this->admin = User::factory()->create(['is_super_admin' => 'Yes']);
    Permission::findOrCreate('report-audit-creditors-ledger');
    $this->admin->givePermissionTo('report-audit-creditors-ledger');
    $this->actingAs($this->admin);

    $supplier = Supplier::factory()->create(['disabled' => false]);
    $this->shayan = Employee::factory()->create(['name' => 'Shayan Shah', 'supplier_id' => $supplier->id, 'is_active' => true]);
    $this->amir = Employee::factory()->create(['name' => 'Amir Khan', 'supplier_id' => $supplier->id, 'is_active' => true]);
    $this->bilal = Employee::factory()->create(['name' => 'Bilal Ahmed', 'supplier_id' => $supplier->id, 'is_active' => true]);
    $this->shop = Customer::factory()->create(['customer_name' => 'ABC Store']);

    $this->shayanAccount = transferAccount($this->shop, $this->shayan, 'ACC-R00001');
    transferEntry($this->shayanAccount, 'credit_sale', 120000, 0, now()->subDays(100));
    transferEntry($this->shayanAccount, 'credit_sale', 80000, 0, now()->subDays(10));

    $this->service = app(CustomerBalanceTransferService::class);
});

function transferAccount(Customer $shop, Employee $salesman, string $number): CustomerEmployeeAccount
{
    return CustomerEmployeeAccount::create([
        'account_number' => $number, 'customer_id' => $shop->id, 'employee_id' => $salesman->id,
        'opened_date' => now()->subYear(), 'status' => 'active', 'created_by' => test()->admin->id,
    ]);
}

function transferEntry(CustomerEmployeeAccount $account, string $type, float $debit, float $credit, $date): void
{
    CustomerEmployeeAccountTransaction::create([
        'customer_employee_account_id' => $account->id, 'transaction_date' => $date->toDateString(),
        'transaction_type' => $type, 'debit' => $debit, 'credit' => $credit, 'description' => 'Test', 'created_by' => test()->admin->id,
    ]);
}

/**
 * @return object{balance: float, buckets: array<int, float>, days: int, oldest_unpaid: string|null}
 */
function agedAccount(Customer $shop, Employee $salesman): object
{
    $accountId = CustomerEmployeeAccount::where('customer_id', $shop->id)->where('employee_id', $salesman->id)->value('id');
    $balance = app(CustomerBalanceTransferService::class)->balance($shop->id, $salesman->id);

    return app(CustomerCreditAging::class)->age(collect([(object) ['account_id' => $accountId, 'balance' => $balance]]))->first();
}

it('writes both sides as balance transfer entries, not adjustments', function () {
    $transfer = $this->service->transfer($this->shop->id, $this->shayan->id, $this->amir->id, 50000, 'Shayan leaving route', $this->admin);

    expect($transfer->outTransaction->transaction_type)->toBe('balance_transfer')
        ->and($transfer->inTransaction->transaction_type)->toBe('balance_transfer')
        ->and($transfer->outTransaction->transfer?->is($transfer))->toBeTrue()
        ->and($transfer->inTransaction->transfer?->is($transfer))->toBeTrue();
});

it('gives the new salesman the oldest part of the debt, still aged from its sale date', function () {
    $this->service->transfer($this->shop->id, $this->shayan->id, $this->amir->id, 50000, 'Shayan leaving route', $this->admin);

    $amir = agedAccount($this->shop, $this->amir);
    $shayan = agedAccount($this->shop, $this->shayan);

    expect($amir->buckets)->toBe([0.0, 0.0, 0.0, 50000.0])
        ->and($amir->days)->toBe(100)
        ->and($amir->oldest_unpaid)->toBe(now()->subDays(100)->toDateString())
        ->and($shayan->buckets)->toBe([80000.0, 0.0, 0.0, 70000.0]);
});

it('keeps the original sale dates when the balance is transferred again', function () {
    $this->service->transfer($this->shop->id, $this->shayan->id, $this->amir->id, 150000, 'Route split', $this->admin);
    $this->service->transfer($this->shop->id, $this->amir->id, $this->bilal->id, 130000, 'Route split again', $this->admin);

    expect(agedAccount($this->shop, $this->bilal)->buckets)->toBe([10000.0, 0.0, 0.0, 120000.0])
        ->and(agedAccount($this->shop, $this->amir)->buckets)->toBe([20000.0, 0.0, 0.0, 0.0]);
});

it('lets a recovery on the new account pay off the transferred old debt before newer sales', function () {
    $amirAccount = transferAccount($this->shop, $this->amir, 'ACC-R00002');
    transferEntry($amirAccount, 'credit_sale', 30000, 0, now()->subDays(40));

    $this->service->transfer($this->shop->id, $this->shayan->id, $this->amir->id, 50000, 'Route split', $this->admin);
    transferEntry($amirAccount, 'recovery', 0, 20000, now());

    expect(agedAccount($this->shop, $this->amir)->buckets)->toBe([0.0, 30000.0, 0.0, 30000.0]);
});

it('keeps transfers out of credit sales and recoveries in the salesman creditors report', function () {
    transferEntry($this->shayanAccount, 'recovery', 0, 10000, now()->subDays(5));
    $this->service->transfer($this->shop->id, $this->shayan->id, $this->amir->id, 50000, 'Route split', $this->admin);

    $salesmen = $this->get(route('reports.creditors-ledger.salesman-creditors'))->assertOk()->viewData('salesmen')->keyBy('employee_id');

    expect($salesmen[$this->shayan->id]->credit_sales)->toBe(200000.0)
        ->and($salesmen[$this->shayan->id]->recoveries)->toBe(10000.0)
        ->and($salesmen[$this->shayan->id]->transferred_in)->toBe(0.0)
        ->and($salesmen[$this->shayan->id]->transferred_out)->toBe(50000.0)
        ->and($salesmen[$this->shayan->id]->balance)->toBe(140000.0)
        ->and($salesmen[$this->shayan->id]->last_recovery)->toBe(now()->subDays(5)->toDateString())
        ->and($salesmen[$this->amir->id]->credit_sales)->toBe(0.0)
        ->and($salesmen[$this->amir->id]->recoveries)->toBe(0.0)
        ->and($salesmen[$this->amir->id]->transferred_in)->toBe(50000.0)
        ->and($salesmen[$this->amir->id]->balance)->toBe(50000.0);
});

it('keeps transfers out of credit sales and recoveries in the customer creditors ledger', function () {
    transferEntry($this->shayanAccount, 'recovery', 0, 10000, now()->subDays(5));
    $this->service->transfer($this->shop->id, $this->shayan->id, $this->amir->id, 50000, 'Route split', $this->admin);

    $response = $this->get(route('reports.creditors-ledger.index'))->assertOk();
    $row = $response->viewData('customers')->firstWhere('id', $this->shop->id);
    $totals = $response->viewData('totals');

    expect((float) $row->credit_sales)->toBe(200000.0)
        ->and((float) $row->recoveries)->toBe(10000.0)
        ->and((float) $row->transferred)->toBe(0.0)
        ->and((float) $totals->total_credit_sales)->toBe(200000.0)
        ->and((float) $totals->total_recoveries)->toBe(10000.0)
        ->and((float) $totals->total_debits - (float) $totals->total_credits)->toBe(190000.0);
});

it('shows the transfer on both statements with links to the transfer and the other salesman\'s account', function () {
    $transfer = $this->service->transfer($this->shop->id, $this->shayan->id, $this->amir->id, 50000, 'Shayan leaving route', $this->admin);

    $this->get(route('reports.customer-account-statement.show', $this->shayanAccount))->assertOk()
        ->assertSeeText('Balance Transfer')
        ->assertSeeText($transfer->transfer_number)
        ->assertSeeText('To Amir Khan')
        ->assertSee(route('reports.customer-account-statement.show', $transfer->to_account_id), false)
        ->assertSee(route('customer-balance-transfers.index', ['search' => $transfer->transfer_number]), false);

    $this->get(route('reports.customer-account-statement.show', $this->shayanAccount))
        ->assertSeeTextInOrder(['Debit (sales)', '200,000.00', 'Credit (recoveries)', '0.00', '50,000.00 transferred out']);

    $this->get(route('reports.customer-account-statement.show', $transfer->to_account_id))->assertOk()
        ->assertSeeTextInOrder(['Debit (sales)', '0.00', '50,000.00 transferred in', 'Closing balance', '50,000.00'])
        ->assertSeeText('From Shayan Shah')
        ->assertSee(route('reports.customer-account-statement.show', $this->shayanAccount), false);
});

it('keeps transfers out of the sales and recoveries totals on the statement list', function () {
    $this->service->transfer($this->shop->id, $this->shayan->id, $this->amir->id, 50000, 'Route split', $this->admin);

    $totals = $this->get(route('reports.customer-account-statement.index'))->assertOk()->viewData('totals');

    expect($totals['debits'])->toBe(200000.0)
        ->and($totals['credits'])->toBe(0.0)
        ->and($totals['transferred_in'])->toBe(50000.0)
        ->and($totals['balance'])->toBe(200000.0);
});
