<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesSettlementItemBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'sales_settlement_item_id',
        'stock_batch_id',
        'batch_code',
        'quantity_issued',
        'quantity_sold',
        'quantity_sold_domestic',
        'quantity_returned',
        'quantity_shortage',
        'unit_cost',
        'selling_price',
        'domestic_selling_price',
        'is_promotional',
    ];

    protected $casts = [
        'quantity_issued' => 'decimal:3',
        'quantity_sold' => 'decimal:3',
        'quantity_sold_domestic' => 'decimal:3',
        'quantity_returned' => 'decimal:3',
        'quantity_shortage' => 'decimal:3',
        'unit_cost' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'domestic_selling_price' => 'decimal:2',
        'is_promotional' => 'boolean',
    ];

    /**
     * Sales value of this batch line: the Commercial bottles at the batch selling price
     * and the Domestic bottles at the Domestic rate saved on the line.
     */
    public function salesValue(): float
    {
        $quantityDomestic = (float) $this->quantity_sold_domestic;

        return ((float) $this->quantity_sold - $quantityDomestic) * (float) $this->selling_price
            + $quantityDomestic * (float) ($this->domestic_selling_price ?? $this->selling_price);
    }

    public function salesSettlementItem(): BelongsTo
    {
        return $this->belongsTo(SalesSettlementItem::class);
    }

    public function stockBatch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class);
    }
}
