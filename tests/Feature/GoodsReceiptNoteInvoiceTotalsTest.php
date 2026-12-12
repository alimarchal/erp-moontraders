<?php

use App\Models\GoodsReceiptNote;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\GrnInvoiceTotalsService;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    foreach (['goods-receipt-note-list', 'goods-receipt-note-create', 'goods-receipt-note-edit', 'goods-receipt-note-import'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    Uom::factory()->create(['id' => 33, 'uom_name' => 'Case', 'symbol' => 'CS', 'enabled' => true]);
    Uom::factory()->create(['id' => 24, 'uom_name' => 'Piece', 'symbol' => 'PCS', 'enabled' => true]);

    $this->supplier = Supplier::factory()->create([
        'disabled' => false,
        'qty_entry_mode' => 'invoice_totals',
        'is_fmr_allowed' => true,
        'grn_invoice_types' => [['code' => 'UPL', 'fmr_rate' => 0.8], ['code' => 'UPFL', 'fmr_rate' => 0.48]],
    ]);
    $this->warehouse = Warehouse::factory()->create(['disabled' => false]);

    $this->user = User::factory()->create(['supplier_id' => $this->supplier->id, 'default_warehouse_id' => $this->warehouse->id]);
    $this->user->givePermissionTo('goods-receipt-note-list', 'goods-receipt-note-create', 'goods-receipt-note-edit', 'goods-receipt-note-import');
    $this->actingAs($this->user);

    // Two lines of the Unilever invoice 401420318 (UPFL).
    $this->soup = Product::factory()->create(['product_code' => 'KNORR SOUP 72X51G', 'supplier_id' => $this->supplier->id, 'uom_conversion_factor' => 72, 'is_active' => true, 'is_powder' => true]);
    $this->cube = Product::factory()->create(['product_code' => 'KNORR CUBE 288X18G', 'supplier_id' => $this->supplier->id, 'uom_conversion_factor' => 288, 'is_active' => true, 'is_powder' => false]);
});

/**
 * @param  list<array<string, mixed>>  $rows
 */
