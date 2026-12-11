<?php

namespace App\Imports;

use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Reads the GRN lines of an invoice-totals supplier (Unilever) as its invoice prints them: units, net value and
 * sales tax per product. A row with no units and no net value is skipped, so the template can list every product
 * of the supplier and only the delivered ones need filling. The invoice's FMR, withholding tax and other charges
 * are not in the file: they are entered once on the import screen and split across these lines afterwards.
 */
class GoodsReceiptNoteInvoiceTotalsImport implements ToCollection, WithHeadingRow
{
    /** @var int */
    private const DEFAULT_PURCHASE_UOM_ID = 33; // Case

    /** @var int */
    private const DEFAULT_STOCK_UOM_ID = 24; // Piece

    /** @var list<array<string, mixed>> */
    private array $lines = [];

    /** @var array<int, string> */
    private array $rowErrors = [];

    public function __construct(private int $supplierId) {}

    public function collection(Collection $rows): void
    {
        $products = Product::query()
            ->where('supplier_id', $this->supplierId)
            ->where('is_active', true)
            ->get()
            ->keyBy(fn (Product $product) => mb_strtolower(trim($product->product_code)));

        foreach ($rows as $rowIndex => $row) {
            $rowNumber = $rowIndex + 2; // 1-based, after the heading row

            $productCode = trim((string) ($row['product_code'] ?? ''));
            $units = $this->number($row['units'] ?? null);
            $netValue = $this->number($row['net_value'] ?? null);

            if (($units ?? 0) == 0 && ($netValue ?? 0) == 0) {
                continue;
            }

            if ($productCode === '') {
                $this->rowErrors[$rowNumber] = "Row {$rowNumber}: Product code is required.";

                continue;
            }

            $product = $products->get(mb_strtolower($productCode));

            if (! $product) {
                $this->rowErrors[$rowNumber] = "Row {$rowNumber}: Product code '{$productCode}' not found or does not belong to this supplier.";

                continue;
            }

            if (! ($units > 0)) {
                $this->rowErrors[$rowNumber] = "Row {$rowNumber}: Units must be greater than 0.";

                continue;
            }

            if (! ($netValue > 0)) {
                $this->rowErrors[$rowNumber] = "Row {$rowNumber}: Net value must be greater than 0.";

                continue;
            }

            $productFactor = (float) ($product->uom_conversion_factor ?: 1);
            $fileFactor = $this->number($row['conversion_factor'] ?? null);

            if ($fileFactor !== null && abs($fileFactor - $productFactor) > 0.0001) {
                $this->rowErrors[$rowNumber] = sprintf(
                    "Row %d: conversion factor %s does not match the product '%s' (%s). Correct the file or the product.",
                    $rowNumber,
                    $this->plain($fileFactor),
                    $product->product_code,
                    $this->plain($productFactor)
                );

                continue;
            }

            $salesTax = $this->number($row['sales_tax_value'] ?? null) ?? 0.0;

            if ($salesTax < 0) {
                $this->rowErrors[$rowNumber] = "Row {$rowNumber}: Sales tax cannot be negative.";

                continue;
            }

            $sellingPrice = $this->number($row['selling_price'] ?? null);
            $promotionalPrice = $this->number($row['promotional_price'] ?? null);
            $priority = $this->number($row['priority_order'] ?? null);

            $this->lines[] = [
                'product_id' => $product->id,
                'stock_uom_id' => self::DEFAULT_STOCK_UOM_ID,
                'purchase_uom_id' => self::DEFAULT_PURCHASE_UOM_ID,
                'units' => $units,
                'net_value' => $netValue,
                'sales_tax_value' => $salesTax,
                'uom_conversion_factor' => $productFactor,
                'selling_price' => $promotionalPrice > 0 ? round($promotionalPrice, 2) : ($sellingPrice !== null ? round($sellingPrice, 2) : (float) $product->unit_sell_price),
                'promotional_price' => $promotionalPrice > 0 ? round($promotionalPrice, 2) : null,
                'priority_order' => $priority !== null && $priority >= 1 && $priority <= 99 ? (int) $priority : 99,
                'must_sell_before' => $this->date($row['must_sell_before'] ?? null),
                'batch_number' => trim((string) ($row['batch_number'] ?? '')) ?: null,
                'manufacturing_date' => $this->date($row['manufacturing_date'] ?? null),
                'expiry_date' => $this->date($row['expiry_date'] ?? null),
            ];
        }
    }

    /**
     * The invoice lines read, before the invoice's charges are split across them.
     *
     * @return list<array<string, mixed>>
     */
    public function getLines(): array
    {
        return $this->lines;
    }

    /**
     * @return array<int, string>
     */
    public function getRowErrors(): array
    {
        return $this->rowErrors;
    }

    public function hasErrors(): bool
    {
        return $this->rowErrors !== [];
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $clean = is_string($value) ? str_replace([',', ' '], '', $value) : $value;

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function plain(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    private function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return is_numeric($value)
                ? Date::excelToDateTimeObject((int) $value)->format('Y-m-d')
                : Carbon::parse((string) $value)->format('Y-m-d');
        } catch (\Exception) {
            return null;
        }
    }
}
