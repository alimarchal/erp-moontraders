<?php

use App\Models\Customer;
use App\Models\CustomerEmployeeAccount;
use App\Models\CustomerEmployeeAccountTransaction;
use App\Models\Employee;

function runShayanToAdeelMove(): void
{
    (require database_path('migrations/2026_12_12_110721_move_shayan_ebm_customer_accounts_to_adeel.php'))->up();
}

function openShayanAdeelAccount(int $customerId, int $employeeId, float $debit = 0, float $credit = 0): CustomerEmployeeAccount
{
    Customer::find($customerId) ?? Customer::factory()->create(['id' => $customerId]);

    $account = CustomerEmployeeAccount::create([
        'account_number' => 'ACC-T'.$customerId.'-'.$employeeId,
        'customer_id' => $customerId,
        'employee_id' => $employeeId,
        'opened_date' => now(),
        'status' => 'active',
    ]);

    foreach (array_filter(['credit_sale' => $debit, 'recovery' => $credit]) as $type => $amount) {
        CustomerEmployeeAccountTransaction::create([
            'customer_employee_account_id' => $account->id,
            'transaction_date' => now()->subDays(5),
            'transaction_type' => $type,
            'description' => $type,
            'debit' => $type === 'credit_sale' ? $amount : 0,
            'credit' => $type === 'recovery' ? $amount : 0,
        ]);
    }

    return $account;
}

beforeEach(function () {
    $this->shayan = Employee::factory()->create(['id' => 105, 'employee_code' => 'EMP0105']);
    $this->adeel = Employee::factory()->create(['id' => 106, 'employee_code' => 'EMP0106']);
});

it('hands the listed shops\' Shayan accounts to Adeel with their whole balance and leaves the rest', function () {
    $listed = openShayanAdeelAccount(184, 105, debit: 31030, credit: 12270);
    $unlisted = openShayanAdeelAccount(1285, 105, debit: 21830);

    runShayanToAdeelMove();
    runShayanToAdeelMove();

    expect($listed->fresh()->employee_id)->toBe(106)
        ->and(CustomerEmployeeAccount::getBalance(184, 106))->toEqual(18760.0)
        ->and(CustomerEmployeeAccount::getBalance(184, 105))->toEqual(0.0)
        ->and($listed->transactions()->count())->toBe(2)
        ->and(substr_count($listed->fresh()->notes, 'Moved from Shayan Shah'))->toBe(1)
        ->and($unlisted->fresh()->employee_id)->toBe(105);
});

it('leaves a listed shop on Shayan when Adeel already has an account for it', function () {
    $shayanAccount = openShayanAdeelAccount(184, 105, debit: 1000);
    openShayanAdeelAccount(184, 106, debit: 300);

    runShayanToAdeelMove();

    expect($shayanAccount->fresh()->employee_id)->toBe(105)
        ->and(CustomerEmployeeAccount::getBalance(184, 106))->toEqual(300.0);
});

it('moves nothing when the employee ids no longer belong to Shayan and Adeel', function () {
    $this->adeel->update(['employee_code' => 'EMP9999']);
    $account = openShayanAdeelAccount(184, 105, debit: 1000);

    runShayanToAdeelMove();

    expect($account->fresh()->employee_id)->toBe(105);
});