function invoiceTotalsFile(array $rows): UploadedFile
{
    $headers = ['Product Code', 'Product Name', 'Units', 'Conversion Factor', 'Net Value', 'Sales Tax Value', 'Selling Price', 'Batch Number'];
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();

    foreach ($headers as $column => $header) {
        $sheet->setCellValue([$column + 1, 1], $header);

        foreach ($rows as $row => $values) {
            $sheet->setCellValue([$column + 1, $row + 2], $values[$header] ?? '');
        }
    }

    $path = tempnam(sys_get_temp_dir(), 'grn_invoice_').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'unilever.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/**
 * @return array<string, mixed>
 */
function invoiceTotalsImport(UploadedFile $file, array $overrides = []): array
{
    return array_merge([
        'supplier_id' => test()->supplier->id,
        'warehouse_id' => test()->warehouse->id,
        'receipt_date' => '2026-12-06',
        'supplier_invoice_number' => '401420318',
        'supplier_invoice_date' => '2026-12-04',
        'invoice_type' => 'UPFL',
        'invoice_amount' => 103475.77,
        'invoice_withholding_tax' => 120.00,
        'invoice_other_charges' => 0,
        // 17,980.94 + 3,236.57 + 79,327.67 + 14,278.98 + 120.00
        'invoice_net_payable' => 114944.16,
        'import_file' => $file,
    ], $overrides);
}

function deliveredRows(): array
{
    return [
        ['Product Code' => 'KNORR SOUP 72X51G', 'Units' => 144, 'Conversion Factor' => 72, 'Net Value' => 17980.94, 'Sales Tax Value' => 3236.57, 'Batch Number' => 'B-1'],
        ['Product Code' => 'KNORR CUBE 288X18G', 'Units' => 1440, 'Conversion Factor' => 288, 'Net Value' => 79327.67, 'Sales Tax Value' => 14278.98],
    ];
}

it('splits the invoice FMR, withholding tax and other charges across the lines to the paisa', function () {
    $shares = GrnInvoiceTotalsService::allocate(100.00, [1, 1, 1]);

    expect($shares)->toBe([33.34, 33.33, 33.33])
        ->and(array_sum(GrnInvoiceTotalsService::allocate(5978.85, [17980.94, 79327.67, 6404.06, 101250.98])))->toEqualWithDelta(5978.85, 0.0001)
        ->and(GrnInvoiceTotalsService::allocate(50.00, [0, 0]))->toBe([0.0, 0.0]);
});

it('imports an invoice-totals file into a draft GRN whose lines add up exactly to the invoice', function () {
    $response = $this->post(route('goods-receipt-notes.import'), invoiceTotalsImport(invoiceTotalsFile(deliveredRows())));

    $grn = GoodsReceiptNote::with('items')->latest('id')->first();
    $response->assertRedirect(route('goods-receipt-notes.edit', $grn));

    // FMR left empty: the invoice amount at the UPFL rate, 103,475.77 × 0.48% = 496.68.
    expect($grn->invoice_type)->toBe('UPFL')
        ->and((float) $grn->fmr_rate)->toBe(0.48)
        ->and((float) $grn->fmr_amount)->toBe(496.68)
        ->and((float) $grn->invoice_net_payable)->toBe(114944.16)
        ->and((float) $grn->grand_total)->toBe(114944.16)
        ->and($grn->items)->toHaveCount(2)
        ->and(round((float) $grn->items->sum('fmr_allowance'), 2))->toBe(496.68)
        ->and(round((float) $grn->items->sum('withholding_tax'), 2))->toBe(120.00);

    $soup = $grn->items->firstWhere('product_id', $this->soup->id);

    // The net value is after FMR: the line carries its value before FMR, and FMR as income.
    expect((float) $soup->discounted_value_before_tax)->toBe(17980.94)
        ->and((float) $soup->extended_value)->toBe(round(17980.94 + (float) $soup->fmr_allowance, 2))
        ->and((float) $soup->quantity_received)->toBe(144.0)
        ->and((float) $soup->qty_in_purchase_uom)->toBe(2.0)
        ->and((float) $soup->total_value_with_taxes)->toBe(round(17980.94 + 3236.57 + (float) $soup->withholding_tax, 2))
        ->and((float) $soup->unit_cost)->toEqualWithDelta((17980.94 + 3236.57 + (float) $soup->withholding_tax + (float) $soup->fmr_allowance) / 144, 0.000001)
        ->and($soup->batch_number)->toBe('B-1');
});

it('refuses an import whose lines miss the invoice net payable and saves nothing', function () {
    $response = $this->post(route('goods-receipt-notes.import'), invoiceTotalsImport(invoiceTotalsFile(deliveredRows()), ['invoice_net_payable' => 115000.00]));

    $response->assertSessionHasErrors('invoice_net_payable');
    expect(GoodsReceiptNote::count())->toBe(0);
});

it('refuses an import row whose conversion factor differs from the product', function () {
    $rows = deliveredRows();
    $rows[1]['Conversion Factor'] = 144;

    $this->post(route('goods-receipt-notes.import'), invoiceTotalsImport(invoiceTotalsFile($rows)))
        ->assertSessionHasErrors('import_file');

    expect(GoodsReceiptNote::count())->toBe(0);
});

it('skips template rows left empty and requires the invoice type', function () {
    $rows = array_merge(deliveredRows(), [['Product Code' => 'NOT DELIVERED', 'Conversion Factor' => 12]]);

    $this->post(route('goods-receipt-notes.import'), invoiceTotalsImport(invoiceTotalsFile($rows)))
        ->assertSessionHasNoErrors();
    expect(GoodsReceiptNote::first()->items)->toHaveCount(2);

    $this->post(route('goods-receipt-notes.import'), invoiceTotalsImport(invoiceTotalsFile(deliveredRows()), ['invoice_type' => '', 'supplier_invoice_number' => 'OTHER']))
        ->assertSessionHasErrors('invoice_type');
});

it('rebuilds manually entered invoice-totals lines on the server from units, net value and sales tax', function () {
    $line = fn (Product $product, int $units, float $net, float $tax) => [
        'product_id' => $product->id,
        'stock_uom_id' => 24,
        'purchase_uom_id' => 33,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => 1,
        'quantity_received' => 1,
        'quantity_accepted' => 1,
        // Whatever the page sent for the cost, the server works it out again.
        'unit_cost' => 1,
        'units' => $units,
        'net_value' => $net,
        'sales_tax_value' => $tax,
    ];

    $this->post(route('goods-receipt-notes.store'), [
        'receipt_date' => '2026-12-06',
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'supplier_invoice_number' => 'MANUAL-1',
        'invoice_type' => 'UPL',
        'fmr_amount' => 100.00,
        'invoice_withholding_tax' => 120.00,
        'invoice_other_charges' => 10.00,
        'invoice_net_payable' => 114954.16,
        'confirm_unusual_factor' => 1,
        'items' => [
            $line($this->soup, 144, 17980.94, 3236.57),
            $line($this->cube, 1440, 79327.67, 14278.98),
        ],
    ])->assertSessionHasNoErrors();

    $grn = GoodsReceiptNote::with('items')->sole();
    $cube = $grn->items->firstWhere('product_id', $this->cube->id);

    expect((float) $grn->fmr_amount)->toBe(100.00)
        ->and((float) $grn->fmr_rate)->toBe(0.8)
        ->and(round((float) $grn->items->sum('total_value_with_taxes'), 2))->toBe(114954.16)
        ->and(round((float) $grn->items->sum('other_charges'), 2))->toBe(10.00)
        ->and((float) $cube->uom_conversion_factor)->toBe(288.0)
        ->and((float) $cube->qty_in_purchase_uom)->toBe(5.0)
        ->and((float) $cube->unit_cost)->toBeGreaterThan(65.0);
});

it('gives an invoice-totals supplier a template of all its products, in the order they were imported, with their conversion factors', function () {
    $response = $this->get(route('goods-receipt-notes.import-template', ['supplier_id' => $this->supplier->id]));

    $response->assertOk();
    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();

    expect($sheet[0])->toContain('Units', 'Net Value', 'Sales Tax Value', 'Conversion Factor')
        ->and(array_column(array_slice($sheet, 1), 0))->toBe(['KNORR SOUP 72X51G', 'KNORR CUBE 288X18G']);
});

it('starts a supplier user on their supplier and default warehouse', function () {
    $this->get(route('goods-receipt-notes.create'))
        ->assertOk()
        ->assertViewHas('defaultSupplierId', $this->supplier->id)
        ->assertViewHas('defaultWarehouseId', $this->warehouse->id);
});

it('shows the invoice totals of an invoice-totals GRN and whether its lines match the invoice', function () {
    $this->post(route('goods-receipt-notes.import'), invoiceTotalsImport(invoiceTotalsFile(deliveredRows())));

    $this->get(route('goods-receipt-notes.show', GoodsReceiptNote::sole()))
        ->assertOk()
        ->assertSee('Invoice totals')
        ->assertSee('UPFL · FMR 0.48%')
        ->assertSee('Matches the invoice ✓')
        ->assertSee('114,944.16');
});

/**
 * A line counted in pieces, as the opening stock import makes it: factor 1, cost at the invoice price.
 *
 * @return array<string, mixed>
 */
function openingStockLine(Product $product, int $pieces, float $price): array
{
    $value = round($pieces * $price, 2);

    return [
        'product_id' => $product->id,
        'stock_uom_id' => 24,
        'purchase_uom_id' => 24,
        'qty_in_purchase_uom' => $pieces,
        'uom_conversion_factor' => 1,
        'qty_in_stock_uom' => $pieces,
        'quantity_received' => $pieces,
        'quantity_accepted' => $pieces,
        'unit_price_per_case' => $price,
        'extended_value' => $value,
        'discounted_value_before_tax' => $value,
        'total_value_with_taxes' => $value,
        'unit_cost' => $price,
        'selling_price' => $price + 10,
    ];
}

it('saves an opening stock GRN of an invoice-totals supplier as counted, without asking for an invoice', function () {
    $grn = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'received_by' => $this->user->id,
        'is_opening_stock' => true,
    ]);

    $this->put(route('goods-receipt-notes.update', $grn), [
        'receipt_date' => '2026-12-06',
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'items' => [openingStockLine($this->soup, 432, 147.3440)],
    ])->assertSessionHasNoErrors();

    $line = $grn->items()->sole();

    expect($grn->fresh()->invoice_net_payable)->toBeNull()
        ->and((float) $line->uom_conversion_factor)->toBe(1.0)
        ->and((float) $line->quantity_accepted)->toBe(432.0)
        ->and((float) $line->unit_cost)->toBe(147.344)
        ->and((float) $line->fmr_allowance)->toBe(0.0)
        ->and((float) $line->withholding_tax)->toBe(0.0);
});

