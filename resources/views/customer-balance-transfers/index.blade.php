{{--
    Settings › Balance Transfers: every shop balance moved between salesmen, made here or by an approved
    "Shop Balance Transfer" ticket, newest first. Each row names both accounts, the amount, the reason and
    who made it; the two account rows it wrote carry the transfer (or ticket) number as their reference.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span><span>Balance Transfers</span>
                </nav>
                <h1 class="ak-title">Balance Transfers</h1>
                <p class="ak-sub">Shop balances moved from one salesman's account to another's. Raise a ticket for a transfer that needs approval.</p>
            </div>
            <div class="ak-head-actions">
                @can('ticket-create')
                    <a href="{{ route('tickets.create', ['type' => 'balance_transfer']) }}" class="ak-btn ak-btn-outline">Raise a ticket</a>
                @endcan
                @can('customer-balance-transfer-create')
                    <a href="{{ route('customer-balance-transfers.create') }}" class="ak-btn ak-btn-primary">New transfer</a>
                @endcan
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('tickets.partials.style')
    @include('tickets.partials.apple')

    <div class="ak-page">
        @include('tickets.partials.flash')

        <form method="GET" action="{{ route('customer-balance-transfers.index') }}" class="uf-card apl-fields bt-filter" style="margin-bottom:16px" aria-label="Filter transfers">
            <div class="uf-body bt-filter-row">
                <div>
                    <label class="tk-label" for="bt_search">Search</label>
                    <input id="bt_search" type="search" name="search" value="{{ request('search') }}" placeholder="Shop, code, transfer no. or reason">
                </div>
                <div>
                    <label class="tk-label" for="bt_employee">Salesman (from or to)</label>
                    <select id="bt_employee" name="employee_id" class="select2">
                        <option value="">All salesmen</option>
                        @foreach ($employees as $employee)
                            <option value="{{ $employee->id }}" @selected((string) request('employee_id') === (string) $employee->id)>{{ trim(($employee->employee_code ? $employee->employee_code.' — ' : '').$employee->name) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="bt-filter-actions">
                    <button type="submit" class="ak-btn ak-btn-primary">Apply</button>
                    @if (request()->hasAny(['search', 'employee_id']))
                        <a href="{{ route('customer-balance-transfers.index') }}" class="ak-btn ak-btn-outline">Clear</a>
                    @endif
                </div>
            </div>
        </form>

        <section class="ak-card" aria-label="Transfers">
            <div class="ak-dt-toolbar">
                <p><b>{{ number_format($transfers->total()) }}</b> {{ \Illuminate\Support\Str::plural('transfer', $transfers->total()) }} &middot; Rs {{ number_format($totalMoved, 2) }} moved in all</p>
            </div>
            @if ($transfers->isEmpty())
                <div class="bt-empty">
                    <p><b>No transfers yet.</b></p>
                    <p class="ak-muted">When a shop's balance moves from one salesman to another, it is listed here.</p>
                </div>
            @else
                <div class="ak-dt-scroll" tabindex="0" aria-label="Transfers table">
                    <table class="ak-dt tk-table bt-table">
                        <thead>
                            <tr>
                                <th scope="col">Transfer</th>
                                <th scope="col">Shop</th>
                                <th scope="col">From</th>
                                <th scope="col">To</th>
                                <th scope="col" class="ak-num">Amount</th>
                                <th scope="col">Reason</th>
                                <th scope="col">By</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($transfers as $transfer)
                                <tr>
                                    <td data-label="Transfer">
                                        <b class="bt-no">{{ $transfer->transfer_number }}</b>
                                        <div class="ak-muted">{{ $transfer->transfer_date?->format('d M Y') }}</div>
                                        @if ($transfer->ticket)
                                            <a class="ak-primary-link" href="{{ route('tickets.show', $transfer->ticket) }}">{{ $transfer->ticket->ticket_number }}</a>
                                        @else
                                            <span class="ak-pill">Direct</span>
                                        @endif
                                    </td>
                                    <td data-label="Shop">
                                        {{ $transfer->customer?->customer_name }}
                                        <div class="ak-muted">{{ $transfer->customer?->customer_code }}</div>
                                    </td>
                                    <td data-label="From">
                                        {{ $transfer->fromEmployee?->name }}
                                        <div class="ak-muted">had Rs {{ number_format((float) $transfer->from_balance_before, 2) }}</div>
                                    </td>
                                    <td data-label="To">{{ $transfer->toEmployee?->name }}</td>
                                    <td data-label="Amount" class="ak-num">
                                        <b>{{ number_format((float) $transfer->amount, 2) }}</b>
                                        @if ($transfer->is_full_balance)<div><span class="ak-pill">Full</span></div>@endif
                                    </td>
                                    <td data-label="Reason" class="bt-reason">{{ $transfer->reason }}</td>
                                    <td data-label="By">
                                        {{ $transfer->creator?->name }}
                                        <div class="ak-muted">{{ $transfer->created_at?->format('d M Y, h:i A') }}</div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="ak-dt-foot" style="padding:12px 16px">{{ $transfers->onEachSide(1)->links() }}</div>
            @endif
        </section>
    </div>

    <style>
        .bt-filter-row { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 2fr) auto; gap: 14px 16px; align-items: end; }
        .bt-filter-row input[type=search] { width: 100%; }
        .bt-filter-actions { display: flex; gap: 8px; }
        .bt-table td { vertical-align: top; }
        .bt-table .bt-no { font-variant-numeric: tabular-nums; white-space: nowrap; }
        .bt-table .bt-reason { max-width: 320px; white-space: normal; overflow-wrap: anywhere; }
        .bt-empty { padding: 40px 20px; text-align: center; }
        @media (max-width: 767px) { .bt-filter-row { grid-template-columns: 1fr; } }
    </style>
</x-app-layout>
