<?php

namespace App\Exports;

use App\Models\Product;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * The GRN import template of an invoice-totals supplier (Unilever): every active product of the supplier with
 * its conversion factor, so only the delivered rows need units, net value and sales tax. Rows left empty are
 * skipped on import. The invoice's FMR, withholding tax and other charges are entered on the import screen.
 */
class GoodsReceiptNoteInvoiceTotalsTemplateExport implements FromArray, ShouldAutoSize, WithHeadings
{
    public function __construct(private int $supplierId) {}

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'Product Code',
            'Product Name',
            'Units',
            'Conversion Factor',
            'Net Value',
            'Sales Tax Value',
            'Selling Price',
            'Promotional Price',
            'Priority Order',
            'Batch Number',
            'Must Sell Before',
            'Manufacturing Date',
            'Expiry Date',
        ];
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        return Product::query()
            ->where('supplier_id', $this->supplierId)
            ->where('is_active', true)
            // In the order the SKUs were imported, so the sheet follows the supplier's own list.
            ->orderBy('id')
            ->get(['product_code', 'product_name', 'uom_conversion_factor'])
            ->map(fn (Product $product) => [
                $product->product_code,
                $product->product_name,
                null,
                (float) $product->uom_conversion_factor,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
            ])
            ->all();
    }
}
