<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('settings.index') }}">Settings</a><span aria-hidden="true">›</span>
                    <a href="{{ route('customer-balance-transfers.index') }}">Balance Transfers</a><span aria-hidden="true">›</span><span>New</span>
                </nav>
                <h1 class="ak-title">Transfer a shop's balance</h1>
                <p class="ak-sub">Move part or all of what a shop owes from one salesman's account to another's. The same amount leaves one account and arrives in the other; the general ledger does not change.</p>
            </div>
            <div class="ak-head-actions">
                <a href="{{ route('customer-balance-transfers.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">‹</span> Transfers</a>
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('tickets.partials.style')
    @include('tickets.partials.apple')

    <div class="ak-page" style="padding-bottom:96px">
        @include('tickets.partials.flash')
        <x-validation-errors class="mb-4" />

        <form method="POST" action="{{ route('customer-balance-transfers.store') }}" x-data="{ submitting: false }" @submit="if (submitting) { $event.preventDefault(); } submitting = true" @pageshow.window="submitting = false">
            @csrf
            <section class="uf-card apl-fields" aria-labelledby="bt-head" style="margin-bottom:16px">
                <header class="uf-card-head"><div>
                    <h2 class="uf-card-title" id="bt-head"><span class="uf-step">1</span> Transfer</h2>
                    <p class="uf-card-sub">Pick the salesman first: the shop list shows only shops with a balance on their account.</p>
                </div></header>
                <div class="uf-body">
                    @include('customer-balance-transfers.partials.fields', [
                        'employees' => $employees,
                        'values' => old() ?: [],
                        'shopsUrl' => route('customer-balance-transfers.shops', ['employee' => '__E__']),
                        'balanceUrl' => route('customer-balance-transfers.balance'),
                    ])
                </div>
            </section>

            <section class="uf-card apl-fields" aria-labelledby="bt-confirm">
                <header class="uf-card-head"><div>
                    <h2 class="uf-card-title" id="bt-confirm"><span class="uf-step">2</span> Confirm</h2>
                    <p class="uf-card-sub">This takes effect at once, without a ticket. Enter your password to confirm.</p>
                </div></header>
                <div class="uf-body uf-field" style="max-width:360px">
                    <label class="tk-label" for="bt_password">Your password <span class="uf-req">*</span></label>
                    <input id="bt_password" name="password" type="password" required autocomplete="current-password">
                    @error('password')<p class="tk-field-error">{{ $message }}</p>@enderror
                </div>
            </section>

            <div class="uf-actions" style="margin-top:16px">
                <p><b>Balance transfer</b> &middot; one shop &middot; takes effect immediately and is kept in the transfer history</p>
                <div>
                    <a href="{{ route('customer-balance-transfers.index') }}" class="ak-btn ak-btn-outline">Cancel</a>
                    <button type="submit" class="ak-btn ak-btn-primary" :disabled="submitting">
                        <span class="tk-swap"><span :class="{ 'tk-swap-off': submitting }">Transfer balance</span><span class="tk-swap-off" :class="{ 'tk-swap-off': ! submitting }" aria-hidden="true" :aria-hidden="(! submitting).toString()">Moving…</span></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</x-app-layout>
