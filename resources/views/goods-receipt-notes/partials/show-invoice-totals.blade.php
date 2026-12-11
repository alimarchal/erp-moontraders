{{--
    The invoice totals of an invoice-totals GRN (Unilever): the invoice type, the FMR, withholding tax and other
    charges entered once and split across the lines, and whether the lines add up to the invoice's net payable.
    $grn: the GRN shown, with its items loaded.
--}}
@if ($grn->isInvoiceTotals())
    @php
        $invoiceNet = (float) $grn->items->sum('discounted_value_before_tax');
        $invoiceTax = (float) $grn->items->sum('sales_tax_value');
        $invoiceWht = (float) $grn->items->sum('withholding_tax');
        $invoiceOther = (float) $grn->items->sum('other_charges');
        $invoiceFmr = (float) $grn->items->sum('fmr_allowance');
        $invoiceLines = round($invoiceNet + $invoiceTax + $invoiceWht + $invoiceOther, 2);
        $invoiceGap = round($invoiceLines - (float) $grn->invoice_net_payable, 2);
        $invoiceMatches = abs($invoiceGap) <= \App\Services\GrnInvoiceTotalsService::NET_PAYABLE_TOLERANCE;
        $money = fn ($value) => number_format((float) $value, 2);
    @endphp
    <section aria-labelledby="grn-invoice-totals-heading" class="rounded-2xl bg-white p-5 ring-1 ring-purple-200">
        <div class="flex flex-wrap items-center gap-2">
            <h2 id="grn-invoice-totals-heading" class="text-base font-bold text-gray-900">Invoice totals</h2>
            @if ($grn->invoice_type)
                <span class="rounded-full bg-purple-100 px-2.5 py-0.5 text-xs font-bold text-purple-800">{{ $grn->invoice_type }}{{ $grn->fmr_rate !== null ? ' · FMR '.rtrim(rtrim(number_format((float) $grn->fmr_rate, 3), '0'), '.').'%' : '' }}</span>
            @endif
            <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $invoiceMatches ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">
                {{ $invoiceMatches ? 'Matches the invoice ✓' : 'Differs from the invoice by Rs '.$money(abs($invoiceGap)) }}
            </span>
        </div>
        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm tabular-nums sm:grid-cols-4 lg:grid-cols-8">
            <div><dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Invoice amount</dt><dd class="mt-1 font-bold">{{ $grn->invoice_amount !== null ? $money($grn->invoice_amount) : '—' }}</dd></div>
            <div><dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Net value</dt><dd class="mt-1 font-bold">{{ $money($invoiceNet) }}</dd></div>
            <div><dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">+ Sales tax</dt><dd class="mt-1 font-bold">{{ $money($invoiceTax) }}</dd></div>
            <div><dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">+ Withholding tax</dt><dd class="mt-1 font-bold">{{ $money($invoiceWht) }}</dd></div>
            <div><dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">+ Other charges</dt><dd class="mt-1 font-bold">{{ $money($invoiceOther) }}</dd></div>
            <div><dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">= Lines total</dt><dd class="mt-1 font-bold">{{ $money($invoiceLines) }}</dd></div>
            <div><dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Invoice net payable</dt><dd class="mt-1 font-bold">{{ $money($grn->invoice_net_payable) }}</dd></div>
            <div><dt class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">FMR (income)</dt><dd class="mt-1 font-bold text-emerald-700">{{ $money($invoiceFmr) }}</dd></div>
        </dl>
        <p class="mt-2 text-xs text-gray-500">FMR is already taken off the net value by the supplier: it is added back to each line's value and booked as FMR income. Withholding tax and other charges are owed to the supplier and are in the stock's cost.</p>
    </section>
@endif
