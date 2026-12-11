{{--
    Commercial / Domestic Sales (/reports/commercial-domestic-sales): for suppliers that sell one product at two rates
    (Nestle 19L), the units of posted settlements sold at the Commercial rate and at the Domestic rate, the value of
    each and the extra earned on the Domestic units. Tabs group the rows by day, salesman, vehicle, product or settlement.
--}}
@php
    use App\Http\Controllers\Reports\CommercialDomesticSalesController as Report;

    $filters = array_filter((array) request('filter', []), fn ($v) => $v !== null && $v !== '');
    $withFilters = fn (array $f) => request()->fullUrlWithQuery(['filter' => $f ?: null]);
    $names = [
        'supplier_id' => $suppliers->pluck('supplier_name', 'id'),
        'employee_id' => $employees->pluck('name', 'id'),
        'vehicle_id' => $vehicles->pluck('vehicle_number', 'id'),
        'product_id' => $products->pluck('product_name', 'id'),
    ];
    $chipLabels = ['supplier_id' => 'Supplier', 'employee_id' => 'Salesman', 'vehicle_id' => 'Vehicle', 'product_id' => 'Product'];
    $chips = \Illuminate\Support\Arr::only($filters, array_keys($chipLabels));
    if (! $canViewAllSuppliers) {
        unset($chips['supplier_id']);
    }
    $chipValue = fn (string $key, $value) => $names[$key][$value] ?? $value;
    $periodLabel = \Carbon\Carbon::parse($dateFrom)->format('d M Y').' – '.\Carbon\Carbon::parse($dateTo)->format('d M Y');
    $canSettlement = auth()->user()->can('sales-settlement-list');
    $qty = fn (float $value) => rtrim(rtrim(number_format($value, 3), '0'), '.');
    $groupLabel = Report::GROUPS[$group];
    $rowLabel = function (object $row) use ($group) {
        return match ($group) {
            'day' => \Carbon\Carbon::parse($row->label)->format('d M Y, D'),
            default => $row->label ?? '—',
        };
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Commercial / Domestic Sales" :createRoute="null" createLabel="" :showSearch="true" :showRefresh="true" backRoute="reports.index" />
    </x-slot>

    @include('settings.partials.ui-style')
    <x-apple-skin />
    <x-register-apple-style />
    <x-apple-fields-style />
    <x-customer-apple-style />

    <style>
        .cd-com { color: #0058b0; } .cd-dom { color: #8a4b00; } .cd-extra { color: #1f7a35; }
        .cd-split { display: flex; height: 6px; margin-top: 6px; border-radius: 980px; overflow: hidden; background: rgba(120,120,128,.14); min-width: 80px; }
        .cd-split span { display: block; height: 100%; }
        .cd-split .cd-bar-com { background: #0071e3; } .cd-split .cd-bar-dom { background: #ff9f0a; }
        .cd-note { margin: 0; padding: 12px 16px; font-size: 13px; color: var(--ak-muted); border-top: 1px solid var(--ak-border); }
        .cd-table th.cd-group { border-left: 1px solid var(--ak-border); }
        .cd-table td.cd-group-start, .cd-table th.cd-group-start { border-left: 1px solid var(--ak-border); }
    </style>

    <div class="ak-page">
        <div class="cs-print-head">SHAHZAIN TRADERS - MUZAFFARABAD<br>Commercial / Domestic Sales · {{ $periodLabel }} · by {{ strtolower($groupLabel) }}
            <small>{{ collect($chips)->map(fn ($v, $k) => $chipLabels[$k].': '.$chipValue($k, $v))->implode(' · ') ?: 'All dual-rate suppliers' }} · printed {{ now()->format('d.m.Y H:i') }} by {{ auth()->user()->name }}</small></div>

        <section class="ak-card cs-filters" aria-label="Filters" x-data="{ open: false }" @cs-toggle-filters.window="open = ! open" x-show="open" x-cloak x-transition style="display:none">
            <form method="GET" action="{{ route('reports.commercial-domestic-sales.index') }}" class="ak-filters apl-fields" x-data="{ busy: false }" @submit="busy = true">
                <input type="hidden" name="filter[group]" value="{{ $group }}">
                <div class="cs-filter-row" style="--cs-cols: 3">
                    <div class="ak-field">
                        <label for="f_supplier">Supplier</label>
                        <select id="f_supplier" name="filter[supplier_id]" class="cs-select" data-placeholder="All dual-rate suppliers">
                            @if ($canViewAllSuppliers)<option value=""></option>@endif
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" @selected((string) $supplierId === (string) $supplier->id)>{{ $supplier->supplier_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ak-field">
                        <label for="f_from">From</label>
                        <input id="f_from" type="date" name="filter[date_from]" value="{{ $dateFrom }}">
                    </div>
                    <div class="ak-field">
                        <label for="f_to">To</label>
                        <input id="f_to" type="date" name="filter[date_to]" value="{{ $dateTo }}">
                    </div>
                    <div class="ak-field">
                        <label for="f_product">Product</label>
                        <select id="f_product" name="filter[product_id]" class="cs-select" data-placeholder="All products">
                            <option value=""></option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected((string) ($filters['product_id'] ?? '') === (string) $product->id)>{{ $product->product_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ak-filter-buttons">
                        <button type="submit" class="ak-btn ak-btn-primary" :disabled="busy">
                            <span x-show="!busy">Apply</span><span x-show="busy" x-cloak>Loading…</span>
                        </button>
                    </div>
                </div>
                <div class="cs-advanced">
                    <div class="ak-field">
                        <label for="f_employee">Salesman</label>
                        <select id="f_employee" name="filter[employee_id]" class="cs-select" data-placeholder="All salesmen">
                            <option value=""></option>
                            @foreach ($employees as $employee)
                                <option value="{{ $employee->id }}" @selected((string) ($filters['employee_id'] ?? '') === (string) $employee->id)>{{ $employee->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ak-field">
                        <label for="f_vehicle">Vehicle</label>
                        <select id="f_vehicle" name="filter[vehicle_id]" class="cs-select" data-placeholder="All vehicles">
                            <option value=""></option>
                            @foreach ($vehicles as $vehicle)
                                <option value="{{ $vehicle->id }}" @selected((string) ($filters['vehicle_id'] ?? '') === (string) $vehicle->id)>{{ $vehicle->vehicle_number }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <nav class="cs-ranges" aria-label="Quick periods">
                    <span>Period</span>
                    @foreach ([
                        'Today' => [now()->toDateString(), now()->toDateString()],
                        'This month' => [now()->startOfMonth()->toDateString(), now()->toDateString()],
                        'Last month' => [now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
                        'This year' => [now()->startOfYear()->toDateString(), now()->toDateString()],
                    ] as $rangeLabel => [$from, $to])
                        <a href="{{ $withFilters(array_merge($filters, ['date_from' => $from, 'date_to' => $to])) }}" @if ($dateFrom === $from && $dateTo === $to) aria-current="true" @endif>{{ $rangeLabel }}</a>
                    @endforeach
                    <a href="{{ route('reports.commercial-domestic-sales.index') }}" class="cs-clear">&times; Clear</a>
                </nav>
            </form>
        </section>

        <section class="ak-kpis" aria-label="Totals" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr))" data-testid="cd-totals">
            <div class="ak-kpi"><span class="ak-kpi-body"><span class="ak-kpi-label">Sold</span><span class="ak-kpi-value">{{ $qty($totals['sold']) }}</span><span class="ak-kpi-hint">{{ number_format($totals['settlements']) }} posted {{ \Illuminate\Support\Str::plural('settlement', $totals['settlements']) }} · {{ $periodLabel }}</span></span></div>
            <div class="ak-kpi"><span class="ak-kpi-body"><span class="ak-kpi-label">Commercial</span><span class="ak-kpi-value cd-com">{{ $qty($totals['commercial_qty']) }}</span><span class="ak-kpi-hint">Rs {{ number_format($totals['commercial_value'], 2) }}@if ($totals['commercial_qty'] > 0) · avg {{ number_format($totals['commercial_rate'], 2) }}@endif</span></span></div>
            <div class="ak-kpi"><span class="ak-kpi-body"><span class="ak-kpi-label">Domestic</span><span class="ak-kpi-value cd-dom">{{ $qty($totals['domestic_qty']) }}</span><span class="ak-kpi-hint">Rs {{ number_format($totals['domestic_value'], 2) }}@if ($totals['domestic_qty'] > 0) · avg {{ number_format($totals['domestic_rate'], 2) }}@endif · {{ number_format($totals['domestic_share'], 1) }}% of sold</span></span></div>
            <div class="ak-kpi"><span class="ak-kpi-body"><span class="ak-kpi-label">Total value (Rs)</span><span class="ak-kpi-value">{{ number_format($totals['total_value'], 2) }}</span><span class="ak-kpi-hint">extra from Domestic: <b class="cd-extra">Rs {{ number_format($totals['domestic_premium'], 2) }}</b></span></span></div>
        </section>

        <section class="ak-card cs-card" aria-label="Commercial and Domestic sales">
            <nav class="ak-tabs" aria-label="Group by">
                @foreach (Report::GROUPS as $key => $label)
                    <a href="{{ $withFilters(array_merge($filters, ['group' => $key])) }}" @if ($group === $key) aria-current="page" @endif class="ak-tab {{ $group === $key ? 'is-active' : '' }}">By {{ strtolower($label) }}</a>
                @endforeach
            </nav>

            @if ($chips)
                <div class="ak-chips" aria-label="Active filters">
                    <span class="ak-chips-label">Filtered by</span>
                    @foreach ($chips as $key => $value)
                        <a href="{{ $withFilters(\Illuminate\Support\Arr::except($filters, $key)) }}" class="ak-chip" aria-label="Remove filter {{ $chipLabels[$key] }}">
                            <b>{{ $chipLabels[$key] }}:</b> {{ $chipValue($key, $value) }} <span aria-hidden="true">×</span>
                        </a>
                    @endforeach
                    <a href="{{ $withFilters(\Illuminate\Support\Arr::only($filters, ['group', 'date_from', 'date_to'])) }}" class="ak-chips-clear">Clear all</a>
                </div>
            @endif

            @if ($rows->isNotEmpty())
                <div class="ak-table-wrap">
                    <div class="ak-dt-toolbar">
                        <p><b>{{ number_format($rows->count()) }}</b> {{ \Illuminate\Support\Str::plural(strtolower($groupLabel), $rows->count()) }} &middot; {{ $periodLabel }}</p>
                        <a href="{{ route('reports.commercial-domestic-sales.export.excel', request()->query()) }}" class="ak-btn ak-btn-ghost no-print" data-testid="cd-export-excel">Excel</a>
                    </div>
                    <div class="ak-dt-scroll" tabindex="0" aria-label="Commercial and Domestic sales table">
                        <table class="ak-dt cs-table cd-table" data-testid="cd-table">
                            <caption class="sr-only">Commercial and Domestic sales by {{ strtolower($groupLabel) }}, {{ $periodLabel }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ $groupLabel }}</th>
                                    <th scope="col" class="cs-num">Sold</th>
                                    <th scope="col" class="cs-num cd-group-start">Commercial qty</th>
                                    <th scope="col" class="cs-num">Commercial (Rs)</th>
                                    <th scope="col" class="cs-num cd-group-start">Domestic qty</th>
                                    <th scope="col" class="cs-num">Domestic (Rs)</th>
                                    <th scope="col" class="cs-num">Domestic %</th>
                                    <th scope="col" class="cs-num cd-group-start">Domestic extra (Rs)</th>
                                    <th scope="col" class="cs-num">Total (Rs)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr>
                                        <td class="cs-stack" data-label="{{ $groupLabel }}">
                                            @if ($group === 'settlement' && $canSettlement)
                                                <a href="{{ route('sales-settlements.show', $row->group_id) }}" class="cs-name">{{ $row->label }}</a>
                                            @else
                                                <span class="cs-name">{{ $rowLabel($row) }}</span>
                                            @endif
                                            <div class="ak-muted cs-sub">
                                                @if ($group === 'settlement')
                                                    {{ \Carbon\Carbon::parse($row->settlement_date)->format('d M Y') }} · {{ $row->salesman ?? '—' }} · {{ $row->vehicle_number ?? '—' }}
                                                @else
                                                    {{ $row->settlements }} {{ \Illuminate\Support\Str::plural('settlement', $row->settlements) }}
                                                @endif
                                            </div>
                                        </td>
                                        <td class="cs-num" data-label="Sold">
                                            {{ $qty($row->sold) }}
                                            <div class="cd-split" aria-hidden="true" title="Commercial {{ $qty($row->commercial_qty) }} · Domestic {{ $qty($row->domestic_qty) }}"><span class="cd-bar-com" style="width: {{ 100 - $row->domestic_share }}%"></span><span class="cd-bar-dom" style="width: {{ $row->domestic_share }}%"></span></div>
                                        </td>
                                        <td class="cs-num cd-com cd-group-start" data-label="Commercial qty">{{ $qty($row->commercial_qty) }}</td>
                                        <td class="cs-num" data-label="Commercial (Rs)">{{ number_format($row->commercial_value, 2) }}</td>
                                        <td class="cs-num cd-dom cd-group-start" data-label="Domestic qty">{{ $qty($row->domestic_qty) }}</td>
                                        <td class="cs-num" data-label="Domestic (Rs)">{{ number_format($row->domestic_value, 2) }}</td>
                                        <td class="cs-num" data-label="Domestic %">{{ number_format($row->domestic_share, 1) }}%</td>
                                        <td class="cs-num cd-extra cd-group-start" data-label="Domestic extra (Rs)">{{ number_format($row->domestic_premium, 2) }}</td>
                                        <td class="cs-num" data-label="Total (Rs)"><b>{{ number_format($row->total_value, 2) }}</b></td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td data-label="">Total &middot; {{ number_format($totals['settlements']) }} {{ \Illuminate\Support\Str::plural('settlement', $totals['settlements']) }}</td>
                                    <td class="cs-num" data-label="Sold">{{ $qty($totals['sold']) }}</td>
                                    <td class="cs-num cd-group-start" data-label="Commercial qty">{{ $qty($totals['commercial_qty']) }}</td>
                                    <td class="cs-num" data-label="Commercial (Rs)">{{ number_format($totals['commercial_value'], 2) }}</td>
                                    <td class="cs-num cd-group-start" data-label="Domestic qty">{{ $qty($totals['domestic_qty']) }}</td>
                                    <td class="cs-num" data-label="Domestic (Rs)">{{ number_format($totals['domestic_value'], 2) }}</td>
                                    <td class="cs-num" data-label="Domestic %">{{ number_format($totals['domestic_share'], 1) }}%</td>
                                    <td class="cs-num cd-group-start" data-label="Domestic extra (Rs)">{{ number_format($totals['domestic_premium'], 2) }}</td>
                                    <td class="cs-num" data-label="Total (Rs)">{{ number_format($totals['total_value'], 2) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <p class="cd-note">Commercial units are valued at the batch selling price set on the GRN; Domestic units at the Domestic rate saved on each settlement line (Settings → Products → Domestic selling price). Domestic extra = Domestic units × (Domestic rate − batch rate). Only posted settlements are counted; the total matches the sales of these products in the Daily Sales and SKU-wise reports.</p>
                </div>
            @else
                <div class="ak-empty">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                    <h2>No Commercial or Domestic sales in {{ $periodLabel }}{{ $chips ? ' with these filters' : '' }}</h2>
                    <p>Only posted settlements of suppliers with “Commercial and Domestic rates” turned on are counted. Try a longer period or remove a filter.</p>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
