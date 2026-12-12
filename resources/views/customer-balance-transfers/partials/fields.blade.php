{{--
    Shop balance transfer fields, shared by Settings › Balance Transfers and the "Shop Balance Transfer" ticket.
    From salesman → shop (only shops with a balance on that salesman) → part or full amount → to salesman → reason,
    with a live "before → after" preview of both accounts. Field names are wrapped in $prefix when given
    (the ticket posts transfer[...]); $values holds the saved or old() values; $shopsUrl / $balanceUrl are the
    JSON endpoints (__E__ stands for the salesman id).

    @var \Illuminate\Support\Collection<int, \App\Models\Employee> $employees
    @var string|null $prefix
    @var array<string, mixed> $values
    @var string $shopsUrl
    @var string $balanceUrl
--}}
@php
    $prefix = $prefix ?? null;
    $values = $values ?? [];
    $field = fn (string $name) => $prefix ? "{$prefix}[{$name}]" : $name;
    $errorKey = fn (string $name) => $prefix ? "{$prefix}.{$name}" : $name;
    $employeeOptions = $employees->map(fn ($e) => [
        'id' => $e->id,
        'label' => trim(($e->employee_code ? $e->employee_code.' — ' : '').$e->name).($e->supplier ? ' · '.$e->supplier->supplier_name : '').($e->is_active ? '' : ' (inactive)'),
        'name' => $e->name,
        'active' => (bool) $e->is_active,
    ])->values();
@endphp

