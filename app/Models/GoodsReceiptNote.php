<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class GoodsReceiptNote extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'grn_number',
        'receipt_date',
        'supplier_id',
        'warehouse_id',
        'purchase_order_id',
        'supplier_invoice_number',
        'supplier_invoice_date',
        'invoice_type',
        'invoice_amount',
        'fmr_rate',
        'fmr_amount',
        'invoice_withholding_tax',
        'invoice_other_charges',
        'invoice_net_payable',
        'total_quantity',
        'total_amount',
        'tax_amount',
        'freight_charges',
        'other_charges',
        'grand_total',
        'status',
        'received_by',
        'verified_by',
        'posted_at',
        'reversed_at',
        'reversed_by',
        'journal_entry_id',
        'notes',
        'is_opening_stock',
    ];

    protected $casts = [
        'receipt_date' => 'date',
        'supplier_invoice_date' => 'date',
        'invoice_amount' => 'decimal:2',
        'fmr_rate' => 'decimal:3',
        'fmr_amount' => 'decimal:2',
        'invoice_withholding_tax' => 'decimal:2',
        'invoice_other_charges' => 'decimal:2',
        'invoice_net_payable' => 'decimal:2',
        'total_quantity' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'freight_charges' => 'decimal:2',
        'other_charges' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'posted_at' => 'datetime',
        'reversed_at' => 'datetime',
        'is_opening_stock' => 'boolean',
    ];

    /**
     * Entered as invoice totals: the supplier's net payable is recorded and the lines carry the split charges.
     */
    public function isInvoiceTotals(): bool
    {
        return $this->invoice_net_payable !== null;
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptNoteItem::class, 'grn_id')->orderBy('line_no');
    }

    /**
     * Corrections posted against this GRN after it was posted, newest first.
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(GrnCorrection::class)->latest('corrected_at')->latest('id');
    }

    /**
     * The draft or posted Ledger Register invoice row raised when this GRN was posted.
     */
    public function ledgerEntry(): HasOne
    {
        return $this->hasOne(LedgerRegister::class, 'goods_receipt_note_id');
    }

    /**
     * Ledger Register rows of this GRN's supplier that carry the same document number as the
     * supplier invoice, other than the row raised from this GRN. Rows entered by hand before
     * the GRN was posted (invoice, online payment, claim ...) are found this way.
     *
     * @return Collection<int, LedgerRegister>
     */
    public function matchingLedgerEntries(): Collection
    {
        $invoiceNumber = trim((string) $this->supplier_invoice_number);

        if ($invoiceNumber === '') {
            return new Collection;
        }

        return LedgerRegister::query()
            ->where('supplier_id', $this->supplier_id)
            ->where('document_number', $invoiceNumber)
            ->where(fn ($query) => $query->whereNull('goods_receipt_note_id')->orWhere('goods_receipt_note_id', '!=', $this->id))
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    public function scopeReceiptDateFrom($query, $date)
    {
        return $query->whereDate('receipt_date', '>=', $date);
    }

    public function scopeReceiptDateTo($query, $date)
    {
        return $query->whereDate('receipt_date', '<=', $date);
    }
}
