<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerBalanceTransfer;
use App\Models\CustomerEmployeeAccount;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerBalanceTransfer>
 */
class CustomerBalanceTransferFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'transfer_date' => now()->toDateString(),
            'customer_id' => Customer::factory(),
            'from_employee_id' => Employee::factory(),
            'to_employee_id' => Employee::factory(),
            'from_account_id' => fn (array $attributes) => $this->account($attributes['customer_id'], $attributes['from_employee_id']),
            'to_account_id' => fn (array $attributes) => $this->account($attributes['customer_id'], $attributes['to_employee_id']),
            'amount' => fake()->randomFloat(2, 100, 50000),
            'is_full_balance' => false,
            'from_balance_before' => 100000,
            'reason' => fake()->sentence(),
        ];
    }

    private function account(int $customerId, int $employeeId): int
    {
        return CustomerEmployeeAccount::firstOrCreate(
            ['customer_id' => $customerId, 'employee_id' => $employeeId],
            ['account_number' => CustomerEmployeeAccount::generateAccountNumber(), 'opened_date' => now(), 'status' => 'active'],
        )->id;
    }
}