<script>
    window.balanceTransfer = window.balanceTransfer || function (config) {
        return {
            employees: config.employees,
            from: config.values.from_employee_id ? String(config.values.from_employee_id) : '',
            customer: config.values.customer_id ? String(config.values.customer_id) : '',
            to: config.values.to_employee_id ? String(config.values.to_employee_id) : '',
            full: !! Number(config.values.full || 0),
            amount: config.values.amount ?? '',
            shops: [],
            loadingShops: false,
            toBalance: null,

            init() {
                const start = () => {
                    const $ = window.jQuery;
                    [['fromSel', 'from', 'Select the salesman who holds the balance…'], ['shopSel', 'customer', 'Select the shop…'], ['toSel', 'to', 'Select the salesman to move it to…']].forEach(([ref, key, placeholder]) => {
                        const el = this.$refs[ref];
                        $(el).select2({ width: '100%', placeholder, allowClear: false });
                        $(el).on('select2:select', () => { this[key] = el.value; this.changed(key); });
                    });
                    this.sync();
                };
                if (document.readyState === 'complete' && window.jQuery && window.jQuery.fn.select2) { start(); } else { window.addEventListener('load', start, { once: true }); }
                if (this.from) { this.loadShops(true); }
            },
            changed(key) {
                if (key === 'from') { this.customer = ''; this.amount = ''; if (this.to === this.from) { this.to = ''; } this.loadShops(false); }
                if (key === 'customer') { this.amount = this.full ? '' : this.amount; }
                this.loadToBalance();
                this.sync();
            },
            sync() {
                this.$nextTick(() => {
                    const $ = window.jQuery;
                    if (! $ || ! $.fn.select2) { return; }
                    $(this.$refs.fromSel).val(this.from).trigger('change.select2');
                    $(this.$refs.shopSel).val(this.customer).trigger('change.select2');
                    $(this.$refs.toSel).val(this.to).trigger('change.select2');
                });
            },
            async loadShops(keep) {
                this.shops = [];
                if (! this.from) { return; }
                this.loadingShops = true;
                try {
                    const response = await fetch(config.shopsUrl.replace('__E__', this.from), { headers: { Accept: 'application/json' } });
                    this.shops = response.ok ? await response.json() : [];
                    if (keep && ! this.shop()) { this.customer = ''; }
                } finally { this.loadingShops = false; this.sync(); this.loadToBalance(); }
            },
            async loadToBalance() {
                this.toBalance = null;
                if (! this.to || ! this.customer) { return; }
                const url = config.balanceUrl + '?customer_id=' + encodeURIComponent(this.customer) + '&employee_id=' + encodeURIComponent(this.to);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                this.toBalance = response.ok ? Number((await response.json()).balance) : null;
            },
            shop() { return this.shops.find((s) => String(s.customer_id) === String(this.customer)) || null; },
            person(id) { const e = this.employees.find((x) => String(x.id) === String(id)); return e ? e.name : ''; },
            balance() { const s = this.shop(); return s ? Number(s.balance) : null; },
            moving() { if (this.full) { return this.balance() ?? 0; } const n = parseFloat(this.amount); return Number.isFinite(n) ? Math.round(n * 100) / 100 : 0; },
            tooMuch() { return this.balance() !== null && ! this.full && this.moving() - this.balance() > 0.005; },
            setFull(value) { this.full = value; if (value) { this.amount = ''; } else { this.$nextTick(() => this.$refs.amount && this.$refs.amount.focus()); } },
            rs(value) { return value === null || value === undefined ? '—' : 'Rs ' + Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        };
    };
</script>

<div class="bt-grid" x-data="balanceTransfer({
        employees: @js($employeeOptions),
        values: @js($values),
        shopsUrl: @js($shopsUrl),
        balanceUrl: @js($balanceUrl),
    })">
    <div class="bt-field uf-field">
        <label class="tk-label" for="bt_from">From salesman <span class="uf-req">*</span></label>
        <select id="bt_from" x-ref="fromSel" name="{{ $field('from_employee_id') }}" required>
            <option value=""></option>
            @foreach ($employeeOptions as $employee)
                <option value="{{ $employee['id'] }}" @selected((string) ($values['from_employee_id'] ?? '') === (string) $employee['id'])>{{ $employee['label'] }}</option>
            @endforeach
        </select>
        @error($errorKey('from_employee_id'))<p class="tk-field-error">{{ $message }}</p>@enderror
    </div>

    <div class="bt-field uf-field">
        <label class="tk-label" for="bt_shop">Shop <span class="uf-req">*</span></label>
        <select id="bt_shop" x-ref="shopSel" name="{{ $field('customer_id') }}" required :disabled="! from">
            <option value=""></option>
            <template x-for="s in shops" :key="s.customer_id">
                <option :value="s.customer_id" x-text="(s.customer_code ? s.customer_code + ' — ' : '') + s.customer_name + ' · ' + rs(s.balance)"></option>
            </template>
        </select>
        <p class="bt-hint" x-show="from && ! loadingShops && shops.length === 0" x-cloak>This salesman has no shop with a balance.</p>
        <p class="bt-hint" x-show="loadingShops" x-cloak>Loading shops…</p>
        @error($errorKey('customer_id'))<p class="tk-field-error">{{ $message }}</p>@enderror
    </div>

    <div class="bt-field uf-field">
        <span class="tk-label">Amount to move <span class="uf-req">*</span></span>
        <div class="bt-seg" role="radiogroup" aria-label="Amount to move">
            <button type="button" role="radio" :aria-checked="(! full).toString()" :class="! full && 'is-on'" @click="setFull(false)">Part of it</button>
            <button type="button" role="radio" :aria-checked="full.toString()" :class="full && 'is-on'" @click="setFull(true)">Full balance</button>
        </div>
        <input type="hidden" name="{{ $field('full') }}" :value="full ? 1 : 0" value="{{ ! empty($values['full']) ? 1 : 0 }}">
        <div class="bt-amount" x-show="! full">
            <span aria-hidden="true">Rs</span>
            <input id="bt_amount" x-ref="amount" type="number" step="0.01" min="0.01" inputmode="decimal" name="{{ $field('amount') }}" x-model="amount" :disabled="full" :max="balance() ?? null" placeholder="e.g. 30000" value="{{ $values['amount'] ?? '' }}" aria-label="Amount in rupees">
        </div>
        <p class="bt-hint" x-show="full" x-cloak>Moves the whole balance as it stands when this is saved<span x-show="balance() !== null">: <b x-text="rs(balance())"></b></span>.</p>
        <p class="tk-field-error" x-show="tooMuch()" x-cloak>More than the shop owes on this account (<span x-text="rs(balance())"></span>).</p>
        @error($errorKey('amount'))<p class="tk-field-error">{{ $message }}</p>@enderror
    </div>

    <div class="bt-field uf-field">
        <label class="tk-label" for="bt_to">To salesman <span class="uf-req">*</span></label>
        <select id="bt_to" x-ref="toSel" name="{{ $field('to_employee_id') }}" required>
            <option value=""></option>
            @foreach ($employeeOptions as $employee)
                <option value="{{ $employee['id'] }}" :disabled="from === '{{ $employee['id'] }}' || {{ $employee['active'] ? 'false' : 'true' }}" @selected((string) ($values['to_employee_id'] ?? '') === (string) $employee['id'])>{{ $employee['label'] }}</option>
            @endforeach
        </select>
        <p class="bt-hint">A new account with this shop is opened for them if they have none.</p>
        @error($errorKey('to_employee_id'))<p class="tk-field-error">{{ $message }}</p>@enderror
    </div>

    <div class="bt-field uf-field bt-wide">
        <label class="tk-label" for="bt_reason">Reason <span class="uf-req">*</span></label>
        <textarea id="bt_reason" name="{{ $field('reason') }}" rows="2" required maxlength="1000" class="tk-textarea" placeholder="e.g. Route change: this shop now buys from Adeel">{{ $values['reason'] ?? '' }}</textarea>
        @error($errorKey('reason'))<p class="tk-field-error">{{ $message }}</p>@enderror
    </div>

    <div class="bt-preview bt-wide" aria-live="polite">
        <div class="bt-acc">
            <span class="bt-acc-name" x-text="person(from) || 'From salesman'">From salesman</span>
            <span class="bt-acc-fig"><span x-text="rs(balance())">—</span> <span aria-hidden="true">→</span> <b x-text="balance() === null ? '—' : rs(balance() - moving())">—</b></span>
        </div>
        <div class="bt-arrow" aria-hidden="true"><span x-text="moving() > 0 ? rs(moving()) : ''"></span>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
        </div>
        <div class="bt-acc">
            <span class="bt-acc-name" x-text="person(to) || 'To salesman'">To salesman</span>
            <span class="bt-acc-fig"><span x-text="rs(toBalance ?? (to && customer ? 0 : null))">—</span> <span aria-hidden="true">→</span> <b x-text="to && customer ? rs((toBalance ?? 0) + moving()) : '—'">—</b></span>
        </div>
    </div>
