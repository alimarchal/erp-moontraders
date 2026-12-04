<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Supplier Ledger Register" :createRoute="null" createLabel="" :showSearch="true"
            :showRefresh="true" backRoute="reports.index">
            <x-slot name="actions">
                <x-register-header-actions page="ledger" />
            </x-slot>
        </x-page-header>
    </x-slot>

    @push('header')
        <style>
            .report-table {
                width: 100%;
                border-collapse: collapse;
                border: 1px solid black;
                font-size: 13px;
                line-height: 1.2;
            }

            .report-table th,
            .report-table td {
                border: 1px solid black;
                padding: 3px 4px;
                word-wrap: break-word;
            }

            .report-table th {
                background-color: #f3f4f6;
                font-weight: 600;
                text-align: center;
            }

            .amount-cell {
                text-align: right;
                font-family: ui-monospace, monospace;
                white-space: nowrap;
            }

            .inline-input {
                width: 100%;
                padding: 2px 4px;
                border: 1px solid #d1d5db;
                border-radius: 4px;
                font-size: 12px;
                font-family: ui-monospace, monospace;
            }

            .inline-input:focus {
                outline: none;
                border-color: #6366f1;
                box-shadow: 0 0 0 2px rgba(99, 102, 241, 0.2);
            }

            .inline-select {
                width: 100%;
                padding: 2px 4px;
                border: 1px solid #d1d5db;
                border-radius: 4px;
                font-size: 12px;
            }

            .print-only {
                display: none;
            }

            .doc-badge {
                display: inline-block;
                padding: 1px 6px;
                border-radius: 4px;
                font-size: 11px;
                font-weight: 600;
            }

            @media print {
                @page {
                    margin: 15mm 10mm 20mm 10mm;
                    /* no fixed size: the print dialog offers portrait and landscape */

                    @bottom-center {
                        content: "Page " counter(page) " of " counter(pages);
                    }
                }

                .no-print {
                    display: none !important;
                }

                body {
                    margin: 0 !important;
                    padding: 0 !important;
                }

                .max-w-7xl {
                    max-width: 100% !important;
                    width: 100% !important;
                    margin: 0 !important;
                    padding: 0 !important;
                }

                .bg-white {
                    margin: 0 !important;
                    padding: 10px !important;
                    box-shadow: none !important;
                }

                .overflow-x-auto {
                    overflow: visible !important;
                }

                .report-table {
                    font-size: 10px !important;
                    width: 100% !important;
                }

                .report-table th,
                .report-table td {
                    padding: 2px 3px !important;
                    color: #000 !important;
                }

                p {
                    margin-top: 0 !important;
                    margin-bottom: 8px !important;
                }

                .print-info {
                    font-size: 9px !important;
                    margin-top: 5px !important;
                    margin-bottom: 10px !important;
                    color: #000 !important;
                }

                .print-only {
                    display: block !important;
                }

                .page-footer {
                    display: none;
                }
            }
        </style>
    @endpush

    <x-apple-skin />
    <x-register-apple-style />
    <x-register-help page="ledger" :has-supplier="(bool) $selectedSupplier" />

    {{-- Status Messages --}}
    @if (session('success'))
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-4 no-print">
            <div class="rg-flash rg-flash-ok bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-lg" role="status">
                {{ session('success') }}
            </div>
        </div>
    @endif
    @if (session('error'))
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-4 no-print">
            <div class="rg-flash rg-flash-err bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg" role="alert">
                {{ session('error') }}
            </div>
        </div>
    @endif

    {{-- Validation Errors --}}
    @if ($errors->any())
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-4 no-print">
            <div class="rg-flash rg-flash-err bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg" role="alert">
                <ul class="list-disc list-inside">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    {{-- Filter Section --}}
    <x-filter-section :action="route('reports.supplier-ledger-register.index')" class="no-print">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <x-label for="filter_supplier_id" value="Supplier" />
                <select id="filter_supplier_id" name="filter[supplier_id]" data-placeholder="Choose a supplier"
                    class="select2 rg-supplier-select border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value=""></option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}"
                            {{ (string) request('filter.supplier_id', $selectedSupplier?->id) === (string) $supplier->id ? 'selected' : '' }}>
                            {{ $supplier->supplier_name }}
                            @if ($supplier->short_name)
                                ({{ $supplier->short_name }})
                            @endif
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label for="filter_date_from" value="Date From" />
                <x-input id="filter_date_from" name="filter[date_from]" type="date" class="mt-1 block w-full"
                    :value="request('filter.date_from', $dateFrom)" />
            </div>

            <div>
                <x-label for="filter_date_to" value="Date To" />
                <x-input id="filter_date_to" name="filter[date_to]" type="date" class="mt-1 block w-full"
                    :value="request('filter.date_to', $dateTo)" />
            </div>

            <div>
                <x-label for="filter_document_type" value="Document Type" />
                <select id="filter_document_type" name="filter[document_type][]" multiple data-placeholder="All document types"
                    class="select2 rg-multi-select border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    @foreach ($documentTypes as $type)
                        <option value="{{ $type->value }}"
                            {{ in_array($type->value, (array) request('filter.document_type', [])) ? 'selected' : '' }}>
                            {{ $type->value }} - {{ $type->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label for="filter_document_number" value="Document Number" />
                <x-input id="filter_document_number" name="filter[document_number]" type="text"
                    class="mt-1 block w-full" :value="request('filter.document_number')" placeholder="e.g. 5610117227" />
            </div>

            <div>
                <x-label for="filter_sap_code" value="SAP Code" />
                <x-input id="filter_sap_code" name="filter[sap_code]" type="text" class="mt-1 block w-full"
                    :value="request('filter.sap_code')" placeholder="e.g. 110045" />
            </div>

            <div>
                <x-label for="sort" value="Sort Order" />
                <select id="sort" name="sort"
                    class="rg-select border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="asc" {{ request('sort', 'asc') === 'asc' ? 'selected' : '' }}>Date (Oldest First)
                    </option>
                    <option value="desc" {{ request('sort') === 'desc' ? 'selected' : '' }}>Date (Newest First)</option>
                </select>
            </div>

            <div>
                <x-label for="per_page" value="Records Per Page" />
                <select id="per_page" name="per_page"
                    class="rg-select border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="10" {{ request('per_page') == 10 ? 'selected' : '' }}>10</option>
                    <option value="25" {{ request('per_page') == 25 ? 'selected' : '' }}>25</option>
                    <option value="50" {{ request('per_page', 50) == 50 ? 'selected' : '' }}>50</option>
                    <option value="100" {{ request('per_page') == 100 ? 'selected' : '' }}>100</option>
                    <option value="250" {{ request('per_page') == 250 ? 'selected' : '' }}>250</option>
                    <option value="all" {{ request('per_page') === 'all' ? 'selected' : '' }}>All</option>
                </select>
            </div>
        </div>
    </x-filter-section>

    @if ($selectedSupplier)
    {{-- Summary Cards --}}
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-4 no-print">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <div class="rg-kpi bg-white rounded-lg shadow p-4 border-l-4 border-green-500">
                <div class="text-sm text-gray-500">Total Online Amount</div>
                <div class="text-2xl font-bold text-green-700">
                    {{ number_format($totals->total_online ?? 0, 2) }}</div>
            </div>
            <div class="rg-kpi bg-white rounded-lg shadow p-4 border-l-4 border-red-500">
                <div class="text-sm text-gray-500">Total Invoice Amount</div>
                <div class="text-2xl font-bold text-red-700">
                    {{ number_format($totals->total_invoice ?? 0, 2) }}</div>
            </div>
            <div class="rg-kpi bg-white rounded-lg shadow p-4 border-l-4 border-orange-500">
                <div class="text-sm text-gray-500">Total Expenses</div>
                <div class="text-2xl font-bold text-orange-700">
                    {{ number_format($totals->total_expenses ?? 0, 2) }}</div>
            </div>
            <div
                class="rg-kpi bg-white rounded-lg shadow p-4 border-l-4 {{ $currentBalance >= 0 ? 'border-blue-500' : 'border-red-500' }}">
                <div class="text-sm text-gray-500">Current Balance</div>
                <div class="text-2xl font-bold {{ $currentBalance >= 0 ? 'text-blue-700' : 'text-red-700' }}">
                    {{ number_format($currentBalance, 2) }}</div>
            </div>
        </div>

        @if ($bottleSecuritySummary)
            {{-- Empty bottle security (Nestle 19L): collected in posted settlements, handed to the company by a month-end BS line. --}}
            <div class="rg-card bg-white rounded-lg shadow p-4 mb-6 border-l-4 border-sky-500" data-testid="ledger-bottle-security">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                            Empty bottle security
                            <button type="button" class="rg-info no-print" x-data @click.stop="$dispatch('rg-help', { topic: 'col-bottle' })" aria-label="What Bottle Security means" title="What Bottle Security means">i</button>
                        </h3>
                        <p class="text-xs text-gray-500 mt-0.5">Customers' security for empty bottles, taken in sales settlements. It is the company's money: hand it over at month end with a <b>BS</b> line.</p>
                    </div>
                    @can('report-audit-ledger-register-create')
                        @if ($bottleSecuritySummary['pending'] > 0)
                            <button type="button" x-data
                                @click="$dispatch('rg-add-entry'); $nextTick(() => $dispatch('rg-bottle-prefill', @js(['amount' => $bottleSecuritySummary['pending'], 'date' => $bottleSecuritySummary['suggested_date'], 'document' => $bottleSecuritySummary['suggested_document']])))"
                                class="rg-pill inline-flex items-center px-3 py-1.5 text-white text-sm rounded-md bg-sky-600 hover:bg-sky-700" data-testid="ledger-bottle-prefill">
                                Hand over {{ number_format($bottleSecuritySummary['pending'], 2) }} (BS entry)
                            </button>
                        @endif
                    @endcan
                </div>
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mt-3 text-sm">
                    <div><div class="text-xs text-gray-500">Bottles received (period)</div><div class="font-bold">{{ number_format($bottleSecuritySummary['received_bottles']) }}</div></div>
                    <div><div class="text-xs text-gray-500">Bottles refunded (period)</div><div class="font-bold">{{ number_format($bottleSecuritySummary['refunded_bottles']) }}</div></div>
                    <div><div class="text-xs text-gray-500">Net collected (period)</div><div class="font-bold text-sky-700">{{ number_format($bottleSecuritySummary['collected'], 2) }}</div></div>
                    <div><div class="text-xs text-gray-500">Still to hand over (as of {{ \Carbon\Carbon::parse($bottleSecuritySummary['pending_date'])->format('d-M-Y') }})</div>
                        <div class="font-bold {{ $bottleSecuritySummary['pending'] < 0 ? 'text-red-700' : 'text-sky-800' }}">{{ number_format($bottleSecuritySummary['pending'], 2) }}</div></div>
                </div>
            </div>
        @endif
    </div>

    @endif

    {{-- Main Report --}}
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 pb-16">

        {{-- Opening Balance Setting (only shows when suppliers without opening balance exist) --}}
        @can('report-audit-ledger-register-set-opening-balance')
            @if ($suppliersWithoutOpeningBalance->count() > 0)
                <div class="rg-card bg-white overflow-hidden p-4 shadow-xl sm:rounded-lg mb-4 no-print" x-data="{ showOpeningBalance: false, selectedSupplierId: '' }">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <h3 class="text-sm font-semibold text-gray-700">Opening balances</h3>
                            <button type="button" class="rg-info no-print" x-data @click.stop="$dispatch('rg-help', { topic: 'opening' })" aria-label="How opening balances work" title="How opening balances work">i</button>
                            <span class="text-xs bg-yellow-100 text-yellow-800 px-2 py-0.5 rounded-full font-medium">{{ $suppliersWithoutOpeningBalance->count() }} {{ str('supplier')->plural($suppliersWithoutOpeningBalance->count()) }} without one</span>
                        </div>
                        <button type="button" @click="showOpeningBalance = !showOpeningBalance"
                            class="rg-pill rg-pill-sm inline-flex items-center px-3 py-1 text-xs font-medium rounded-md transition-colors"
                            :class="showOpeningBalance ? 'bg-gray-200 text-gray-700 hover:bg-gray-300' : 'bg-indigo-600 text-white hover:bg-indigo-700'">
                            <span x-text="showOpeningBalance ? 'Cancel' : 'Set Opening Balance'"></span>
                        </button>
                    </div>
                    <div x-show="showOpeningBalance" x-cloak class="mt-4 border-t pt-4">
                        <form :action="'/reports/supplier-ledger-register/opening-balance/' + selectedSupplierId" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                                <div>
                                    <x-label for="ob_supplier_id" value="Supplier" />
                                    <select id="ob_supplier_id" x-model="selectedSupplierId"
                                        class="rg-select border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full text-sm">
                                        <option value="">Choose a supplier</option>
                                        @foreach ($suppliersWithoutOpeningBalance as $sup)
                                            <option value="{{ $sup->id }}">
                                                {{ $sup->supplier_name }}
                                                @if ($sup->short_name) ({{ $sup->short_name }}) @endif
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <x-label for="ledger_opening_balance" value="Opening Balance Amount" />
                                    <x-input id="ledger_opening_balance" name="ledger_opening_balance" type="number" step="0.01"
                                        class="mt-1 block w-full" :value="old('ledger_opening_balance', 0)" required />
                                </div>
                                <div>
                                    <x-label for="ledger_opening_balance_date" value="Balance Date" />
                                    <x-input id="ledger_opening_balance_date" name="ledger_opening_balance_date" type="date"
                                        class="mt-1 block w-full" :value="old('ledger_opening_balance_date')" />
                                </div>
                                <div>
                                    <button type="submit" :disabled="!selectedSupplierId"
                                        class="rg-pill rg-pill-green inline-flex items-center px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-md hover:bg-green-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                                        Save
                                    </button>
                                </div>
                            </div>
                            <p class="text-xs text-gray-500 mt-2">A positive amount means the supplier owes us; a negative amount means we owe the supplier. The balance is added as a draft line below. Post it to the general ledger from Actions.</p>
                        </form>
                    </div>
                </div>
            @endif
        @endcan

        @if ($selectedSupplier)
        <div class="rg-card bg-white overflow-hidden p-4 shadow-xl sm:rounded-lg mb-4 print:shadow-none print:pb-0">
            <div class="overflow-x-auto">
                {{-- Report Header (Excel-style) --}}
                <div class="mb-4">
                    <table class="rg-paper w-full border-collapse border border-black text-sm">
                        <tr>
                            <td class="border border-black px-3 py-1 font-extrabold" style="width: 35%;">LEDGER TO THE
                                COMPANY</td>
                            <td class="border border-black px-3 py-1 font-bold text-center" style="width: 15%;">
                                {{ \Carbon\Carbon::parse($dateFrom)->format('Y') }}</td>
                            <td class="border border-black px-3 py-1 font-bold text-center" style="width: 15%;">SAP CODE
                            </td>
                            <td class="border border-black px-3 py-1 font-bold text-center" style="width: 15%;">MONTH
                            </td>
                            <td class="border border-black px-3 py-1 text-center" style="width: 20%;" rowspan="2">
                                @if ($selectedSupplier)
                                    <div class="font-bold text-lg">{{ $selectedSupplier->short_name ?? $selectedSupplier->supplier_name }}</div>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td class="border border-black px-3 py-1 font-extrabold">
                                {{ $selectedSupplier?->supplier_name }}</td>
                            <td class="border border-black px-3 py-1 text-center">
                                {{ $entries->first()?->sap_code ?? '-' }}</td>
                            <td class="border border-black px-3 py-1 text-center">-</td>
                            <td class="border border-black px-3 py-1 text-center font-bold">
                                {{ \Carbon\Carbon::parse($dateFrom)->format('F') }}</td>
                        </tr>
                        <tr>
                            <td class="border border-black px-3 py-1"></td>
                            <td class="border border-black px-3 py-1 text-right font-mono font-bold">
                                {{ number_format($totals->total_online ?? 0, 2) }}</td>
                            <td class="border border-black px-3 py-1 text-right font-mono font-bold">
                                {{ number_format($totals->total_invoice ?? 0, 2) }}</td>
                            <td class="border border-black px-3 py-1 text-right font-mono font-bold">
                                {{ number_format($totals->total_expenses ?? 0, 2) }}</td>
                            <td class="border border-black px-3 py-1 text-right font-mono font-bold">
                                {{ number_format($totals->total_za ?? 0, 2) }}</td>
                        </tr>
                    </table>
                    <span class="print-only print-info text-xs text-center block mt-1">
                        Printed by: {{ auth()->user()->name }} | {{ now()->format('d-M-Y h:i A') }}
                    </span>
                </div>

                {{-- Data Table --}}
                <div x-data="ledgerRegister()">
                <table class="report-table rg-table">
                    <thead>
                        <tr>
                            <th style="width: 35px;">Sr#</th>
                            <th class="text-center" style="width: 90px;">Date</th>
                            <th style="width: 55px;">Type</th>
                            <th class="rg-text" style="width: 120px;">Document #</th>
                            <th style="width: 100px;">Online Amount<button type="button" class="rg-info no-print" x-data @click.stop="$dispatch('rg-help', { topic: 'col-online' })" aria-label="What Online Amount means" title="What Online Amount means">i</button></th>
                            <th style="width: 110px;">Opening Balance<button type="button" class="rg-info no-print" x-data @click.stop="$dispatch('rg-help', { topic: 'col-opening' })" aria-label="What Opening Balance means" title="What Opening Balance means">i</button></th>
                            <th style="width: 110px;">Invoice Amount<button type="button" class="rg-info no-print" x-data @click.stop="$dispatch('rg-help', { topic: 'col-invoice' })" aria-label="What Invoice Amount means" title="What Invoice Amount means">i</button></th>
                            <th style="width: 90px;">Expenses<button type="button" class="rg-info no-print" x-data @click.stop="$dispatch('rg-help', { topic: 'col-expenses' })" aria-label="What Expenses means" title="What Expenses means">i</button></th>
                            <th style="width: 90px;">ZA(0.5%)<button type="button" class="rg-info no-print" x-data @click.stop="$dispatch('rg-help', { topic: 'col-za' })" aria-label="What ZA(0.5%) means" title="What ZA(0.5%) means">i</button></th>
                            <th style="width: 90px;">Claim Adjust<button type="button" class="rg-info no-print" x-data @click.stop="$dispatch('rg-help', { topic: 'col-claim' })" aria-label="What Claim Adjust means" title="What Claim Adjust means">i</button></th>
                            @if ($showBottleSecurity)
                                <th style="width: 95px;">Bottle Security<button type="button" class="rg-info no-print" x-data @click.stop="$dispatch('rg-help', { topic: 'col-bottle' })" aria-label="What Bottle Security means" title="What Bottle Security means">i</button></th>
                            @endif
                            <th style="width: 110px;">Balance<button type="button" class="rg-info no-print" x-data @click.stop="$dispatch('rg-help', { topic: 'col-balance' })" aria-label="What Balance means" title="What Balance means">i</button></th>
                            <th style="width: 70px;" class="no-print">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Opening Balance Row --}}
                        @if ($openingBalance != 0)
                            <tr class="bg-yellow-50">
                                <td class="text-center" colspan="4">
                                    <strong>Opening Balance (Before {{ \Carbon\Carbon::parse($dateFrom)->format('d-M-Y') }})</strong>
                                </td>
                                <td class="amount-cell">-</td>
                                <td class="amount-cell">-</td>
                                <td class="amount-cell">-</td>
                                <td class="amount-cell">-</td>
                                <td class="amount-cell">-</td>
                                <td class="amount-cell">-</td>
                                @if ($showBottleSecurity)
                                    <td class="amount-cell">-</td>
                                @endif
                                <td class="amount-cell font-bold {{ $openingBalance >= 0 ? 'text-green-700' : 'text-red-700' }}">
                                    {{ number_format($openingBalance, 2) }}
                                </td>
                                <td class="no-print"></td>
                            </tr>
                        @endif

                        @forelse ($entries as $index => $entry)
                            <tr class="{{ $loop->even ? 'bg-gray-50' : '' }}">
                                <td class="text-center" style="vertical-align: middle;">
                                    {{ $entries->firstItem() + $index }}</td>
                                <td class="text-center" style="vertical-align: middle;">
                                    {{ $entry->transaction_date->format('d.m.Y') }}</td>
                                <td class="text-center" style="vertical-align: middle;">
                                    @if ($entry->document_type)
                                        <span class="doc-badge {{ $entry->document_type->badgeColor() }}">
                                            {{ $entry->document_type->value }}
                                        </span>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="rg-text font-mono text-xs" style="vertical-align: middle;">
                                    <span class="rg-clamp" title="{{ $entry->document_number }}">{{ $entry->document_number ?? '-' }}</span></td>
                                @php
                                    $entryOpeningBalance = (float) $entry->opening_balance;

                                    if ($entry->document_type === \App\Enums\DocumentType::Ob && $entryOpeningBalance === 0.0) {
                                        $entryOpeningBalance = (float) $entry->online_amount - (float) $entry->invoice_amount;
                                    }
                                @endphp
                                <td class="amount-cell {{ $entry->document_type !== \App\Enums\DocumentType::Ob && $entry->online_amount > 0 ? 'text-green-700' : '' }}"
                                    style="vertical-align: middle;">
                                    {{ $entry->document_type !== \App\Enums\DocumentType::Ob && $entry->online_amount > 0 ? number_format($entry->online_amount, 2) : '-' }}
                                </td>
                                <td class="amount-cell {{ $entryOpeningBalance > 0 ? 'text-green-700' : ($entryOpeningBalance < 0 ? 'text-red-700' : '') }}"
                                    style="vertical-align: middle;">
                                    {{ $entryOpeningBalance != 0 ? number_format($entryOpeningBalance, 2) : '-' }}
                                </td>
                                <td class="amount-cell {{ $entry->document_type !== \App\Enums\DocumentType::Ob && $entry->invoice_amount > 0 ? 'text-blue-700' : '' }}"
                                    style="vertical-align: middle;">
                                    {{ $entry->document_type !== \App\Enums\DocumentType::Ob && $entry->invoice_amount > 0 ? number_format($entry->invoice_amount, 2) : '-' }}
                                </td>
                                <td class="amount-cell" style="vertical-align: middle;">
                                    {{ $entry->document_type !== \App\Enums\DocumentType::Ob && $entry->expenses_amount > 0 ? number_format($entry->expenses_amount, 2) : '-' }}
                                </td>
                                <td class="amount-cell" style="vertical-align: middle;">
                                    {{ $entry->document_type !== \App\Enums\DocumentType::Ob && $entry->za_point_five_percent_amount > 0 ? number_format($entry->za_point_five_percent_amount, 2) : '-' }}
                                </td>
                                <td class="amount-cell" style="vertical-align: middle;">
                                    {{ $entry->document_type !== \App\Enums\DocumentType::Ob && $entry->claim_adjust_amount > 0 ? number_format($entry->claim_adjust_amount, 2) : '-' }}
                                </td>
                                @if ($showBottleSecurity)
                                    <td class="amount-cell text-sky-700" style="vertical-align: middle;">
                                        {{ $entry->bottle_security_amount > 0 ? number_format($entry->bottle_security_amount, 2) : '-' }}
                                    </td>
                                @endif
                                <td class="amount-cell font-bold {{ $entry->running_balance >= 0 ? 'text-green-700' : 'text-red-700' }}"
                                    style="vertical-align: middle;">
                                    {{ number_format($entry->running_balance, 2) }}
                                </td>
                                <td class="text-center no-print" style="vertical-align: middle;">
                                    @canany(['report-audit-ledger-register-post', 'report-audit-ledger-register-edit', 'report-audit-ledger-register-delete'])
                                        <div class="flex justify-center gap-1">
                                            @if ($entry->isPosted())
                                                <span class="inline-flex items-center px-1.5 py-1 text-xs text-green-700"
                                                    title="Posted on {{ $entry->posted_at->format('d.m.Y H:i') }}">
                                                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 24 24">
                                                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 14.5v-9l6 4.5-6 4.5z" />
                                                    </svg>
                                                </span>
                                            @else
                                                @can('report-audit-ledger-register-post')
                                                    <button type="button"
                                                        x-on:click="$dispatch('open-ledger-post-modal', { url: '{{ route('reports.supplier-ledger-register.post', $entry) }}', online: {{ $entry->document_type === \App\Enums\DocumentType::Ob ? 0 : (float) $entry->online_amount }}, onlineLabel: '{{ number_format((float) $entry->online_amount, 2) }}' })"
                                                        class="rg-icon rg-green inline-flex items-center px-1.5 py-1 bg-green-600 text-white text-xs rounded hover:bg-green-700"
                                                        title="Post to GL">
                                                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 24 24">
                                                            <path d="M8 5v14l11-7z" />
                                                        </svg>
                                                    </button>
                                                @endcan
                                                @can('report-audit-ledger-register-edit')
                                                    <button type="button"
                                                        @click="openEditModal({{ json_encode([
                                                            'id' => $entry->id,
                                                            'supplier_id' => $entry->supplier_id,
                                                            'transaction_date' => $entry->transaction_date->format('Y-m-d'),
                                                            'document_type' => $entry->document_type?->value,
                                                            'document_number' => $entry->document_number,
                                                            'sap_code' => $entry->sap_code,
                                                            'online_amount' => $entry->online_amount,
                                                            'invoice_amount' => $entry->invoice_amount,
                                                            'expenses_amount' => $entry->expenses_amount,
                                                            'za_point_five_percent_amount' => $entry->za_point_five_percent_amount,
                                                            'claim_adjust_amount' => $entry->claim_adjust_amount,
                                                            'bottle_security_amount' => $entry->bottle_security_amount,
                                                            'remarks' => $entry->remarks,
                                                        ]) }})"
                                                        class="rg-icon rg-blue inline-flex items-center px-1.5 py-1 bg-blue-600 text-white text-xs rounded hover:bg-blue-700"
                                                        title="Edit">
                                                        <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                            viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2"
                                                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                        </svg>
                                                    </button>
                                                @endcan
                                                @can('report-audit-ledger-register-delete')
                                                    <form
                                                        action="{{ route('reports.supplier-ledger-register.destroy', $entry) }}"
                                                        method="POST"
                                                        onsubmit="return confirm('Are you sure you want to delete this entry?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit"
                                                            class="rg-icon rg-red inline-flex items-center px-1.5 py-1 bg-red-600 text-white text-xs rounded hover:bg-red-700"
                                                            title="Delete">
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                                </svg>
                                                        </button>
                                                    </form>
                                                @endcan
                                            @endif
                                        </div>
                                    @endcanany
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $showBottleSecurity ? 13 : 12 }}" class="text-center py-4 text-gray-500">No ledger entries found for the
                                    selected filters.</td>
                            </tr>
                        @endforelse

                    </tbody>

                    {{-- Footer Totals --}}
                    @php
                        $pageOpeningBalanceTotal = $entries->sum(function ($entry) {
                            $openingBalance = (float) $entry->opening_balance;

                            if ($openingBalance !== 0.0) {
                                return $openingBalance;
                            }

                            if ($entry->document_type === \App\Enums\DocumentType::Ob) {
                                return (float) $entry->online_amount - (float) $entry->invoice_amount;
                            }

                            return 0;
                        });
                    @endphp
                    <tfoot class="bg-gray-100 font-extrabold">
                        <tr>
                            <td colspan="4" class="text-center px-2 py-1">
                                Page Total ({{ $entries->count() }} entries)
                            </td>
                            <td class="amount-cell px-2 py-1 text-green-700">
                                {{ number_format($entries->sum('online_amount'), 2) }}
                            </td>
                            <td class="amount-cell px-2 py-1 {{ $pageOpeningBalanceTotal >= 0 ? 'text-green-700' : 'text-red-700' }}">
                                {{ number_format($pageOpeningBalanceTotal, 2) }}
                            </td>
                            <td class="amount-cell px-2 py-1 text-blue-700">
                                {{ number_format($entries->sum('invoice_amount'), 2) }}
                            </td>
                            <td class="amount-cell px-2 py-1">
                                {{ number_format($entries->sum('expenses_amount'), 2) }}
                            </td>
                            <td class="amount-cell px-2 py-1">
                                {{ number_format($entries->sum('za_point_five_percent_amount'), 2) }}
                            </td>
                            <td class="amount-cell px-2 py-1">
                                {{ number_format($entries->sum('claim_adjust_amount'), 2) }}
                            </td>
                            @if ($showBottleSecurity)
                                <td class="amount-cell px-2 py-1 text-sky-700">
                                    {{ number_format($entries->sum('bottle_security_amount'), 2) }}
                                </td>
                            @endif
                            <td class="amount-cell px-2 py-1">
                                {{ $entries->count() > 0 ? number_format($entries->last()->running_balance, 2) : '0.00' }}
                            </td>
                            <td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>

                {{-- Add Entry Toggle Button --}}
                @can('report-audit-ledger-register-create')
                    <div class="mt-3 no-print flex items-center gap-2">
                        <button type="button" x-data @click="$dispatch('rg-add-entry')"
                                class="rg-pill inline-flex items-center px-3 py-1.5 text-white text-sm rounded-md bg-indigo-600 hover:bg-indigo-700" aria-haspopup="dialog">
                                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v12m6-6H6" /></svg>
                                Add Entry
                            </button>
                        <button type="button" class="rg-info no-print" x-data @click.stop="$dispatch('rg-help', { topic: 'entry' })" aria-label="How entries are added and posted" title="How entries are added and posted">i</button>
                    </div>
                @endcan
                </div>

                {{-- Company Ledger Detail Summary --}}
                @if ($selectedSupplier)
                    <div class="mt-4 flex justify-end">
                        <div class="rg-summary border border-black rounded-lg overflow-hidden" style="min-width: 280px;">
                            <div class="rg-summary-head bg-gray-800 text-white text-center py-1.5 font-bold text-sm">
                                Ledger summary
                            </div>
                            <table class="w-full text-sm">
                                <tr class="border-b border-gray-300">
                                    <td class="px-3 py-1.5 font-semibold">Online payments</td>
                                    <td class="px-3 py-1.5 text-right font-mono font-bold text-green-700">
                                        {{ number_format($totals->total_online ?? 0, 2) }}</td>
                                </tr>
                                <tr class="border-b border-gray-300">
                                    <td class="px-3 py-1.5 font-semibold">Invoices</td>
                                    <td class="px-3 py-1.5 text-right font-mono font-bold text-blue-700">
                                        {{ number_format($totals->total_invoice ?? 0, 2) }}</td>
                                </tr>
                                <tr
                                    class="{{ $currentBalance >= 0 ? 'bg-green-50' : 'bg-red-50' }}">
                                    <td class="px-3 py-1.5 font-semibold">Balance</td>
                                    <td
                                        class="px-3 py-1.5 text-right font-mono font-extrabold {{ $currentBalance >= 0 ? 'text-green-700' : 'text-red-700' }}">
                                        {{ number_format($currentBalance, 2) }}</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- Document Type Legend --}}
                <div class="mt-4 no-print">
                    <div class="text-xs font-semibold text-gray-600 mb-1">Document types <span class="font-normal text-gray-400">· tap one to see what it means</span></div>
                    <div class="rg-legend flex flex-wrap gap-2">
                        @foreach ($documentTypes as $type)
                            <button type="button" class="doc-badge rg-type-btn {{ $type->badgeColor() }}" x-data
                                @click="$dispatch('rg-help', { topic: 'type-{{ $type->value }}' })" title="What {{ $type->value }} means">
                                <b>{{ $type->value }}</b> {{ $type->label() }}
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Pagination --}}
                @if ($entries->hasPages())
                    <div class="mt-4 no-print">
                        {{ $entries->links() }}
                    </div>
                @endif
            </div>
        </div>
        @else
            {{-- Nothing is chosen for the user: the ledger stays empty until a supplier is picked --}}
            <div class="no-print">
                <div class="rg-empty">
            <span class="rg-empty-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" /></svg>
            </span>
            <h2>Choose a supplier to open its ledger</h2>
            <p>Online payments, supplier invoices, expenses and claim adjustments are listed with a running balance for the selected supplier and period.</p>
            <button type="button" class="rg-pill bg-indigo-600 text-white" onclick="event.stopPropagation(); rgOpenFilters()">Choose supplier</button>
        </div>
            </div>
        @endif
    </div>


    @if ($selectedSupplier)
    @can('report-audit-ledger-register-create')
    {{-- Add entry: a wide sheet with every field on one line, so a long register never hides the form --}}
    <div x-data="{ open: @js($errors->any() && old('_form') === 'add') }" x-on:rg-add-entry.window="open = true; $nextTick(() => { window.rgSyncSelects && window.rgSyncSelects($el); $el.querySelector('input[type=date]')?.focus(); })"
        x-on:keydown.escape.window="open = false" class="no-print">
        <div x-show="open" x-cloak class="rg-scrim fixed inset-0 z-50" x-transition.opacity.duration.200ms @click="open = false"></div>
        <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-start sm:items-center justify-center p-4 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="rg-add-title"
            x-transition:enter="duration-300 [transition-timing-function:cubic-bezier(.23,1,.32,1)]" x-transition:enter-start="opacity-0 translate-y-3 scale-[.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="duration-150 ease-out" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
            <form action="{{ route('reports.supplier-ledger-register.store') }}" method="POST" class="rg-sheet rg-add-sheet relative w-full max-w-7xl bg-white" @click.outside="open = false">
                @csrf
                <input type="hidden" name="_form" value="add">
                <input type="hidden" name="supplier_id" value="{{ $selectedSupplier?->id }}">
                <div class="rg-sheet-head flex justify-between items-center">
                    <div>
                        <h3 class="text-lg font-bold" id="rg-add-title">Add ledger entry · {{ $selectedSupplier?->short_name ?? $selectedSupplier?->supplier_name }}</h3>
                        <p class="rg-add-sub">Save adds a draft line; post it from the register.</p>
                    </div>
                    <button type="button" @click="open = false" class="rg-close" aria-label="Close">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>
                @if ($errors->any() && old('_form') === 'add')
                    <div class="rg-flash rg-flash-err mx-6 mt-4" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <div class="rg-add-row rg-add-ledger" x-data="{ online: @js(old('online_amount', '')), invoice: @js(old('invoice_amount', '')), expenses: @js(old('expenses_amount', '')), za: @js(old('za_point_five_percent_amount', '')), claim: @js(old('claim_adjust_amount', '')), bottle: @js(old('bottle_security_amount', '')),
                        get net() { return (+this.online || 0) + (+this.za || 0) + (+this.claim || 0) - (+this.invoice || 0) - (+this.expenses || 0) - (+this.bottle || 0); } }"
                    x-on:rg-bottle-prefill.window="online = ''; invoice = ''; expenses = ''; za = ''; claim = ''; bottle = $event.detail.amount;
                        $root.closest('form').querySelector('#add_lr_date').value = $event.detail.date;
                        $root.closest('form').querySelector('#add_lr_doc').value = $event.detail.document;
                        const type = $root.closest('form').querySelector('#add_lr_type'); type.value = 'BS'; window.rgSyncSelects && window.rgSyncSelects($root.closest('form'));">
                    <div><label for="add_lr_date">Date</label>
                        <input id="add_lr_date" type="date" name="transaction_date" value="{{ old('transaction_date', now()->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}"
                            @if(!$supplierLedgerDateEditable) min="{{ now()->format('Y-m-d') }}" @endif required></div>
                    <div><label for="add_lr_type">Type</label>
                        <select id="add_lr_type" name="document_type" class="rg-select">
                            <option value="">None</option>
                            @foreach ($documentTypes as $type)
                                @continue($type->value === 'OB')
                                <option value="{{ $type->value }}" {{ old('document_type') === $type->value ? 'selected' : '' }}>{{ $type->value }} · {{ $type->label() }}</option>
                            @endforeach
                        </select></div>
                    <div><label for="add_lr_doc">Document #</label>
                        <input id="add_lr_doc" type="text" name="document_number" value="{{ old('document_number') }}" placeholder="e.g. 5610117227"></div>
                    <div><label for="add_lr_online">Online</label>
                        <input id="add_lr_online" type="number" name="online_amount" step="0.01" min="0" inputmode="decimal" value="{{ old('online_amount') }}" placeholder="0.00" class="rg-amount" x-model="online"></div>
                    <div><label for="add_lr_invoice">Invoice</label>
                        <input id="add_lr_invoice" type="number" name="invoice_amount" step="0.01" min="0" inputmode="decimal" value="{{ old('invoice_amount') }}" placeholder="0.00" class="rg-amount" x-model="invoice"></div>
                    <div><label for="add_lr_expenses">Expenses</label>
                        <input id="add_lr_expenses" type="number" name="expenses_amount" step="0.01" min="0" inputmode="decimal" value="{{ old('expenses_amount') }}" placeholder="0.00" class="rg-amount" x-model="expenses"></div>
                    <div><label for="add_lr_za">ZA (0.5%)</label>
                        <input id="add_lr_za" type="number" name="za_point_five_percent_amount" step="0.01" min="0" inputmode="decimal" value="{{ old('za_point_five_percent_amount') }}" placeholder="0.00" class="rg-amount" x-model="za"></div>
                    <div><label for="add_lr_claim">Claim adjust</label>
                        <input id="add_lr_claim" type="number" name="claim_adjust_amount" step="0.01" min="0" inputmode="decimal" value="{{ old('claim_adjust_amount') }}" placeholder="0.00" class="rg-amount" x-model="claim"></div>
                    @if ($showBottleSecurity)
                        <div><label for="add_lr_bottle">Bottle security</label>
                            <input id="add_lr_bottle" type="number" name="bottle_security_amount" step="0.01" min="0" inputmode="decimal" value="{{ old('bottle_security_amount') }}" placeholder="0.00" class="rg-amount" x-model="bottle"
                                title="Month-end: the empty bottle security collected this month, handed over to the company (type BS)"></div>
                    @endif
                    <div class="rg-add-effect" aria-live="polite">
                        <span>Effect on balance</span>
                        <b :class="net < 0 ? 'text-red-700' : 'text-green-700'"
                            x-text="(net >= 0 ? '+' : '') + net.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></b>
                        <small>Balance after: <span x-text="({{ (float) $currentBalance }} + net).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span></small>
                    </div>
                </div>
                <p class="rg-add-note">Online, ZA and claim adjust raise the balance; invoice and expenses lower it.@if ($showBottleSecurity) Bottle security (type BS, month end) lowers it too: the bottle cash collected in settlements is handed over to the company.@endif Opening balances are set from the Opening balances card. Post the line from the register after saving.</p>
                <div class="rg-add-foot">
                    <button type="button" @click="open = false" class="rg-pill rg-pill-grey">Cancel</button>
                    <button type="submit" class="rg-pill rg-pill-green">Save entry</button>
                </div>
            </form>
        </div>
    </div>
    @endcan
    @endif

    {{-- Edit Modal with Backdrop Blur --}}
    @can('report-audit-ledger-register-edit')
        <div x-data="editModal()" x-show="open" x-cloak
            class="fixed inset-0 z-50 overflow-y-auto no-print" style="display: none;"
            aria-labelledby="edit-modal-title" role="dialog" aria-modal="true">

            {{-- Backdrop with blur --}}
            <div x-show="open"
                x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="rg-scrim fixed inset-0 bg-gray-900/40 backdrop-blur-sm transition-all"
                @click="close()">
            </div>

            {{-- Modal Panel --}}
            <div class="fixed inset-0 z-10 flex items-center justify-center overflow-y-auto p-4">
                <div x-show="open"
                    x-transition:enter="duration-300 [transition-timing-function:cubic-bezier(.23,1,.32,1)]"
                    x-transition:enter-start="opacity-0 translate-y-3 scale-[.97]"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    class="rg-sheet relative transform overflow-hidden rounded-xl bg-white text-left shadow-2xl transition-all sm:w-full sm:max-w-2xl"
                    @click.outside="close()">

                    <div class="rg-sheet-head bg-gray-800 text-white px-6 py-3 rounded-t-xl flex justify-between items-center">
                        <h3 class="text-lg font-bold" id="edit-modal-title">Edit Ledger Entry</h3>
                        <button type="button" @click="close()" class="rg-close text-gray-300 hover:text-white" aria-label="Close">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <form :action="formAction" method="POST" class="p-6">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="supplier_id" :value="entry.supplier_id">

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <x-label value="Transaction Date" />
                                <input type="date" name="transaction_date" x-model="entry.transaction_date"
                                    max="{{ now()->format('Y-m-d') }}"
                                    @if(!$supplierLedgerDateEditable) min="{{ now()->format('Y-m-d') }}" @endif
                                    class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                                    required>
                            </div>
                            <div>
                                <x-label value="Document Type" />
                                <select name="document_type" x-model="entry.document_type"
                                    class="rg-select mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                                    <option value="">-</option>
                                    @foreach ($documentTypes as $type)
                                        <option value="{{ $type->value }}">{{ $type->value }} -
                                            {{ $type->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-label value="Document Number" />
                                <x-input type="text" name="document_number" x-model="entry.document_number"
                                    class="mt-1 block w-full" />
                            </div>
                            <div>
                                <x-label value="SAP Code" />
                                <x-input type="text" name="sap_code" x-model="entry.sap_code"
                                    class="mt-1 block w-full" />
                            </div>
                            <div>
                                <x-label value="Online Amount" />
                                <x-input type="number" name="online_amount" step="0.01" min="0"
                                    x-model="entry.online_amount" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <x-label value="Invoice Amount" />
                                <x-input type="number" name="invoice_amount" step="0.01" min="0"
                                    x-model="entry.invoice_amount" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <x-label value="Expenses" />
                                <x-input type="number" name="expenses_amount" step="0.01" min="0"
                                    x-model="entry.expenses_amount" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <x-label value="ZA (0.5%)" />
                                <x-input type="number" name="za_point_five_percent_amount" step="0.01" min="0"
                                    x-model="entry.za_point_five_percent_amount" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <x-label value="Claim Adjust" />
                                <x-input type="number" name="claim_adjust_amount" step="0.01" min="0"
                                    x-model="entry.claim_adjust_amount" class="mt-1 block w-full" />
                            </div>
                            @if ($showBottleSecurity)
                                <div>
                                    <x-label value="Bottle Security" />
                                    <x-input type="number" name="bottle_security_amount" step="0.01" min="0"
                                        x-model="entry.bottle_security_amount" class="mt-1 block w-full" />
                                </div>
                            @else
                                {{-- Keeps a saved amount when the column is hidden, so an edit never wipes it. --}}
                                <input type="hidden" name="bottle_security_amount" :value="entry.bottle_security_amount ?? 0">
                            @endif
                            <div class="col-span-2">
                                <x-label value="Remarks" />
                                <textarea name="remarks" x-model="entry.remarks" rows="2"
                                    class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                                    placeholder="Optional notes..."></textarea>
                            </div>
                        </div>

                        <div class="flex justify-end gap-3 mt-6">
                            <button type="button" @click="close()"
                                class="rg-pill rg-pill-grey px-4 py-2 bg-gray-200 text-gray-800 rounded-md hover:bg-gray-300 text-sm font-medium">
                                Cancel
                            </button>
                            <button type="submit"
                                class="rg-pill px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 text-sm font-medium">
                                Update Entry
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan


    @can('report-audit-ledger-register-post')
        <div class="rg-confirm">
        <x-alpine-confirmation-modal eventName="open-ledger-post-modal" title="Post to General Ledger"
            confirmButtonText="Post to GL" confirmButtonClass="bg-green-600 hover:bg-green-700" formId="ledger-post-form">
            <p class="text-sm text-gray-700">
                Post this entry to the general ledger? Each amount is booked against Creditors. Once posted, the entry can no longer be edited or deleted; a correction needs a reversing entry.
            </p>
            <template x-if="dynamicData.online > 0">
                <div class="mt-3">
                    <label for="ledger-post-bank" class="block text-sm font-medium text-gray-700">
                        Paid from bank account <span class="text-gray-500">(online amount <span x-text="dynamicData.onlineLabel"></span>)</span>
                    </label>
                    <select id="ledger-post-bank" name="bank_account_id" form="ledger-post-form" required
                        class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-green-500 focus:ring-green-500">
                        <option value="">Choose bank account</option>
                        @foreach ($payingBankAccounts as $bankAccount)
                            <option value="{{ $bankAccount->id }}">
                                {{ trim(($bankAccount->bank_name ? $bankAccount->bank_name.' - ' : '').$bankAccount->account_name) }}{{ $bankAccount->account_number ? ' ('.$bankAccount->account_number.')' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-gray-500">The payment is credited to this bank's GL account and recorded in the Bank Register for reconciliation.</p>
                </div>
            </template>
        </x-alpine-confirmation-modal>
        </div>
    @endcan

    @push('scripts')
        <script>
            function ledgerRegister() {
                return {
                    showAddRow: false,
                    openEditModal(data) {
                        window.dispatchEvent(new CustomEvent('open-edit-modal', {
                            detail: data
                        }));
                    }
                }
            }

            function editModal() {
                return {
                    open: false,
                    entry: {},
                    formAction: '',
                    init() {
                        window.addEventListener('open-edit-modal', (e) => {
                            this.entry = e.detail;
                            this.$nextTick(() => window.rgSyncSelects && window.rgSyncSelects(this.$el));
                            this.formAction = '{{ url("reports/supplier-ledger-register") }}/' + this.entry.id;
                            this.open = true;
                        });
                    },
                    close() {
                        this.open = false;
                        this.entry = {};
                    }
                }
            }
        </script>
    @endpush
</x-app-layout>
