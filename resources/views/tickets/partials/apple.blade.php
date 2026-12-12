{{--
    Apple look for every ticket screen (list, ticket page, create, edit and their dialogs), layered on the shared
    Apple skin (x-apple-skin). Grey canvas, white inset-grouped cards, filled fields with a blue focus ring, quiet
    12px labels instead of shouting capitals, pill buttons that answer on press, a frosted sticky action bar and
    alert-style dialogs over a blurred, dimmed backdrop. Screen only: print keeps the black-and-white rules.
    Include after settings.partials.ui-style and tickets.partials.style.
--}}
<x-apple-skin />
<x-apple-fields-style />
@once
<style>
    @media screen {
        /* ---------- Page header (ticket page, create, edit) ---------- */
        html.apl-on .ak-head { gap: 14px 20px; }
        html.apl-on .ak-head-actions .ak-btn { height: 36px; }
        html.apl-on .tk-hero { display: flex; align-items: center; gap: 14px; margin-top: 8px; min-width: 0; }
        html.apl-on .tk-hero-icon { flex: none; display: grid; place-items: center; width: 52px; height: 52px; border-radius: 14px;
            background: linear-gradient(180deg, #2b8cff, #0063d1); color: #fff; box-shadow: 0 1px 1px rgba(0,0,0,.06), 0 6px 16px -4px rgba(0,113,227,.45); }
        html.apl-on .tk-hero-icon svg { width: 26px; height: 26px; }
        html.apl-on .tk-hero-icon.is-green { background: linear-gradient(180deg, #4cd964, #28a745); box-shadow: 0 1px 1px rgba(0,0,0,.06), 0 6px 16px -4px rgba(40,167,69,.45); }
        html.apl-on .tk-hero-icon.is-red { background: linear-gradient(180deg, #ff6259, #e0241b); box-shadow: 0 1px 1px rgba(0,0,0,.06), 0 6px 16px -4px rgba(224,36,27,.45); }
        html.apl-on .tk-hero-icon.is-amber { background: linear-gradient(180deg, #ffb340, #ff9500); box-shadow: 0 1px 1px rgba(0,0,0,.06), 0 6px 16px -4px rgba(255,149,0,.45); }
        html.apl-on .tk-hero .ak-title { margin: 0; overflow-wrap: anywhere; }
        html.apl-on .tk-hero-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 8px; margin-top: 6px; font-size: 14px; color: var(--apl-label-2); }
        html.apl-on .tk-hero-meta .tk-dot { width: 3px; height: 3px; border-radius: 50%; background: var(--apl-label-3); }
        html.apl-on .tk-hero-meta b { font-weight: 600; color: var(--apl-label); font-variant-numeric: tabular-nums; }

        /* ---------- Cards: white, borderless, the head is part of the card (no grey band) ---------- */
        html.apl-on .uf-card { background: #fff; }
        html.apl-on .uf-card-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 12px; padding: 18px 22px 12px; border: 0; background: #fff; border-radius: var(--apl-radius) var(--apl-radius) 0 0; }
        html.apl-on .uf-card-title { display: flex; align-items: center; gap: 10px; margin: 0; font-size: 17px; font-weight: 600; letter-spacing: -.022em; line-height: 1.3; }
        html.apl-on .uf-card-sub { margin-top: 4px; font-size: 13px; line-height: 1.45; letter-spacing: -.005em; color: var(--apl-label-2); }
        html.apl-on .uf-step { flex: none; width: 24px; height: 24px; background: var(--apl-blue-tint); color: var(--apl-blue); font-size: 12.5px; font-weight: 700; }
        html.apl-on .uf-body { padding: 4px 22px 20px; }
        html.apl-on .uf-card-head + .uf-body { padding-top: 4px; }
        html.apl-on .ak-pill { margin: 0; padding: 3px 10px; border-radius: 980px; background: var(--apl-fill-2); color: var(--apl-label); font-size: 12.5px; font-weight: 600; letter-spacing: -.005em; font-variant-numeric: tabular-nums; }
        html.apl-on .ak-pill-red { background: var(--apl-red-tint); color: var(--apl-red); }
        html.apl-on .tk-chip { border-radius: 980px; background: var(--apl-blue-tint); color: #0058b0; font-weight: 500; }
        html.apl-on .tk-up { color: var(--apl-green); font-weight: 600; } html.apl-on .tk-down { color: var(--apl-red); font-weight: 600; } html.apl-on .tk-flat { color: var(--apl-label-3); }

        /* notes and warnings: tinted, rounded, no outlines */
        html.apl-on .uf-note { padding: 12px 16px; border: 0 !important; border-radius: 14px; font-size: 14px; line-height: 1.45; }
        html.apl-on .uf-note-info { background: var(--apl-blue-tint); color: #00407f; }
        html.apl-on .uf-note-warn { background: var(--apl-orange-tint); color: #7a3700; }
        html.apl-on .tk-desc-note { display: flex; gap: 12px; align-items: flex-start; padding: 16px 20px; border-radius: var(--apl-radius); background: #fff; box-shadow: var(--apl-shadow); font-size: 15px; line-height: 1.5; color: var(--apl-label); }
        html.apl-on .tk-desc-note svg { flex: none; width: 20px; height: 20px; margin-top: 1px; color: var(--apl-label-3); }
        html.apl-on .tk-desc-note small { display: block; margin-bottom: 2px; font-size: 12px; font-weight: 500; color: var(--apl-label-2); }
        html.apl-on .tk-warn { margin: 0 16px 16px; padding: 11px 14px; border: 0; border-radius: 12px; background: var(--apl-orange-tint); color: #7a3700; font-size: 13px; line-height: 1.45; }
        html.apl-on .tk-warn.is-info { background: var(--apl-blue-tint); color: #00407f; }
        html.apl-on .tk-foot-row { padding: 12px 22px 16px; border-top: 1px solid var(--apl-sep); font-size: 13.5px; }
        html.apl-on .tk-foot-row .tk-foot-label { display: block; margin-bottom: 6px; font-size: 12px; font-weight: 500; color: var(--apl-label-2); }

        /* ---------- Ticket page ---------- */
        html.apl-on .tk-grid { gap: 20px; }
        html.apl-on .tk-stack { gap: 20px; }
        /* key/value list: Settings-style rows with hairlines */
        html.apl-on .tk-list { font-size: 14px; }
        html.apl-on .tk-list > div { align-items: baseline; padding: 11px 0; border-bottom: 1px solid var(--apl-sep); }
        html.apl-on .tk-list > div:last-child { border-bottom: 0; }
        html.apl-on .tk-list dt { color: var(--apl-label-2); letter-spacing: -.005em; }
        html.apl-on .tk-list dd { font-weight: 500; color: var(--apl-label); letter-spacing: -.005em; }
        html.apl-on .tk-list dd small { margin-top: 2px; color: var(--apl-label-3); }
        html.apl-on .tk-list-grid > div { border-bottom: 1px solid var(--apl-sep) !important; }
        /* history: a timeline with a thin rail */
        html.apl-on .tk-feed li { position: relative; gap: 12px; padding: 0 0 18px; border: 0; font-size: 14px; }
        html.apl-on .tk-feed li:last-child { padding-bottom: 2px; }
        html.apl-on .tk-feed li::before { content: ''; position: absolute; left: 5px; top: 16px; bottom: 0; width: 1.5px; border-radius: 1px; background: var(--apl-sep); }
        html.apl-on .tk-feed li:last-child::before { display: none; }
        html.apl-on .tk-feed i { position: relative; z-index: 1; width: 12px; height: 12px; margin-top: 4px; background: var(--apl-blue); box-shadow: 0 0 0 3px #fff; }
        html.apl-on .tk-feed i.is-green { background: #34c759; } html.apl-on .tk-feed i.is-red { background: #ff3b30; } html.apl-on .tk-feed i.is-grey { background: #aeaeb2; }
        html.apl-on .tk-feed b { font-weight: 600; letter-spacing: -.01em; }
        html.apl-on .tk-feed small { margin-top: 2px; color: var(--apl-label-3); font-size: 12.5px; }
        html.apl-on .tk-feed blockquote { margin-top: 8px; padding: 9px 12px; border-radius: 12px; border-top-left-radius: 4px; background: var(--apl-bg); color: var(--apl-label); font-size: 13.5px; line-height: 1.45; }
        /* review card: the one place the eye should land */
        html.apl-on .tk-review { box-shadow: 0 0 0 1.5px rgba(0,113,227,.35), 0 10px 30px -10px rgba(0,113,227,.25) !important; }
        html.apl-on .tk-review-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 14px; }
        html.apl-on .tk-review-actions .ak-btn { height: 44px; font-size: 15px; font-weight: 600; }
        html.apl-on .tk-hint { margin: 0 0 12px; font-size: 13.5px; line-height: 1.5; color: var(--apl-label-2); }
        html.apl-on .tk-hint b { color: var(--apl-label); font-weight: 600; }
        html.apl-on .tk-field-error { margin: 8px 0 0; color: var(--apl-red); font-size: 13px; font-weight: 500; }
        /* tables on the ticket page: numbers never break mid-figure */
        html.apl-on .tk-show .ak-dt-scroll { overflow-x: auto; max-height: none; min-height: 0; border: 0; }
        html.apl-on .tk-show .ak-dt td[data-label="Batch"] { white-space: nowrap; word-break: normal; color: var(--apl-label-2); font-variant-numeric: tabular-nums; }
        html.apl-on .tk-show .ak-dt { font-size: 13.5px; }
        html.apl-on .tk-show .ak-dt th { white-space: nowrap; word-break: normal; }
        html.apl-on .tk-show .ak-dt td.ak-num { white-space: nowrap; word-break: normal; font-variant-numeric: tabular-nums; }
        html.apl-on .tk-show .ak-dt td.ak-num small { display: block; font-size: 11.5px; }
        html.apl-on .tk-show .ak-dt thead th { background: #fff; font-size: 12px; font-weight: 500; color: var(--apl-label-2); text-transform: none; letter-spacing: 0; border-top: 1px solid var(--apl-sep); }
        html.apl-on .tk-show .ak-dt tfoot td { background: var(--apl-bg); border-top: 1px solid var(--apl-sep); }
        html.apl-on .tk-danger-zone { margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--apl-sep); }
        html.apl-on .tk-danger-zone .ak-btn { width: 100%; height: 40px; }

        /* ---------- Create / edit ---------- */
        html.apl-on #ticket-form .uf-card + .uf-card, html.apl-on #ticket-form > .uf-card { margin-bottom: 20px !important; }
        html.apl-on #ticket-form .tk-top { gap: 16px 18px; padding-top: 20px; }
        html.apl-on #ticket-form .tk-gen4 { gap: 16px 18px; }
        html.apl-on #ticket-form .tk-label, html.apl-on #ticket-form .uf-field label { display: block; margin-bottom: 6px; font-size: 13px; font-weight: 500; letter-spacing: -.005em; color: var(--apl-label-2); text-transform: none; }
        html.apl-on .uf-req { color: var(--apl-red); }
        html.apl-on #ticket-form :is(input[type=text], input[type=number], input[type=date], input[type=password], select:not(.select2-hidden-accessible)),
        html.apl-on .tk-textarea, html.apl-on .tk-review textarea, html.apl-on .tk-code-form input[type=text] {
            width: 100%; height: 40px; padding: 0 12px; border: 0 !important; border-radius: 11px !important; background-color: var(--apl-fill) !important; box-shadow: none !important;
            font: 400 15px var(--apl-font); letter-spacing: -.01em; color: var(--apl-label); transition: background-color .15s ease, box-shadow .15s ease; }
        html.apl-on .tk-textarea, html.apl-on .tk-review textarea { height: auto; min-height: 76px; padding: 10px 12px; line-height: 1.45; resize: vertical; }
        html.apl-on #ticket-form :is(input, select, textarea)::placeholder, html.apl-on .tk-textarea::placeholder { color: #8e8e93; }
        html.apl-on #ticket-form select:not(.select2-hidden-accessible), html.apl-on .tk-mini { -webkit-appearance: none; appearance: none; padding-right: 34px !important;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%236e6e73' stroke-width='2.6' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E") !important; background-repeat: no-repeat !important; background-position: right 12px center !important; }
        html.apl-on #ticket-form :is(input, select, textarea):focus, html.apl-on .tk-textarea:focus, html.apl-on .tk-review textarea:focus, html.apl-on .tk-code-form input:focus {
            outline: none; background-color: #fff !important; box-shadow: 0 0 0 4px rgba(0,113,227,.22), 0 0 0 1px var(--apl-blue) !important; }
        html.apl-on #ticket-form :is(input, select):disabled { opacity: .55; cursor: not-allowed; }
        html.apl-on #ticket-form input[readonly] { background-color: var(--apl-fill-2) !important; color: var(--apl-label-2); }
        html.apl-on #ticket-form input[type=checkbox] { width: 18px; height: 18px; border-radius: 5px; accent-color: var(--apl-blue); }
        /* Select2 in the form: same filled field, chevron that turns */
        html.apl-on #ticket-form .select2-container .select2-selection--single { height: 40px !important; display: flex; align-items: center; border: 0 !important; border-radius: 11px !important; background: var(--apl-fill) !important; box-shadow: none !important; padding: 0 34px 0 12px !important; }
        html.apl-on #ticket-form .select2-container .select2-selection__rendered { padding: 0 !important; line-height: 40px !important; font-size: 15px; color: var(--apl-label); }
        html.apl-on #ticket-form .select2-container .select2-selection__placeholder { color: #8e8e93; }
        html.apl-on #ticket-form .select2-container .select2-selection__arrow { top: 0 !important; right: 10px !important; width: 14px !important; height: 100% !important; transform: none !important; transition: transform .2s var(--apl-ease-out);
            background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%236e6e73' stroke-width='2.6' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E") no-repeat center / 12px 12px; }
        html.apl-on #ticket-form .select2-container .select2-selection__arrow b { display: none !important; }
        html.apl-on #ticket-form .select2-container--open .select2-selection__arrow { transform: rotate(180deg) !important; }
        html.apl-on #ticket-form .select2-container--focus .select2-selection--single, html.apl-on #ticket-form .select2-container--open .select2-selection--single { background: #fff !important; box-shadow: 0 0 0 4px rgba(0,113,227,.22), 0 0 0 1px var(--apl-blue) !important; }
        html.apl-on #ticket-form .select2-container--disabled .select2-selection--single { opacity: .55; }
        html.apl-on .select2-selection, html.apl-on .select2-selection:focus { outline: none !important; }
        /* the drop-down list itself: a floating menu */
        html.apl-on .select2-dropdown { overflow: hidden; border: 0 !important; border-radius: 14px !important; background: rgba(255,255,255,.96); -webkit-backdrop-filter: saturate(180%) blur(20px); backdrop-filter: saturate(180%) blur(20px);
            box-shadow: 0 0 0 .5px rgba(0,0,0,.12), 0 12px 36px rgba(0,0,0,.16) !important; font-family: var(--apl-font); }
        html.apl-on .select2-container--open .select2-dropdown--below { margin-top: 6px; } html.apl-on .select2-container--open .select2-dropdown--above { margin-top: -6px; }
        html.apl-on .select2-search--dropdown { padding: 8px; }
        html.apl-on .select2-search--dropdown .select2-search__field { height: 34px; padding: 0 10px !important; border: 0 !important; border-radius: 9px !important; background: var(--apl-fill); font-size: 14px; }
        html.apl-on .select2-search--dropdown .select2-search__field:focus { outline: none; box-shadow: 0 0 0 3px rgba(0,113,227,.25); }
        html.apl-on .select2-results__options { padding: 0 6px 6px; }
        html.apl-on .select2-results__option { margin: 1px 0; padding: 8px 10px; border-radius: 8px; font-size: 14px; letter-spacing: -.005em; }
        html.apl-on .select2-container--default .select2-results__option--highlighted[aria-selected], html.apl-on .select2-container--default .select2-results__option--highlighted.select2-results__option--selectable { background: var(--apl-blue) !important; color: #fff !important; }
        html.apl-on .select2-container--default .select2-results__option[aria-selected=true]:not(.select2-results__option--highlighted), html.apl-on .select2-container--default .select2-results__option--selected:not(.select2-results__option--highlighted) { background: var(--apl-blue-tint); color: var(--apl-blue); font-weight: 500; }
        /* grid of product / adjustment lines */
        html.apl-on .tk-grid-wrap { overflow-x: auto; border-top: 1px solid var(--apl-sep); }
        html.apl-on .tk-grid-table { font-size: 14px; }
        html.apl-on .tk-grid-table thead th { padding: 10px 10px; background: #fff; border-bottom: 1px solid var(--apl-sep); font-size: 12px; font-weight: 500; letter-spacing: 0; text-transform: none; color: var(--apl-label-2); }
        html.apl-on .tk-grid-table thead th:first-child, html.apl-on .tk-grid-table td:first-child { padding-left: 22px; }
        html.apl-on .tk-grid-table thead th:last-child, html.apl-on .tk-grid-table td:last-child { padding-right: 18px; }
        html.apl-on .tk-grid-table td { padding: 12px 10px; border-bottom: 1px solid var(--apl-sep); vertical-align: top; }
        html.apl-on .tk-grid-table tbody:last-child td { border-bottom: 0; }
        html.apl-on .tk-grid-table .tk-sub td { background: var(--apl-bg); }
        html.apl-on .tk-cell input { height: 40px !important; min-width: 96px; padding: 0 10px !important; font-size: 14px !important; }
        html.apl-on .tk-cell small { margin-top: 5px; color: var(--apl-label-3); font-size: 12px; }
        html.apl-on .tk-mini { height: 40px !important; font-size: 14px !important; }
        html.apl-on .tk-delta { padding: 2px 8px; border-radius: 980px; font-size: 12px; font-weight: 600; }
        html.apl-on .tk-delta-up { background: var(--apl-green-tint); color: var(--apl-green); }
        html.apl-on .tk-delta-down { background: var(--apl-red-tint); color: var(--apl-red); }
        html.apl-on .tk-delta-flat { background: var(--apl-fill-2); color: var(--apl-label-2); }
        html.apl-on .tk-batch { border: 0; border-radius: 10px; background: #fff; box-shadow: 0 0 0 1px var(--apl-sep); transition: background-color .15s ease, box-shadow .15s ease; }
        html.apl-on .tk-batch.is-on { background: var(--apl-blue-tint); box-shadow: 0 0 0 1.5px var(--apl-blue); }
        html.apl-on .tk-row-num { color: var(--apl-label-3); font-variant-numeric: tabular-nums; line-height: 40px; }
        html.apl-on .tk-remove { display: grid; place-items: center; width: 32px; height: 32px; margin-top: 4px; border: 0; border-radius: 50%; background: var(--apl-fill-2); color: var(--apl-label-2); cursor: pointer; transition: background-color .15s ease, color .15s ease, transform .1s ease-out; }
        html.apl-on .tk-remove svg { width: 15px; height: 15px; }
        html.apl-on .tk-remove:hover { background: var(--apl-red-tint); color: var(--apl-red); }
        html.apl-on .tk-remove:active { transform: scale(.92); }
        /* add row: a quiet blue text button, not a dashed box */
        html.apl-on .tk-add { display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: 100%; height: 44px; padding: 0 16px; border: 0; border-radius: 12px;
            background: var(--apl-blue-tint); color: var(--apl-blue); font: 600 15px var(--apl-font); letter-spacing: -.01em; transition: background-color .15s ease, transform .1s ease-out; }
        html.apl-on .tk-add:hover { background: rgba(0,113,227,.16); color: var(--apl-blue); }
        html.apl-on .tk-add:active { transform: scale(.99); }
        html.apl-on .tk-add:disabled { opacity: .45; cursor: not-allowed; }
        html.apl-on .tk-add-wrap { padding: 14px 22px 20px; }
        html.apl-on .tk-check { font-size: 15px; }
        /* sticky action bar: a frosted material floating over the form */
        html.apl-on .uf-actions { bottom: 16px; margin-top: 4px !important; padding: 12px 14px 12px 22px; border: 0; border-radius: 18px;
            background: rgba(255,255,255,.78); -webkit-backdrop-filter: saturate(180%) blur(20px); backdrop-filter: saturate(180%) blur(20px);
            box-shadow: 0 0 0 .5px rgba(0,0,0,.08), 0 10px 30px -8px rgba(0,0,0,.18); }
        html.apl-on .uf-actions p { font-size: 13px; line-height: 1.45; color: var(--apl-label-2); }
        html.apl-on .uf-actions p b { color: var(--apl-label); font-weight: 600; }
        html.apl-on .uf-actions .ak-btn { height: 40px; padding: 0 20px; font-size: 15px; }
        html.apl-on .uf-actions .ak-btn-primary { box-shadow: 0 1px 2px rgba(0,113,227,.3); }
        html.apl-on .uf-actions .ak-btn:disabled { opacity: .6; }
        /* validation errors (jetstream component) */
        html.apl-on .ak-page > .mb-4:has(ul) { margin: 0 !important; padding: 14px 18px; border-radius: 14px; background: var(--apl-red-tint); }
        html.apl-on .ak-page > .mb-4:has(ul) .text-red-600 { color: var(--apl-red); }

        /* ---------- Dialogs: an iOS alert over a dimmed, blurred page ---------- */
        html.apl-on .uf-modal { z-index: 80; padding: 20px; }
        html.apl-on .uf-modal-bg { background: rgba(0,0,0,.32) !important; -webkit-backdrop-filter: blur(14px) saturate(140%); backdrop-filter: blur(14px) saturate(140%); }
        html.apl-on .uf-modal-box { max-width: 400px; overflow: hidden; border-radius: 24px; background: rgba(255,255,255,.94); -webkit-backdrop-filter: saturate(180%) blur(30px); backdrop-filter: saturate(180%) blur(30px);
            box-shadow: 0 0 0 .5px rgba(0,0,0,.08), 0 24px 70px -10px rgba(0,0,0,.35); }
        html.apl-on .uf-modal-body { flex-direction: column; align-items: center; gap: 12px; padding: 28px 24px 8px; text-align: center; }
        html.apl-on .uf-modal-icon { width: 52px; height: 52px; border-radius: 50%; margin: 0; }
        html.apl-on .uf-modal-icon svg { width: 26px; height: 26px; }
        html.apl-on .uf-modal-icon.ak-pill { background: var(--apl-green-tint); color: var(--apl-green); padding: 0; }
        html.apl-on .uf-modal-icon.ak-pill-red { background: var(--apl-red-tint); color: var(--apl-red); }
        html.apl-on .uf-modal h3 { font-size: 19px; font-weight: 600; letter-spacing: -.022em; line-height: 1.25; color: var(--apl-label); }
        html.apl-on .uf-modal-body p { margin-top: 6px !important; font-size: 14px !important; line-height: 1.5; color: var(--apl-label-2) !important; }
        html.apl-on .uf-modal-body .uf-field { width: 100%; text-align: left; }
        html.apl-on .uf-modal-body .uf-field input { width: 100%; height: 44px; }
        html.apl-on .uf-modal-foot { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; padding: 18px 20px 20px; border: 0; background: transparent; }
        html.apl-on .uf-modal-foot .ak-btn { width: 100%; height: 44px; font-size: 15px; font-weight: 600; }
        html.apl-on .uf-modal-foot .ak-btn-danger-outline { background: #ff3b30; color: #fff; }
        html.apl-on .uf-modal-foot .ak-btn-danger-outline:hover { background: var(--apl-red); }
        html.apl-on .uf-modal-foot .ak-btn-success { background: #34c759; }
        html.apl-on .uf-modal-foot .ak-btn-success:hover { background: #2fb350; }
        /* enter and leave: the sheet arrives from slightly below and smaller, the backdrop fades */
        .tk-sheet-enter { transition: opacity .28s var(--apl-ease-out), transform .32s cubic-bezier(.32,.72,0,1); }
        .tk-sheet-leave { transition: opacity .18s ease-in, transform .18s ease-in; }
        .tk-sheet-from { opacity: 0; transform: translateY(12px) scale(.95); }
        .tk-fade-enter { transition: opacity .25s ease-out; } .tk-fade-leave { transition: opacity .18s ease-in; } .tk-fade-from { opacity: 0; }

        /* row actions menu on the list: a frosted context menu */
        html.apl-on .tk-menu { min-width: 190px; padding: 6px; border: 0; border-radius: 14px; background: rgba(255,255,255,.9); -webkit-backdrop-filter: saturate(180%) blur(20px); backdrop-filter: saturate(180%) blur(20px);
            box-shadow: 0 0 0 .5px rgba(0,0,0,.1), 0 12px 36px rgba(0,0,0,.18); font-family: var(--apl-font); animation: tk-pop .18s var(--apl-ease-out); transform-origin: top right; }
        html.apl-on .tk-menu a, html.apl-on .tk-menu button { padding: 9px 12px; border-radius: 9px; font-size: 14px; letter-spacing: -.01em; color: var(--apl-label); }
        html.apl-on .tk-menu a:hover, html.apl-on .tk-menu button:hover { background: var(--apl-blue); color: #fff; }
        html.apl-on .tk-menu a:hover svg, html.apl-on .tk-menu button:hover svg { color: #fff; }
        html.apl-on .tk-menu .is-danger, html.apl-on .tk-menu .is-danger svg { color: var(--apl-red); }
        html.apl-on .tk-menu .is-danger:hover { background: #ff3b30; color: #fff; }
        html.apl-on .tk-menu hr { margin: 5px 8px; border-top-color: var(--apl-sep); }
        @keyframes tk-pop { from { opacity: 0; transform: scale(.94); } to { opacity: 1; transform: none; } }
    }

    /* ---------- Tablets and phones ---------- */
    @media screen and (max-width: 1023px) {
        html.apl-on .tk-grid { grid-template-columns: minmax(0, 1fr); }
        html.apl-on .tk-table td.tk-desc { min-width: 0; max-width: none; }
        html.apl-on .tk-table td[data-label="Title"] > * { max-width: 100%; overflow-wrap: anywhere; }
    }
    @media screen and (max-width: 767px) {
        html.apl-on .ak-head { align-items: flex-start; }
        html.apl-on .ak-head-actions { width: 100%; }
        html.apl-on .ak-head-actions .ak-btn { flex: 1 1 auto; }
        html.apl-on .tk-hero-icon { width: 44px; height: 44px; border-radius: 12px; }
        html.apl-on .tk-hero-icon svg { width: 22px; height: 22px; }
        html.apl-on .tk-hero .ak-title { font-size: 24px; }
        html.apl-on .uf-card-head { padding: 16px 16px 10px; }
        html.apl-on .uf-body { padding: 4px 16px 16px; }
        html.apl-on .tk-warn { margin: 0 12px 12px; }
        html.apl-on .tk-add-wrap { padding: 12px 16px 16px; }
        html.apl-on .tk-list-grid { grid-template-columns: minmax(0, 1fr) !important; }
        /* the ticket-page tables become inset cards: a label on the left, the figure on the right */
        html.apl-on .tk-show .ak-dt tbody tr { margin: 8px 12px; }
        html.apl-on .tk-show .ak-dt td { white-space: normal; }
        html.apl-on .tk-show .ak-dt td::before { flex: none; white-space: nowrap; }

        html.apl-on .tk-show .ak-dt td.ak-num { white-space: nowrap; }
        html.apl-on .tk-show .ak-dt tfoot tr { display: flex; justify-content: space-between; padding: 0 12px; }
        html.apl-on .tk-show .ak-dt tfoot td { border: 0; background: transparent; }
        /* product / line grid: every row becomes a card, each field labelled */
        html.apl-on .tk-grid-wrap { overflow: visible; border-top: 0; }
        html.apl-on .tk-grid-table, html.apl-on .tk-grid-table tbody, html.apl-on .tk-grid-table tr, html.apl-on .tk-grid-table td { display: block; width: 100% !important; min-width: 0 !important; }
        html.apl-on .tk-grid-table thead { display: none; }
        html.apl-on .tk-grid-table tbody { padding: 0 12px 12px; }
        html.apl-on .tk-grid-table tbody > tr:first-child { position: relative; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; padding: 14px; border-radius: 16px; background: var(--apl-bg); }
        html.apl-on .tk-grid-table tbody > tr.tk-sub { margin-top: -6px; padding: 8px 14px 14px; border-radius: 0 0 16px 16px; background: var(--apl-bg); }
        html.apl-on .tk-grid-table td, html.apl-on .tk-grid-table thead th:first-child, html.apl-on .tk-grid-table td:first-child, html.apl-on .tk-grid-table td:last-child { padding: 0 !important; border: 0 !important; background: transparent !important; }
        html.apl-on .tk-grid-table td[data-label]::before { content: attr(data-label); display: block; margin-bottom: 5px; font-size: 12px; font-weight: 500; color: var(--apl-label-2); }
        html.apl-on .tk-grid-table td.tk-wide { grid-column: 1 / -1; }
        html.apl-on .tk-grid-table td.tk-row-num { position: absolute; top: 12px; left: 14px; width: auto !important; line-height: 20px; font-size: 12px; font-weight: 600; }
        html.apl-on .tk-grid-table td.tk-row-num + td { padding-top: 22px !important; }
        html.apl-on .tk-grid-table td.tk-row-end { position: absolute; top: 8px; right: 10px; width: auto !important; }
        html.apl-on .tk-grid-table td.tk-row-end .tk-remove { margin: 0; width: 28px; height: 28px; background: #fff; }
        html.apl-on .tk-grid-table td:empty { display: none; }
        html.apl-on .tk-grid-table .tk-sub td:first-child { display: none; }
        html.apl-on .tk-cell input { min-width: 0; }
        html.apl-on .tk-cell small { white-space: normal; }
        /* the action bar: summary above, buttons full width */
        html.apl-on .uf-actions { bottom: 10px; padding: 12px; border-radius: 18px; }
        html.apl-on .uf-actions > div { width: 100%; }
        html.apl-on .uf-actions > div .ak-btn { flex: 1; justify-content: center; }
        /* dialogs: a bottom sheet on a phone */
        html.apl-on .uf-modal { align-items: flex-end; padding: 0 8px 8px; }
        html.apl-on .uf-modal-box { max-width: none; border-radius: 26px; }
        html.apl-on .uf-modal-foot { padding-bottom: max(20px, env(safe-area-inset-bottom)); }
    }

    /* A busy label swaps in place: both labels share one grid cell, so the button keeps its width. */
    .tk-swap { display: inline-grid; }
    .tk-swap > * { grid-area: 1 / 1; text-align: center; }
    .tk-swap > .tk-swap-off { visibility: hidden; }
    /* The success dialog is in the HTML from the first frame: it fades and settles in instead of popping in later. */
    @keyframes tk-flash-bg { from { opacity: 0; } }
    @keyframes tk-flash-box { from { opacity: 0; transform: translateY(6px) scale(.97); } }
    .tk-flash-in .uf-modal-bg { animation: tk-flash-bg .24s var(--apl-ease-out, ease-out) both; }
    .tk-flash-in .uf-modal-box { animation: tk-flash-box .28s var(--apl-ease-out, ease-out) .04s both; }

    @media (prefers-reduced-motion: reduce) {
        .tk-flash-in .uf-modal-box { animation-name: tk-flash-bg; }
        .tk-sheet-enter, .tk-sheet-leave { transition: opacity .2s ease; }
        .tk-sheet-from { transform: none; }
        html.apl-on .tk-menu { animation: none; }
    }
    @media (prefers-reduced-transparency: reduce) {
        html.apl-on .uf-modal-box, html.apl-on .uf-actions, html.apl-on .tk-menu, html.apl-on .select2-dropdown { background: #fff; -webkit-backdrop-filter: none; backdrop-filter: none; }
        html.apl-on .uf-modal-bg { background: rgba(0,0,0,.45) !important; -webkit-backdrop-filter: none; backdrop-filter: none; }
    }
    @media print {
        .tk-hero-icon { display: none !important; }
    }
</style>
@endonce
