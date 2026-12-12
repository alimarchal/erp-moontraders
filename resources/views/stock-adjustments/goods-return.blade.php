{{-- Stock Adjustments › Goods taken back from shop: create or edit a draft goods return (same layout as New Stock Adjustment). --}}
@php
    $isEdit = $adjustment !== null;
    $values = old() ?: ($isEdit ? [
        'adjustment_date' => $adjustment->adjustment_date->toDateString(),
        'warehouse_id' => $adjustment->warehouse_id,
        'employee_id' => $adjustment->employee_id,
        'customer_id' => $adjustment->customer_id,
        'reason' => $adjustment->reason,
        'notes' => $adjustment->notes,
        'items' => $adjustment->items->map(fn ($item) => [
            'product_id' => (string) $item->product_id, 'stock_batch_id' => (string) $item->stock_batch_id,
            'quantity' => (float) $item->adjustment_quantity, 'rate' => (float) $item->sale_rate, 'batch_code' => $item->stockBatch->batch_code ?? '',
        ])->values()->all(),
    ] : []);
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$isEdit ? 'Edit goods return '.$adjustment->adjustment_number : 'Goods taken back from shop'" :createRoute="null" createLabel="" :showSearch="false" :showRefresh="false" backRoute="stock-adjustments.index" />
    </x-slot>

    @include('settings.partials.ui-style')
    <x-apple-skin />
    @include('tickets.partials.style')
    @include('goods-issues.partials.form-style')
    @include('stock-adjustments.partials.form-style')

    <div class="ak-page gf-page">
        <p class="gf-lede">When a shop does not pay and the goods are taken back. It is saved as a draft; when you post it the stock comes back into the warehouse at the batch cost, the shop's balance with the salesman goes down by the value, and Sales and Debtors are reduced.</p>
        <x-status-message class="mb-4 mt-4 shadow-md" />

        <form method="POST" action="{{ $isEdit ? route('stock-adjustments.goods-return.update', $adjustment) : route('stock-adjustments.goods-return.store') }}" x-data="{ submitting: false }" @submit="if (submitting) { $event.preventDefault(); return; } submitting = true" @pageshow.window="submitting = false">
            @csrf
            @if ($isEdit) @method('PUT') @endif

            <section class="uf-card gf-card" aria-labelledby="gr-title">
                <header class="uf-card-head"><div>
                    <h2 class="uf-card-title" id="gr-title"><span class="uf-step">1</span> Goods taken back</h2>
                    <p class="uf-card-sub">Pick the salesman first: their shops that owe something, and their company's products, appear. The rate starts at the batch's selling price.</p>
                </div></header>
                <div class="uf-body">
                    @include('stock-adjustments.partials.goods-return-fields', ['employees' => $employees, 'warehouses' => $warehouses, 'values' => $values])
                </div>
            </section>

            <div class="uf-actions gf-actions">
                <div class="gf-totals"><span>Nothing moves until you post</span></div>
                <div>
                    <a href="{{ $isEdit ? route('stock-adjustments.show', $adjustment) : route('stock-adjustments.index') }}" class="ak-btn ak-btn-outline">Cancel</a>
                    <button type="submit" class="ak-btn ak-btn-primary gf-submit" :disabled="submitting">
<span x-show="!submitting">{{ $isEdit ? 'Save changes' : 'Save draft' }}</span><span x-show="submitting" x-cloak>Please wait…</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</x-app-layout>
