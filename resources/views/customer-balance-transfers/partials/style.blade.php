{{-- Styles of the balance transfer fields and the before → after preview (Settings form, ticket form and ticket page). --}}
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