</div>

@once
<style>
    .bt-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 20px; }
    .bt-wide { grid-column: 1 / -1; }
    .bt-field { min-width: 0; }
    .bt-hint { margin: 6px 0 0; font-size: 12.5px; color: var(--apl-label-2, #6b7280); }
    .bt-seg { display: inline-grid; grid-auto-flow: column; grid-auto-columns: 1fr; gap: 2px; padding: 2px; border-radius: 10px; background: var(--apl-fill, rgba(118,118,128,.12)); }
    .bt-seg button { min-width: 112px; height: 32px; padding: 0 14px; border: 0; border-radius: 8px; background: transparent; font-size: 13px; font-weight: 500; color: var(--apl-label, #1d1d1f); cursor: pointer; transition: background-color .2s var(--apl-ease-out, ease-out), box-shadow .2s var(--apl-ease-out, ease-out); }
    .bt-seg button.is-on { background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.08), 0 2px 8px rgba(0,0,0,.06); font-weight: 600; }
    .bt-seg button:focus-visible { outline: 2px solid var(--apl-blue, #0071e3); outline-offset: 1px; }
    .bt-amount { position: relative; margin-top: 10px; }
    .bt-amount > span { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-size: 14px; color: var(--apl-label-2, #6b7280); pointer-events: none; }
    .bt-amount input { width: 100%; padding-left: 38px !important; font-variant-numeric: tabular-nums; }
    .bt-preview { display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 14px; background: var(--apl-fill-2, rgba(118,118,128,.08)); }
    .bt-acc { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
    .bt-acc:last-child { text-align: right; }
    .bt-acc-name { font-size: 12.5px; font-weight: 600; color: var(--apl-label-2, #6b7280); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .bt-acc-fig { font-size: 15px; font-variant-numeric: tabular-nums; color: var(--apl-label, #1d1d1f); }
    .bt-arrow { display: flex; flex-direction: column; align-items: center; gap: 2px; font-size: 12px; font-weight: 600; color: var(--apl-blue, #0071e3); font-variant-numeric: tabular-nums; }
    .bt-arrow svg { width: 22px; height: 22px; }
    @media (max-width: 767px) {
        .bt-grid { grid-template-columns: 1fr; }
        .bt-preview { grid-template-columns: 1fr; text-align: left; }
        .bt-acc:last-child { text-align: left; }
        .bt-arrow { flex-direction: row; justify-content: flex-start; }
        .bt-arrow svg { transform: rotate(90deg); }
    }
</style>
@endonce
