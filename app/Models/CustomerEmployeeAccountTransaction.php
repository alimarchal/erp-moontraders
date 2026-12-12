<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomerEmployeeAccountTransaction extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'customer_employee_account_id',
        'transaction_date',
        'transaction_type',
        'reference_number',
        'sales_settlement_id',
        'reverses_transaction_id',
        'invoice_number',
        'description',
        'debit',
        'credit',
        'payment_method',
        'cheque_number',
        'cheque_date',
        'bank_account_id',
        'notes',
        'created_by',
        'journal_entry_id',
        'posted_at',
        'posted_by',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'cheque_date' => 'date',
        'debit' => 'decimal:2',
        'credit' => 'decimal:2',
        'posted_at' => 'datetime',
    ];

    /**
     * Relationships
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerEmployeeAccount::class, 'customer_employee_account_id');
    }

    public function salesSettlement(): BelongsTo
    {
        return $this->belongsTo(SalesSettlement::class);
    }

    /**
     * The row this one undoes, when it is a settlement-revert reversal.
     */
    public function reversedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_transaction_id');
    }

    /**
     * Reversal rows that undo this one.
     */
    public function reversals(): HasMany
    {
        return $this->hasMany(self::class, 'reverses_transaction_id');
    }

    /**
     * The balance transfer this entry is the "out" side of (on the salesman the balance left).
     */
    public function transferOut(): HasOne
    {
        return $this->hasOne(CustomerBalanceTransfer::class, 'out_transaction_id');
    }

    /**
     * The balance transfer this entry is the "in" side of (on the salesman the balance went to).
     */
    public function transferIn(): HasOne
    {
        return $this->hasOne(CustomerBalanceTransfer::class, 'in_transaction_id');
    }

    /**
     * The balance transfer behind a balance_transfer entry, whichever side it is.
     */
    public function getTransferAttribute(): ?CustomerBalanceTransfer
    {
        return $this->transaction_type === 'balance_transfer' ? ($this->transferOut ?? $this->transferIn) : null;
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function isPosted(): bool
    {
        return $this->posted_at !== null;
    }

    /**
     * Scopes
     */
    public function scopeByDateRange($query, $from, $to)
    {
        return $query->whereBetween('transaction_date', [$from, $to]);
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('transaction_type', $type);
    }

    /**
     * Static helper to calculate balance for an account
     */
    public static function calculateBalance(int $accountId): float
    {
        $result = self::where('customer_employee_account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as balance')
            ->first();

        return $result ? (float) $result->balance : 0.0;
    }
}
