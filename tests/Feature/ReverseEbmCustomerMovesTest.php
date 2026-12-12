<?php

use App\Models\Customer;
use App\Models\CustomerEmployeeAccount;
use App\Models\CustomerEmployeeAccountTransaction;
use App\Models\Employee;

function runReverseEbmMoves(): void
{
    (require database_path('migrations/2026_12_12_122310_reverse_ebm_customer_account_moves.php'))->up();
}

function openReverseMoveAccount(int $customerId, int $employeeId, float $debit = 0, float $credit = 0, ?string $notes = null): CustomerEmployeeAccount
{
    Customer::find($customerId) ?? Customer::factory()->create(['id' => $customerId]);

    $account = CustomerEmployeeAccount::create([
        'account_number' => 'ACC-R'.$customerId.'-'.$employeeId,
        'customer_id' => $customerId,
        'employee_id' => $employeeId,
        'opened_date' => now(),
        'status' => 'active',
        'notes' => $notes,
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
    $this->aqib = Employee::factory()->create(['id' => 121, 'employee_code' => 'EMP0121']);
});

it('gives the moved accounts back to their former salesmen with their balances', function () {
    $toShayan = openReverseMoveAccount(184, 106, debit: 31030, credit: 12270, notes: 'Moved from Shayan Shah (EMP0105) to Adeel Awan (EMP0106) on 2026-12-12');
    $toAdeel = openReverseMoveAccount(40, 121, debit: 70330, notes: 'Moved from Adeel Awan (EMP0106) to Aqib (EMP0121) on 2026-12-12');

    runReverseEbmMoves();
    runReverseEbmMoves();

    expect($toShayan->fresh()->employee_id)->toBe(105)
        ->and(CustomerEmployeeAccount::getBalance(184, 105))->toEqual(18760.0)
        ->and(CustomerEmployeeAccount::getBalance(184, 106))->toEqual(0.0)
        ->and($toAdeel->fresh()->employee_id)->toBe(106)
        ->and(CustomerEmployeeAccount::getBalance(40, 106))->toEqual(70330.0)
        ->and(CustomerEmployeeAccount::getBalance(40, 121))->toEqual(0.0)
        ->and(substr_count($toAdeel->fresh()->notes, 'Moved back'))->toBe(1);
});

it('leaves accounts the moves did not hand over where they are', function () {
    $adeelOwn = openReverseMoveAccount(184, 106, debit: 500);
    $aqibUnlisted = openReverseMoveAccount(1285, 121, debit: 900, notes: 'Moved from Adeel Awan (EMP0106) to Aqib (EMP0121) on 2026-12-12');

    runReverseEbmMoves();

    expect($adeelOwn->fresh()->employee_id)->toBe(106)
        ->and($aqibUnlisted->fresh()->employee_id)->toBe(121);
});

it('leaves a shop with the new salesman when the former one has an account for it again', function () {
    $moved = openReverseMoveAccount(40, 121, debit: 1000, notes: 'Moved from Adeel Awan (EMP0106) to Aqib (EMP0121) on 2026-12-12');
    openReverseMoveAccount(40, 106, debit: 300);

    runReverseEbmMoves();

    expect($moved->fresh()->employee_id)->toBe(121)
        ->and(CustomerEmployeeAccount::getBalance(40, 106))->toEqual(300.0);
});

it('reverses nothing when the employee ids no longer belong to the salesmen', function () {
    $this->aqib->update(['employee_code' => 'EMP9999']);
    $moved = openReverseMoveAccount(40, 121, debit: 1000, notes: 'Moved from Adeel Awan (EMP0106) to Aqib (EMP0121) on 2026-12-12');

    runReverseEbmMoves();

    expect($moved->fresh()->employee_id)->toBe(121);
});
