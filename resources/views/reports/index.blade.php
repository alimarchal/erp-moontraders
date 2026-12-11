<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight inline-block">
            Reports
        </h2>
    </x-slot>

    <div class="py-6 bg-gray-100 min-h-full">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div x-data="{
                    query: '',
                    matches(el) {
                        const q = this.query.trim().toLowerCase();
                        return q === '' || q.split(/\s+/).every(word => el.dataset.search.includes(word));
                    },
                    visibleCount() {
                        return Array.from(this.$root.querySelectorAll('[data-settings-item]')).filter(el => this.matches(el)).length;
                    },
                    sectionVisible(section) {
                        return Array.from(section.querySelectorAll('[data-settings-item]')).some(el => this.matches(el));
                    },
                }"
                x-on:keydown.window="if (event.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target.tagName)) { event.preventDefault(); $refs.search.focus(); }">

                <style>
                    .reports-group > a:not([hidden]) ~ a:not([hidden]) { border-top: 1px solid #f3f4f6; }
                    [data-settings-item][hidden] { display: none !important; }
                </style>

                {{-- Search --}}
                <div class="mb-6 max-w-xl mx-auto">
                    <label for="reports-search" class="sr-only">Search reports</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                        </svg>
                        <input id="reports-search" x-ref="search" x-model="query" type="search" autocomplete="off"
                            placeholder="Search reports…  (press / to focus)"
                            x-on:keydown.escape="query = ''; $refs.search.blur()"
                            class="w-full rounded-xl border-0 bg-white py-2.5 pl-10 pr-4 text-sm text-gray-900 shadow-md ring-1 ring-gray-200 placeholder:text-gray-400 focus:ring-2 focus:ring-indigo-500" />
                    </div>
                    <p x-show="query.trim() !== ''" x-cloak class="mt-2 px-1 text-xs text-gray-500"
                        x-text="visibleCount() + ' result' + (visibleCount() === 1 ? '' : 's')"></p>
                </div>

                <div class="columns-1 md:columns-2 lg:columns-3 gap-6">
                @canany(['report-audit-product-price-change-log', 'report-sales-goods-issue', 'report-sales-vehicle'])
                    <section x-show="sectionVisible($el)" data-settings-section class="mb-6 break-inside-avoid">
                        <p class="px-4 mb-1 text-[11px] font-semibold uppercase tracking-widest text-gray-500">Distribution &amp; Fleet</p>
                        <div class="reports-group bg-white rounded-2xl overflow-hidden shadow-lg hover:shadow-[0_20px_60px_-10px_rgba(0,0,0,0.15)] hover:-translate-y-0.5 transition-all duration-200">
                            @can('report-sales-goods-issue')
                                <x-settings-row data-settings-item data-search="goods issue report outward dispatch and delivery records distribution and fleet dispatch, vehicles and price changes" x-bind:hidden="! matches($el)" href="{{ route('reports.goods-issue.index') }}" label="Goods Issue Report"
                                    description="Outward dispatch and delivery records" icon-bg="bg-blue-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M7.5 7.5h-.75A2.25 2.25 0 004.5 9.75v7.5a2.25 2.25 0 002.25 2.25h7.5a2.25 2.25 0 002.25-2.25v-7.5a2.25 2.25 0 00-2.25-2.25h-.75m-3-3l-3 3m0 0l3 3m-3-3h11.25" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-vehicle')
                                <x-settings-row data-settings-item data-search="vehicle report fleet details and assignments distribution and fleet dispatch, vehicles and price changes" x-bind:hidden="! matches($el)" href="{{ route('reports.vehicle.index') }}" label="Vehicle Report"
                                    description="Fleet details and assignments" icon-bg="bg-indigo-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.125-.504 1.125-1.125V13.5m-9-3.75h3.375c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125h-3.375m0 0H6.375c-.621 0-1.125-.504-1.125-1.125v-1.5c0-.621.504-1.125 1.125-1.125h3.375m0 0v-2.25" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-product-price-change-log')
                                <x-settings-row data-settings-item data-search="product price change log audit trail of all price changes and impacted batches distribution and fleet dispatch, vehicles and price changes" x-bind:hidden="! matches($el)" href="{{ route('reports.product-price-change-log.index') }}"
                                    label="Product Price Change Log"
                                    description="Audit trail of all price changes & impacted batches" icon-bg="bg-blue-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                        </div>
                    </section>
                @endcanany

                @canany(['report-financial-account-balances', 'report-financial-balance-sheet', 'report-financial-general-ledger', 'report-financial-income-statement', 'report-financial-trial-balance'])
                    <section x-show="sectionVisible($el)" data-settings-section class="mb-6 break-inside-avoid">
                        <p class="px-4 mb-1 text-[11px] font-semibold uppercase tracking-widest text-gray-500">Financial Statements</p>
                        <div class="reports-group bg-white rounded-2xl overflow-hidden shadow-lg hover:shadow-[0_20px_60px_-10px_rgba(0,0,0,0.15)] hover:-translate-y-0.5 transition-all duration-200">
                            @can('report-financial-general-ledger')
                                <x-settings-row data-settings-item data-search="general ledger complete record of all financial transactions financial statements ledger, trial balance and statements" x-bind:hidden="! matches($el)" href="{{ route('reports.general-ledger.index') }}" label="General Ledger"
                                    description="Complete record of all financial transactions" icon-bg="bg-indigo-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-financial-trial-balance')
                                <x-settings-row data-settings-item data-search="trial balance verification of debit and credit balances financial statements ledger, trial balance and statements" x-bind:hidden="! matches($el)" href="{{ route('reports.trial-balance.index') }}" label="Trial Balance"
                                    description="Verification of debit and credit balances" icon-bg="bg-green-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-financial-account-balances')
                                <x-settings-row data-settings-item data-search="account balances summary of all account positions financial statements ledger, trial balance and statements" x-bind:hidden="! matches($el)" href="{{ route('reports.account-balances.index') }}" label="Account Balances"
                                    description="Summary of all account positions" icon-bg="bg-purple-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-financial-balance-sheet')
                                <x-settings-row data-settings-item data-search="balance sheet assets, liabilities, and equity overview financial statements ledger, trial balance and statements" x-bind:hidden="! matches($el)" href="{{ route('reports.balance-sheet.index') }}" label="Balance Sheet"
                                    description="Assets, liabilities, and equity overview" icon-bg="bg-blue-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M3.75 3v11.25A2.25 2.25 0 006 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0118 16.5h-2.25m-7.5 0h7.5m-7.5 0l-1 3m8.5-3l1 3m0 0l.5 1.5m-.5-1.5h-9.5m0 0l-.5 1.5m.75-9l3-3 2.148 2.148A12.061 12.061 0 0116.5 7.605" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-financial-income-statement')
                                <x-settings-row data-settings-item data-search="income statement revenue, expenses, and net income overview financial statements ledger, trial balance and statements" x-bind:hidden="! matches($el)" href="{{ route('reports.income-statement.index') }}" label="Income Statement"
                                    description="Revenue, expenses, and net income overview" icon-bg="bg-emerald-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                        </div>
                    </section>
                @endcanany

                @canany(['report-audit-amr-dispose-register', 'report-bank-audit-log', 'report-bank-entries', 'report-bank-live-gap', 'report-bank-reconciliation-statement', 'report-bank-summary', 'report-bank-unlinked-scans', 'report-audit-cheque-register', 'report-audit-claim-register', 'report-audit-investment-summary', 'report-audit-daily-business-summary', 'report-audit-ledger-register', 'report-audit-supplier-ledger'])
                    <section x-show="sectionVisible($el)" data-settings-section class="mb-6 break-inside-avoid">
                        <p class="px-4 mb-1 text-[11px] font-semibold uppercase tracking-widest text-gray-500">Supplier &amp; Registers</p>
                        <div class="reports-group bg-white rounded-2xl overflow-hidden shadow-lg hover:shadow-[0_20px_60px_-10px_rgba(0,0,0,0.15)] hover:-translate-y-0.5 transition-all duration-200">
                            @can('report-audit-supplier-ledger')
                                <x-settings-row data-settings-item data-search="supplier ledger supplier-wise accounts receivable: opening, credit sales, recoveries and closing supplier and registers supplier ledgers, cheques, claims and investment" x-bind:hidden="! matches($el)" href="{{ route('reports.supplier-ledger.index') }}" label="Supplier Ledger"
                                    description="Supplier-wise accounts receivable: opening, credit sales, recoveries & closing"
                                    icon-bg="bg-teal-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M3.75 3v11.25A2.25 2.25 0 006 16.5h12M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0118 16.5h-12m12-13.5v13.5m-12 0v3.75m0 0h12m-12 0H6a2.25 2.25 0 00-2.25 2.25M18 20.25h.375a2.25 2.25 0 002.25-2.25V16.5" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-ledger-register')
                                <x-settings-row data-settings-item data-search="supplier ledger register supplier transaction ledger with running balance supplier and registers supplier ledgers, cheques, claims and investment" x-bind:hidden="! matches($el)" href="{{ route('reports.supplier-ledger-register.index') }}"
                                    label="Supplier Ledger Register"
                                    description="Supplier transaction ledger with running balance" icon-bg="bg-teal-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-cheque-register')
                                <x-settings-row data-settings-item data-search="cheque register cheque collection and clearing status tracking supplier and registers supplier ledgers, cheques, claims and investment" x-bind:hidden="! matches($el)" href="{{ route('reports.cheque-register.index') }}" label="Cheque Register"
                                    description="Cheque collection and clearing status tracking" icon-bg="bg-amber-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @canany(['report-bank-audit-log', 'report-bank-entries', 'report-bank-live-gap', 'report-bank-reconciliation-statement', 'report-bank-summary', 'report-bank-unlinked-scans'])
                                <x-settings-row data-settings-item data-search="bank register reports bank book entries summary reconciliation statement live gap unlinked scans audit log supplier and registers" x-bind:hidden="! matches($el)" href="{{ route('reports.bank.index') }}" label="Bank Register Reports"
                                    description="Bank entries, summary, reconciliation and gaps" icon-bg="bg-sky-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0012 9.75c-2.551 0-5.056.2-7.5.582V21M3 21h18M12 6.75h.008v.008H12V6.75z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcanany
                            @can('report-audit-claim-register')
                                <x-settings-row data-settings-item data-search="claim register supplier claims and recovery tracking supplier and registers supplier ledgers, cheques, claims and investment" x-bind:hidden="! matches($el)" href="{{ route('reports.claim-register.index') }}" label="Claim Register"
                                    description="Supplier claims and recovery tracking" icon-bg="bg-orange-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-amr-dispose-register')
                                <x-settings-row data-settings-item data-search="amr dispose register amr liquids and powders disposal tracking by supplier supplier and registers supplier ledgers, cheques, claims and investment" x-bind:hidden="! matches($el)" href="{{ route('reports.amr-dispose-register.index') }}"
                                    label="AMR Dispose Register"
                                    description="AMR liquids & powders disposal tracking by supplier" icon-bg="bg-rose-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-daily-business-summary')
                                <x-settings-row data-settings-item data-search="daily business summary management report sales cash credit discount scheme tts category salesman supplier and registers supplier ledgers, cheques, claims and investment" x-bind:hidden="! matches($el)" href="{{ route('reports.daily-business-summary.index') }}"
                                    label="Daily Business Summary" description="Sales, cash, credit, discounts and TTS for a day"
                                    icon-bg="bg-sky-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M3.75 3v11.25A2.25 2.25 0 006 16.5h12a2.25 2.25 0 002.25-2.25V3M3.75 3h16.5M3.75 3H2.25m18 0h1.5M8.25 21l3.75-4.5L15.75 21M9 9.75h6M9 12.75h3" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-investment-summary')
                                <x-settings-row data-settings-item data-search="investment summary daily investment position summary supplier and registers supplier ledgers, cheques, claims and investment" x-bind:hidden="! matches($el)" href="{{ route('reports.investment-summary.index') }}"
                                    label="Investment Summary" description="Daily investment position summary"
                                    icon-bg="bg-green-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                        </div>
                    </section>
                @endcanany

                @canany(['report-audit-company-target-summary', 'report-sales-daily-sales', 'report-sales-settlement', 'report-sales-commercial-domestic', 'report-sales-shop-list'])
                    <section x-show="sectionVisible($el)" data-settings-section class="mb-6 break-inside-avoid">
                        <p class="px-4 mb-1 text-[11px] font-semibold uppercase tracking-widest text-gray-500">Sales Analysis</p>
                        <div class="reports-group bg-white rounded-2xl overflow-hidden shadow-lg hover:shadow-[0_20px_60px_-10px_rgba(0,0,0,0.15)] hover:-translate-y-0.5 transition-all duration-200">
                            @can('report-sales-daily-sales')
                                <x-settings-row data-settings-item data-search="daily sales summary consolidated daily revenue overview sales analysis sales, settlements and targets" x-bind:hidden="! matches($el)" href="{{ route('reports.daily-sales.index') }}" label="Daily Sales Summary"
                                    description="Consolidated daily revenue overview" icon-bg="bg-green-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-daily-sales')
                                <x-settings-row data-settings-item data-search="sales by product revenue breakdown by product category sales analysis sales, settlements and targets" x-bind:hidden="! matches($el)" href="{{ route('reports.daily-sales.product-wise') }}" label="SKU Wise Sales Report"
                                    description="Revenue breakdown by product category" icon-bg="bg-emerald-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-daily-sales')
                                <x-settings-row data-settings-item data-search="sales by salesman individual salesman performance analysis sales analysis sales, settlements and targets" x-bind:hidden="! matches($el)" href="{{ route('reports.daily-sales.salesman-wise') }}"
                                    label="Sales by Salesman" description="Individual salesman performance analysis"
                                    icon-bg="bg-blue-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-commercial-domestic')
                                <x-settings-row data-settings-item data-search="commercial domestic sales two rates nestle 19l water market domestic rate premium sales analysis sales, settlements and targets" x-bind:hidden="! matches($el)" href="{{ route('reports.commercial-domestic-sales.index') }}"
                                    label="Commercial / Domestic Sales" description="Units and value sold at each rate, with the Domestic extra"
                                    icon-bg="bg-sky-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-settlement')
                                <x-settings-row data-settings-item data-search="sales settlement settlement and reconciliation records sales analysis sales, settlements and targets" x-bind:hidden="! matches($el)" href="{{ route('reports.sales-settlement.index') }}" label="Sales Settlement"
                                    description="Settlement and reconciliation records" icon-bg="bg-teal-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-shop-list')
                                <x-settings-row data-settings-item data-search="shop directory registered retail outlet listings sales analysis sales, settlements and targets" x-bind:hidden="! matches($el)" href="{{ route('reports.shop-list.index') }}" label="Shop Directory"
                                    description="Registered retail outlet listings" icon-bg="bg-sky-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349m-16.5 11.65V9.35m0 0a3.001 3.001 0 003.75-.615A2.993 2.993 0 009.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 002.25 1.016c.896 0 1.7-.393 2.25-1.016a3.001 3.001 0 003.75.614m-16.5 0a3.004 3.004 0 01-.621-4.72L4.318 3.44A1.5 1.5 0 015.378 3h13.243a1.5 1.5 0 011.06.44l1.19 1.189a3 3 0 01-.621 4.72m-13.5 8.65h3.75a.75.75 0 00.75-.75V13.5a.75.75 0 00-.75-.75H6.75a.75.75 0 00-.75.75v3.75c0 .415.336.75.75.75z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-company-target-summary')
                                <x-settings-row data-settings-item data-search="company target summary salesman target vs achieved sales, remaining per day sales analysis sales, settlements and targets" x-bind:hidden="! matches($el)" href="{{ route('reports.company-target-summary.index') }}"
                                    label="Company Target Summary" description="Salesman target vs achieved sales, remaining per day"
                                    icon-bg="bg-orange-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                        </div>
                    </section>
                @endcanany

                @canany(['report-audit-advance-tax', 'report-audit-advance-tax-customer-summary', 'report-audit-advance-tax-sales-register', 'report-audit-custom-settlement', 'report-audit-invoice-summary', 'report-sales-sku-rates'])
                    <section x-show="sectionVisible($el)" data-settings-section class="mb-6 break-inside-avoid">
                        <p class="px-4 mb-1 text-[11px] font-semibold uppercase tracking-widest text-gray-500">Supplier Reports</p>
                        <div class="reports-group bg-white rounded-2xl overflow-hidden shadow-lg hover:shadow-[0_20px_60px_-10px_rgba(0,0,0,0.15)] hover:-translate-y-0.5 transition-all duration-200">
                            @can('report-audit-invoice-summary')
                                <x-settings-row data-settings-item data-search="invoice summary supplier invoice summary with tax breakdown supplier reports invoices, pricing, custom settlement and advance tax" x-bind:hidden="! matches($el)" href="{{ route('reports.invoice-summary.index') }}" label="Invoice Summary"
                                    description="Supplier invoice summary with tax breakdown" icon-bg="bg-purple-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-custom-settlement')
                                <x-settings-row data-settings-item data-search="custom settlement custom settlement transactions supplier reports invoices, pricing, custom settlement and advance tax" x-bind:hidden="! matches($el)" href="{{ route('reports.custom-settlement.index') }}" label="Custom Settlement"
                                    description="Custom settlement transactions" icon-bg="bg-blue-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-sku-rates')
                                <x-settings-row data-settings-item data-search="sku and pricing product codes and pricing schedule supplier reports invoices, pricing, custom settlement and advance tax" x-bind:hidden="! matches($el)" href="{{ route('reports.sku-rates.index') }}" label="SKU & Pricing"
                                    description="Product codes and pricing schedule" icon-bg="bg-amber-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 010 3.75H5.625a1.875 1.875 0 010-3.75z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-advance-tax')
                                <x-settings-row data-settings-item data-search="advance tax report advance tax computation and records supplier reports invoices, pricing, custom settlement and advance tax" x-bind:hidden="! matches($el)" href="{{ route('reports.advance-tax.index') }}" label="Advance Tax Report"
                                    description="Advance tax computation and records" icon-bg="bg-red-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0012 4.5c-2.291 0-4.545.16-6.75.47m13.5 0c1.01.143 2.01.317 3 .52m-3-.52l2.62 10.726c.122.499-.106 1.028-.589 1.202a5.988 5.988 0 01-2.031.352 5.988 5.988 0 01-2.031-.352c-.483-.174-.711-.703-.589-1.202L18.75 4.971zm-16.5.52c.99-.203 1.99-.377 3-.52m0 0l2.62 10.726c.122.499-.106 1.028-.589 1.202a5.989 5.989 0 01-2.031.352 5.989 5.989 0 01-2.031-.352c-.483-.174-.711-.703-.589-1.202L5.25 4.971z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-advance-tax-sales-register')
                                <x-settings-row data-settings-item data-search="advance tax sales register daily advance tax register by supplier supplier reports invoices, pricing, custom settlement and advance tax" x-bind:hidden="! matches($el)" href="{{ route('reports.advance-tax-sales-register.index') }}"
                                    label="Advance Tax Sales Register" description="Daily advance tax register by supplier"
                                    icon-bg="bg-red-700">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0012 4.5c-2.291 0-4.545.16-6.75.47m13.5 0c1.01.143 2.01.317 3 .52m-3-.52l2.62 10.726c.122.499-.106 1.028-.589 1.202a5.988 5.988 0 01-2.031.352 5.988 5.988 0 01-2.031-.352c-.483-.174-.711-.703-.589-1.202L18.75 4.971zm-16.5.52c.99-.203 1.99-.377 3-.52m0 0l2.62 10.726c.122.499-.106 1.028-.589 1.202a5.989 5.989 0 01-2.031.352 5.989 5.989 0 01-2.031-.352c-.483-.174-.711-.703-.589-1.202L5.25 4.971z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-advance-tax-customer-summary')
                                <x-settings-row data-settings-item data-search="advance tax customer summary advance tax added up customer-wise by company supplier reports invoices, pricing, custom settlement and advance tax" x-bind:hidden="! matches($el)" href="{{ route('reports.advance-tax-customer-summary.index') }}"
                                    label="Advance Tax Customer Summary" description="Advance tax added up customer-wise by company"
                                    icon-bg="bg-red-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                        </div>
                    </section>
                @endcanany

                @canany(['report-audit-cash-detail', 'report-audit-cash-collection-distributor', 'report-audit-creditors-ledger', 'report-audit-customer-account-statement', 'report-audit-customer-balances', 'report-audit-opening-customer-balance', 'report-sales-credit-sales'])
                    <section x-show="sectionVisible($el)" data-settings-section class="mb-6 break-inside-avoid">
                        <p class="px-4 mb-1 text-[11px] font-semibold uppercase tracking-widest text-gray-500">Receivables &amp; Collections</p>
                        <div class="reports-group bg-white rounded-2xl overflow-hidden shadow-lg hover:shadow-[0_20px_60px_-10px_rgba(0,0,0,0.15)] hover:-translate-y-0.5 transition-all duration-200">
                            @can('report-audit-creditors-ledger')
                                <x-settings-row data-settings-item data-search="creditors ledger outstanding balances by creditor receivables and collections credit, collections and customer statements" x-bind:hidden="! matches($el)" href="{{ route('reports.creditors-ledger.index') }}" label="Creditors Ledger"
                                    description="Outstanding balances by creditor" icon-bg="bg-amber-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-creditors-ledger')
                                <x-settings-row data-settings-item data-search="credit aging report salesman-wise balances by 0-30, 31-60, 61-90 and 90+ days since last payment receivables and collections credit, collections and customer statements" x-bind:hidden="! matches($el)" href="{{ route('reports.creditors-ledger.aging-report') }}" label="Credit Aging Report"
                                    description="Salesman-wise balances by 0-30, 31-60, 61-90 and 90+ days since last payment" icon-bg="bg-red-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-creditors-ledger')
                                <x-settings-row data-settings-item data-search="salesman-wise creditors outstanding, recoveries and 60+ days credit per salesman receivables and collections credit, collections and customer statements" x-bind:hidden="! matches($el)" href="{{ route('reports.creditors-ledger.salesman-creditors') }}" label="Salesman-wise Creditors"
                                    description="Outstanding, recoveries and 60+ days credit per salesman" icon-bg="bg-orange-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-customer-account-statement')
                                <x-settings-row data-settings-item data-search="customer account statement customer accounts and transaction statements receivables and collections credit, collections and customer statements" x-bind:hidden="! matches($el)" href="{{ route('reports.customer-account-statement.index') }}"
                                    label="Customer Account Statement"
                                    description="Customer accounts and transaction statements" icon-bg="bg-sky-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-customer-balances')
                                <x-settings-row data-settings-item data-search="customer balances customers report receivable outstanding due owes advance last sale last recovery receivables and collections credit, collections and customer statements" x-bind:hidden="! matches($el)" href="{{ route('reports.customer-balances.index') }}"
                                    label="Customer Balances"
                                    description="What each customer owes, with the last sale and recovery" icon-bg="bg-rose-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.13a9.38 9.38 0 0 0 2.63.37 9.34 9.34 0 0 0 4.12-.95 4.13 4.13 0 0 0-7.53-2.49M15 19.13v-.01c0-1.11-.29-2.16-.79-3.07M15 19.13v.11A12.32 12.32 0 0 1 8.62 21c-2.33 0-4.51-.64-6.37-1.76v-.11a6.38 6.38 0 0 1 11.96-3.08M12 6.38a3.38 3.38 0 1 1-6.75 0 3.38 3.38 0 0 1 6.75 0Zm8.25 2.25a2.63 2.63 0 1 1-5.25 0 2.63 2.63 0 0 1 5.25 0Z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-credit-sales')
                                <x-settings-row data-settings-item data-search="salesman credit history credit sales history per salesman receivables and collections credit, collections and customer statements" x-bind:hidden="! matches($el)" href="{{ route('reports.credit-sales.salesman-history') }}"
                                    label="Salesman Credit History" description="Credit sales history per salesman"
                                    icon-bg="bg-cyan-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-cash-detail')
                                <x-settings-row data-settings-item data-search="cash collection detail daily cash collection breakdown receivables and collections credit, collections and customer statements" x-bind:hidden="! matches($el)" href="{{ route('reports.cash-detail.index') }}" label="Cash Collection Detail"
                                    description="Daily cash collection breakdown" icon-bg="bg-emerald-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-cash-collection-distributor')
                                <x-settings-row data-settings-item data-search="cash collection distributor distribution cheque clearing bank slips receivables and collections credit, collections and customer statements" x-bind:hidden="! matches($el)" href="{{ route('reports.cash-collection-distributor.index') }}" label="Cash Collection Distributor"
                                    description="Daily cash, cheque clearing and bank slips by distribution" icon-bg="bg-teal-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-opening-customer-balance')
                                <x-settings-row data-settings-item data-search="opening customer balance customer opening balances per salesman receivables and collections credit, collections and customer statements" x-bind:hidden="! matches($el)" href="{{ route('reports.opening-customer-balance.index') }}"
                                    label="Opening Customer Balance" description="Customer opening balances per salesman"
                                    icon-bg="bg-cyan-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                        </div>
                    </section>
                @endcanany

                @canany(['report-audit-sku-fmr-amr', 'report-audit-stock-availability', 'report-inventory-daily-stock-register', 'report-inventory-inventory-ledger', 'report-inventory-salesman-stock-register', 'report-inventory-van-stock-batch', 'report-inventory-van-stock-ledger', 'report-sales-daily-sales', 'report-sales-fmr-amr-comparison'])
                    <section x-show="sectionVisible($el)" data-settings-section class="mb-6 break-inside-avoid">
                        <p class="px-4 mb-1 text-[11px] font-semibold uppercase tracking-widest text-gray-500">Inventory &amp; Stock</p>
                        <div class="reports-group bg-white rounded-2xl overflow-hidden shadow-lg hover:shadow-[0_20px_60px_-10px_rgba(0,0,0,0.15)] hover:-translate-y-0.5 transition-all duration-200">
                            @can('report-inventory-daily-stock-register')
                                <x-settings-row data-settings-item data-search="daily stock register end-of-day stock position summary inventory and stock stock registers, van stock and ledgers" x-bind:hidden="! matches($el)" href="{{ route('reports.daily-stock-register.index') }}"
                                    label="Daily Stock Register" description="End-of-day stock position summary"
                                    icon-bg="bg-emerald-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-inventory-salesman-stock-register')
                                <x-settings-row data-settings-item data-search="salesman stock register stock allocated per salesman inventory and stock stock registers, van stock and ledgers" x-bind:hidden="! matches($el)" href="{{ route('reports.salesman-stock-register.index') }}"
                                    label="Salesman Stock Register" description="Stock allocated per salesman"
                                    icon-bg="bg-purple-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 00-10.026 0 1.106 1.106 0 00-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-inventory-van-stock-ledger')
                                <x-settings-row data-settings-item data-search="van stock ledger van stock transaction history inventory and stock stock registers, van stock and ledgers" x-bind:hidden="! matches($el)" href="{{ route('reports.van-stock-ledger.index') }}" label="Van Stock Ledger"
                                    description="Van stock transaction history" icon-bg="bg-teal-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.125-.504 1.125-1.125V13.5m-9-3.75h3.375c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125h-3.375m0 0H6.375c-.621 0-1.125-.504-1.125-1.125v-1.5c0-.621.504-1.125 1.125-1.125h3.375m0 0v-2.25" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-inventory-van-stock-batch')
                                <x-settings-row data-settings-item data-search="van stock by batch batch-level van inventory details inventory and stock stock registers, van stock and ledgers" x-bind:hidden="! matches($el)" href="{{ route('reports.van-stock-batch.index') }}" label="Van Stock by Batch"
                                    description="Batch-level van inventory details" icon-bg="bg-indigo-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-daily-sales')
                                <x-settings-row data-settings-item data-search="van stock status current van inventory levels inventory and stock stock registers, van stock and ledgers" x-bind:hidden="! matches($el)" href="{{ route('reports.daily-sales.van-stock') }}" label="Van Stock Status"
                                    description="Current van inventory levels" icon-bg="bg-orange-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.125-.504 1.125-1.125V13.5m-9-3.75h3.375c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125h-3.375m0 0H6.375c-.621 0-1.125-.504-1.125-1.125v-1.5c0-.621.504-1.125 1.125-1.125h3.375m0 0v-2.25" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-inventory-inventory-ledger')
                                <x-settings-row data-settings-item data-search="inventory ledger double-entry stock movement tracking inventory and stock stock registers, van stock and ledgers" x-bind:hidden="! matches($el)" href="{{ route('reports.inventory-ledger.index') }}" label="Inventory Ledger"
                                    description="Double-entry stock movement tracking" icon-bg="bg-violet-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 010 3.75H5.625a1.875 1.875 0 010-3.75z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-stock-availability')
                                <x-settings-row data-settings-item data-search="stock availability current and historical stock by supplier inventory and stock stock registers, van stock and ledgers" x-bind:hidden="! matches($el)" href="{{ route('reports.stock-availability.index') }}"
                                    label="Stock Availability" description="Current & historical stock by supplier"
                                    icon-bg="bg-indigo-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-fmr-amr-comparison')
                                <x-settings-row data-settings-item data-search="fmr vs amr comparison factory vs actual movement reconciliation inventory and stock stock registers, van stock and ledgers" x-bind:hidden="! matches($el)" href="{{ route('reports.fmr-amr-comparison.index') }}"
                                    label="FMR vs AMR Comparison" description="Factory vs actual movement reconciliation"
                                    icon-bg="bg-rose-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-sku-fmr-amr')
                                <x-settings-row data-settings-item data-search="sku-wise fmr vs amr product-level fmr and amr breakdown by sku inventory and stock stock registers, van stock and ledgers" x-bind:hidden="! matches($el)" href="{{ route('reports.sku-fmr-amr.index') }}" label="SKU-wise FMR vs AMR"
                                    description="Product-level FMR & AMR breakdown by SKU" icon-bg="bg-pink-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                        </div>
                    </section>
                @endcanany

                @canany(['report-audit-expense-detail', 'expense-voucher-list', 'expense-vendor-list', 'expense-category-manage', 'expense-vendor-payment-list', 'payroll-list', 'payroll-adjustment-manage', 'report-audit-percentage-expense', 'report-audit-profit-after-category', 'report-audit-revenue-detail', 'report-sales-roi', 'report-sales-scheme-discount', 'report-sales-scheme-received', 'report-sales-summary-roi', 'report-sales-tts-summary', 'report-sales-trade-offer-dashboard'])
                    <section x-show="sectionVisible($el)" data-settings-section class="mb-6 break-inside-avoid">
                        <p class="px-4 mb-1 text-[11px] font-semibold uppercase tracking-widest text-gray-500">Profitability &amp; Schemes</p>
                        <div class="reports-group bg-white rounded-2xl overflow-hidden shadow-lg hover:shadow-[0_20px_60px_-10px_rgba(0,0,0,0.15)] hover:-translate-y-0.5 transition-all duration-200">
                            @can('report-sales-roi')
                                <x-settings-row data-settings-item data-search="return on investment profitability and roi analysis profitability and schemes returns, expenses, revenue and schemes" x-bind:hidden="! matches($el)" href="{{ route('reports.roi.index') }}" label="Return on Investment"
                                    description="Profitability and ROI analysis" icon-bg="bg-indigo-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-summary-roi')
                                <x-settings-row data-settings-item data-search="summary roi report category-wise sale, expenses and financial summary profitability and schemes returns, expenses, revenue and schemes" x-bind:hidden="! matches($el)" href="{{ route('reports.summary-roi.index') }}" label="Summary ROI Report"
                                    description="Category-wise sale, expenses & financial summary" icon-bg="bg-violet-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-profit-after-category')
                                <x-settings-row data-settings-item data-search="profit after category track and manage supplier-wise profit deductions by category profitability and schemes returns, expenses, revenue and schemes" x-bind:hidden="! matches($el)" href="{{ route('reports.profit-after-category.index') }}" label="Profit After Category"
                                    description="Track & manage supplier-wise profit deductions by category" icon-bg="bg-cyan-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-revenue-detail')
                                <x-settings-row data-settings-item data-search="revenue detail track and manage supplier-wise revenue by category profitability and schemes returns, expenses, revenue and schemes" x-bind:hidden="! matches($el)" href="{{ route('reports.revenue-detail.index') }}" label="Revenue Detail"
                                    description="Track & manage supplier-wise revenue by category" icon-bg="bg-emerald-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-expense-detail')
                                <x-settings-row data-settings-item data-search="expense detail track and manage operational expenses by category profitability and schemes returns, expenses, revenue and schemes" x-bind:hidden="! matches($el)" href="{{ route('reports.expense-detail.index') }}" label="Expense Detail"
                                    description="Track & manage operational expenses by category" icon-bg="bg-red-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('expense-voucher-list')
                                <x-settings-row data-settings-item data-search="expense vouchers daily expenses maker checker approval thermal print profitability and schemes returns, expenses, revenue and schemes" x-bind:hidden="! matches($el)" href="{{ route('expense-vouchers.index') }}" label="Expense Vouchers"
                                    description="Daily expense vouchers with maker and checker" icon-bg="bg-rose-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('expense-category-manage')
                                <x-settings-row data-settings-item data-search="expense categories toner grocery rent" x-bind:hidden="! matches($el)" href="{{ route('expense-categories.index') }}" label="Expense Categories" description="What expense vouchers are for" icon-bg="bg-rose-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" /></svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('expense-vendor-list')
                                <x-settings-row data-settings-item data-search="shops vendors parties expense catalogue owed" x-bind:hidden="! matches($el)" href="{{ route('expense-vendors.index') }}" label="Shops" description="Shops and parties paid for daily expenses, with what is owed to each" icon-bg="bg-rose-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" /></svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('expense-vendor-payment-list')
                                <x-settings-row data-settings-item data-search="vendor payments month end credit expense shops pay" x-bind:hidden="! matches($el)" href="{{ route('expense-vendor-payments.index') }}" label="Vendor Payments" description="Month-end payments that clear the credit vouchers of shops" icon-bg="bg-rose-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" /></svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('payroll-adjustment-manage')
                                <x-settings-row data-settings-item data-search="incentives adjustments bonus commission incentive overtime payroll recurring employee extra pay" x-bind:hidden="! matches($el)" href="{{ route('payroll.index', ['tab' => 'adjustments']) }}" label="Incentives & Adjustments" description="Extra pay or cuts for chosen employees, one time or every month" icon-bg="bg-emerald-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" /></svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('payroll-list')
                                <x-settings-row data-settings-item data-search="payroll salary slips advance allowances deductions employees" x-bind:hidden="! matches($el)" href="{{ route('payroll.index') }}" label="Payroll" description="Monthly salaries, salary slips and advance recovery" icon-bg="bg-emerald-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" /></svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-audit-percentage-expense')
                                <x-settings-row data-settings-item data-search="percentage summary expense percentage and distribution profitability and schemes returns, expenses, revenue and schemes" x-bind:hidden="! matches($el)" href="{{ route('reports.percentage-expense.index') }}"
                                    label="Percentage Summary" description="Expense percentage and distribution"
                                    icon-bg="bg-violet-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M10.5 6a7.5 7.5 0 107.5 7.5h-7.5V6z" />
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M13.5 10.5H21A7.5 7.5 0 0013.5 3v7.5z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-scheme-discount')
                                <x-settings-row data-settings-item data-search="schemes and discounts promotional scheme and discount tracking profitability and schemes returns, expenses, revenue and schemes" x-bind:hidden="! matches($el)" href="{{ route('reports.scheme-discount.index') }}"
                                    label="Schemes & Discounts" description="Promotional scheme and discount tracking"
                                    icon-bg="bg-pink-500">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M9 14.25l6-6m4.5-3.493V21.75l-3.75-1.5-3.75 1.5-3.75-1.5-3.75 1.5V4.757c0-1.108.806-2.057 1.907-2.185a48.507 48.507 0 0111.186 0c1.1.128 1.907 1.077 1.907 2.185zM9.75 9h.008v.008H9.75V9zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm4.125 4.5h.008v.008h-.008V13.5zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-scheme-received')
                                <x-settings-row data-settings-item data-search="scheme received tts and promo received entries by supplier profitability and schemes returns, expenses, revenue and schemes" x-bind:hidden="! matches($el)" href="{{ route('reports.scheme-received.index') }}" label="Scheme Received"
                                    description="TTS & Promo received entries by supplier" icon-bg="bg-green-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M9 14.25l6-6m4.5-3.493V21.75l-3.75-1.5-3.75 1.5-3.75-1.5-3.75 1.5V4.757c0-1.108.806-2.057 1.907-2.185a48.507 48.507 0 0111.186 0c1.1.128 1.907 1.077 1.907 2.185zM9.75 9h.008v.008H9.75V9zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm4.125 4.5h.008v.008h-.008V13.5zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-tts-summary')
                                <x-settings-row data-settings-item data-search="tts summary date-wise received vs passed scheme snapshot profitability and schemes returns, expenses, revenue and schemes" x-bind:hidden="! matches($el)" href="{{ route('reports.tts-summary.index') }}" label="TTS Summary"
                                    description="Date-wise received vs passed scheme snapshot" icon-bg="bg-fuchsia-600">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M3.75 3v18h16.5M7.5 16.5h2.25V9H7.5v7.5zm6-3h2.25V6h-2.25v7.5z" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                            @can('report-sales-trade-offer-dashboard')
                                <x-settings-row data-settings-item data-search="daily sales trade offer dashboard to received passed promotion percentage balance company wise all companies tts profitability and schemes returns, expenses, revenue and schemes" x-bind:hidden="! matches($el)" href="{{ route('reports.sales-trade-offer.index') }}" label="Daily Sales & Trade Offer Dashboard"
                                    description="Company-wise sale, TO received vs passed, percentage and balance" icon-bg="bg-teal-700">
                                    <x-slot name="icon">
                                        <svg class="w-[18px] h-[18px] text-white" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M3.75 3v11.25A2.25 2.25 0 006 16.5h12a2.25 2.25 0 002.25-2.25V3M3.75 3h16.5M3.75 3H2.25m18 0h1.5M8.25 21l3.75-4.5L15.75 21M7.5 12l3-3 2.25 2.25L16.5 7.5" />
                                        </svg>
                                    </x-slot>
                                </x-settings-row>
                            @endcan
                        </div>
                    </section>
                @endcanany


                </div>

                <div x-show="query.trim() !== '' && visibleCount() === 0" x-cloak
                    class="py-16 text-center text-sm text-gray-500" data-settings-empty>
                    No reports match "<span x-text="query"></span>".
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