it('does not take a posted opening stock factor of 1 as the usual factor of a later GRN', function () {
    $openingStock = GoodsReceiptNote::factory()->create([
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'is_opening_stock' => true,
        'status' => 'posted',
    ]);
    $openingStock->items()->create([...openingStockLine($this->soup, 432, 147.34), 'line_no' => 1, 'total_cost' => 63650.88]);

    $this->post(route('goods-receipt-notes.store'), [
        'receipt_date' => '2026-12-06',
        'supplier_id' => $this->supplier->id,
        'warehouse_id' => $this->warehouse->id,
        'supplier_invoice_number' => 'AFTER-OPENING-1',
        'invoice_type' => 'UPL',
        'fmr_amount' => 0,
        'invoice_net_payable' => 21217.51,
        'items' => [[
            'product_id' => $this->soup->id,
            'stock_uom_id' => 24,
            'purchase_uom_id' => 33,
            'uom_conversion_factor' => 1,
            'qty_in_stock_uom' => 1,
            'quantity_received' => 144,
            'quantity_accepted' => 144,
            'unit_cost' => 1,
            'units' => 144,
            'net_value' => 17980.94,
            'sales_tax_value' => 3236.57,
        ]],
    ])->assertSessionHasNoErrors();

    expect((float) GoodsReceiptNote::where('supplier_invoice_number', 'AFTER-OPENING-1')->sole()->items()->sole()->uom_conversion_factor)->toBe(72.0);
});
