@php
    use App\Enums\TicketType;
    use Illuminate\Support\Str;

    $money = fn ($value) => $value === null ? '—' : number_format((float) $value, 2);
    $signed = fn ($value) => ($value >= 0 ? '+' : '').number_format((float) $value, 2);
    $statusTone = ['pending' => 'ak-status-amber', 'approved' => 'ak-status-green', 'rejected' => 'ak-status-red'];
    $heroTone = ['pending' => 'is-amber', 'approved' => 'is-green', 'rejected' => 'is-red'];
    $historyMeta = ['created' => ['Submitted', ''], 'updated' => ['Edited', 'is-grey'], 'approved' => ['Approved', 'is-green'], 'rejected' => ['Rejected', 'is-red']];
    $authUser = auth()->user();
    $applyPermission = $ticket->type->applyPermission();
    $missingApplyPermission = $ticket->isPending() && $authUser->can('ticket-approve') && $applyPermission && ! $authUser->can($applyPermission);
    $canReview = $ticket->isPending() && $authUser->can('ticket-approve') && ! $missingApplyPermission;
    $canEdit = $ticket->isPending() && $authUser->can('ticket-edit') && ($ticket->created_by === $authUser->id || $authUser->isTicketAdmin());
    $canDelete = $ticket->isPending() && $authUser->can('ticket-delete') && ($ticket->created_by === $authUser->id || $authUser->isTicketAdmin());
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('tickets.index') }}">Tickets</a><span aria-hidden="true">›</span><span>{{ $ticket->ticket_number }}</span>
                </nav>
                <div class="tk-hero">
                    <span class="tk-hero-icon {{ $heroTone[$ticket->status->value] ?? '' }}" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $ticket->type->iconPath() }}" /></svg>
                    </span>
                    <div style="min-width:0">
                        <h1 class="ak-title">{{ $ticket->title }}</h1>
                        <p class="tk-hero-meta">
                            <span class="ak-status {{ $statusTone[$ticket->status->value] }}"><i aria-hidden="true"></i>{{ $ticket->status->label() }}</span>
                            <b>{{ $ticket->ticket_number }}</b><span class="tk-dot" aria-hidden="true"></span>
                            <span>{{ $ticket->type->label() }}</span><span class="tk-dot" aria-hidden="true"></span>
                            <span>{{ $ticket->supplier->supplier_name ?? 'No company' }}</span>
                        </p>
                    </div>
                </div>
            </div>
            <div class="ak-head-actions">
                <a href="{{ route('tickets.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">‹</span> Tickets</a>
                <button type="button" class="ak-btn ak-btn-outline" onclick="window.print()">Print</button>
                @if ($canEdit)
                    <a href="{{ route('tickets.edit', $ticket) }}" class="ak-btn ak-btn-primary">Edit</a>
                @endif
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('tickets.partials.style')
    @include('tickets.partials.apple')

    <div class="ak-page tk-show" x-data="{ confirmDelete: false, deleting: false }">
        <div class="ak-print-head">
            <div class="ak-print-bank">{{ config('app.name') }}</div>
            <div class="ak-print-title">Ticket {{ $ticket->ticket_number }}</div>
            <table class="ak-print-meta">
                <tr><th>Type</th><td>{{ $ticket->type->label() }}</td><th>Status</th><td>{{ $ticket->status->label() }}</td></tr>
                <tr><th>Raised by</th><td>{{ $ticket->creator->name ?? '—' }} ({{ $ticket->created_at->format('d-M-Y H:i') }})</td><th>Printed</th><td>{{ now()->format('d-M-Y h:i A') }} by {{ $authUser->name }}</td></tr>
            </table>
        </div>

        @include('tickets.partials.flash')
        <x-validation-errors class="mb-4" />

        @if ($ticket->description)
            <div class="uf-note uf-note-info tk-desc-note">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 0 1 .865-.501 48.172 48.172 0 0 0 3.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z" /></svg>
                <div><small>Description</small><span style="white-space:pre-line">{{ $ticket->description }}</span></div>
            </div>
        @endif

        <div class="tk-grid">
            <div class="tk-stack">
                @foreach ($ticket->items as $item)
                    <section class="uf-card" aria-label="Requested change {{ $loop->iteration }}">
                        @if ($ticket->type === TicketType::NewSku)
                            @php $data = $item->payload; @endphp
                            <header class="uf-card-head">
                                <h2 class="uf-card-title"><span class="uf-step">{{ $loop->iteration }}</span> {{ $data['product_code'] ?? '' }} — {{ $data['product_name'] ?? '' }}</h2>
                                <span class="ak-pill">New SKU</span>
                            </header>
                            <div class="uf-body">
                                <dl class="tk-list tk-list-grid" style="display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); column-gap:24px">
                                    @foreach ([
                                        'Company' => $suppliers[$data['supplier_id'] ?? null] ?? null,
                                        'Category' => $categories[$data['category_id'] ?? null] ?? null,
                                        'Base UOM' => $uoms[$data['uom_id'] ?? null] ?? null,
                                        'Sales UOM' => $uoms[$data['sales_uom_id'] ?? null] ?? null,
                                        'Pack size' => $data['pack_size'] ?? null,
                                        'Brand' => $data['brand'] ?? null,
                                        'Barcode' => $data['barcode'] ?? null,
                                        'Pieces per carton' => $data['pieces_per_carton'] ?? null,
                                        'Pouches per piece' => $data['units_per_piece'] ?? null,
                                        'Valuation' => $data['valuation_method'] ?? null,
                                        'Selling price' => isset($data['unit_sell_price']) ? $money($data['unit_sell_price']) : null,
                                        'Cost price' => isset($data['cost_price']) ? $money($data['cost_price']) : null,
                                        'Expiry price' => isset($data['expiry_price']) ? $money($data['expiry_price']) : null,
                                        'Reorder level' => isset($data['reorder_level']) ? $money($data['reorder_level']) : null,
                                    ] as $term => $value)
                                        <div><dt>{{ $term }}</dt><dd>{{ $value ?: '—' }}</dd></div>
                                    @endforeach
                                </dl>
                            </div>
                        @elseif ($ticket->type === TicketType::StockAdjustment)
                            @php $data = $item->payload; $lines = collect($data['items'] ?? []); $products = \App\Models\Product::whereIn('id', $lines->pluck('product_id'))->pluck('product_name', 'id'); $batchCodes = \Illuminate\Support\Facades\DB::table('stock_batches')->whereIn('id', $lines->pluck('stock_batch_id'))->pluck('batch_code', 'id'); @endphp
                            <header class="uf-card-head">
                                <h2 class="uf-card-title"><span class="uf-step">{{ $loop->iteration }}</span> {{ Str::headline($data['adjustment_type'] ?? '') }} — {{ \Carbon\Carbon::parse($data['adjustment_date'])->format('d M Y') }}</h2>
                                @if (! empty($data['stock_adjustment_id']))
                                    @can('stock-adjustment-list')
                                        <a href="{{ route('stock-adjustments.show', $data['stock_adjustment_id']) }}" class="ak-btn ak-btn-outline ak-btn-sm">Open {{ $data['stock_adjustment_number'] }}</a>
                                    @else
                                        <span class="ak-pill">{{ $data['stock_adjustment_number'] }} posted</span>
                                    @endcan
                                @endif
                            </header>
                            <div class="uf-body" style="padding-bottom:6px">
                                <dl class="tk-list tk-list-grid" style="display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); column-gap:24px">
                                    <div><dt>Company</dt><dd>{{ $suppliers[$data['supplier_id']] ?? '—' }}</dd></div>
                                    <div><dt>Warehouse</dt><dd>{{ \App\Models\Warehouse::whereKey($data['warehouse_id'])->value('warehouse_name') ?? '—' }}</dd></div>
                                    <div><dt>Reason</dt><dd>{{ $data['reason'] }}</dd></div>
                                    @if (! empty($data['notes']))<div><dt>Notes</dt><dd>{{ $data['notes'] }}</dd></div>@endif
                                </dl>
                            </div>
                            <div class="ak-dt-scroll">
                                <table class="ak-dt" style="min-width:0">
                                    <thead><tr><th>Product</th><th>Batch</th><th class="ak-num">System</th><th class="ak-num">Counted</th><th class="ak-num">Difference</th><th class="ak-num">Selling cost</th><th class="ak-num">Unit cost</th><th class="ak-num">Value</th></tr></thead>
                                    <tbody>
                                        @foreach ($lines as $line)
                                            <tr>
                                                <td class="ak-strong" data-label="Product">{{ $products[$line['product_id']] ?? '—' }}</td>
                                                <td data-label="Batch">{{ $batchCodes[$line['stock_batch_id']] ?? '—' }}</td>
                                                <td data-label="System" class="ak-num ak-muted">{{ number_format((float) $line['system_quantity'], 3) }}</td>
                                                <td data-label="Counted" class="ak-num">{{ number_format((float) $line['actual_quantity'], 3) }}</td>
                                                <td data-label="Difference" class="ak-num {{ $line['adjustment_quantity'] > 0 ? 'tk-up' : ($line['adjustment_quantity'] < 0 ? 'tk-down' : 'tk-flat') }}">{{ $signed($line['adjustment_quantity']) }}</td>
                                                <td data-label="Selling cost" class="ak-num">{{ isset($line['selling_price']) && $line['selling_price'] !== '' && $line['selling_price'] !== null ? $money($line['selling_price']) : '—' }}@if (isset($line['selling_price']) && $line['selling_price'] !== '' && ($line['selling_scope'] ?? 'batch') === 'all') <small class="ak-muted">all batches</small>@endif</td>
                                                <td data-label="Unit cost" class="ak-num">{{ $money($line['unit_cost']) }}</td>
                                                @php $lineValue = $line['adjustment_value'] + ($line['revaluation_value'] ?? 0); @endphp
                                                <td data-label="Value" class="ak-num ak-strong {{ $lineValue < 0 ? 'tk-down' : 'tk-up' }}">{{ $signed($lineValue) }}@if (abs($line['adjustment_quantity']) < 0.0005 && ! empty($line['revaluation_value'])) <small class="ak-muted">cost only</small>@endif</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot><tr><td colspan="7" class="ak-strong">Total value</td><td class="ak-num ak-strong">{{ $signed($lines->sum('adjustment_value') + $lines->sum('revaluation_value')) }}</td></tr></tfoot>
                                </table>
                            </div>
                            @if ($ticket->isPending())
                                <div class="tk-warn">System quantities are re-read from live stock when the ticket is approved, so a count taken against old stock never posts a wrong difference.</div>
                            @endif
                        @elseif ($ticket->type === TicketType::GoodsReturn)
                            @php
                                $data = $item->payload;
                                $liveBalance = $ticket->isPending() ? app(\App\Services\CustomerBalanceTransferService::class)->balance((int) $data['customer_id'], (int) $data['employee_id']) : null;
                            @endphp
                            <header class="uf-card-head">
                                <h2 class="uf-card-title"><span class="uf-step">{{ $loop->iteration }}</span> {{ $data['customer_code'] ? $data['customer_code'].' — ' : '' }}{{ $data['customer_name'] ?? 'Shop' }}</h2>
                                @if (! empty($data['stock_adjustment_id']))
                                    @can('stock-adjustment-list')
                                        <a href="{{ route('stock-adjustments.show', $data['stock_adjustment_id']) }}" class="ak-btn ak-btn-outline ak-btn-sm">{{ $data['stock_adjustment_number'] }}</a>
                                    @else
                                        <span class="ak-pill">{{ $data['stock_adjustment_number'] }}</span>
                                    @endcan
                                @else
                                    <span class="ak-pill">Goods taken back</span>
                                @endif
                            </header>
                            <div class="uf-body">
                                <dl class="tk-list tk-list-grid" style="display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); column-gap:24px">
                                    <div><dt>Salesman</dt><dd>{{ $data['employee_name'] ?? '—' }}</dd></div>
                                    <div><dt>Goods go into</dt><dd>{{ $data['warehouse_name'] ?? '—' }}</dd></div>
                                    <div><dt>Date</dt><dd>{{ \Illuminate\Support\Carbon::parse($data['adjustment_date'])->format('d M Y') }}</dd></div>
                                    <div><dt>Shop owed when raised</dt><dd style="white-space:nowrap">Rs {{ number_format((float) ($data['balance_at_submit'] ?? 0), 2) }}</dd></div>
                                    @if ($liveBalance !== null)
                                        <div><dt>Shop owes now</dt><dd style="white-space:nowrap">Rs {{ number_format($liveBalance, 2) }}</dd></div>
                                    @endif
                                    <div style="grid-column:1/-1"><dt>Reason</dt><dd style="white-space:pre-line">{{ $data['reason'] ?? '' }}</dd></div>
                                </dl>
                            </div>
                            <div class="ak-dt-scroll">
                                <table class="ak-dt" style="min-width:0">
                                    <thead><tr><th>Product</th><th>Batch</th><th class="ak-num">Quantity</th><th class="ak-num">Rate</th><th class="ak-num">Value</th></tr></thead>
                                    <tbody>
                                        @foreach ($data['items'] ?? [] as $line)
                                            <tr>
                                                <td class="ak-strong" data-label="Product">{{ $line['product_name'] ?? 'Deleted product' }}@if (! empty($line['product_code']) && $line['product_code'] !== ($line['product_name'] ?? null)) <small class="ak-muted">{{ $line['product_code'] }}</small>@endif</td>
                                                <td data-label="Batch">{{ $line['batch_code'] ?? '—' }}</td>
                                                <td data-label="Quantity" class="ak-num">{{ rtrim(rtrim(number_format((float) $line['quantity'], 3), '0'), '.') }}</td>
                                                <td data-label="Rate" class="ak-num">{{ number_format((float) $line['rate'], 2) }}</td>
                                                <td data-label="Value" class="ak-num ak-strong">{{ number_format((float) $line['value'], 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot><tr><td colspan="4" class="ak-strong">Shop credited</td><td class="ak-num ak-strong">{{ number_format((float) ($data['sale_value'] ?? 0), 2) }}</td></tr></tfoot>
                                </table>
                            </div>
                            @if ($ticket->isPending())
                                @if ($liveBalance !== null && (float) $data['sale_value'] - $liveBalance > 0.005)
                                    <div class="tk-warn">The shop now owes only Rs {{ number_format($liveBalance, 2) }} on this account, less than the goods are worth. Approving will be refused.</div>
                                @else
                                    <div class="tk-warn is-info">Approving creates the goods return and posts it: stock comes back at the batch cost, Sales and Debtors go down by the value, and the shop's balance is checked again first.</div>
                                @endif
                            @endif
                        @elseif ($ticket->type === TicketType::BalanceTransfer)
                            @php
                                $data = $item->payload;
                                $liveBalance = $ticket->isPending() ? app(\App\Services\CustomerBalanceTransferService::class)->balance((int) $data['customer_id'], (int) $data['from_employee_id']) : null;
                                $askedAmount = ! empty($data['full']) ? null : (float) $data['amount'];
                            @endphp
                            @include('customer-balance-transfers.partials.style')
                            <header class="uf-card-head">
                                <h2 class="uf-card-title"><span class="uf-step">{{ $loop->iteration }}</span> {{ $data['customer_code'] ? $data['customer_code'].' — ' : '' }}{{ $data['customer_name'] ?? 'Shop' }}</h2>
                                @if (! empty($data['transfer_number']))
                                    @can('customer-balance-transfer-list')
                                        <a href="{{ route('customer-balance-transfers.index', ['search' => $data['transfer_number']]) }}" class="ak-btn ak-btn-outline ak-btn-sm">{{ $data['transfer_number'] }}</a>
                                    @else
                                        <span class="ak-pill">{{ $data['transfer_number'] }}</span>
                                    @endcan
                                @else
                                    <span class="ak-pill">{{ ! empty($data['full']) ? 'Full balance' : 'Part of the balance' }}</span>
                                @endif
                            </header>
                            <div class="uf-body">
                                <div class="bt-preview">
                                    <div class="bt-acc"><span class="bt-acc-name">From</span><span class="bt-acc-fig">{{ $data['from_employee_name'] ?? '—' }}</span></div>
                                    <div class="bt-arrow" aria-hidden="true"><span>{{ isset($data['moved_amount']) ? 'Rs '.number_format((float) $data['moved_amount'], 2) : ($askedAmount !== null ? 'Rs '.number_format($askedAmount, 2) : 'Full') }}</span>
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                                    </div>
                                    <div class="bt-acc"><span class="bt-acc-name">To</span><span class="bt-acc-fig">{{ $data['to_employee_name'] ?? '—' }}</span></div>
                                </div>
                                <dl class="tk-list tk-list-grid" style="display:grid; grid-template-columns:repeat(auto-fill,minmax(200px,1fr)); column-gap:24px; margin-top:12px">
                                    <div><dt>Amount asked</dt><dd>{{ $askedAmount === null ? 'Full balance' : number_format($askedAmount, 2) }}</dd></div>
                                    <div><dt>Balance when raised</dt><dd>{{ number_format((float) ($data['balance_at_submit'] ?? 0), 2) }}</dd></div>
                                    @if ($liveBalance !== null)
                                        <div><dt>Balance now</dt><dd>{{ number_format($liveBalance, 2) }}</dd></div>
                                    @endif
                                    @if (isset($data['moved_amount']))
                                        <div><dt>Moved</dt><dd class="ak-strong">{{ number_format((float) $data['moved_amount'], 2) }}</dd></div>
                                    @endif
                                    <div style="grid-column:1/-1"><dt>Reason</dt><dd style="white-space:pre-line">{{ $data['reason'] ?? '' }}</dd></div>
                                </dl>
                            </div>
                            @if ($ticket->isPending())
                                @if ($liveBalance !== null && $askedAmount !== null && $askedAmount - $liveBalance > 0.005)
                                    <div class="tk-warn">The shop now owes only Rs {{ number_format($liveBalance, 2) }} on this account, less than the amount asked. Approving will be refused.</div>
                                @else
                                    <div class="tk-warn is-info">The balance is checked again when the ticket is approved. A full transfer moves whatever the shop owes at that moment.</div>
                                @endif
                            @endif
                        @elseif ($ticket->type->isSimpleEntry())
                            @php
                                $data = $item->payload;
                                $createdLink = match ($ticket->type) {
                                    TicketType::LedgerEntry => auth()->user()->can('report-audit-ledger-register') ? route('reports.supplier-ledger-register.index', ['filter' => ['supplier_id' => $data['supplier_id'] ?? null, 'date_from' => $data['transaction_date'] ?? null, 'date_to' => $data['transaction_date'] ?? null]]) : null,
                                    TicketType::ClaimEntry => auth()->user()->can('claim-register-list') && ! empty($data['created_id']) ? route('claim-registers.show', $data['created_id']) : null,
                                    TicketType::NewCustomer => auth()->user()->can('customer-list') && ! empty($data['created_id']) ? route('customers.show', $data['created_id']) : null,
                                    default => null,
                                };
                            @endphp
                            <header class="uf-card-head">
                                <h2 class="uf-card-title"><span class="uf-step">{{ $loop->iteration }}</span> {{ $ticket->type->label() }}</h2>
                                @if ($createdLink && ! empty($data['created_id']))
                                    <a href="{{ $createdLink }}" class="ak-btn ak-btn-outline ak-btn-sm">Open the created record</a>
                                @elseif (! empty($data['created_id']))
                                    <span class="ak-pill">record #{{ $data['created_id'] }} created</span>
                                @endif
                            </header>
                            <div class="uf-body">
                                <dl class="tk-list tk-list-grid" style="display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); column-gap:24px">
                                    @foreach ($entryFields as $field)
                                        @php $raw = $data[$field['name']] ?? null; $shown = $field['type'] === 'select' ? ($field['options'][$raw] ?? $raw) : ($field['type'] === 'number' && $raw !== null && $raw !== '' ? number_format((float) $raw, 2) : $raw); @endphp
                                        @continue($raw === null || $raw === '')
                                        <div><dt>{{ $field['label'] }}</dt><dd>{{ $shown }}</dd></div>
                                    @endforeach
                                </dl>
                                @if ($ticket->type === TicketType::NewCustomer && $ticket->isPending() && auth()->user()->can('ticket-approve'))
                                    <form method="POST" action="{{ route('tickets.customer-code', $ticket) }}" class="tk-gen4 tk-code-form" style="margin-top:16px; align-items:end">
                                        @csrf
                                        <div class="tk-span2">
                                            <label class="tk-label" for="customer_code">Customer code {{ ! empty($data['code_generated']) ? '(made by the system)' : '' }} <span class="uf-req">*</span></label>
                                            <input id="customer_code" name="customer_code" type="text" value="{{ old('customer_code', $data['customer_code'] ?? '') }}" required maxlength="191" autocomplete="off" data-code-check="{{ route('tickets.customer-code.check') }}" data-except="{{ $ticket->uuid }}">
                                            @error('customer_code')<p class="tk-field-error">{{ $message }}</p>@enderror
                                        </div>
                                        <div><button type="submit" class="ak-btn ak-btn-outline" style="height:40px">Change code</button></div>
                                    </form>
                                @endif
                            </div>
                            @if ($ticket->type !== TicketType::NewCustomer)
                                <div class="tk-warn is-info">Approving only creates this entry. Posting it to the general ledger stays a separate step on its own screen.</div>
                            @endif
                        @elseif ($ticket->type === TicketType::ReactivateSku)
                            <header class="uf-card-head">
                                <h2 class="uf-card-title"><span class="uf-step">{{ $loop->iteration }}</span> {{ $item->product->product_code ?? '' }} — {{ $item->product->product_name ?? 'Deleted product' }}</h2>
                                <span>
                                    <span class="ak-status {{ $item->old_is_active ? 'ak-status-green' : 'ak-status-red' }}"><i aria-hidden="true"></i>{{ $item->old_is_active ? 'Active' : 'Inactive' }}</span>
                                    <span class="ak-muted">→</span>
                                    <span class="ak-status {{ $item->new_is_active ? 'ak-status-green' : 'ak-status-red' }}"><i aria-hidden="true"></i>{{ $item->new_is_active ? 'Active' : 'Inactive' }}</span>
                                </span>
                            </header>
                        @else
                            <header class="uf-card-head">
                                <h2 class="uf-card-title"><span class="uf-step">{{ $loop->iteration }}</span> {{ $item->product->product_code ?? '' }} — {{ $item->product->product_name ?? 'Deleted product' }}</h2>
                                @if ($ticket->status === \App\Enums\TicketStatus::Approved && $item->product_id)
                                    @can('report-audit-product-price-change-log')
                                        <a href="{{ route('reports.product-price-change-log.index', ['product_id' => $item->product_id]) }}" class="ak-btn ak-btn-outline ak-btn-sm">View in price change log</a>
                                    @endcan
                                @endif
                            </header>
                            <div class="ak-dt-scroll">
                                <table class="ak-dt">
                                    <thead><tr><th scope="col">Field</th><th scope="col" class="ak-num">Old</th><th scope="col" class="ak-num">New</th><th scope="col" class="ak-num">Difference</th></tr></thead>
                                    <tbody>
                                        @foreach ($item->priceChanges() as $change)
                                            <tr>
                                                <td class="ak-strong" data-label="Field">{{ $change['label'] }}</td>
                                                <td data-label="Old" class="ak-num ak-muted">{{ $money($change['old']) }}</td>
                                                <td data-label="New" class="ak-num ak-strong">{{ $money($change['new']) }}</td>
                                                <td data-label="Difference" class="ak-num {{ $change['difference'] > 0 ? 'tk-up' : ($change['difference'] < 0 ? 'tk-down' : 'tk-flat') }}">{{ $signed($change['difference']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @if ($ticket->isPending() && $item->product)
                                @php
                                    $stale = collect($item->priceChanges())->filter(fn ($c) => $c['old'] !== null && round((float) $item->product->{$c['field']}, 2) !== round($c['old'], 2));
                                @endphp
                                @if ($stale->isNotEmpty())
                                    <div class="tk-warn">
                                        <b>Heads up:</b> the product changed after this ticket was raised —
                                        @foreach ($stale as $c)
                                            {{ $c['label'] }} is now {{ $money($item->product->{$c['field']}) }} (ticket was written against {{ $money($c['old']) }}).
                                        @endforeach
                                        Approving will overwrite the current value with the new one.
                                    </div>
                                @endif
                            @endif
                            @if ($item->new_unit_sell_price !== null)
                                <div class="tk-foot-row">
                                    <span class="tk-foot-label">Selling price applies to</span>
                                    @if ($item->apply_to_all_batches)
                                        <span class="tk-chip">All batches with stock</span>
                                    @else
                                        @foreach ($item->batch_ids as $batchId)
                                            <span class="tk-chip">{{ $batchLabels[$batchId] ?? "Batch #$batchId" }}</span>
                                        @endforeach
                                    @endif
                                </div>
                            @endif
                        @endif
                        @if ($item->remarks)
                            <div class="tk-foot-row"><span class="tk-foot-label">Remarks</span>{{ $item->remarks }}</div>
                        @endif
                    </section>
                @endforeach
            </div>

            <div class="tk-stack">
                @if ($missingApplyPermission)
                    <div class="uf-note uf-note-warn">You can review tickets, but approving this type also needs the <b>{{ $applyPermission }}</b> permission. Ask a super admin to add it to your role.</div>
                @endif
                @if ($canReview)
                    @php
                        $isAdjustment = $ticket->type === TicketType::StockAdjustment;
                        $isTransfer = $ticket->type === TicketType::BalanceTransfer;
                        $isGoodsReturn = $ticket->type === TicketType::GoodsReturn;
                        $needsPassword = $ticket->type->requiresPassword();
                        $approveLabel = $isAdjustment || $isGoodsReturn ? 'Approve & post' : ($isTransfer ? 'Approve & transfer' : 'Approve');
                    @endphp
                    <section class="uf-card tk-review" aria-label="Review">
                        <header class="uf-card-head"><h2 class="uf-card-title">Review</h2></header>
                        <form method="POST" action="{{ route('tickets.approve', $ticket) }}" class="uf-body" x-data="{ modal: null, remarksMissing: false, submitting: false }" @submit="if (submitting) { $event.preventDefault(); return; } submitting = true" @pageshow.window="submitting = false">
                            @csrf
                            <p class="tk-hint">
                                @if ($isAdjustment)
                                    Approving creates the stock adjustment and <b>posts it</b> (stock, valuation and journal entry), exactly like posting it on the Stock Adjustments screen.
                                @elseif ($isGoodsReturn)
                                    Approving creates the goods return and <b>posts it</b> (stock, valuation, journal and the shop's account), exactly like posting it on the Stock Adjustments screen.
                                @elseif ($isTransfer)
                                    Approving <b>moves the balance</b> from one salesman's account to the other's, exactly like a transfer in Settings › Balance Transfers.
                                @else
                                    {{ $ticket->type->isSimpleEntry() ? 'Approving creates the record now, exactly like adding it on its own screen.' : 'Approving applies the change to live data immediately, exactly like editing the product.' }}
                                @endif
                            </p>
                            <textarea name="review_remarks" x-ref="remarks" rows="3" class="tk-textarea" placeholder="Remarks (required to reject)" @input="remarksMissing = false">{{ old('review_remarks') }}</textarea>
                            <p x-show="remarksMissing" x-cloak class="tk-field-error">Write the reason before rejecting.</p>
                            <div class="tk-review-actions">
                                <button type="button" class="ak-btn ak-btn-danger-outline"
                                    @click="if (! $refs.remarks.value.trim()) { remarksMissing = true; $refs.remarks.focus(); } else { modal = 'reject' }">Reject</button>
                                <button type="button" class="ak-btn ak-btn-success" @click="modal = 'approve'">{{ $approveLabel }}</button>
                            </div>

                            {{-- Confirmation modals (same look as the other screens) --}}
                            <div class="uf-modal" x-show="modal" x-cloak style="display:none" @keydown.escape.window="modal = null" role="dialog" aria-modal="true">
                                <div class="uf-modal-bg" x-show="modal" x-transition:enter="tk-fade-enter" x-transition:enter-start="tk-fade-from" x-transition:leave="tk-fade-leave" x-transition:leave-end="tk-fade-from" @click="modal = null"></div>
                                <div class="uf-modal-box" x-show="modal" x-transition:enter="tk-sheet-enter" x-transition:enter-start="tk-sheet-from" x-transition:leave="tk-sheet-leave" x-transition:leave-end="tk-sheet-from">
                                    <div class="uf-modal-body">
                                        <span class="uf-modal-icon" :class="modal === 'reject' ? 'ak-pill-red' : 'ak-pill'" aria-hidden="true">
                                            <svg x-show="modal === 'reject'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                                            <svg x-show="modal === 'approve'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                                        </span>
                                        <div style="width:100%">
                                            <h3 x-text="modal === 'reject' ? 'Reject {{ $ticket->ticket_number }}?' : '{{ $isAdjustment || $isGoodsReturn ? 'Approve and post' : ($isTransfer ? 'Approve and transfer' : 'Approve') }} {{ $ticket->ticket_number }}?'"></h3>
                                            <p x-show="modal === 'reject'">Nothing in the system changes. The requester sees your remarks.</p>
                                            <p x-show="modal === 'approve'">
                                                {{ $isAdjustment ? 'The stock adjustment is created and posted now. This moves stock and creates a journal entry.' : ($isGoodsReturn ? 'The goods return is created and posted now: the stock comes back, a journal entry is written and the shop\'s balance goes down.' : ($isTransfer ? 'The balance is moved now: one entry leaves the first salesman\'s account and the same amount is added to the second\'s.' : 'The change is applied to the system now and written to the price change log.')) }}
                                            </p>
                                            @if ($needsPassword)
                                                <div class="uf-field" style="margin-top:12px" x-show="modal === 'approve'">
                                                    <label for="tk-password">Confirm with your password</label>
                                                    <input id="tk-password" type="password" name="password" autocomplete="current-password" :required="modal === 'approve'" :disabled="modal !== 'approve'">
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="uf-modal-foot">
                                        <button type="button" class="ak-btn ak-btn-outline" @click="modal = null">Cancel</button>
                                        <button type="submit" x-show="modal === 'approve'" class="ak-btn ak-btn-success" :disabled="submitting">{{ $approveLabel }}</button>
                                        <button type="submit" x-show="modal === 'reject'" :disabled="submitting" formaction="{{ route('tickets.reject', $ticket) }}" class="ak-btn ak-btn-danger-outline">Reject ticket</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </section>
                @endif

                <section class="uf-card" aria-label="Details">
                    <header class="uf-card-head"><h2 class="uf-card-title">Details</h2></header>
                    <div class="uf-body">
                        <dl class="tk-list">
                            <div><dt>Status</dt><dd><span class="ak-status {{ $statusTone[$ticket->status->value] }}"><i aria-hidden="true"></i>{{ $ticket->status->label() }}</span></dd></div>
                            <div><dt>Raised by</dt><dd>{{ $ticket->creator->name ?? '—' }}<small>{{ $ticket->created_at->format('d M Y, h:i A') }}</small></dd></div>
                            @if ($ticket->reviewer)
                                <div><dt>{{ $ticket->status->label() }} by</dt><dd>{{ $ticket->reviewer->name }}<small>{{ $ticket->reviewed_at->format('d M Y, h:i A') }}</small></dd></div>
                            @endif
                            @if ($ticket->review_remarks)
                                <div><dt>Review remarks</dt><dd>{{ $ticket->review_remarks }}</dd></div>
                            @endif
                            <div><dt>Items</dt><dd>{{ $ticket->items->count() }}</dd></div>
                        </dl>
                        @if ($canDelete)
                            <div class="tk-danger-zone">
                                <button type="button" class="ak-btn ak-btn-danger-outline" @click="confirmDelete = true">Delete ticket</button>
                            </div>
                        @endif
                    </div>
                </section>

                <section class="uf-card" aria-label="Ticket history">
                    <header class="uf-card-head"><h2 class="uf-card-title">Ticket history</h2></header>
                    <div class="uf-body">
                        <ul class="tk-feed">
                            @foreach ($ticket->histories as $history)
                                @php [$text, $tone] = $historyMeta[$history->action] ?? [Str::headline($history->action), 'is-grey']; @endphp
                                <li>
                                    <i class="{{ $tone }}" aria-hidden="true"></i>
                                    <div>
                                        <b>{{ $text }}</b> <span class="ak-muted">by {{ $history->user->name ?? 'Unknown' }}</span>
                                        <small>{{ $history->created_at->format('d M Y, h:i A') }}@if ($history->from_status !== $history->to_status) &middot; {{ ucfirst((string) $history->from_status) }} → {{ ucfirst((string) $history->to_status) }}@endif</small>
                                        @if ($history->remarks)<blockquote>{{ $history->remarks }}</blockquote>@endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            </div>
        </div>

        @if ($canDelete)
            <div class="uf-modal" x-show="confirmDelete" x-cloak style="display:none" @keydown.escape.window="confirmDelete = false" role="dialog" aria-modal="true">
                <div class="uf-modal-bg" x-show="confirmDelete" x-transition:enter="tk-fade-enter" x-transition:enter-start="tk-fade-from" x-transition:leave="tk-fade-leave" x-transition:leave-end="tk-fade-from" @click="confirmDelete = false"></div>
                <div class="uf-modal-box" x-show="confirmDelete" x-transition:enter="tk-sheet-enter" x-transition:enter-start="tk-sheet-from" x-transition:leave="tk-sheet-leave" x-transition:leave-end="tk-sheet-from">
                    <div class="uf-modal-body">
                        <span class="uf-modal-icon ak-pill-red" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.35 9m-4.78 0L9.26 9m9.97-3.21c.34.05.68.11 1.02.17m-1.02-.17L18.16 19.67A2.25 2.25 0 0 1 15.92 21.75H8.08a2.25 2.25 0 0 1-2.24-2.08L4.77 5.79m14.46 0a48.1 48.1 0 0 0-3.48-.4m-12 .57c.34-.06.68-.12 1.02-.17m0 0a48.1 48.1 0 0 1 3.48-.4m7.5 0v-.92c0-1.18-.91-2.16-2.09-2.2a51.96 51.96 0 0 0-3.32 0c-1.18.04-2.09 1.02-2.09 2.2v.92m7.5 0a48.67 48.67 0 0 0-7.5 0" /></svg></span>
                        <div><h3>Delete ticket {{ $ticket->ticket_number }}?</h3>
                            <p>The ticket and its history are removed. Nothing in the system was changed by it.</p></div>
                    </div>
                    <form method="POST" action="{{ route('tickets.destroy', $ticket) }}" class="uf-modal-foot" @submit="if (deleting) { $event.preventDefault(); return; } deleting = true">
                        @csrf
                        @method('DELETE')
                        <button type="button" class="ak-btn ak-btn-outline" @click="confirmDelete = false">Cancel</button>
                        <button type="submit" class="ak-btn ak-btn-danger-outline" :disabled="deleting">Delete ticket</button>
                    </form>
                </div>
            </div>
        @endif
    </div>
@push('scripts')
    @include('tickets.partials.code-check')
@endpush
</x-app-layout>
