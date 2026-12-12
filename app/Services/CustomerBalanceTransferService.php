<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerBalanceTransfer;
use App\Models\CustomerEmployeeAccount;
use App\Models\CustomerEmployeeAccountTransaction;
use App\Models\Employee;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a shop's balance from one salesman's account to another's.
 *
 * The old account gets a credit "out" row and the new account a debit "in" row of the very same
 * amount, written together with the transfer record in one transaction. Every shop balance sits in
 * the one Debtors account, so the general ledger does not change.
 */
class CustomerBalanceTransferService
{
    /** Balances are kept to the paisa; anything smaller is rounding noise. */
    private const TOLERANCE = 0.005;

    public function __construct(private CustomerCreditAging $aging) {}

    /**
     * @param  float|null  $amount  null moves the whole balance as it stands now
     *
     * @throws ValidationException when the salesmen, the amount or the reason do not allow the transfer
     */
    public function transfer(int $customerId, int $fromEmployeeId, int $toEmployeeId, ?float $amount, string $reason, User $user, ?Ticket $ticket = null): CustomerBalanceTransfer
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Write why this balance is being transferred.']);
        }

        if ($fromEmployeeId === $toEmployeeId) {
            throw ValidationException::withMessages(['to_employee_id' => 'Pick a different salesman to transfer the balance to.']);
        }

        if ($amount !== null && round($amount, 2) <= 0) {
            throw ValidationException::withMessages(['amount' => 'The amount must be more than zero.']);
        }

        $this->assertEmployeesAllowed($user, $fromEmployeeId, $toEmployeeId);

        $customer = Customer::query()->findOrFail($customerId);
        $from = Employee::query()->findOrFail($fromEmployeeId);
        $to = Employee::query()->findOrFail($toEmployeeId);

        if (! $to->is_active) {
            throw ValidationException::withMessages(['to_employee_id' => "{$to->name} is not active, so no balance can be moved to them."]);
        }

        return DB::transaction(function () use ($customer, $from, $to, $amount, $reason, $user, $ticket) {
            $fromAccount = CustomerEmployeeAccount::query()
                ->where('customer_id', $customer->id)->where('employee_id', $from->id)
                ->lockForUpdate()->first();

            $balance = $fromAccount ? $this->accountBalance($fromAccount->id) : 0.0;

            if ($balance <= self::TOLERANCE) {
                throw ValidationException::withMessages(['amount' => "{$customer->customer_name} has no balance with {$from->name} to transfer."]);
            }

            $moving = $amount === null ? $balance : round($amount, 2);

            if ($moving - $balance > self::TOLERANCE) {
                throw ValidationException::withMessages(['amount' => 'Only Rs '.number_format($balance, 2)." is due from {$customer->customer_name} on {$from->name}'s account, so Rs ".number_format($moving, 2).' cannot be transferred.']);
            }

            $toAccount = $this->receivingAccount($customer->id, $to->id, $user);
            $agingParts = $this->oldestUnpaid($fromAccount->id, $moving);

            $transfer = CustomerBalanceTransfer::create([
                'transfer_date' => now()->toDateString(),
                'customer_id' => $customer->id,
                'from_employee_id' => $from->id,
                'to_employee_id' => $to->id,
                'from_account_id' => $fromAccount->id,
                'to_account_id' => $toAccount->id,
                'amount' => $moving,
                'is_full_balance' => $amount === null || abs($moving - $balance) <= self::TOLERANCE,
                'from_balance_before' => $balance,
                'reason' => $reason,
                'aging_parts' => $agingParts,
                'ticket_id' => $ticket?->id,
                'created_by' => $user->id,
            ]);
            $transfer->update(['transfer_number' => 'CBT-'.str_pad((string) $transfer->id, 6, '0', STR_PAD_LEFT)]);

            $reference = $ticket?->ticket_number ?? $transfer->transfer_number;
            $notes = "Balance transfer {$transfer->transfer_number}".($ticket ? " (ticket {$ticket->ticket_number})" : '');

            $out = $this->writeRow($fromAccount, $reference, "Balance transferred to {$to->name} — {$reason}", 0, $moving, $notes, $user);
            $in = $this->writeRow($toAccount, $reference, "Balance received from {$from->name} — {$reason}", $moving, 0, $notes, $user);

            $transfer->update(['out_transaction_id' => $out->id, 'in_transaction_id' => $in->id]);

            return $transfer->fresh(['outTransaction', 'inTransaction', 'customer', 'fromEmployee', 'toEmployee']);
        });
    }

    /**
     * What the shop owes on this salesman's account.
     */
    public function balance(int $customerId, int $employeeId): float
    {
        $accountId = CustomerEmployeeAccount::query()->where('customer_id', $customerId)->where('employee_id', $employeeId)->value('id');

        return $accountId ? $this->accountBalance($accountId) : 0.0;
    }

    /**
     * A company user may only move balances between the salesmen of their own company;
     * ticket admins (admin, super admin) may move them between any salesmen.
     *
     * @throws ValidationException
     */
    public function assertEmployeesAllowed(User $user, int ...$employeeIds): void
    {
        if ($user->isTicketAdmin() || ! $user->supplier_id) {
            return;
        }

        $outside = Employee::query()->whereIn('id', $employeeIds)
            ->where(fn ($q) => $q->whereNull('supplier_id')->orWhere('supplier_id', '!=', $user->supplier_id))
            ->pluck('name');

        if ($outside->isNotEmpty() || Employee::query()->whereIn('id', $employeeIds)->count() !== count(array_unique($employeeIds))) {
            throw ValidationException::withMessages(['to_employee_id' => 'You can only use salesmen of your own company'.($outside->isNotEmpty() ? ' ('.$outside->implode(', ').' is not).' : '.')]);
        }
    }

    /**
     * Salesmen the user may pick: their own company's for a company user, everyone's for an admin.
     *
     * @return Collection<int, Employee>
     */
    public function employeesFor(User $user): Collection
    {
        return Employee::query()
            ->with('supplier:id,supplier_name')
            ->when(! $user->isTicketAdmin() && $user->supplier_id, fn ($q) => $q->where('supplier_id', $user->supplier_id))
            ->orderByDesc('is_active')->orderBy('name')
            ->get(['id', 'employee_code', 'name', 'supplier_id', 'is_active']);
    }

    /**
     * Shops that owe something (or are owed) on this salesman's accounts, by name.
     *
     * @return Collection<int, array{customer_id: int, customer_code: string|null, customer_name: string, balance: float}>
     */
    public function shopsWithBalance(int $employeeId): Collection
    {
        return CustomerEmployeeAccountTransaction::query()
            ->join('customer_employee_accounts as cea', 'cea.id', '=', 'customer_employee_account_transactions.customer_employee_account_id')
            ->join('customers as c', 'c.id', '=', 'cea.customer_id')
            ->where('cea.employee_id', $employeeId)
            ->whereNull('cea.deleted_at')
            ->groupBy('c.id', 'c.customer_code', 'c.customer_name')
            ->havingRaw('ABS(SUM(customer_employee_account_transactions.debit) - SUM(customer_employee_account_transactions.credit)) >= ?', [self::TOLERANCE])
            ->orderBy('c.customer_name')
            ->get(['c.id', 'c.customer_code', 'c.customer_name', DB::raw('SUM(customer_employee_account_transactions.debit) - SUM(customer_employee_account_transactions.credit) as balance')])
            ->map(fn ($row) => [
                'customer_id' => (int) $row->id,
                'customer_code' => $row->customer_code,
                'customer_name' => $row->customer_name,
                'balance' => round((float) $row->balance, 2),
            ])->values();
    }

    /**
     * The oldest unpaid part of the debt on the old account, up to the amount moved: recoveries pay the
     * oldest sales first, so that is the part leaving it. Each part keeps its sale date for credit aging.
     *
     * @return array<int, array{date: string, amount: float}> oldest first
     */
    private function oldestUnpaid(int $accountId, float $amount): array
    {
        $parts = [];
        $left = round($amount, 2);

        foreach (array_reverse($this->aging->unpaidPieces($accountId)) as $piece) {
            if ($left <= self::TOLERANCE) {
                break;
            }
            $take = round(min($piece['amount'], $left), 2);
            $left = round($left - $take, 2);
            $parts[] = ['date' => $piece['date'], 'amount' => $take];
        }

        if ($left > self::TOLERANCE) {
            $parts[] = ['date' => $parts[0]['date'] ?? now()->toDateString(), 'amount' => $left];
        }

        return $parts;
    }

    /**
     * The new salesman's account with the shop: opened when there is none, and reopened when an old one
     * was closed or deleted (the shop and salesman pair is unique, so a second account cannot be opened).
     */
    private function receivingAccount(int $customerId, int $employeeId, User $user): CustomerEmployeeAccount
    {
        $account = CustomerEmployeeAccount::withTrashed()
            ->where('customer_id', $customerId)->where('employee_id', $employeeId)
            ->lockForUpdate()->first();

        if (! $account) {
            return CustomerEmployeeAccount::create([
                'customer_id' => $customerId, 'employee_id' => $employeeId,
                'account_number' => CustomerEmployeeAccount::generateAccountNumber(),
                'opened_date' => now()->toDateString(), 'status' => 'active', 'created_by' => $user->id,
            ]);
        }

        if ($account->trashed()) {
            $account->restore();
        }

        if ($account->status !== 'active') {
            $account->update(['status' => 'active']);
        }

        return $account;
    }

    private function accountBalance(int $accountId): float
    {
        return round(CustomerEmployeeAccountTransaction::calculateBalance($accountId), 2);
    }

    private function writeRow(CustomerEmployeeAccount $account, string $reference, string $description, float $debit, float $credit, string $notes, User $user): CustomerEmployeeAccountTransaction
    {
        return CustomerEmployeeAccountTransaction::create([
            'customer_employee_account_id' => $account->id,
            'transaction_date' => now()->toDateString(),
            'transaction_type' => 'balance_transfer',
            'reference_number' => $reference,
            'description' => $description,
            'debit' => $debit,
            'credit' => $credit,
            'notes' => $notes,
            'created_by' => $user->id,
        ]);
    }
}
