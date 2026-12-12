<?php

namespace App\Models;

use Database\Factories\CustomerBalanceTransferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A shop's balance moved from one salesman's account to another's: the "out" row on the
 * old account and the "in" row on the new one always carry the same amount.
 */
class CustomerBalanceTransfer extends Model
{
    /** @use HasFactory<CustomerBalanceTransferFactory> */
    use HasFactory;

    protected $fillable = [
        'transfer_number',
        'transfer_date',
        'customer_id',
        'from_employee_id',
        'to_employee_id',
        'from_account_id',
        'to_account_id',
        'amount',
        'is_full_balance',
        'from_balance_before',
        'reason',
        'aging_parts',
        'ticket_id',
        'out_transaction_id',
        'in_transaction_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
            'amount' => 'decimal:2',
            'from_balance_before' => 'decimal:2',
            'is_full_balance' => 'boolean',
            'aging_parts' => 'array',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function fromEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'from_employee_id');
    }

    public function toEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'to_employee_id');
    }

    public function outTransaction(): BelongsTo
    {
        return $this->belongsTo(CustomerEmployeeAccountTransaction::class, 'out_transaction_id');
    }

    public function inTransaction(): BelongsTo
    {
        return $this->belongsTo(CustomerEmployeeAccountTransaction::class, 'in_transaction_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
