@php $grnLayout = $grnLayout ?? 'classic'; @endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="grn-head-title">Create Goods Receipt Note</h2>
            <div class="grn-head-actions">
                @if (\App\Http\Controllers\GoodsReceiptNoteController::canViewHelp(auth()->user()))
                    <a href="{{ route('goods-receipt-notes.help') }}" class="grn-head-btn" title="How GRN works">
                        <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z" /></svg>
                        <span class="grn-head-label">How GRN works</span>
                    </a>
                @endif
                @can('goods-receipt-note-import')
                    <button type="button" x-data @click="$dispatch('open-import-modal')" class="grn-head-btn" title="Import a GRN from Excel">
                        <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" /></svg>
                        <span class="grn-head-label">Import Excel</span>
                    </button>
                @endcan
                @can('opening-stock-create')
                    <button type="button" x-data @click="$dispatch('open-opening-stock-modal')" class="grn-head-btn" title="Enter opening stock">
                        <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>
                        <span class="grn-head-label">Opening stock</span>
                    </button>
                @endcan
                <a href="{{ route('goods-receipt-notes.index') }}" class="grn-head-btn is-icon" aria-label="Back to GRNs" title="Back to GRNs">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 18l-6-6 6-6" /></svg>
                </a>
            </div>
        </div>
    </x-slot>

    @include('goods-receipt-notes.partials.apple-style')
    @if ($grnLayout !== 'classic')
        <style>
            /* Apple canvas for the modern GRN form */
            body { background: #f5f5f7; }
            body .bg-gray-100 { background-color: #f5f5f7; }
            header.bg-white { background: rgba(255,255,255,.8) !important; -webkit-backdrop-filter: blur(20px) saturate(180%); backdrop-filter: blur(20px) saturate(180%); box-shadow: 0 1px 0 rgba(60,60,67,.12) !important; }
        </style>
    @endif

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <x-status-message class="mb-4 mt-4 shadow-md" />
            <div class="{{ $grnLayout === 'classic' ? 'bg-white overflow-hidden shadow-xl sm:rounded-lg' : '' }}">
                <div class="{{ $grnLayout === 'classic' ? 'p-6' : '' }}">
                    <x-validation-errors class="mb-4 mt-4" />

                    <form method="POST" action="{{ route('goods-receipt-notes.store') }}" id="grnForm"
                        x-data="{{ $grnLayout === 'classic' ? 'grnForm('.Js::from($withholdingTaxRate).')' : 'grnLayout(grnForm('.Js::from($withholdingTaxRate).'))' }}"
                        @if ($grnLayout !== 'classic') novalidate x-on:submit="checkBeforeSubmit($event)" @endif
                        x-on:grn-products-loaded.window="if (typeof productsVersion !== 'undefined') { productsVersion++ }">
                        @csrf

                        @if ($grnLayout === 'classic')
                        <div class="grid grid-cols-1 md:grid-cols-5 gap-4 mb-6">
                            <div>
                                <x-label for="receipt_date" value="Receipt Date *" />
                                <x-input id="receipt_date" name="receipt_date" type="date" class="mt-1 block w-full"
                                    :value="old('receipt_date', date('Y-m-d'))" required />
                            </div>

                            <div>
                                <x-label for="supplier_id" value="Supplier *" />
                                <select id="supplier_id" name="supplier_id" required
                                    class="select2 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select Supplier</option>
                                    @foreach ($suppliers as $supplier)
                                                                    <option value="{{ $supplier->id }}" {{ old('supplier_id', $defaultSupplierId) == $supplier->id ?
                                        'selected' : '' }}>
                                                                        {{ $supplier->supplier_name }}
                                                                    </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <x-label for="warehouse_id" value="Warehouse *" />
                                <select id="warehouse_id" name="warehouse_id" required
                                    class="select2 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                                    <option value="">Select Warehouse</option>
                                    @foreach ($warehouses as $warehouse)
                                                                    <option value="{{ $warehouse->id }}" {{ old('warehouse_id', $defaultWarehouseId) == $warehouse->id ?
                                        'selected' : '' }}>
                                                                        {{ $warehouse->warehouse_name }}
                                                                    </option>
                                    @endforeach
                                </select>
                            </div>


                            <div>
                                <x-label for="supplier_invoice_date" value="Supplier Invoice Date" />
                                <x-input id="supplier_invoice_date" name="supplier_invoice_date" type="date"
                                    class="mt-1 block w-full" :value="old('supplier_invoice_date', date('Y-m-d'))" />
                            </div>

                            <div>
                                <x-label for="supplier_invoice_number" value="Supplier Invoice Number" />
                                <x-input id="supplier_invoice_number" name="supplier_invoice_number" type="text"
                                    class="mt-1 block w-full" :value="old('supplier_invoice_number')" />
                                @error('confirm_unusual_factor')
                                    <div class="md:col-span-full rounded-md border border-amber-300 bg-amber-50 p-3">
                                        <p class="text-sm text-amber-800">{{ $message }}</p>
                                        <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                                            <input type="checkbox" name="confirm_unusual_factor" value="1" class="rounded border-gray-300">
                                            The conversion factor is right
                                        </label>
                                    </div>
                                @enderror
                                @if (old('submitted_form') !== 'import')
                                    @error('supplier_invoice_number')
                                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                        <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                                            <input type="checkbox" name="confirm_split_invoice" value="1" class="rounded border-gray-300">
                                            Same invoice, delivered in parts
                                        </label>
                                    @enderror
                                @endif
                            </div>

                        </div>

                        <hr class="my-6 border-gray-200">

                        <x-form-table title="Line Items" :sticky-header="true" :headers="[
        ['label' => '#', 'align' => 'text-center', 'width' => '50px'],
        ['label' => 'Product', 'align' => 'text-left', 'width' => '350px'],
        ['label' => 'Carton Entry<br>Ctn / Loose / Rate per TH', 'align' => 'text-center', 'width' => '260px', 'x_show' => 'isCartonMode'],
        ['label' => 'Purchase<br>UOM', 'align' => 'text-center', 'width' => '120px'],
        ['label' => 'Qty<br>Purchase UOM', 'align' => 'text-center', 'width' => '100px'],
        ['label' => 'Conversion<br>Factor', 'align' => 'text-center', 'width' => '100px'],
        ['label' => 'Qty<br>Stock UOM', 'align' => 'text-center', 'width' => '100px'],
        ['label' => 'Unit<br>Price', 'align' => 'text-center', 'width' => '120px'],
        ['label' => 'Extended<br>Value', 'align' => 'text-center', 'width' => '130px'],
        ['label' => 'Discount<br>Value', 'align' => 'text-center', 'width' => '120px'],
        ['label' => 'FMR<br>Allowance', 'align' => 'text-center', 'width' => '120px'],
        ['label' => 'Discounted Value<br>Before Sales Tax', 'align' => 'text-center', 'width' => '140px'],
        ['label' => 'Excise<br>Duty', 'align' => 'text-center', 'width' => '120px'],
        ['label' => 'Sales Tax<br>Value', 'align' => 'text-center', 'width' => '120px'],
        ['label' => 'Advance<br>Income Tax', 'align' => 'text-center', 'width' => '130px'],
        ['label' => 'Other<br>Charges', 'align' => 'text-center', 'width' => '120px'],
        ['label' => 'Withholding<br>Tax', 'align' => 'text-center', 'width' => '130px', 'x_show' => 'isUnileverPakistan'],
        ['label' => 'Qty<br>Received', 'align' => 'text-center', 'width' => '120px'],
        ['label' => 'Unit<br>Cost', 'align' => 'text-center', 'width' => '120px'],
        ['label' => 'Selling<br>Price', 'align' => 'text-center', 'width' => '120px'],
        ['label' => 'Total Value<br>with Taxes', 'align' => 'text-right', 'width' => '140px'],
        ['label' => 'Action', 'align' => 'text-center', 'width' => '100px'],
    ]">
                            <tbody class="bg-white divide-y divide-gray-200">
                                <template x-for="(item, index) in items" :key="index">
                                    <tr>
                                        <td class="px-2 py-2 text-center text-gray-500 font-medium text-sm"
                                            x-text="index + 1"></td>
                                        <td class="px-2 py-2">
                                            <select :id="`product_${index}`" :name="`items[${index}][product_id]`"
                                                required
                                                class="product-select select2 border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full">
                                                <option value="">Select Product</option>
                                            </select>
                                        </td>
                                        <td class="px-2 py-2" x-show="isCartonMode">
                                            <div class="flex gap-1">
                                                <input type="number" :name="`items[${index}][entered_cartons]`"
                                                    x-model="item.entered_cartons" @input="calculateFromCarton(index)"
                                                    step="0.001" min="0" placeholder="Ctn"
                                                    class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-1/3">
                                                <input type="number" :name="`items[${index}][entered_loose_pieces]`"
                                                    x-model="item.entered_loose_pieces" @input="calculateFromCarton(index)"
                                                    step="1" min="0" placeholder="Loose"
                                                    class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-1/3">
                                                <input type="number" :name="`items[${index}][rate_per_th]`"
                                                    x-model="item.rate_per_th" @input="calculateFromCarton(index)"
                                                    step="0.0001" min="0" placeholder="Rate/TH"
                                                    class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-1/3">
                                            </div>
                                            <div class="mt-1 text-xs text-gray-600 text-center"
                                                x-text="cartonSummary(item)"></div>
                                        </td>
                                        <td class="px-2 py-2">
                                            <select :name="`items[${index}][purchase_uom_id]`"
                                                x-model="item.purchase_uom_id" @change="updateConversionFactor(index)"
                                                class="select2 border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full">
                                                <option value="">Select UOM</option>
                                                @foreach ($uoms as $uom)
                                                    <option value="{{ $uom->id }}">{{ $uom->uom_name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][qty_in_purchase_uom]`"
                                                x-model="item.qty_in_purchase_uom"
                                                @input="calculateFromPurchaseQty(index)" :readonly="isCartonMode" step="0.0001" min="0"
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full"
                                                placeholder="Qty">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][uom_conversion_factor]`"
                                                x-model="item.uom_conversion_factor"
                                                @input="calculateFromPurchaseQty(index)" :readonly="isCartonMode" step="0.0001" min="0"
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full"
                                                placeholder="Factor">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][qty_in_stock_uom]`"
                                                x-model="item.qty_in_stock_uom" readonly
                                                class="border-gray-300 bg-gray-50 rounded-md shadow-sm text-sm w-full text-right font-semibold"
                                                placeholder="0.00">
                                            <input type="hidden" :name="`items[${index}][stock_uom_id]`"
                                                x-model="item.stock_uom_id">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][unit_price_per_case]`"
                                                x-model="item.unit_price_per_case"
                                                @input="calculateFromPurchaseQty(index)" :readonly="isCartonMode" step="0.0001" min="0"
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full"
                                                placeholder="Price">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="text" :value="formatNumber(item.extended_value)" readonly
                                                class="border-gray-300 bg-gray-50 rounded-md shadow-sm text-sm w-full text-right font-semibold"
                                                placeholder="0.00">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][discount_value]`"
                                                x-model="item.discount_value" @input="calculateTaxes(index)" step="0.0001"
                                                min="0"
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full"
                                                placeholder="0.00">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][fmr_allowance]`"
                                                x-model="item.fmr_allowance" @input="calculateTaxes(index)" step="0.0001"
                                                min="0"
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full"
                                                placeholder="0.00">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="text" :value="formatNumber(item.discounted_value_before_tax)"
                                                readonly
                                                class="border-gray-300 bg-gray-50 rounded-md shadow-sm text-sm w-full text-right font-semibold"
                                                placeholder="0.00">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][excise_duty]`"
                                                x-model="item.excise_duty" @input="calculateTaxes(index)" step="0.0001"
                                                min="0"
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full"
                                                placeholder="0.00">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][sales_tax_value]`"
                                                x-model="item.sales_tax_value" @input="onSalesTaxManualEdit(index)"
                                                step="0.0001" min="0"
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm w-full"
                                                placeholder="Auto-calculated">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][advance_income_tax]`"
                                                x-model="item.advance_income_tax" @input="calculateTaxes(index)"
                                                step="0.0001" min="0"
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full"
                                                placeholder="0.00">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][other_charges]`"
                                                x-model="item.other_charges" @input="calculateTaxes(index)" step="0.0001"
                                                min="0"
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full"
                                                placeholder="0.00">
                                        </td>
                                        <td class="px-2 py-2" x-show="isUnileverPakistan">
                                            <input type="number" :name="`items[${index}][withholding_tax]`"
                                                x-model="item.withholding_tax"
                                                @input="onWithholdingTaxManualEdit(index)" step="0.0001" min="0"
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full"
                                                placeholder="0.00">
                                        </td>
                                        <!-- Hidden UOM field - defaults to Piece (ID: 24) -->
                                        <input type="hidden" :name="`items[${index}][stock_uom_id]`"
                                            x-model="item.stock_uom_id">
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][quantity_received]`"
                                                x-model="item.quantity_received" step="0.0001" min="0" required readonly
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full bg-gray-50">
                                            <!-- Hidden quantity_accepted field that mirrors quantity_received -->
                                            <input type="hidden" :name="`items[${index}][quantity_accepted]`"
                                                x-model="item.quantity_received">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="text" :value="formatUnitCost(item.unit_cost)" readonly
                                                class="border-gray-300 bg-gray-50 rounded-md shadow-sm text-sm w-full text-right">
                                            <!-- Hidden input to submit unit_cost value -->
                                            <input type="hidden" :name="`items[${index}][unit_cost]`"
                                                x-model="item.unit_cost">
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" :name="`items[${index}][selling_price]`"
                                                x-model="item.selling_price" step="0.0001" min="0"
                                                @input="validateSellingPrice(index)"
                                                class="border-gray-300 focus:border-indigo-500 rounded-md shadow-sm text-sm w-full">
                                        </td>
                                        <td class="px-2 py-2 text-right text-sm font-semibold"
                                            x-text="formatNumber(item.total_value_with_taxes)"></td>
                                        <td class="px-2 py-2 text-center">
                                            <div class="flex justify-center space-x-1">
                                                <button type="button" @click="openPromoModal(index)"
                                                    class="inline-flex items-center justify-center w-8 h-8 hover:bg-purple-100 rounded-md transition-colors duration-150"
                                                    :class="item.promotional_price ? 'text-orange-600 hover:text-orange-800 hover:bg-orange-100' : 'text-purple-600 hover:text-purple-800'"
                                                    title="Promotional & Batch Details">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none"
                                                        viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7" />
                                                    </svg>
                                                </button>
                                                <button type="button" @click="removeItem(index)"
                                                    class="inline-flex items-center justify-center w-8 h-8 text-red-600 hover:text-red-800 hover:bg-red-100 rounded-md transition-colors duration-150"
                                                    :class="items.length === 1 ? 'opacity-40 cursor-not-allowed hover:bg-transparent hover:text-red-600 pointer-events-none' : ''"
                                                    :disabled="items.length === 1" title="Remove Line">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none"
                                                        viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </td>

                                        <!-- Hidden inputs for promotional fields -->
                                        <input type="hidden" :name="`items[${index}][promotional_price]`"
                                            x-model="item.promotional_price">
                                        <input type="hidden" :name="`items[${index}][selling_strategy]`"
                                            x-model="item.selling_strategy">
                                        <input type="hidden" :name="`items[${index}][priority_order]`"
                                            x-model="item.priority_order">
                                        <input type="hidden" :name="`items[${index}][must_sell_before]`"
                                            x-model="item.must_sell_before">
                                        <input type="hidden" :name="`items[${index}][manufacturing_date]`"
                                            x-model="item.manufacturing_date">
                                        <input type="hidden" :name="`items[${index}][expiry_date]`"
                                            x-model="item.expiry_date">
                                        <input type="hidden" :name="`items[${index}][batch_number]`"
                                            x-model="item.batch_number">
                                        <input type="hidden" :name="`items[${index}][lot_number]`"
                                            x-model="item.lot_number">
                                        <input type="hidden" :name="`items[${index}][storage_location]`"
                                            x-model="item.storage_location">
                                        <input type="hidden" :name="`items[${index}][quality_status]`"
                                            x-model="item.quality_status">

                                        <!-- Hidden calculated fields -->
                                        <input type="hidden" :name="`items[${index}][extended_value]`"
                                            x-model="item.extended_value">
                                        <input type="hidden" :name="`items[${index}][discounted_value_before_tax]`"
                                            x-model="item.discounted_value_before_tax">
                                        <input type="hidden" :name="`items[${index}][total_value_with_taxes]`"
                                            x-model="item.total_value_with_taxes">
                                    </tr>
                                </template>
                            </tbody>
                            <tfoot class="bg-gray-50">
                                <tr class="font-semibold bg-gray-100">
                                    <td class="px-2 py-2"></td>
                                    <td class="px-2 py-2 text-right">Totals:</td>
                                    <td class="px-2 py-2" x-show="isCartonMode"></td>
                                    <td class="px-2 py-2"></td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.qty_in_purchase_uom) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2"></td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.qty_in_stock_uom) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2"></td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.extended_value) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.discount_value) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.fmr_allowance) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.discounted_value_before_tax) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.excise_duty) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.sales_tax_value) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.advance_income_tax) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.other_charges) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right" x-show="isUnileverPakistan"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.withholding_tax) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.quantity_received) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.total_cost) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right"
                                        x-text="formatNumber(items.reduce((sum, item) => sum + (parseFloat(item.selling_price) || 0), 0))">
                                    </td>
                                    <td class="px-2 py-2 text-right font-bold text-lg"
                                        x-text="formatNumber(grandTotal)"></td>
                                    <td class="px-2 py-2"></td>
                                </tr>
                                <tr>
                                    <td colspan="21" class="px-2 py-2">
                                        <div class="flex items-center gap-2">
                                            <button type="button" @click="addItems()"
                                                class="inline-flex items-center px-3 py-1 bg-blue-600 text-white text-sm rounded-md hover:bg-blue-700">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 mr-1" fill="none"
                                                    viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M12 4v16m8-8H4" />
                                                </svg>
                                                Add Line
                                            </button>
                                            <input type="number" x-model.number="addLineCount" min="1"
                                                class="w-16 text-center border border-gray-300 rounded-md shadow-sm text-sm px-1 py-1"
                                                placeholder="1">
                                            <span class="text-xs text-gray-500">lines</span>
                                        </div>
                                    </td>
                                </tr>
                            </tfoot>
                        </x-form-table>

                        <hr class="my-6 border-gray-200">

                        <div class="mt-4">
                            <x-label for="notes" value="Notes" />
                            <textarea id="notes" name="notes" rows="3"
                                class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">{{ old('notes') }}</textarea>
                        </div>

                        <div class="flex items-center justify-end mt-6">
                            <x-button>
                                Create GRN
                            </x-button>
                        </div>
                        @else
                            @include('goods-receipt-notes.partials.form-option-'.$grnLayout, ['grn' => null, 'submitLabel' => 'Create GRN'])
                        @endif

                        <!-- Promotional Details Modal -->
                        <div x-show="showPromoModal" x-cloak @keydown.escape.window="showPromoModal = false"
                            class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4"
                            aria-labelledby="modal-title" role="dialog" aria-modal="true">

                            <!-- Background Overlay -->
                            <div @click="showPromoModal = false"
                                class="fixed inset-0 bg-black bg-opacity-50 transition-opacity" aria-hidden="true">
                            </div>

                            <!-- Modal Content -->
                            <div class="relative bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-[90vh] overflow-hidden"
                                @click.stop>

                                <!-- Header with Close Button -->
                                <div class="bg-white px-6 py-4 border-b border-gray-200">
                                    <div class="flex items-center justify-between">
                                        <h3 class="text-lg font-semibold text-gray-900">
                                            Promotional & Batch Details
                                        </h3>
                                        <button type="button" @click="showPromoModal = false"
                                            class="text-gray-400 hover:text-gray-500 focus:outline-none">
                                            <svg class="h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none"
                                                viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>

                                <!-- Body -->
                                <div class="px-6 py-4 overflow-y-auto max-h-[calc(90vh-140px)]">
                                    <template x-if="currentEditIndex !== null">
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Promotional Price
                                                </label>
                                                <input type="number" x-model="items[currentEditIndex].promotional_price"
                                                    step="0.0001" min="0"
                                                    class="block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm"
                                                    placeholder="Leave empty if not promotional">
                                                <p class="text-xs text-gray-500 mt-1">Enter a promotional price to mark
                                                    this batch as promotional</p>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Selling Strategy
                                                </label>
                                                <select x-model="items[currentEditIndex].selling_strategy"
                                                    class="block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                                                    <option value="fifo">FIFO (First In, First Out)</option>
                                                    <option value="lifo">LIFO (Last In, First Out)</option>
                                                    <option value="priority">Priority Based (Use priority number below)
                                                    </option>
                                                    <option value="expiry_first">Expiry Date First</option>
                                                </select>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Priority (1-10)
                                                </label>
                                                <select x-model="items[currentEditIndex].priority_order"
                                                    class="block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                                                    <option value="">None (Normal FIFO)</option>
                                                    <option value="1">1 - Highest Priority (Sell First)</option>
                                                    <option value="2">2</option>
                                                    <option value="3">3</option>
                                                    <option value="4">4</option>
                                                    <option value="5">5</option>
                                                    <option value="6">6</option>
                                                    <option value="7">7</option>
                                                    <option value="8">8</option>
                                                    <option value="9">9</option>
                                                    <option value="10">10 - Lowest Priority</option>
                                                </select>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Must Sell Before
                                                </label>
                                                <input type="date" x-model="items[currentEditIndex].must_sell_before"
                                                    class="block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Manufacturing Date
                                                </label>
                                                <input type="date" x-model="items[currentEditIndex].manufacturing_date"
                                                    class="block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Expiry Date
                                                </label>
                                                <input type="date" x-model="items[currentEditIndex].expiry_date"
                                                    class="block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                                            </div>

                                            <!-- Batch Tracking Fields (Optional - Auto-generated if not entered) -->
                                            <div class="md:col-span-2 mt-4 pt-4 border-t border-gray-200">
                                                <h4 class="text-sm font-semibold text-gray-700 mb-3">
                                                    Batch Tracking (Optional - Auto-generated if empty)
                                                </h4>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Batch Number
                                                </label>
                                                <input type="text" x-model="items[currentEditIndex].batch_number"
                                                    class="block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm"
                                                    placeholder="Leave empty for auto-generation">
                                                <p class="text-xs text-gray-500 mt-1">Supplier's batch code (optional)
                                                </p>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Lot Number
                                                </label>
                                                <input type="text" x-model="items[currentEditIndex].lot_number"
                                                    class="block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm"
                                                    placeholder="Leave empty for auto-generation">
                                                <p class="text-xs text-gray-500 mt-1">Internal lot code (optional)</p>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Storage Location
                                                </label>
                                                <input type="text" x-model="items[currentEditIndex].storage_location"
                                                    class="block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm"
                                                    placeholder="e.g., Rack A-1, Bin 5">
                                                <p class="text-xs text-gray-500 mt-1">Warehouse location (optional)</p>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                                    Quality Status
                                                </label>
                                                <select x-model="items[currentEditIndex].quality_status"
                                                    class="block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                                                    <option value="approved">Approved (Ready to sell)</option>
                                                    <option value="pending">Pending QC</option>
                                                    <option value="rejected">Rejected</option>
                                                </select>
                                            </div>
                                        </div>
                                    </template>
                                </div>

                                <!-- Footer -->
                                <div class="bg-gray-50 px-6 py-4 border-t border-gray-200 flex justify-end space-x-3">
                                    <button type="button"
                                        @click="clearPromoFields(currentEditIndex); showPromoModal = false"
                                        class="inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                        Clear All
                                    </button>
                                    <button type="button" @click="savePromoModal()"
                                        class="inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-blue-600 text-sm font-medium text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                        Save & Close
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            let allProducts = []; // Will be loaded via AJAX when supplier i                   s selected
            const allSuppliers = @json($suppliers); // All suppliers with sales_tax
            const oldItems = @json(old('items', []));
            const defaultUomId = 24; // Piece UOM
            const defaultPurchaseUomId = 33; // Case UOM

            @php
                $invoiceHeaderDefaults = [
                    'invoice_type' => (string) old('invoice_type', ''),
                    'invoice_amount' => (string) old('invoice_amount', ''),
                    'fmr_amount' => (string) old('fmr_amount', ''),
                    'fmr_touched' => old('fmr_amount') !== null && old('fmr_amount') !== '',
                    'invoice_withholding_tax' => (string) old('invoice_withholding_tax', ''),
                    'invoice_other_charges' => (string) old('invoice_other_charges', ''),
                    'invoice_net_payable' => (string) old('invoice_net_payable', ''),
                ];
            @endphp
            function grnForm(withholdingTaxRate = 0) {
                return {
                    showPromoModal: false,
                    currentEditIndex: null,
                    isOpeningStock: false,
                    supplierSalesTaxRate: 18.00, // Default sales tax rate
                    withholdingTaxRate: parseFloat(withholdingTaxRate) || 0,
                    isUnileverPakistan: false,
                    isFmrAllowed: false,
                    isCartonMode: false,
                    isInvoiceTotals: false,
                    invoiceTypes: [],
                    invoiceHeader: @js($invoiceHeaderDefaults),
                    lineColumns: @json(optional($suppliers->firstWhere('id', (int) old('supplier_id', $defaultSupplierId)))->grn_columns ?? \App\Models\Supplier::resolveGrnLineColumns(null)),

                    items: oldItems.length > 0 ? oldItems.map(item => ({
                        product_id: item.product_id || '',
                        stock_uom_id: item.stock_uom_id || defaultUomId || '',
                        purchase_uom_id: item.purchase_uom_id || defaultPurchaseUomId,
                        qty_in_purchase_uom: parseFloat(item.qty_in_purchase_uom) || 0,
                        uom_conversion_factor: parseFloat(item.uom_conversion_factor) || 1,
                        qty_in_stock_uom: parseFloat(item.qty_in_stock_uom) || 0,
                        entered_cartons: item.entered_cartons ?? '',
                        entered_loose_pieces: item.entered_loose_pieces ?? '',
                        rate_per_th: item.rate_per_th ?? '',
                        unit_price_per_case: parseFloat(item.unit_price_per_case) || 0,
                        extended_value: parseFloat(item.extended_value) || (parseFloat(item.qty_in_purchase_uom) || 0) * (parseFloat(item.unit_price_per_case) || 0),
                        discount_value: parseFloat(item.discount_value) || 0,
                        fmr_allowance: parseFloat(item.fmr_allowance) || 0,
                        discounted_value_before_tax: parseFloat(item.discounted_value_before_tax) || 0,
                        excise_duty: parseFloat(item.excise_duty) || 0,
                        sales_tax_value: parseFloat(item.sales_tax_value) || 0,
                        sales_tax_manually_edited: !!(item.sales_tax_value && parseFloat(item.sales_tax_value) > 0),
                        advance_income_tax: parseFloat(item.advance_income_tax) || 0,
                        other_charges: parseFloat(item.other_charges) || 0,
                        withholding_tax: parseFloat(item.withholding_tax) || 0,
                        withholding_tax_manually_edited: !!(item.withholding_tax && parseFloat(item.withholding_tax) > 0),
                        total_value_with_taxes: parseFloat(item.total_value_with_taxes) || 0,
                        manufacturing_date: item.manufacturing_date || '',
                        expiry_date: item.expiry_date || '',
                        quantity_received: parseFloat(item.quantity_received) || 0,
                        quantity_accepted: parseFloat(item.quantity_accepted) || 0,
                        unit_cost: parseFloat(item.unit_cost) || 0,
                        total_cost: parseFloat(item.total_cost) || parseFloat((parseFloat(item.quantity_accepted || 0) * parseFloat(item.unit_cost || 0)).toFixed(4)),
                        selling_price: parseFloat(item.selling_price) || 0,
                        max_selling_price: parseFloat(item.max_selling_price) || parseFloat(item.selling_price) || 0,
                        promotional_price: parseFloat(item.promotional_price) || 0,
                        selling_strategy: item.selling_strategy || 'fifo',
                        priority_order: parseInt(item.priority_order) || null,
                        must_sell_before: item.must_sell_before || '',
                        batch_number: item.batch_number || '',
                        lot_number: item.lot_number || '',
                        storage_location: item.storage_location || '',
                        quality_status: item.quality_status || 'approved',
                        total: parseFloat(item.quantity_accepted || 0) * parseFloat(item.unit_cost || 0)
                    })) : [{
                        product_id: '',
                        stock_uom_id: defaultUomId || '',
                        purchase_uom_id: defaultPurchaseUomId,
                        qty_in_purchase_uom: 0,
                        uom_conversion_factor: 1,
                        qty_in_stock_uom: 0,
                        entered_cartons: '',
                        entered_loose_pieces: '',
                        rate_per_th: '',
                        unit_price_per_case: 0,
                        extended_value: 0,
                        discount_value: 0,
                        fmr_allowance: 0,
                        discounted_value_before_tax: 0,
                        excise_duty: 0,
                        sales_tax_value: 0,
                        sales_tax_manually_edited: false,
                        advance_income_tax: 0,
                        other_charges: 0,
                        withholding_tax: 0,
                        withholding_tax_manually_edited: false,
                        total_value_with_taxes: 0,
                        manufacturing_date: '',
                        expiry_date: '',
                        quantity_received: 0,
                        quantity_accepted: 0,
                        unit_cost: 0,
                        total_cost: 0,
                        selling_price: 0,
                        max_selling_price: 0,
                        promotional_price: 0,
                        selling_strategy: 'fifo',
                        priority_order: null,
                        must_sell_before: '',
                        batch_number: '',
                        lot_number: '',
                        storage_location: '',
                        quality_status: 'approved',
                        total: 0
                    }],

                    addLineCount: 1,

                    addItems() {
                        const count = parseInt(this.addLineCount) || 1;
                        for (let i = 0; i < count; i++) {
                            this.addItem();
                        }
                    },

                    addItem() {
                        const newIndex = this.items.length;
                        this.items.push({
                            product_id: '',
                            stock_uom_id: defaultUomId || '',
                            purchase_uom_id: defaultPurchaseUomId,
                            qty_in_purchase_uom: 0,
                            uom_conversion_factor: 1,
                            qty_in_stock_uom: 0,
                            entered_cartons: '',
                            entered_loose_pieces: '',
                            rate_per_th: '',
                            unit_price_per_case: 0,
                            extended_value: 0,
                            discount_value: 0,
                            fmr_allowance: 0,
                            discounted_value_before_tax: 0,
                            excise_duty: 0,
                            sales_tax_value: 0,
                            sales_tax_manually_edited: false,
                            advance_income_tax: 0,
                            other_charges: 0,
                            withholding_tax: 0,
                            withholding_tax_manually_edited: false,
                            total_value_with_taxes: 0,
                            manufacturing_date: '',
                            expiry_date: '',
                            quantity_received: 0,
                            quantity_accepted: 0,
                            unit_cost: 0,
                            selling_price: 0,
                            max_selling_price: 0,
                            promotional_price: 0,
                            selling_strategy: 'fifo',
                            priority_order: null,
                            must_sell_before: '',
                            batch_number: '',
                            lot_number: '',
                            storage_location: '',
                            quality_status: 'approved',
                            total: 0
                        });

                        // Initialize Select2 for new product dropdown after DOM update
                        this.$nextTick(() => {
                            initializeProductSelect2(newIndex);
                        });
                    },

                    openPromoModal(index) {
                        this.currentEditIndex = index;
                        this.showPromoModal = true;
                    },

                    clearPromoFields(index) {
                        this.items[index].promotional_price = 0;
                        this.items[index].selling_strategy = 'fifo';
                        this.items[index].priority_order = null;
                        this.items[index].must_sell_before = '';
                        this.items[index].manufacturing_date = '';
                        this.items[index].expiry_date = '';
                        this.items[index].batch_number = '';
                        this.items[index].lot_number = '';
                        this.items[index].storage_location = '';
                        this.items[index].quality_status = 'approved';
                    },

                    savePromoModal() {
                        const index = this.currentEditIndex;
                        if (index !== null) {
                            const promoPrice = parseFloat(this.items[index].promotional_price) || 0;
                            if (promoPrice > 0) {
                                this.items[index].selling_price = promoPrice;
                            }
                        }
                        this.showPromoModal = false;
                    },

                    updateConversionFactor(index) {
                        // When purchase UOM changes, update conversion factor from product data
                        const item = this.items[index];
                        const productId = item.product_id;

                        if (productId) {
                            const product = allProducts.find(p => p.id == productId);
                            if (product && product.uom_conversion_factor) {
                                item.uom_conversion_factor = parseFloat(product.uom_conversion_factor) || 1;
                            }
                        }

                        this.calculateFromPurchaseQty(index);
                    },

                    calculateFromPurchaseQty(index) {
                        const item = this.items[index];
                        const qtyInPurchaseUom = parseFloat(item.qty_in_purchase_uom) || 0;
                        const conversionFactor = parseFloat(item.uom_conversion_factor) || 1;
                        const unitPrice = parseFloat(item.unit_price_per_case) || 0;

                        // Calculate Qty in Stock UOM (Qty Purchase UOM × Conversion Factor)
                        item.qty_in_stock_uom = parseFloat((qtyInPurchaseUom * conversionFactor).toFixed(2));

                        // Calculate Extended Value (Qty in Purchase UOM × Unit Price per Case)
                        item.extended_value = parseFloat((qtyInPurchaseUom * unitPrice).toFixed(2));

                        // Set quantity_received same as qty_in_stock_uom
                        item.quantity_received = item.qty_in_stock_uom;
                        item.quantity_accepted = item.qty_in_stock_uom;

                        // Trigger tax calculations
                        this.calculateTaxes(index);
                    },

                    calculateFromCarton(index) {
                        const item = this.items[index];
                        const product = allProducts.find(p => p.id == item.product_id);
                        const perCarton = product ? parseInt(product.pieces_per_carton) || 0 : 0;
                        const perPiece = product ? parseInt(product.units_per_piece) || 0 : 0;
                        if (!perCarton || !perPiece) {
                            item.qty_in_stock_uom = 0;
                            item.quantity_received = 0;
                            item.quantity_accepted = 0;
                            item.extended_value = 0;
                            item.unit_cost = 0;
                            this.calculateTaxes(index);
                            return;
                        }
                        const cartons = parseFloat(item.entered_cartons) || 0;
                        const loose = parseInt(item.entered_loose_pieces) || 0;
                        const rate = parseFloat(item.rate_per_th) || 0;
                        const pieces = Math.round(cartons * perCarton) + loose;
                        item.qty_in_purchase_uom = cartons;
                        item.uom_conversion_factor = perCarton;
                        item.qty_in_stock_uom = pieces;
                        item.quantity_received = pieces;
                        item.quantity_accepted = pieces;
                        item.extended_value = parseFloat((pieces * perPiece / 1000 * rate).toFixed(2));
                        item.unit_price_per_case = cartons > 0 ? parseFloat((item.extended_value / cartons).toFixed(6)) : 0;
                        this.calculateTaxes(index);
                    },

                    cartonSummary(item) {
                        const product = allProducts.find(p => p.id == item.product_id);
                        if (!product) return '';
                        if (!product.pieces_per_carton || !product.units_per_piece) {
                            return 'Set pieces per carton / pouches per piece on the product';
                        }
                        const pieces = parseFloat(item.qty_in_stock_uom) || 0;
                        const th = (pieces * product.units_per_piece / 1000).toFixed(3);
                        return `${pieces} pcs | ${th} TH | ${this.formatNumber(item.extended_value)}`;
                    },

                    calculateFromCases(index) {
                        // Alias for backward compatibility
                        this.calculateFromPurchaseQty(index);
                    },

                    calculateTaxes(index) {
                        const item = this.items[index];
                        const extendedValue = parseFloat(item.extended_value) || 0;
                        const discountValue = parseFloat(item.discount_value) || 0;
                        const fmrAllowance = parseFloat(item.fmr_allowance) || 0;
                        const exciseDuty = parseFloat(item.excise_duty) || 0;
                        let salesTaxValue = parseFloat(item.sales_tax_value) || 0;
                        const advanceIncomeTax = parseFloat(item.advance_income_tax) || 0;
                        const otherCharges = parseFloat(item.other_charges) || 0;

                        // Discounted Value Before Sales Tax = Extended Value - Discount Value - FMR Allowance
                        item.discounted_value_before_tax = parseFloat((extendedValue - discountValue - fmrAllowance).toFixed(2));

                        // Auto-calculate Sales Tax Value based on supplier's tax rate
                        // Only auto-calculate if sales_tax_value is 0 or not manually edited
                        if (item.discounted_value_before_tax > 0 && !item.sales_tax_manually_edited && !this.isCartonMode) {
                            salesTaxValue = parseFloat(((item.discounted_value_before_tax * this.supplierSalesTaxRate) / 100).toFixed(2));
                            item.sales_tax_value = salesTaxValue;
                        }

                        // Total before WHT
                        const totalBeforeWht = parseFloat((item.discounted_value_before_tax + exciseDuty + salesTaxValue + advanceIncomeTax + otherCharges).toFixed(2));

                        // Withholding Tax: applied only for Unilever Pakistan
                        if (this.isUnileverPakistan && !item.withholding_tax_manually_edited) {
                            item.withholding_tax = parseFloat(((totalBeforeWht * this.withholdingTaxRate) / 100).toFixed(2));
                        } else if (!this.isUnileverPakistan) {
                            item.withholding_tax = 0;
                            item.withholding_tax_manually_edited = false;
                        }
                        const withholdingTax = parseFloat(item.withholding_tax) || 0;

                        // Total Value with Taxes = totalBeforeWht + Withholding Tax
                        item.total_value_with_taxes = parseFloat((totalBeforeWht + withholdingTax).toFixed(2));

                        // Unit Cost: (Total Value with Taxes + FMR Allowance) / Qty Received, for every supplier.
                        // FMR is income (posted to 4210/4220 by the GRN journal), so the stock is carried at its
                        // cost before FMR; deducting it here as well made the journal plug the gap in Round Off.
                        const fmrForUnitCost = fmrAllowance;
                        const qtyReceived = parseFloat(item.quantity_received) || 0;
                        if (qtyReceived > 0) {
                            item.unit_cost = parseFloat(((item.total_value_with_taxes + fmrForUnitCost) / qtyReceived).toFixed(6));
                        }

                        // total_cost = qty_accepted × unit_cost (4 decimal precision)
                        item.total_cost = parseFloat((item.quantity_accepted * item.unit_cost).toFixed(4));

                        // Qty Accepted always equals Qty Received
                        item.quantity_accepted = item.quantity_received;
                    },

                    removeItem(index) {
                        if (this.items.length > 1) {
                            this.items.splice(index, 1);

                            // Reinitialize all Select2 after item removal to fix indices
                            this.$nextTick(() => {
                                // Destroy all existing Select2 instances
                                $('.product-select').each(function () {
                                    if ($(this).data('select2')) {
                                        $(this).select2('destroy');
                                    }
                                });

                                // Reinitialize each product select with correct index
                                $('.product-select').each(function (idx) {
                                    initializeProductSelect2(idx);
                                });
                            });
                        }
                    },

                    updateProduct(index) {
                        const productId = this.items[index].product_id;
                        const product = allProducts.find(p => p.id == productId);
                        if (product) {
                            this.items[index].selling_price = product.unit_sell_price || 0;
                            this.items[index].max_selling_price = product.unit_sell_price || 0;

                            // Set conversion factor from product
                            this.items[index].uom_conversion_factor = parseFloat(product.uom_conversion_factor) || 1;

                            if (this.isCartonMode) {
                                this.calculateFromCarton(index);
                                return;
                            }

                            // If qty_in_purchase_uom is already entered, recalculate
                            if (this.items[index].qty_in_purchase_uom > 0) {
                                this.calculateFromPurchaseQty(index);
                            }
                        }
                    },

                    onSalesTaxManualEdit(index) {
                        // Mark that sales tax was manually edited
                        this.items[index].sales_tax_manually_edited = true;
                        // Recalculate total with taxes
                        this.calculateTaxes(index);
                    },

                    onWithholdingTaxManualEdit(index) {
                        this.items[index].withholding_tax_manually_edited = true;
                        this.calculateTaxes(index);
                    },

                    validateSellingPrice(index) {
                        const item = this.items[index];
                        const sellingPrice = parseFloat(item.selling_price) || 0;
                        const maxPrice = parseFloat(item.max_selling_price) || 0;

                        // If selling price exceeds maximum, show alert and cap it at maximum
                        if (maxPrice > 0 && sellingPrice > maxPrice) {
                            window.dispatchEvent(new CustomEvent('open-alert-modal', {
                                detail: {
                                    title: 'Price Exceeded!',
                                    message: `<p>Selling price cannot exceed the maximum price of <strong>${this.formatCurrency(maxPrice)}</strong>.</p><p class="mt-2">The selling price has been set to the maximum allowed value.</p>`
                                }
                            }));
                            item.selling_price = maxPrice;
                        }
                    },

                    get grandTotal() {
                        return this.items.reduce((sum, item) => sum + (parseFloat(item.total_value_with_taxes) || 0), 0);
                    },

                    formatCurrency(value) {
                        return '₨ ' + parseFloat(value || 0).toLocaleString('en-PK', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });
                    },

                    formatNumber(value) {
                        const num = parseFloat(value || 0);
                        const decimals = num !== 0 && num % 1 !== 0 ? 4 : 2;
                        return num.toLocaleString('en-PK', {
                            minimumFractionDigits: decimals,
                            maximumFractionDigits: 4
                        });
                    },

                    formatUnitCost(value) {
                        const num = parseFloat(value || 0);
                        const decimals = num !== 0 && num % 1 !== 0 ? 4 : 2;
                        return num.toLocaleString('en-PK', {
                            minimumFractionDigits: decimals,
                            maximumFractionDigits: 4
                        });
                    }
                }
            }

            async function initializeProductSelect2(index) {
                const supplierId = $('#supplier_id').val();
                const $select = $(`#product_${index}`);

                // If supplier selected and products not loaded, load them first
                if (supplierId && allProducts.length === 0) {
                    await loadProductsBySupplier(supplierId);
                }

                $select.select2({
                    placeholder: 'Select Product',
                    allowClear: false,
                    width: '100%',
                    data: getFilteredProducts(supplierId)
                });

                // Set initial value from Alpine.js data if it exists
                const alpineComponent = Alpine.$data($select.closest('form')[0]);
                if (alpineComponent && alpineComponent.items && alpineComponent.items[index] && alpineComponent.items[index].product_id) {
                    $select.val(alpineComponent.items[index].product_id).trigger('change.select2');
                }

                // Sync with Alpine.js and trigger calculation when product changes
                $select.on('change', function () {
                    const productId = $(this).val();
                    const alpineComponent = Alpine.$data(this.closest('form'));
                    if (alpineComponent && alpineComponent.items && alpineComponent.items[index]) {
                        const isDuplicate = alpineComponent.items.some((item, idx) => {
                            return idx !== index && String(item.product_id) === String(productId);
                        });

                        if (isDuplicate && productId) {
                            window.dispatchEvent(new CustomEvent('open-alert-modal', {
                                detail: {
                                    title: 'Duplicate Product!',
                                    message: '<p>This product is already added to the list.</p><p class="mt-2">Please adjust the quantity in the existing row instead of adding it again.</p>'
                                }
                            }));
                            $(`#product_${index}`).val('').trigger('change.select2');
                            alpineComponent.items[index].product_id = '';
                            return;
                        }

                        alpineComponent.items[index].product_id = productId;
                        alpineComponent.updateProduct(index);
                    }
                });
            }

            function getFilteredProducts(supplierId) {
                // Products are already filtered by supplier from AJAX call
                return allProducts.map(p => ({
                    id: p.id,
                    text: `${p.product_code} - ${p.product_name}`
                }));
            }

            async function loadProductsBySupplier(supplierId) {
                if (!supplierId) {
                    allProducts = [];
                    return;
                }

                try {
                    const response = await fetch(`/api/suppliers/${supplierId}/products`);
                    if (!response.ok) {
                        throw new Error('Failed to load products');
                    }
                    allProducts = await response.json();
                    window.dispatchEvent(new CustomEvent('grn-products-loaded'));
                } catch (error) {
                    console.error('Error loading products:', error);
                    window.dispatchEvent(new CustomEvent('open-alert-modal', {
                        detail: {
                            title: 'Error',
                            message: '<p>Failed to load products. Please try again.</p>'
                        }
                    }));
                    allProducts = [];
                }
            }

            async function refreshAllProductSelects() {
                const supplierId = $('#supplier_id').val();

                // Show loading indicator
                $('.product-select').prop('disabled', true);

                // Load products from server
                await loadProductsBySupplier(supplierId);

                const productData = getFilteredProducts(supplierId);

                $('.product-select').each(function (index) {
                    const $this = $(this);
                    const currentValue = $this.val();

                    // Unbind events before destroying
                    $this.off('change');

                    // Destroy and reinitialize
                    if ($this.data('select2')) {
                        $this.select2('destroy');
                    }

                    $this.empty();
                    $this.append('<option value="">Select Product</option>');

                    productData.forEach(item => {
                        $this.append(new Option(item.text, item.id, false, false));
                    });

                    $this.select2({
                        placeholder: 'Select Product',
                        allowClear: false,
                        width: '100%'
                    });

                    // Restore previous value if it exists in new filtered list
                    if (currentValue && productData.find(p => p.id == currentValue)) {
                        $this.val(currentValue).trigger('change.select2');
                    }

                    // Re-bind change event with Alpine.js sync
                    $this.on('change', function () {
                        const productId = $(this).val();
                        const alpineComponent = Alpine.$data(this.closest('form'));
                        const itemIndex = parseInt($(this).attr('id').split('_')[1]);
                        if (alpineComponent && alpineComponent.items && alpineComponent.items[itemIndex]) {
                            alpineComponent.items[itemIndex].product_id = productId;
                            alpineComponent.updateProduct(itemIndex);
                        }
                    });
                });

                // Re-enable product selects after loading
                $('.product-select').prop('disabled', false);
            }

            // Wait for Select2 to be fully loaded
            function initializeGRNForm() {
                if (typeof jQuery === 'undefined' || typeof jQuery.fn.select2 === 'undefined') {
                    setTimeout(initializeGRNForm, 100);
                    return;
                }

                $(document).ready(function () {


                    // Initialize product selects for existing items (including old input)
                    $('.product-select').each(function (index) {
                        initializeProductSelect2(index);
                    });

                    // When supplier changes, refresh all product dropdowns
                    $('#supplier_id').on('change', function () {
                        const supplierId = $(this).val();
                        const supplier = allSuppliers.find(s => s.id == supplierId);

                        // Update Alpine.js component's sales tax rate and Unilever flag
                        if (supplier && Alpine && Alpine.$data) {
                            const grnFormData = Alpine.$data(document.getElementById('grnForm'));
                            if (grnFormData) {
                                grnFormData.supplierSalesTaxRate = parseFloat(supplier.sales_tax) || 18.00;
                                grnFormData.isUnileverPakistan = supplier.supplier_name === 'Unilever Pakistan';
                                grnFormData.isFmrAllowed = supplier.is_fmr_allowed === true || supplier.is_fmr_allowed === 1;
                                grnFormData.isCartonMode = supplier.qty_entry_mode === 'carton';
                                grnFormData.isInvoiceTotals = supplier.qty_entry_mode === 'invoice_totals';
                                grnFormData.invoiceTypes = supplier.invoice_types || [];
                                grnFormData.lineColumns = supplier.grn_columns || grnFormData.lineColumns;

                                // Reset manually edited WHT flags when supplier changes
                                grnFormData.items.forEach((item) => {
                                    item.withholding_tax_manually_edited = false;
                                });

                                // Recalculate taxes for all items
                                grnFormData.items.forEach((item, index) => {
                                    grnFormData.calculateTaxes(index);
                                });
                            }
                        }

                        refreshAllProductSelects();
                    });

                    // If there's old supplier value, trigger product refresh
                    // A supplier already chosen (old input, or the user's own supplier) sets the form up as if picked.
                    if ($('#supplier_id').val()) {
                        $('#supplier_id').trigger('change');
                    }
                                                                                                       });
            }

            // Start initialization
            initializeGRNForm();
        </script>
    @endpush

    {{-- Import from Excel Modal --}}
    @can('goods-receipt-note-import')
        @php
            $importSuppliers = $suppliers->map(fn ($supplier) => [
                'id' => $supplier->id,
                'invoice_totals' => $supplier->qty_entry_mode === 'invoice_totals',
                'invoice_types' => $supplier->invoice_types ?? [],
            ])->values();
        @endphp
        <style>
            .grn-import-glass input:not([type=file]):not([type=checkbox]), .grn-import-glass select { border-radius: 0.75rem; background-color: rgba(255, 255, 255, 0.85); border-color: rgba(15, 23, 42, 0.12); }
            .grn-import-glass label { letter-spacing: -0.005em; }
            @media (prefers-reduced-transparency: reduce) {
                .grn-import-glass { background-color: #fff; backdrop-filter: none; }
                .grn-import-scrim { backdrop-filter: none; background-color: rgba(15, 23, 42, 0.5); }
            }
        </style>
        <div x-data="{
                show: false,
                suppliers: @js($importSuppliers),
                supplierId: @js((string) old('supplier_id', $defaultSupplierId ?? '')),
                invoiceType: @js((string) old('invoice_type', '')),
                invoiceAmount: @js((string) old('invoice_amount', '')),
                fmrAmount: @js((string) old('fmr_amount', '')),
                fmrTouched: @js(old('fmr_amount') !== null && old('fmr_amount') !== ''),
                withholdingTax: @js((string) old('invoice_withholding_tax', '')),
                otherCharges: @js((string) old('invoice_other_charges', '')),
                netPayable: @js((string) old('invoice_net_payable', '')),
                templateBase: @js(route('goods-receipt-notes.import-template')),
                get supplier() { return this.suppliers.find(s => String(s.id) === String(this.supplierId)) || null; },
                get isInvoiceTotals() { return !!(this.supplier && this.supplier.invoice_totals); },
                get invoiceTypes() { return this.supplier ? this.supplier.invoice_types : []; },
                get fmrRate() { const type = this.invoiceTypes.find(t => t.code === this.invoiceType); return type ? parseFloat(type.fmr_rate) : null; },
                get suggestedFmr() { const amount = parseFloat(this.invoiceAmount); return this.fmrRate !== null && amount > 0 ? (Math.round(amount * this.fmrRate) / 100).toFixed(2) : ''; },
                refreshFmr() { if (!this.fmrTouched) { this.fmrAmount = this.suggestedFmr; } },
                get templateUrl() { return this.templateBase + (this.supplierId ? '?supplier_id=' + this.supplierId : ''); },
            }" x-on:open-import-modal.window="show = true" x-on:keydown.escape.window="show = false"
            x-show="show" x-cloak class="fixed inset-0 z-50" style="display: none;" aria-labelledby="import-modal-title"
            role="dialog" aria-modal="true">

            {{-- Scrim: dims and blurs the page behind, so the popup is the one thing in focus --}}
            <div x-show="show" x-transition:enter="transition-opacity duration-300 ease-out motion-reduce:duration-150" x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100" x-transition:leave="transition-opacity duration-200 ease-in"
                x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                class="grn-import-scrim fixed inset-0 bg-slate-900/30 backdrop-blur-xl backdrop-saturate-150" @click="show = false">
            </div>

            {{-- Modal Panel --}}
            <div class="fixed inset-0 z-10 flex items-center justify-center overflow-y-auto p-4">
                <div x-show="show"
                    x-transition:enter="transition duration-[400ms] ease-[cubic-bezier(0.32,0.72,0,1)] motion-reduce:transition-opacity motion-reduce:duration-150"
                    x-transition:enter-start="opacity-0 translate-y-6 sm:translate-y-2 sm:scale-[0.97] motion-reduce:translate-y-0 motion-reduce:scale-100"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="transition duration-200 ease-[cubic-bezier(0.32,0.72,0,1)] motion-reduce:transition-opacity"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-6 sm:translate-y-2 sm:scale-[0.97] motion-reduce:translate-y-0 motion-reduce:scale-100"
                    class="grn-import-glass relative w-full transform overflow-hidden rounded-3xl bg-white/75 text-left shadow-[0_24px_80px_rgba(15,23,42,0.28)] ring-1 ring-black/5 backdrop-blur-2xl backdrop-saturate-150 sm:max-w-5xl"
                    @click.outside="show = false">

                    {{-- Title bar --}}
                    <div class="border-b border-black/5 px-6 pb-3 pt-5">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <div class="flex size-9 items-center justify-center rounded-xl bg-green-600/10 ring-1 ring-green-600/15">
                                    <svg class="size-5 text-green-700" xmlns="http://www.w3.org/2000/svg" fill="none"
                                        viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-lg font-semibold tracking-tight text-gray-900" id="import-modal-title">Import GRN Items from Excel</h3>
                                    <p class="text-xs text-gray-500" x-show="isInvoiceTotals" x-cloak>Invoice totals · lines from the file, charges from the invoice</p>
                                </div>
                            </div>
                            <button type="button" @click="show = false" aria-label="Close"
                                class="inline-flex size-9 items-center justify-center rounded-full bg-black/5 text-gray-600 transition-transform duration-100 hover:bg-black/10 active:scale-95">
                                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('goods-receipt-notes.import') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="submitted_form" value="import">
                        <div class="space-y-4 px-6 py-5">
                            @if($errors->has('import_file'))
                                <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                                    <div class="flex items-center gap-2 font-semibold mb-2">
                                        <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                                        </svg>
                                        Import Errors:
                                    </div>
                                    <ul class="list-disc list-inside space-y-1">
                                        @foreach($errors->get('import_file') as $error)
                                            <li>{{ is_array($error) ? implode(', ', $error) : $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-5">
                                <div>
                                    <x-label for="import_supplier_id" value="Supplier *" />
                                    <select id="import_supplier_id" name="supplier_id" required x-model="supplierId"
                                        class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full text-sm">
                                        <option value="">Select Supplier</option>
                                        @foreach ($suppliers as $supplier)
                                            <option value="{{ $supplier->id }}" {{ old('supplier_id', $defaultSupplierId) == $supplier->id ? 'selected' : '' }}>
                                                {{ $supplier->supplier_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <x-label for="import_warehouse_id" value="Warehouse *" />
                                    <select id="import_warehouse_id" name="warehouse_id" required
                                        class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full text-sm">
                                        <option value="">Select Warehouse</option>
                                        @foreach ($warehouses as $warehouse)
                                            <option value="{{ $warehouse->id }}" {{ old('warehouse_id', $defaultWarehouseId) == $warehouse->id ? 'selected' : '' }}>
                                                {{ $warehouse->warehouse_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <x-label for="import_receipt_date" value="Receipt Date *" />
                                    <x-input id="import_receipt_date" name="receipt_date" type="date"
                                        class="mt-1 block w-full text-sm" :value="old('receipt_date', date('Y-m-d'))"
                                        required />
                                </div>

                                <div>
                                    <x-label for="import_supplier_invoice_date" value="Supplier Invoice Date" />
                                    <x-input id="import_supplier_invoice_date" name="supplier_invoice_date" type="date"
                                        class="mt-1 block w-full text-sm" :value="old('supplier_invoice_date', date('Y-m-d'))" />
                                </div>

                                <div class="md:col-span-2 lg:col-span-1">
                                    <x-label for="import_supplier_invoice_number" value="Supplier Invoice Number" />
                                    <x-input id="import_supplier_invoice_number" name="supplier_invoice_number" type="text"
                                        class="mt-1 block w-full text-sm" :value="old('supplier_invoice_number')"
                                        placeholder="e.g., INV-2026-001" />
                                    @if (old('submitted_form') === 'import')
                                        @error('supplier_invoice_number')
                                            <p class="mt-1 text-sm text-red-600">{{ $message }} Choose the file again before importing.</p>
                                            <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                                                <input type="checkbox" name="confirm_split_invoice" value="1" class="rounded border-gray-300">
                                                Same invoice, delivered in parts
                                            </label>
                                        @enderror
                                    @endif
                                </div>
                            </div>

                            {{-- Invoice totals (Unilever): entered once here, split across the file's lines --}}
                            <div x-show="isInvoiceTotals" x-cloak class="rounded-lg border border-purple-200 bg-purple-50/60 px-4 py-3">
                                <p class="text-sm font-semibold text-purple-900">Invoice totals <span class="font-normal text-xs text-purple-800">· enter these once from the invoice; FMR, withholding tax and other charges are split across the lines by themselves</span></p>
                                <div class="mt-2 grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-6">
                                    <div>
                                        <x-label for="import_invoice_type" value="Invoice Type *" />
                                        <select id="import_invoice_type" name="invoice_type" x-model="invoiceType" @change="refreshFmr()" :disabled="!isInvoiceTotals" :required="isInvoiceTotals && invoiceTypes.length > 0"
                                            class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full text-sm">
                                            <option value="">Select type</option>
                                            <template x-for="type in invoiceTypes" :key="type.code">
                                                <option :value="type.code" :selected="type.code === invoiceType" x-text="type.code + ' (FMR ' + type.fmr_rate + '%)'"></option>
                                            </template>
                                        </select>
                                        @error('invoice_type') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <x-label for="import_invoice_amount" value="Invoice Amount (GSV)" />
                                        <input id="import_invoice_amount" name="invoice_amount" type="number" step="0.01" min="0" x-model="invoiceAmount" @input="refreshFmr()" :disabled="!isInvoiceTotals"
                                            class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full text-sm text-right tabular-nums" placeholder="0.00">
                                        @error('invoice_amount') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label for="import_fmr_amount" class="block font-medium text-sm text-gray-700">FMR <span class="font-normal text-gray-500" x-show="fmrRate !== null" x-text="'auto · ' + fmrRate + '%'"></span></label>
                                        <input id="import_fmr_amount" name="fmr_amount" type="number" step="0.01" min="0" x-model="fmrAmount" @input="fmrTouched = fmrAmount !== ''" :disabled="!isInvoiceTotals"
                                            class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full text-sm text-right tabular-nums" placeholder="0.00">
                                        @error('fmr_amount') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <x-label for="import_invoice_withholding_tax" value="Withholding Tax" />
                                        <input id="import_invoice_withholding_tax" name="invoice_withholding_tax" type="number" step="0.01" min="0" x-model="withholdingTax" :disabled="!isInvoiceTotals"
                                            class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full text-sm text-right tabular-nums" placeholder="0.00">
                                        @error('invoice_withholding_tax') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <x-label for="import_invoice_other_charges" value="Other Charges" />
                                        <input id="import_invoice_other_charges" name="invoice_other_charges" type="number" step="0.01" min="0" x-model="otherCharges" :disabled="!isInvoiceTotals"
                                            class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full text-sm text-right tabular-nums" placeholder="0.00">
                                        @error('invoice_other_charges') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <x-label for="import_invoice_net_payable" value="Net Payable *" title="The net payable printed on the invoice" />
                                        <input id="import_invoice_net_payable" name="invoice_net_payable" type="number" step="0.01" min="0" x-model="netPayable" :disabled="!isInvoiceTotals" :required="isInvoiceTotals"
                                            class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full text-sm text-right tabular-nums" placeholder="0.00">
                                    </div>
                                </div>
                                @error('invoice_net_payable') <p class="mt-2 rounded-md bg-red-50 p-2 text-sm text-red-700">{{ $message }}</p> @enderror
                            </div>

                            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 lg:items-center">
                            {{-- File Upload --}}
                            <div
                                class="rounded-2xl border-2 border-dashed border-gray-300 p-3 text-center transition-colors hover:border-green-400">
                                <input type="file" id="import_file" name="import_file" required accept=".xlsx,.xls,.csv"
                                    class="mt-2 block w-full text-sm text-gray-500 file:mr-4 file:rounded-full file:border-0 file:bg-green-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-green-700 hover:file:bg-green-100">
                                <p class="mt-1 text-xs text-gray-500">Accepted: .xlsx, .xls, .csv (max 5MB)</p>
                            </div>

                            {{-- Template Download --}}
                            <div class="space-y-2">
                            <a href="{{ route('goods-receipt-notes.import-template') }}" :href="templateUrl"
                                class="inline-flex items-center gap-1.5 rounded-md bg-blue-50 px-3 py-2 text-sm font-medium text-blue-700 hover:bg-blue-100 transition">
                                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                </svg>
                                <span x-text="isInvoiceTotals ? 'Download Template (all products)' : 'Download Sample Template'">Download Sample Template</span>
                            </a>
                            <p x-show="isInvoiceTotals" x-cloak class="text-xs text-gray-500">Fill Units, Net Value and Sales Tax for the delivered products; rows left empty are skipped. The conversion factor is checked against each product.</p>
                            </div>
                            </div>
                        </div>

                        {{-- Footer --}}
                        <div class="flex justify-end gap-2 border-t border-black/5 bg-white/40 px-6 py-3">
                            <button type="button" @click="show = false"
                                class="inline-flex h-10 items-center rounded-xl bg-black/5 px-5 text-sm font-semibold text-gray-800 transition-transform duration-100 hover:bg-black/10 active:scale-[0.97]">
                                Cancel
                            </button>
                            <button type="submit"
                                class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-green-600 px-5 text-sm font-semibold text-white shadow-sm transition-transform duration-100 hover:bg-green-700 active:scale-[0.97]">
                                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                </svg>
                                Import
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @push('scripts')
            <script>
                // Auto-open import modal if there are import errors
                @if($errors->has('import_file') || (old('submitted_form') === 'import' && $errors->hasAny(['supplier_invoice_number', 'invoice_type', 'invoice_amount', 'fmr_amount', 'invoice_withholding_tax', 'invoice_other_charges', 'invoice_net_payable'])))
                    document.addEventListener('DOMContentLoaded', function () {
                        window.dispatchEvent(new CustomEvent('open-import-modal'));
                    });
                @endif
            </script>
        @endpush

        <x-alpine-alert-modal event-name="open-alert-modal" title="Alert" button-text="OK"
            button-class="bg-red-600 hover:bg-red-700" icon-bg-class="bg-red-100" icon-color-class="text-red-600" />
    @endcan

    {{-- Opening Stock Modal --}}
    @can('opening-stock-create')
        <div x-data="{ show: false }" x-on:open-opening-stock-modal.window="show = true"
            x-on:keydown.escape.window="show = false" x-show="show" x-cloak class="fixed inset-0 z-50"
            style="display: none;" aria-labelledby="opening-stock-modal-title" role="dialog" aria-modal="true">

            {{-- Backdrop --}}
            <div x-show="show" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                class="fixed inset-0 bg-gray-900/40 backdrop-blur-sm transition-all" @click="show = false">
            </div>

            {{-- Modal Panel --}}
            <div class="fixed inset-0 z-10 flex items-center justify-center overflow-y-auto p-4">
                <div x-show="show" x-transition:enter="ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    class="relative transform overflow-hidden rounded-xl bg-white text-left shadow-2xl transition-all sm:w-full sm:max-w-lg"
                    @click.outside="show = false">

                    {{-- Header --}}
                    <div class="bg-gradient-to-r from-indigo-600 to-indigo-700 px-6 py-4">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <div class="flex size-10 items-center justify-center rounded-lg bg-white/20">
                                    <svg class="size-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none"
                                        viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                                    </svg>
                                </div>
                                <h3 class="text-lg font-semibold text-white" id="opening-stock-modal-title">
                                    Import Opening Stock
                                </h3>
                            </div>
                            <button type="button" @click="show = false"
                                class="rounded-lg p-1 text-white/80 hover:bg-white/20 hover:text-white transition">
                                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('opening-stock.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="px-6 py-5 space-y-5">
                            @if($errors->has('opening_stock_file'))
                                <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                                    <div class="flex items-center gap-2 font-semibold mb-2">
                                        <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                            stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                                        </svg>
                                        Import Errors:
                                    </div>
                                    <ul class="list-disc list-inside space-y-1">
                                        @foreach($errors->get('opening_stock_file') as $error)
                                            <li>{{ is_array($error) ? implode(', ', $error) : $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <x-label for="os_supplier_id" value="Supplier *" />
                                    <select id="os_supplier_id" name="supplier_id" required
                                        class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full text-sm">
                                        <option value="">Select Supplier</option>
                                        @foreach ($suppliers as $supplier)
                                            <option value="{{ $supplier->id }}">
                                                {{ $supplier->supplier_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <x-label for="os_warehouse_id" value="Warehouse *" />
                                    <select id="os_warehouse_id" name="warehouse_id" required
                                        class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full text-sm">
                                        <option value="">Select Warehouse</option>
                                        @foreach ($warehouses as $warehouse)
                                            <option value="{{ $warehouse->id }}">
                                                {{ $warehouse->warehouse_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="md:col-span-2">
                                    <x-label for="os_receipt_date" value="Cutoff Date *" />
                                    <x-input id="os_receipt_date" name="receipt_date" type="date"
                                        class="mt-1 block w-full text-sm" :value="date('Y-m-d')" required />
                                </div>
                            </div>

                            {{-- File Upload --}}
                            <div
                                class="rounded-lg border-2 border-dashed border-gray-300 p-4 text-center hover:border-indigo-400 transition-colors">
                                <svg class="mx-auto size-8 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none"
                                    viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                        d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                </svg>
                                <input type="file" id="os_import_file" name="import_file" required accept=".xlsx,.xls,.csv"
                                    class="mt-2 block w-full text-sm text-gray-500 file:mr-4 file:rounded-full file:border-0 file:bg-indigo-50 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100">
                                <p class="mt-1 text-xs text-gray-500">Accepted: .xlsx, .xls, .csv (max 5MB)</p>
                            </div>

                            {{-- Template Download --}}
                            <a href="#" onclick="return downloadOpeningStockTemplate()"
                                class="inline-flex items-center gap-1.5 rounded-md bg-indigo-50 px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-100 transition">
                                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                </svg>
                                Download Template (select supplier first)
                            </a>
                        </div>

                        {{-- Footer --}}
                        <div class="flex justify-end gap-3 border-t border-gray-200 bg-gray-50 px-6 py-4">
                            <button type="button" @click="show = false"
                                class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 transition">
                                Cancel
                            </button>
                            <button type="submit"
                                class="inline-flex items-center gap-1.5 rounded-md border border-transparent bg-indigo-700 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-indigo-800 transition">
                                <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                </svg>
                                Import Opening Stock
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @push('scripts')
            <script>
                function downloadOpeningStockTemplate() {
                    const supplierId = document.getElementById('os_supplier_id').value;
                    if (!supplierId) {
                        alert('Please select a supplier first.');
                        return false;
                    }
                    window.location.href = '/opening-stock/template/' + supplierId;
                    return false;
                }

                @if($errors->has('opening_stock_file'))
                    document.addEventListener('DOMContentLoaded', function () {
                        window.dispatchEvent(new CustomEvent('open-opening-stock-modal'));
                    });
                @endif
            </script>
        @endpush
    @endcan
</x-app-layout>