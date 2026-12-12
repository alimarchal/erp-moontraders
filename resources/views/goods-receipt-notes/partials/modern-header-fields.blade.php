{{--
    The receipt details strip for the Option A and Option B GRN forms (create and edit).
    Field ids and names match the classic form, so the shared form script and the controller see the same inputs.
    $grn is the GRN being edited, or null on create.
--}}
@php
    $grn = $grn ?? null;
@endphp
<section aria-label="Receipt details" class="grn-card rounded-2xl bg-white p-4 ring-1 ring-gray-200">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
        <div class="sm:col-span-2">
            <label for="supplier_id" class="mb-1 block text-xs font-semibold text-gray-600">Supplier <span class="text-red-600">*</span></label>
            <select id="supplier_id" name="supplier_id" required
                class="select2 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">Select Supplier</option>
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected(old('supplier_id', $grn?->supplier_id ?? ($defaultSupplierId ?? null)) == $supplier->id)>{{ $supplier->supplier_name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="warehouse_id" class="mb-1 block text-xs font-semibold text-gray-600">Warehouse <span class="text-red-600">*</span></label>
            <select id="warehouse_id" name="warehouse_id" required
                class="select2 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">Select Warehouse</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $grn?->warehouse_id ?? ($defaultWarehouseId ?? null)) == $warehouse->id)>{{ $warehouse->warehouse_name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="receipt_date" class="mb-1 block text-xs font-semibold text-gray-600">Receipt date <span class="text-red-600">*</span></label>
            <input id="receipt_date" name="receipt_date" type="date" required
                value="{{ old('receipt_date', $grn?->receipt_date?->format('Y-m-d') ?? date('Y-m-d')) }}"
                class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
        </div>
        <div>
            <label for="supplier_invoice_number" class="mb-1 block text-xs font-semibold text-gray-600">Supplier invoice no.</label>
            <input id="supplier_invoice_number" name="supplier_invoice_number" type="text" placeholder="e.g. INV-2026-001"
                value="{{ old('supplier_invoice_number', $grn?->supplier_invoice_number) }}"
                class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
        </div>
        <div>
            <label for="supplier_invoice_date" class="mb-1 block text-xs font-semibold text-gray-600">Invoice date</label>
            <input id="supplier_invoice_date" name="supplier_invoice_date" type="date"
                value="{{ old('supplier_invoice_date', $grn ? $grn->supplier_invoice_date?->format('Y-m-d') : date('Y-m-d')) }}"
                class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
        </div>
    </div>

    {{-- Invoice totals (Unilever): entered once, split across the lines by grnForm (and again on save) --}}
    @php
        $showInvoiceErrors = old('submitted_form') !== 'import';
        $inv = 'block w-full rounded-lg border-gray-300 text-right text-sm tabular-nums shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    @endphp
    <div x-show="isInvoiceTotals" x-cloak class="mt-4 rounded-xl border border-purple-200 bg-purple-50/60 p-3" aria-label="Invoice totals">
        <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
            <p class="text-sm font-semibold text-purple-900">Invoice totals <span class="font-normal text-purple-800">· FMR, withholding tax and other charges are split across the lines by themselves</span></p>
        </div>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <div>
                <label for="invoice_type" class="mb-1 block text-xs font-semibold text-gray-600">Invoice type <span class="text-red-600">*</span></label>
                <select id="invoice_type" name="invoice_type" x-model="invoiceHeader.invoice_type" @change="refreshInvoiceFmr()" :disabled="!isInvoiceTotals"
                    class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">Select type</option>
                    <template x-for="type in invoiceTypes" :key="type.code">
                        <option :value="type.code" :selected="type.code === invoiceHeader.invoice_type" x-text="type.code + ' (FMR ' + type.fmr_rate + '%)'"></option>
                    </template>
                </select>
                @if ($showInvoiceErrors) @error('invoice_type') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror @endif
            </div>
            <div>
                <label for="invoice_amount" class="mb-1 block text-xs font-semibold text-gray-600">Invoice amount (GSV)</label>
                <input id="invoice_amount" name="invoice_amount" type="number" step="0.01" min="0" x-model="invoiceHeader.invoice_amount" @input="refreshInvoiceFmr()" :disabled="!isInvoiceTotals" placeholder="0.00" class="{{ $inv }}">
            </div>
            <div>
                <label for="fmr_amount" class="mb-1 block text-xs font-semibold text-gray-600">FMR <span class="font-normal text-gray-500" x-show="invoiceFmrRate !== null" x-text="'auto · ' + invoiceFmrRate + '%'"></span></label>
                <input id="fmr_amount" name="fmr_amount" type="number" step="0.01" min="0" x-model="invoiceHeader.fmr_amount" @input="onInvoiceFmrInput()" :disabled="!isInvoiceTotals" placeholder="0.00" class="{{ $inv }}">
            </div>
            <div>
                <label for="invoice_withholding_tax" class="mb-1 block text-xs font-semibold text-gray-600">Withholding tax</label>
                <input id="invoice_withholding_tax" name="invoice_withholding_tax" type="number" step="0.01" min="0" x-model="invoiceHeader.invoice_withholding_tax" @input="splitInvoiceTotals()" :disabled="!isInvoiceTotals" placeholder="0.00" class="{{ $inv }}">
            </div>
            <div>
                <label for="invoice_other_charges" class="mb-1 block text-xs font-semibold text-gray-600">Other charges</label>
                <input id="invoice_other_charges" name="invoice_other_charges" type="number" step="0.01" min="0" x-model="invoiceHeader.invoice_other_charges" @input="splitInvoiceTotals()" :disabled="!isInvoiceTotals" placeholder="0.00" class="{{ $inv }}">
            </div>
            <div>
                <label for="invoice_net_payable" class="mb-1 block text-xs font-semibold text-gray-600">Net payable (invoice) <span class="text-red-600">*</span></label>
                <input id="invoice_net_payable" name="invoice_net_payable" type="number" step="0.01" min="0" x-model="invoiceHeader.invoice_net_payable" :disabled="!isInvoiceTotals" placeholder="0.00" class="{{ $inv }}">
            </div>
        </div>
        <p class="mt-2 text-xs tabular-nums" :class="invoiceMismatch ? 'text-red-700' : 'text-emerald-700'" aria-live="polite">
            <span x-text="'Net value ' + formatNumber(sumOf('net_value')) + ' + sales tax ' + formatNumber(sumOf('sales_tax_value')) + ' + WHT ' + formatNumber(invoiceHeader.invoice_withholding_tax) + ' + other ' + formatNumber(invoiceHeader.invoice_other_charges) + ' = ' + formatNumber(invoiceLinesTotal)"></span>
            <span x-text="invoiceMismatch ? ' · ' + invoiceMismatchText() : ' · matches the invoice ✓'"></span>
        </p>
        @if ($showInvoiceErrors)
            @error('invoice_net_payable') <p class="mt-2 rounded-lg bg-red-50 p-2 text-sm text-red-700" role="alert">{{ $message }}</p> @enderror
        @endif
    </div>

    <div class="mt-3 flex flex-wrap gap-2" x-show="isOpeningStock || isCartonMode || isUnileverPakistan || isFmrAllowed || isInvoiceTotals" x-cloak>
        <span x-show="isOpeningStock" class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-900 ring-1 ring-amber-200">Opening stock: pieces at the invoice price, no taxes</span>
        <span x-show="isInvoiceTotals" class="rounded-full bg-purple-50 px-2.5 py-0.5 text-xs font-semibold text-purple-800 ring-1 ring-purple-200">Invoice totals: units, net value and sales tax per line</span>
        <span x-show="isCartonMode" class="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-800 ring-1 ring-blue-200">Carton entry: cartons, loose pieces and rate per TH</span>
        <span x-show="isUnileverPakistan && !isInvoiceTotals" class="rounded-full bg-purple-50 px-2.5 py-0.5 text-xs font-semibold text-purple-800 ring-1 ring-purple-200">Withholding tax applies</span>
        <span x-show="isFmrAllowed" class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">FMR allowed</span>
    </div>

    @error('confirm_unusual_factor')
        <div class="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-3" role="alert">
            <p class="text-sm text-amber-800">{{ $message }}</p>
            <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="confirm_unusual_factor" value="1" class="rounded border-gray-300">
                The conversion factor is right
            </label>
        </div>
    @enderror
    @if (old('submitted_form') !== 'import')
        @error('supplier_invoice_number')
            <div class="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-3" role="alert">
                <p class="text-sm text-amber-900">{{ $message }}</p>
                <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="confirm_split_invoice" value="1" class="rounded border-gray-300">
                    Same invoice, delivered in parts
                </label>
            </div>
        @enderror
    @endif
</section>
