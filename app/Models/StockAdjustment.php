<?php

namespace App\Models;

use App\Traits\UserTracking;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class StockAdjustment extends Model
{
    use HasFactory, SoftDeletes, UserTracking;

    protected $fillable = [
        'adjustment_number',
        'adjustment_date',
        'warehouse_id',
        'adjustment_type',
        'status',
        'product_recall_id',
        'customer_id',
        'employee_id',
        'sale_value',
        'customer_transaction_id',
        'created_by',
        'updated_by',
        'posted_by',
        'posted_at',
        'journal_entry_id',
        'reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'adjustment_date' => 'date',
            'posted_at' => 'datetime',
            'sale_value' => 'decimal:2',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockAdjustmentItem::class);
    }

    public function productRecall(): BelongsTo
    {
        return $this->belongsTo(ProductRecall::class);
    }

    /**
     * The shop whose credit a goods return reduces.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * The salesman whose account with the shop a goods return reduces.
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * The "return_credit" row a posted goods return wrote on the shop's account.
     */
    public function customerTransaction(): BelongsTo
    {
        return $this->belongsTo(CustomerEmployeeAccountTransaction::class, 'customer_transaction_id');
    }

    public function isGoodsReturn(): bool
    {
        return $this->adjustment_type === 'goods_return';
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function scopeAdjustmentDateFrom($query, string $date)
    {
        return $query->whereDate('adjustment_date', '>=', $date);
    }

    public function scopeAdjustmentDateTo($query, string $date)
    {
        return $query->whereDate('adjustment_date', '<=', $date);
    }
}
