{{--
    "Goods taken back from shop" fields, shared by Stock Adjustments › Goods taken back and the ticket of the same name.
    Salesman → shop (only shops that owe on that salesman's account) → warehouse the goods go into → lines of
    product, batch, quantity and the rate the shop is credited at (the batch's selling price, editable), with the
    shop's balance before and after. Field names are wrapped in $prefix when given (the ticket posts goods[...]).

    @var \Illuminate\Support\Collection<int, \App\Models\Employee> $employees
    @var \Illuminate\Support\Collection<int, \App\Models\Warehouse> $warehouses
    @var string|null $prefix
    @var array<string, mixed> $values  adjustment_date, warehouse_id, employee_id, customer_id, reason, notes, items[]
--}}
@php
    $prefix = $prefix ?? null;
    $values = $values ?? [];
    $field = fn (string $name) => $prefix ? "{$prefix}[{$name}]" : $name;
    $errorKey = fn (string $name) => $prefix ? "{$prefix}.{$name}" : $name;
    $employeeOptions = $employees->filter(fn ($e) => $e->is_active || (string) $e->id === (string) ($values['employee_id'] ?? ''))->map(fn ($e) => [
        'id' => $e->id,
        'label' => trim(($e->employee_code ? $e->employee_code.' — ' : '').$e->name).($e->supplier ? ' · '.$e->supplier->supplier_name : ''),
        'name' => $e->name,
    ])->values();
    $lineErrors = collect($errors->getMessages())->filter(fn ($messages, $key) => str_starts_with($key, $errorKey('items')))->flatten()->unique()->values();
@endphp

<script>
    window.goodsReturn = window.goodsReturn || function (config) {
        let uid = 0;
        const blank = () => ({ uid: ++uid, product_id: '', stock_batch_id: '', quantity: '', rate: '', batches: [], loading: false, batch_code: '', rateTouched: false });
        const pickers = [];

        return {
            employee: config.values.employee_id ? String(config.values.employee_id) : '',
            customer: config.values.customer_id ? String(config.values.customer_id) : '',
            warehouse: config.values.warehouse_id ? String(config.values.warehouse_id) : '',
            shops: [], products: [], loadingShops: false,
            rows: (config.values.items && config.values.items.length ? config.values.items : [{}]).map((r) => Object.assign(blank(), r, { rateTouched: r.rate !== undefined && r.rate !== '' })),

            init() {
                const start = () => {
                    const $ = window.jQuery;
                    [['empSel', 'employee', 'Select the salesman…'], ['shopSel', 'customer', 'Select the shop…'], ['whSel', 'warehouse', 'Select the warehouse…']].forEach(([ref, key, placeholder]) => {
                        const el = this.$refs[ref];
                        $(el).select2({ width: '100%', placeholder, allowClear: false });
                        $(el).on('select2:select', () => { this[key] = el.value; this.changed(key); });
                    });
                    this.sync();
                };
                if (document.readyState === 'complete' && window.jQuery && window.jQuery.fn.select2) { start(); } else { window.addEventListener('load', start, { once: true }); }
                if (this.employee) { this.loadEmployee(true); }
            },
            changed(key) {
                if (key === 'employee') { this.customer = ''; this.rows = [blank()]; this.loadEmployee(false); }
                if (key === 'warehouse') { this.rows.forEach((row) => this.loadBatches(row)); }
                this.sync();
            },
            sync() {
                this.$nextTick(() => {
                    const $ = window.jQuery;
                    if (! $ || ! $.fn.select2) { return; }
                    $(this.$refs.empSel).val(this.employee).trigger('change.select2');
                    $(this.$refs.shopSel).val(this.customer).trigger('change.select2');
                    $(this.$refs.whSel).val(this.warehouse).trigger('change.select2');
                });
            },
            async json(url) {
                try { const response = await fetch(url, { headers: { Accept: 'application/json' } }); return response.ok ? await response.json() : []; } catch (e) { return []; }
            },
            async loadEmployee(keep) {
                this.shops = []; this.products = [];
                if (! this.employee) { this.rebuildPickers(); return; }
                this.loadingShops = true;
                const [shops, products] = await Promise.all([this.json(config.shopsUrl.replace('__E__', this.employee)), this.json(config.productsUrl.replace('__E__', this.employee))]);
                this.shops = shops; this.products = products; this.loadingShops = false;
                if (keep && ! this.shop()) { this.customer = ''; }
                this.rebuildPickers();
                this.rows.forEach((row) => this.loadBatches(row));
                this.sync();
            },
            initPicker(el, row) {
                const start = () => { pickers.push({ el, row }); this.buildPicker(el, row); };
                if (document.readyState === 'complete' && window.jQuery && window.jQuery.fn.select2) { start(); } else { window.addEventListener('load', start, { once: true }); }
            },
            buildPicker(el, row) {
                if (! el.isConnected) { return; }
                const $el = window.jQuery(el);
                if ($el.data('select2')) { $el.select2('destroy'); }
                el.innerHTML = '';
                el.appendChild(new Option('', '', false, false));
                this.products.forEach((p) => el.appendChild(new Option(p.label, p.id, false, String(p.id) === String(row.product_id))));
                $el.select2({ width: '100%', placeholder: this.employee ? 'Select a product…' : 'Choose the salesman first', allowClear: false });
                $el.off('select2:select').on('select2:select', () => { row.product_id = el.value; row.stock_batch_id = ''; row.rate = ''; row.rateTouched = false; this.loadBatches(row); });
            },
            rebuildPickers() { pickers.forEach((p) => this.buildPicker(p.el, p.row)); },
            async loadBatches(row) {
                row.batches = [];
                if (! row.product_id || ! this.warehouse) { return; }
                row.loading = true;
                row.batches = await this.json(config.batchesUrl.replace('__P__', row.product_id) + '?warehouse_id=' + encodeURIComponent(this.warehouse));
                row.loading = false;
            },
            pickBatch(row, id) {
                row.stock_batch_id = id;
                const batch = this.batch(row);
                if (batch && ! row.rateTouched) { row.rate = batch.selling_price; }
            },
            batch(row) { return row.batches.find((b) => String(b.id) === String(row.stock_batch_id)) || null; },
            batchLabel(b) { return b.batch_code + (b.expiry_date ? ' · exp ' + b.expiry_date : '') + ' · sells ' + this.fmt(b.selling_price) + ' · here ' + this.qty(b.quantity) + (b.status && b.status !== 'active' ? ' · ' + b.status : ''); },
            addRow() { this.rows.push(blank()); },
            removeRow(index) { this.rows.splice(index, 1); },
            shop() { return this.shops.find((s) => String(s.customer_id) === String(this.customer)) || null; },
            balance() { const s = this.shop(); return s ? Number(s.balance) : null; },
            value(row) { const q = parseFloat(row.quantity), r = parseFloat(row.rate); return Number.isFinite(q) && Number.isFinite(r) ? Math.round(q * r * 100) / 100 : 0; },
            total() { return this.rows.reduce((sum, row) => sum + this.value(row), 0); },
            lines() { return this.rows.filter((r) => r.stock_batch_id && parseFloat(r.quantity) > 0).length; },
            over() { return this.balance() !== null && this.total() - this.balance() > 0.005; },
            line(index, key) { return config.prefix ? `${config.prefix}[items][${index}][${key}]` : `items[${index}][${key}]`; },
            fmt(value) { return value === null || value === undefined || value === '' ? '—' : Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
            qty(value) { return Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 3 }); },
        };
    };
</script>

<div x-data="goodsReturn({
        values: @js($values),
        prefix: @js($prefix),
        shopsUrl: @js(route('goods-returns.shops', ['employee' => '__E__'])),
        productsUrl: @js(route('goods-returns.products', ['employee' => '__E__'])),
        batchesUrl: @js(route('goods-returns.batches', ['product' => '__P__'])),
    })" class="gr-wrap">
    <div class="gr-grid">
        <div class="uf-field">
            <label class="tk-label" for="gr_employee">Salesman <span class="uf-req">*</span></label>
            <select id="gr_employee" x-ref="empSel" name="{{ $field('employee_id') }}" required>
                <option value=""></option>
                @foreach ($employeeOptions as $employee)
                    <option value="{{ $employee['id'] }}" @selected((string) ($values['employee_id'] ?? '') === (string) $employee['id'])>{{ $employee['label'] }}</option>
                @endforeach
            </select>
            @error($errorKey('employee_id'))<p class="tk-field-error">{{ $message }}</p>@enderror
        </div>
        <div class="uf-field">
            <label class="tk-label" for="gr_shop">Shop <span class="uf-req">*</span></label>
            <select id="gr_shop" x-ref="shopSel" name="{{ $field('customer_id') }}" required :disabled="! employee">
                <option value=""></option>
                <template x-for="s in shops" :key="s.customer_id">
                    <option :value="s.customer_id" x-text="(s.customer_code ? s.customer_code + ' — ' : '') + s.customer_name + ' · owes ' + fmt(s.balance)"></option>
                </template>
            </select>
            <p class="bt-hint" x-show="employee && ! loadingShops && shops.length === 0" x-cloak>No shop owes anything on this salesman's account.</p>
            @error($errorKey('customer_id'))<p class="tk-field-error">{{ $message }}</p>@enderror
        </div>
        <div class="uf-field">
            <label class="tk-label" for="gr_warehouse">Goods go into warehouse <span class="uf-req">*</span></label>
            <select id="gr_warehouse" x-ref="whSel" name="{{ $field('warehouse_id') }}" required>
                <option value=""></option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}" @selected((string) ($values['warehouse_id'] ?? '') === (string) $warehouse->id)>{{ $warehouse->warehouse_name }}</option>
                @endforeach
            </select>
            @error($errorKey('warehouse_id'))<p class="tk-field-error">{{ $message }}</p>@enderror
        </div>
        <div class="uf-field">
            <label class="tk-label" for="gr_date">Date <span class="uf-req">*</span></label>
            <input id="gr_date" type="date" name="{{ $field('adjustment_date') }}" required max="{{ now()->toDateString() }}" value="{{ $values['adjustment_date'] ?? now()->toDateString() }}">
            @error($errorKey('adjustment_date'))<p class="tk-field-error">{{ $message }}</p>@enderror
        </div>
        <div class="uf-field gr-wide">
            <label class="tk-label" for="gr_reason">Reason <span class="uf-req">*</span></label>
            <input id="gr_reason" type="text" name="{{ $field('reason') }}" required maxlength="1000" placeholder="e.g. Shop did not pay; unsold cartons taken back" value="{{ $values['reason'] ?? '' }}">
            @error($errorKey('reason'))<p class="tk-field-error">{{ $message }}</p>@enderror
        </div>
        <div class="uf-field gr-wide">
            <label class="tk-label" for="gr_notes">Notes <span class="ak-muted" style="font-weight:400">(optional)</span></label>
            <input id="gr_notes" type="text" name="{{ $field('notes') }}" maxlength="2000" value="{{ $values['notes'] ?? '' }}">
        </div>
    </div>

    <div class="gf-table gr-lines">
        <div class="form-table-scroll">
            <table class="tk-grid-table">
                <thead><tr>
                    <th style="width:36px">#</th><th style="min-width:230px">Product</th><th style="min-width:260px">Batch</th>
                    <th style="min-width:110px">Quantity</th><th style="min-width:130px">Rate (Rs)</th><th style="min-width:120px">Value</th><th style="width:40px"></th>
                </tr></thead>
                <template x-for="(row, index) in rows" :key="row.uid">
                    <tbody>
                        <tr>
                            <td class="gf-no" data-label="#" x-text="index + 1"></td>
                            <td data-label="Product">
                                <input type="hidden" :name="line(index, 'product_id')" :value="row.product_id">
                                <select class="tk-product-select" x-init="initPicker($el, row)" :disabled="! employee"></select>
                            </td>
                            <td data-label="Batch">
                                <select class="tk-mini" :name="line(index, 'stock_batch_id')" :disabled="! row.product_id || ! warehouse" @change="pickBatch(row, $event.target.value)">
                                    <option value="" x-text="! warehouse ? 'Choose the warehouse first' : (row.loading ? 'Loading…' : (row.product_id && row.batches.length === 0 ? 'No batch for this product' : 'Select batch'))"></option>
                                    <template x-if="row.stock_batch_id && ! row.batches.some((b) => String(b.id) === String(row.stock_batch_id))">
                                        <option :value="row.stock_batch_id" selected x-text="(row.batch_code || ('#' + row.stock_batch_id)) + ' (saved)'"></option>
                                    </template>
                                    <template x-for="b in row.batches" :key="b.id">
                                        <option :value="b.id" :selected="String(b.id) === String(row.stock_batch_id)" x-text="batchLabel(b)"></option>
                                    </template>
                                </select>
                            </td>
                            <td class="tk-cell" data-label="Quantity"><input type="number" step="0.001" min="0.001" inputmode="decimal" :name="line(index, 'quantity')" x-model="row.quantity" :disabled="! row.stock_batch_id" placeholder="0"></td>
                            <td class="tk-cell" data-label="Rate (Rs)"><input type="number" step="0.01" min="0" inputmode="decimal" :name="line(index, 'rate')" x-model="row.rate" @input="row.rateTouched = true" :disabled="! row.stock_batch_id" title="What the shop is credited for one unit. Starts at the batch's selling price."></td>
                            <td data-label="Value"><span class="ak-strong" x-text="value(row) ? fmt(value(row)) : ''"></span></td>
                            <td data-label=""><button type="button" class="ak-icon ak-icon-danger" x-show="rows.length > 1" @click="removeRow(index)" title="Remove" aria-label="Remove line"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg></button></td>
                        </tr>
                    </tbody>
                </template>
                <tfoot>
                    <tr><td colspan="5" class="ak-strong" x-text="'Total · ' + lines() + ' line(s)'"></td><td class="ak-strong" x-text="fmt(total())"></td><td></td></tr>
                    <tr><td colspan="7"><button type="button" class="tk-add" @click="addRow()" :disabled="! employee">＋ Add another line</button></td></tr>
                </tfoot>
            </table>
        </div>
    </div>
    @foreach ($lineErrors as $message)
        <p class="tk-field-error">{{ $message }}</p>
    @endforeach

    <div class="bt-preview" aria-live="polite" style="margin-top:14px">
        <div class="bt-acc">
            <span class="bt-acc-name" x-text="shop() ? shop().customer_name + ' owes' : 'Shop owes'">Shop owes</span>
            <span class="bt-acc-fig" x-text="balance() === null ? '—' : 'Rs ' + fmt(balance())">—</span>
        </div>
        <div class="bt-arrow" aria-hidden="true"><span x-text="total() > 0 ? '− Rs ' + fmt(total()) : ''"></span>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
        </div>
        <div class="bt-acc">
            <span class="bt-acc-name">After the goods are taken back</span>
            <span class="bt-acc-fig"><b x-text="balance() === null ? '—' : 'Rs ' + fmt(balance() - total())">—</b></span>
        </div>
    </div>
    <p class="tk-field-error" x-show="over()" x-cloak>The goods are worth more than the shop owes on this account. Take back less, or lower the rate.</p>
</div>

@include('customer-balance-transfers.partials.style')
@once
<style>
    .gr-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 20px; }
    .gr-wide { grid-column: 1 / -1; }
    .gr-lines { margin-top: 18px; }
    @media (max-width: 767px) { .gr-grid { grid-template-columns: 1fr; } }
</style>
@endonce
