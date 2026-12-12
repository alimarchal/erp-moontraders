<?php

use App\Models\Customer;
use App\Models\CustomerEmployeeAccount;
use App\Models\CustomerEmployeeAccountTransaction;
use App\Models\Employee;

function runAdeelToAqibMove(): void
{
    (require database_path('migrations/2026_12_12_105225_move_adeel_ebm_customer_accounts_to_aqib.php'))->up();
}

function openCustomerAccount(int $customerId, int $employeeId, float $debit = 0, float $credit = 0): CustomerEmployeeAccount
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
            'transaction_date' => now()->subDays(20),
            'transaction_type' => $type,
            'description' => $type,
            'debit' => $type === 'credit_sale' ? $amount : 0,
            'credit' => $type === 'recovery' ? $amount : 0,
        ]);
    }

    return $account;
}

beforeEach(function () {
    $this->adeel = Employee::factory()->create(['id' => 106, 'employee_code' => 'EMP0106']);
    $this->aqib = Employee::factory()->create(['id' => 121, 'employee_code' => 'EMP0121']);
});

it('hands the listed shops\' Adeel accounts to Aqib with their balance and leaves the rest', function () {
    $listed = openCustomerAccount(40, 106, debit: 1000, credit: 400);
    $unlisted = openCustomerAccount(52, 106, debit: 500);
    $otherSalesman = openCustomerAccount(218, Employee::factory()->create()->id, debit: 700);

    runAdeelToAqibMove();
    runAdeelToAqibMove();

    expect($listed->fresh()->employee_id)->toBe(121)
        ->and(CustomerEmployeeAccount::getBalance(40, 121))->toEqual(600.0)
        ->and(CustomerEmployeeAccount::getBalance(40, 106))->toEqual(0.0)
        ->and($listed->transactions()->count())->toBe(2)
        ->and(substr_count($listed->fresh()->notes, 'Moved from Adeel Awan'))->toBe(1)
        ->and($unlisted->fresh()->employee_id)->toBe(106)
        ->and($otherSalesman->fresh()->employee_id)->toBe($otherSalesman->employee_id);
});

it('leaves a listed shop on Adeel when Aqib already has an account for it', function () {
    $adeelAccount = openCustomerAccount(40, 106, debit: 1000);
    openCustomerAccount(40, 121, debit: 300);

    runAdeelToAqibMove();

    expect($adeelAccount->fresh()->employee_id)->toBe(106)
        ->and(CustomerEmployeeAccount::getBalance(40, 121))->toEqual(300.0);
});

it('moves nothing when the employee ids no longer belong to Adeel and Aqib', function () {
    $this->aqib->update(['employee_code' => 'EMP9999']);
    $account = openCustomerAccount(40, 106, debit: 1000);

    runAdeelToAqibMove();

    expect($account->fresh()->employee_id)->toBe(106);
});
