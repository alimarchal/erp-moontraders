<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Creditors Ledger (Accounts Receivable)" :createRoute="null" createLabel=""
            :showSearch="true" :showRefresh="true" backRoute="reports.index" />
    </x-slot>

    @push('header')
        <style>
            .report-table {
                width: 100%;
                border-collapse: collapse;
                border: 1px solid black;
                font-size: 14px;
                line-height: 1.2;
            }

            .report-table th,
            .report-table td {
                border: 1px solid black;
                padding: 3px 4px;
                word-wrap: break-word;
            }

            .print-only {
                display: none;
            }

            @media print {
                @page {
                    margin: 15mm 10mm 20mm 10mm;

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
                    counter-reset: page 1;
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
                    font-size: 11px !important;
                    width: 100% !important;
                }

                .report-table th,
                .report-table td {
                    padding: 2px 3px !important;
                    color: #000 !important;
                }

                .text-green-700,
                .text-blue-700,
                .text-orange-700 {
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

    <x-filter-section :action="route('reports.creditors-ledger.index')" class="no-print">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <x-label for="filter_date_from" value="Date From" />
                <x-input id="filter_date_from" name="filter[date_from]" type="date" class="mt-1 block w-full"
                    :value="request('filter.date_from')" />
            </div>

            <div>
                <x-label for="filter_date_to" value="Date To" />
                <x-input id="filter_date_to" name="filter[date_to]" type="date" class="mt-1 block w-full"
                    :value="request('filter.date_to')" />
            </div>

            <div>
                <x-label for="filter_customer_id" value="Customer" />
                <select id="filter_customer_id" name="filter[customer_id]"
                    class="select2 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="">All Customers</option>
                    @foreach($customersList as $c)
                        <option value="{{ $c->id }}" {{ request('filter.customer_id')==(string)$c->id ? 'selected' : '' }}>
                            {{ $c->customer_name }} ({{ $c->customer_code }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label for="filter_customer_code" value="Customer Code" />
                <x-input id="filter_customer_code" name="filter[customer_code]" type="text" class="mt-1 block w-full"
                    :value="request('filter.customer_code')" placeholder="Customer code..." />
            </div>

            <div>
                <x-label for="filter_business_name" value="Business Name" />
                <x-input id="filter_business_name" name="filter[business_name]" type="text" class="mt-1 block w-full"
                    :value="request('filter.business_name')" placeholder="Business name..." />
            </div>

            <div>
                <x-label for="filter_phone" value="Phone" />
                <x-input id="filter_phone" name="filter[phone]" type="text" class="mt-1 block w-full"
                    :value="request('filter.phone')" placeholder="03XX-XXXXXXX" />
            </div>

            <div>
                <x-label for="filter_employee_id" value="Salesman" />
                <select id="filter_employee_id" name="filter[employee_id]"
                    class="select2 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="">All Salesmen</option>
                    @foreach($employees as $employee)
                        <option value="{{ $employee->id }}" {{ request('filter.employee_id')==(string)$employee->id ? 'selected' : '' }}>
                            {{ $employee->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label for="filter_supplier_id" value="Supplier" />
                <select id="filter_supplier_id" name="filter[supplier_id]"
                    class="select2 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    @if ($canViewAllSuppliers)
                        <option value="">All Suppliers</option>
                    @endif
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" {{ (string) $supplierIdFilter === (string) $supplier->id ? 'selected' : '' }}>
                            {{ $supplier->supplier_name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label for="filter_city" value="City" />
                <select id="filter_city" name="filter[city]"
                    class="select2 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="">All Cities</option>
                    @foreach($cities as $city)
                        <option value="{{ $city }}" {{ request('filter.city')===$city ? 'selected' : '' }}>
                            {{ $city }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label for="filter_sub_locality" value="Sub Locality" />
                <select id="filter_sub_locality" name="filter[sub_locality]"
                    class="select2 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full"
                    data-placeholder="Search locality...">
                    <option value="">All Localities</option>
                    @foreach($subLocalities as $locality)
                        <option value="{{ $locality }}" {{ request('filter.sub_locality')===$locality ? 'selected' : '' }}>
                            {{ $locality }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label for="filter_channel_type" value="Channel" />
                <select id="filter_channel_type" name="filter[channel_type]"
                    class="select2 border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="">All Channels</option>
                    @foreach($channelTypes as $type)
                        <option value="{{ $type }}" {{ request('filter.channel_type')===$type ? 'selected' : '' }}>
                            {{ $type }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label for="filter_customer_category" value="Category" />
                <select id="filter_customer_category" name="filter[customer_category]"
                    class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="">All Categories</option>
                    @foreach(['A', 'B', 'C', 'D'] as $cat)
                        <option value="{{ $cat }}" {{ request('filter.customer_category')===$cat ? 'selected' : '' }}>{{ $cat }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label for="filter_is_active" value="Status" />
                <select id="filter_is_active" name="filter[is_active]"
                    class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="">All Status</option>
                    <option value="1" {{ request('filter.is_active')==='1' ? 'selected' : '' }}>Active</option>
                    <option value="0" {{ request('filter.is_active')==='0' ? 'selected' : '' }}>Inactive</option>
                </select>
            </div>

            <div>
                <x-label for="filter_it_status" value="IT Status" />
                <select id="filter_it_status" name="filter[it_status]"
                    class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="">All</option>
                    <option value="1" {{ request('filter.it_status')==='1' ? 'selected' : '' }}>Filer</option>
                    <option value="0" {{ request('filter.it_status')==='0' ? 'selected' : '' }}>Non-Filer</option>
                </select>
            </div>

            <div>
                <x-label for="filter_has_balance" value="Outstanding" />
                <select id="filter_has_balance" name="filter[has_balance]"
                    class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="">All</option>
                    <option value="yes" {{ request('filter.has_balance')==='yes' ? 'selected' : '' }}>With Balance</option>
                    <option value="no" {{ request('filter.has_balance')==='no' ? 'selected' : '' }}>Zero / Settled</option>
                </select>
            </div>

            <div>
                <x-label for="filter_balance_min" value="Balance (Min)" />
                <x-input id="filter_balance_min" name="filter[balance_min]" type="number" step="0.01"
                    class="mt-1 block w-full" :value="request('filter.balance_min')" placeholder="0.00" />
            </div>

            <div>
                <x-label for="filter_balance_max" value="Balance (Max)" />
                <x-input id="filter_balance_max" name="filter[balance_max]" type="number" step="0.01"
                    class="mt-1 block w-full" :value="request('filter.balance_max')" placeholder="Any" />
            </div>

            <div>
                <x-label for="filter_credit_limit_min" value="Credit Limit (Min)" />
                <x-input id="filter_credit_limit_min" name="filter[credit_limit_min]" type="number" step="0.01"
                    class="mt-1 block w-full" :value="request('filter.credit_limit_min')" placeholder="0.00" />
            </div>

            <div>
                <x-label for="filter_credit_limit_max" value="Credit Limit (Max)" />
                <x-input id="filter_credit_limit_max" name="filter[credit_limit_max]" type="number" step="0.01"
                    class="mt-1 block w-full" :value="request('filter.credit_limit_max')" placeholder="Any" />
            </div>

            <div>
                <x-label for="sort" value="Sort By" />
                <select id="sort" name="sort"
                    class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="-balance" {{ request('sort', '-balance')==='-balance' ? 'selected' : '' }}>Closing Bal. (High to Low)</option>
                    <option value="balance" {{ request('sort')==='balance' ? 'selected' : '' }}>Closing Bal. (Low to High)</option>
                    <option value="customer_name" {{ request('sort')==='customer_name' ? 'selected' : '' }}>Name (A-Z)</option>
                    <option value="-customer_name" {{ request('sort')==='-customer_name' ? 'selected' : '' }}>Name (Z-A)</option>
                    <option value="-opening_balance" {{ request('sort')==='-opening_balance' ? 'selected' : '' }}>Opening Bal. (High)</option>
                    <option value="-credit_sales" {{ request('sort')==='-credit_sales' ? 'selected' : '' }}>Credit Sales (High)</option>
                    <option value="-recoveries" {{ request('sort')==='-recoveries' ? 'selected' : '' }}>Recoveries (High)</option>
                    <option value="-ledger_entries_count" {{ request('sort')==='-ledger_entries_count' ? 'selected' : '' }}>Transactions (Most)</option>
                </select>
            </div>

            <div>
                <x-label for="per_page" value="Records Per Page" />
                <select id="per_page" name="per_page"
                    class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm block mt-1 w-full">
                    <option value="10" {{ request('per_page')=='10' ? 'selected' : '' }}>10</option>
                    <option value="25" {{ request('per_page')=='25' ? 'selected' : '' }}>25</option>
                    <option value="50" {{ request('per_page', '50')=='50' ? 'selected' : '' }}>50</option>
                    <option value="100" {{ request('per_page')=='100' ? 'selected' : '' }}>100</option>
                    <option value="250" {{ request('per_page')=='250' ? 'selected' : '' }}>250</option>
                    <option value="all" {{ request('per_page')==='all' ? 'selected' : '' }}>All</option>
                </select>
            </div>
        </div>
    </x-filter-section>

    {{-- Summary Cards --}}
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mt-4 no-print">
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-6">
            <div class="bg-white rounded-lg shadow p-4 border-l-4 border-gray-500">
                <div class="text-sm text-gray-500">Opening Bal.</div>
                <div class="text-xl font-bold tabular-nums break-all text-gray-700">{{ number_format($totals->total_opening_balance ?? 0, 2) }}</div>
            </div>
            <div class="bg-white rounded-lg shadow p-4 border-l-4 border-blue-500">
                <div class="text-sm text-gray-500">Credit Sales</div>
                <div class="text-xl font-bold tabular-nums break-all text-blue-700">{{ number_format($totals->total_credit_sales ?? 0, 2) }}</div>
            </div>
            <div class="bg-white rounded-lg shadow p-4 border-l-4 border-green-500">
                <div class="text-sm text-gray-500">Recoveries</div>
                <div class="text-xl font-bold tabular-nums break-all text-green-700">{{ number_format($totals->total_recoveries ?? 0, 2) }}</div>
            </div>
            <div class="bg-white rounded-lg shadow p-4 border-l-4 border-amber-500" title="Balance moved between salesmen. Not a sale or a recovery, so the day's cash never includes it.">
                <div class="text-sm text-gray-500">Transferred (net)</div>
                <div class="text-xl font-bold tabular-nums break-all text-amber-700">{{ number_format($totals->total_transferred ?? 0, 2) }}</div>
            </div>
            <div class="bg-white rounded-lg shadow p-4 border-l-4 border-orange-500">
                <div class="text-sm text-gray-500">Closing Bal.</div>
                <div class="text-xl font-bold tabular-nums break-all text-orange-700">{{ number_format(($totals->total_debits ?? 0) - ($totals->total_credits ?? 0), 2) }}</div>
            </div>
            <div class="bg-white rounded-lg shadow p-4 border-l-4 border-purple-500">
                <div class="text-sm text-gray-500">Total Customers</div>
                <div class="text-xl font-bold tabular-nums break-all text-purple-700">{{ $customers->total() }}</div>
            </div>
        </div>
    </div>

    @php $reportFilter = array_filter(['supplier_id' => $supplierIdFilter, 'employee_id' => request('filter.employee_id')]); @endphp
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 mb-3 no-print flex flex-wrap gap-3 text-sm">
        <a href="{{ route('reports.creditors-ledger.aging-report', array_filter(['filter' => $reportFilter])) }}" class="text-blue-700 hover:underline">Aging report (30/60/90) →</a>
        <a href="{{ route('reports.creditors-ledger.aging-report', ['filter' => $reportFilter + ['bucket' => '60_plus']]) }}" class="text-blue-700 hover:underline">Credit older than 60 days →</a>
        <a href="{{ route('reports.creditors-ledger.salesman-creditors', array_filter(['filter' => array_filter(['supplier_id' => $supplierIdFilter])])) }}" class="text-blue-700 hover:underline">Salesman-wise creditors →</a>
    </div>

    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 pb-16">
        <div class="bg-white overflow-hidden p-4 shadow-xl sm:rounded-lg mb-4 print:shadow-none print:pb-0">
            <div class="overflow-x-auto">
                <p class="text-center font-extrabold mb-2">
                    Moon Traders<br>
                    Creditors Ledger (Accounts Receivable)<br>
                    @if($dateFrom && $dateTo)
                        For the period {{ \Carbon\Carbon::parse($dateFrom)->format('d-M-Y') }} to {{ \Carbon\Carbon::parse($dateTo)->format('d-M-Y') }}<br>
                    @elseif($dateFrom)
                        From {{ \Carbon\Carbon::parse($dateFrom)->format('d-M-Y') }}<br>
                    @elseif($dateTo)
                        Up to {{ \Carbon\Carbon::parse($dateTo)->format('d-M-Y') }}<br>
                    @endif
                    Total Customers: {{ number_format($customers->total()) }} |
                    Closing Bal.: {{ number_format(($totals->total_debits ?? 0) - ($totals->total_credits ?? 0), 2) }}
                    <br>
                    <span class="print-only print-info text-xs text-center">
                        Printed by: {{ auth()->user()->name }} | {{ now()->format('d-M-Y h:i A') }}
                    </span>
                </p>

                <table class="report-table">
                    <thead>
                        <tr class="bg-gray-50">
                            <th style="width: 40px;">Sr#</th>
                            <th style="width: 100px;">Code</th>
                            <th style="width: 170px;">Customer Name</th>
                            <th style="width: 80px;">City</th>
                            <th style="width: 95px;">Opening Bal.</th>
                            <th style="width: 95px;">Credit Sales</th>
                            <th style="width: 95px;">Recoveries</th>
                            <th style="width: 95px;" title="Balance moved between salesmen (in minus out). Not a sale or a recovery.">Transferred</th>
                            <th style="width: 95px;">Closing Bal.</th>
                            <th style="width: 50px;">Txns</th>
                            <th style="width: 60px;" class="no-print">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            // When a salesman is filtered, open only that salesman's account for the customer.
                            $ledgerUrl = fn ($customer) => route('reports.creditors-ledger.customer-ledger', array_filter([
                                'customer' => $customer->id,
                                'filter' => request('filter.employee_id') ? ['employee_id' => request('filter.employee_id')] : null,
                            ]));
                        @endphp
                        @forelse ($customers as $index => $customer)
                            @php
                                $closingBalance = ($customer->total_debits ?? 0) - ($customer->total_credits ?? 0);
                            @endphp
                            <tr>
                                <td class="text-center" style="vertical-align: middle;">{{ $customers->firstItem() + $index }}</td>
                                <td class="font-mono" style="vertical-align: middle;">{{ $customer->customer_code }}</td>
                                <td style="vertical-align: middle;">
                                    <a href="{{ $ledgerUrl($customer) }}" class="text-blue-700 hover:underline" target="_blank">{{ $customer->customer_name }}</a>
                                    @if($customer->business_name)
                                        <div class="text-xs text-gray-600">{{ $customer->business_name }}</div>
                                    @endif
                                </td>
                                <td style="vertical-align: middle;">{{ $customer->city ?? '-' }}</td>
                                <td class="text-right font-mono" style="vertical-align: middle;">
                                    {{ number_format($customer->opening_balance ?? 0, 2) }}
                                </td>
                                <td class="text-right font-mono" style="vertical-align: middle;">
                                    {{ number_format($customer->credit_sales ?? 0, 2) }}
                                </td>
                                <td class="text-right font-mono" style="vertical-align: middle;">
                                    {{ number_format($customer->recoveries ?? 0, 2) }}
                                </td>
                                <td class="text-right font-mono" style="vertical-align: middle;">
                                    {{ $customer->transferred_in || $customer->transferred_out ? number_format($customer->transferred, 2) : '-' }}
                                </td>
                                <td class="text-right font-mono font-bold" style="vertical-align: middle;">
                                    {{ number_format($closingBalance, 2) }}
                                </td>
                                <td class="text-center" style="vertical-align: middle;">
                                    {{ $customer->ledger_entries_count }}
                                </td>
                                <td class="text-center no-print" style="vertical-align: middle;">
                                    <div class="flex justify-center gap-1">
                                        <a href="{{ $ledgerUrl($customer) }}"
                                            class="inline-flex items-center px-2 py-1 bg-blue-600 text-white text-xs rounded hover:bg-blue-700"
                                            title="View Ledger" target="_blank">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                            </svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center py-4 text-gray-500">No creditors found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot class="bg-gray-100 font-extrabold">
                        <tr>
                            <td colspan="4" class="text-center px-2 py-1">Page Total ({{ $customers->count() }} customers)</td>
                            <td class="text-right font-mono px-2 py-1">
                                {{ number_format($customers->sum('opening_balance'), 2) }}
                            </td>
                            <td class="text-right font-mono px-2 py-1">
                                {{ number_format($customers->sum('credit_sales'), 2) }}
                            </td>
                            <td class="text-right font-mono px-2 py-1">
                                {{ number_format($customers->sum('recoveries'), 2) }}
                            </td>
                            <td class="text-right font-mono px-2 py-1">
                                {{ number_format($customers->sum('transferred'), 2) }}
                            </td>
                            <td class="text-right font-mono px-2 py-1">
                                {{ number_format($customers->sum('total_debits') - $customers->sum('total_credits'), 2) }}
                            </td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>

                @if ($customers->hasPages())
                    <div class="mt-4 no-print">
                        {{ $customers->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
