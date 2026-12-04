<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a settlement's "Empty Bottle Security" card: bottles handed to (received) or
 * taken back from (refunded) a customer, at the supplier's security rate.
 */
class SalesSettlementBottleSecurity extends Model
{
    use HasFactory;

    public const TYPE_RECEIVED = 'received';

    public const TYPE_REFUNDED = 'refunded';

    public const TYPES = [self::TYPE_RECEIVED, self::TYPE_REFUNDED];

    protected $fillable = [
        'sales_settlement_id',
        'customer_id',
        'entry_type',
        'bottles',
        'rate',
        'amount',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bottles' => 'integer',
            'rate' => 'decimal:2',
            'amount' => 'decimal:2',
        ];
    }

    public function salesSettlement(): BelongsTo
    {
        return $this->belongsTo(SalesSettlement::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function isRefund(): bool
    {
        return $this->entry_type === self::TYPE_REFUNDED;
    }

    /**
     * The amount as it moves the salesman's cash: positive when received, negative when refunded.
     */
    public function signedAmount(): float
    {
        return $this->isRefund() ? -(float) $this->amount : (float) $this->amount;
    }
}
