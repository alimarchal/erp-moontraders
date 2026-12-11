{{-- Empty Bottle Security card of the settlement create / edit forms (Nestle 19L water). Shown only while the selected
     supplier takes bottle security (suppliers.has_bottle_security). Each line is bottles x rate for one customer:
     "Received" adds to the cash the salesman must hand in, "Refunded" takes it off. The lines go to the server as JSON
     in the hidden "bottle_securities" input; the server works the amount out again and keeps the lines only for a
     supplier that takes bottle security. Posting books them to 2160 Empty Bottle Security Payable, never to Sales.
     Expects $customers; $bottleSecurityEntries (edit) are the saved lines. After a failed save the lines the user had
     on the form come back from the flashed input (an emptied card stays empty); the saved lines are the fallback. --}}
@php
    $bottleSecurityEntries = $bottleSecurityEntries ?? [];
    $flashedBottleLines = old('bottle_securities');
    if (is_string($flashedBottleLines)) {
        $flashedBottleLines = json_decode($flashedBottleLines, true);
    }
    if (is_array($flashedBottleLines)) {
        $bottleSecurityEntries = array_values(array_filter($flashedBottleLines, 'is_array'));
    }
@endphp
<div class="ssf-card ssf-tone-blue mb-6" id="bottleSecurityCard" x-data="bottleSecurityCard(@js($bottleSecurityEntries))" x-show="enabled" x-cloak
    data-testid="bottle-security-card">
    <div class="ssf-card-head">
        <div class="ssf-card-titles">
            <h4 class="ssf-card-title">Empty Bottle Security <span class="ssf-bottle-tag">supplier's money, not sales</span></h4>
            <x-settlement-section-help section="bottles" label="Empty Bottle Security" />
        </div>
        <div class="flex items-center gap-2">
            <button type="button" class="ssf-bottle-guide" @click="$dispatch('ss-help-section', { section: 'bottles' })" aria-haspopup="dialog"
                data-testid="bottle-security-guide">مکمل طریقہ (اردو)</button>
            <button type="button" @click="add()" class="ssf-add" data-testid="bottle-add-received" title="A customer paid security for empty bottles">+ Security Received</button>
            <button type="button" @click="add('refunded')" class="ssf-bottle-return" data-testid="bottle-add-refunded" title="A customer returned bottles and got the security back">↩ Bottle Return</button>
        </div>
    </div>
    <div class="p-0">
        <table class="ssf-mini w-full text-xs">
            <thead>
                <tr>
                    <th class="py-1 px-1 text-left">Customer (optional)</th>
                    <th class="py-1 px-1 text-left">Type</th>
                    <th class="py-1 px-1 text-right">Bottles</th>
                    <th class="py-1 px-1 text-right">Rate</th>
                    <th class="py-1 px-1 text-right">Amount</th>
                    <th class="py-1 px-1 text-left">Note</th>
                    <th class="py-1 px-1"><span class="sr-only">Remove</span></th>
                </tr>
            </thead>
            <tbody>
                <template x-if="entries.length === 0">
                    <tr>
                        <td colspan="7" class="py-2 px-1 text-center text-xs italic">No bottle security today. “+ Security Received” when a customer pays for empty bottles; “↩ Bottle Return” when a customer returns bottles and takes the security back.</td>
                    </tr>
                </template>
                <template x-for="(entry, index) in entries" :key="entry.uid">
                    <tr :class="entry.entry_type === 'refunded' ? 'ssf-bottle-refund-row' : ''">
                        <td class="py-1 px-1" style="min-width: 220px">
                            <select x-model="entry.customer_id" x-select2="entry.customer_id" class="text-xs border-gray-300 rounded w-full">
                                <option value="">Walk-in / not recorded</option>
                                @foreach ($customers as $customer)
                                    <option value="{{ $customer->id }}">{{ $customer->customer_code ? $customer->customer_code.' - ' : '' }}{{ $customer->customer_name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="py-1 px-1">
                            <select x-model="entry.entry_type" class="text-xs border-gray-300 rounded py-1" :aria-label="'Type of line ' + (index + 1)">
                                <option value="received">Received</option>
                                <option value="refunded">Refunded</option>
                            </select>
                        </td>
                        <td class="py-1 px-1 text-right">
                            <input type="number" min="1" step="1" inputmode="numeric" x-model.number="entry.bottles" :aria-label="'Bottles on line ' + (index + 1)">
                        </td>
                        <td class="py-1 px-1 text-right">
                            <input type="number" min="0" step="0.01" inputmode="decimal" x-model.number="entry.rate" :aria-label="'Rate on line ' + (index + 1)">
                        </td>
                        <td class="py-1 px-1 text-right font-semibold" :class="entry.entry_type === 'refunded' ? 'text-red-700' : 'text-sky-700'"
                            x-text="(entry.entry_type === 'refunded' ? '− ' : '') + money(amount(entry))"></td>
                        <td class="py-1 px-1"><input type="text" maxlength="255" x-model="entry.notes" placeholder="Optional" style="width: 140px"></td>
                        <td class="py-1 px-1 text-right">
                            <button type="button" @click="remove(index)" class="ssf-bottle-remove" :aria-label="'Remove line ' + (index + 1)">×</button>
                        </td>
                    </tr>
                </template>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="py-1.5 px-1 text-right text-xs">Received <span x-text="receivedBottles()"></span> · Refunded <span x-text="refundedBottles()"></span> bottles</td>
                    <td colspan="2" class="py-1.5 px-1 text-right text-xs">Net added to expected cash</td>
                    <td class="py-1.5 px-1 text-right font-bold text-sky-800" id="bottleSecurityNetDisplay" x-text="money(net())">0.00</td>
                    <td colspan="2" class="py-1.5 px-1 text-xs text-gray-500">Posts to 2160 Empty Bottle Security Payable</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<input type="hidden" id="bottle_securities" name="bottle_securities" value="[]">

@once
    @push('scripts')
        <style>
            .ssf-page .ssf-bottle-tag { padding: 2px 8px; border-radius: 980px; background: rgba(14, 165, 233, .12); color: #0369a1; font-size: 11px; font-weight: 600; letter-spacing: 0; }
            .ssf-page .ssf-bottle-remove { display: inline-grid; place-items: center; width: 28px; height: 28px; border: 0; border-radius: 50%; background: rgba(255, 59, 48, .1); color: #d70015; font-size: 16px; cursor: pointer; }
            .ssf-page .ssf-bottle-guide { padding: 4px 12px; border: 1px solid #7dd3fc; border-radius: 980px; background: #f0f9ff; color: #0369a1; font-family: "Noto Nastaliq Urdu", "Jameel Noori Nastaleeq", system-ui, sans-serif; font-size: 13px; line-height: 1.9; cursor: pointer; }
            .ssf-page .ssf-bottle-guide:focus-visible { outline: 2px solid #0071e3; outline-offset: 2px; }
            @media (hover: hover) and (pointer: fine) { .ssf-page .ssf-bottle-guide:hover { background: #e0f2fe; } }
            .ssf-page .ssf-bottle-return { padding: 6px 12px; border: 0; border-radius: 980px; background: rgba(255, 59, 48, .1); color: #c0262d; font-size: 13px; font-weight: 600; cursor: pointer; white-space: nowrap; }
            .ssf-page .ssf-bottle-return:focus-visible { outline: 2px solid #0071e3; outline-offset: 2px; }
            @media (hover: hover) and (pointer: fine) { .ssf-page .ssf-bottle-return:hover { background: rgba(255, 59, 48, .16); } }
            .ssf-page .ssf-bottle-refund-row td { background: rgba(255, 59, 48, .04); }
            .ssf-page .ssf-bottle-remove:focus-visible { outline: 2px solid #0071e3; outline-offset: 2px; }
        </style>
        <script>
            /** Does the supplier picked on the form take empty bottle security, and at what rate? */
            function selectedSupplierBottleSecurity() {
                const option = document.getElementById('supplier_id')?.selectedOptions?.[0];

                return {
                    enabled: option?.dataset?.bottleSecurity === '1',
                    rate: parseFloat(option?.dataset?.bottleRate) || 0,
                };
            }

            /** Net bottle security (received minus refunded) the summary adds to the expected cash. */
            function bottleSecurityNetFromForm() {
                if (!selectedSupplierBottleSecurity().enabled) {
                    return 0;
                }
                try {
                    const entries = JSON.parse(document.getElementById('bottle_securities')?.value || '[]');

                    return Math.round(entries.reduce((sum, entry) => {
                        const amount = (parseInt(entry.bottles, 10) || 0) * (parseFloat(entry.rate) || 0);

                        return sum + (entry.entry_type === 'refunded' ? -amount : amount);
                    }, 0) * 100) / 100;
                } catch (e) {
                    return 0;
                }
            }

            function bottleSecurityCard(initial) {
                let nextUid = 1;

                return {
                    enabled: false,
                    rate: 0,
                    entries: [],
                    init() {
                        this.entries = (initial || []).map((entry) => ({
                            uid: nextUid++,
                            customer_id: entry.customer_id ? String(entry.customer_id) : '',
                            entry_type: entry.entry_type === 'refunded' ? 'refunded' : 'received',
                            bottles: parseInt(entry.bottles, 10) || 1,
                            rate: parseFloat(entry.rate) || 0,
                            notes: entry.notes || '',
                        }));
                        this.syncSupplier();
                        // The supplier box is a Select2: a pick fires "change", and a goods issue filling it in fires
                        // "change.select2"; a handler in the select2 namespace hears both.
                        if (window.jQuery) {
                            window.jQuery('#supplier_id').on('change.select2', () => this.syncSupplier());
                        }
                        this.$watch('entries', () => this.push(), { deep: true });
                        this.push();
                    },
                    syncSupplier() {
                        const supplier = selectedSupplierBottleSecurity();
                        this.enabled = supplier.enabled;
                        this.rate = supplier.rate;
                        this.push();
                    },
                    add(type = 'received') {
                        this.entries.push({ uid: nextUid++, customer_id: '', entry_type: type === 'refunded' ? 'refunded' : 'received', bottles: 1, rate: this.rate, notes: '' });
                    },
                    remove(index) {
                        this.entries.splice(index, 1);
                    },
                    amount(entry) {
                        return Math.round((parseInt(entry.bottles, 10) || 0) * (parseFloat(entry.rate) || 0) * 100) / 100;
                    },
                    receivedBottles() {
                        return this.entries.filter((entry) => entry.entry_type !== 'refunded').reduce((sum, entry) => sum + (parseInt(entry.bottles, 10) || 0), 0);
                    },
                    refundedBottles() {
                        return this.entries.filter((entry) => entry.entry_type === 'refunded').reduce((sum, entry) => sum + (parseInt(entry.bottles, 10) || 0), 0);
                    },
                    net() {
                        return this.entries.reduce((sum, entry) => sum + (entry.entry_type === 'refunded' ? -this.amount(entry) : this.amount(entry)), 0);
                    },
                    money(value) {
                        return (Number(value) || 0).toLocaleString('en-PK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    },
                    push() {
                        const input = document.getElementById('bottle_securities');
                        if (!input) {
                            return;
                        }
                        const lines = this.enabled
                            ? this.entries.filter((entry) => (parseInt(entry.bottles, 10) || 0) !== 0).map((entry) => ({
                                customer_id: entry.customer_id || null,
                                entry_type: entry.entry_type,
                                bottles: parseInt(entry.bottles, 10) || 0,
                                rate: parseFloat(entry.rate) || 0,
                                notes: entry.notes || null,
                            }))
                            : [];
                        const value = JSON.stringify(lines);
                        if (input.value !== value) {
                            input.value = value;
                            if (typeof updateSalesSummary === 'function') {
                                updateSalesSummary();
                            }
                        }
                    },
                };
            }
        </script>
    @endpush
@endonce
