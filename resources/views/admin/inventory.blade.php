@extends('layouts.admin')

@section('title', 'Inventory')
@section('disable_voice_inputs', 'true')

@push('styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    body:has(.inventory-summary-card) .main {
        background:
            linear-gradient(180deg, rgba(255, 255, 255, 0.84), rgba(255, 255, 255, 0.84)),
            url('{{ asset("images/admin-bg-light.png") }}?v={{ is_file(public_path("images/admin-bg-light.png")) ? md5_file(public_path("images/admin-bg-light.png")) : "missing" }}') center center / 100% 100% no-repeat fixed !important;
    }

    html[data-theme="dark"] body:has(.inventory-summary-card) .main {
        background:
            linear-gradient(180deg, rgba(42, 14, 22, 0.78), rgba(42, 14, 22, 0.78)),
            url('{{ asset("images/admin-bg-dark.png") }}?v={{ is_file(public_path("images/admin-bg-dark.png")) ? md5_file(public_path("images/admin-bg-dark.png")) : "missing" }}') center center / 100% 100% no-repeat fixed !important;
    }

    /* Card & Table */
    .card {
        background: #fff;
        border-radius: 12px;
        padding: 24px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        border: 1px solid #f0f0f0;
    }
    .inventory-summary-card {
        position: relative;
        overflow-x: auto;
        overflow-y: visible;
    }
    .inventory-summary-card::before {
        content: "";
        position: absolute;
        top: 0;
        left: 14px;
        right: 14px;
        height: 5px;
        background: #70131B;
        border-radius: 999px;
        pointer-events: none;
        z-index: 1;
    }
    .inventory-summary-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        padding-top: 18px;
        margin-bottom: 10px;
    }
    .card,
    .card *:not(.status):not(.btn-add):not(.btn-icon) {
        color: #111827;
    }
    table { width: 100%; border-collapse: collapse; margin-top: 15px; }
    #inventoryTable {
        table-layout: fixed;
        min-width: 1120px;
    }
    th { text-align: left; padding: 12px 16px; border-bottom: 2px solid #f1f5f9; color: #000000; text-transform: uppercase; font-size: 12px; }
    td { padding: 16px; border-bottom: 1px solid #f8fafc; font-size: 14px; color: #111827; }

    /* Controls */
    .controls {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
        margin-bottom: 20px;
        padding: 18px 20px;
        border-radius: 20px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        background: #ffffff;
        box-shadow: 0 14px 34px rgba(15, 23, 42, 0.08);
    }
    .inventory-page-title {
        margin: 0;
        color: #000000;
        display: inline-flex;
        align-items: center;
        padding: 0;
        border-radius: 0;
        border: 0;
        background: transparent;
        box-shadow: none;
        font-size: clamp(24px, 2.3vw, 30px);
        font-weight: 900;
        letter-spacing: -0.03em;
    }
    .inventory-title-block {
        display: flex;
        flex-direction: column;
        gap: 6px;
        min-width: 220px;
    }
    .inventory-page-description {
        margin: 0;
        color: #64748b;
        font-size: 14px;
        font-weight: 600;
        line-height: 1.45;
    }
    .inventory-page-title svg {
        width: 42px;
        height: 42px;
        padding: 11px;
        margin-right: 10px;
        flex: 0 0 auto;
        border-radius: 12px;
        background: #fff1f2;
        color: #b91c1c;
    }
    .inventory-toolbar-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 12px;
        margin-left: auto;
        flex-wrap: wrap;
    }

    .inventory-toolbar-actions > .btn-add {
        min-height: 50px;
        height: 50px;
        padding-top: 0;
        padding-bottom: 0;
    }

    .inventory-toolbar-actions > .btn-add {
        border-radius: 12px;
    }

    .inventory-search-shell {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        justify-content: flex-end;
    }
    .inventory-search-wrap {
        width: 320px;
        max-width: 100%;
        flex: 0 0 320px;
        display: flex;
        align-items: center;
        gap: 10px;
        opacity: 1;
        overflow: hidden;
        pointer-events: auto;
        transform: translateX(0) scaleX(1);
        transform-origin: right center;
        transition:
            width .32s cubic-bezier(.22, 1, .36, 1),
            flex-basis .32s cubic-bezier(.22, 1, .36, 1),
            opacity .24s ease,
            transform .28s cubic-bezier(.22, 1, .36, 1);
        background: transparent !important;
        border: 0 !important;
        box-shadow: none !important;
        padding: 0 !important;
        border-radius: 0 !important;
    }
    .inventory-search-wrap::before {
        content: none;
    }
    .inventory-search-shell.is-open .inventory-search-wrap {
        width: 320px;
        flex: 0 0 320px;
        opacity: 1;
        pointer-events: auto;
        transform: translateX(0) scaleX(1);
    }
    .inventory-search-input {
        width: 100%;
        min-height: 48px;
        height: 48px;
        padding: 10px 0;
        border-radius: 0;
        border: 0 !important;
        border-bottom: 3px solid #8f2230 !important;
        color: #111827;
        background: transparent !important;
        box-shadow: none !important;
        transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
        appearance: none;
        -webkit-appearance: none;
    }
    .inventory-search-input::placeholder {
        color: #7f1d2d;
        font-weight: 700;
    }
    .inventory-search-input:focus {
        outline: none;
        border-bottom-color: #70131B;
        box-shadow: none !important;
        transform: translateY(-1px);
    }
    .btn-add,
    .inventory-manage-btn,
    .inventory-btn-cancel {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        position: relative;
        overflow: hidden;
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
        padding: 11px 18px;
        border-radius: 999px;
        border: 1px solid #8f2230;
        font-weight: 800;
        cursor: pointer;
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.12),
            0 10px 22px rgba(112, 19, 27, 0.20);
        transition: color .08s linear, transform .18s ease, box-shadow .18s ease, border-color .18s ease;
        z-index: 0;
    }
    .modal-actions-row .btn-add {
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.12),
            0 10px 22px rgba(112, 19, 27, 0.20),
            0 18px 32px rgba(112, 19, 27, 0.18),
            0 30px 24px -18px rgba(250, 204, 21, 0.38);
    }
    .btn-add::after,
    .inventory-manage-btn::after,
    .inventory-btn-cancel::after {
        content: "";
        position: absolute;
        inset: 0;
        background:
            linear-gradient(120deg,
                rgba(255, 248, 196, 0) 0%,
                rgba(255, 239, 181, 0.14) 22%,
                rgba(255, 239, 181, 0.52) 48%,
                rgba(255, 239, 181, 0.14) 72%,
                rgba(255, 248, 196, 0) 100%);
        transform: translateX(-135%);
        transition: transform 1.5s ease;
        z-index: -1;
    }
    .btn-add:hover,
    .inventory-manage-btn:hover,
    .inventory-btn-cancel:hover {
        transform: translateY(-1px);
        background: #facc15;
        color: #111827;
        border-color: #facc15;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(112, 19, 27, 0.16);
    }
    .modal-actions-row .btn-add:hover {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #111827 !important;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(112, 19, 27, 0.16),
            0 22px 34px rgba(112, 19, 27, 0.20),
            0 34px 28px -20px rgba(250, 204, 21, 0.42);
    }
    .btn-add:hover::after,
    .inventory-manage-btn:hover::after,
    .inventory-btn-cancel:hover::after {
        transform: translateX(135%);
    }
    .inventory-manage-btn {
        text-decoration: none;
        white-space: nowrap;
    }
    .inventory-manage-btn::before {
        content: "IC";
        width: 28px;
        height: 28px;
        border-radius: 999px;
        background: #ffefb5;
        color: #70131B;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.04em;
        flex: 0 0 auto;
        position: relative;
        z-index: 1;
    }

    /* Status Badges */
    .status { padding: 4px 10px; border-radius: 99px; font-size: 11px; font-weight: 700; }
    .status.in { background: #dcfce7; color: #15803d; }
    .status.low { background: #fff7ed; color: #c2410c; }
    .status.out { background: #fee2e2; color: #b91c1c; }

    /* Action Buttons */
    .inventory-actions {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        position: relative;
    }
    .inventory-actions-dropdown {
        position: relative;
        display: inline-flex;
        align-items: stretch;
    }
    .inventory-actions-toggle {
        min-width: 120px;
        padding: 10px 16px;
    }
    .inventory-actions-menu {
        position: absolute;
        right: calc(100% + 10px);
        top: 50%;
        transform: translateY(-50%);
        display: none;
        flex-direction: column;
        gap: 8px;
        width: min(220px, 100vw);
        padding: 10px;
        background: #ffffff;
        border: 1px solid rgba(112, 19, 27, 0.12);
        border-radius: 18px;
        box-shadow: 0 20px 50px rgba(15, 23, 42, 0.14);
        z-index: 20;
    }
    .inventory-actions-dropdown.is-open .inventory-actions-menu {
        display: flex;
    }
    .inventory-actions-menu-item {
        display: inline-flex;
        align-items: center;
        justify-content: space-between;
        width: 100%;
        background: #f8fafc;
        color: #111827;
        border: 1px solid rgba(112, 19, 27, 0.12);
        border-radius: 14px;
        padding: 10px 14px;
        font-size: 13px;
        font-weight: 800;
        cursor: pointer;
        transition: background .18s ease, transform .18s ease, color .18s ease, border-color .18s ease;
        text-align: left;
    }
    .inventory-actions-menu-item:hover {
        background: #facc15;
        color: #111827;
        border-color: #facc15;
        transform: translateY(-1px);
    }
    .inventory-actions-menu-item.btn-delete {
        background: linear-gradient(180deg, #fff1f2 0%, #ffe4e6 100%);
        color: #b91c1c;
        border-color: rgba(220, 38, 38, 0.22);
    }
    .inventory-actions-menu-item.btn-delete:hover {
        background: #dc2626;
        color: #ffffff;
        border-color: #dc2626;
    }
    .inventory-filter-bar {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin: 0 0 14px;
        align-items: center;
    }
    .inventory-subfilter-bar {
        display: none;
        flex-wrap: wrap;
        gap: 8px;
        margin: 0 0 14px;
        padding: 12px 14px;
        border: 1px solid var(--inventory-subfilter-border, rgba(127, 29, 45, 0.14));
        border-radius: 16px;
        background: var(--inventory-subfilter-bar-bg, rgba(255, 255, 255, 0.88));
    }
    .inventory-subfilter-bar.is-visible {
        display: flex;
    }
    .inventory-subfilter-label {
        display: inline-flex;
        align-items: center;
        padding: 0 4px 0 0;
        color: var(--inventory-subfilter-label, #70131B) !important;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        align-self: center;
    }
    .inventory-subfilter-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 32px;
        padding: 0 14px;
        border-radius: 999px;
        border: 1px solid var(--inventory-subfilter-pill-border, rgba(127, 29, 45, 0.16));
        background: var(--inventory-subfilter-pill-bg, #ffffff);
        color: var(--inventory-subfilter-pill-text, #70131B) !important;
        font-size: 12px;
        font-weight: 800;
        cursor: pointer;
        white-space: nowrap;
        text-shadow: none;
        transition: background .18s ease, color .18s ease, border-color .18s ease, transform .18s ease, box-shadow .18s ease;
    }
    .inventory-subfilter-pill:hover {
        background: var(--inventory-subfilter-pill-hover-bg, #facc15);
        color: var(--inventory-subfilter-pill-hover-text, #111827) !important;
        border-color: var(--inventory-subfilter-pill-hover-border, #facc15);
        transform: translateY(-1px);
        box-shadow: 0 6px 16px rgba(250, 204, 21, 0.22);
    }
    .inventory-subfilter-pill.is-active {
        background: var(--inventory-subfilter-pill-active-bg, #70131B);
        color: var(--inventory-subfilter-pill-active-text, #ffffff) !important;
        border-color: var(--inventory-subfilter-pill-active-border, #70131B);
    }
    :root {
        --inventory-subfilter-bar-bg: rgba(255, 255, 255, 0.88);
        --inventory-subfilter-border: rgba(127, 29, 45, 0.14);
        --inventory-subfilter-label: #70131B;
        --inventory-subfilter-pill-bg: #ffffff;
        --inventory-subfilter-pill-text: #70131B;
        --inventory-subfilter-pill-border: rgba(127, 29, 45, 0.16);
        --inventory-subfilter-pill-hover-bg: #facc15;
        --inventory-subfilter-pill-hover-text: #111827;
        --inventory-subfilter-pill-hover-border: #facc15;
        --inventory-subfilter-pill-active-bg: #70131B;
        --inventory-subfilter-pill-active-text: #ffffff;
        --inventory-subfilter-pill-active-border: #70131B;
    }
    html[data-theme="dark"] .inventory-subfilter-bar {
        --inventory-subfilter-bar-bg: rgba(15, 23, 42, 0.96);
        --inventory-subfilter-border: rgba(250, 204, 21, 0.28);
        --inventory-subfilter-label: #fde68a;
        --inventory-subfilter-pill-bg: rgba(255, 255, 255, 0.12);
        --inventory-subfilter-pill-text: #f8fafc;
        --inventory-subfilter-pill-border: rgba(250, 204, 21, 0.30);
        --inventory-subfilter-pill-hover-bg: #facc15;
        --inventory-subfilter-pill-hover-text: #111827;
        --inventory-subfilter-pill-hover-border: #facc15;
        --inventory-subfilter-pill-active-bg: #facc15;
        --inventory-subfilter-pill-active-text: #111827;
        --inventory-subfilter-pill-active-border: #facc15;
        background: var(--inventory-subfilter-bar-bg);
        border-color: var(--inventory-subfilter-border);
    }
    html[data-theme="dark"] .inventory-subfilter-label {
        color: var(--inventory-subfilter-label);
    }
    html[data-theme="dark"] .inventory-subfilter-pill {
        background: var(--inventory-subfilter-pill-bg);
        color: var(--inventory-subfilter-pill-text) !important;
        border-color: var(--inventory-subfilter-pill-border);
    }
    html[data-theme="dark"] .inventory-subfilter-pill:hover {
        background: var(--inventory-subfilter-pill-hover-bg);
        color: var(--inventory-subfilter-pill-hover-text) !important;
        border-color: var(--inventory-subfilter-pill-hover-border);
    }
    html[data-theme="dark"] .inventory-subfilter-pill.is-active {
        background: var(--inventory-subfilter-pill-active-bg);
        color: var(--inventory-subfilter-pill-active-text) !important;
        border-color: var(--inventory-subfilter-pill-active-border);
    }
    @keyframes filterPillSlideIn {
        from { opacity: 0; transform: translateX(-12px) scale(0.92); }
        to   { opacity: 1; transform: translateX(0)    scale(1); }
    }
    .inventory-filter-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        border: 1px solid rgba(127, 29, 45, 0.18);
        background: #ffffff;
        color: #70131B;
        border-radius: 999px;
        min-height: 34px;
        padding: 0 16px;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        white-space: nowrap;
        transition: background .18s ease, color .18s ease, border-color .18s ease, transform .18s ease, box-shadow .18s ease;
    }
    .inventory-filter-pill:hover {
        background: #facc15;
        color: #111827;
        border-color: #facc15;
        transform: translateY(-1px);
        box-shadow: 0 6px 16px rgba(250, 204, 21, 0.28);
    }
    .inventory-filter-pill.is-active {
        background: #facc15;
        color: #111827;
        border-color: #facc15;
        box-shadow: 0 6px 16px rgba(250, 204, 21, 0.28);
    }
    /* All button is always yellow with white text */
    #inventoryFilterAllBtn,
    #inventoryFilterAllBtn.is-active {
        background: #facc15;
        color: #ffffff;
        border-color: #facc15;
        box-shadow: 0 6px 16px rgba(250, 204, 21, 0.32);
    }
    #inventoryFilterAllBtn:hover {
        background: #fde047;
        color: #ffffff;
        border-color: #fde047;
        transform: translateY(-1px);
    }
    html[data-theme="dark"] #inventoryFilterAllBtn,
    html[data-theme="dark"] #inventoryFilterAllBtn.is-active {
        background: #facc15;
        color: #111827;
        border-color: #facc15;
    }
    html[data-theme="dark"] .inventory-filter-pill.is-active {
        background: #facc15;
        color: #111827;
        border-color: #facc15;
    }
    /* Arrow icon inside the All pill */
    .inventory-filter-all-arrow {
        width: 12px;
        height: 12px;
        flex: 0 0 auto;
        transition: transform .22s cubic-bezier(.22, 1, .36, 1);
    }
    .inventory-filter-bar.is-expanded #inventoryFilterAllBtn .inventory-filter-all-arrow {
        transform: rotate(90deg);
    }
    /* Option pills hidden until bar is expanded */
    .inventory-filter-option {
        display: none;
        opacity: 0;
    }
    .inventory-filter-bar.is-expanded .inventory-filter-option {
        display: inline-flex;
        animation: filterPillSlideIn .32s cubic-bezier(.22, 1, .36, 1) forwards;
    }
    .inventory-filter-bar.is-expanded .inventory-filter-option:nth-child(2) { animation-delay:  0ms; }
    .inventory-filter-bar.is-expanded .inventory-filter-option:nth-child(3) { animation-delay: 55ms; }
    .inventory-filter-bar.is-expanded .inventory-filter-option:nth-child(4) { animation-delay: 110ms; }
    .inventory-filter-bar.is-expanded .inventory-filter-option:nth-child(5) { animation-delay: 165ms; }
    .inventory-filter-bar.is-expanded .inventory-filter-option:nth-child(6) { animation-delay: 220ms; }
    html[data-theme="dark"] .inventory-filter-pill {
        background: rgba(30, 41, 59, 0.72);
        color: #ffffff !important;
        border-color: rgba(250, 204, 21, 0.16);
    }
    html[data-theme="dark"] .inventory-filter-pill:hover {
        background: #facc15;
        color: #111827 !important;
        border-color: #facc15;
    }
    html[data-theme="dark"] .inventory-filter-pill.is-active {
        background: #facc15;
        color: #111827 !important;
        border-color: #facc15;
    }
    html[data-theme="dark"] #inventoryFilterAllBtn,
    html[data-theme="dark"] #inventoryFilterAllBtn.is-active {
        background: #facc15;
        color: #111827 !important;
        border-color: #facc15;
    }
    html[data-theme="dark"] .inventory-meta-pill {
        background: rgba(250, 204, 21, 0.14);
        border-color: rgba(250, 204, 21, 0.28);
        color: #fde68a !important;
    }

    @media (max-width: 768px) {
        .inventory-subfilter-bar {
            padding: 10px 12px;
        }
    }

    body.admin-inventory-page .controls {
        margin-bottom: 10px;
        padding: 12px 16px;
        border-radius: 0 0 18px 18px;
    }

    body.admin-inventory-page .inventory-page-title {
        padding: 8px 16px;
        font-size: 26px;
        line-height: 1.15;
    }

    body.admin-inventory-page .inventory-toolbar-actions > .btn-add {
        min-height: 46px !important;
        height: 46px !important;
    }

    body.admin-inventory-page .inventory-toolbar-actions > .btn-add {
        padding-inline: 18px;
    }

    body.admin-inventory-page .card {
        padding: 18px 22px 14px;
        border-radius: 18px;
    }

    body.admin-inventory-page .inventory-summary-card::before {
        left: 16px;
        right: 16px;
        height: 5px;
    }

    body.admin-inventory-page .inventory-filter-bar {
        margin-bottom: 10px;
    }

    body.admin-inventory-page .inventory-filter-pill {
        min-height: 32px;
        padding-inline: 15px;
    }

    body.admin-inventory-page table {
        margin-top: 10px;
    }

    body.admin-inventory-page th {
        padding: 12px 16px;
        font-size: 12px;
        line-height: 1.35;
        letter-spacing: 0.04em;
    }

    body.admin-inventory-page td {
        padding: 16px;
        font-size: 14px;
        line-height: 1.35;
        vertical-align: middle;
    }

    body.admin-inventory-page #inventoryTable th:nth-child(1),
    body.admin-inventory-page #inventoryTable td:nth-child(1) {
        width: 92px;
    }

    body.admin-inventory-page #inventoryTable th:nth-child(2),
    body.admin-inventory-page #inventoryTable td:nth-child(2) {
        width: 90px;
    }

    body.admin-inventory-page #inventoryTable th:nth-child(4),
    body.admin-inventory-page #inventoryTable td:nth-child(4) {
        width: 112px;
        max-width: 112px;
    }

    body.admin-inventory-page #inventoryTable th:nth-child(5),
    body.admin-inventory-page #inventoryTable td:nth-child(5),
    body.admin-inventory-page #inventoryTable th:nth-child(6),
    body.admin-inventory-page #inventoryTable td:nth-child(6) {
        width: 116px;
    }

    body.admin-inventory-page #inventoryTable th:nth-child(7),
    body.admin-inventory-page #inventoryTable td:nth-child(7) {
        width: 126px;
    }

    body.admin-inventory-page #inventoryTable th:nth-child(8),
    body.admin-inventory-page #inventoryTable td:nth-child(8) {
        width: 112px;
    }

    body.admin-inventory-page #inventoryTable th:nth-child(9),
    body.admin-inventory-page #inventoryTable td:nth-child(9) {
        width: 138px;
    }

    body.admin-inventory-page .inventory-actions-toggle {
        min-width: 112px;
        padding: 9px 14px;
    }

    body.admin-inventory-page .status {
        padding: 4px 9px;
        font-size: 10.5px;
    }

    .inventory-meta-pill {
        display: inline-flex;
        align-items: center;
        min-height: 24px;
        padding: 0 8px;
        border-radius: 999px;
        background: #fff7ed;
        color: #9a3412;
        border: 1px solid #fed7aa;
        font-size: 11px;
        font-weight: 800;
        margin-top: 4px;
    }
    .btn-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-width: 42px;
        min-height: 42px;
        padding: 9px 14px;
        border-radius: 999px;
        border: 1px solid;
        cursor: pointer;
        font-size: 13px;
        font-weight: 800;
        line-height: 1;
        text-decoration: none;
        transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease, background .18s ease, color .18s ease;
        margin-right: 0;
        background: transparent;
    }
    .btn-icon svg {
        width: 15px;
        height: 15px;
        flex: 0 0 auto;
    }
    .btn-edit {
        background: linear-gradient(180deg, #f8fafc 0%, #eef2f7 100%);
        color: #475569;
        border-color: rgba(112, 19, 27, 0.22);
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
    }
    .btn-edit:hover {
        transform: translateY(-1px);
        background: #facc15;
        color: #111827;
        border-color: #facc15;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 10px 22px rgba(112, 19, 27, 0.12);
    }
    .btn-delete {
        background: linear-gradient(180deg, #fff1f2 0%, #ffe4e6 100%);
        color: #b91c1c;
        border-color: rgba(220, 38, 38, 0.22);
        box-shadow: 0 8px 18px rgba(127, 29, 29, 0.08);
    }
    .btn-delete:hover {
        transform: translateY(-1px);
        background: #dc2626;
        color: #ffffff;
        border-color: #dc2626;
        box-shadow:
            0 0 0 3px rgba(248, 113, 113, 0.18),
            0 10px 22px rgba(127, 29, 29, 0.14);
    }
    .inventory-row-highlight {
        background: #fff7cc;
        outline: 2px solid #f59e0b;
        box-shadow: inset 0 0 0 1px rgba(245, 158, 11, 0.25);
        transition: background 0.3s ease, outline-color 0.3s ease, box-shadow 0.3s ease;
    }
    .inventory-row-highlight-expired {
        background: #fee2e2;
        outline: 2px solid #dc2626;
        box-shadow: inset 0 0 0 1px rgba(220, 38, 38, 0.25);
        transition: background 0.3s ease, outline-color 0.3s ease, box-shadow 0.3s ease;
    }
    @keyframes inventoryHighlightPulse {
        0%, 100% { background: #fff7cc; }
        50% { background: #fde68a; }
    }
    @keyframes inventoryHighlightPulseExpired {
        0%, 100% { background: #fee2e2; }
        50% { background: #fecaca; }
    }

    /* Modal */
    .modal-overlay { 
        display: none; 
        position: fixed; 
        top: 0; left: 0; 
        width: 100%; 
        height: 100%; 
        padding: clamp(12px, 2vw, 28px);
        background: rgba(0, 0, 0, 0.5);
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
        z-index: 1000; 
        justify-content: center; 
        align-items: center; 
    }
    .modal-box {
        background: rgba(255, 255, 255, 0.4);
        width: min(100%, 1120px);
        max-width: 100%;
        height: min(900px, calc(100dvh - clamp(18px, 3vw, 40px)));
        max-height: min(900px, calc(100dvh - clamp(18px, 3vw, 40px)));
        border-left: 1px solid rgba(112, 19, 27, 0.12);
        border-right: 1px solid rgba(112, 19, 27, 0.12);
        border-top: 4px solid #facc15;
        border-bottom: 4px solid #facc15;
        border-radius: 18px;
        box-shadow: 0 24px 60px rgba(0, 0, 0, 0.16);
        overflow: hidden;
        padding: 0;
        display: flex;
        flex-direction: column;
        position: relative;
        min-width: 320px;
        min-height: 0;
        backdrop-filter: blur(8px);
    }
    #itemModal .modal-box {
        background: rgba(255, 255, 255, 0.98) !important;
        width: min(100%, 1180px);
        max-width: 100%;
        height: min(900px, calc(100dvh - clamp(18px, 3vw, 40px)));
        max-height: min(900px, calc(100dvh - clamp(18px, 3vw, 40px)));
        border-left: 1px solid rgba(112, 19, 27, 0.12) !important;
        border-right: 1px solid rgba(112, 19, 27, 0.12) !important;
        border-top: 4px solid #facc15 !important;
        border-bottom: 4px solid #facc15 !important;
        border-radius: 18px !important;
        box-shadow: 0 24px 60px rgba(0, 0, 0, 0.16);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
    #restockModal .modal-box,
    #issueModal .modal-box,
    #historyModal .modal-box,
    #viewItemModal .modal-box {
        width: min(100%, 860px);
        max-width: 100%;
        height: min(760px, calc(100dvh - clamp(18px, 3vw, 40px)));
        max-height: min(760px, calc(100dvh - clamp(18px, 3vw, 40px)));
        border-left: 1px solid rgba(112, 19, 27, 0.12) !important;
        border-right: 1px solid rgba(112, 19, 27, 0.12) !important;
        border-top: 4px solid #facc15 !important;
        border-bottom: 4px solid #facc15 !important;
        border-radius: 18px !important;
    }
    #restockModal .modal-box {
        height: auto;
    }
    .modal-box .inventory-modal-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: clamp(12px, 1.4vw, 18px) clamp(14px, 1.6vw, 22px);
        background: linear-gradient(135deg, #70131B, #8f2230);
        border-bottom: 1px solid rgba(255, 255, 255, 0.12);
        flex: 0 0 auto;
        position: sticky;
        top: 0;
        z-index: 10;
        backdrop-filter: blur(8px);
        overflow: hidden;
    }
    .inventory-modal-title-row {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }
    .inventory-modal-title-icon {
        width: 42px;
        height: 42px;
        min-width: 42px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #ffffff;
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.28);
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.18);
    }
    .inventory-modal-title-icon svg {
        width: 21px;
        height: 21px;
        stroke-width: 1.8;
    }
    .modal-box .inventory-modal-head-main,
    .modal-box .inventory-modal-head > button {
        position: relative;
        z-index: 1;
    }
    .modal-box .inventory-modal-head-main {
        min-width: 0;
        flex: 1 1 auto;
        color: #ffffff;
    }
    .modal-box .inventory-modal-title,
    .modal-box .inventory-modal-copy {
        color: #ffffff !important;
    }
    .modal-box .inventory-modal-body {
        flex: 1 1 auto;
        overflow-y: auto;
        padding: clamp(18px, 2.2vw, 26px);
        min-height: 0;
        background: transparent;
        overscroll-behavior: contain;
        scrollbar-width: none;
        -ms-overflow-style: none;
    }
    .modal-box .inventory-modal-body::-webkit-scrollbar {
        width: 0;
        height: 0;
    }
    .modal-box .inventory-modal-body::-webkit-scrollbar-track {
        background: transparent;
    }
    .modal-box .inventory-modal-body::-webkit-scrollbar-thumb {
        background: transparent;
    }
    #viewItemModal .inventory-modal-body {
        padding: 8px 10px 14px;
        background: #ffffff;
    }
    .view-item-tabs {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        border-bottom: 1px solid #e2e8f0;
        background: #f3f4f6;
    }
    .view-item-tab {
        min-width: 0;
        min-height: 38px;
        padding: 8px 12px;
        border: 0;
        border-bottom: 2px solid transparent;
        background: transparent;
        color: #475569;
        font-size: 11px;
        font-weight: 800;
        cursor: pointer;
    }
    .view-item-tab[aria-selected="true"] {
        border-bottom-color: #b3132b;
        background: #fffafa;
        color: #991b1b;
    }
    .view-item-tab:focus-visible {
        outline: 2px solid #b3132b;
        outline-offset: -2px;
    }
    .view-item-panel {
        padding: 10px 4px 4px;
    }
    .view-item-panel[hidden] {
        display: none !important;
    }
    .view-item-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        margin: 0 6px 9px;
    }
    .view-item-name {
        margin: 0;
        color: #111827;
        font-size: 16px;
        line-height: 1.3;
        overflow-wrap: anywhere;
    }
    .view-item-stock-number {
        display: block;
        margin-top: 2px;
        color: #64748b;
        font-size: 9px;
        line-height: 1.3;
    }
    .view-item-category {
        flex: 0 0 auto;
        padding: 4px 9px;
        border-radius: 999px;
        background: #fce7eb;
        color: #9f1239;
        font-size: 9px;
        font-weight: 800;
    }
    .view-item-stock-stats {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 6px;
    }
    .view-item-stock-stat {
        min-width: 0;
        padding: 8px 9px;
        border: 1px solid #e8edf4;
        border-radius: 6px;
        background: #ffffff;
    }
    .view-item-stock-stat:nth-child(1) { background: #fffafa; }
    .view-item-stock-stat:nth-child(2) { background: #f8faff; }
    .view-item-stock-stat:nth-child(3) { background: #fff8fa; }
    .view-item-stock-stat:nth-child(4) { background: #fffaf5; }
    .view-item-stock-stat-label {
        display: block;
        margin-bottom: 3px;
        color: #475569;
        font-size: 8px;
        font-weight: 700;
        text-transform: uppercase;
    }
    .view-item-stock-stat-value {
        display: flex;
        align-items: baseline;
        gap: 5px;
        min-width: 0;
        color: #111827;
        line-height: 1.2;
    }
    .view-item-stock-stat-value strong {
        font-size: 16px;
        font-weight: 800;
        overflow-wrap: anywhere;
    }
    .view-item-stock-stat-value small {
        color: #475569;
        font-size: 9px;
    }
    .view-item-information {
        margin-top: 9px;
        overflow: hidden;
        border: 1px solid #edf0f4;
        border-radius: 6px;
    }
    .view-item-information-title {
        padding: 6px 9px;
        background: #f1f3f6;
        color: #111827;
        font-size: 9px;
        font-weight: 800;
    }
    .view-item-information-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        padding: 0 8px;
    }
    .view-item-information-column {
        min-width: 0;
        padding-right: 8px;
    }
    .view-item-information-column + .view-item-information-column {
        padding: 0 0 0 10px;
        border-left: 1px solid #e2e8f0;
    }
    .view-item-information-row {
        display: grid;
        grid-template-columns: minmax(82px, 1fr) minmax(0, 1.2fr);
        gap: 8px;
        align-items: start;
        min-height: 24px;
        padding: 5px 3px;
        border-bottom: 1px solid #e8edf4;
        font-size: 9px;
        line-height: 1.35;
    }
    .view-item-information-row:last-child { border-bottom: 0; }
    .view-item-information-label { color: #475569; }
    .view-item-information-value {
        min-width: 0;
        color: #111827;
        font-weight: 600;
        overflow-wrap: anywhere;
    }
    .view-item-movements {
        gap: 8px;
    }
    .view-item-movement {
        padding: 12px;
        border: 1px solid #e2e8f0;
        border-left: 4px solid #64748b;
        border-radius: 7px;
        background: #ffffff;
    }
    .view-item-movement[data-movement-type="restock"] { border-left-color: #16a34a; }
    .view-item-movement[data-movement-type="dispensed"],
    .view-item-movement[data-movement-type="dispense"],
    .view-item-movement[data-movement-type="used"],
    .view-item-movement[data-movement-type="consumed"] { border-left-color: #dc2626; }
    .view-item-movement-head {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
    }
    .view-item-movement-type {
        color: #70131b;
        font-weight: 800;
    }
    .view-item-movement-quantity {
        margin-top: 6px;
        color: #111827;
        font-size: 14px;
        font-weight: 800;
    }
    .view-item-movement-note,
    .view-item-movement-meta,
    .view-item-empty {
        margin-top: 5px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.45;
        overflow-wrap: anywhere;
        white-space: pre-wrap;
    }
    html[data-theme="dark"] #viewItemModal .modal-box {
        background: rgba(17, 24, 39, 0.98) !important;
        border-left: 1px solid rgba(143, 34, 48, 0.36) !important;
        border-right: 1px solid rgba(143, 34, 48, 0.36) !important;
        border-top: 4px solid #facc15 !important;
        border-bottom: 4px solid #facc15 !important;
    }
    html[data-theme="dark"] #viewItemModal .inventory-modal-body {
        background: rgba(17, 24, 39, 0.98);
    }
    html[data-theme="dark"] #viewItemModal .view-item-tabs,
    html[data-theme="dark"] #viewItemModal .view-item-information-title {
        background: rgba(30, 41, 59, 0.92);
    }
    html[data-theme="dark"] #viewItemModal .view-item-tab {
        color: #cbd5e1;
    }
    html[data-theme="dark"] #viewItemModal .view-item-tab[aria-selected="true"] {
        background: rgba(127, 29, 29, 0.28);
        color: #fecdd3;
    }
    html[data-theme="dark"] #viewItemModal .view-item-stock-stat,
    html[data-theme="dark"] #viewItemModal .view-item-movement {
        background: rgba(15, 23, 42, 0.86);
        border-color: rgba(148, 163, 184, 0.24);
    }
    html[data-theme="dark"] #viewItemModal .view-item-name,
    html[data-theme="dark"] #viewItemModal .view-item-information-value,
    html[data-theme="dark"] #viewItemModal .view-item-stock-stat-value,
    html[data-theme="dark"] #viewItemModal .view-item-movement-quantity {
        color: #f8fafc;
    }
    html[data-theme="dark"] #viewItemModal .view-item-information-row,
    html[data-theme="dark"] #viewItemModal .view-item-information-column + .view-item-information-column {
        border-color: rgba(148, 163, 184, 0.22);
    }
    html[data-theme="dark"] #viewItemModal .view-item-information-label,
    html[data-theme="dark"] #viewItemModal .view-item-stock-stat-label,
    html[data-theme="dark"] #viewItemModal .view-item-stock-stat-value small,
    html[data-theme="dark"] #viewItemModal .view-item-stock-number {
        color: #94a3b8;
    }
    html[data-theme="dark"] #viewItemModal .view-item-movement-type {
        color: #fca5a5;
    }
    @media (max-width: 640px) {
        .view-item-stock-stats {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .view-item-information-grid {
            grid-template-columns: minmax(0, 1fr);
        }
        .view-item-information-column {
            padding-right: 0;
        }
        .view-item-information-column + .view-item-information-column {
            padding: 0;
            border-left: 0;
        }
        .view-item-information-row {
            grid-template-columns: minmax(110px, 1fr) minmax(0, 1.2fr);
        }
    }
    .inventory-modal-preview,
    .inventory-modal-summary-row {
        display: grid;
        gap: 10px;
        margin-top: 14px;
    }
    .inventory-modal-preview {
        padding: 16px;
        border-radius: 18px;
        background: #f8fafc;
        border: 1px solid rgba(112, 19, 27, 0.1);
    }
    .inventory-modal-preview .preview-row,
    .inventory-modal-summary-card {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
    }
    .inventory-modal-preview .preview-label,
    .inventory-modal-summary-card .summary-label {
        color: #475569;
        font-size: 13px;
        font-weight: 700;
    }
    .inventory-modal-preview .preview-row strong,
    .inventory-modal-summary-card .summary-value {
        color: #111827;
        font-size: 14px;
        font-weight: 900;
    }
    .form-note {
        display: block;
        margin-top: 6px;
        font-size: 12px;
        color: #6b7280;
        line-height: 1.4;
    }
    .inventory-modal-summary-row {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .inventory-modal-summary-card {
        padding: 14px 16px;
        border-radius: 16px;
        background: #ffffff;
        border: 1px solid rgba(112, 19, 27, 0.12);
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
    }
    .history-summary-panel {
        display: grid;
        gap: 12px;
        padding: 16px;
        border-radius: 16px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        background: #ffffff;
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
    }
    .history-summary-title {
        font-size: 13px;
        font-weight: 900;
        color: #70131B;
        text-transform: uppercase;
        letter-spacing: 0.06em;
    }
    .history-summary-copy {
        font-size: 13px;
        line-height: 1.5;
        color: #475569;
    }
    .inventory-history-list {
        display: grid;
        gap: 14px;
    }
    .history-card {
        padding: 16px;
        border-radius: 18px;
        background: #ffffff;
        border: 1px solid rgba(112, 19, 27, 0.12);
        box-shadow: 0 12px 20px rgba(15, 23, 42, 0.06);
    }
    .history-card-head {
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 10px;
    }
    .history-card-type {
        display: inline-flex;
        align-items: center;
        padding: 6px 12px;
        border-radius: 999px;
        background: #f8fafc;
        color: #70131B;
        font-size: 12px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.02em;
    }
    .history-card-body {
        display: grid;
        gap: 8px;
    }
    .history-card-quantity {
        color: #111827;
        font-size: 16px;
        font-weight: 800;
    }
    .history-card-stock,
    .history-card-note,
    .history-card-meta {
        color: #475569;
        font-size: 13px;
        line-height: 1.4;
    }
    .history-card-meta {
        font-weight: 700;
    }
    .inventory-modal-copy {
        margin: 6px 0 0;
        color: #ffffff !important;
        font-size: 13px;
        font-weight: 700;
        line-height: 1.45;
    }
    #itemModal .inventory-modal-body {
        padding: clamp(16px, 2.6vw, 26px);
        overflow-y: auto;
        min-height: 0;
        background: linear-gradient(180deg, #fffdfb 0%, #fff8f2 100%);
        overscroll-behavior: contain;
    }
    .modal-form-grid { 
        display: grid; 
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); 
        gap: clamp(14px, 2vw, 22px);
        align-items: start;
    }
    #itemModal .modal-form-panel {
        border: 1px solid rgba(112, 19, 27, 0.15);
        border-radius: clamp(12px, 1.8vw, 16px);
        background: linear-gradient(180deg, #ffffff 0%, #fffaf7 100%);
        padding: clamp(14px, 2vw, 18px);
        min-width: 0;
        box-shadow:
            inset 0 1px 0 rgba(255,255,255,0.82),
            0 8px 18px rgba(112, 19, 27, 0.05);
    }
    .modal-panel-title {
        margin: 0 0 16px;
        font-size: 15px;
        font-weight: 800;
        color: #70131B;
        line-height: 1.3;
    }
    #itemModal .form-group {
        margin-bottom: 14px;
        display: flex;
        flex-direction: column;
        border: 1px solid rgba(112, 19, 27, 0.15);
        background: linear-gradient(180deg, #ffffff 0%, #fffaf7 100%);
        border-radius: 12px;
        padding: 11px 12px;
        box-shadow:
            inset 0 1px 0 rgba(255,255,255,0.82),
            0 8px 18px rgba(112, 19, 27, 0.05);
    }
    .form-group label {
        display: block;
        margin-bottom: 4px;
        font-size: 0.74rem;
        font-weight: 700;
        color: #6b7280;
        text-transform: uppercase;
        letter-spacing: 0.06em;
    }
    #itemModal .form-control,
    #itemModal .form-select {
        width: 100%;
        min-height: 38px;
        padding: 8px 0 4px;
        border-radius: 0;
        border: 0;
        border-bottom: 1px solid #d9c8cd;
        color: #111827;
        background: transparent;
        box-shadow: none;
        font-weight: 700;
        transition: color .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    #itemModal .form-control:focus,
    #itemModal .form-select:focus {
        outline: none;
        border: 0;
        border-bottom: 1px solid #8f2230;
        background: transparent;
        box-shadow: none;
    }
    #itemModal .form-control[type="date"],
    #itemModal .form-control[type="number"],
    #itemModal .form-control[type="text"],
    #itemModal .form-select,
    #itemModal select.form-control {
        appearance: auto;
        -webkit-appearance: auto;
    }
    .form-control::placeholder {
        color: #6b7280;
        font-weight: 600;
    }

    .inventory-category-wrap,
    .inventory-medicine-type-wrap,
    .inventory-unit-wrap,
    .inventory-dispensing-unit-wrap {
        position: relative;
    }

    .inventory-category-select,
    .inventory-medicine-type-select,
    .inventory-unit-select,
    .inventory-dispensing-unit-select {
        position: absolute;
        width: 1px !important;
        height: 1px !important;
        opacity: 0;
        pointer-events: none;
        padding: 0 !important;
        border: 0 !important;
        margin: 0 !important;
    }

    .inventory-category-display,
    .inventory-medicine-type-display,
    .inventory-unit-display,
    .inventory-dispensing-unit-display {
        width: 100%;
        min-height: 52px;
        padding: 14px 52px 14px 16px;
        border: 1px solid rgba(127, 29, 29, 0.22);
        border-radius: 18px;
        font-size: 14px;
        color: #111111;
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.10), transparent 36%),
            linear-gradient(180deg, #ffffff 0%, #fff8f6 100%);
        box-shadow:
            0 12px 22px rgba(15, 23, 42, 0.08),
            inset 0 1px 0 rgba(255,255,255,0.86);
        cursor: pointer;
        font-weight: 700;
        text-align: left;
        transition: all 0.2s ease;
    }

    .inventory-category-display:hover,
    .inventory-medicine-type-display:hover,
    .inventory-unit-display:hover,
    .inventory-dispensing-unit-display:hover {
        border-color: rgba(139, 0, 0, 0.34);
        box-shadow:
            0 14px 24px rgba(15, 23, 42, 0.10),
            0 8px 18px rgba(139, 0, 0, 0.05),
            inset 0 1px 0 rgba(255,255,255,0.90);
        transform: translateY(-1px);
    }

    .inventory-category-display.is-open,
    .inventory-category-display:focus,
    .inventory-medicine-type-display.is-open,
    .inventory-medicine-type-display:focus,
    .inventory-unit-display.is-open,
    .inventory-unit-display:focus,
    .inventory-dispensing-unit-display.is-open,
    .inventory-dispensing-unit-display:focus {
        outline: none;
        border-color: #8B0000;
        box-shadow:
            0 0 0 4px rgba(139, 0, 0, 0.06),
            0 14px 24px rgba(139, 0, 0, 0.10),
            inset 0 1px 0 rgba(255,255,255,0.88);
    }

    .inventory-category-wrap::after,
    .inventory-medicine-type-wrap::after,
    .inventory-unit-wrap::after,
    .inventory-dispensing-unit-wrap::after {
        content: "";
        position: absolute;
        top: 26px;
        right: 18px;
        width: 10px;
        height: 10px;
        border-right: 2px solid #8B0000;
        border-bottom: 2px solid #8B0000;
        transform: translateY(-65%) rotate(45deg);
        pointer-events: none;
        transition: transform 0.18s ease;
    }

    .inventory-category-wrap::before,
    .inventory-medicine-type-wrap::before,
    .inventory-unit-wrap::before,
    .inventory-dispensing-unit-wrap::before {
        content: "";
        position: absolute;
        top: 26px;
        right: 42px;
        transform: translateY(-50%);
        width: 1px;
        height: 24px;
        background: rgba(148, 163, 184, 0.24);
        pointer-events: none;
    }

    .inventory-category-wrap.is-open::after,
    .inventory-medicine-type-wrap.is-open::after,
    .inventory-unit-wrap.is-open::after,
    .inventory-dispensing-unit-wrap.is-open::after {
        transform: translateY(-20%) rotate(225deg);
    }

    .inventory-unit-search-row { display: flex; align-items: center; gap: 8px; min-width: 0; }
    .inventory-unit-search-row input { flex: 1; min-width: 0; }
    .inventory-add-unit-btn {
        flex: 0 0 auto; min-height: 40px; padding: 0 10px; border: 1px solid #8b1022;
        border-radius: 8px; background: #801725; color: #fff; font: inherit;
        font-size: 12px; font-weight: 700; cursor: pointer; white-space: nowrap;
    }
    .inventory-add-unit-btn, .inventory-unit-sweep-btn {
        position: relative; isolation: isolate; overflow: hidden;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease;
    }
    .inventory-add-unit-btn::before, .inventory-unit-sweep-btn::before {
        content: ''; position: absolute; inset: -35% auto -35% -90%; width: 65%;
        background: linear-gradient(105deg, transparent, rgba(255, 251, 196, .85), transparent);
        transform: skewX(-18deg); pointer-events: none; z-index: -1;
    }
    .inventory-add-unit-btn:hover, .inventory-add-unit-btn:focus-visible {
        background: #facc15; border-color: #facc15; color: #70131b;
    }
    .inventory-add-unit-btn:is(:hover, :focus-visible)::before,
    .inventory-unit-sweep-btn:not(:disabled):is(:hover, :focus-visible)::before {
        animation: inventory-add-unit-sweep 650ms ease-out;
    }
    @keyframes inventory-add-unit-sweep { from { left: -90%; } to { left: 150%; } }
    @media (prefers-reduced-motion: reduce) {
        .inventory-add-unit-btn, .inventory-unit-sweep-btn { transition: none; }
        .inventory-add-unit-btn:is(:hover, :focus-visible)::before,
        .inventory-unit-sweep-btn:is(:hover, :focus-visible)::before { animation: none; }
    }
    .inventory-unit-dialog {
        width: min(400px, calc(100vw - 24px)); max-height: calc(100dvh - 32px);
        padding: 0; margin: auto; overflow: auto; border: 1px solid #e4c8ce;
        border-radius: 18px; background: #fff; color: #0f172a;
        box-shadow: 0 24px 70px rgba(0,0,0,.3);
    }
    .inventory-unit-dialog[open] { animation: inventory-unit-popup .18s ease-out; }
    .inventory-unit-dialog::backdrop { background: rgba(15,23,42,.6); backdrop-filter: blur(3px); }
    .inventory-unit-dialog-body { display: grid; gap: 9px; padding: 22px 20px; }
    .inventory-unit-dialog-title { margin: 0 0 9px; font-size: 18px; font-weight: 700; color: #0f172a; }
    .inventory-unit-dialog-body label { font-size: 12px; font-weight: 800; }
    .inventory-unit-dialog-body input { width: 100%; box-sizing: border-box; min-height: 44px; padding: 10px 12px; border: 1px solid #d9bdc4; border-radius: 9px; background: #fff; color: #0f172a; font: inherit; }
    #inventoryUnitDialog #inventoryUnitName, #inventoryMedicineTypeDialog #inventoryMedicineTypeName { font-size: 13px; }
    #inventoryUnitDialog #inventoryUnitName::placeholder, #inventoryMedicineTypeDialog #inventoryMedicineTypeName::placeholder { font-size: 12px; color: #94a3b8; }
    .inventory-unit-dialog-body input:focus-visible { outline: 2px solid #facc15; outline-offset: 2px; }
    .inventory-unit-error { margin: 0; color: #b91c1c; font-size: 12px; line-height: 1.5; }
    .inventory-unit-error[hidden] { display: none; }
    .inventory-unit-dialog-actions { display: flex; justify-content: flex-end; gap: 10px; padding: 14px 20px; border-top: 1px solid #ead3d7; }
    .inventory-unit-dialog-actions button { min-height: 40px; padding: 0 20px; border: 1px solid #d9bdc4; border-radius: 9px; background: #fff; color: #70131b; font: inherit; font-size: 13px; font-weight: 700; cursor: pointer; }
    .inventory-unit-dialog-actions button[type="submit"] { background: #801725; border-color: #801725; color: #fff; }
    .inventory-unit-dialog-actions button:hover:not(:disabled), .inventory-unit-dialog-actions button:focus-visible { background: #facc15; border-color: #facc15; color: #70131b; }
    .inventory-unit-dialog button:disabled { opacity: .65; cursor: wait; }
    html[data-theme="dark"] .inventory-unit-dialog { background: #111827; border-color: #594930; color: #f8fafc; color-scheme: dark; }
    html[data-theme="dark"] .inventory-unit-dialog-title { color: #f8fafc; }
    html[data-theme="dark"] .inventory-unit-dialog-body input { background: #1e293b; border-color: #475569; color: #f8fafc; }
    html[data-theme="dark"] .inventory-unit-dialog-actions { border-color: #475569; }
    html[data-theme="dark"] .inventory-unit-dialog-actions button[type="button"] { background: #1e293b; border-color: #475569; color: #e2e8f0; }
    html[data-theme="dark"] .inventory-unit-dialog-actions button:hover:not(:disabled), html[data-theme="dark"] .inventory-unit-dialog-actions button:focus-visible { background: #facc15; color: #70131b; }
    html[data-theme="dark"] .inventory-unit-error { color: #fda4af; }
    @keyframes inventory-unit-popup { from { opacity: 0; transform: translateY(10px) scale(.97); } to { opacity: 1; transform: none; } }
    @media (prefers-reduced-motion: reduce) { .inventory-unit-dialog[open] { animation: none; } }

    .inventory-category-menu,
    .inventory-medicine-type-menu,
    .inventory-unit-menu,
    .inventory-dispensing-unit-menu {
        position: absolute;
        top: calc(100% + 10px);
        left: 0;
        right: 0;
        display: none;
        gap: 10px;
        padding: 14px;
        border-radius: 18px;
        border: 1px solid rgba(139, 0, 0, 0.12);
        background: rgba(255, 255, 255, 0.98);
        box-shadow: 0 18px 34px rgba(15, 23, 42, 0.14);
        z-index: 80;
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
        max-height: 260px;
        overflow: hidden;
    }

    .inventory-category-wrap.is-open .inventory-category-menu,
    .inventory-medicine-type-wrap.is-open .inventory-medicine-type-menu,
    .inventory-unit-wrap.is-open .inventory-unit-menu,
    .inventory-dispensing-unit-wrap.is-open .inventory-dispensing-unit-menu {
        display: grid;
    }

    .inventory-medicine-type-menu.is-open,
    .inventory-unit-menu.is-open,
    .inventory-dispensing-unit-menu.is-open {
        display: grid;
    }

    #itemModal .inventory-medicine-type-wrap.is-open .inventory-medicine-type-menu,
    #itemModal .inventory-unit-wrap.is-open .inventory-unit-menu,
    #itemModal .inventory-dispensing-unit-wrap.is-open .inventory-dispensing-unit-menu,
    body > .inventory-medicine-type-menu.is-open,
    body > .inventory-unit-menu.is-open,
    body > .inventory-dispensing-unit-menu.is-open {
        position: fixed;
        right: auto;
        z-index: 2200;
        width: min(460px, calc(100vw - 24px));
        max-height: min(420px, calc(100vh - 24px));
    }

    .inventory-medicine-type-search,
    .inventory-unit-search,
    .inventory-dispensing-unit-search {
        width: 100%;
        min-height: 44px;
        padding: 12px 14px;
        border-radius: 14px;
        border: 1px solid rgba(127, 29, 29, 0.18);
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.08), transparent 36%),
            linear-gradient(180deg, #ffffff 0%, #fff8f6 100%);
        color: #111111;
        font-size: 13px;
        font-weight: 700;
        outline: none;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.86);
    }

    .inventory-medicine-type-search::placeholder,
    .inventory-unit-search::placeholder,
    .inventory-dispensing-unit-search::placeholder {
        color: #6b7280;
        font-weight: 700;
    }

    .inventory-medicine-type-search:focus,
    .inventory-unit-search:focus,
    .inventory-dispensing-unit-search:focus {
        border-color: #8B0000;
        box-shadow:
            0 0 0 3px rgba(139, 0, 0, 0.06),
            inset 0 1px 0 rgba(255,255,255,0.88);
    }

    .inventory-medicine-type-options,
    .inventory-unit-options,
    .inventory-dispensing-unit-options {
        display: grid;
        gap: 10px;
        max-height: 248px;
        overflow-y: auto;
        padding-right: 2px;
    }

    .inventory-category-option,
    .inventory-medicine-type-option,
    .inventory-unit-option,
    .inventory-dispensing-unit-option {
        width: 100%;
        border: 1px solid rgba(148, 163, 184, 0.22);
        background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        color: #1e293b;
        border-radius: 999px;
        padding: 12px 14px;
        font-size: 13px;
        font-weight: 800;
        text-align: left;
        cursor: pointer;
        transition: all 0.18s ease;
        box-shadow:
            0 12px 22px rgba(15, 23, 42, 0.08),
            inset 0 1px 0 rgba(255,255,255,0.82);
    }

    .inventory-category-option:hover,
    .inventory-category-option.is-selected,
    .inventory-medicine-type-option:hover,
    .inventory-medicine-type-option.is-selected,
    .inventory-unit-option:hover,
    .inventory-unit-option.is-selected,
    .inventory-dispensing-unit-option:hover,
    .inventory-dispensing-unit-option.is-selected {
        transform: translateY(-1px);
        border-color: #8B0000;
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #facc15;
        box-shadow: 0 12px 20px rgba(139, 0, 0, 0.16);
    }

    .inventory-medicine-type-empty,
    .inventory-unit-empty,
    .inventory-dispensing-unit-empty {
        display: none;
        padding: 12px 14px;
        border-radius: 14px;
        border: 1px dashed rgba(127, 29, 29, 0.20);
        color: #6b7280;
        background: rgba(255, 255, 255, 0.76);
        font-size: 12px;
        font-weight: 800;
        text-align: center;
    }

    .inventory-medicine-type-menu.is-filter-empty .inventory-medicine-type-empty,
    .inventory-unit-menu.is-filter-empty .inventory-unit-empty {
        display: block;
    }

    .inventory-dispensing-unit-menu.is-filter-empty .inventory-dispensing-unit-empty {
        display: block;
    }

    .inventory-unit-group-label,
    .inventory-dispensing-unit-group-label {
        margin: 4px 2px -2px;
        color: #70131B;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.06em;
        text-transform: uppercase;
    }

    .inventory-unit-cell {
        max-width: 112px;
        min-width: 0;
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .inventory-unit-pill {
        display: inline-flex;
        max-width: 100%;
        align-items: center;
        min-height: 26px;
        padding: 4px 9px;
        border-radius: 999px;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        color: #9a3412 !important;
        font-size: 12px;
        font-weight: 900;
        line-height: 1.2;
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .inventory-unit-note {
        display: block;
        max-width: 100%;
        margin-top: 5px;
        color: #64748b !important;
        font-size: 11px;
        font-weight: 700;
        line-height: 1.35;
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .inventory-subgroup {
        display: none;
        border-left: 3px solid #8B0000;
        padding-left: 15px;
        margin-top: 8px;
        margin-bottom: 4px;
    }
    #itemModal .inventory-subgroup .form-group {
        background: rgba(255, 255, 255, 0.52);
    }
    #itemModal #iDispensingQuantityEquation[hidden] { display: none !important; }
    #itemModal :is(#iDispensingQuantityEquation, #iDispensingQuantityHelp) { color: var(--inventory-field-label, #334155); }
    #itemModal #iDispensingQuantityEquation { font-weight: 800; }
    .inventory-inline-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }
    .inventory-date-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
        align-items: start;
    }
    #medicineExpiryField {
        display: none;
    }
    #itemModal form {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
        min-height: 0;
    }
    .modal-actions-row {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
        margin: 0;
        padding: 18px clamp(18px, 2.2vw, 26px);
        background: transparent;
        border-top: none;
        flex: 0 0 auto;
    }
    .modal-actions-row .btn-add,
    .modal-actions-row .inventory-btn-cancel {
        border-radius: 8px;
        min-height: 46px;
        padding: 11px 20px;
    }
    .inventory-modal-close {
        width: 40px;
        height: 40px;
        min-width: 40px;
        min-height: 40px;
        padding: 0;
        border-radius: 999px;
        flex: 0 0 40px;
        margin-left: auto;
    }
    .inventory-modal-close svg {
        width: 18px;
        height: 18px;
        stroke-width: 2.2;
    }

    @media (max-width: 980px) {
        #itemModal .modal-box {
            width: min(100%, 760px);
        }

        .modal-form-grid {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 760px) {
        .modal-overlay {
            align-items: stretch;
            padding: 10px;
        }

        #itemModal .modal-box {
            width: 100%;
            max-height: calc(100dvh - 20px);
            border-radius: 14px !important;
        }

        #itemModal .inventory-modal-head {
            align-items: flex-start;
            gap: 12px;
        }

        .inventory-inline-grid {
            grid-template-columns: 1fr;
        }

        .inventory-date-grid {
            grid-template-columns: 1fr;
        }

    #itemModal .inventory-modal-body {
        padding: 14px;
    }

    #itemModal .inventory-modal-head {
        background: linear-gradient(135deg, #70131B, #8f2230);
        border-bottom: 1px solid rgba(255, 255, 255, 0.12);
    }

    #itemModal .inventory-modal-close {
        position: absolute;
        top: 16px;
        right: 16px;
        width: 40px;
        height: 40px;
        min-width: 40px;
        min-height: 40px;
        padding: 0;
        margin-left: 0;
        border-radius: 999px;
        border: 1px solid #8f2230;
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.12),
            0 10px 22px rgba(112, 19, 27, 0.20);
        transition: color .08s linear, transform .18s ease, box-shadow .18s ease, border-color .18s ease;
        z-index: 2;
    }

    #itemModal .inventory-modal-close svg {
        width: 18px;
        height: 18px;
        stroke-width: 2.2;
        position: relative;
        z-index: 1;
    }

    #itemModal .inventory-modal-close::after {
        content: "";
        position: absolute;
        inset: 0;
        background:
            linear-gradient(120deg,
                rgba(255, 248, 196, 0) 0%,
                rgba(255, 239, 181, 0.14) 22%,
                rgba(255, 239, 181, 0.52) 48%,
                rgba(255, 239, 181, 0.14) 72%,
                rgba(255, 248, 196, 0) 100%);
        transform: translateX(-135%);
        transition: transform 1.5s ease;
        pointer-events: none;
        z-index: 0;
    }

    #itemModal .inventory-modal-close:hover {
        border-color: #facc15;
        transform: translateY(-1px);
        background: linear-gradient(90deg, #8f2230 0 50%, #70131b 50% 100%);
        background-size: 205% 100%;
        background-position: 0 0;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(112, 19, 27, 0.16);
    }

    #itemModal .inventory-modal-close:hover::after {
        transform: translateX(135%);
    }

        #itemModal .form-group {
            padding: 10px;
        }

        .modal-actions-row {
            position: static;
            margin: 18px 0 0;
            padding: 12px 14px 0;
            background: transparent;
            border-top: none;
            backdrop-filter: none;
            -webkit-backdrop-filter: none;
        }
    }

    @media (max-width: 420px) {
        .modal-overlay {
            padding: 0;
        }

        #itemModal .modal-box {
            max-height: 100dvh;
            border-radius: 0 !important;
            border-left: 0 !important;
            border-right: 0 !important;
        }

        .inventory-modal-title {
            font-size: 16px;
        }

        .inventory-modal-copy {
            font-size: 12px;
        }

        .inventory-category-display,
        .inventory-medicine-type-display {
            min-height: 48px;
            padding-top: 12px;
            padding-bottom: 12px;
        }
    }

    html[data-theme="dark"] .inventory-page-title {
        color: #ffffff;
        border-bottom-color: rgba(143, 34, 48, 0.70);
        background: transparent;
        box-shadow: none;
    }

    html[data-theme="dark"] .inventory-page-description {
        color: #cbd5e1;
    }

    html[data-theme="dark"] .controls {
        border-bottom-color: rgba(143, 34, 48, 0.70);
        background: linear-gradient(135deg, rgba(112, 19, 27, 0.68) 0%, rgba(86, 16, 26, 0.64) 48%, rgba(44, 14, 18, 0.72) 100%);
        box-shadow: 0 16px 28px rgba(0, 0, 0, 0.22);
    }

    html[data-theme="dark"] .inventory-search-input {
        background: transparent !important;
        color: #ffffff;
        border-bottom-color: rgba(143, 34, 48, 0.92);
        box-shadow: none !important;
    }

    html[data-theme="dark"] .inventory-search-input::placeholder {
        color: #e5e7eb;
    }

    html[data-theme="dark"] .inventory-summary-card::before {
        background: #facc15;
    }

    html[data-theme="dark"] .inventory-filter-btn {
        background: rgba(15, 23, 42, 0.92);
        color: #f8fafc;
        border-color: rgba(250, 204, 21, 0.18);
    }
    html[data-theme="dark"] .inventory-filter-btn:hover,
    html[data-theme="dark"] .inventory-filter-btn.is-active {
        background: #facc15;
        color: #111827;
        border-color: #facc15;
    }

    @media (max-width: 920px) {
        .controls {
            flex-direction: column;
            align-items: stretch;
            border-radius: 0 0 18px 18px;
        }

        .inventory-toolbar-actions {
            width: 100%;
            justify-content: stretch;
            margin-left: 0;
        }

        .inventory-summary-head {
            align-items: stretch;
        }

        .inventory-search-shell {
            width: 100%;
        }

        .inventory-search-wrap,
        .inventory-search-shell.is-open .inventory-search-wrap {
            width: 100%;
            flex: 1 1 100%;
        }

        .btn-add {
            width: 100%;
        }
    }

    html[data-theme="dark"] #restockModal .modal-box,
    html[data-theme="dark"] #issueModal .modal-box,
    html[data-theme="dark"] #historyModal .modal-box {
        background: rgba(17, 24, 39, 0.96) !important;
        border-left: 1px solid rgba(143, 34, 48, 0.36) !important;
        border-right: 1px solid rgba(143, 34, 48, 0.36) !important;
        border-top: 4px solid #facc15 !important;
        border-bottom: 4px solid #facc15 !important;
    }
    html[data-theme="dark"] #itemModal .modal-box {
        background: rgba(17, 24, 39, 0.96) !important;
        border-left: 1px solid rgba(143, 34, 48, 0.36) !important;
        border-right: 1px solid rgba(143, 34, 48, 0.36) !important;
        border-top: 4px solid #facc15 !important;
        border-bottom: 4px solid #facc15 !important;
        box-shadow:
            0 22px 38px rgba(0, 0, 0, 0.42),
            0 0 0 1px rgba(250, 204, 21, 0.06);
    }

    html[data-theme="dark"] .inventory-actions-menu {
        background: rgba(15, 23, 42, 0.97);
        border-color: rgba(250, 204, 21, 0.14);
        box-shadow: 0 20px 50px rgba(0, 0, 0, 0.42);
    }
    html[data-theme="dark"] .inventory-actions-menu-item {
        background: rgba(30, 41, 59, 0.92);
        color: #f1f5f9;
        border-color: rgba(148, 163, 184, 0.16);
    }
    html[data-theme="dark"] .inventory-actions-menu-item:hover {
        background: #facc15;
        color: #111827;
        border-color: #facc15;
    }
    html[data-theme="dark"] .inventory-actions-menu-item.btn-delete {
        background: rgba(127, 29, 29, 0.42);
        color: #fca5a5;
        border-color: rgba(248, 113, 113, 0.22);
    }
    html[data-theme="dark"] .inventory-actions-menu-item.btn-delete:hover {
        background: #dc2626;
        color: #ffffff;
        border-color: #dc2626;
    }

    html[data-theme="dark"] #itemModal .inventory-modal-head {
        background: #4d0d17;
        border-bottom-color: rgba(250, 204, 21, 0.2);
    }

    html[data-theme="dark"] .inventory-modal-title,
    html[data-theme="dark"] .modal-panel-title {
        color: #ffffff !important;
    }

    html[data-theme="dark"] .inventory-modal-copy {
        color: rgba(255, 255, 255, 0.8);
    }

    html[data-theme="dark"] #itemModal .modal-form-panel {
        background: rgba(15, 23, 42, 0.78);
        border-color: rgba(250, 204, 21, 0.16);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, 0.04),
            0 10px 22px rgba(0, 0, 0, 0.24);
    }

    html[data-theme="dark"] .modal-actions-row {
        background: rgba(15, 23, 42, 0.92);
        border-top-color: rgba(250, 204, 21, 0.16);
    }

    html[data-theme="dark"] #itemModal .form-group {
        background: rgba(31, 41, 55, 0.9);
        border-color: rgba(148, 163, 184, 0.26);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, 0.04),
            0 8px 18px rgba(0, 0, 0, 0.18);
    }

    html[data-theme="dark"] #itemModal .form-group label {
        color: #ffffff !important;
    }

    html[data-theme="dark"] #itemModal .form-control,
    html[data-theme="dark"] #itemModal .form-select,
    html[data-theme="dark"] #itemModal .form-control option {
        background: transparent;
        color: #ffffff !important;
        border-color: rgba(148, 163, 184, 0.36);
    }

    html[data-theme="dark"] #itemModal .form-control::placeholder {
        color: #94a3b8;
    }

    html[data-theme="dark"] .inventory-category-display,
    html[data-theme="dark"] .inventory-medicine-type-display,
    html[data-theme="dark"] .inventory-unit-display,
    html[data-theme="dark"] .inventory-dispensing-unit-display {
        color: #f8fafc !important;
        border-color: rgba(250, 204, 21, 0.16);
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.08), transparent 36%),
            linear-gradient(180deg, rgba(40, 26, 26, 0.98) 0%, rgba(23, 23, 23, 0.98) 100%);
        box-shadow:
            0 12px 22px rgba(0, 0, 0, 0.22),
            inset 0 1px 0 rgba(255,255,255,0.05);
    }

    #itemModal .modal-actions-row .btn-add:hover,
    #itemModal .modal-actions-row .btn-add:focus-visible {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #111827 !important;
    }

    html[data-theme="dark"] .inventory-unit-display,
    html[data-theme="dark"] .inventory-unit-display *,
    html[data-theme="dark"] .inventory-dispensing-unit-display,
    html[data-theme="dark"] .inventory-dispensing-unit-display * {
        color: #ffffff !important;
        opacity: 1 !important;
    }

    html[data-theme="dark"] .inventory-category-display:hover,
    html[data-theme="dark"] .inventory-category-display:focus,
    html[data-theme="dark"] .inventory-category-display.is-open,
    html[data-theme="dark"] .inventory-medicine-type-display:hover,
    html[data-theme="dark"] .inventory-medicine-type-display:focus,
    html[data-theme="dark"] .inventory-medicine-type-display.is-open,
    html[data-theme="dark"] .inventory-unit-display:hover,
    html[data-theme="dark"] .inventory-unit-display:focus,
    html[data-theme="dark"] .inventory-unit-display.is-open,
    html[data-theme="dark"] .inventory-dispensing-unit-display:hover,
    html[data-theme="dark"] .inventory-dispensing-unit-display:focus,
    html[data-theme="dark"] .inventory-dispensing-unit-display.is-open {
        border-color: #facc15;
        box-shadow:
            0 0 0 4px rgba(250, 204, 21, 0.14),
            0 14px 24px rgba(0, 0, 0, 0.26),
            inset 0 1px 0 rgba(255,255,255,0.06);
    }

    html[data-theme="dark"] .inventory-category-wrap::after,
    html[data-theme="dark"] .inventory-medicine-type-wrap::after,
    html[data-theme="dark"] .inventory-unit-wrap::after,
    html[data-theme="dark"] .inventory-dispensing-unit-wrap::after {
        border-right-color: #facc15;
        border-bottom-color: #facc15;
    }

    html[data-theme="dark"] .inventory-category-wrap::before,
    html[data-theme="dark"] .inventory-medicine-type-wrap::before,
    html[data-theme="dark"] .inventory-unit-wrap::before,
    html[data-theme="dark"] .inventory-dispensing-unit-wrap::before {
        background: rgba(250, 204, 21, 0.18);
    }

    html[data-theme="dark"] .inventory-category-menu,
    html[data-theme="dark"] .inventory-medicine-type-menu,
    html[data-theme="dark"] .inventory-unit-menu,
    html[data-theme="dark"] .inventory-dispensing-unit-menu,
    html[data-theme="dark"] body > .inventory-medicine-type-menu,
    html[data-theme="dark"] body > .inventory-unit-menu,
    html[data-theme="dark"] body > .inventory-dispensing-unit-menu {
        background: rgba(18, 18, 18, 0.96);
        border-color: rgba(250, 204, 21, 0.14);
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.34);
    }

    html[data-theme="dark"] .inventory-medicine-type-search,
    html[data-theme="dark"] .inventory-unit-search,
    html[data-theme="dark"] .inventory-dispensing-unit-search {
        color: #f8fafc;
        border-color: rgba(250, 204, 21, 0.16);
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.08), transparent 36%),
            linear-gradient(180deg, rgba(40, 26, 26, 0.98) 0%, rgba(23, 23, 23, 0.98) 100%);
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.05);
    }

    html[data-theme="dark"] .inventory-medicine-type-search::placeholder,
    html[data-theme="dark"] .inventory-unit-search::placeholder,
    html[data-theme="dark"] .inventory-dispensing-unit-search::placeholder {
        color: rgba(248, 250, 252, 0.62);
    }

    html[data-theme="dark"] .inventory-medicine-type-search:focus,
    html[data-theme="dark"] .inventory-unit-search:focus,
    html[data-theme="dark"] .inventory-dispensing-unit-search:focus {
        border-color: #facc15;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.14),
            inset 0 1px 0 rgba(255,255,255,0.06);
    }

    html[data-theme="dark"] .inventory-category-option,
    html[data-theme="dark"] .inventory-medicine-type-option,
    html[data-theme="dark"] .inventory-unit-option,
    html[data-theme="dark"] .inventory-dispensing-unit-option {
        color: #f8fafc !important;
        border-color: rgba(250, 204, 21, 0.14);
        background: linear-gradient(180deg, rgba(40, 26, 26, 0.98) 0%, rgba(23, 23, 23, 0.98) 100%);
        box-shadow:
            0 12px 22px rgba(0, 0, 0, 0.22),
            inset 0 1px 0 rgba(255,255,255,0.04);
    }

    html[data-theme="dark"] .inventory-category-option:hover,
    html[data-theme="dark"] .inventory-category-option.is-selected,
    html[data-theme="dark"] .inventory-medicine-type-option:hover,
    html[data-theme="dark"] .inventory-medicine-type-option.is-selected,
    html[data-theme="dark"] .inventory-unit-option:hover,
    html[data-theme="dark"] .inventory-unit-option.is-selected,
    html[data-theme="dark"] .inventory-dispensing-unit-option:hover,
    html[data-theme="dark"] .inventory-dispensing-unit-option.is-selected {
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #facc15 !important;
        border-color: rgba(250, 204, 21, 0.28);
    }

    html[data-theme="dark"] .inventory-medicine-type-empty,
    html[data-theme="dark"] .inventory-unit-empty,
    html[data-theme="dark"] .inventory-dispensing-unit-empty {
        color: #f8fafc;
        border-color: rgba(250, 204, 21, 0.18);
        background: rgba(255, 255, 255, 0.06);
    }

    html[data-theme="dark"] .inventory-unit-group-label,
    html[data-theme="dark"] .inventory-dispensing-unit-group-label {
        color: #facc15;
    }

    html[data-theme="dark"] #medicineFields,
    html[data-theme="dark"] #medicineExpiryField {
        border-left-color: #facc15 !important;
    }

    html[data-theme="dark"] table td,
    html[data-theme="dark"] table td div,
    html[data-theme="dark"] table td small,
    html[data-theme="dark"] table td span:not(.status),
    html[data-theme="dark"] table td[style],
    html[data-theme="dark"] table td div[style],
    html[data-theme="dark"] table td small[style] {
        color: #ffffff !important;
    }

    html[data-theme="dark"] .btn-edit {
        background: linear-gradient(180deg, rgba(51, 65, 85, 0.92) 0%, rgba(30, 41, 59, 0.96) 100%);
        color: #f8fafc;
        border-color: rgba(250, 204, 21, 0.18);
        box-shadow: 0 10px 20px rgba(0, 0, 0, 0.26);
    }

    html[data-theme="dark"] .btn-edit:hover {
        background: #facc15;
        color: #111827;
        border-color: #facc15;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 12px 24px rgba(0, 0, 0, 0.30);
    }

    html[data-theme="dark"] .btn-delete {
        background: linear-gradient(180deg, rgba(127, 29, 29, 0.92) 0%, rgba(69, 10, 10, 0.96) 100%);
        color: #fee2e2;
        border-color: rgba(248, 113, 113, 0.22);
        box-shadow: 0 10px 20px rgba(0, 0, 0, 0.28);
    }

    html[data-theme="dark"] .btn-delete:hover {
        background: #dc2626;
        color: #ffffff;
        border-color: #dc2626;
        box-shadow:
            0 0 0 3px rgba(248, 113, 113, 0.18),
            0 12px 24px rgba(0, 0, 0, 0.32);
    }

    /* --- Restock modal header — two-column layout with big frames on the right --- */
    #restockModal .inventory-modal-head,
    #issueModal .inventory-modal-head {
        align-items: stretch;
        gap: 16px;
        position: static;
    }
    #historyModal .inventory-modal-head {
        align-items: stretch;
        gap: 16px;
    }
    .restock-head-right {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 10px;
        flex: 0 0 auto;
    }
    .restock-stock-frames {
        display: flex;
        gap: 10px;
        flex: 1 1 auto;
        align-items: stretch;
    }
    #restockModal .restock-stock-frames,
    #issueModal .restock-stock-frames {
        display: none;
    }
    .restock-stock-frame {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        min-width: 108px;
        padding: 14px 16px;
        border-radius: 16px;
        background: rgba(255, 255, 255, 0.10);
        border: 1px solid rgba(255, 255, 255, 0.20);
        gap: 5px;
        backdrop-filter: blur(4px);
        -webkit-backdrop-filter: blur(4px);
        transition: background .2s ease, border-color .2s ease;
    }
    .restock-stock-frame-after {
        background: rgba(250, 204, 21, 0.16);
        border-color: rgba(250, 204, 21, 0.38);
    }
    .restock-frame-label {
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: rgba(255, 255, 255, 0.72) !important;
        white-space: nowrap;
    }
    .restock-frame-value {
        font-size: 22px;
        font-weight: 900;
        color: #ffffff !important;
        line-height: 1.15;
        text-align: center;
        word-break: break-all;
    }
    .restock-stock-frame-after .restock-frame-value {
        color: #facc15 !important;
    }
    @media (max-width: 768px) {
        #restockModal .inventory-modal-head,
        #issueModal .inventory-modal-head {
            flex-direction: column;
        }
        #historyModal .inventory-modal-head {
            flex-wrap: wrap;
        }
        .restock-head-right {
            width: 100%;
            flex-direction: row;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .restock-stock-frames {
            flex: 0 1 auto;
            gap: 8px;
        }
        .restock-stock-frame {
            min-width: 90px;
            padding: 10px 12px;
        }
        .restock-frame-label {
            font-size: 9px;
        }
        .restock-frame-value {
            font-size: 18px;
        }
    }

    /* Close button fixed positioning for mobile */
    #restockModal .inventory-modal-close,
    #issueModal .inventory-modal-close {
        position: absolute !important;
        top: 20px !important;
        right: 20px !important;
        width: 40px !important;
        height: 40px !important;
        min-width: 40px !important;
        min-height: 40px !important;
        min-height: 40px !important;
        flex: none !important;
        z-index: 100 !important;
    }

    /* Modal content scrollable on mobile */
    @media (max-width: 768px) {
        #restockModal .modal-box,
        #issueModal .modal-box {
            max-height: 95vh !important;
            overflow-y: auto !important;
        }

        #restockModal .inventory-modal-body,
        #issueModal .inventory-modal-body {
            max-height: 80vh !important;
            overflow-y: auto !important;
        }

        #restockModal .inventory-modal-head {
            padding-top: 45px !important;
        }
    }

    /* --- Restock modal — form field styling (mirrors #itemModal) --- */
    #restockModal .form-group,
    #issueModal .form-group {
        margin-bottom: 14px;
        display: flex;
        flex-direction: column;
        border: 1px solid rgba(112, 19, 27, 0.13);
        background: rgba(255, 255, 255, 0.72);
        border-radius: 12px;
        padding: 11px 12px;
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, 0.95),
            0 2px 4px rgba(112, 19, 27, 0.04),
            0 8px 16px rgba(112, 19, 27, 0.08),
            0 18px 32px rgba(112, 19, 27, 0.06);
        transition: box-shadow .2s ease, border-color .2s ease, transform .2s ease;
    }
    #restockModal .form-group:focus-within,
    #issueModal .form-group:focus-within {
        border-color: rgba(112, 19, 27, 0.30);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, 0.95),
            0 2px 4px rgba(112, 19, 27, 0.06),
            0 10px 24px rgba(112, 19, 27, 0.13),
            0 22px 40px rgba(112, 19, 27, 0.08);
        transform: translateY(-1px);
    }
    #restockModal .form-group label,
    #issueModal .form-group label {
        font-size: 0.74rem;
        font-weight: 700;
        color: #6b7280;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        margin-bottom: 4px;
    }
    #restockModal .form-control,
    #restockModal textarea.form-control,
    #issueModal .form-control,
    #issueModal textarea.form-control,
    #issueModal select.form-control {
        width: 100%;
        min-height: 38px;
        padding: 8px 0 4px;
        border-radius: 0;
        border: 0;
        border-bottom: 1px solid #d9c8cd;
        color: #111827;
        background: transparent;
        box-shadow: none;
        font-weight: 700;
        resize: none;
        transition: color .18s ease, border-color .18s ease;
    }
    #restockModal .form-control:focus,
    #restockModal textarea.form-control:focus,
    #issueModal .form-control:focus,
    #issueModal textarea.form-control:focus,
    #issueModal select.form-control:focus {
        outline: none;
        border-bottom: 1px solid #8f2230;
        background: transparent;
        box-shadow: none;
    }
    #restockModal .form-control::placeholder,
    #restockModal textarea.form-control::placeholder,
    #issueModal .form-control::placeholder,
    #issueModal textarea.form-control::placeholder {
        color: #6b7280;
        font-weight: 600;
    }
    #restockModal input[type="number"] {
        appearance: textfield;
        -moz-appearance: textfield;
    }
    #restockModal input[type="number"]::-webkit-outer-spin-button,
    #restockModal input[type="number"]::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    #restockModal .restock-quantity-control {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 112px;
        min-height: 42px;
        margin-top: 3px;
        overflow: hidden;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
        transition: border-color .18s ease, box-shadow .18s ease;
    }
    #restockModal .restock-quantity-control:focus-within {
        border-color: #8f2230;
        box-shadow: 0 0 0 3px rgba(143, 34, 48, .10);
    }
    #restockModal .restock-quantity-control #restockQuantity {
        min-width: 0;
        min-height: 42px;
        padding: 9px 12px;
        border: 0 !important;
        border-radius: 0;
        background: transparent;
    }
    #restockModal .restock-quantity-unit {
        width: 100%;
        min-height: 42px;
        padding: 9px 32px 9px 14px;
        border: 0;
        border-radius: 0;
        color: #70131B;
        background-color: transparent;
        font: inherit;
        font-weight: 700;
        text-transform: capitalize;
        opacity: 1;
        cursor: default;
        appearance: none;
        -webkit-appearance: none;
        position: relative;
        z-index: 2;
        pointer-events: none;
    }
    #restockModal .restock-quantity-unit:focus {
        outline: none;
    }
    #restockModal .restock-unit-shell {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        border-left: 1px solid #cbd5e1;
        background: #ffffff;
        transition: background-color .18s ease, border-color .18s ease, box-shadow .18s ease;
    }
    #restockModal .restock-unit-shell::before {
        content: "";
        position: absolute;
        top: -40%;
        left: -130%;
        width: 120%;
        height: 180%;
        background: linear-gradient(115deg, rgba(255, 247, 181, 0) 0%, rgba(255, 247, 181, .72) 45%, rgba(255, 247, 181, 0) 100%);
        transform: skewX(-20deg);
        transition: left 1.05s ease;
        pointer-events: none;
        z-index: 1;
    }
    #restockModal .restock-unit-shell:hover {
        border-left-color: #facc15;
        background: #facc15;
    }
    #restockModal .restock-unit-shell:hover .restock-quantity-unit {
        color: #70131B;
    }
    #restockModal .restock-unit-shell:hover::before {
        left: 125%;
    }
    #restockModal .restock-unit-arrow {
        position: absolute;
        top: 50%;
        right: 11px;
        z-index: 3;
        width: 15px;
        height: 15px;
        color: #70131B;
        transform: translateY(-50%);
        pointer-events: none;
    }
    html[data-theme="dark"] #restockModal .restock-quantity-control {
        border-color: rgba(148, 163, 184, .42);
        background: #111827;
    }
    html[data-theme="dark"] #restockModal .restock-quantity-unit {
        color: #f8fafc;
        background-color: transparent;
        color-scheme: dark;
    }
    html[data-theme="dark"] #restockModal .restock-unit-shell {
        border-left-color: rgba(250, 204, 21, .20);
        background: #182334;
    }
    html[data-theme="dark"] #restockModal .restock-unit-arrow {
        color: #facc15;
    }
    html[data-theme="dark"] #restockModal .restock-unit-shell:hover {
        border-left-color: #facc15;
        background: #facc15;
    }
    html[data-theme="dark"] #restockModal .restock-unit-shell:hover .restock-quantity-unit,
    html[data-theme="dark"] #restockModal .restock-unit-shell:hover .restock-unit-arrow {
        color: #70131B;
    }
    html[data-theme="dark"] #restockModal .form-group,
    html[data-theme="dark"] #issueModal .form-group {
        background: rgba(31, 41, 55, 0.92);
        border-color: rgba(148, 163, 184, 0.22);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, 0.05),
            0 2px 4px rgba(0, 0, 0, 0.12),
            0 8px 20px rgba(0, 0, 0, 0.22),
            0 18px 36px rgba(0, 0, 0, 0.16);
    }
    html[data-theme="dark"] #restockModal input[type="number"].form-control {
        background: #111827 !important;
        color: #ffffff !important;
        color-scheme: dark;
    }
    html[data-theme="dark"] #restockModal .form-group:focus-within,
    html[data-theme="dark"] #issueModal .form-group:focus-within {
        border-color: rgba(250, 204, 21, 0.32);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, 0.05),
            0 2px 4px rgba(0, 0, 0, 0.14),
            0 10px 26px rgba(0, 0, 0, 0.28),
            0 22px 42px rgba(0, 0, 0, 0.20);
        transform: translateY(-1px);
    }
    html[data-theme="dark"] #restockModal .form-group label,
    html[data-theme="dark"] #issueModal .form-group label {
        color: #ffffff !important;
    }
    html[data-theme="dark"] #restockModal .form-control,
    html[data-theme="dark"] #restockModal textarea.form-control,
    html[data-theme="dark"] #issueModal .form-control,
    html[data-theme="dark"] #issueModal textarea.form-control,
    html[data-theme="dark"] #issueModal select.form-control {
        color: #ffffff;
        border-bottom-color: rgba(148, 163, 184, 0.36);
    }
    html[data-theme="dark"] #restockModal .form-control:focus,
    html[data-theme="dark"] #restockModal textarea.form-control:focus,
    html[data-theme="dark"] #issueModal .form-control:focus,
    html[data-theme="dark"] #issueModal textarea.form-control:focus,
    html[data-theme="dark"] #issueModal select.form-control:focus {
        border-bottom-color: #facc15;
    }
    html[data-theme="dark"] #restockModal .form-control::placeholder,
    html[data-theme="dark"] #issueModal .form-control::placeholder,
    html[data-theme="dark"] #restockModal textarea.form-control::placeholder,
    html[data-theme="dark"] #issueModal textarea.form-control::placeholder {
        color: #94a3b8;
    }
    @media (max-width: 760px) {
        #restockModal .form-group,
        #issueModal .form-group { padding: 10px; }
    }

    /* --- Restock quick-add preset buttons --- */
    .restock-quick-btns {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 14px;
    }
    .restock-quick-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 6px 16px;
        border-radius: 999px;
        border: 1px solid rgba(112, 19, 27, 0.22);
        background: linear-gradient(180deg, #fff8f6 0%, #fff1ee 100%);
        color: #70131B;
        font-size: 13px;
        font-weight: 800;
        cursor: pointer;
        transition: background .16s ease, color .16s ease, border-color .16s ease, transform .16s ease, box-shadow .16s ease;
        box-shadow: 0 4px 10px rgba(112, 19, 27, 0.08);
    }
    .restock-quick-label {
        font-size: 11px;
        font-weight: 800;
        color: #70131B;
        align-self: center;
        text-transform: uppercase;
        letter-spacing: .06em;
        flex: 0 0 auto;
    }
    .restock-quick-btn:hover {
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #facc15;
        border-color: #70131B;
        transform: translateY(-1px);
        box-shadow: 0 8px 18px rgba(112, 19, 27, 0.18);
    }
    html[data-theme="dark"] .restock-quick-btn {
        background: rgba(112, 19, 27, 0.22);
        color: #ffffff;
        border-color: #facc15;
    }
    html[data-theme="dark"] .restock-quick-btn:hover {
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #facc15;
        border-color: #facc15;
    }
    html[data-theme="dark"] .restock-quick-label {
        color: #ffffff;
    }

    /* --- History stat bar (Total In / Total Out / Net) --- */
    .history-stat-bar {
        display: flex;
        gap: 8px;
        margin-top: 0;
        flex-wrap: wrap;
    }
    .history-stat-chip {
        flex: 1 1 0;
        min-width: 80px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 8px 10px;
        border-radius: 14px;
        border: 1px solid;
        gap: 2px;
    }
    .history-stat-chip-label {
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        opacity: 0.72;
    }
    .history-stat-chip-value {
        font-size: 15px;
        font-weight: 900;
        line-height: 1.2;
    }
    .history-stat-chip.chip-in {
        background: rgba(21, 128, 61, 0.72);
        border-color: rgba(255, 255, 255, 0.18);
        color: #ffffff;
    }
    .history-stat-chip.chip-out {
        background: rgba(185, 28, 28, 0.72);
        border-color: rgba(255, 255, 255, 0.18);
        color: #ffffff;
    }
    .history-stat-chip.chip-net-pos {
        background: rgba(29, 78, 216, 0.72);
        border-color: rgba(255, 255, 255, 0.18);
        color: #ffffff;
    }
    .history-stat-chip.chip-net-neg {
        background: rgba(180, 83, 9, 0.72);
        border-color: rgba(255, 255, 255, 0.18);
        color: #ffffff;
    }
    .history-summary-panel {
        display: grid;
        gap: 12px;
        padding: 16px;
        border-radius: 16px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        background: #ffffff;
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
    }
    .history-summary-title {
        font-size: 13px;
        font-weight: 900;
        color: #70131B;
        text-transform: uppercase;
        letter-spacing: 0.06em;
    }
    .history-summary-copy {
        font-size: 13px;
        line-height: 1.5;
        color: #475569;
    }
    html[data-theme="dark"] .history-stat-chip.chip-in      { background: rgba(21,128,61,0.72);   border-color: rgba(255,255,255,0.14); color: #ffffff; }
    html[data-theme="dark"] .history-stat-chip.chip-out     { background: rgba(185,28,28,0.72);   border-color: rgba(255,255,255,0.14); color: #ffffff; }
    html[data-theme="dark"] .history-stat-chip.chip-net-pos { background: rgba(29,78,216,0.72);   border-color: rgba(255,255,255,0.14); color: #ffffff; }
    html[data-theme="dark"] .history-stat-chip.chip-net-neg { background: rgba(180,83,9,0.72);    border-color: rgba(255,255,255,0.14); color: #ffffff; }
    html[data-theme="dark"] .history-summary-panel {
        background: rgba(17, 24, 39, 0.82);
        border-color: rgba(250, 204, 21, 0.16);
    }
    html[data-theme="dark"] .history-summary-title {
        color: #facc15;
    }
    html[data-theme="dark"] .history-summary-copy {
        color: #e2e8f0;
    }

    /* --- History card color-coded by type --- */
    .history-card {
        border-left-width: 4px !important;
        border-left-style: solid !important;
    }
    .history-card[data-movement-type="restock"]   { border-left-color: #16a34a !important; }
    .history-card[data-movement-type="dispensed"],
    .history-card[data-movement-type="dispense"],
    .history-card[data-movement-type="used"],
    .history-card[data-movement-type="consumed"]  { border-left-color: #dc2626 !important; }
    .history-card[data-movement-type="created"]   { border-left-color: #2563eb !important; }
    .history-card[data-movement-type="adjusted"],
    .history-card[data-movement-type="adjustment"]{ border-left-color: #d97706 !important; }

    .history-card-type-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 12px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    .history-card-type-badge svg {
        width: 13px;
        height: 13px;
        flex: 0 0 auto;
    }
    .badge-restock   { background: #dcfce7; color: #15803d; }
    .badge-dispensed,
    .badge-dispense,
    .badge-used,
    .badge-consumed  { background: #fee2e2; color: #b91c1c; }
    .badge-created   { background: #dbeafe; color: #1d4ed8; }
    .badge-adjusted,
    .badge-adjustment{ background: #fef3c7; color: #b45309; }
    .badge-default   { background: #f1f5f9; color: #475569; }

    .inventory-import-feedback {
        margin: 0 0 16px;
        padding: 14px 16px;
        border-radius: 12px;
        border: 1px solid rgba(112, 19, 27, 0.16);
        background: #fff7ed;
        color: #111827;
        font-weight: 700;
    }

    .inventory-import-feedback.is-success {
        background: #ecfdf5;
        border-color: rgba(22, 163, 74, 0.22);
    }

    .inventory-import-feedback.is-error {
        background: #fef2f2;
        border-color: rgba(220, 38, 38, 0.24);
    }

    .inventory-import-feedback-title {
        margin: 0 0 4px;
        font-size: 14px;
        font-weight: 900;
        color: #70131B;
    }

    .inventory-import-feedback-copy {
        margin: 0;
        font-size: 13px;
        line-height: 1.45;
        color: #374151;
    }

    #inventoryImportModal .modal-box,
    #inventoryImportReviewModal .modal-box {
        width: min(100%, 1080px);
        height: min(820px, calc(100dvh - clamp(18px, 3vw, 40px)));
        max-height: min(820px, calc(100dvh - clamp(18px, 3vw, 40px)));
        border-left: 1px solid rgba(112, 19, 27, 0.12) !important;
        border-right: 1px solid rgba(112, 19, 27, 0.12) !important;
        border-top: 4px solid #facc15 !important;
        border-bottom: 4px solid #facc15 !important;
        border-radius: 18px !important;
        background: #ffffff;
    }
    #inventoryImportReviewModal .modal-box {
        overflow: hidden;
        display: flex;
        flex-direction: column;
    }
    #inventoryImportReviewModal .inventory-modal-head {
        flex: 0 0 auto;
    }
    #inventoryImportReviewModal form {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
        min-height: 0;
        overflow: hidden;
    }
    #inventoryImportReviewModal .inventory-modal-body {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        overscroll-behavior: contain;
        scrollbar-width: thin;
        scrollbar-color: #8f2230 rgba(112, 19, 27, 0.08);
    }
    #inventoryImportReviewModal .inventory-modal-body::-webkit-scrollbar {
        width: 10px;
    }
    #inventoryImportReviewModal .inventory-modal-body::-webkit-scrollbar-track {
        background: rgba(112, 19, 27, 0.08);
        border-radius: 999px;
    }
    #inventoryImportReviewModal .inventory-modal-body::-webkit-scrollbar-thumb {
        background: #8f2230;
        border-radius: 999px;
        border: 2px solid rgba(255, 255, 255, 0.7);
    }
    .inventory-import-drop {
        display: grid;
        gap: 12px;
        padding: 22px;
        border: 2px dashed rgba(112, 19, 27, 0.28);
        border-radius: 18px;
        background: linear-gradient(180deg, #fffdfb 0%, #fff8f2 100%);
    }
    .inventory-import-drop input[type="file"] {
        min-height: 42px;
        padding: 10px;
        border-radius: 12px;
        border: 1px solid rgba(112, 19, 27, 0.18);
        background: #ffffff;
        font-weight: 800;
    }
    .inventory-import-note {
        color: #475569;
        font-size: 13px;
        font-weight: 700;
        line-height: 1.5;
    }
    .inventory-import-quality {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 16px;
    }
    .inventory-import-chip {
        display: grid;
        gap: 4px;
        min-height: 74px;
        padding: 12px 14px;
        border-radius: 16px;
        background: linear-gradient(180deg, #ffffff 0%, #fff8f2 100%);
        border: 1px solid rgba(112, 19, 27, 0.12);
        color: #111827;
        box-shadow: 0 10px 20px rgba(112, 19, 27, 0.05);
    }
    .inventory-import-chip-label {
        color: #70131B;
        font-size: 10px;
        font-weight: 900;
        letter-spacing: .08em;
        text-transform: uppercase;
    }
    .inventory-import-chip-value {
        color: #111827;
        font-size: 13px;
        font-weight: 900;
        line-height: 1.25;
        overflow-wrap: anywhere;
    }
    .inventory-import-chip.is-ready {
        border-color: rgba(22, 163, 74, 0.24);
    }
    .inventory-import-chip.is-warning {
        border-color: rgba(220, 38, 38, 0.24);
        background: linear-gradient(180deg, #fff 0%, #fff1f2 100%);
    }
    .inventory-import-help {
        margin: 0 0 14px;
        padding: 12px 14px;
        border-radius: 14px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        background: #fffaf0;
        color: #475569;
        font-size: 14px;
        font-weight: 800;
        line-height: 1.5;
    }
    .inventory-import-table-wrap {
        overflow-y: auto;
        overflow-x: auto;
        max-height: 600px;
        border-radius: 16px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        background: #ffffff;
        scroll-behavior: smooth;
        scrollbar-width: thin;
        scrollbar-color: transparent transparent;
    }
    .inventory-import-table-wrap::-webkit-scrollbar {
        height: 8px;
    }
    .inventory-import-table-wrap::-webkit-scrollbar-track {
        background: transparent;
    }
    .inventory-import-table-wrap::-webkit-scrollbar-thumb {
        background: transparent;
        border-radius: 4px;
    }
    .inventory-import-table-wrap:hover::-webkit-scrollbar-thumb {
        background: #8b0000;
    }
    .inventory-import-table-wrap::-webkit-scrollbar {
        height: 12px;
        width: 12px;
    }
    .inventory-import-table-wrap::-webkit-scrollbar-track {
        background: #f0f0f0;
    }
    .inventory-import-table-wrap::-webkit-scrollbar-thumb {
        background: #8b0000;
        border-radius: 6px;
    }
    .inventory-import-table-wrap::-webkit-scrollbar-thumb:hover {
        background: #a61b1b;
    }
    /* Top Scrollbar - Auto-hide styling */
    .inventory-import-table-scroll-top::-webkit-scrollbar {
        height: 8px;
    }
    .inventory-import-table-scroll-top::-webkit-scrollbar-track {
        background: transparent;
    }
    .inventory-import-table-scroll-top::-webkit-scrollbar-thumb {
        background: transparent;
        border-radius: 4px;
    }
    .inventory-import-table-scroll-top:hover::-webkit-scrollbar-thumb {
        background: #8b0000;
    }
    .inventory-import-table {
        width: 100%;
        min-width: 1800px;
        margin: 0;
        border-collapse: separate;
        border-spacing: 0;
        table-layout: auto;
    }
    .inventory-import-table th:nth-child(4),
    .inventory-import-table td:nth-child(4),
    .inventory-import-table th:nth-child(5),
    .inventory-import-table td:nth-child(5),
    .inventory-import-table th:nth-child(6),
    .inventory-import-table td:nth-child(6),
    .inventory-import-table th:nth-child(7),
    .inventory-import-table td:nth-child(7) {
        width: auto;
        min-width: 160px;
    }
    .inventory-import-table th,
    .inventory-import-table td {
        padding: 14px 12px;
        vertical-align: top;
    }
    .inventory-import-table th {
        position: sticky;
        top: 0;
        z-index: 4;
        background: #70131B;
        color: #ffffff;
        border-bottom: 0;
        white-space: nowrap;
    }
    .inventory-import-table td {
        position: relative;
        z-index: 1;
    }
    .inventory-import-table tbody tr {
        background: #ffffff;
    }
    .inventory-import-table tbody tr:nth-child(even) {
        background: #fffaf7;
    }
    .inventory-import-table tbody tr.import-row-needs-review {
        background: #fff1f2;
    }
    .inventory-import-input,
    .inventory-import-select {
        position: relative;
        z-index: 5;
        width: 100%;
        min-height: 40px;
        padding: 8px 10px;
        border-radius: 10px;
        border: 1px solid rgba(148, 163, 184, 0.35);
        background: #ffffff;
        color: #111827;
        font-size: 12px;
        font-weight: 700;
        pointer-events: auto;
    }
    .inventory-import-input.is-missing {
        border-color: rgba(220, 38, 38, 0.5);
        background: #fff1f2;
    }
    .inventory-import-input::placeholder {
        color: #b91c1c;
        font-weight: 900;
    }
    .inventory-import-input[type="number"] {
        min-width: 88px;
    }
    .inventory-import-row-select {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 16px;
        height: 16px;
        accent-color: #70131B;
    }
    .inventory-import-status-badge {
        display: inline-flex;
        align-items: center;
        min-height: 26px;
        padding: 5px 9px;
        border-radius: 999px;
        font-size: 10px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
        white-space: nowrap;
    }
    .inventory-import-status-badge.is-ready {
        background: #dcfce7;
        color: #15803d;
    }
    .inventory-import-status-badge.is-review {
        background: #fee2e2;
        color: #b91c1c;
    }
    .inventory-import-status-badge.is-match {
        background: #dbeafe;
        color: #1d4ed8;
    }
    .inventory-import-item-cell {
        min-width: 240px;
    }
    .inventory-import-sticky-actions {
        flex: 0 0 auto;
        position: relative;
        z-index: 6;
        background: rgba(255, 255, 255, 0.96);
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
        border-top: 1px solid rgba(112, 19, 27, 0.12);
    }
    .inventory-import-row-note {
        display: block;
        margin-top: 5px;
        color: #64748b;
        font-size: 11px;
        font-weight: 700;
        line-height: 1.35;
    }
    @media (max-width: 920px) {
        .inventory-import-quality {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 560px) {
        .inventory-import-quality {
            grid-template-columns: 1fr;
        }
    }

    html[data-theme="dark"] .badge-restock    { background: rgba(21,128,61,0.22);  color: #86efac; }
    html[data-theme="dark"] .badge-dispensed,
    html[data-theme="dark"] .badge-dispense,
    html[data-theme="dark"] .badge-used,
    html[data-theme="dark"] .badge-consumed   { background: rgba(185,28,28,0.22);  color: #fca5a5; }
    html[data-theme="dark"] .badge-created    { background: rgba(29,78,216,0.22);  color: #93c5fd; }
    html[data-theme="dark"] .badge-adjusted,
    html[data-theme="dark"] .badge-adjustment { background: rgba(180,83,9,0.22);   color: #fcd34d; }
    html[data-theme="dark"] .badge-default    { background: rgba(71,85,105,0.22);  color: #94a3b8; }
    html[data-theme="dark"] .inventory-import-chip,
    html[data-theme="dark"] .inventory-import-table-wrap,
    html[data-theme="dark"] .inventory-import-table tbody tr,
    html[data-theme="dark"] .inventory-import-sticky-actions {
        background: rgba(17, 24, 39, 0.96);
        border-color: rgba(250, 204, 21, 0.14);
    }
    html[data-theme="dark"] .inventory-import-table tbody tr:nth-child(even) {
        background: rgba(15, 23, 42, 0.96);
    }
    html[data-theme="dark"] .inventory-import-table tbody tr.import-row-needs-review {
        background: rgba(127, 29, 29, 0.30);
    }
    html[data-theme="dark"] .inventory-import-chip-label,
    html[data-theme="dark"] .inventory-import-chip-value,
    html[data-theme="dark"] .inventory-import-help,
    html[data-theme="dark"] .inventory-import-input,
    html[data-theme="dark"] .inventory-import-select {
        color: #ffffff;
    }
    html[data-theme="dark"] .inventory-import-help,
    html[data-theme="dark"] .inventory-import-input,
    html[data-theme="dark"] .inventory-import-select {
        background: rgba(15, 23, 42, 0.94);
        border-color: rgba(250, 204, 21, 0.14);
    }
    html[data-theme="dark"] .inventory-import-input.is-missing {
        background: rgba(127, 29, 29, 0.32);
        border-color: rgba(248, 113, 113, 0.46);
    }

    /* Category Button Animation */
    @keyframes slideInFromLeft {
        from {
            opacity: 0;
            transform: translateX(-20px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }

    #inventoryImportCategoryOptions {
        align-items: center;
    }

    .inventory-category-option {
        font-weight: 600;
        transition: all 0.2s ease;
    }

    .inventory-category-option:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }

    /* MOBILE RESPONSIVE FIXES */
    @media (max-width: 768px) {
        /* Item Modal */
        #itemModal .modal-box {
            max-height: 95vh !important;
            width: 95vw !important;
            max-width: 95vw !important;
            overflow-y: auto !important;
            padding: 16px !important;
        }

        .inventory-modal-body {
            max-height: 85vh !important;
            overflow-y: auto !important;
        }

        .modal-form-grid {
            grid-template-columns: 1fr !important;
        }

        .modal-form-panel {
            padding: 12px !important;
        }

        .modal-panel-title {
            font-size: 13px !important;
        }

        .form-group {
            margin-bottom: 10px !important;
        }

        .inventory-inline-grid {
            grid-template-columns: 1fr !important;
        }

        /* Import Modal */
        #inventoryImportModal .modal-box,
        #inventoryImportReviewModal .modal-box {
            max-height: 95vh !important;
            width: 95vw !important;
            max-width: 95vw !important;
            overflow-y: auto !important;
        }

        #inventoryImportReviewModal .modal-body {
            max-height: 80vh !important;
            overflow-y: auto !important;
        }

        .table-wrap {
            overflow-x: auto !important;
            -webkit-overflow-scrolling: touch;
        }

        .inventory-table {
            min-width: 100% !important;
        }

        /* Modal Actions */
        .modal-actions-row {
            flex-wrap: wrap !important;
            gap: 8px !important;
            padding: 12px !important;
        }

        .modal-actions-row button {
            flex: 1 1 45% !important;
            min-height: 40px !important;
            font-size: 12px !important;
        }

        /* Scrollbar for mobile tables */
        .table-wrap::-webkit-scrollbar {
            height: 6px;
        }

        .table-wrap::-webkit-scrollbar-track {
            background: rgba(0,0,0,0.05);
        }

        .table-wrap::-webkit-scrollbar-thumb {
            background: #70131B;
            border-radius: 3px;
        }
    }

    /* DARK MODE FIXES */
    html[data-theme="dark"] #itemModal .modal-box,
    html[data-theme="dark"] #inventoryImportModal .modal-box,
    html[data-theme="dark"] #inventoryImportReviewModal .modal-box {
        background: rgba(35, 17, 25, 0.96) !important;
        border-color: rgba(255, 255, 255, 0.08) !important;
    }

    html[data-theme="dark"] .inventory-modal-head {
        border-color: rgba(255, 255, 255, 0.12) !important;
    }

    html[data-theme="dark"] .inventory-modal-title {
        color: #f3d6da !important;
    }

    html[data-theme="dark"] .modal-panel-title {
        color: #f3d6da !important;
    }

    html[data-theme="dark"] .form-control,
    html[data-theme="dark"] .form-select,
    html[data-theme="dark"] .inventory-import-input {
        background: rgba(18, 18, 18, 0.55) !important;
        color: #f8fafc !important;
        border-color: rgba(255, 255, 255, 0.08) !important;
    }

    html[data-theme="dark"] .form-control::placeholder {
        color: rgba(248, 250, 252, 0.5) !important;
    }

    html[data-theme="dark"] .inventory-table {
        background: rgba(18, 18, 18, 0.4) !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .inventory-table th {
        background: rgba(18, 18, 18, 0.55) !important;
        color: #f8fafc !important;
        border-color: rgba(255, 255, 255, 0.08) !important;
    }

    html[data-theme="dark"] .inventory-table td {
        border-color: rgba(255, 255, 255, 0.08) !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .inventory-category-option {
        background: rgba(59, 24, 33, 0.96) !important;
        border-color: rgba(255, 255, 255, 0.12) !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] label {
        color: #f8fafc !important;
    }

    /* Health Records-inspired inventory refresh */
    body.admin-inventory-page .controls {
        align-items: stretch;
        padding: 18px 20px;
        border-radius: 16px;
        border: 1px solid #e5e7eb;
        background: #ffffff;
        box-shadow: 0 14px 34px rgba(15, 23, 42, .06);
    }
    body.admin-inventory-page .inventory-title-block {
        justify-content: center;
    }
    body.admin-inventory-page .inventory-page-title {
        color: #0f172a;
        font-size: 26px;
        line-height: 1.08;
        letter-spacing: 0;
    }
    body.admin-inventory-page .inventory-page-title svg {
        width: 54px;
        height: 54px;
        padding: 13px;
        border-radius: 14px;
        background: #fff1f2;
        color: #b91c1c;
    }
    body.admin-inventory-page .inventory-page-description {
        color: #64748b;
        font-size: 13px;
        font-weight: 700;
    }
    body.admin-inventory-page .inventory-toolbar-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(190px, 1fr));
        align-items: stretch;
        width: min(100%, 460px);
        gap: 12px;
    }
    body.admin-inventory-page .inventory-toolbar-actions > .btn-add.inventory-action-card {
        width: 100%;
        min-height: 102px;
        height: auto;
        padding: 14px;
        border-radius: 14px;
        border: 1px solid rgba(250, 204, 21, .62);
        background: linear-gradient(135deg, #70131B, #8f1727);
        color: #ffffff;
        display: grid;
        grid-template-columns: 44px minmax(0, 1fr) 34px;
        align-items: center;
        gap: 12px;
        text-align: left;
        box-shadow: inset 0 -3px 0 rgba(250, 204, 21, .76), 0 12px 24px rgba(112, 19, 27, .15);
        white-space: normal;
    }
    body.admin-inventory-page .inventory-action-card::before {
        content: "";
        position: absolute;
        top: -40%;
        bottom: -40%;
        left: -72%;
        width: 34%;
        opacity: 0;
        background: linear-gradient(105deg, rgba(255,255,255,0) 0%, rgba(255,248,196,.22) 42%, rgba(255,248,196,.68) 50%, rgba(255,248,196,.22) 58%, rgba(255,255,255,0) 100%);
        transform: translateX(0) skewX(-18deg);
        transition: transform .42s ease, opacity .08s ease;
        pointer-events: none;
        z-index: 1;
    }
    body.admin-inventory-page .inventory-action-card:hover::before,
    body.admin-inventory-page .inventory-action-card:focus-visible::before {
        opacity: 1;
        transform: translateX(520%) skewX(-18deg);
    }
    body.admin-inventory-page .inventory-action-card:hover,
    body.admin-inventory-page .inventory-action-card:focus-visible {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-3px);
        box-shadow: 0 18px 34px rgba(112, 19, 27, .14);
        outline: none;
    }
    body.admin-inventory-page .inventory-action-card > * {
        position: relative;
        z-index: 2;
    }
    body.admin-inventory-page .inventory-action-icon {
        width: 44px;
        height: 44px;
        border-radius: 999px;
        display: grid;
        place-items: center;
        background: rgba(255,255,255,.14);
        color: currentColor;
    }
    body.admin-inventory-page .inventory-action-icon svg {
        width: 24px;
        height: 24px;
    }
    body.admin-inventory-page .inventory-action-copy {
        display: grid;
        gap: 4px;
        min-width: 0;
    }
    body.admin-inventory-page .inventory-action-copy,
    body.admin-inventory-page .inventory-action-copy * {
        color: currentColor !important;
    }
    body.admin-inventory-page .inventory-action-label {
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    body.admin-inventory-page .inventory-action-copy strong {
        font-size: 18px;
        font-weight: 900;
        line-height: 1.1;
    }
    body.admin-inventory-page .inventory-action-copy span:last-child {
        font-size: 12px;
        font-weight: 900;
    }
    body.admin-inventory-page .inventory-action-arrow {
        width: 34px;
        height: 34px;
        border-radius: 12px;
        display: grid;
        place-items: center;
        border: 1px solid rgba(250, 204, 21, .52);
        background: rgba(255,255,255,.10);
        color: currentColor;
        font-size: 22px;
        font-weight: 900;
    }
    body.admin-inventory-page .inventory-summary-card {
        border-radius: 16px;
        border: 1px solid #e5e7eb;
        box-shadow: 0 14px 34px rgba(15, 23, 42, .06);
    }
    body.admin-inventory-page .inventory-summary-head {
        align-items: end;
        padding: 12px 20px 8px;
    }
    body.admin-inventory-page .inventory-search-wrap,
    body.admin-inventory-page .inventory-search-shell.is-open .inventory-search-wrap {
        position: relative;
        width: 360px;
        flex: 0 0 360px;
        min-height: 42px;
        align-items: center;
        border-bottom: 3px solid #8f2230 !important;
    }
    body.admin-inventory-page .inventory-search-wrap::before {
        content: "";
        width: 18px;
        height: 18px;
        margin: 0 12px 0 2px;
        background: currentColor;
        color: #9f1239;
        flex: 0 0 auto;
        mask: url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z' stroke='black' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E") center / contain no-repeat;
    }
    body.admin-inventory-page .inventory-search-input {
        min-height: 40px;
        height: 40px;
        padding: 8px 0;
        border-bottom: 0 !important;
        color: #0f172a;
        font-weight: 800;
    }
    body.admin-inventory-page .inventory-search-input::placeholder {
        color: #94a3b8;
        font-weight: 800;
    }
    #inventoryImportModal .modal-box,
    #inventoryImportReviewModal .modal-box,
    #itemModal .modal-box {
        background: #ffffff !important;
        border-top: 0 !important;
        border-bottom: 0 !important;
        border-radius: 16px !important;
        box-shadow: 0 24px 60px rgba(0,0,0,.18);
    }
    #inventoryImportModal .inventory-modal-head,
    #inventoryImportReviewModal .inventory-modal-head,
    #itemModal .inventory-modal-head {
        background: #b91c1c !important;
        padding: 24px;
    }
    #inventoryImportModal .inventory-modal-body,
    #inventoryImportReviewModal .inventory-modal-body,
    #itemModal .inventory-modal-body {
        background: #ffffff;
        padding: 22px 24px;
    }
    #inventoryImportModal .modal-actions-row,
    #inventoryImportReviewModal .modal-actions-row,
    #itemModal .modal-actions-row {
        background: #ffffff;
        border-top: 1px solid #fee2e2;
        padding: 16px 24px 22px;
    }
    html[data-theme="dark"] body.admin-inventory-page .controls,
    html[data-theme="dark"] body.admin-inventory-page .inventory-summary-card,
    html[data-theme="dark"] #inventoryImportModal .modal-box,
    html[data-theme="dark"] #inventoryImportReviewModal .modal-box,
    html[data-theme="dark"] #itemModal .modal-box,
    html[data-theme="dark"] #inventoryImportModal .inventory-modal-body,
    html[data-theme="dark"] #inventoryImportReviewModal .inventory-modal-body,
    html[data-theme="dark"] #itemModal .inventory-modal-body {
        background: rgba(15,23,42,.98) !important;
        border-color: rgba(250,204,21,.18) !important;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-title,
    html[data-theme="dark"] body.admin-inventory-page .inventory-search-input {
        color: #ffffff !important;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-description,
    html[data-theme="dark"] body.admin-inventory-page .inventory-search-input::placeholder {
        color: #cbd5e1 !important;
    }

    /* Final Health Records parity for Inventory overview */
    body.admin-inventory-page .controls {
        display: block !important;
        padding: 0 !important;
        border-radius: 16px !important;
        border: 1px solid #e5e7eb !important;
        background: #ffffff !important;
        box-shadow: 0 14px 34px rgba(15, 23, 42, .06) !important;
        overflow: hidden;
    }
    body.admin-inventory-page .inventory-overview-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        padding: 18px 20px;
        border-bottom: 1px solid #edf2f7;
    }
    body.admin-inventory-page .inventory-last-updated {
        display: grid;
        grid-template-columns: 42px auto;
        gap: 10px;
        align-items: center;
        color: #0f172a;
        flex: 0 0 auto;
    }
    body.admin-inventory-page .inventory-last-updated-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        background: #fff1f2;
        color: #b91c1c;
        line-height: 0;
    }
    body.admin-inventory-page .inventory-last-updated-icon svg {
        width: 20px !important;
        height: 20px !important;
        display: block !important;
        margin: auto !important;
        transform: none !important;
        position: static !important;
        inset: auto !important;
        flex: 0 0 20px !important;
    }
    body.admin-inventory-page .inventory-last-updated span {
        display: block;
        color: #64748b;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    body.admin-inventory-page .inventory-last-updated strong {
        display: block;
        margin-top: 2px;
        color: #0f172a;
        font-size: 13px;
        font-weight: 900;
        line-height: 1.25;
    }
    body.admin-inventory-page .inventory-last-updated > .inventory-last-updated-icon {
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        place-items: center !important;
        padding: 0 !important;
        text-align: center !important;
    }
    body.admin-inventory-page .inventory-last-updated > .inventory-last-updated-icon > svg {
        display: block !important;
        width: 20px !important;
        height: 20px !important;
        margin: 0 !important;
        transform: translate(0, 0) !important;
    }
    body.admin-inventory-page .inventory-title-block {
        min-width: 0;
        display: grid !important;
        grid-template-columns: 56px minmax(0, 1fr) !important;
        column-gap: 12px !important;
        row-gap: 2px !important;
        align-items: center !important;
    }
    body.admin-inventory-page .inventory-title-block .inventory-page-title {
        display: contents !important;
    }
    body.admin-inventory-page .inventory-title-block .inventory-page-title svg {
        grid-column: 1 !important;
        grid-row: 1 / span 2 !important;
        width: 54px !important;
        height: 54px !important;
        padding: 13px !important;
        border-radius: 14px !important;
        margin-right: 0 !important;
        align-self: center !important;
    }
    body.admin-inventory-page .inventory-title-block .inventory-page-title span,
    body.admin-inventory-page .inventory-title-block .inventory-page-title {
        grid-column: 2 !important;
        grid-row: 1 !important;
    }
    body.admin-inventory-page .inventory-title-block .inventory-page-description {
        grid-column: 2 !important;
        grid-row: 2 !important;
        margin: 0 !important;
        align-self: start !important;
    }
    body.admin-inventory-page .inventory-modern-summary-container {
        width: 100% !important;
        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
        gap: 12px !important;
        padding: 14px 20px 18px !important;
        margin: 0 !important;
    }
    body.admin-inventory-page .inventory-modern-card {
        position: relative;
        width: 100%;
        min-height: 102px;
        border-radius: 14px;
        border: 1px solid #e5e7eb;
        background: #ffffff;
        padding: 14px;
        display: grid;
        grid-template-columns: 44px minmax(0, 1fr) auto;
        align-items: center;
        gap: 14px;
        overflow: hidden;
        text-align: left;
        text-decoration: none;
        font: inherit;
        color: #0f172a;
        box-shadow: none;
        cursor: default;
        transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease, background .18s ease, color .18s ease;
    }
    body.admin-inventory-page .inventory-modern-card::before {
        content: "";
        position: absolute;
        top: -40%;
        bottom: -40%;
        left: -70%;
        width: 34%;
        opacity: 0;
        background: linear-gradient(105deg, rgba(255, 255, 255, 0) 0%, rgba(255, 248, 196, .25) 42%, rgba(255, 248, 196, .7) 50%, rgba(255, 248, 196, .25) 58%, rgba(255, 255, 255, 0) 100%);
        transform: translateX(0) skewX(-18deg);
        transition: transform .42s ease, opacity .08s ease;
        pointer-events: none;
        z-index: 1;
    }
    body.admin-inventory-page .inventory-modern-card > * {
        position: relative;
        z-index: 2;
    }
    body.admin-inventory-page .inventory-modern-card.is-clickable {
        cursor: pointer;
        border-color: rgba(250, 204, 21, .62);
        background: linear-gradient(135deg, #70131B, #8f1727);
        color: #ffffff;
    }
    body.admin-inventory-page .inventory-modern-card.is-clickable:hover::before,
    body.admin-inventory-page .inventory-modern-card.is-clickable:focus-visible::before {
        opacity: 1;
        transform: translateX(510%) skewX(-18deg);
    }
    body.admin-inventory-page .inventory-modern-card.is-clickable:hover,
    body.admin-inventory-page .inventory-modern-card.is-clickable:focus-visible {
        background: #facc15 !important;
        color: #70131B !important;
        border-color: #facc15 !important;
        transform: translateY(-3px);
        box-shadow: 0 18px 34px rgba(112, 19, 27, .14);
        outline: none;
    }
    body.admin-inventory-page .inventory-modern-card:not(.is-clickable):hover::before,
    body.admin-inventory-page .inventory-modern-card:not(.is-clickable):focus-visible::before {
        opacity: 1;
        transform: translateX(510%) skewX(-18deg);
    }
    body.admin-inventory-page .inventory-modern-card:not(.is-clickable):hover,
    body.admin-inventory-page .inventory-modern-card:not(.is-clickable):focus-visible {
        transform: translateY(-3px);
        border-color: rgba(112, 19, 27, .24);
        background: #fffaf0;
        box-shadow: 0 18px 34px rgba(112, 19, 27, .14);
        outline: none;
    }
    body.admin-inventory-page .inventory-modern-card.is-total {
        border-color: #bbf7d0;
    }
    body.admin-inventory-page .inventory-modern-card.is-low,
    body.admin-inventory-page .inventory-modern-card.is-expired {
        border-color: #fecaca;
    }
    body.admin-inventory-page .inventory-modern-card.is-out {
        border-color: rgba(250, 204, 21, .62);
    }
    body.admin-inventory-page .inventory-modern-card.is-total .inventory-action-icon {
        background: #dcfce7;
        color: #16a34a;
    }
    body.admin-inventory-page .inventory-modern-card.is-low .inventory-action-icon,
    body.admin-inventory-page .inventory-modern-card.is-expired .inventory-action-icon {
        background: #fee2e2;
        color: #dc2626;
    }
    body.admin-inventory-page .inventory-modern-card.is-out .inventory-action-icon {
        background: #fef3c7;
        color: #92400e;
    }
    body.admin-inventory-page .inventory-modern-card.is-clickable .inventory-action-icon {
        background: rgba(255, 255, 255, .14);
        color: currentColor;
    }
    body.admin-inventory-page .inventory-action-copy,
    body.admin-inventory-page .inventory-action-copy * {
        color: currentColor !important;
    }
    body.admin-inventory-page .inventory-modern-card:not(.is-clickable) .inventory-action-copy,
    body.admin-inventory-page .inventory-modern-card:not(.is-clickable) .inventory-action-copy * {
        color: #0f172a !important;
    }
    body.admin-inventory-page .inventory-action-label {
        display: block;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    body.admin-inventory-page .inventory-action-copy strong {
        display: block;
        margin-top: 6px;
        font-size: 24px;
        font-weight: 900;
        line-height: 1;
    }
    body.admin-inventory-page .inventory-action-copy span:last-child {
        display: block;
        margin-top: 7px;
        font-size: 12px;
        font-weight: 900;
    }
    body.admin-inventory-page .inventory-action-arrow {
        width: 38px;
        height: 38px;
        border-radius: 12px;
        display: grid;
        place-items: center;
        border: 1px solid rgba(250, 204, 21, .52);
        background: rgba(255, 255, 255, .10);
        color: currentColor;
        font-size: 26px;
        font-weight: 900;
    }
    body.admin-inventory-page .inventory-modern-card.is-clickable:hover .inventory-action-icon,
    body.admin-inventory-page .inventory-modern-card.is-clickable:focus-visible .inventory-action-icon {
        background: rgba(112, 19, 27, .14);
        color: #70131B;
    }
    body.admin-inventory-page .inventory-summary-card {
        margin-top: 16px;
    }
    @media (max-width: 1180px) {
        body.admin-inventory-page .inventory-modern-summary-container {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        }
    }
    @media (max-width: 768px) {
        body.admin-inventory-page .inventory-overview-head {
            align-items: flex-start;
            flex-direction: column;
        }
        body.admin-inventory-page .inventory-modern-summary-container {
            grid-template-columns: 1fr !important;
        }
        body.admin-inventory-page .inventory-modern-card {
            min-height: 118px;
        }
    }
    html[data-theme="dark"] body.admin-inventory-page .controls {
        background: rgba(15, 23, 42, .98) !important;
        border-color: rgba(250, 204, 21, .18) !important;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-overview-head {
        border-bottom-color: rgba(255, 255, 255, .10);
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-last-updated strong {
        color: #ffffff;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-last-updated span {
        color: #cbd5e1;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-last-updated-icon {
        background: rgba(250, 204, 21, .12);
        color: #facc15;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card:not(.is-clickable) {
        background: rgba(17, 24, 39, .96);
        border-color: rgba(250, 204, 21, .18);
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card:not(.is-clickable) .inventory-action-copy,
    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card:not(.is-clickable) .inventory-action-copy * {
        color: #ffffff !important;
    }
    body.admin-inventory-page .inventory-search-wrap,
    body.admin-inventory-page .inventory-search-shell.is-open .inventory-search-wrap {
        position: relative;
        width: min(420px, 100%);
        flex: 0 1 420px;
        min-height: 48px !important;
        height: 48px;
        display: flex;
        align-items: center;
        gap: 10px;
        border: 1px solid rgba(143, 34, 48, .22) !important;
        border-radius: 16px !important;
        background: #ffffff !important;
        box-shadow: none !important;
        padding: 0 10px 0 14px !important;
        overflow: hidden;
    }
    body.admin-inventory-page .inventory-search-wrap::before {
        content: "";
        width: 18px;
        height: 18px;
        flex: 0 0 18px;
        margin: 0 !important;
        color: #9f1239;
        background: currentColor;
        mask: url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z' stroke='black' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E") center / contain no-repeat;
        -webkit-mask: url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z' stroke='black' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E") center / contain no-repeat;
    }
    body.admin-inventory-page .inventory-search-wrap::after {
        content: none !important;
    }
    body.admin-inventory-page .inventory-search-input {
        min-height: 46px !important;
        height: 46px !important;
        padding: 8px 0 !important;
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }
    body.admin-inventory-page .inventory-search-input:focus {
        transform: none;
        box-shadow: none !important;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-search-wrap,
    html[data-theme="dark"] body.admin-inventory-page .inventory-search-shell.is-open .inventory-search-wrap {
        background: rgba(15, 23, 42, .96) !important;
        border-color: rgba(250, 204, 21, .28) !important;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-search-wrap::after {
        background-color: rgba(250, 204, 21, .18);
    }

    body.admin-inventory-page .inventory-title-block .inventory-page-description {
        margin-left: 0 !important;
    }
    body.admin-inventory-page .inventory-modern-summary-container {
        gap: 10px !important;
        padding: 12px 20px 18px !important;
    }
    body.admin-inventory-page .inventory-modern-card,
    body.admin-inventory-page .inventory-modern-card.is-clickable,
    body.admin-inventory-page .inventory-toolbar-actions > .btn-add.inventory-action-card {
        height: 118px !important;
        min-height: 118px !important;
        max-height: 118px !important;
        padding: 14px !important;
        grid-template-columns: 44px minmax(0, 1fr) auto !important;
        gap: 14px !important;
        align-self: stretch;
        box-sizing: border-box;
    }
    body.admin-inventory-page .inventory-action-icon {
        width: 44px !important;
        height: 44px !important;
    }
    body.admin-inventory-page .inventory-action-icon svg {
        width: 24px !important;
        height: 24px !important;
    }
    body.admin-inventory-page .inventory-action-label {
        font-size: 11px !important;
    }
    body.admin-inventory-page .inventory-action-copy strong {
        margin-top: 6px !important;
        font-size: 24px !important;
        line-height: 1.05 !important;
    }
    body.admin-inventory-page .inventory-modern-card.is-clickable .inventory-action-copy strong {
        font-size: 20px !important;
        white-space: nowrap;
    }
    body.admin-inventory-page .inventory-modern-card:not(.is-clickable) {
        grid-template-columns: 44px minmax(0, 1fr) !important;
    }
    body.admin-inventory-page .inventory-action-copy span:last-child {
        margin-top: 7px !important;
        font-size: 12px !important;
        line-height: 1.2 !important;
    }
    body.admin-inventory-page .inventory-modern-card.is-clickable .inventory-action-copy span:last-child {
        font-size: 11px !important;
        white-space: nowrap;
    }
    body.admin-inventory-page .inventory-action-arrow {
        width: 38px !important;
        height: 38px !important;
        border-radius: 10px !important;
        font-size: 19px !important;
    }

    body.admin-inventory-page .inventory-summary-card {
        overflow: visible;
        padding: 18px 20px 20px;
    }
    body.admin-inventory-page .inventory-table-scroll {
        width: 100%;
        overflow-x: auto;
        overflow-y: hidden;
        scrollbar-width: thin;
        scrollbar-color: rgba(127, 29, 45, .28) transparent;
    }
    body.admin-inventory-page .inventory-summary-head {
        position: relative;
        align-items: center;
        flex-wrap: nowrap;
        padding: 0;
        margin-bottom: 12px;
        overflow: visible;
    }
    body.admin-inventory-page .inventory-summary-title {
        color: #0f172a !important;
        font-size: 18px;
        font-weight: 900;
        line-height: 1.1;
        white-space: nowrap;
    }
    body.admin-inventory-page .inventory-summary-tools {
        width: min(100%, 440px);
        display: grid;
        grid-template-columns: minmax(220px, 1fr) auto;
        align-items: center;
        gap: 12px;
        margin-left: auto;
    }
    body.admin-inventory-page .inventory-search-shell {
        width: 100%;
        min-width: 0;
    }
    body.admin-inventory-page .inventory-search-wrap,
    body.admin-inventory-page .inventory-search-shell.is-open .inventory-search-wrap {
        width: 100%;
        flex: 1 1 auto;
    }
    body.admin-inventory-page .inventory-filter-shell {
        position: relative;
        display: inline-flex;
        align-items: center;
    }
    body.admin-inventory-page .inventory-filter-toggle {
        position: relative;
        min-width: 106px;
        min-height: 48px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        overflow: hidden;
        border: 1px solid #7f1d2d;
        border-radius: 12px;
        background: #7f1d2d;
        color: #ffffff !important;
        font: inherit;
        font-size: 12px;
        font-weight: 800;
        cursor: pointer;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .18);
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
        z-index: 1;
    }
    body.admin-inventory-page .inventory-filter-toggle::after {
        content: "";
        position: absolute;
        top: -40%;
        left: -130%;
        width: 120%;
        height: 180%;
        background: linear-gradient(115deg, rgba(250, 204, 21, 0) 0%, rgba(255, 247, 181, .58) 45%, rgba(250, 204, 21, 0) 100%);
        transform: skewX(-20deg);
        transition: left 1.5s ease;
        pointer-events: none;
        z-index: 0;
    }
    body.admin-inventory-page .inventory-filter-toggle > * {
        position: relative;
        z-index: 1;
        color: inherit !important;
    }
    body.admin-inventory-page .inventory-filter-toggle:hover::after,
    body.admin-inventory-page .inventory-filter-toggle:focus-visible::after {
        left: 125%;
    }
    body.admin-inventory-page .inventory-filter-toggle:hover,
    body.admin-inventory-page .inventory-filter-toggle:focus-visible {
        background: #facc15;
        border-color: #facc15;
        color: #70131B !important;
        transform: translateY(-1px);
        outline: none;
        box-shadow: 0 12px 22px rgba(112, 19, 27, .16);
    }
    body.admin-inventory-page .inventory-filter-shell.is-open .inventory-filter-toggle:not(:hover):not(:focus-visible) {
        background: #7f1d2d;
        border-color: #7f1d2d;
        color: #ffffff !important;
    }
    body.admin-inventory-page .inventory-filter-toggle svg {
        width: 17px;
        height: 17px;
        color: #ffffff !important;
        stroke: #ffffff !important;
    }
    body.admin-inventory-page .inventory-filter-toggle:hover svg,
    body.admin-inventory-page .inventory-filter-toggle:focus-visible svg {
        color: #70131B !important;
        stroke: #70131B !important;
    }
    body.admin-inventory-page .inventory-filter-panel {
        position: absolute;
        top: calc(100% + 10px);
        right: 0;
        width: min(280px, calc(100vw - 40px));
        display: none;
        padding: 14px;
        border: 1px solid #ead3d7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 22px 48px rgba(15, 23, 42, .18);
        z-index: 80;
    }
    body.admin-inventory-page .inventory-filter-shell.is-open .inventory-filter-panel {
        display: block;
    }
    body.admin-inventory-page .inventory-filter-panel-title {
        margin: 0 0 10px;
        color: #70131B !important;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: .06em;
        text-transform: uppercase;
    }
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-bar {
        display: grid;
        grid-template-columns: 1fr;
        gap: 8px;
        margin: 0;
    }
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill,
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-option {
        position: relative;
        width: 100%;
        min-height: 38px;
        display: inline-flex;
        overflow: hidden;
        isolation: isolate;
        opacity: 1;
        justify-content: flex-start;
        border-radius: 8px;
        padding: 0 12px;
        animation: none;
        border-color: #ead3d7;
        background: #ffffff;
        color: #70131B !important;
        font-size: 13px;
        box-shadow: none;
    }
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill::after {
        content: "";
        position: absolute;
        top: -40%;
        left: -130%;
        width: 120%;
        height: 180%;
        background: linear-gradient(115deg, rgba(255, 247, 181, 0) 0%, rgba(255, 247, 181, .72) 45%, rgba(255, 247, 181, 0) 100%);
        transform: skewX(-20deg);
        transition: left 1.05s ease;
        pointer-events: none;
        z-index: 0;
    }
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill > span {
        position: relative;
        z-index: 1;
        color: inherit !important;
    }
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill:hover,
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B !important;
        outline: none;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24);
    }
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill:hover::after,
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill:focus-visible::after {
        left: 125%;
    }
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill.is-active,
    body.admin-inventory-page .inventory-filter-panel #inventoryFilterAllBtn.is-active {
        border-color: #70131B;
        background: #70131B;
        color: #ffffff !important;
    }
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill.is-active:hover,
    body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill.is-active:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B !important;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-summary-title {
        color: #ffffff !important;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-panel {
        background: #182334;
        border-color: rgba(255, 255, 255, .16);
        box-shadow: 0 22px 48px rgba(0, 0, 0, .34);
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-panel-title {
        color: #ffffff !important;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill {
        border-color: rgba(255, 255, 255, .16);
        background: #223044;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B !important;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill.is-active,
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-panel #inventoryFilterAllBtn.is-active {
        border-color: #9f1d2d;
        background: #9f1d2d;
        color: #ffffff !important;
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill.is-active:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-panel .inventory-filter-pill.is-active:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B !important;
    }
    @media (max-width: 768px) {
        body.admin-inventory-page .inventory-modern-card,
        body.admin-inventory-page .inventory-modern-card.is-clickable,
        body.admin-inventory-page .inventory-toolbar-actions > .btn-add.inventory-action-card {
            height: auto !important;
            min-height: 118px !important;
            max-height: none !important;
        }
        body.admin-inventory-page .inventory-summary-head {
            align-items: stretch;
            flex-direction: column;
        }
        body.admin-inventory-page .inventory-summary-title {
            white-space: normal;
        }
        body.admin-inventory-page .inventory-summary-tools {
            width: 100%;
            grid-template-columns: 1fr;
            margin-left: 0;
        }
        body.admin-inventory-page .inventory-filter-shell,
        body.admin-inventory-page .inventory-filter-toggle {
            width: 100%;
        }
        body.admin-inventory-page .inventory-filter-panel {
            width: 100%;
        }
    }
    @media (max-width: 560px) {
        body.admin-inventory-page .inventory-title-block .inventory-page-description {
            margin-left: 0 !important;
        }
    }

    body.admin-inventory-page .modal-actions-row .btn-add,
    body.admin-inventory-page .modal-actions-row .inventory-btn-cancel {
        border-radius: 8px !important;
    }

    /* Final light-mode surface pass */
    html:not([data-theme="dark"]) body.admin-inventory-page .inventory-modern-card,
    html:not([data-theme="dark"]) body.admin-inventory-page .inventory-modern-card.is-clickable,
    html:not([data-theme="dark"]) body.admin-inventory-page .inventory-toolbar-actions > .btn-add.inventory-action-card {
        border: 1px solid rgba(250, 204, 21, 0.22) !important;
        box-shadow: 0 14px 28px rgba(112, 19, 27, 0.12), 0 4px 12px rgba(15, 23, 42, 0.06) !important;
    }

    html:not([data-theme="dark"]) body.admin-inventory-page .inventory-search-wrap,
    html:not([data-theme="dark"]) body.admin-inventory-page .inventory-search-shell.is-open .inventory-search-wrap {
        border: 1px solid rgba(250, 204, 21, 0.22) !important;
        box-shadow: 0 12px 24px rgba(112, 19, 27, 0.10), 0 3px 10px rgba(15, 23, 42, 0.05) !important;
    }

    /* Standard modal chrome: import, review, add/edit, restock, and issue stock */
    #inventoryImportModal .modal-box,
    #inventoryImportReviewModal .modal-box,
    #itemModal .modal-box,
    #restockModal .modal-box,
    #issueModal .modal-box,
    html[data-theme="dark"] #inventoryImportModal .modal-box,
    html[data-theme="dark"] #inventoryImportReviewModal .modal-box,
    html[data-theme="dark"] #itemModal .modal-box,
    html[data-theme="dark"] #restockModal .modal-box,
    html[data-theme="dark"] #issueModal .modal-box {
        border: 1px solid rgba(250, 204, 21, .34) !important;
    }

    #inventoryImportModal .inventory-modal-head,
    #inventoryImportReviewModal .inventory-modal-head,
    #itemModal .inventory-modal-head,
    #restockModal .inventory-modal-head,
    #issueModal .inventory-modal-head {
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
    }

    #inventoryImportModal .inventory-modal-close,
    #inventoryImportReviewModal .inventory-modal-close,
    #itemModal .inventory-modal-close,
    #restockModal .inventory-modal-close,
    #issueModal .inventory-modal-close {
        width: 40px !important;
        height: 40px !important;
        min-width: 40px !important;
        min-height: 40px !important;
        padding: 0 !important;
        border: 1px solid #8f2230 !important;
        border-radius: 999px !important;
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
        color: #ffffff !important;
        overflow: hidden !important;
        box-shadow: 0 0 0 3px rgba(112, 19, 27, .12), 0 10px 22px rgba(112, 19, 27, .20) !important;
    }

    #inventoryImportModal .inventory-modal-close::after,
    #inventoryImportReviewModal .inventory-modal-close::after,
    #itemModal .inventory-modal-close::after,
    #restockModal .inventory-modal-close::after,
    #issueModal .inventory-modal-close::after {
        z-index: 0 !important;
        pointer-events: none;
    }

    #inventoryImportModal .inventory-modal-close svg,
    #inventoryImportReviewModal .inventory-modal-close svg,
    #itemModal .inventory-modal-close svg,
    #restockModal .inventory-modal-close svg,
    #issueModal .inventory-modal-close svg {
        position: relative;
        z-index: 1;
        width: 18px;
        height: 18px;
        stroke-width: 2.2;
    }

    #inventoryImportModal .inventory-modal-close:hover,
    #inventoryImportModal .inventory-modal-close:focus-visible,
    #inventoryImportReviewModal .inventory-modal-close:hover,
    #inventoryImportReviewModal .inventory-modal-close:focus-visible,
    #itemModal .inventory-modal-close:hover,
    #itemModal .inventory-modal-close:focus-visible,
    #restockModal .inventory-modal-close:hover,
    #restockModal .inventory-modal-close:focus-visible,
    #issueModal .inventory-modal-close:hover,
    #issueModal .inventory-modal-close:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-1px) !important;
        outline: none;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .18), 0 14px 24px rgba(112, 19, 27, .16) !important;
    }

    /* Appointments interaction parity: cards, controls, and dropdowns */
    body.admin-inventory-page .inventory-modern-card {
        box-shadow:
            0 15px 30px rgba(15, 23, 42, .14),
            0 5px 12px rgba(15, 23, 42, .08),
            0 0 0 1px rgba(15, 23, 42, .025) !important;
    }

    body.admin-inventory-page .inventory-modern-card.is-clickable {
        box-shadow: 0 16px 30px rgba(112, 19, 27, .24) !important;
    }

    body.admin-inventory-page .inventory-modern-card:hover,
    body.admin-inventory-page .inventory-modern-card:focus-visible,
    body.admin-inventory-page .inventory-modern-card.is-clickable:hover,
    body.admin-inventory-page .inventory-modern-card.is-clickable:focus-visible {
        box-shadow:
            0 18px 34px rgba(112, 19, 27, .22),
            0 0 0 1px rgba(250, 204, 21, .28) !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card,
    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card.is-clickable {
        box-shadow:
            0 18px 36px rgba(0, 0, 0, .42),
            0 7px 16px rgba(0, 0, 0, .30),
            0 0 0 1px rgba(250, 204, 21, .08) !important;
    }

    body.admin-inventory-page .inventory-search-wrap,
    body.admin-inventory-page .inventory-search-shell.is-open .inventory-search-wrap {
        cursor: text;
        transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease !important;
        box-shadow:
            0 15px 30px rgba(15, 23, 42, .16),
            0 5px 12px rgba(15, 23, 42, .08) !important;
    }

    body.admin-inventory-page .inventory-search-wrap:hover,
    body.admin-inventory-page .inventory-search-wrap:focus-within {
        border-color: #facc15 !important;
        transform: translateY(-1px);
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, .14),
            0 16px 30px rgba(112, 19, 27, .16) !important;
    }

    body.admin-inventory-page .inventory-filter-toggle,
    body.admin-inventory-page .inventory-actions-toggle {
        width: 118px !important;
        min-width: 118px !important;
        max-width: 118px !important;
        height: 42px !important;
        min-height: 42px !important;
        padding: 0 14px !important;
        border-radius: 12px !important;
        gap: 8px !important;
        font-size: 12px !important;
        line-height: 1 !important;
        box-shadow:
            0 16px 30px rgba(15, 23, 42, .24),
            0 5px 12px rgba(15, 23, 42, .12) !important;
    }

    body.admin-inventory-page .inventory-filter-toggle {
        height: 48px !important;
        min-height: 48px !important;
    }

    body.admin-inventory-page .btn-add:not(.inventory-action-card),
    body.admin-inventory-page .inventory-manage-btn {
        min-height: 42px !important;
        height: 42px !important;
        padding: 0 18px !important;
        border-radius: 12px !important;
        border: 1px solid #7f1d2d !important;
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
        color: #ffffff !important;
        font-size: 12px !important;
        font-weight: 800 !important;
        line-height: 1 !important;
        box-shadow:
            0 16px 30px rgba(15, 23, 42, .24),
            0 5px 12px rgba(15, 23, 42, .12) !important;
    }

    body.admin-inventory-page .btn-add:not(.inventory-action-card):hover,
    body.admin-inventory-page .btn-add:not(.inventory-action-card):focus-visible,
    body.admin-inventory-page .inventory-manage-btn:hover,
    body.admin-inventory-page .inventory-manage-btn:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-1px) !important;
        outline: none;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, .18),
            0 16px 30px rgba(112, 19, 27, .18) !important;
    }

    body.admin-inventory-page .inventory-btn-cancel:not(.inventory-modal-close):not(.inventory-category-option) {
        min-height: 42px !important;
        height: 42px !important;
        padding: 0 18px !important;
        border-radius: 12px !important;
        border: 1px solid #e4c8ce !important;
        background: #ffffff !important;
        color: #70131B !important;
        font-size: 12px !important;
        font-weight: 800 !important;
        line-height: 1 !important;
        box-shadow:
            0 12px 24px rgba(112, 19, 27, .10),
            0 3px 10px rgba(15, 23, 42, .05) !important;
    }

    body.admin-inventory-page .inventory-btn-cancel:not(.inventory-modal-close):not(.inventory-category-option):hover,
    body.admin-inventory-page .inventory-btn-cancel:not(.inventory-modal-close):not(.inventory-category-option):focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-1px) !important;
        outline: none;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, .16),
            0 14px 26px rgba(112, 19, 27, .14) !important;
    }

    body.admin-inventory-page .inventory-actions-toggle {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        border-color: #e4c8ce !important;
        background: #ffffff !important;
        color: #70131B !important;
    }

    body.admin-inventory-page .inventory-actions-state-icon {
        width: 18px;
        height: 18px;
        flex-shrink: 0;
    }

    body.admin-inventory-page .inventory-actions-toggle .inventory-actions-state-icon,
    body.admin-inventory-page .inventory-actions-toggle .inventory-actions-state-icon path {
        color: inherit !important;
        stroke: currentColor !important;
        fill: none !important;
    }

    body.admin-inventory-page .inventory-actions-state-icon path {
        transition: transform 260ms cubic-bezier(.2, .8, .2, 1), opacity 180ms ease;
        vector-effect: non-scaling-stroke;
    }

    body.admin-inventory-page .inventory-actions-state-icon .actions-bar-top { transform-origin: 12px 6px; }
    body.admin-inventory-page .inventory-actions-state-icon .actions-bar-middle { transform-origin: 12px 12px; }
    body.admin-inventory-page .inventory-actions-state-icon .actions-bar-bottom { transform-origin: 12px 18px; }

    body.admin-inventory-page .inventory-actions-dropdown.is-open .actions-bar-top {
        transform: translateY(2.5px) rotate(-45deg) scaleX(.7071);
    }

    body.admin-inventory-page .inventory-actions-dropdown.is-open .actions-bar-middle {
        opacity: 0;
        transform: scaleX(0);
    }

    body.admin-inventory-page .inventory-actions-dropdown.is-open .actions-bar-bottom {
        transform: translateY(-2.5px) rotate(45deg) scaleX(.7071);
    }

    @media (prefers-reduced-motion: reduce) {
        body.admin-inventory-page .inventory-actions-state-icon path { transition: none; }
    }

    body.admin-inventory-page .inventory-actions-toggle::after,
    body.admin-inventory-page .inventory-actions-menu-item::after,
    body.admin-inventory-page .inventory-subfilter-pill::after,
    body.admin-inventory-page .restock-quick-btn::after,
    body.admin-inventory-page .inventory-category-menu .inventory-category-option::after,
    body.admin-inventory-page .inventory-medicine-type-option::after,
    body.admin-inventory-page .inventory-unit-option::after,
    body.admin-inventory-page .inventory-dispensing-unit-option::after {
        content: "";
        position: absolute;
        top: -40%;
        left: -130%;
        width: 120%;
        height: 180%;
        background: linear-gradient(115deg, rgba(255, 247, 181, 0) 0%, rgba(255, 247, 181, .72) 45%, rgba(255, 247, 181, 0) 100%);
        transform: skewX(-20deg);
        transition: left 1.05s ease;
        pointer-events: none;
        z-index: 0;
    }

    body.admin-inventory-page .inventory-actions-toggle > *,
    body.admin-inventory-page .inventory-actions-menu-item > * {
        position: relative;
        z-index: 1;
        color: inherit !important;
    }

    body.admin-inventory-page .inventory-actions-toggle:hover,
    body.admin-inventory-page .inventory-actions-toggle:focus-visible,
    body.admin-inventory-page .inventory-actions-dropdown.is-open .inventory-actions-toggle {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-1px);
        outline: none;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, .16),
            0 14px 26px rgba(112, 19, 27, .14) !important;
    }

    body.admin-inventory-page .inventory-actions-toggle:hover::after,
    body.admin-inventory-page .inventory-actions-toggle:focus-visible::after,
    body.admin-inventory-page .inventory-actions-menu-item:hover::after,
    body.admin-inventory-page .inventory-actions-menu-item:focus-visible::after,
    body.admin-inventory-page .inventory-subfilter-pill:hover::after,
    body.admin-inventory-page .inventory-subfilter-pill:focus-visible::after,
    body.admin-inventory-page .restock-quick-btn:hover::after,
    body.admin-inventory-page .restock-quick-btn:focus-visible::after,
    body.admin-inventory-page .inventory-category-menu .inventory-category-option:hover::after,
    body.admin-inventory-page .inventory-category-menu .inventory-category-option:focus-visible::after,
    body.admin-inventory-page .inventory-medicine-type-option:hover::after,
    body.admin-inventory-page .inventory-medicine-type-option:focus-visible::after,
    body.admin-inventory-page .inventory-unit-option:hover::after,
    body.admin-inventory-page .inventory-unit-option:focus-visible::after,
    body.admin-inventory-page .inventory-dispensing-unit-option:hover::after,
    body.admin-inventory-page .inventory-dispensing-unit-option:focus-visible::after {
        left: 125%;
    }

    body.admin-inventory-page .inventory-actions-menu {
        width: 202px;
        flex-direction: row;
        gap: 8px;
        padding: 8px;
        border: 1px solid #ead3d7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 22px 48px rgba(15, 23, 42, .18);
    }

    body.admin-inventory-page .inventory-actions-menu.is-floating {
        position: fixed;
        display: flex;
        right: auto;
        transform: none;
        box-sizing: border-box;
        overflow-x: hidden;
        overflow-y: auto;
        overscroll-behavior: contain;
        scrollbar-width: thin;
        scrollbar-color: #d5aa35 transparent;
        z-index: 1100;
    }

    body.admin-inventory-page .inventory-actions-menu.is-floating > button {
        flex-shrink: 0;
    }

    body.admin-inventory-page .inventory-actions-menu-item {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        flex: 0 0 40px;
        width: 40px;
        height: 40px;
        min-height: 40px;
        justify-content: center;
        padding: 0;
        border: 1px solid #ead3d7;
        border-radius: 8px;
        background: #ffffff;
        color: #70131B;
        font-size: 13px;
        font-weight: 900;
        box-shadow: none;
    }

    body.admin-inventory-page .inventory-actions-menu-item svg {
        width: 20px;
        height: 20px;
        flex-shrink: 0;
    }

    body.admin-inventory-page .inventory-action-tooltip {
        position: fixed;
        z-index: 1101;
        pointer-events: none;
        max-width: calc(100vw - 24px);
        padding: 6px 10px;
        border: 1px solid #ead3d7;
        border-radius: 7px;
        background: #70131B;
        color: #ffffff;
        font-size: 12px;
        font-weight: 700;
        line-height: 1.3;
        box-shadow: 0 5px 14px rgba(15, 23, 42, .18);
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-action-tooltip {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
    }

    body.admin-inventory-page #restockModal .inventory-modal-title-icon svg,
    body.admin-inventory-page #issueModal .inventory-modal-title-icon svg {
        stroke-width: 1.5;
    }

    body.admin-inventory-page .inventory-actions-menu-item:hover,
    body.admin-inventory-page .inventory-actions-menu-item:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        transform: translateY(-1px);
        outline: none;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24);
    }

    body.admin-inventory-page .inventory-subfilter-bar {
        border-radius: 12px;
        box-shadow: 0 12px 24px rgba(112, 19, 27, .08);
    }

    body.admin-inventory-page .inventory-subfilter-pill,
    body.admin-inventory-page .restock-quick-btn {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        min-height: 38px;
        padding: 0 12px;
        border-radius: 8px;
        border: 1px solid #ead3d7;
        background: #ffffff;
        color: #70131B !important;
        font-size: 12px;
        font-weight: 900;
        box-shadow: none;
    }

    body.admin-inventory-page .inventory-subfilter-pill.is-active {
        border-color: #70131B;
        background: #70131B;
        color: #ffffff !important;
    }

    body.admin-inventory-page .inventory-subfilter-pill:hover,
    body.admin-inventory-page .inventory-subfilter-pill:focus-visible,
    body.admin-inventory-page .inventory-subfilter-pill.is-active:hover,
    body.admin-inventory-page .inventory-subfilter-pill.is-active:focus-visible,
    body.admin-inventory-page .restock-quick-btn:hover,
    body.admin-inventory-page .restock-quick-btn:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B !important;
        transform: translateY(-1px);
        outline: none;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24);
    }

    body.admin-inventory-page .inventory-category-display,
    body.admin-inventory-page .inventory-medicine-type-display,
    body.admin-inventory-page .inventory-unit-display,
    body.admin-inventory-page .inventory-dispensing-unit-display,
    body.admin-inventory-page .inventory-import-select {
        min-height: 42px !important;
        height: 42px !important;
        padding: 0 42px 0 12px !important;
        border: 1px solid #e4c8ce !important;
        border-radius: 10px !important;
        background-color: #ffffff !important;
        background-image: none !important;
        color: #70131B !important;
        font-size: 13px !important;
        font-weight: 800 !important;
        box-shadow:
            0 10px 20px rgba(112, 19, 27, .08),
            0 2px 7px rgba(15, 23, 42, .04) !important;
        transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease !important;
    }

    body.admin-inventory-page .inventory-category-display,
    body.admin-inventory-page .inventory-medicine-type-display,
    body.admin-inventory-page .inventory-unit-display,
    body.admin-inventory-page .inventory-dispensing-unit-display {
        position: relative;
        isolation: isolate;
        overflow: hidden;
    }

    body.admin-inventory-page .inventory-category-display::before,
    body.admin-inventory-page .inventory-medicine-type-display::before,
    body.admin-inventory-page .inventory-unit-display::before,
    body.admin-inventory-page .inventory-dispensing-unit-display::before,
    body.admin-inventory-page #inventoryImportCategoryOptions .inventory-category-option::before {
        content: "";
        position: absolute;
        top: -40%;
        left: -130%;
        width: 120%;
        height: 180%;
        background: linear-gradient(115deg, rgba(255, 247, 181, 0) 0%, rgba(255, 247, 181, .72) 45%, rgba(255, 247, 181, 0) 100%);
        transform: skewX(-20deg);
        transition: left 1.05s ease;
        pointer-events: none;
        z-index: 0;
    }

    body.admin-inventory-page .inventory-import-select {
        appearance: none;
        -webkit-appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='none'%3E%3Cpath d='m6 8 4 4 4-4' stroke='%2370131B' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") !important;
        background-repeat: no-repeat !important;
        background-position: right 12px center !important;
        background-size: 16px !important;
    }

    body.admin-inventory-page .inventory-category-display:hover,
    body.admin-inventory-page .inventory-category-display:focus,
    body.admin-inventory-page .inventory-category-display.is-open,
    body.admin-inventory-page .inventory-medicine-type-display:hover,
    body.admin-inventory-page .inventory-medicine-type-display:focus,
    body.admin-inventory-page .inventory-medicine-type-display.is-open,
    body.admin-inventory-page .inventory-unit-display:hover,
    body.admin-inventory-page .inventory-unit-display:focus,
    body.admin-inventory-page .inventory-unit-display.is-open,
    body.admin-inventory-page .inventory-dispensing-unit-display:hover,
    body.admin-inventory-page .inventory-dispensing-unit-display:focus,
    body.admin-inventory-page .inventory-dispensing-unit-display.is-open,
    body.admin-inventory-page .inventory-import-select:hover,
    body.admin-inventory-page .inventory-import-select:focus {
        border-color: #facc15 !important;
        background-color: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-1px);
        outline: none;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, .14),
            0 14px 26px rgba(112, 19, 27, .12) !important;
    }

    body.admin-inventory-page .inventory-category-display:hover::before,
    body.admin-inventory-page .inventory-category-display:focus::before,
    body.admin-inventory-page .inventory-medicine-type-display:hover::before,
    body.admin-inventory-page .inventory-medicine-type-display:focus::before,
    body.admin-inventory-page .inventory-unit-display:hover::before,
    body.admin-inventory-page .inventory-unit-display:focus::before,
    body.admin-inventory-page .inventory-dispensing-unit-display:hover::before,
    body.admin-inventory-page .inventory-dispensing-unit-display:focus::before,
    body.admin-inventory-page #inventoryImportCategoryOptions .inventory-category-option:hover::before,
    body.admin-inventory-page #inventoryImportCategoryOptions .inventory-category-option:focus-visible::before {
        left: 125%;
    }

    body.admin-inventory-page .inventory-category-menu,
    body.admin-inventory-page .inventory-medicine-type-menu,
    body.admin-inventory-page .inventory-unit-menu,
    body.admin-inventory-page .inventory-dispensing-unit-menu,
    body > .inventory-medicine-type-menu,
    body > .inventory-unit-menu,
    body > .inventory-dispensing-unit-menu {
        gap: 8px;
        padding: 8px;
        border: 1px solid #ead3d7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 22px 48px rgba(15, 23, 42, .18);
    }

    body.admin-inventory-page .inventory-medicine-type-search,
    body.admin-inventory-page .inventory-unit-search,
    body.admin-inventory-page .inventory-dispensing-unit-search,
    body > .inventory-medicine-type-menu .inventory-medicine-type-search,
    body > .inventory-unit-menu .inventory-unit-search,
    body > .inventory-dispensing-unit-menu .inventory-dispensing-unit-search {
        min-height: 40px;
        padding: 0 12px;
        border: 1px solid #e4c8ce;
        border-radius: 8px;
        background: #ffffff;
        color: #0f172a;
        box-shadow: none;
    }

    body.admin-inventory-page .inventory-medicine-type-options,
    body.admin-inventory-page .inventory-unit-options,
    body.admin-inventory-page .inventory-dispensing-unit-options,
    body > .inventory-medicine-type-menu .inventory-medicine-type-options,
    body > .inventory-unit-menu .inventory-unit-options,
    body > .inventory-dispensing-unit-menu .inventory-dispensing-unit-options {
        gap: 8px;
    }

    body.admin-inventory-page .inventory-category-menu .inventory-category-option,
    body.admin-inventory-page .inventory-medicine-type-option,
    body.admin-inventory-page .inventory-unit-option,
    body.admin-inventory-page .inventory-dispensing-unit-option,
    body > .inventory-medicine-type-menu .inventory-medicine-type-option,
    body > .inventory-unit-menu .inventory-unit-option,
    body > .inventory-dispensing-unit-menu .inventory-dispensing-unit-option {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        min-height: 38px;
        padding: 0 12px;
        border: 1px solid #ead3d7;
        border-radius: 8px;
        background: #ffffff;
        color: #70131B !important;
        font-size: 13px;
        font-weight: 900;
        box-shadow: none;
        transform: none;
    }

    body.admin-inventory-page .inventory-category-menu .inventory-category-option.is-selected,
    body.admin-inventory-page .inventory-medicine-type-option.is-selected,
    body.admin-inventory-page .inventory-unit-option.is-selected,
    body.admin-inventory-page .inventory-dispensing-unit-option.is-selected,
    body > .inventory-medicine-type-menu .inventory-medicine-type-option.is-selected,
    body > .inventory-unit-menu .inventory-unit-option.is-selected,
    body > .inventory-dispensing-unit-menu .inventory-dispensing-unit-option.is-selected {
        border-color: #70131B;
        background: #70131B;
        color: #ffffff !important;
    }

    body.admin-inventory-page .inventory-category-menu .inventory-category-option:hover,
    body.admin-inventory-page .inventory-category-menu .inventory-category-option:focus-visible,
    body.admin-inventory-page .inventory-medicine-type-option:hover,
    body.admin-inventory-page .inventory-medicine-type-option:focus-visible,
    body.admin-inventory-page .inventory-unit-option:hover,
    body.admin-inventory-page .inventory-unit-option:focus-visible,
    body.admin-inventory-page .inventory-dispensing-unit-option:hover,
    body.admin-inventory-page .inventory-dispensing-unit-option:focus-visible,
    body > .inventory-medicine-type-menu .inventory-medicine-type-option:hover,
    body > .inventory-unit-menu .inventory-unit-option:hover,
    body > .inventory-dispensing-unit-menu .inventory-dispensing-unit-option:hover {
        border-color: #facc15;
        background: #facc15;
        color: #70131B !important;
        transform: translateY(-1px);
        outline: none;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24);
    }

    body.admin-inventory-page .inventory-import-select option {
        background: #ffffff;
        color: #70131B;
        font-weight: 800;
    }

    body.admin-inventory-page .inventory-import-select option:checked {
        background: #70131B;
        color: #ffffff;
    }

    body.admin-inventory-page #issueModal .issue-reason-group {
        position: relative;
        z-index: 12;
        overflow: visible;
    }

    body.admin-inventory-page .issue-reason-wrap {
        position: relative;
        width: 100%;
    }

    body.admin-inventory-page .issue-reason-native {
        position: absolute !important;
        width: 1px !important;
        height: 1px !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        opacity: 0;
        pointer-events: none;
    }

    body.admin-inventory-page .issue-reason-display {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        width: 100%;
        min-height: 42px;
        padding: 0 12px;
        border: 1px solid #e4c8ce;
        border-radius: 10px;
        background: #ffffff;
        color: #70131B;
        font-size: 13px;
        font-weight: 800;
        text-align: left;
        cursor: pointer;
        box-shadow:
            0 10px 20px rgba(112, 19, 27, .08),
            0 2px 7px rgba(15, 23, 42, .04);
        transition: border-color .18s ease, background-color .18s ease, color .18s ease, box-shadow .18s ease, transform .18s ease;
    }

    body.admin-inventory-page .issue-reason-display::before,
    body.admin-inventory-page .issue-reason-option::before {
        content: "";
        position: absolute;
        top: -40%;
        left: -130%;
        width: 120%;
        height: 180%;
        background: linear-gradient(115deg, rgba(255, 247, 181, 0) 0%, rgba(255, 247, 181, .72) 45%, rgba(255, 247, 181, 0) 100%);
        transform: skewX(-20deg);
        transition: left 1.05s ease;
        pointer-events: none;
        z-index: 0;
    }

    body.admin-inventory-page .issue-reason-display > span,
    body.admin-inventory-page .issue-reason-display > svg,
    body.admin-inventory-page .issue-reason-option > span {
        position: relative;
        z-index: 1;
    }

    body.admin-inventory-page .issue-reason-arrow {
        width: 15px;
        height: 15px;
        flex: 0 0 15px;
        transition: transform .18s ease;
    }

    body.admin-inventory-page .issue-reason-wrap.is-open .issue-reason-arrow {
        transform: rotate(180deg);
    }

    body.admin-inventory-page .issue-reason-display:hover,
    body.admin-inventory-page .issue-reason-display:focus-visible,
    body.admin-inventory-page .issue-reason-wrap.is-open .issue-reason-display {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        transform: translateY(-1px);
        outline: none;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, .14),
            0 14px 26px rgba(112, 19, 27, .12);
    }

    body.admin-inventory-page .issue-reason-display:hover::before,
    body.admin-inventory-page .issue-reason-display:focus-visible::before,
    body.admin-inventory-page .issue-reason-option:hover::before,
    body.admin-inventory-page .issue-reason-option:focus-visible::before {
        left: 125%;
    }

    body.admin-inventory-page .issue-reason-menu {
        position: absolute;
        top: calc(100% + 8px);
        left: 0;
        right: 0;
        z-index: 40;
        display: none;
        gap: 8px;
        padding: 8px;
        border: 1px solid #ead3d7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 22px 48px rgba(15, 23, 42, .18);
    }

    body.admin-inventory-page .issue-reason-wrap.is-open .issue-reason-menu {
        display: grid;
        animation: inventoryIssueReasonOpen .18s ease-out;
    }

    body.admin-inventory-page .issue-reason-option {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        display: flex;
        align-items: center;
        width: 100%;
        min-height: 38px;
        padding: 0 12px;
        border: 1px solid #ead3d7;
        border-radius: 8px;
        background: #ffffff;
        color: #70131B;
        font-size: 13px;
        font-weight: 900;
        text-align: left;
        cursor: pointer;
        transition: border-color .18s ease, background-color .18s ease, color .18s ease, box-shadow .18s ease, transform .18s ease;
    }

    body.admin-inventory-page .issue-reason-option.is-selected {
        border-color: #70131B;
        background: #70131B;
        color: #ffffff;
    }

    body.admin-inventory-page .issue-reason-option:hover,
    body.admin-inventory-page .issue-reason-option:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        transform: translateY(-1px);
        outline: none;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24);
    }

    @keyframes inventoryIssueReasonOpen {
        from {
            opacity: 0;
            transform: translateY(-5px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    html[data-theme="dark"] body.admin-inventory-page .issue-reason-display {
        border-color: rgba(250, 204, 21, .20);
        background: #182334;
        color: #ffffff;
        box-shadow: 0 14px 28px rgba(0, 0, 0, .32);
    }

    html[data-theme="dark"] body.admin-inventory-page .issue-reason-menu {
        border-color: rgba(255, 255, 255, .16);
        background: #182334;
        box-shadow: 0 22px 48px rgba(0, 0, 0, .38);
    }

    html[data-theme="dark"] body.admin-inventory-page .issue-reason-option {
        border-color: rgba(255, 255, 255, .16);
        background: #223044;
        color: #f8fafc;
    }

    html[data-theme="dark"] body.admin-inventory-page .issue-reason-option.is-selected {
        border-color: #9f1d2d;
        background: #9f1d2d;
        color: #ffffff;
    }

    html[data-theme="dark"] body.admin-inventory-page .issue-reason-display:hover,
    html[data-theme="dark"] body.admin-inventory-page .issue-reason-display:focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .issue-reason-wrap.is-open .issue-reason-display,
    html[data-theme="dark"] body.admin-inventory-page .issue-reason-option:hover,
    html[data-theme="dark"] body.admin-inventory-page .issue-reason-option:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
    }

    body.admin-inventory-page #inventoryImportCategoryOptions .inventory-category-option {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        min-height: 38px !important;
        padding: 0 12px !important;
        border: 1px solid #ead3d7 !important;
        border-radius: 8px !important;
        background: #ffffff !important;
        color: #70131B !important;
        font-size: 12px !important;
        font-weight: 900 !important;
        box-shadow: none !important;
    }

    body.admin-inventory-page #inventoryImportCategoryOptions .inventory-category-option:hover,
    body.admin-inventory-page #inventoryImportCategoryOptions .inventory-category-option:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-1px);
        outline: none;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24) !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-search-wrap,
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-toggle,
    html[data-theme="dark"] body.admin-inventory-page .inventory-actions-toggle,
    html[data-theme="dark"] body.admin-inventory-page .btn-add:not(.inventory-action-card),
    html[data-theme="dark"] body.admin-inventory-page .inventory-manage-btn {
        box-shadow:
            0 16px 30px rgba(0, 0, 0, .44),
            0 5px 14px rgba(0, 0, 0, .28) !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-btn-cancel:not(.inventory-modal-close):not(.inventory-category-option),
    html[data-theme="dark"] body.admin-inventory-page .inventory-actions-toggle,
    html[data-theme="dark"] body.admin-inventory-page .inventory-category-display,
    html[data-theme="dark"] body.admin-inventory-page .inventory-medicine-type-display,
    html[data-theme="dark"] body.admin-inventory-page .inventory-unit-display,
    html[data-theme="dark"] body.admin-inventory-page .inventory-dispensing-unit-display,
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-select {
        border-color: rgba(250, 204, 21, .20) !important;
        background-color: #182334 !important;
        color: #ffffff !important;
        box-shadow: 0 14px 28px rgba(0, 0, 0, .32) !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-import-select {
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='none'%3E%3Cpath d='m6 8 4 4 4-4' stroke='%23FACC15' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-actions-menu,
    html[data-theme="dark"] body.admin-inventory-page .inventory-category-menu,
    html[data-theme="dark"] body.admin-inventory-page .inventory-medicine-type-menu,
    html[data-theme="dark"] body.admin-inventory-page .inventory-unit-menu,
    html[data-theme="dark"] body.admin-inventory-page .inventory-dispensing-unit-menu,
    html[data-theme="dark"] body > .inventory-medicine-type-menu,
    html[data-theme="dark"] body > .inventory-unit-menu,
    html[data-theme="dark"] body > .inventory-dispensing-unit-menu {
        border-color: rgba(255, 255, 255, .16);
        background: #182334;
        box-shadow: 0 22px 48px rgba(0, 0, 0, .38);
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-actions-menu-item,
    html[data-theme="dark"] body.admin-inventory-page .inventory-subfilter-pill,
    html[data-theme="dark"] body.admin-inventory-page .restock-quick-btn,
    html[data-theme="dark"] body.admin-inventory-page .inventory-category-menu .inventory-category-option,
    html[data-theme="dark"] body.admin-inventory-page .inventory-medicine-type-option,
    html[data-theme="dark"] body.admin-inventory-page .inventory-unit-option,
    html[data-theme="dark"] body.admin-inventory-page .inventory-dispensing-unit-option,
    html[data-theme="dark"] body > .inventory-medicine-type-menu .inventory-medicine-type-option,
    html[data-theme="dark"] body > .inventory-unit-menu .inventory-unit-option,
    html[data-theme="dark"] body > .inventory-dispensing-unit-menu .inventory-dispensing-unit-option {
        border-color: rgba(255, 255, 255, .16);
        background: #223044;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-subfilter-pill.is-active,
    html[data-theme="dark"] body.admin-inventory-page .inventory-category-menu .inventory-category-option.is-selected,
    html[data-theme="dark"] body.admin-inventory-page .inventory-medicine-type-option.is-selected,
    html[data-theme="dark"] body.admin-inventory-page .inventory-unit-option.is-selected,
    html[data-theme="dark"] body.admin-inventory-page .inventory-dispensing-unit-option.is-selected,
    html[data-theme="dark"] body > .inventory-medicine-type-menu .inventory-medicine-type-option.is-selected,
    html[data-theme="dark"] body > .inventory-unit-menu .inventory-unit-option.is-selected,
    html[data-theme="dark"] body > .inventory-dispensing-unit-menu .inventory-dispensing-unit-option.is-selected {
        border-color: #9f1d2d;
        background: #9f1d2d;
        color: #ffffff !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-actions-menu-item:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-actions-menu-item:focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .inventory-subfilter-pill:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-subfilter-pill:focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .restock-quick-btn:hover,
    html[data-theme="dark"] body.admin-inventory-page .restock-quick-btn:focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .inventory-category-menu .inventory-category-option:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-medicine-type-option:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-unit-option:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-dispensing-unit-option:hover,
    html[data-theme="dark"] body > .inventory-medicine-type-menu .inventory-medicine-type-option:hover,
    html[data-theme="dark"] body > .inventory-unit-menu .inventory-unit-option:hover,
    html[data-theme="dark"] body > .inventory-dispensing-unit-menu .inventory-dispensing-unit-option:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-btn-cancel:not(.inventory-modal-close):not(.inventory-category-option):hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-btn-cancel:not(.inventory-modal-close):not(.inventory-category-option):focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .inventory-actions-toggle:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-actions-toggle:focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .inventory-actions-dropdown.is-open .inventory-actions-toggle {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-category-display:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-category-display:focus,
    html[data-theme="dark"] body.admin-inventory-page .inventory-category-display.is-open,
    html[data-theme="dark"] body.admin-inventory-page .inventory-medicine-type-display:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-medicine-type-display:focus,
    html[data-theme="dark"] body.admin-inventory-page .inventory-medicine-type-display.is-open,
    html[data-theme="dark"] body.admin-inventory-page .inventory-unit-display:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-unit-display:focus,
    html[data-theme="dark"] body.admin-inventory-page .inventory-unit-display.is-open,
    html[data-theme="dark"] body.admin-inventory-page .inventory-dispensing-unit-display:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-dispensing-unit-display:focus,
    html[data-theme="dark"] body.admin-inventory-page .inventory-dispensing-unit-display.is-open,
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-select:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-select:focus {
        border-color: #facc15 !important;
        background-color: #facc15 !important;
        color: #70131B !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-medicine-type-search,
    html[data-theme="dark"] body.admin-inventory-page .inventory-unit-search,
    html[data-theme="dark"] body.admin-inventory-page .inventory-dispensing-unit-search,
    html[data-theme="dark"] body > .inventory-medicine-type-menu .inventory-medicine-type-search,
    html[data-theme="dark"] body > .inventory-unit-menu .inventory-unit-search,
    html[data-theme="dark"] body > .inventory-dispensing-unit-menu .inventory-dispensing-unit-search {
        border-color: rgba(255, 255, 255, .16);
        background: #223044;
        color: #ffffff;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-import-select option {
        background: #182334;
        color: #ffffff;
    }

    html[data-theme="dark"] body.admin-inventory-page #inventoryImportCategoryOptions .inventory-category-option {
        border-color: rgba(255, 255, 255, .16) !important;
        background: #223044 !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] body.admin-inventory-page #inventoryImportCategoryOptions .inventory-category-option:hover,
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportCategoryOptions .inventory-category-option:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }

    /* Final dark-mode surfaces for Import Inventory and Add Item */
    #inventoryImportModal .modal-box {
        height: auto !important;
        min-height: 0 !important;
        max-height: calc(100dvh - clamp(18px, 3vw, 40px)) !important;
    }

    #inventoryImportModal form {
        display: flex;
        flex-direction: column;
        min-height: 0;
    }

    html[data-theme="dark"] #inventoryImportModal .modal-box,
    html[data-theme="dark"] #itemModal .modal-box {
        background: #0f172a !important;
        border-left-color: rgba(250, 204, 21, .18) !important;
        border-right-color: rgba(250, 204, 21, .18) !important;
        box-shadow: 0 26px 64px rgba(0, 0, 0, .48) !important;
    }

    html[data-theme="dark"] #inventoryImportModal .inventory-modal-body,
    html[data-theme="dark"] #itemModal .inventory-modal-body,
    html[data-theme="dark"] #inventoryImportModal .modal-actions-row,
    html[data-theme="dark"] #itemModal .modal-actions-row {
        background: #0f172a !important;
        border-color: rgba(250, 204, 21, .16) !important;
    }

    html[data-theme="dark"] #inventoryImportModal .modal-actions-row,
    html[data-theme="dark"] #itemModal .modal-actions-row {
        border-top: 1px solid rgba(250, 204, 21, .16) !important;
    }

    html[data-theme="dark"] #inventoryImportModal .inventory-import-drop {
        border-color: rgba(250, 204, 21, .32) !important;
        background: #1f2937 !important;
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, .04),
            0 16px 32px rgba(0, 0, 0, .24) !important;
    }

    html[data-theme="dark"] #inventoryImportModal .inventory-import-drop label,
    html[data-theme="dark"] #inventoryImportModal .inventory-import-note {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #inventoryImportModal .inventory-import-note {
        color: #cbd5e1 !important;
    }

    html[data-theme="dark"] #inventoryImportModal input[type="file"] {
        border-color: rgba(250, 204, 21, .22) !important;
        background: #111827 !important;
        color: #f8fafc !important;
        color-scheme: dark;
    }

    html[data-theme="dark"] #inventoryImportModal input[type="file"]::file-selector-button {
        min-height: 32px;
        margin-right: 12px;
        padding: 0 12px;
        border: 1px solid rgba(250, 204, 21, .28);
        border-radius: 8px;
        background: #223044;
        color: #ffffff;
        font-weight: 800;
        cursor: pointer;
    }

    html[data-theme="dark"] #inventoryImportModal input[type="file"]::file-selector-button:hover {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
    }

    html[data-theme="dark"] #itemModal .modal-form-panel,
    html[data-theme="dark"] #itemModal .inventory-subgroup {
        border-color: rgba(250, 204, 21, .18) !important;
        background: #111827 !important;
    }

    html[data-theme="dark"] #itemModal .form-group,
    html[data-theme="dark"] #itemModal .inventory-subgroup .form-group {
        border-color: rgba(148, 163, 184, .24) !important;
        background: #1f2937 !important;
    }

    html[data-theme="dark"] #itemModal .form-group label,
    html[data-theme="dark"] #itemModal .modal-panel-title,
    html[data-theme="dark"] #itemModal .form-control,
    html[data-theme="dark"] #itemModal .form-select {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #itemModal .form-control::placeholder,
    html[data-theme="dark"] #itemModal .form-select::placeholder,
    html[data-theme="dark"] #itemModal .form-note {
        color: #cbd5e1 !important;
        opacity: 1 !important;
    }

    html[data-theme="dark"] #itemModal input[type="date"],
    html[data-theme="dark"] #itemModal input[type="number"] {
        color-scheme: dark;
    }

    html[data-theme="dark"] #itemModal #minimumStockUnitLabel,
    html[data-theme="dark"] #itemModal #restockUnitLabel,
    html[data-theme="dark"] #itemModal #issueUnitLabel {
        color: #facc15 !important;
    }

    body.admin-inventory-page .inventory-category-wrap::after,
    body.admin-inventory-page .inventory-medicine-type-wrap::after,
    body.admin-inventory-page .inventory-unit-wrap::after,
    body.admin-inventory-page .inventory-dispensing-unit-wrap::after {
        top: 21px;
        right: 16px;
        width: 7px;
        height: 7px;
        border-right-width: 1.75px;
        border-bottom-width: 1.75px;
        transform: translateY(-65%) rotate(45deg);
    }

    body.admin-inventory-page .inventory-category-wrap::before,
    body.admin-inventory-page .inventory-medicine-type-wrap::before,
    body.admin-inventory-page .inventory-unit-wrap::before,
    body.admin-inventory-page .inventory-dispensing-unit-wrap::before {
        top: 21px;
        right: 36px;
        height: 18px;
    }

    body.admin-inventory-page .inventory-category-wrap.is-open::after,
    body.admin-inventory-page .inventory-medicine-type-wrap.is-open::after,
    body.admin-inventory-page .inventory-unit-wrap.is-open::after,
    body.admin-inventory-page .inventory-dispensing-unit-wrap.is-open::after {
        transform: translateY(-25%) rotate(225deg);
    }

    body.admin-inventory-page #itemModal .modal-box {
        width: min(100%, 1020px) !important;
    }

    body.admin-inventory-page #itemModal #itemForm .modal-actions-row .btn-add {
        min-width: 140px !important;
        min-height: 48px !important;
        height: 48px !important;
        padding: 0 24px !important;
        font-size: 13px !important;
    }

    body.admin-inventory-page #itemModal input.form-control,
    body.admin-inventory-page #itemModal textarea.form-control {
        min-height: 38px !important;
        padding: 8px 0 5px !important;
        border: 0 !important;
        border-bottom: 1px solid #cbd5e1 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }

    body.admin-inventory-page #itemModal input.form-control:hover,
    body.admin-inventory-page #itemModal textarea.form-control:hover {
        border-bottom-color: #d9a9b4 !important;
    }

    body.admin-inventory-page #itemModal input.form-control:focus,
    body.admin-inventory-page #itemModal textarea.form-control:focus {
        border: 0 !important;
        border-bottom: 2px solid #8f2230 !important;
        border-radius: 0 !important;
        outline: none !important;
        box-shadow: none !important;
    }

    html[data-theme="dark"] body.admin-inventory-page #itemModal input.form-control,
    html[data-theme="dark"] body.admin-inventory-page #itemModal textarea.form-control {
        border-bottom-color: rgba(203, 213, 225, .34) !important;
        background: transparent !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] body.admin-inventory-page #itemModal input.form-control:hover,
    html[data-theme="dark"] body.admin-inventory-page #itemModal textarea.form-control:hover {
        border-bottom-color: rgba(250, 204, 21, .58) !important;
    }

    html[data-theme="dark"] body.admin-inventory-page #itemModal input.form-control:focus,
    html[data-theme="dark"] body.admin-inventory-page #itemModal textarea.form-control:focus {
        border-bottom-color: #facc15 !important;
    }

    body.admin-inventory-page #inventoryImportModal .inventory-modal-head-main,
    body.admin-inventory-page #inventoryImportReviewModal .inventory-modal-head-main,
    body.admin-inventory-page #itemModal .inventory-modal-head-main,
    body.admin-inventory-page #restockModal .inventory-modal-head-main,
    body.admin-inventory-page #issueModal .inventory-modal-head-main,
    body.admin-inventory-page #viewItemModal .inventory-modal-head-main,
    body.admin-inventory-page #historyModal .inventory-modal-head-main {
        display: grid;
        grid-template-columns: 42px minmax(0, 1fr);
        grid-template-rows: max-content max-content;
        column-gap: 12px;
        row-gap: 3px;
        align-items: center;
        align-content: center;
    }

    body.admin-inventory-page #inventoryImportModal .inventory-modal-title-row,
    body.admin-inventory-page #inventoryImportReviewModal .inventory-modal-title-row,
    body.admin-inventory-page #itemModal .inventory-modal-title-row,
    body.admin-inventory-page #restockModal .inventory-modal-title-row,
    body.admin-inventory-page #issueModal .inventory-modal-title-row,
    body.admin-inventory-page #viewItemModal .inventory-modal-title-row,
    body.admin-inventory-page #historyModal .inventory-modal-title-row {
        display: contents;
    }

    body.admin-inventory-page #inventoryImportModal .inventory-modal-title-icon,
    body.admin-inventory-page #inventoryImportReviewModal .inventory-modal-title-icon,
    body.admin-inventory-page #itemModal .inventory-modal-title-icon,
    body.admin-inventory-page #restockModal .inventory-modal-title-icon,
    body.admin-inventory-page #issueModal .inventory-modal-title-icon,
    body.admin-inventory-page #viewItemModal .inventory-modal-title-icon,
    body.admin-inventory-page #historyModal .inventory-modal-title-icon {
        grid-column: 1;
        grid-row: 1 / span 2;
        align-self: center;
    }

    body.admin-inventory-page #inventoryImportModal .inventory-modal-title,
    body.admin-inventory-page #inventoryImportReviewModal .inventory-modal-title,
    body.admin-inventory-page #itemModal .inventory-modal-title,
    body.admin-inventory-page #restockModal .inventory-modal-title,
    body.admin-inventory-page #issueModal .inventory-modal-title,
    body.admin-inventory-page #viewItemModal .inventory-modal-title,
    body.admin-inventory-page #historyModal .inventory-modal-title {
        grid-column: 2;
        grid-row: 1;
        align-self: end;
        margin: 0 !important;
        line-height: 1.25;
    }

    body.admin-inventory-page #inventoryImportModal .inventory-modal-copy,
    body.admin-inventory-page #inventoryImportReviewModal .inventory-modal-copy,
    body.admin-inventory-page #itemModal .inventory-modal-copy,
    body.admin-inventory-page #restockModal .inventory-modal-copy,
    body.admin-inventory-page #issueModal .inventory-modal-copy,
    body.admin-inventory-page #viewItemModal .inventory-modal-copy,
    body.admin-inventory-page #historyModal .inventory-modal-copy {
        grid-column: 2;
        grid-row: 2;
        align-self: start;
        margin: 0 !important;
    }

    @media (max-width: 768px) {
        body.admin-inventory-page .inventory-filter-toggle,
        body.admin-inventory-page .inventory-actions-toggle {
            width: 100% !important;
            min-width: 100% !important;
            max-width: none !important;
        }

        body.admin-inventory-page .inventory-actions-dropdown,
        body.admin-inventory-page .inventory-actions {
            width: 100%;
        }

        body.admin-inventory-page .inventory-actions-menu {
            right: 0;
            top: calc(100% + 8px);
            transform: none;
            width: min(220px, calc(100vw - 40px));
        }
    }

    /* Keep Issue Stock actions visible while only the form fields scroll. */
    body.admin-inventory-page #issueModal .modal-box {
        overflow: hidden !important;
    }

    body.admin-inventory-page #issueModal #issueForm {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-height: 0;
        overflow: hidden;
    }

    body.admin-inventory-page #issueModal .inventory-modal-body {
        flex: 1 1 auto;
        min-height: 0;
        max-height: none !important;
        overflow-y: auto !important;
        scrollbar-width: thin;
        scrollbar-color: rgba(112, 19, 27, .52) transparent;
    }

    body.admin-inventory-page #issueModal .inventory-modal-body::-webkit-scrollbar {
        width: 7px;
        height: 7px;
    }

    body.admin-inventory-page #issueModal .inventory-modal-body::-webkit-scrollbar-track {
        background: transparent;
    }

    body.admin-inventory-page #issueModal .inventory-modal-body::-webkit-scrollbar-thumb {
        border-radius: 999px;
        background: rgba(112, 19, 27, .52);
    }

    body.admin-inventory-page #issueModal .modal-actions-row {
        position: relative;
        z-index: 14;
        flex: 0 0 auto;
        margin: 0;
        padding: 12px clamp(18px, 2.2vw, 26px);
        border-top: 1px solid rgba(112, 19, 27, .12);
        background: rgba(255, 255, 255, .98);
        box-shadow: 0 -12px 28px rgba(15, 23, 42, .07);
    }

    html[data-theme="dark"] body.admin-inventory-page #issueModal .inventory-modal-body {
        scrollbar-color: rgba(250, 204, 21, .52) transparent;
    }

    html[data-theme="dark"] body.admin-inventory-page #issueModal .inventory-modal-body::-webkit-scrollbar-thumb {
        background: rgba(250, 204, 21, .52);
    }

    html[data-theme="dark"] body.admin-inventory-page #issueModal .modal-actions-row {
        border-top-color: rgba(250, 204, 21, .16);
        background: #0f172a;
        box-shadow: 0 -12px 28px rgba(0, 0, 0, .28);
    }

    @media (max-width: 768px) {
        body.admin-inventory-page #issueModal .modal-box {
            height: calc(100dvh - 20px) !important;
            max-height: calc(100dvh - 20px) !important;
            overflow: hidden !important;
        }

        body.admin-inventory-page #issueModal .inventory-modal-body {
            max-height: none !important;
            padding: 14px !important;
        }

        body.admin-inventory-page #issueModal .modal-actions-row {
            padding: 10px 14px;
        }
    }

</style>
@endpush

@push('late-styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    body.admin-inventory-page .inventory-summary-head,
    body.admin-inventory-page .inventory-summary-tools {
        position: static !important;
        inset: auto !important;
    }

    body.admin-inventory-page .inventory-table-scroll #inventoryTable thead th {
        position: sticky;
        top: 0;
        z-index: 12;
        background: #fbf2f3 !important;
        box-shadow: 0 1px 0 rgba(112, 19, 27, .16);
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-table-scroll #inventoryTable thead th {
        background: #2b1720 !important;
        box-shadow: 0 1px 0 rgba(250, 204, 21, .20);
    }

    body.admin-inventory-page .inventory-table-pagination {
        width: 100%;
        max-width: 100%;
        min-width: 0;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto minmax(140px, auto);
        align-items: center;
        gap: 16px;
        margin-top: 16px;
        padding: 14px 16px;
        box-sizing: border-box;
        border: 1px solid rgba(250, 204, 21, .28);
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 12px 24px rgba(112, 19, 27, .10), 0 3px 10px rgba(15, 23, 42, .05);
    }

    body.admin-inventory-page .inventory-pagination-summary {
        min-width: 0;
        color: #334155;
        font-size: 12px;
        font-weight: 900;
    }

    body.admin-inventory-page .inventory-pagination-actions {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    body.admin-inventory-page .inventory-pagination-pages {
        display: contents;
    }

    body.admin-inventory-page .inventory-pagination-btn {
        min-width: 38px;
        min-height: 38px;
        padding: 0 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #ead8dc;
        border-radius: 8px;
        background: #ffffff;
        color: #70131B;
        font: inherit;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        box-shadow: 0 8px 18px rgba(15, 23, 42, .05);
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
    }

    body.admin-inventory-page .inventory-pagination-btn:hover:not(:disabled),
    body.admin-inventory-page .inventory-pagination-btn:focus-visible:not(:disabled),
    body.admin-inventory-page .inventory-page-size-trigger:hover,
    body.admin-inventory-page .inventory-page-size-trigger:focus-visible,
    body.admin-inventory-page .inventory-page-size-option:hover,
    body.admin-inventory-page .inventory-page-size-option:focus-visible,
    body.admin-inventory-page .inventory-page-size-option.is-selected:hover,
    body.admin-inventory-page .inventory-page-size-option.is-selected:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        transform: translateY(-1px);
        outline: none;
        box-shadow: 0 10px 20px rgba(250, 204, 21, .22);
    }

    body.admin-inventory-page .inventory-pagination-btn.is-active,
    body.admin-inventory-page .inventory-page-size-option.is-selected {
        border-color: #8f0015;
        background: #8f0015;
        color: #ffffff;
        cursor: default;
    }

    body.admin-inventory-page .inventory-pagination-btn:disabled:not(.is-active) {
        opacity: .45;
        cursor: not-allowed;
        box-shadow: none;
    }

    body.admin-inventory-page .inventory-page-size {
        position: relative;
        justify-self: end;
        width: 148px;
        min-width: 0;
    }

    body.admin-inventory-page .inventory-page-size-trigger {
        position: relative;
        width: 100%;
        min-height: 42px;
        padding: 0 34px 0 13px;
        display: inline-flex;
        align-items: center;
        justify-content: flex-start;
        border: 1px solid #ead3d7;
        border-radius: 10px;
        background: #ffffff;
        color: #70131B;
        font: inherit;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .10);
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
    }

    body.admin-inventory-page .inventory-page-size-trigger::after {
        content: "";
        position: absolute;
        right: 14px;
        top: 50%;
        width: 7px;
        height: 7px;
        border-right: 1.7px solid currentColor;
        border-bottom: 1.7px solid currentColor;
        transform: translateY(-65%) rotate(45deg);
        transition: transform .18s ease;
    }

    body.admin-inventory-page .inventory-page-size.is-open .inventory-page-size-trigger::after {
        transform: translateY(-35%) rotate(225deg);
    }

    body.admin-inventory-page .inventory-page-size-menu {
        position: absolute;
        right: 0;
        bottom: calc(100% + 8px);
        z-index: 90;
        display: none;
        width: 170px;
        gap: 8px;
        padding: 8px;
        border: 1px solid #ead3d7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 18px 36px rgba(15, 23, 42, .18);
    }

    body.admin-inventory-page .inventory-page-size.is-open .inventory-page-size-menu {
        display: grid;
    }

    body.admin-inventory-page .inventory-page-size-option {
        width: 100%;
        min-height: 38px;
        padding: 0 12px;
        display: inline-flex;
        align-items: center;
        justify-content: flex-start;
        border: 1px solid #ead3d7;
        border-radius: 8px;
        background: #ffffff;
        color: #70131B;
        font: inherit;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-table-pagination,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-menu {
        border-color: rgba(250, 204, 21, .18);
        background: #111827;
        box-shadow: 0 16px 32px rgba(0, 0, 0, .30);
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-pagination-summary {
        color: #f8fafc;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-pagination-btn,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-trigger,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option {
        border-color: rgba(255, 255, 255, .16);
        background: #182334;
        color: #f8fafc;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-pagination-btn.is-active,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option.is-selected {
        border-color: #9f1d2d;
        background: #9f1d2d;
        color: #ffffff;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-pagination-btn:hover:not(:disabled),
    html[data-theme="dark"] body.admin-inventory-page .inventory-pagination-btn:focus-visible:not(:disabled),
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-trigger:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-trigger:focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option:focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option.is-selected:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option.is-selected:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
    }

    @media (max-width: 768px) {
        body.admin-inventory-page .inventory-table-pagination {
            grid-template-columns: 1fr;
            justify-items: center;
            padding: 12px;
        }

        body.admin-inventory-page .inventory-pagination-summary {
            text-align: center;
        }

        body.admin-inventory-page .inventory-page-size {
            justify-self: center;
            width: min(100%, 180px);
        }
    }

    /* Match the compact pagination used by the appointments table. */
    body.admin-inventory-page .inventory-table-pagination {
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        gap: 10px;
        position: static;
        margin-top: 10px;
        padding: 8px 10px;
        border-radius: 10px;
    }

    body.admin-inventory-page .inventory-table-pagination[hidden] {
        display: none !important;
    }

    body.admin-inventory-page .inventory-pagination-summary {
        justify-self: start;
        font-size: 11px;
    }

    body.admin-inventory-page .inventory-pagination-actions {
        justify-self: center;
        gap: 6px;
    }

    body.admin-inventory-page .inventory-pagination-btn {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        width: 34px;
        min-width: 34px;
        height: 34px;
        min-height: 34px;
        padding: 0 8px;
        border-radius: 7px;
        font-size: 11px;
    }

    body.admin-inventory-page .inventory-page-size {
        width: 132px;
    }

    body.admin-inventory-page .inventory-page-size-trigger {
        isolation: isolate;
        overflow: hidden;
        height: 36px;
        min-height: 36px;
        font-size: 11px;
        text-align: left;
    }

    body.admin-inventory-page .inventory-page-size-trigger > span,
    body.admin-inventory-page .inventory-page-size-option {
        position: relative;
        z-index: 1;
    }

    body.admin-inventory-page .inventory-page-size-option {
        isolation: isolate;
        overflow: hidden;
    }

    body.admin-inventory-page .inventory-pagination-btn::before,
    body.admin-inventory-page .inventory-page-size-trigger::before,
    body.admin-inventory-page .inventory-page-size-option::before {
        content: "";
        position: absolute;
        top: -45%;
        left: -135%;
        width: 72%;
        height: 190%;
        transform: skewX(-20deg);
        background: rgba(255, 247, 178, .72);
        transition: left .72s ease;
        pointer-events: none;
        z-index: 0;
    }

    body.admin-inventory-page .inventory-pagination-btn:hover:not(:disabled)::before,
    body.admin-inventory-page .inventory-pagination-btn:focus-visible:not(:disabled)::before,
    body.admin-inventory-page .inventory-page-size-trigger:hover::before,
    body.admin-inventory-page .inventory-page-size-trigger:focus-visible::before,
    body.admin-inventory-page .inventory-page-size-option:hover::before,
    body.admin-inventory-page .inventory-page-size-option:focus-visible::before {
        left: 135%;
    }

    body.admin-inventory-page .inventory-pagination-btn.is-active,
    body.admin-inventory-page .inventory-page-size-option.is-selected,
    html[data-theme="dark"] body.admin-inventory-page .inventory-pagination-btn.is-active,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option.is-selected {
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }

    body.admin-inventory-page .inventory-page-size-option.is-selected:hover,
    body.admin-inventory-page .inventory-page-size-option.is-selected:focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option.is-selected:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option.is-selected:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
        cursor: pointer;
    }

    /* Final inventory dark-mode pass: keep every page surface and interaction legible. */
    html[data-theme="dark"] body.admin-inventory-page .controls,
    html[data-theme="dark"] body.admin-inventory-page .inventory-summary-card {
        border-color: rgba(250, 204, 21, .20) !important;
        background: #0f172a !important;
        box-shadow:
            0 18px 38px rgba(0, 0, 0, .38),
            0 0 0 1px rgba(250, 204, 21, .04) !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-overview-head {
        min-height: 84px;
        border-bottom-color: rgba(250, 204, 21, .14) !important;
        background: #111827;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-title-block .inventory-page-title span,
    html[data-theme="dark"] body.admin-inventory-page .inventory-summary-title {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-title-block .inventory-page-title span {
        line-height: 1.18;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-title-block .inventory-page-title svg {
        border: 1px solid rgba(248, 113, 113, .20);
        background: #2b1720 !important;
        color: #f87171 !important;
        box-shadow: 0 10px 22px rgba(0, 0, 0, .24);
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-summary-container {
        background: #0f172a;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card:not(.is-clickable) {
        background: #111c2e !important;
        color: #f8fafc !important;
        box-shadow:
            0 16px 30px rgba(0, 0, 0, .34),
            0 0 0 1px rgba(255, 255, 255, .025) !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card:not(.is-clickable):hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card:not(.is-clickable):focus-visible {
        border-color: rgba(250, 204, 21, .46) !important;
        background: #19263a !important;
        color: #ffffff !important;
        box-shadow:
            0 20px 38px rgba(0, 0, 0, .42),
            0 0 0 1px rgba(250, 204, 21, .12) !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card.is-clickable {
        border-color: rgba(143, 34, 48, .78) !important;
        background: linear-gradient(135deg, #7f1725, #97182a) !important;
        color: #ffffff !important;
        box-shadow:
            0 18px 36px rgba(0, 0, 0, .42),
            0 7px 16px rgba(112, 19, 27, .30) !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card.is-clickable:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card.is-clickable:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-page-title > svg,
    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card.is-total .inventory-action-icon,
    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card.is-low .inventory-action-icon {
        background: #182334 !important;
        border: 1px solid rgba(250, 204, 21, .34) !important;
        color: #facc15 !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-page-title > svg *,
    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card.is-total .inventory-action-icon svg *,
    html[data-theme="dark"] body.admin-inventory-page .inventory-modern-card.is-low .inventory-action-icon svg * {
        color: #facc15 !important;
        stroke: #facc15 !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-search-wrap,
    html[data-theme="dark"] body.admin-inventory-page .inventory-search-shell.is-open .inventory-search-wrap {
        border-color: rgba(250, 204, 21, .28) !important;
        background: #111827 !important;
        box-shadow:
            0 14px 28px rgba(0, 0, 0, .32),
            0 0 0 1px rgba(250, 204, 21, .04) !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-search-wrap::before {
        color: #facc15 !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-search-input,
    html[data-theme="dark"] body.admin-inventory-page .inventory-search-input::placeholder {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-toggle,
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-shell.is-open .inventory-filter-toggle:not(:hover):not(:focus-visible) {
        border-color: #9f1d2d !important;
        background: #9f1d2d !important;
        color: #ffffff !important;
        box-shadow:
            0 16px 30px rgba(0, 0, 0, .38),
            0 5px 14px rgba(112, 19, 27, .26) !important;
    }

    body.admin-inventory-page .inventory-filter-shell .inventory-filter-toggle:hover,
    body.admin-inventory-page .inventory-filter-shell .inventory-filter-toggle:focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-shell .inventory-filter-toggle:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-filter-shell .inventory-filter-toggle:focus-visible {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #70131b !important;
    }

    body.admin-inventory-page .inventory-filter-toggle > span {
        color: inherit !important;
        -webkit-text-fill-color: currentColor !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-summary-card::before {
        background: #facc15 !important;
        box-shadow: 0 0 18px rgba(250, 204, 21, .24);
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-table-scroll {
        border-radius: 10px;
        background: #111827;
        scrollbar-color: rgba(250, 204, 21, .46) transparent;
    }

    html[data-theme="dark"] body.admin-inventory-page #inventoryTable {
        background: #111827 !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-table-scroll #inventoryTable thead th {
        border-bottom-color: rgba(250, 204, 21, .22) !important;
        background: #2b1720 !important;
        color: #fecdd3 !important;
        box-shadow: 0 1px 0 rgba(250, 204, 21, .18);
    }

    html[data-theme="dark"] body.admin-inventory-page #inventoryTable tbody tr:not(.inventory-row-highlight):not(.inventory-row-highlight-expired) {
        background: #111827 !important;
        transition: background-color .18s ease;
    }

    html[data-theme="dark"] body.admin-inventory-page #inventoryTable tbody tr:nth-child(even):not(.inventory-row-highlight):not(.inventory-row-highlight-expired) {
        background: #142033 !important;
    }

    html[data-theme="dark"] body.admin-inventory-page #inventoryTable tbody tr:not(.inventory-row-highlight):not(.inventory-row-highlight-expired):hover {
        background: #1b2940 !important;
    }

    html[data-theme="dark"] body.admin-inventory-page #inventoryTable tbody tr.inventory-row-highlight {
        background: #3a3218 !important;
        outline-color: #facc15;
        box-shadow: inset 0 0 0 1px rgba(250, 204, 21, .28);
    }

    html[data-theme="dark"] body.admin-inventory-page #inventoryTable tbody tr.inventory-row-highlight-expired {
        background: #3b1820 !important;
        outline-color: #f87171;
        box-shadow: inset 0 0 0 1px rgba(248, 113, 113, .28);
    }

    html[data-theme="dark"] body.admin-inventory-page #inventoryTable tbody td {
        border-bottom-color: rgba(148, 163, 184, .15) !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] body.admin-inventory-page #inventoryTable tbody td small,
    html[data-theme="dark"] body.admin-inventory-page #inventoryTable .inventory-unit-note {
        color: #cbd5e1 !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-unit-pill {
        border-color: rgba(250, 204, 21, .34) !important;
        background: rgba(250, 204, 21, .10) !important;
        color: #fde68a !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-table-pagination {
        border-color: rgba(250, 204, 21, .18) !important;
        background: #111827 !important;
        box-shadow: 0 14px 28px rgba(0, 0, 0, .30) !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-pagination-pages .inventory-pagination-btn:not(.is-active) {
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-pagination-pages .inventory-pagination-btn:not(.is-active):is(:hover, :focus-visible) {
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-trigger,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option {
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }

    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-trigger:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-trigger:focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option:focus-visible,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option.is-selected:hover,
    html[data-theme="dark"] body.admin-inventory-page .inventory-page-size-option.is-selected:focus-visible {
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
    }

    @media (max-width: 768px) {
        body.admin-inventory-page .inventory-table-pagination {
            grid-template-columns: 1fr;
            gap: 8px;
            padding: 8px;
        }

        body.admin-inventory-page .inventory-page-size {
            justify-self: center;
            width: 132px;
        }
    }

    @media (max-width: 560px) {
        /* Keep the import dialog inside the viewport and prevent native file input overflow. */
        body.admin-inventory-page #inventoryImportModal {
            padding: 8px !important;
        }

        body.admin-inventory-page #inventoryImportModal .modal-box {
            width: calc(100vw - 16px) !important;
            max-width: calc(100vw - 16px) !important;
            min-width: 0 !important;
            max-height: calc(100dvh - 16px) !important;
            overflow: hidden !important;
        }

        body.admin-inventory-page #inventoryImportModal .inventory-modal-head {
            gap: 8px;
            padding: 18px 14px !important;
        }

        body.admin-inventory-page #inventoryImportModal .inventory-modal-body {
            min-width: 0;
            overflow-x: hidden;
            padding: 14px !important;
        }

        body.admin-inventory-page #inventoryImportModal .inventory-import-drop {
            min-width: 0;
            padding: 18px 14px;
        }

        body.admin-inventory-page #inventoryImportModal input[type="file"] {
            display: block;
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
            box-sizing: border-box;
            overflow: hidden;
            font-size: 12px;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body.admin-inventory-page #inventoryImportModal input[type="file"]::file-selector-button {
            max-width: 44%;
            margin-right: 8px;
            padding: 0 9px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        body.admin-inventory-page #inventoryImportModal .inventory-import-note {
            overflow-wrap: anywhere;
        }

        body.admin-inventory-page #inventoryImportModal .modal-actions-row {
            display: flex;
            flex-wrap: nowrap !important;
            gap: 8px !important;
            padding: 10px 12px !important;
        }

        body.admin-inventory-page #inventoryImportModal .modal-actions-row button {
            flex: 1 1 0 !important;
            width: 0;
            min-width: 0 !important;
            padding-inline: 8px;
        }
    }

    body.admin-inventory-page #viewItemModal .modal-box,
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .modal-box {
        border: 1px solid rgba(112, 19, 27, .14) !important;
        border-top: 2px solid rgba(212, 170, 32, .72) !important;
        border-bottom: 0 !important;
    }

    body.admin-inventory-page #viewItemModal .inventory-modal-head {
        gap: 16px;
        padding: 24px;
    }

    body.admin-inventory-page #viewItemModal .inventory-modal-head-main {
        display: grid;
        grid-template-columns: 48px minmax(0, 1fr);
        grid-template-rows: max-content max-content;
        column-gap: 14px;
        row-gap: 2px;
        align-items: center;
        align-content: center;
    }

    body.admin-inventory-page #viewItemModal .inventory-modal-title-row {
        display: contents;
    }

    body.admin-inventory-page #viewItemModal .inventory-modal-title-icon {
        width: 48px;
        height: 48px;
        min-width: 48px;
        grid-column: 1;
        grid-row: 1 / span 2;
        align-self: center;
    }

    body.admin-inventory-page #viewItemModal .inventory-modal-title {
        grid-column: 2;
        grid-row: 1;
        align-self: end;
        font-size: 18px;
        line-height: 1.25;
    }

    body.admin-inventory-page #viewItemModal .inventory-modal-copy {
        grid-column: 2;
        grid-row: 2;
        align-self: start;
        margin: 0;
        font-size: 13.5px;
        line-height: 1.4;
    }

    body.admin-inventory-page #viewItemModal .inventory-modal-body {
        padding: 10px 14px 16px;
    }

    body.admin-inventory-page #viewItemModal .view-item-tab {
        min-height: 42px;
        font-size: 13px;
    }

    body.admin-inventory-page #viewItemModal .view-item-panel {
        padding: 12px 6px 6px;
    }

    body.admin-inventory-page #viewItemModal .view-item-name {
        font-size: 20px;
    }

    body.admin-inventory-page #viewItemModal .view-item-stock-number {
        font-size: 11px;
    }

    body.admin-inventory-page #viewItemModal .view-item-category {
        font-size: 11px;
    }

    body.admin-inventory-page #viewItemModal .view-item-stock-stat {
        padding: 9px 10px;
    }

    body.admin-inventory-page #viewItemModal .view-item-stock-stat-label {
        font-size: 10px;
    }

    body.admin-inventory-page #viewItemModal .view-item-stock-stat-value strong {
        font-size: 18px;
    }

    body.admin-inventory-page #viewItemModal .view-item-stock-stat-value small {
        font-size: 11px;
    }

    body.admin-inventory-page #viewItemModal .view-item-information-title {
        padding: 8px 11px;
        font-size: 12px;
    }

    body.admin-inventory-page #viewItemModal .view-item-information-row {
        min-height: 32px;
        padding: 7px 4px;
        font-size: 12px;
        line-height: 1.4;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-heading {
        margin-bottom: 10px;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-shell {
        margin-top: 0;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 10px 12px;
        border-bottom: 1px solid #e2e8f0;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-title-group {
        min-width: 0;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-title-group h4 {
        margin: 0;
        color: #111827;
        font-size: 14px;
        line-height: 1.3;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-title-group p {
        margin: 2px 0 0;
        color: #64748b;
        font-size: 11px;
        line-height: 1.35;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-filters {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        flex: 0 0 auto;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-filters > select,
    body.admin-inventory-page #viewItemModal .view-item-history-date {
        height: 34px;
        border: 1px solid #dbe2ea;
        border-radius: 6px;
        background: #ffffff;
        color: #334155;
        font-size: 11px;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-filters > select {
        width: 136px;
        padding: 0 9px;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-date {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        gap: 6px;
        min-width: 0;
        height: 34px;
        padding: 0 8px;
        border: 1px solid #dbe2ea;
        border-radius: 6px;
        background: #ffffff;
        color: #475569;
        cursor: pointer;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-date span {
        color: #64748b;
        font-size: 10px;
        font-weight: 800;
        white-space: nowrap;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-date input {
        width: 126px;
        min-width: 0;
        height: 100%;
        padding: 0;
        border: 0;
        outline: 0;
        background: transparent;
        color: inherit;
        font: inherit;
        font-size: 11px;
        cursor: pointer;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-table-wrap {
        width: 100%;
        overflow-x: auto;
        scrollbar-width: thin;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-table {
        width: 100%;
        min-width: 760px;
        border-collapse: collapse;
        table-layout: fixed;
        color: #334155;
        font-size: 10px;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-table th,
    body.admin-inventory-page #viewItemModal .view-item-history-table td {
        padding: 7px 8px;
        border-bottom: 1px solid #e8edf4;
        text-align: left;
        vertical-align: middle;
        overflow-wrap: anywhere;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-table th {
        background: #f8fafc;
        color: #475569;
        font-size: 10px;
        font-weight: 800;
        white-space: nowrap;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-table th:nth-child(1) { width: 12%; }
    body.admin-inventory-page #viewItemModal .view-item-history-table th:nth-child(2) { width: 10%; }
    body.admin-inventory-page #viewItemModal .view-item-history-table th:nth-child(3) { width: 11%; }
    body.admin-inventory-page #viewItemModal .view-item-history-table th:nth-child(4) { width: 14%; }
    body.admin-inventory-page #viewItemModal .view-item-history-table th:nth-child(5) { width: 19%; }
    body.admin-inventory-page #viewItemModal .view-item-history-table th:nth-child(6) { width: 18%; }
    body.admin-inventory-page #viewItemModal .view-item-history-table th:nth-child(7) { width: 16%; }

    body.admin-inventory-page #viewItemModal .view-item-history-table td:first-child span,
    body.admin-inventory-page #viewItemModal .view-item-history-table td:first-child small {
        display: block;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-table td:nth-child(5) strong,
    body.admin-inventory-page #viewItemModal .view-item-history-table td:nth-child(5) small {
        display: block;
        overflow-wrap: anywhere;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-table td:nth-child(5) small {
        margin-top: 3px;
        color: #64748b;
        font-size: 9px;
        line-height: 1.4;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-table td:first-child small {
        margin-top: 1px;
        color: #64748b;
        font-size: 9px;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-action {
        display: inline-flex;
        align-items: center;
        max-width: 100%;
        padding: 3px 8px;
        border-radius: 999px;
        background: #e2e8f0;
        color: #475569;
        font-size: 9px;
        font-weight: 800;
        white-space: nowrap;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-action.is-initial { background: #dbeafe; color: #1d4ed8; }
    body.admin-inventory-page #viewItemModal .view-item-history-action.is-stock_in { background: #dcfce7; color: #15803d; }
    body.admin-inventory-page #viewItemModal .view-item-history-action.is-issued { background: #fee2e2; color: #b91c1c; }
    body.admin-inventory-page #viewItemModal .view-item-history-action.is-adjusted { background: #fef3c7; color: #b45309; }
    body.admin-inventory-page #viewItemModal .view-item-history-action.is-details_updated { background: #e0e7ff; color: #4338ca; }

    body.admin-inventory-page #viewItemModal .view-item-history-quantity {
        font-weight: 800;
        white-space: nowrap;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-quantity.is-neutral { color: #64748b; font-weight: 600; }
    body.admin-inventory-page #viewItemModal .view-item-history-quantity.is-positive { color: #15803d; }
    body.admin-inventory-page #viewItemModal .view-item-history-quantity.is-negative { color: #b91c1c; }
    body.admin-inventory-page #viewItemModal .view-item-history-stock { white-space: nowrap; }

    body.admin-inventory-page #viewItemModal .view-item-history-empty-row td {
        height: 82px;
        color: #64748b;
        text-align: center;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 8px 10px;
        color: #64748b;
        font-size: 10px;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-pagination {
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-pagination button,
    body.admin-inventory-page #viewItemModal .view-item-history-pagination > span {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 30px;
        height: 30px;
        border: 1px solid #dbe2ea;
        border-radius: 6px;
        background: #ffffff;
        color: #475569;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-pagination > span {
        border-color: #991b1b;
        background: #991b1b;
        color: #ffffff;
        font-weight: 800;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-pagination button {
        cursor: pointer;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-pagination button:disabled {
        color: #94a3b8;
        cursor: not-allowed;
    }

    body.admin-inventory-page #viewItemModal .view-item-history-pagination button svg {
        width: 15px;
        height: 15px;
    }

    body.admin-inventory-page #viewItemModal #viewItemHistoryPrevious svg {
        transform: rotate(180deg);
    }

    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-shell,
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-filters > select,
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-date,
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-pagination button {
        border-color: rgba(148, 163, 184, .28);
        background: #111827;
        color: #e2e8f0;
    }

    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-title-group h4,
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-table,
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-pagination > span {
        color: #f8fafc;
    }

    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-title-group p,
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-footer {
        color: #94a3b8;
    }

    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-toolbar,
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-table th,
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-table td {
        border-color: rgba(148, 163, 184, .22);
    }

    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-table th {
        background: rgba(30, 41, 59, .92);
        color: #cbd5e1;
    }

    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-table td:first-child small {
        color: #94a3b8;
    }

    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-table td:nth-child(5) small {
        color: #94a3b8;
    }

    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-action.is-initial { color: #1e40af !important; }
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-action.is-stock_in { color: #166534 !important; }
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-action.is-issued { color: #991b1b !important; }
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-action.is-adjusted { color: #92400e !important; }
    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-action.is-details_updated { color: #3730a3 !important; }

    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-quantity.is-positive {
        color: #86efac;
    }

    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-quantity.is-neutral {
        color: #cbd5e1;
    }

    html[data-theme="dark"] body.admin-inventory-page #viewItemModal .view-item-history-quantity.is-negative {
        color: #fca5a5;
    }

    @media (max-width: 560px) {
        body.admin-inventory-page #viewItemModal .inventory-modal-head {
            padding: 18px 12px;
        }

        body.admin-inventory-page #viewItemModal .inventory-modal-head-main {
            grid-template-columns: 44px minmax(0, 1fr);
            column-gap: 10px;
        }

        body.admin-inventory-page #viewItemModal .inventory-modal-title-icon {
            width: 44px;
            height: 44px;
            min-width: 44px;
        }

        body.admin-inventory-page #viewItemModal .inventory-modal-copy {
            font-size: 12px;
        }

        body.admin-inventory-page #viewItemModal .inventory-modal-body {
            padding: 8px 9px 12px;
        }

        body.admin-inventory-page #viewItemModal .view-item-information-row {
            grid-template-columns: minmax(100px, 1fr) minmax(0, 1.2fr);
            gap: 8px;
        }

        body.admin-inventory-page #viewItemModal .view-item-history-toolbar {
            align-items: flex-start;
            flex-direction: column;
        }

        body.admin-inventory-page #viewItemModal .view-item-history-filters {
            width: 100%;
            flex-wrap: wrap;
        }

        body.admin-inventory-page #viewItemModal .view-item-history-filters > select {
            width: 100%;
            flex: 1 1 100%;
        }

        body.admin-inventory-page #viewItemModal .view-item-history-date {
            flex: 1 1 calc(50% - 4px);
        }

        body.admin-inventory-page #viewItemModal .view-item-history-date input {
            width: 100%;
        }
    }

    .inventory-post-confirm-dialog {
        position: fixed;
        inset: 0;
        width: min(440px, calc(100% - 32px));
        max-width: none;
        max-height: calc(100% - 32px);
        margin: auto;
        padding: 0;
        border: 1px solid rgba(112, 19, 27, .22);
        border-radius: 16px;
        background: #ffffff;
        color: #111827;
        overflow: auto;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .34);
    }
    .inventory-post-confirm-dialog::backdrop { background: rgba(15, 23, 42, .68); backdrop-filter: blur(5px); }
    .inventory-post-confirm-card { padding: 26px; text-align: center; }
    .inventory-post-confirm-icon {
        width: 54px;
        height: 54px;
        display: grid;
        place-items: center;
        margin: 0 auto 14px;
        border-radius: 50%;
        background: #fff7d6;
        color: #70131b;
    }
    .inventory-post-confirm-icon svg { width: 27px; height: 27px; }
    .inventory-post-confirm-title { margin: 0; color: #111827; font-size: 19px; font-weight: 800; }
    .inventory-post-confirm-copy { margin: 8px 0 22px; color: #475569; font-size: 14px; line-height: 1.5; }
    .inventory-post-confirm-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .inventory-post-confirm-actions button {
        min-height: 44px;
        border: 1px solid rgba(112, 19, 27, .24);
        border-radius: 9px;
        background: #ffffff;
        color: #70131b;
        font: inherit;
        font-size: 14px;
        font-weight: 800;
        cursor: pointer;
        transition: background .16s ease, color .16s ease, border-color .16s ease, transform .16s ease;
    }
    .inventory-post-confirm-actions button:last-child { border-color: #70131b; background: #70131b; color: #ffffff; }
    .inventory-post-confirm-actions button:hover,
    .inventory-post-confirm-actions button:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        outline: none;
        transform: translateY(-1px);
    }
    html[data-theme="dark"] .inventory-post-confirm-dialog { border-color: rgba(250, 204, 21, .24); background: #111827; color: #f8fafc; }
    html[data-theme="dark"] .inventory-post-confirm-title { color: #f8fafc; }
    html[data-theme="dark"] .inventory-post-confirm-copy { color: #cbd5e1; }
    html[data-theme="dark"] .inventory-post-confirm-actions button:first-child { border-color: #475569; background: #1e293b; color: #e2e8f0; }
    html[data-theme="dark"] .inventory-post-confirm-actions button:last-child { border-color: #9f1239; background: #9f1239; color: #ffffff; }
    html[data-theme="dark"] .inventory-post-confirm-actions button:hover,
    html[data-theme="dark"] .inventory-post-confirm-actions button:focus-visible { border-color: #facc15; background: #facc15; color: #70131b; }

    body.admin-inventory-page #inventoryTable .inventory-cell-strong { font-weight: 700; }
    body.admin-inventory-page #inventoryTable .inventory-cell-note { display: block; color: #64748b; margin-top: 4px; }
    body.admin-inventory-page .inventory-text-italic { font-style: italic; }
    body.admin-inventory-page #inventoryTable .inventory-expiry-date { display: block; font-weight: 600; }
    body.admin-inventory-page #inventoryTable .inventory-expiry-date.is-expired { color: #b91c1c; }
    body.admin-inventory-page #inventoryTable .inventory-expiry-date.is-upcoming { color: #c2410c; }
    body.admin-inventory-page #inventoryTable .inventory-expiry-unset { display: block; color: #94a3b8; }
    body.admin-inventory-page #inventoryTable .inventory-empty-cell { text-align: center; padding: 30px; color: #888; }

    body.admin-inventory-page :is(#inventoryImportModal, #inventoryImportReviewModal, #itemModal) .inventory-modal-title-sized {
        font-size: clamp(17px, 1.6vw, 22px);
        margin: 0;
        font-weight: 900;
    }
    body.admin-inventory-page #itemModal .inventory-modal-copy-sized { margin: 5px 0 0; font-size: 13.5px; line-height: 1.5; }
    body.admin-inventory-page #inventoryImportModal .inventory-import-file-label { font-size: 15px; font-weight: 900; color: #70131B; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-table-scroll-top {
        position: sticky;
        top: -2px;
        z-index: 20;
        overflow-x: auto;
        overflow-y: hidden;
        width: 100%;
        height: 8px;
        margin-bottom: 0;
        border-radius: 16px 16px 0 0;
        border: 1px solid rgba(112, 19, 27, 0.12);
        border-bottom: none;
        background: #ffffff;
        scrollbar-width: thin;
        scrollbar-color: #8b0000 transparent;
    }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-scroll-spacer { width: 1800px; height: 1px; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-actions-inline {
        display: flex;
        justify-content: flex-start;
        align-items: center;
        flex-wrap: nowrap;
        gap: 12px;
        overflow-x: auto;
    }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-action-fit { white-space: nowrap; min-width: fit-content; }
    body.admin-inventory-page #inventoryImportCategoryOptions.inventory-import-category-options {
        display: none;
        flex-wrap: nowrap;
        gap: 6px;
        animation: slideInFromLeft 0.3s ease-out;
    }
    body.admin-inventory-page #inventoryImportCategoryOptions .inventory-import-category-medicine { background: #e8f5e9; border-color: #4caf50; }
    body.admin-inventory-page #inventoryImportCategoryOptions .inventory-import-category-supplies { background: #e3f2fd; border-color: #2196f3; }
    body.admin-inventory-page #inventoryImportCategoryOptions .inventory-import-category-equipment { background: #fff3e0; border-color: #ff9800; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-action-divider { color: #ccc; margin-left: auto; }

    /* Keep the import table in its own scrolling layer, below its opaque header. */
    body.admin-inventory-page #inventoryImportReviewModal .inventory-modal-body { display: flex; flex-direction: column; overflow: hidden; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-table-scroll-top { position: relative; top: auto; flex: 0 0 8px; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-table-wrap { isolation: isolate; flex: 1 1 auto; min-height: 0; max-height: none; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-table { display: table; overflow: visible; margin: 0; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-table thead { position: sticky; top: 0; z-index: 10; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-table th { position: static; background: #70131b !important; color: #fff !important; }
    body.admin-inventory-page #inventoryImportReviewModal :is(.inventory-import-input, .inventory-import-select) { z-index: auto; }
    body.admin-inventory-page #inventoryImportReviewModal input[type="date"] { color-scheme: light; }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal :is(input[type="date"], .inventory-import-select) { color-scheme: dark; }
    body.admin-inventory-page #inventoryImportReviewModal [hidden] { display: none !important; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-medicine-na { color: #64748b; }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal .inventory-import-medicine-na { color: #cbd5e1; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-status-badge.is-ready { color: #166534 !important; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-status-badge.is-review { color: #991b1b !important; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-status-badge.is-match { color: #1e40af !important; }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal .modal-actions-row {
        background: #0f172a !important;
        border-top: 1px solid rgba(250, 204, 21, .18) !important;
    }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal :is(.inventory-import-table-scroll-top, .inventory-import-table-wrap) {
        background: #111827;
        border-color: rgba(250, 204, 21, .18);
        scrollbar-color: #9f3243 #1e293b;
    }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal .inventory-import-table-wrap::-webkit-scrollbar-track { background: #1e293b; }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal .inventory-import-table th { background: #431f2b !important; color: #fde2e5 !important; }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal .inventory-import-status-badge.is-ready { background: #143c2d; color: #a7f3c3 !important; }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal .inventory-import-status-badge.is-review { background: #582531; color: #fecdd3 !important; }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal .inventory-import-status-badge.is-match { background: #1e3a5f; color: #bfdbfe !important; }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal .inventory-import-row-note { color: #cbd5e1 !important; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-row-error { color: #b91c1c !important; max-width: 240px; white-space: normal; }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal .inventory-import-row-error { color: #fda4af !important; }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportReviewModal .inventory-import-input::placeholder { color: #d6adb5 !important; }
    html[data-theme="dark"] body.admin-inventory-page #inventoryImportCategoryOptions .inventory-category-option { background: #1e293b; color: #f8fafc !important; }
    body.admin-inventory-page #inventoryImportReviewModal .inventory-import-info-toggle {
        flex: 0 0 40px; min-width: 40px; width: 40px; height: 40px; padding: 0;
        border-radius: 50%; font-size: 20px; font-weight: 900;
    }
    body.admin-inventory-page .inventory-import-info {
        position: fixed; inset: auto max(16px, calc((100vw - 1080px) / 2 + 24px)) 104px auto; margin: 0; width: min(430px, calc(100vw - 32px));
        max-height: calc(100dvh - 140px); overflow-y: auto; padding: 18px;
        border: 1px solid #e3c5cb; border-radius: 16px; background: #fff; color: #1e293b;
        box-shadow: 0 12px 40px rgba(15, 23, 42, .24); font-size: 13px; line-height: 1.5;
    }
    body.admin-inventory-page .inventory-import-info-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; color: #70131b; }
    body.admin-inventory-page .inventory-import-info-heading button { border: 0; border-radius: 50%; width: 30px; height: 30px; background: #fce7eb; color: #70131b; font-size: 22px; cursor: pointer; flex-shrink: 0; }
    body.admin-inventory-page .inventory-import-info-summary { display: grid; gap: 10px; margin: 14px 0; }
    body.admin-inventory-page .inventory-import-info-summary div { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr); gap: 10px; }
    body.admin-inventory-page .inventory-import-info-summary dt { color: #64748b; font-size: 12px; }
    body.admin-inventory-page .inventory-import-info-summary dd { margin: 0; font-weight: 700; overflow-wrap: anywhere; }
    body.admin-inventory-page .inventory-import-info p { margin: 0; padding-top: 12px; border-top: 1px solid #e3c5cb; }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-info { background: #172033; border-color: #725733; color: #e2e8f0 !important; box-shadow: 0 12px 40px rgba(0, 0, 0, .5); color-scheme: dark; }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-info-heading { color: #fef3c7; }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-info-heading button { background: #542331; color: #fff; }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-info-summary dt { color: #b9c4d3; }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-info p { border-color: #475569; }
    @media (max-width: 600px) {
        body.admin-inventory-page #inventoryImportReviewModal .inventory-import-actions-inline { flex-wrap: wrap !important; }
        body.admin-inventory-page #inventoryImportReviewModal .inventory-import-actions-inline > button { flex: 0 1 auto !important; }
        body.admin-inventory-page #inventoryImportReviewModal :is(#inventoryImportToggleSelectBtn, #inventoryImportCategoryBtn) { flex: 1 1 calc(50% - 8px) !important; }
        body.admin-inventory-page #inventoryImportReviewModal .inventory-import-action-divider { display: none; }
        body.admin-inventory-page #inventoryImportCategoryOptions { flex-basis: 100%; }
        body.admin-inventory-page .inventory-import-info { bottom: 124px; }
    }

    body.admin-inventory-page #itemModal .inventory-expiration-field { grid-column: 1 / -1; }
    body.admin-inventory-page #itemModal .inventory-expiration-modes { display: flex; flex-wrap: wrap; gap: 6px; margin: 6px 0 14px; }
    body.admin-inventory-page #itemModal .inventory-expiration-modes button {
        border: 1px solid #e3c5cb; border-radius: 9px; background: #fff; color: #70131b;
        padding: 8px 10px; font: inherit; font-size: 12px; font-weight: 800; cursor: pointer;
    }
    body.admin-inventory-page #itemModal .inventory-expiration-modes button[aria-pressed="true"] { background: #70131b; border-color: #70131b; color: #fff; }
    body.admin-inventory-page #itemModal .inventory-expiration-modes button:focus-visible { outline: 2px solid #a16207; outline-offset: 2px; }
    body.admin-inventory-page #itemModal .inventory-expiration-month { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: 12px; }
    body.admin-inventory-page #itemModal .inventory-expiration-field [hidden] { display: none !important; }
    body.admin-inventory-page #itemModal .inventory-expiration-field :is(input, select) { width: 100%; min-width: 0; }
    body.admin-inventory-page #itemModal .inventory-expiration-field select { cursor: pointer; }
    body.admin-inventory-page #itemModal .inventory-expiration-help { margin: 10px 0 0; color: #64748b; font-size: 12px; line-height: 1.5; }
    html[data-theme="dark"] body.admin-inventory-page #itemModal .inventory-expiration-modes button { background: #1e293b; border-color: #475569; color: #e2e8f0; }
    html[data-theme="dark"] body.admin-inventory-page #itemModal .inventory-expiration-modes button[aria-pressed="true"] { background: #70131b; border-color: #e2b043; color: #fff; }
    html[data-theme="dark"] body.admin-inventory-page #itemModal .inventory-expiration-help { color: #cbd5e1; }
    html[data-theme="dark"] body.admin-inventory-page #itemModal #iExpExact { color-scheme: dark; }
    body.admin-inventory-page :is(#inventoryImportManagerModal, #inventoryImportDraftsModal) { align-items: center !important; }
    body.admin-inventory-page :is(#inventoryImportManagerModal, #inventoryImportDraftsModal) .modal-box { width: min(680px, calc(100vw - 32px)); min-width: 0; height: auto !important; min-height: 0 !important; max-height: calc(100dvh - 32px); padding: 0; border: 1px solid #dfc8cb !important; border-radius: 22px !important; overflow-y: auto; background: #fff; }
    body.admin-inventory-page :is(#inventoryImportManagerModal, #inventoryImportDraftsModal) .inventory-modal-head { padding: 20px; background: linear-gradient(110deg, #70131b, #8f2230); border-radius: 0; }
    body.admin-inventory-page :is(#inventoryImportManagerModal, #inventoryImportDraftsModal) .inventory-modal-head-main { display: grid; grid-template-columns: 44px minmax(0, 1fr); column-gap: 12px; align-items: center; }
    body.admin-inventory-page :is(#inventoryImportManagerModal, #inventoryImportDraftsModal) .inventory-modal-title-row { display: contents; }
    body.admin-inventory-page :is(#inventoryImportManagerModal, #inventoryImportDraftsModal) .inventory-modal-title-icon { grid-column: 1; grid-row: 1 / 3; }
    body.admin-inventory-page :is(#inventoryImportManagerModal, #inventoryImportDraftsModal) .inventory-modal-title { grid-column: 2; margin: 0; font-size: 18px; }
    body.admin-inventory-page :is(#inventoryImportManagerModal, #inventoryImportDraftsModal) .inventory-modal-copy { grid-column: 2; margin: 3px 0 0; color: #fff; font-size: 12px; }
    body.admin-inventory-page :is(#inventoryImportManagerModal, #inventoryImportDraftsModal) .inventory-modal-body { padding: 22px 18px 18px; }
    body.admin-inventory-page .inventory-import-manager-copy { text-align: center; margin-bottom: 18px; }
    body.admin-inventory-page .inventory-import-manager-copy > small { text-transform: uppercase; letter-spacing: .06em; font-weight: 800; color: #64748b; }
    body.admin-inventory-page .inventory-import-manager-copy h4 { margin: 7px 0 4px; font-size: 20px; color: #0f172a; }
    body.admin-inventory-page .inventory-import-manager-copy p { margin: 0; color: #64748b; font-size: 14px; }
    body.admin-inventory-page .inventory-import-choice-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    body.admin-inventory-page .inventory-import-choice { position: relative; isolation: isolate; overflow: hidden; display: flex; flex-direction: column; align-items: flex-start; gap: 10px; min-height: 176px; padding: 16px; border: 1px solid #e6bf39; border-radius: 16px; background: #fff; color: #0f172a; text-align: left; cursor: pointer; transition: transform 180ms ease-out, box-shadow 180ms ease-out; }
    body.admin-inventory-page .inventory-import-choice::before { content: ""; position: absolute; inset: 0 auto 0 -70%; width: 55%; background: linear-gradient(90deg, transparent, rgba(255, 249, 196, .85), transparent); transform: skewX(-18deg); opacity: 0; pointer-events: none; z-index: 0; }
    body.admin-inventory-page .inventory-import-choice > * { position: relative; z-index: 1; }
    body.admin-inventory-page .inventory-import-choice > strong { font-size: 15px; }
    body.admin-inventory-page .inventory-import-choice > small { font-size: 12px; line-height: 1.5; }
    body.admin-inventory-page .inventory-import-choice-icon { display: grid; place-items: center; width: 50px; height: 40px; border-radius: 10px; background: #940b20; color: #fff; }
    body.admin-inventory-page .inventory-import-choice-icon svg { width: 24px; height: 24px; }
    body.admin-inventory-page .inventory-import-choice-arrow { display: grid; place-items: center; align-self: flex-end; margin-top: auto; width: 32px; height: 32px; border-radius: 50%; background: #940b20; color: #fff; }
    body.admin-inventory-page .inventory-import-choice-arrow svg { width: 20px; height: 20px; }
    body.admin-inventory-page .inventory-import-choice:focus-visible { outline: 3px solid #eab308; outline-offset: 3px; }
    body.admin-inventory-page .inventory-import-choice:disabled { opacity: .55; cursor: default; }
    html[data-theme="dark"] body.admin-inventory-page :is(#inventoryImportManagerModal, #inventoryImportDraftsModal) .modal-box { background: #0f172a; border-color: #725733 !important; }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-choice { background: #101827; color: #f8fafc; border-color: #c5a615; }
    body.admin-inventory-page #inventoryImportManagerModal .inventory-import-choice:not(:disabled):is(:hover, :focus-visible) { background: #facc15; border-color: #facc15; color: #70131b; transform: translateY(-4px) scale(1.015); box-shadow: 0 10px 22px rgba(202, 138, 4, .24); }
    body.admin-inventory-page #inventoryImportManagerModal .inventory-import-choice:not(:disabled):is(:hover, :focus-visible)::before { animation: inventory-import-choice-sweep 650ms ease-out; }
    body.admin-inventory-page #inventoryImportManagerModal .inventory-import-choice:not(:disabled):is(:hover, :focus-visible) > :is(strong, small) { color: #70131b; }
    @keyframes inventory-import-choice-sweep { 0% { transform: translateX(0) skewX(-18deg); opacity: 0; } 15%, 80% { opacity: 1; } 100% { transform: translateX(350%) skewX(-18deg); opacity: 0; } }
    @media (prefers-reduced-motion: reduce) {
        body.admin-inventory-page #inventoryImportManagerModal .inventory-import-choice { transition: none; }
        body.admin-inventory-page #inventoryImportManagerModal .inventory-import-choice:not(:disabled):is(:hover, :focus-visible) { transform: none; }
        body.admin-inventory-page #inventoryImportManagerModal .inventory-import-choice:not(:disabled):is(:hover, :focus-visible)::before { animation: none; }
    }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-manager-copy h4 { color: #f8fafc; }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-manager-copy :is(small, p) { color: #cbd5e1; }
    @media (max-width: 440px) { body.admin-inventory-page .inventory-import-choice-grid { grid-template-columns: 1fr; } }
    body.admin-inventory-page .inventory-import-draft-list { display: grid; gap: 12px; }
    body.admin-inventory-page .inventory-import-draft-file { display: flex; align-items: center; gap: 12px; padding: 16px; border: 1px solid #dfc8cb; border-radius: 14px; background: #fff; }
    body.admin-inventory-page .inventory-import-draft-icon { flex: 0 0 38px; display: grid; place-items: center; height: 38px; border-radius: 10px; background: #f9eaed; color: #70131b; }
    body.admin-inventory-page .inventory-import-draft-icon svg { width: 22px; height: 22px; }
    body.admin-inventory-page .inventory-import-draft-info { flex: 1; min-width: 0; display: grid; gap: 6px; }
    body.admin-inventory-page .inventory-import-draft-info strong { font-size: 14px; color: #0f172a; overflow-wrap: anywhere; }
    body.admin-inventory-page .inventory-import-draft-info small, body.admin-inventory-page .inventory-import-drafts-empty { font-size: 12px; color: #64748b; }
    body.admin-inventory-page .inventory-import-draft-open { display: inline-flex; align-items: center; gap: 8px; flex-shrink: 0; padding: 10px 14px; border-radius: 10px; background: #70131b; color: #fff; font-size: 13px; font-weight: 700; text-decoration: none; }
    body.admin-inventory-page .inventory-import-draft-open:is(:hover, :focus-visible) { background: #facc15; color: #70131b; }
    body.admin-inventory-page .inventory-import-draft-open:focus-visible { outline: 3px solid #eab308; outline-offset: 3px; }
    body.admin-inventory-page .inventory-import-source-name { display: block; margin-top: 5px; overflow-wrap: anywhere; }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-draft-file { background: #101827; border-color: #725733; }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-draft-info strong { color: #f8fafc; }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-draft-info small, html[data-theme="dark"] body.admin-inventory-page .inventory-import-drafts-empty { color: #cbd5e1; }
    html[data-theme="dark"] body.admin-inventory-page .inventory-import-draft-icon { background: #501422; color: #facc15; }
    @media (max-width: 440px) { body.admin-inventory-page .inventory-import-draft-file { display: grid; grid-template-columns: 38px minmax(0, 1fr); } body.admin-inventory-page .inventory-import-draft-open { grid-column: 2; justify-self: start; } }
    body.admin-inventory-page #itemModal .inventory-initially-hidden { display: none; }
    body.admin-inventory-page :is(#itemModal, #issueModal) .inventory-stock-unit-label { font-weight: 800; color: #70131B; text-transform: none; }
    body.admin-inventory-page #historyModal .inventory-history-movement-count { background: rgba(255,255,255,0.18); border-color: rgba(255,255,255,0.22); color: #ffffff; }
    body.admin-inventory-page #historyModal .inventory-history-empty { border-left-color: #cbd5e1 !important; }

    /* Match the health form's personal-information controls; inventory modals only. */
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) {
        --inventory-field-bg: linear-gradient(180deg, #fbfcfd 0%, #f4f6f8 100%);
        --inventory-field-border: rgba(148, 163, 184, .42);
        --inventory-field-divider: rgba(148, 163, 184, .32);
        --inventory-field-text: #111827;
        --inventory-field-label: #475569;
        --inventory-field-placeholder: #a8b0bd;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .modal-box { background: #fff !important; }
    html[data-theme="dark"] body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .modal-box { background: #111827 !important; }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .form-group {
        padding: 0; border: 0 !important; border-radius: 0; background: transparent !important;
        box-shadow: none !important; transform: none !important; margin-bottom: 16px;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .form-group label {
        margin-bottom: 7px; color: var(--inventory-field-label); font-size: 11.5px;
        line-height: 1.4; font-weight: 700; letter-spacing: .05em;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-control {
        position: relative; display: flex; align-items: stretch; min-width: 0; min-height: 42px;
        overflow: hidden; border: 1px solid var(--inventory-field-border); border-radius: 9px;
        background: var(--inventory-field-bg); box-shadow: none;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-control:focus-within {
        border-color: rgba(127, 29, 45, .68); box-shadow: 0 0 0 3px rgba(127, 29, 45, .08);
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-icon {
        flex: 0 0 46px; display: inline-grid; place-items: center; width: 46px;
        min-height: 40px; border-right: 1px solid var(--inventory-field-divider);
        color: var(--inventory-field-label); pointer-events: none;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-icon svg {
        width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 1.8;
    }
    body.admin-inventory-page #itemModal .inventory-field-icon svg[hidden] { display: none !important; }
    body.admin-inventory-page #itemModal #medicineFields,
    body.admin-inventory-page #itemModal #medicineFields .form-group {
        border: 0 !important; background: transparent !important; box-shadow: none !important;
    }
    body.admin-inventory-page #itemModal #medicineFields { padding: 0; margin: 0; }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-control > .form-control {
        flex: 1; min-width: 0; min-height: 40px; width: 100%; margin: 0; padding: 9px 12px !important;
        border: 0 !important; border-radius: 0 !important; outline: none; background: transparent !important;
        box-shadow: none !important; color: var(--inventory-field-text) !important; font-size: 13px;
        font-weight: 600; line-height: 20px;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-control > textarea.form-control {
        min-height: 84px; resize: vertical;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-control > .form-control:focus {
        border: 0 !important; box-shadow: none !important; outline: none !important;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-control > .form-control::placeholder {
        color: var(--inventory-field-placeholder) !important; font-size: 12px; font-weight: 500; opacity: 1;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .form-note {
        margin-top: 5px; color: #8291a8; font-size: 11px; line-height: 1.35; font-weight: 600;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-dropdown {
        display: block; overflow: visible;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-dropdown > .inventory-field-icon {
        position: absolute; inset: 0 auto 0 0; z-index: 1;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-dropdown > :is(.inventory-category-display, .inventory-medicine-type-display, .inventory-unit-display, .inventory-dispensing-unit-display, .issue-reason-display) {
        width: 100%; min-width: 0; min-height: 40px; height: 40px; padding: 9px 36px 9px 58px !important;
        border: 0 !important; border-radius: 9px; background: transparent !important;
        box-shadow: none !important; outline: none; color: var(--inventory-field-text) !important;
        font-size: 13px; line-height: 20px; font-weight: 600; text-align: left;
        white-space: nowrap; text-overflow: ellipsis; overflow: hidden; transform: none;
    }
    body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-dropdown > button::before { display: none; }
    html[data-theme="dark"] body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) {
        --inventory-field-bg: #172033; --inventory-field-border: #475569;
        --inventory-field-divider: #475569; --inventory-field-text: #f1f5f9;
        --inventory-field-label: #cbd5e1; --inventory-field-placeholder: #94a3b8;
    }
    html[data-theme="dark"] body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-control { color-scheme: dark; }
    html[data-theme="dark"] body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-stock-unit-label { color: #facc15; }
    html[data-theme="dark"] body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-control:focus-within {
        border-color: #facc15; box-shadow: 0 0 0 3px rgba(250,204,21,.1);
    }
    @media (max-width: 440px) {
        body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-icon { width: 38px; flex-basis: 38px; }
        body.admin-inventory-page :is(#itemModal, #restockModal, #issueModal) .inventory-field-dropdown > :is(.inventory-category-display, .inventory-medicine-type-display, .inventory-unit-display, .inventory-dispensing-unit-display, .issue-reason-display) { padding-left: 50px !important; }
    }
    body.admin-inventory-page #historyModal .inventory-history-empty-copy { color: #64748b; font-weight: 700; }
    body.admin-inventory-page #historyModal .inventory-history-timestamp { font-size: 12px; font-weight: 700; color: #64748b; }
</style>
@endpush

@section('content')
    @php
        $canImportInventory = optional(auth()->user())->canAccessPermission('inventory.import') ?? false;
        $canAddInventoryStock = optional(auth()->user())->canAccessPermission('inventory.add_stock') ?? false;
        $canManageInventoryItems = optional(auth()->user())->canAccessPermission('inventory.manage') ?? false;
        $canIssueInventoryStock = optional(auth()->user())->canAccessPermission('inventory.issue_stock') ?? false;
        $canChangeInventory = $canAddInventoryStock || $canManageInventoryItems || $canIssueInventoryStock;
        $canManageInventory = $canImportInventory || $canAddInventoryStock || $canManageInventoryItems;
        $canRenderInventoryActionModals = $canManageInventory || $canIssueInventoryStock;
        $highlightItemId = (string) request()->query('highlight_item', '');
        $inventoryImportPreview = $inventoryImportPreview ?? null;
        $inventoryImportFeedback = session('inventory_import_feedback');
        $inventoryImportValidationError = $errors->first('inventory_import_file');
        $inventoryCollection = $items instanceof \Illuminate\Contracts\Pagination\Paginator
            ? collect($items->items())
            : collect($items);
        $inventoryTotalItems = $inventoryCollection->count();
        $inventoryLowStockItems = $inventoryCollection->filter(function ($item) {
            $quantity = $item->hasDispensingConversion() ? $item->availableDispensingQuantity() : (float) $item->quantity;
            $minimum = (float) ($item->minimum_stock ?: 10);
            return $quantity > 0 && $quantity <= $minimum;
        })->count();
        $inventoryOutItems = $inventoryCollection->filter(function ($item) {
            $quantity = $item->hasDispensingConversion() ? $item->availableDispensingQuantity() : (float) $item->quantity;
            return $quantity <= 0;
        })->count();
        $inventoryExpiredItems = $inventoryCollection->filter(function ($item) {
            return in_array($item->category, ['Medicine', 'Supplies'], true)
                && $item->expiration_date
                && \Carbon\Carbon::parse($item->expiration_date)->endOfDay()->isPast();
        })->count();
        $inventoryLatestUpdatedAt = $inventoryCollection
            ->map(fn ($item) => $item->updated_at ?? $item->date_added ?? $item->created_at ?? null)
            ->filter()
            ->map(fn ($date) => \Carbon\Carbon::parse($date))
            ->sortDesc()
            ->first();
    @endphp

    <div class="controls">
        <div class="inventory-overview-head">
            <div class="inventory-title-block">
                <h2 class="inventory-page-title"><x-outline-icon name="cube" /><span>Clinic Inventory</span></h2>
                <p class="inventory-page-description">Track medicines, supplies, stock levels, and clinic inventory movement.</p>
            </div>
            <div class="inventory-last-updated">
                <span class="inventory-last-updated-icon"><x-outline-icon name="clock" /></span>
                <div>
                    <span>Last Updated</span>
                    <strong>
                        @if($inventoryLatestUpdatedAt)
                            {{ $inventoryLatestUpdatedAt->format('M d, Y') }}<br>{{ $inventoryLatestUpdatedAt->format('g:i A') }}
                        @else
                            N/A
                        @endif
                    </strong>
                </div>
            </div>
        </div>
        <div class="inventory-toolbar-actions inventory-modern-summary-container">
            <div class="inventory-modern-card is-total">
                <span class="inventory-action-icon"><x-outline-icon name="cube" /></span>
                <span class="inventory-action-copy">
                    <span class="inventory-action-label">Total Items</span>
                    <strong>{{ $inventoryTotalItems }}</strong>
                    <span>Inventory records</span>
                </span>
            </div>
            <div class="inventory-modern-card is-low">
                <span class="inventory-action-icon"><x-outline-icon name="exclamation-triangle" /></span>
                <span class="inventory-action-copy">
                    <span class="inventory-action-label">Low Stock</span>
                    <strong>{{ $inventoryLowStockItems }}</strong>
                    <span>Needs attention</span>
                </span>
            </div>
            @if($canImportInventory)
                <button type="button" class="inventory-modern-card inventory-action-card is-clickable" data-inventory-action="open-import-manager">
                    <span class="inventory-action-icon"><x-outline-icon name="clipboard-document-list" /></span>
                    <span class="inventory-action-copy">
                        <span class="inventory-action-label">Inventory File</span>
                        <strong>Import</strong>
                        <span>Upload to review</span>
                    </span>
                    <span class="inventory-action-arrow">&rarr;</span>
                </button>
            @endif
            @if($canManageInventoryItems)
                <button type="button" class="inventory-modern-card inventory-action-card is-clickable" data-inventory-action="open-item">
                    <span class="inventory-action-icon"><x-outline-icon name="plus-circle" /></span>
                    <span class="inventory-action-copy">
                        <span class="inventory-action-label">Stock Record</span>
                        <strong>Add Item</strong>
                        <span>Create manually</span>
                    </span>
                    <span class="inventory-action-arrow">&rarr;</span>
                </button>
            @endif
            @if(! $canManageInventory)
                <div class="inventory-modern-card is-out">
                    <span class="inventory-action-icon"><x-outline-icon name="x-mark" /></span>
                    <span class="inventory-action-copy">
                        <span class="inventory-action-label">Out of Stock</span>
                        <strong>{{ $inventoryOutItems }}</strong>
                        <span>Unavailable items</span>
                    </span>
                </div>
                <div class="inventory-modern-card is-expired">
                    <span class="inventory-action-icon"><x-outline-icon name="clock" /></span>
                    <span class="inventory-action-copy">
                        <span class="inventory-action-label">Expired</span>
                        <strong>{{ $inventoryExpiredItems }}</strong>
                        <span>Medicine and supply records</span>
                    </span>
                </div>
            @endif
        </div>
    </div>

    <div class="card inventory-summary-card">
        <div class="inventory-summary-head">
            <div class="inventory-summary-title">Inventory Summary</div>
            <div class="inventory-summary-tools">
                <div class="inventory-search-shell" id="inventorySearchShell">
                    <div class="inventory-search-wrap">
                        <input type="text" id="inventorySearchInput" class="inventory-search-input" placeholder="Search inventory...">
                    </div>
                </div>
                <div class="inventory-filter-shell" id="inventoryFilterShell">
                    <button type="button" class="inventory-filter-toggle" id="inventoryFilterToggle" aria-label="Open inventory filters" aria-expanded="false" aria-controls="inventoryFilterMenu">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 0 1-.659 1.591l-5.432 5.432a2.25 2.25 0 0 0-.659 1.591v2.927a2.25 2.25 0 0 1-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 0 0-.659-1.591L3.659 7.409A2.25 2.25 0 0 1 3 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0 1 12 3Z" />
                        </svg>
                        <span>Filter</span>
                    </button>
                    <div class="inventory-filter-panel" id="inventoryFilterMenu" aria-hidden="true">
                        <div class="inventory-filter-panel-title">Inventory Filter</div>
                        <div class="inventory-filter-bar" id="inventoryFilterBar" aria-label="Inventory filters">
                            <button type="button" class="inventory-filter-pill is-active" data-inventory-filter="all" id="inventoryFilterAllBtn"><span>All</span></button>
                            <button type="button" class="inventory-filter-pill inventory-filter-option" data-inventory-filter="medicine"><span>Medicines</span></button>
                            <button type="button" class="inventory-filter-pill inventory-filter-option" data-inventory-filter="supplies"><span>Supplies</span></button>
                            <button type="button" class="inventory-filter-pill inventory-filter-option" data-inventory-filter="equipment"><span>Equipment</span></button>
                            <button type="button" class="inventory-filter-pill inventory-filter-option" data-inventory-filter="low"><span>Low Stock</span></button>
                            <button type="button" class="inventory-filter-pill inventory-filter-option" data-inventory-filter="out"><span>Out of Stock</span></button>
                            <button type="button" class="inventory-filter-pill inventory-filter-option" data-inventory-filter="near-expiry"><span>Near Expiry</span></button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="inventory-subfilter-bar" id="inventoryMedicineTypeBar" aria-label="Medicine type filters">
            <span class="inventory-subfilter-label">Medicine Types</span>
            <button type="button" class="inventory-subfilter-pill is-active" data-medicine-filter="all" id="inventoryMedicineTypeAllBtn">All Types</button>
            @foreach($medicineTypes as $medicineType)
                @php
                    $medicineTypeFilterValue = strtolower(trim((string) $medicineType->name));
                @endphp
                <button type="button" class="inventory-subfilter-pill" data-medicine-filter="{{ $medicineTypeFilterValue }}">
                    {{ $medicineType->name }}
                </button>
            @endforeach
        </div>
        <div class="inventory-table-scroll">
        <table id="inventoryTable">
            <thead>
                <tr>    
                    <th>Date</th>
                    <th>Stock No.</th>
                    <th>Medicines &amp; Materials</th>
                    <th>Unit</th>
                    <th>Consumed</th>
                    <th>Available</th>
                    <th>Expiration Date</th>
                    <th>Stock Status</th>
                    <th>{{ $canChangeInventory ? 'Actions' : 'Access' }}</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $nearExpiryStart = \Carbon\Carbon::today();
                    $nearExpiryEnd = $nearExpiryStart->copy()->addMonths(3)->endOfDay();
                @endphp
                @forelse($items as $item)
                    @php
                        $isHighlightedItem = $highlightItemId !== '' && $highlightItemId === (string) $item->id;
                        $isExpiredTrackedItem = in_array($item->category, ['Medicine', 'Supplies'], true) && $item->expiration_date && \Carbon\Carbon::parse($item->expiration_date)->endOfDay()->isPast();
                        $isNearExpiryItem = in_array($item->category, ['Medicine', 'Supplies'], true)
                            && (float) $item->quantity > 0 && $item->expiration_date
                            && $item->expiration_date->greaterThanOrEqualTo($nearExpiryStart)
                            && $item->expiration_date->lessThanOrEqualTo($nearExpiryEnd);
                        $highlightClass = $isHighlightedItem
                            ? ($isExpiredTrackedItem ? 'inventory-row-highlight-expired' : 'inventory-row-highlight')
                            : '';
                    @endphp
                    @php
                        $effectiveQty     = $item->hasDispensingConversion() ? $item->availableDispensingQuantity() : (float) $item->quantity;
                        $effectiveMinUnit = $item->hasDispensingConversion() ? $item->dispensing_unit : ($item->unit ?: 'pcs');
                    @endphp
                    <tr
                        id="inventory-item-{{ $item->id }}"
                        data-inventory-row
                        data-category="{{ strtolower($item->category) }}"
                        data-medicine-type="{{ strtolower(trim((string) ($item->medicine_type ?: ''))) }}"
                        data-stock="{{ (float) $item->quantity }}"
                        data-near-expiry="{{ $isNearExpiryItem ? 'true' : 'false' }}"
                        data-effective-qty="{{ $effectiveQty }}"
                        data-minimum-stock="{{ (float) ($item->minimum_stock ?: 10) }}"
                        class="{{ $highlightClass }}"
                    >
                        <td class="inventory-cell-strong">{{ $item->date_added ? \Carbon\Carbon::parse($item->date_added)->format('M d, Y') : 'N/A' }}</td>
                        <td class="inventory-cell-strong">{{ $item->stock_number ?: 'N/A' }}</td>
                        <td>
                            <div class="inventory-cell-strong">{{ $item->name }}</div>
                            <small class="inventory-cell-note">
                                {{ $item->category }}
                                @if($item->category == 'Medicine' && $item->medicine_type)
                                    <span class="inventory-text-italic">({{ $item->medicine_type }})</span>
                                @endif
                            </small>
                        </td>
                        <td class="inventory-unit-cell">
                            <span class="inventory-unit-pill">{{ $item->unit ?: 'pcs' }}</span>
                            @if($item->category == 'Medicine' && $item->hasDispensingSetup())
                                <small class="inventory-unit-note">
                                    Dispense as: {{ $item->dispensing_unit }}
                                    @if($item->hasDispensingConversion())
                                        ({{ $item->units_per_stock_unit }} per {{ $item->unit }})
                                    @else
                                        (1:1 with stock unit)
                                    @endif
                                </small>
                            @endif
                        </td>
                        <td>
                            @php
                                $consumedDisplay = (float) ($item->consumed ?? 0);
                            @endphp
                            <div class="inventory-cell-strong">{{ rtrim(rtrim(number_format($consumedDisplay, 2, '.', ''), '0'), '.') }}</div>
                            <small class="inventory-cell-note">Consumed</small>
                        </td>
                        <td>
                            @php
                                $stockDisplay = rtrim(rtrim(number_format((float) $item->quantity, 2, '.', ''), '0'), '.');
                                $availableDispensing = $item->hasDispensingSetup()
                                    ? rtrim(rtrim(number_format($item->availableDispensingQuantity(), 2, '.', ''), '0'), '.')
                                    : null;
                            @endphp
                            <div class="inventory-cell-strong">{{ $stockDisplay }} {{ $item->unit ?: 'pcs' }}</div>
                            <small class="inventory-cell-note">
                                Minimum stock: {{ rtrim(rtrim(number_format((float) ($item->minimum_stock ?: 10), 2, '.', ''), '0'), '.') }} {{ $effectiveMinUnit }}
                            </small>
                            @if($item->category == 'Medicine' && $item->hasDispensingSetup())
                                <small class="inventory-cell-note">
                                    Available to dispense: {{ $availableDispensing }} {{ $item->dispensing_unit }}
                                </small>
                            @endif
                        </td>
                        <td>
                            @if($item->expiration_date && $item->expiration_date !== '0000-00-00')
                                @php
                                    $expDate = \Carbon\Carbon::parse($item->expiration_date);
                                    $isPast = $expDate->copy()->endOfDay()->isPast();
                                    $expiryLabel = $item->expiration_precision === 'month' || (!$item->expiration_precision && $expDate->day === $expDate->daysInMonth)
                                        ? $expDate->format('M Y')
                                        : $expDate->format('M d, Y');
                                @endphp
                                <small class="inventory-expiry-date {{ $isPast ? 'is-expired' : 'is-upcoming' }}">
                                    {{ $expiryLabel }}
                                </small>
                            @elseif(in_array($item->category, ['Medicine', 'Supplies'], true))
                                <small class="inventory-expiry-unset inventory-text-italic">
                                    {{ $item->expiration_precision === 'not_indicated' ? 'Not indicated' : 'Not set' }}
                                </small>
                            @else
                                <small class="inventory-expiry-unset">
                                    —
                                </small>
                            @endif
                        </td>
                        <td>
                            @if($item->quantity == 0)
                                <span class="status out">Out of Stock</span>
                            @elseif($effectiveQty <= (float) ($item->minimum_stock ?: 10))
                                <span class="status low">Low Stock</span>
                            @else
                                <span class="status in">In Stock</span>
                            @endif
                        </td>
                        <td>
                            @php
                                $editItemPayload = [
                                    'id' => $item->id,
                                    'name' => $item->name,
                                    'category' => $item->category,
                                    'consultation_issuable' => (bool) $item->consultation_issuable,
                                    'quantity' => $item->quantity,
                                    'consumed' => $item->consumed,
                                    'unit' => $item->unit,
                                    'minimum_stock_unit' => $effectiveMinUnit,
                                    'stock_number' => $item->stock_number,
                                    'minimum_stock' => $item->minimum_stock,
                                    'medicine_type_id' => $item->medicine_type_id,
                                    'medicine_type' => $item->medicine_type ?: optional($item->medicineType)->name,
                                    'illness_category' => optional($item->illnessCategory)->name,
                                    'dispensing_unit' => $item->dispensing_unit,
                                    'units_per_stock_unit' => $item->units_per_stock_unit,
                                    'batch_number' => $item->batch_number,
                                    'supplier_source' => $item->supplier_source,
                                    'description' => $item->description,
                                    'date_added' => optional($item->date_added)->format('Y-m-d'),
                                    'expiration_date' => optional($item->expiration_date)->format('Y-m-d'),
                                    'expiration_precision' => $item->expiration_precision,
                                ];
                            @endphp
                            <div class="inventory-actions" data-inventory-item="{{ json_encode($editItemPayload) }}">
                                <div class="inventory-actions-dropdown">
                                    <button type="button" class="btn-icon btn-edit inventory-actions-toggle" data-inventory-action="toggle-actions" aria-haspopup="menu" aria-expanded="false">
                                        <svg class="inventory-actions-state-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true" focusable="false">
                                            <path class="actions-bar-top" d="M5 6h14" />
                                            <path class="actions-bar-middle" d="M5 12h14" />
                                            <path class="actions-bar-bottom" d="M5 18h14" />
                                        </svg>
                                        <span>Actions</span>
                                    </button>
                                    <div class="inventory-actions-menu" role="menu">
                                        <button type="button" class="inventory-actions-menu-item" data-inventory-action="view-item" role="menuitem" aria-label="View">
                                            <x-outline-icon name="eye" />
                                        </button>
                                        @if($canAddInventoryStock)
                                        <button type="button" class="inventory-actions-menu-item" data-inventory-action="restock-item" role="menuitem" aria-label="Restock">
                                            <x-outline-icon name="plus-circle" />
                                        </button>
                                        @endif
                                        @if($canIssueInventoryStock)
                                        <button type="button" class="inventory-actions-menu-item" data-inventory-action="issue-item" role="menuitem" aria-label="Issue Stock">
                                            <x-outline-icon name="arrow-up-tray" />
                                        </button>
                                        @endif
                                        @if($canManageInventoryItems)
                                        <button type="button" class="inventory-actions-menu-item" data-inventory-action="edit-item" role="menuitem" aria-label="Edit">
                                            <x-outline-icon name="pencil-square" />
                                        </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="inventory-empty-cell">No items in inventory.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
        <div class="inventory-table-pagination" id="inventoryTablePagination" aria-label="Inventory pagination">
            <span class="inventory-pagination-summary" id="inventoryPaginationSummary" aria-live="polite"></span>
            <div class="inventory-pagination-actions">
                <button type="button" class="inventory-pagination-btn" id="inventoryPaginationPrevious" aria-label="Previous page">&larr;</button>
                <div class="inventory-pagination-pages" id="inventoryPaginationPages"></div>
                <button type="button" class="inventory-pagination-btn" id="inventoryPaginationNext" aria-label="Next page">&rarr;</button>
            </div>
            <div class="inventory-page-size" id="inventoryPageSize">
                <button type="button" class="inventory-page-size-trigger" id="inventoryPageSizeTrigger" aria-haspopup="listbox" aria-expanded="false">
                    <span id="inventoryPageSizeLabel">20 per page</span>
                </button>
                <div class="inventory-page-size-menu" id="inventoryPageSizeMenu" role="listbox" aria-label="Inventory records per page">
                    <button type="button" class="inventory-page-size-option is-selected" data-inventory-page-size="20" role="option" aria-selected="true">20 per page</button>
                    <button type="button" class="inventory-page-size-option" data-inventory-page-size="40" role="option" aria-selected="false">40 per page</button>
                    <button type="button" class="inventory-page-size-option" data-inventory-page-size="80" role="option" aria-selected="false">80 per page</button>
                    <button type="button" class="inventory-page-size-option" data-inventory-page-size="100" role="option" aria-selected="false">100 per page</button>
                    <button type="button" class="inventory-page-size-option" data-inventory-page-size="all" role="option" aria-selected="false">Show all</button>
                </div>
            </div>
        </div>
    </div>

    @if($canRenderInventoryActionModals)
        @if($canImportInventory)
            @include('admin.partials.inventory-import-manager')
            @include('admin.partials.inventory-import-drafts')
        @endif
        <div id="inventoryImportModal" class="modal-overlay" data-open-on-load="{{ ((is_array($inventoryImportFeedback ?? null) || $inventoryImportValidationError) && empty($inventoryImportPreview['rows'] ?? [])) ? 'true' : 'false' }}">
            <div class="modal-box">
                <div class="inventory-modal-head">
                    <div class="inventory-modal-head-main">
                        <div class="inventory-modal-title-row">
                            <span class="inventory-modal-title-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 3v12" />
                                    <path d="m7 10 5 5 5-5" />
                                    <path d="M5 21h14" />
                                </svg>
                            </span>
                            <h3 class="inventory-modal-title inventory-modal-title-sized">Import Latest Inventory</h3>
                        </div>
                        <p class="inventory-modal-copy">Upload a clear inventory photo or structured file. The system analyzes it first and waits for your confirmation.</p>
                    </div>
                    <button type="button" class="inventory-btn-cancel inventory-modal-close" data-inventory-action="close-import" aria-label="Close import modal">
                        <x-outline-icon name="x-mark" />
                    </button>
                </div>

                <form method="POST" action="{{ route('admin.inventory.import.analyze') }}" enctype="multipart/form-data" id="inventoryImportAnalyzeForm" data-loader-message="Analyzing file" data-loader-detail="Reading the uploaded file and preparing the rows for review. Inventory stock is not changed yet.">
                    @csrf
                    <div class="inventory-modal-body">
                        @if($inventoryImportValidationError)
                            <div class="inventory-import-feedback is-error">
                                <p class="inventory-import-feedback-title">Upload could not be analyzed</p>
                                <p class="inventory-import-feedback-copy">{{ $inventoryImportValidationError }}</p>
                            </div>
                        @elseif(is_array($inventoryImportFeedback ?? null))
                            <div class="inventory-import-feedback is-{{ ($inventoryImportFeedback['status'] ?? '') === 'success' ? 'success' : 'error' }}">
                                <p class="inventory-import-feedback-title">{{ $inventoryImportFeedback['title'] ?? 'Inventory import status' }}</p>
                                <p class="inventory-import-feedback-copy">{{ $inventoryImportFeedback['message'] ?? 'Check the uploaded file and try again.' }}</p>
                            </div>
                        @endif
                        <div class="inventory-import-drop">
                            <label for="inventoryImportFile" class="inventory-import-file-label">Inventory photo or file</label>
                            <input type="file" name="inventory_import_file" id="inventoryImportFile" accept=".jpg,.jpeg,.png,.webp,.csv,.tsv,.txt,.json,image/jpeg,image/png,image/webp,text/csv,text/plain,application/json" required>
                            <div class="inventory-import-note">
                                Image uploads are checked for corruption, low resolution, and blur before AI extraction. CSV, TSV, and JSON files are parsed directly for higher reliability.
                            </div>
                        </div>
                    </div>
                    <div class="modal-actions-row">
                        <button type="button" class="inventory-btn-cancel" data-inventory-action="open-import-manager">&larr; Back</button>
                        <button type="button" class="inventory-btn-cancel" data-inventory-action="close-import">Cancel</button>
                        <button type="submit" class="btn-add" id="inventoryImportAnalyzeBtn">Analyze Upload</button>
                    </div>
                </form>
            </div>
        </div>

        @if(is_array($inventoryImportPreview) && !empty($inventoryImportPreview['rows']))
            @php
                $quality = (array) ($inventoryImportPreview['quality'] ?? []);
                $previewRows = (array) ($inventoryImportPreview['rows'] ?? []);
                $readyPreviewRows = collect($previewRows)->filter(fn ($row) => !empty($row['ready_to_import']) && empty($row['issues'] ?? []))->count();
                $missingPreviewRows = collect($previewRows)->filter(fn ($row) => empty($row['ready_to_import']) || !empty($row['issues'] ?? []))->count();
                $matchedPreviewRows = collect($previewRows)->filter(fn ($row) => !empty($row['matched_item_id']))->count();
            @endphp
            <div id="inventoryImportReviewModal" class="modal-overlay" data-open-on-load="true">
                <div class="modal-box">
                    <div class="inventory-modal-head">
                        <div class="inventory-modal-head-main">
                            <div class="inventory-modal-title-row">
                                <span class="inventory-modal-title-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M9 11.5 11 13.5 15.5 9" />
                                        <path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v13a2.5 2.5 0 0 1-2.5 2.5h-11A2.5 2.5 0 0 1 4 18.5z" />
                                        <path d="M8 17h8" />
                                    </svg>
                                </span>
                                <h3 class="inventory-modal-title inventory-modal-title-sized">Review Inventory Import</h3>
                            </div>
                            <p class="inventory-modal-copy">Check each extracted row before committing it to clinic inventory.<span class="inventory-import-source-name">{{ $inventoryImportPreview['source_name'] ?? 'Inventory upload' }}</span></p>
                        </div>
                        <button type="button" class="inventory-btn-cancel inventory-modal-close" data-inventory-action="close-import-review" aria-label="Close review modal">
                            <x-outline-icon name="x-mark" />
                        </button>
                    </div>

                    <form method="POST" action="{{ route('admin.inventory.import.commit') }}" id="inventoryImportCommitForm" data-loader-message="Importing inventory" data-loader-detail="Saving the selected rows and updating inventory stock." novalidate>
                        @csrf
                        <input type="hidden" name="draft_id" value="{{ $inventoryImportPreview['draft_id'] }}">
                        <input type="hidden" name="draft_version" value="{{ $inventoryImportPreview['draft_version'] }}">
                        <div class="inventory-modal-body">
                            <div class="inventory-import-table-scroll-top" id="inventoryImportTableScrollTop">
                                <div class="inventory-import-scroll-spacer"></div>
                            </div>
                            <div class="inventory-import-table-wrap" id="inventoryImportTableWrap">
                                <table class="inventory-import-table">
                                    <thead>
                                        <tr>
                                            <th>Use</th>
                                            <th>Match</th>
                                            <th>Item</th>
                                            <th>Category</th>
                                            <th>Stock No.</th>
                                            <th>Unit</th>
                                            <th>Consumed</th>
                                            <th>Available</th>
                                            <th>Minimum</th>
                                            <th>Date</th>
                                            <th>Expiration</th>
                                            <th data-import-medicine-column>Medicine Type <small>(optional)</small></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($previewRows as $rowIndex => $row)
                                            @php
                                                $rowIssues = (array) ($row['issues'] ?? []);
                                                $rowName = trim((string) ($row['name'] ?? ''));
                                                $rowCanSelect = !empty($rowName);
                                                $rowReady = $rowCanSelect && empty($rowIssues);
                                                $rowMatched = !empty($row['matched_item_id']);
                                                $rowIsMedicine = ($row['category'] ?? '') === 'Medicine';
                                                $rowMedicineType = trim((string) ($row['medicine_type'] ?? ''));
                                                $rowConfiguredMedicineType = collect($inventoryImportMedicineTypes ?? [])->first(fn ($type) => strcasecmp($type->name, $rowMedicineType) === 0);
                                            @endphp
                                            <tr class="inventory-import-row {{ $rowReady ? '' : 'import-row-needs-review' }}">
                                                <td>
                                                    <input type="hidden" name="import_items[{{ $rowIndex }}][row_id]" value="{{ $row['row_id'] }}">
                                                    <input type="checkbox" class="inventory-import-row-select" name="import_items[{{ $rowIndex }}][selected]" value="1" {{ $rowCanSelect ? (!empty($row['selected']) ? 'checked' : '') : 'disabled' }}>
                                                    <input type="hidden" name="import_items[{{ $rowIndex }}][matched_item_id]" value="{{ $row['matched_item_id'] ?? '' }}">
                                                </td>
                                                <td>
                                                    <span class="inventory-import-status-badge {{ $rowReady ? ($rowMatched ? 'is-match' : 'is-ready') : 'is-review' }}">
                                                        {{ $rowReady ? ($rowMatched ? 'Matched' : 'Ready') : 'Needs Review' }}
                                                    </span>
                                                    <span class="inventory-import-row-note">{{ $row['match_status'] ?? 'New item' }}</span>
                                                    @if(!empty($row['import_error']))
                                                        <span class="inventory-import-row-note inventory-import-row-error">{{ $row['import_error'] }}</span>
                                                    @endif
                                                    @if(!empty($row['matched_item_name']))
                                                        <span class="inventory-import-row-note">{{ $row['matched_item_name'] }}</span>
                                                    @endif
                                                    @if(!empty($rowIssues))
                                                        <span class="inventory-import-row-note">{{ implode(', ', $rowIssues) }}</span>
                                                    @elseif(!empty($row['notes']))
                                                        <span class="inventory-import-row-note">{{ $row['notes'] }}</span>
                                                    @endif
                                                </td>
                                                <td class="inventory-import-item-cell">
                                                    <input class="inventory-import-input {{ $rowName === '' ? 'is-missing' : '' }}" name="import_items[{{ $rowIndex }}][name]" value="{{ $rowName }}" placeholder="Missing item name">
                                                </td>
                                                <td>
                                                    <select name="import_items[{{ $rowIndex }}][category]" class="inventory-import-select">
                                                        <option value="Medicine" @selected(($row['category'] ?? '') === 'Medicine')>Medicine</option>
                                                        <option value="Supplies" @selected(($row['category'] ?? '') === 'Supplies')>Supplies</option>
                                                        <option value="Equipment" @selected(($row['category'] ?? '') === 'Equipment')>Equipment</option>
                                                    </select>
                                                </td>
                                                <td><input class="inventory-import-input" type="text" name="import_items[{{ $rowIndex }}][stock_number]" value="{{ $row['stock_number'] ?? '' }}" placeholder="e.g. 01-001"></td>
                                                <td>
                                                    <select id="inventoryImportUnit{{ $rowIndex }}" name="import_items[{{ $rowIndex }}][unit]" class="inventory-import-select" data-inventory-unit-select>
                                                        @foreach($inventoryUnitGroups as $groupLabel => $unitChoices)
                                                            <optgroup label="{{ $groupLabel }}">
                                                                @foreach($unitChoices as $unitValue => $unitLabel)
                                                                    <option value="{{ $unitValue }}" @selected(($row['unit'] ?? 'pcs') === $unitValue)>{{ $unitLabel }}</option>
                                                                @endforeach
                                                            </optgroup>
                                                        @endforeach
                                                    </select>
                                                </td>
                                                <td><input class="inventory-import-input" type="number" step="0.01" min="0" name="import_items[{{ $rowIndex }}][consumed]" value="{{ $row['consumed'] ?? 0 }}"></td>
                                                <td><input class="inventory-import-input" type="number" step="0.01" min="0" name="import_items[{{ $rowIndex }}][quantity]" value="{{ $row['quantity'] ?? 0 }}" required></td>
                                                <td><input class="inventory-import-input" type="number" step="0.01" min="0" name="import_items[{{ $rowIndex }}][minimum_stock]" value="{{ $row['minimum_stock'] ?? 10 }}"></td>
                                                <td><input class="inventory-import-input" type="date" name="import_items[{{ $rowIndex }}][date_added]" value="{{ $row['date_added'] ?? now()->toDateString() }}"></td>
                                                <td><input class="inventory-import-input" type="text" name="import_items[{{ $rowIndex }}][expiration_date]" value="{{ $row['expiration_date'] ?? '' }}" placeholder="YYYY-MM-DD, MM/YYYY, or YYYY"></td>
                                                <td data-import-medicine-cell>
                                                    <div class="inventory-import-medicine-field" @if(!$rowIsMedicine) hidden @endif>
                                                        <select class="inventory-import-select" name="import_items[{{ $rowIndex }}][medicine_type]" aria-label="Medicine type for row {{ $rowIndex + 1 }} (optional)" @disabled(!$rowIsMedicine)>
                                                            <option value="">Select medicine type (optional)</option>
                                                            @foreach(($inventoryImportMedicineTypes ?? []) as $type)
                                                                <option value="{{ $type->name }}" @selected($rowConfiguredMedicineType && $rowConfiguredMedicineType->id === $type->id)>{{ $type->name }}</option>
                                                            @endforeach
                                                        </select>
                                                        @if($rowMedicineType !== '' && !$rowConfiguredMedicineType)
                                                            <small class="inventory-import-row-note">Detected: {{ $rowMedicineType }} (not configured). Choose a type or leave blank.</small>
                                                        @endif
                                                    </div>
                                                    <span class="inventory-import-medicine-na" @if($rowIsMedicine) hidden @endif aria-label="Not applicable">&mdash;</span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="modal-actions-row inventory-import-sticky-actions inventory-import-actions-inline">
                            <!-- Toggle Select Button -->
                            <button type="button" class="inventory-btn-cancel inventory-import-action-fit" id="inventoryImportToggleSelectBtn">↑ Select All</button>

                            <!-- Category Button -->
                            <button type="button" class="inventory-btn-cancel inventory-import-action-fit" id="inventoryImportCategoryBtn">Change Category ▼</button>

                            <!-- Category Options (Hidden by default, slides in) -->
                            <div id="inventoryImportCategoryOptions" class="inventory-import-category-options">
                                <button type="button" class="inventory-btn-cancel inventory-category-option inventory-import-action-fit inventory-import-category-medicine" data-category="Medicine">Medicine</button>
                                <button type="button" class="inventory-btn-cancel inventory-category-option inventory-import-action-fit inventory-import-category-supplies" data-category="Supplies">Supplies</button>
                                <button type="button" class="inventory-btn-cancel inventory-category-option inventory-import-action-fit inventory-import-category-equipment" data-category="Equipment">Equipment</button>
                            </div>

                            <!-- Separator -->
                            <span class="inventory-import-action-divider">|</span>

                            <!-- Main Actions (Right side) -->
                            <button type="button" class="inventory-btn-cancel inventory-import-info-toggle" id="inventoryImportInfoToggle" popovertarget="inventoryImportInfo" aria-label="Import details and instructions" title="Import details and instructions">?</button>
                            <div id="inventoryImportInfo" class="inventory-import-info" popover="auto" role="dialog" aria-label="Import details and instructions">
                                <div class="inventory-import-info-heading">
                                    <strong>Import details &amp; instructions</strong>
                                    <button type="button" popovertarget="inventoryImportInfo" popovertargetaction="hide" aria-label="Close import details">&times;</button>
                                </div>
                                <dl class="inventory-import-info-summary">
                                    <div><dt>Source</dt><dd>{{ $inventoryImportPreview['source_name'] ?? 'Inventory upload' }}</dd></div>
                                    <div><dt>Type / Confidence</dt><dd>{{ strtoupper((string) ($inventoryImportPreview['source_type'] ?? 'upload')) }} &bull; {{ (int) ($quality['confidence'] ?? 0) }}%</dd></div>
                                    <div><dt>Ready Rows</dt><dd>{{ $readyPreviewRows }} of {{ count($previewRows) }}</dd></div>
                                    <div><dt>Needs Review / Matches</dt><dd>{{ $missingPreviewRows }} review &bull; {{ $matchedPreviewRows }} matched</dd></div>
                                </dl>
                                <p>Only checked rows will be imported. Rows marked <strong>Needs Review</strong> must have an item name before they can be selected. Existing matches will update the current inventory item; new rows will create a new item. Unchecked or failed rows stay pending. Use <strong>Save as Pending</strong> to save edits without changing inventory.</p>
                            </div>
                            <button type="submit" class="inventory-btn-cancel inventory-import-action-fit" id="inventoryImportSavePendingBtn" formaction="{{ route('admin.inventory.import.pending') }}" data-loader-message="Saving as pending" data-loader-detail="Saving your import draft and edits so you can continue later. Inventory stock will not be changed." formnovalidate>Save as Pending</button>
                            <button type="submit" class="btn-add inventory-import-action-fit" id="inventoryImportCommitBtn">✓ Import</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        <div id="itemModal" class="modal-overlay">
            <div class="modal-box">
                <div class="inventory-modal-head">
                    <div class="inventory-modal-head-main">
                        <div class="inventory-modal-title-row">
                            <span class="inventory-modal-title-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
                                    <path d="M3.3 7 12 12l8.7-5" />
                                    <path d="M12 22V12" />
                                </svg>
                            </span>
                            <h3 id="modalTitle" class="inventory-modal-title inventory-modal-title-sized">Add New Item</h3>
                        </div>
                        <p class="inventory-modal-copy inventory-modal-copy-sized">Provide inventory details and save to update clinic stock records.</p>
                    </div>
                    <button type="button" class="inventory-btn-cancel inventory-modal-close" data-inventory-action="close-item" aria-label="Close modal">
                        <x-outline-icon name="x-mark" />
                    </button>
                </div>

                <form id="itemForm" method="POST" action="{{ url('/admin/inventory/store') }}">
                    <div class="inventory-modal-body">
                        @csrf
                        <div id="methodField"></div>

                        <div class="modal-form-grid">
                            <div class="modal-form-panel">
                                <h4 class="modal-panel-title">Item Information</h4>

                                <div class="form-group">
                                    <label for="iName">Item Name</label>
                                    <x-inventory-field :category-icon="true">
                                        <input name="name" id="iName" class="form-control" required placeholder="e.g. Paracetamol">
                                    </x-inventory-field>
                                </div>

                                <div class="form-group">
                                    <label for="iStockNumber">Stock Number (Optional)</label>
                                    <x-inventory-field icon="identification">
                                        <input name="stock_number" id="iStockNumber" class="form-control" placeholder="e.g. 03-005" maxlength="50">
                                    </x-inventory-field>
                                </div>

                                <div class="form-group">
                                    <label>Category</label>
                                    <div class="inventory-category-wrap inventory-field-control inventory-field-dropdown" id="inventoryCategoryWrap">
                                        <x-inventory-category-icon />
                                        <select name="category" id="iCategory" class="form-control inventory-category-select" data-inventory-change="medicine-fields">
                                            <option value="Medicine">Medicine</option>
                                            <option value="Equipment">Equipment</option>
                                            <option value="Supplies">Supplies</option>
                                        </select>
                                        <button type="button" class="inventory-category-display" id="inventoryCategoryDisplay" aria-haspopup="listbox" aria-expanded="false">
                                            Medicine
                                        </button>
                                        <div class="inventory-category-menu" id="inventoryCategoryMenu" role="listbox" aria-label="Category options">
                                            <button type="button" class="inventory-category-option" data-category-value="Medicine">Medicine</button>
                                            <button type="button" class="inventory-category-option" data-category-value="Equipment">Equipment</button>
                                            <button type="button" class="inventory-category-option" data-category-value="Supplies">Supplies</button>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group inventory-initially-hidden" id="supplyUsageField">
                                    <label for="iConsultationIssuable">Supply Usage</label>
                                    <div class="inventory-category-wrap inventory-field-control inventory-field-dropdown" id="inventorySupplyUsageWrap">
                                        <span class="inventory-field-icon" aria-hidden="true"><x-outline-icon name="clipboard-document-list" /></span>
                                        <select name="consultation_issuable" id="iConsultationIssuable" class="form-control inventory-category-select">
                                            <option value="1">Consultation and clinic usage</option>
                                            <option value="0">Clinic usage only</option>
                                        </select>
                                        <button type="button" class="inventory-category-display" id="inventorySupplyUsageDisplay" aria-haspopup="listbox" aria-expanded="false" aria-controls="inventorySupplyUsageMenu">
                                            Consultation and clinic usage
                                        </button>
                                        <div class="inventory-category-menu" id="inventorySupplyUsageMenu" role="listbox" aria-label="Supply usage options">
                                            <button type="button" class="inventory-category-option inventory-supply-usage-option" data-supply-usage-value="1" role="option">Consultation and clinic usage</button>
                                            <button type="button" class="inventory-category-option inventory-supply-usage-option" data-supply-usage-value="0" role="option">Clinic usage only</button>
                                        </div>
                                    </div>
                                </div>

                                <div id="medicineFields" class="inventory-subgroup">
                                    <div class="form-group">
                                        <label>Medicine Type</label>
                                        <div class="inventory-medicine-type-wrap inventory-field-control inventory-field-dropdown" id="inventoryMedicineTypeWrap">
                                        <span class="inventory-field-icon" aria-hidden="true"><x-outline-icon name="pill" /></span>
                                        <select name="medicine_type_id" id="iMedicineType" class="form-control inventory-medicine-type-select">
                                            <option value="">-- Select Type --</option>
                                            @foreach($medicineTypes as $medicineType)
                                                <option value="{{ $medicineType->id }}">{{ $medicineType->name }}</option>
                                            @endforeach
                                            <option value="__custom__" hidden>Existing medicine type</option>
                                        </select>
                                        <button type="button" class="inventory-medicine-type-display" id="inventoryMedicineTypeDisplay" aria-haspopup="listbox" aria-expanded="false">
                                            Select medicine type
                                        </button>
                                        <div class="inventory-medicine-type-menu" id="inventoryMedicineTypeMenu" role="listbox" aria-label="Medicine Type options">
                                                <div class="inventory-unit-search-row">
                                                    <input type="search" class="inventory-medicine-type-search" id="inventoryMedicineTypeSearch" aria-label="Search medicine type" placeholder="Search medicine type..." autocomplete="off">
                                                    @if($canAddInventoryUnit ?? false)
                                                        <button type="button" class="inventory-add-unit-btn" id="inventoryAddMedicineTypeBtn">+ Add Medicine Type</button>
                                                    @endif
                                                </div>
                                                <div class="inventory-medicine-type-options">
                                                    @foreach($medicineTypes as $medicineType)
                                                        <button type="button" class="inventory-medicine-type-option" data-medicine-type-value="{{ $medicineType->id }}" data-medicine-type-name="{{ strtolower($medicineType->name) }}">{{ $medicineType->name }}</button>
                                                @endforeach
                                            </div>
                                            <div class="inventory-medicine-type-empty" id="inventoryMedicineTypeEmpty">No medicine type found.</div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="medicine_type_custom" id="iMedicineTypeCustom">
                                </div>
                                </div>

                            </div>

                            <div class="modal-form-panel">
                                <h4 class="modal-panel-title">Stock Details</h4>

                                <div class="inventory-inline-grid">
                                    <div class="form-group">
                                        <label>Total Stock</label>
                                        <x-inventory-field icon="cube">
                                            <input type="number" name="quantity" id="iQty" class="form-control" required min="0" step="1" placeholder="e.g. 120">
                                        </x-inventory-field>
                                    </div>
                                    <div class="form-group">
                                        <label>Consumed</label>
                                        <x-inventory-field :category-icon="true">
                                            <input type="number" name="consumed" id="iConsumedQuantity" class="form-control" min="0" step="1" placeholder="e.g. 14">
                                        </x-inventory-field>
                                    </div>
                                </div>
                                <span class="form-note" id="iAvailablePreview">Available after consumption: 0</span>

                                <div class="inventory-inline-grid">
                                    <div class="form-group">
                                        <label>Minimum Stock &mdash; <span id="iMinStockUnitLabel" class="inventory-stock-unit-label">pcs</span></label>
                                        <x-inventory-field icon="chart-bar">
                                            <input type="number" name="minimum_stock" id="iMinimumStock" class="form-control" min="0" step="1" placeholder="e.g. 10">
                                        </x-inventory-field>
                                        <span class="form-note" id="iMinStockNote">Value is in the stock unit shown above.</span>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Unit</label>
                                    <div class="inventory-unit-wrap inventory-field-control inventory-field-dropdown" id="inventoryUnitWrap">
                                        <span class="inventory-field-icon" aria-hidden="true"><x-outline-icon name="ruler" /></span>
                                        <select name="unit" id="iUnit" class="form-control inventory-unit-select" data-inventory-unit-select required>
                                            <option value="">-- Select Unit --</option>
                                            @foreach($inventoryUnitGroups as $groupLabel => $unitOptions)
                                                <optgroup label="{{ $groupLabel }}">
                                                    @foreach($unitOptions as $unitValue => $unitLabel)
                                                        <option value="{{ $unitValue }}">{{ $unitLabel }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                        <button type="button" class="inventory-unit-display" id="inventoryUnitDisplay" aria-haspopup="listbox" aria-expanded="false">
                                            Select unit
                                        </button>
                                        <div class="inventory-unit-menu" id="inventoryUnitMenu" role="listbox" aria-label="Unit options">
                                            <div class="inventory-unit-search-row">
                                                <input type="search" class="inventory-unit-search" id="inventoryUnitSearch" aria-label="Search unit" placeholder="Search unit..." autocomplete="off">
                                                @if($canAddInventoryUnit ?? false)
                                                    <button type="button" class="inventory-add-unit-btn" data-add-inventory-unit="iUnit">+ Add Unit</button>
                                                @endif
                                            </div>
                                            <div class="inventory-unit-options">
                                                @foreach($inventoryUnitGroups as $groupLabel => $unitOptions)
                                                    <div class="inventory-unit-group-label" data-unit-group>{{ $groupLabel }}</div>
                                                    @foreach($unitOptions as $unitValue => $unitLabel)
                                                        <button type="button" class="inventory-unit-option" data-unit-value="{{ $unitValue }}" data-unit-name="{{ strtolower($unitLabel . ' ' . $unitValue . ' ' . $groupLabel) }}">{{ $unitLabel }}</button>
                                                    @endforeach
                                                @endforeach
                                            </div>
                                            <div class="inventory-unit-empty" id="inventoryUnitEmpty">No unit found.</div>
                                        </div>
                                    </div>
                                </div>

                                <div id="medicineDispensingFields" class="inventory-subgroup">
                                    <div class="inventory-inline-grid">
                                        <div class="form-group">
                                            <label>Dispensing Unit</label>
                                            @php($dispensingUnitGroups = $inventoryUnitGroups)
                                            <div class="inventory-dispensing-unit-wrap inventory-field-control inventory-field-dropdown" id="inventoryDispensingUnitWrap">
                                                <span class="inventory-field-icon" aria-hidden="true"><x-outline-icon name="ruler" /></span>
                                                <select name="dispensing_unit" id="iDispensingUnit" class="form-control inventory-dispensing-unit-select" data-inventory-unit-select>
                                                    <option value="">-- Select Dispensing Unit --</option>
                                                    @foreach($dispensingUnitGroups as $groupLabel => $unitOptions)
                                                        <optgroup label="{{ $groupLabel }}">
                                                            @foreach($unitOptions as $unitValue => $unitLabel)
                                                                <option value="{{ $unitValue }}">{{ $unitLabel }}</option>
                                                            @endforeach
                                                        </optgroup>
                                                    @endforeach
                                                </select>
                                                <button type="button" class="inventory-dispensing-unit-display" id="inventoryDispensingUnitDisplay" aria-haspopup="listbox" aria-expanded="false">
                                                    Select dispensing unit
                                                </button>
                                                <div class="inventory-dispensing-unit-menu" id="inventoryDispensingUnitMenu" role="listbox" aria-label="Dispensing unit options">
                                                    <div class="inventory-unit-search-row">
                                                        <input type="search" class="inventory-dispensing-unit-search" id="inventoryDispensingUnitSearch" aria-label="Search dispensing unit" placeholder="Search unit..." autocomplete="off">
                                                        @if($canAddInventoryUnit ?? false)
                                                            <button type="button" class="inventory-add-unit-btn" data-add-inventory-unit="iDispensingUnit">+ Add Unit</button>
                                                        @endif
                                                    </div>
                                                    <div class="inventory-dispensing-unit-options">
                                                        @foreach($dispensingUnitGroups as $groupLabel => $unitOptions)
                                                            <div class="inventory-dispensing-unit-group-label" data-dispensing-unit-group>{{ $groupLabel }}</div>
                                                            @foreach($unitOptions as $unitValue => $unitLabel)
                                                                <button type="button" class="inventory-dispensing-unit-option" data-dispensing-unit-value="{{ $unitValue }}" data-dispensing-unit-name="{{ strtolower($unitLabel . ' ' . $unitValue . ' ' . $groupLabel) }}">{{ $unitLabel }}</button>
                                                            @endforeach
                                                        @endforeach
                                                    </div>
                                                    <div class="inventory-dispensing-unit-empty" id="inventoryDispensingUnitEmpty">No dispensing unit found.</div>
                                                </div>
                                            </div>
                                        </div>

                                        <div id="itemsPerUnitField" class="form-group inventory-initially-hidden">
                                            <label for="iUnitsPerStockUnit">Quantity per Stock Unit</label>
                                            <x-inventory-field icon="cube">
                                                <input type="number" name="units_per_stock_unit" id="iUnitsPerStockUnit" class="form-control" min="1" step="1" placeholder="Enter quantity" aria-describedby="iDispensingQuantityEquation iDispensingQuantityHelp">
                                            </x-inventory-field>
                                            <span class="form-note" id="iDispensingQuantityEquation" aria-live="polite" hidden></span>
                                            <span class="form-note" id="iDispensingQuantityHelp">Select a dispensing unit to see the conversion.</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="inventory-date-grid">
                                    <div class="form-group">
                                        <label>Date Added</label>
                                        <x-inventory-field icon="calendar">
                                            <input type="text" name="date_added" id="iDateAdded" class="form-control" required placeholder="YYYY-MM-DD, MM/YYYY, or YYYY (e.g., 2025-10-22, 10/2025, 2025)">
                                        </x-inventory-field>
                                    </div>

                                    @include('admin.partials.inventory-expiration-field')
                                </div>
                            </div>
                        </div>

                        <div class="modal-actions-row">
                            <button type="submit" class="btn-add">Save Item</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        @if($canAddInventoryUnit ?? false)
            @include('admin.partials.inventory-unit-dialog')
            @include('admin.partials.inventory-medicine-type-dialog')
        @endif

        <div id="restockModal" class="modal-overlay">
            <div class="modal-box">
                <div class="inventory-modal-head">
                    <div class="inventory-modal-head-main">
                        <div class="inventory-modal-title-row">
                            <span class="inventory-modal-title-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0-3-3m3 3 3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                                </svg>
                            </span>
                            <h3 class="inventory-modal-title">Restock Item</h3>
                        </div>
                        <p class="inventory-modal-copy" id="restockItemName">Add stock without overwriting the item record.</p>
                    </div>
                    <div class="restock-head-right">
                        <button type="button" class="inventory-btn-cancel inventory-modal-close" data-inventory-action="close-restock" aria-label="Close restock modal">
                            <x-outline-icon name="x-mark" />
                        </button>
                        <div class="restock-stock-frames">
                            <div class="restock-stock-frame">
                                <span class="restock-frame-label">Current Stock</span>
                                <strong class="restock-frame-value" id="restockCurrentStock">—</strong>
                            </div>
                            <div class="restock-stock-frame restock-stock-frame-after">
                                <span class="restock-frame-label">After Restock</span>
                                <strong class="restock-frame-value" id="restockPreviewLine">—</strong>
                            </div>
                        </div>
                    </div>
                </div>
                <form id="restockForm" method="POST" action="#">
                    @csrf
                    <div class="inventory-modal-body">
                        <div class="restock-quick-btns" id="restockQuickBtns" aria-label="Quick add presets">
                            <span class="restock-quick-label">Quick Add:</span>
                            <button type="button" class="restock-quick-btn" data-preset="5">+5</button>
                            <button type="button" class="restock-quick-btn" data-preset="10">+10</button>
                            <button type="button" class="restock-quick-btn" data-preset="25">+25</button>
                            <button type="button" class="restock-quick-btn" data-preset="50">+50</button>
                            <button type="button" class="restock-quick-btn" data-preset="100">+100</button>
                        </div>
                        <div class="inventory-inline-grid">
                            <div class="form-group">
                                <label for="restockQuantity">Quantity to Add</label>
                                <x-inventory-field icon="plus">
                                    <input type="number" name="restock_quantity" id="restockQuantity" class="form-control" min="0.01" step="0.01" required placeholder="e.g. 5">
                                </x-inventory-field>
                                <small class="form-note">Or click a preset above to fill quickly.</small>
                            </div>
                            <div class="form-group">
                                <label>Restock Date</label>
                                <x-inventory-field icon="calendar">
                                    <input type="date" name="restock_date" id="restockDate" class="form-control">
                                </x-inventory-field>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Notes</label>
                            <x-inventory-field icon="document-text">
                                <textarea name="restock_notes" class="form-control" rows="3" placeholder="Optional restock note"></textarea>
                            </x-inventory-field>
                        </div>
                        <div class="modal-actions-row">
                            <button type="submit" class="btn-add">Save Restock</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div id="issueModal" class="modal-overlay">
            <div class="modal-box">
                <div class="inventory-modal-head">
                    <div class="inventory-modal-head-main">
                        <div class="inventory-modal-title-row">
                            <span class="inventory-modal-title-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M7.5 7.5h-.75A2.25 2.25 0 0 0 4.5 9.75v7.5a2.25 2.25 0 0 0 2.25 2.25h7.5a2.25 2.25 0 0 0 2.25-2.25v-7.5a2.25 2.25 0 0 0-2.25-2.25h-.75m-6 3.75 3 3m0 0 3-3m-3 3V1.5m6 9h.75a2.25 2.25 0 0 1 2.25 2.25v7.5a2.25 2.25 0 0 1-2.25 2.25h-7.5a2.25 2.25 0 0 1-2.25-2.25v-.75" />
                                </svg>
                            </span>
                            <h3 class="inventory-modal-title">Issue Stock</h3>
                        </div>
                        <p class="inventory-modal-copy" id="issueItemName">Record consumed or dispensed stock without editing the item record.</p>
                    </div>
                    <div class="restock-head-right">
                        <button type="button" class="inventory-btn-cancel inventory-modal-close" data-inventory-action="close-issue" aria-label="Close issue stock modal">
                            <x-outline-icon name="x-mark" />
                        </button>
                        <div class="restock-stock-frames">
                            <div class="restock-stock-frame">
                                <span class="restock-frame-label">Available</span>
                                <strong class="restock-frame-value" id="issueCurrentStock">-</strong>
                            </div>
                            <div class="restock-stock-frame restock-stock-frame-after">
                                <span class="restock-frame-label">After Issue</span>
                                <strong class="restock-frame-value" id="issuePreviewLine">-</strong>
                            </div>
                        </div>
                    </div>
                </div>
                <form id="issueForm" method="POST" action="#">
                    @csrf
                    <input type="hidden" name="issue_request_token" id="issueRequestToken" value="">
                    <div class="inventory-modal-body">
                        <div class="form-group">
                            <label>Item Name</label>
                            <x-inventory-field icon="cube">
                                <input type="text" id="issueItemReadonly" class="form-control" readonly>
                            </x-inventory-field>
                        </div>
                        <div class="inventory-inline-grid">
                            <div class="form-group">
                                <label>Quantity to Issue &mdash; <span id="issueUnitLabel" class="inventory-stock-unit-label">pcs</span></label>
                                <x-inventory-field icon="arrow-down-tray">
                                    <input type="number" name="issue_quantity" id="issueQuantity" class="form-control" min="0.01" step="0.01" required placeholder="e.g. 1">
                                </x-inventory-field>
                                <small class="form-note" id="issueQuantityNote">Cannot exceed available stock.</small>
                            </div>
                            <div class="form-group">
                                <label>Date Consumed</label>
                                <x-inventory-field icon="calendar">
                                    <input type="date" name="date_consumed" id="issueDateConsumed" class="form-control" required>
                                </x-inventory-field>
                            </div>
                        </div>
                        <div class="form-group issue-reason-group">
                            <label>Reason / Purpose</label>
                            <div class="issue-reason-wrap inventory-field-control inventory-field-dropdown" id="issueReasonWrap">
                                <span class="inventory-field-icon" aria-hidden="true"><x-outline-icon name="clipboard-document-list" /></span>
                                <select name="issue_reason" id="issueReason" class="issue-reason-native" required aria-hidden="true" tabindex="-1">
                                    <option value="Dispensed to Patient">Dispensed to Patient</option>
                                    <option value="Clinic Usage">Clinic Usage</option>
                                    <option value="Damaged/Expired">Damaged/Expired</option>
                                    <option value="Other">Other</option>
                                </select>
                                <button type="button" class="issue-reason-display" id="issueReasonDisplay" aria-haspopup="listbox" aria-expanded="false">
                                    <span>Dispensed to Patient</span>
                                    <svg class="issue-reason-arrow" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                        <path d="m6 8 4 4 4-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </button>
                                <div class="issue-reason-menu" id="issueReasonMenu" role="listbox" aria-label="Issue reason options">
                                    <button type="button" class="issue-reason-option is-selected" data-issue-reason-value="Dispensed to Patient" role="option" aria-selected="true"><span>Dispensed to Patient</span></button>
                                    <button type="button" class="issue-reason-option" data-issue-reason-value="Clinic Usage" role="option" aria-selected="false"><span>Clinic Usage</span></button>
                                    <button type="button" class="issue-reason-option" data-issue-reason-value="Damaged/Expired" role="option" aria-selected="false"><span>Damaged/Expired</span></button>
                                    <button type="button" class="issue-reason-option" data-issue-reason-value="Other" role="option" aria-selected="false"><span>Other</span></button>
                                </div>
                            </div>
                        </div>
                        @include('admin.partials.inventory-appointment-lookup')
                        <div class="form-group">
                            <label>Remarks</label>
                            <x-inventory-field icon="document-text">
                                <textarea name="issue_remarks" id="issueRemarks" class="form-control" rows="3" placeholder="Optional note for the inventory log"></textarea>
                            </x-inventory-field>
                        </div>
                    </div>
                    <div class="modal-actions-row">
                        <button type="submit" class="btn-add" id="issueSubmitBtn">Save Issuance</button>
                    </div>
                </form>
            </div>
        </div>

        <div id="viewItemModal" class="modal-overlay" data-movements-url="{{ route('admin.inventory.item-movements', ['item' => '__ITEM_ID__']) }}" role="dialog" aria-modal="true" aria-labelledby="viewItemModalTitle">
            <div class="modal-box">
                <div class="inventory-modal-head">
                    <div class="inventory-modal-head-main">
                        <div class="inventory-modal-title-row">
                            <span class="inventory-modal-title-icon" aria-hidden="true">
                                <x-outline-icon name="cube" />
                            </span>
                            <h3 class="inventory-modal-title" id="viewItemModalTitle">Item Details</h3>
                        </div>
                        <p class="inventory-modal-copy">Inventory record and current stock details.</p>
                    </div>
                    <button type="button" class="inventory-btn-cancel inventory-modal-close" data-inventory-action="close-view-item" aria-label="Close item details">
                        <x-outline-icon name="x-mark" />
                    </button>
                </div>
                <div class="inventory-modal-body">
                    <div class="view-item-tabs" role="tablist" aria-label="Inventory item views">
                        <button type="button" class="view-item-tab" id="viewItemDetailsTab" role="tab" aria-selected="true" aria-controls="viewItemDetailsPanel" data-view-item-tab="details">Item Details</button>
                        <button type="button" class="view-item-tab" id="viewItemHistoryTab" role="tab" aria-selected="false" aria-controls="viewItemHistoryPanel" data-view-item-tab="history" tabindex="-1">Stock History</button>
                    </div>
                    <section class="view-item-panel" id="viewItemDetailsPanel" role="tabpanel" aria-labelledby="viewItemDetailsTab">
                        <div class="view-item-heading">
                            <div>
                                <h4 class="view-item-name" id="viewItemName">Item name</h4>
                                <span class="view-item-stock-number" id="viewItemStockNumber"></span>
                            </div>
                            <span class="view-item-category" id="viewItemCategory">Category</span>
                        </div>
                        <div class="view-item-stock-stats" aria-label="Stock summary">
                            <div class="view-item-stock-stat">
                                <span class="view-item-stock-stat-label">Current Stock</span>
                                <span class="view-item-stock-stat-value"><strong id="viewItemQuantity">-</strong><small id="viewItemQuantityUnit"></small></span>
                            </div>
                            <div class="view-item-stock-stat">
                                <span class="view-item-stock-stat-label">Consumed</span>
                                <span class="view-item-stock-stat-value"><strong id="viewItemConsumed">-</strong><small id="viewItemConsumedUnit"></small></span>
                            </div>
                            <div class="view-item-stock-stat">
                                <span class="view-item-stock-stat-label">Minimum Stock</span>
                                <span class="view-item-stock-stat-value"><strong id="viewItemMinimumStock">-</strong><small id="viewItemMinimumStockUnit"></small></span>
                            </div>
                        </div>
                        <div class="view-item-information">
                            <div class="view-item-information-title">Item Information</div>
                            <div class="view-item-information-grid">
                                <div class="view-item-information-column">
                                    <div class="view-item-information-row"><span class="view-item-information-label">Category</span><span class="view-item-information-value" id="viewItemCategoryDetail"></span></div>
                                    <div class="view-item-information-row"><span class="view-item-information-label">Medicine Type</span><span class="view-item-information-value" id="viewItemMedicineType"></span></div>
                                    <div class="view-item-information-row"><span class="view-item-information-label">Unit</span><span class="view-item-information-value" id="viewItemUnit"></span></div>
                                    <div class="view-item-information-row"><span class="view-item-information-label">Available to Dispense</span><span class="view-item-information-value" id="viewItemAvailableDispense"></span></div>
                                </div>
                                <div class="view-item-information-column">
                                    <div class="view-item-information-row"><span class="view-item-information-label">Illness Category</span><span class="view-item-information-value" id="viewItemIllnessCategory"></span></div>
                                    <div class="view-item-information-row"><span class="view-item-information-label">Dispensing</span><span class="view-item-information-value" id="viewItemDispensing"></span></div>
                                    <div class="view-item-information-row"><span class="view-item-information-label">Batch Number</span><span class="view-item-information-value" id="viewItemBatchNumber"></span></div>
                                    <div class="view-item-information-row"><span class="view-item-information-label">Expiration Date</span><span class="view-item-information-value" id="viewItemExpiration"></span></div>
                                </div>
                            </div>
                        </div>
                    </section>
                    <section class="view-item-panel" id="viewItemHistoryPanel" role="tabpanel" aria-labelledby="viewItemHistoryTab" hidden>
                        <div class="view-item-heading view-item-history-heading">
                            <div>
                                <h4 class="view-item-name" id="viewItemHistoryName">Item name</h4>
                                <span class="view-item-stock-number" id="viewItemHistoryStockNumber"></span>
                            </div>
                            <span class="view-item-category" id="viewItemHistoryCategory">Category</span>
                        </div>
                        <div class="view-item-information view-item-history-shell">
                            <div class="view-item-history-toolbar">
                                <div class="view-item-history-title-group">
                                    <h4>Stock History</h4>
                                    <p>List of stock movements and inventory changes for this item.</p>
                                </div>
                                <div class="view-item-history-filters">
                                    <select id="viewItemHistoryFilter" aria-label="Filter transactions">
                                        <option value="all">All Transactions</option>
                                        <option value="initial">Initial Stock</option>
                                        <option value="stock_in">Stock In</option>
                                        <option value="issued">Issued</option>
                                        <option value="adjusted">Adjusted</option>
                                        <option value="details_updated">Details Updated</option>
                                        <option value="other">Other</option>
                                    </select>
                                    <label class="view-item-history-date">
                                        <span>From</span>
                                        <input id="viewItemHistoryFromDate" type="date" aria-label="From date">
                                    </label>
                                    <label class="view-item-history-date">
                                        <span>To</span>
                                        <input id="viewItemHistoryToDate" type="date" aria-label="To date">
                                    </label>
                                </div>
                            </div>
                            <div class="view-item-history-table-wrap">
                                <table class="view-item-history-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Date &amp; Time</th>
                                            <th scope="col">Action</th>
                                            <th scope="col">Quantity</th>
                                            <th scope="col">Stock Change</th>
                                            <th scope="col">Dispensed To</th>
                                            <th scope="col">Remarks</th>
                                            <th scope="col">Recorded By</th>
                                        </tr>
                                    </thead>
                                    <tbody id="viewItemHistoryRows"></tbody>
                                </table>
                            </div>
                            <div class="view-item-history-footer">
                                <span id="viewItemHistoryCount" aria-live="polite">Showing 0 of 0 records</span>
                                <nav class="view-item-history-pagination" aria-label="Stock history pages">
                                    <button type="button" id="viewItemHistoryPrevious" aria-label="Previous page" disabled>
                                        <x-outline-icon name="chevron-right" />
                                    </button>
                                    <span id="viewItemHistoryPage" aria-current="page">0</span>
                                    <button type="button" id="viewItemHistoryNext" aria-label="Next page" disabled>
                                        <x-outline-icon name="chevron-right" />
                                    </button>
                                </nav>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </div>

        <div id="historyModal" class="modal-overlay">
            <div class="modal-box">
                <div class="inventory-modal-head">
                    <div class="inventory-modal-head-main">
                        <div class="inventory-modal-title-row">
                            <span class="inventory-modal-title-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M3 12a9 9 0 1 0 3-6.7" />
                                    <path d="M3 4v5h5" />
                                    <path d="M12 7v5l3 2" />
                                </svg>
                            </span>
                            <h3 class="inventory-modal-title">Stock Movement History</h3>
                        </div>
                        <p class="inventory-modal-copy">Review item movement activity, stock changes, and related notes.</p>
                    </div>
                    <button type="button" class="inventory-btn-cancel inventory-modal-close" data-inventory-action="close-history" aria-label="Close history modal">
                        <x-outline-icon name="x-mark" />
                    </button>
                </div>
                <div class="inventory-modal-body">
                    <div class="history-summary-panel">
                        <div class="history-summary-title" id="historyItemName">Recent inventory activity.</div>
                        <div class="history-summary-copy">Quick totals for incoming stock, outgoing stock, and the current movement count.</div>
                        <div class="history-stat-bar">
                            <div class="history-stat-chip chip-in">
                                <span class="history-stat-chip-label">Total In</span>
                                <span class="history-stat-chip-value" id="historyTotalIn">+0</span>
                            </div>
                            <div class="history-stat-chip chip-out">
                                <span class="history-stat-chip-label">Total Out</span>
                                <span class="history-stat-chip-value" id="historyTotalOut">0</span>
                            </div>
                            <div class="history-stat-chip chip-net-pos" id="historyNetChip">
                                <span class="history-stat-chip-label">Net Change</span>
                                <span class="history-stat-chip-value" id="historyNetChange">0</span>
                            </div>
                            <div class="history-stat-chip chip-in inventory-history-movement-count">
                                <span class="history-stat-chip-label">Movements</span>
                                <span class="history-stat-chip-value" id="historyMovementCount">0</span>
                            </div>
                        </div>
                    </div>
                    <div id="historyList" class="inventory-history-list"></div>
                </div>
            </div>
        </div>
    @endif
    <dialog class="inventory-post-confirm-dialog" id="inventoryPostConfirmDialog" aria-labelledby="inventoryPostConfirmTitle" aria-describedby="inventoryPostConfirmCopy">
        <div class="inventory-post-confirm-card">
            <span class="inventory-post-confirm-icon" aria-hidden="true"><x-outline-icon name="exclamation-triangle" /></span>
            <h3 class="inventory-post-confirm-title" id="inventoryPostConfirmTitle">Confirm Inventory Action</h3>
            <p class="inventory-post-confirm-copy" id="inventoryPostConfirmCopy">Continue with this inventory action?</p>
            <div class="inventory-post-confirm-actions">
                <button type="button" id="inventoryPostConfirmCancel">Cancel</button>
                <button type="button" id="inventoryPostConfirmProceed">Confirm</button>
            </div>
        </div>
    </dialog>
@endsection

@push('scripts')
<script src="{{ asset('js/inventory-expiration.js') }}?v={{ filemtime(public_path('js/inventory-expiration.js')) }}" nonce="{{ request()->attributes->get('csp_nonce') }}"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    const itemModal = document.getElementById('itemModal');
    const inventoryImportModal = document.getElementById('inventoryImportModal');
    const inventoryImportManagerModal = document.getElementById('inventoryImportManagerModal');
    const inventoryImportDraftsModal = document.getElementById('inventoryImportDraftsModal');
    const inventoryImportReviewModal = document.getElementById('inventoryImportReviewModal');
    const inventoryImportAnalyzeForm = document.getElementById('inventoryImportAnalyzeForm');
    const inventoryImportAnalyzeBtn = document.getElementById('inventoryImportAnalyzeBtn');
    const restockModal = document.getElementById('restockModal');
    const historyModal = document.getElementById('historyModal');
    const viewItemModal = document.getElementById('viewItemModal');
    const viewItemTabButtons = Array.from(document.querySelectorAll('[data-view-item-tab]'));
    const viewItemHistoryRows = document.getElementById('viewItemHistoryRows');
    const viewItemHistoryFilter = document.getElementById('viewItemHistoryFilter');
    const viewItemHistoryFromDate = document.getElementById('viewItemHistoryFromDate');
    const viewItemHistoryToDate = document.getElementById('viewItemHistoryToDate');
    const viewItemHistoryCount = document.getElementById('viewItemHistoryCount');
    const viewItemHistoryPageLabel = document.getElementById('viewItemHistoryPage');
    const viewItemHistoryPrevious = document.getElementById('viewItemHistoryPrevious');
    const viewItemHistoryNext = document.getElementById('viewItemHistoryNext');
    let viewItemHistoryMovements = [];
    let viewItemHistoryPage = 1;
    const viewItemHistoryPageSize = 7;
    let viewItemHistoryActiveItemId = '';
    let viewItemHistoryLoadedItemId = '';
    let viewItemHistoryLoading = false;
    let viewItemHistoryError = '';
    let viewItemHistoryRequestId = 0;
    const itemForm = document.getElementById('itemForm');
    const restockForm = document.getElementById('restockForm');
    const medicineFields = document.getElementById('medicineFields');
    const medicineDispensingFields = document.getElementById('medicineDispensingFields');
    const medicineExpiryField = document.getElementById('medicineExpiryField');
    const medicineSelect = document.getElementById('iMedicineType');
    const unitInput = document.getElementById('iUnit');
    const dispensingUnitInput = document.getElementById('iDispensingUnit');
    const itemsPerUnitField = document.getElementById('itemsPerUnitField');
    const unitsPerStockUnitInput = document.getElementById('iUnitsPerStockUnit');
    const expDateInput = document.getElementById('iExpDate');
    const expDateHint = document.getElementById('iExpDateHint');
    const expirationPicker = window.InventoryExpirationPicker.create(medicineExpiryField);
    const highlightedRow = document.querySelector('.inventory-row-highlight');
    const highlightedExpiredRow = document.querySelector('.inventory-row-highlight-expired');
    const inventorySearchInput = document.getElementById('inventorySearchInput');
    const inventorySearchShell = document.getElementById('inventorySearchShell');
    const inventoryRows = Array.from(document.querySelectorAll('#inventoryTable tbody tr[data-inventory-row]'));
    const inventoryFilterToggle = document.getElementById('inventoryFilterToggle');
    const inventoryFilterMenu = document.getElementById('inventoryFilterMenu');
    const inventoryFilterItems = Array.from(document.querySelectorAll('.inventory-filter-pill'));
    const inventoryPagination = document.getElementById('inventoryTablePagination');
    const inventoryPaginationSummary = document.getElementById('inventoryPaginationSummary');
    const inventoryPaginationPrevious = document.getElementById('inventoryPaginationPrevious');
    const inventoryPaginationNext = document.getElementById('inventoryPaginationNext');
    const inventoryPaginationPages = document.getElementById('inventoryPaginationPages');
    const inventoryPageSize = document.getElementById('inventoryPageSize');
    const inventoryPageSizeTrigger = document.getElementById('inventoryPageSizeTrigger');
    const inventoryPageSizeLabel = document.getElementById('inventoryPageSizeLabel');
    const inventoryPageSizeOptions = Array.from(document.querySelectorAll('[data-inventory-page-size]'));
    let activeInventoryFilter = 'all';
    let activeMedicineTypeFilter = 'all';
    let currentInventoryPage = 1;
    let currentInventoryPageSize = '20';

    const highlightedInventoryIndex = inventoryRows.findIndex(function(row) {
        return row === highlightedRow || row === highlightedExpiredRow;
    });

    if (highlightedInventoryIndex >= 0) {
        currentInventoryPage = Math.floor(highlightedInventoryIndex / 20) + 1;
    }
    const categorySelect = document.getElementById('iCategory');
    const categoryWrap = document.getElementById('inventoryCategoryWrap');
    const categoryDisplay = document.getElementById('inventoryCategoryDisplay');
    const categoryOptions = Array.from(categoryWrap.querySelectorAll('.inventory-category-option'));
    const supplyUsageSelect = document.getElementById('iConsultationIssuable');
    const supplyUsageWrap = document.getElementById('inventorySupplyUsageWrap');
    const supplyUsageDisplay = document.getElementById('inventorySupplyUsageDisplay');
    const supplyUsageOptions = Array.from(supplyUsageWrap.querySelectorAll('.inventory-supply-usage-option'));
    const stockNumberInput = document.getElementById('iStockNumber');
    const inventoryQuantityInput = document.getElementById('iQty');
    const consumedQuantityInput = document.getElementById('iConsumedQuantity');
    const availablePreview = document.getElementById('iAvailablePreview');
    const updateAvailablePreview = () => {
        if (!availablePreview) return;
        const total = Math.max(0, Number(inventoryQuantityInput?.value) || 0);
        const consumed = Math.max(0, Number(consumedQuantityInput?.value) || 0);
        inventoryQuantityInput?.setCustomValidity(consumed > total ? 'Consumed stock cannot exceed the total stock.' : '');
        availablePreview.textContent = `Available after consumption: ${Math.max(0, total - consumed)}`;
    };
    inventoryQuantityInput?.addEventListener('input', updateAvailablePreview);
    consumedQuantityInput?.addEventListener('input', updateAvailablePreview);
    const medicineTypeWrap = document.getElementById('inventoryMedicineTypeWrap');
    const medicineTypeDisplay = document.getElementById('inventoryMedicineTypeDisplay');
    const medicineTypeMenu = document.getElementById('inventoryMedicineTypeMenu');
    const medicineTypeSearch = document.getElementById('inventoryMedicineTypeSearch');
    let medicineTypeOptions = Array.from(document.querySelectorAll('.inventory-medicine-type-option'));
    const medicineTypeEmpty = document.getElementById('inventoryMedicineTypeEmpty');
    const inventoryMedicineTypeBar = document.getElementById('inventoryMedicineTypeBar');
    const inventoryMedicineTypeItems = Array.from(document.querySelectorAll('.inventory-subfilter-pill'));
    const medicineTypeCustomWrap = document.getElementById('medicineTypeCustomWrap');
    const medicineTypeCustomInput = document.getElementById('iMedicineTypeCustom');
    const medicineTypeMenuHome = medicineTypeMenu ? medicineTypeMenu.parentElement : null;
    const unitSelect = document.getElementById('iUnit');
    const unitWrap = document.getElementById('inventoryUnitWrap');
    const unitDisplay = document.getElementById('inventoryUnitDisplay');
    const unitMenu = document.getElementById('inventoryUnitMenu');
    const unitSearch = document.getElementById('inventoryUnitSearch');
    let unitOptions = Array.from(document.querySelectorAll('.inventory-unit-option'));
    const unitEmpty = document.getElementById('inventoryUnitEmpty');
    const unitMenuHome = unitMenu ? unitMenu.parentElement : null;
    const dispensingUnitSelect = document.getElementById('iDispensingUnit');
    const dispensingUnitWrap = document.getElementById('inventoryDispensingUnitWrap');
    const dispensingUnitDisplay = document.getElementById('inventoryDispensingUnitDisplay');
    const dispensingUnitMenu = document.getElementById('inventoryDispensingUnitMenu');
    const dispensingUnitSearch = document.getElementById('inventoryDispensingUnitSearch');
    let dispensingUnitOptions = Array.from(document.querySelectorAll('.inventory-dispensing-unit-option'));
    const dispensingUnitEmpty = document.getElementById('inventoryDispensingUnitEmpty');
    const dispensingUnitMenuHome = dispensingUnitMenu ? dispensingUnitMenu.parentElement : null;

    function appendInventoryUnit(select, value, label) {
        if (!select || !value || Array.from(select.options).some(option => option.value === value)) return;
        let group = select.querySelector('optgroup[data-added-units]');
        if (!group) {
            group = document.createElement('optgroup');
            group.label = 'Additional Units';
            group.dataset.addedUnits = 'true';
            select.appendChild(group);
        }
        group.appendChild(new Option(label || value, value));
    }

    function appendInventoryUnitButton(menu, value, label, dispensing = false) {
        if (!menu) return;
        const className = dispensing ? 'inventory-dispensing-unit-option' : 'inventory-unit-option';
        const valueKey = dispensing ? 'dispensingUnitValue' : 'unitValue';
        if (Array.from(menu.querySelectorAll(`.${className}`)).some(button => button.dataset[valueKey] === value)) return;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = className;
        button.dataset[valueKey] = value;
        button.dataset[dispensing ? 'dispensingUnitName' : 'unitName'] = `${label} ${value}`.toLowerCase();
        button.textContent = label || value;
        menu.querySelector(dispensing ? '.inventory-dispensing-unit-options' : '.inventory-unit-options')?.appendChild(button);
        unitOptions = Array.from(document.querySelectorAll('.inventory-unit-option'));
        dispensingUnitOptions = Array.from(document.querySelectorAll('.inventory-dispensing-unit-option'));
    }

    const inventoryUnitDialog = document.getElementById('inventoryUnitDialog');
    const inventoryUnitForm = document.getElementById('inventoryUnitForm');
    const inventoryUnitName = document.getElementById('inventoryUnitName');
    const inventoryUnitError = document.getElementById('inventoryUnitError');
    const inventoryUnitSave = document.getElementById('inventoryUnitSave');
    let inventoryUnitTarget = null;
    let inventoryUnitReturnFocus = null;
    let savingInventoryUnit = false;

    document.addEventListener('click', function(event) {
        const trigger = event.target.closest('[data-add-inventory-unit]');
        if (!trigger || !inventoryUnitDialog) return;
        inventoryUnitTarget = document.getElementById(trigger.dataset.addInventoryUnit);
        inventoryUnitReturnFocus = inventoryUnitTarget === unitSelect ? unitDisplay :
            inventoryUnitTarget === dispensingUnitSelect ? dispensingUnitDisplay : inventoryUnitTarget;
        inventoryUnitName.value = inventoryUnitTarget === unitSelect ? unitSearch.value.trim() :
            inventoryUnitTarget === dispensingUnitSelect ? dispensingUnitSearch.value.trim() : '';
        inventoryUnitError.hidden = true;
        inventoryUnitName.removeAttribute('aria-invalid');
        setUnitOpenState(false);
        setDispensingUnitOpenState(false);
        inventoryUnitDialog.showModal();
        inventoryUnitName.focus();
    });
    inventoryUnitDialog?.querySelectorAll('[data-close-unit-dialog]').forEach(button => {
        button.addEventListener('click', () => { if (!savingInventoryUnit) inventoryUnitDialog.close(); });
    });
    inventoryUnitDialog?.addEventListener('cancel', event => { if (savingInventoryUnit) event.preventDefault(); });
    inventoryUnitDialog?.addEventListener('close', () => inventoryUnitReturnFocus?.focus({preventScroll: true}));
    inventoryUnitForm?.addEventListener('submit', async function(event) {
        event.preventDefault();
        event.stopPropagation();
        if (savingInventoryUnit) return;
        savingInventoryUnit = true;
        inventoryUnitError.hidden = true;
        inventoryUnitSave.textContent = 'Saving...';
        inventoryUnitDialog.querySelectorAll('button').forEach(button => { button.disabled = true; });
        try {
            const response = await fetch(inventoryUnitForm.action, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': inventoryUnitForm.elements._token.value},
                body: JSON.stringify({name: inventoryUnitName.value.trim()}),
            });
            const result = await response.json().catch(() => null);
            if (!response.ok) {
                throw new Error(result?.errors?.name?.[0] ||
                    (response.status === 419 ? 'Your session expired. Refresh the page before saving.' :
                    response.status === 403 ? 'You do not have permission to add units.' :
                    response.status === 422 ? 'Enter a valid unit name.' : 'Could not save the unit. Please try again.'));
            }
            if (!result?.unit?.value || !result.unit.label) throw new Error('Could not confirm the saved unit. Refresh the page to check the unit list.');
            const unit = result.unit;
            document.querySelectorAll('[data-inventory-unit-select]').forEach(select => appendInventoryUnit(select, unit.value, unit.label));
            appendInventoryUnitButton(unitMenu, unit.value, unit.label);
            appendInventoryUnitButton(dispensingUnitMenu, unit.value, unit.label, true);
            if (inventoryUnitTarget) {
                inventoryUnitTarget.value = unit.value;
                inventoryUnitTarget.dispatchEvent(new Event('change', {bubbles: true}));
            }
            syncUnitDisplay();
            syncDispensingUnitDisplay();
            inventoryUnitDialog.close();
        } catch (error) {
            inventoryUnitError.textContent = error instanceof TypeError ? 'Could not connect to the server. Please try again.' : error.message;
            inventoryUnitError.hidden = false;
            inventoryUnitName.setAttribute('aria-invalid', 'true');
            inventoryUnitName.focus();
        } finally {
            savingInventoryUnit = false;
            inventoryUnitSave.textContent = 'Save';
            inventoryUnitDialog.querySelectorAll('button').forEach(button => { button.disabled = false; });
        }
    });
    const inventoryMedicineTypeDialog = document.getElementById('inventoryMedicineTypeDialog');
    const inventoryMedicineTypeForm = document.getElementById('inventoryMedicineTypeForm');
    const inventoryMedicineTypeName = document.getElementById('inventoryMedicineTypeName');
    const inventoryMedicineTypeError = document.getElementById('inventoryMedicineTypeError');
    const inventoryMedicineTypeSave = document.getElementById('inventoryMedicineTypeSave');
    let savingInventoryMedicineType = false;

    document.getElementById('inventoryAddMedicineTypeBtn')?.addEventListener('click', function() {
        inventoryMedicineTypeName.value = medicineTypeSearch.value.trim();
        inventoryMedicineTypeName.removeAttribute('aria-invalid');
        inventoryMedicineTypeError.hidden = true;
        setMedicineTypeOpenState(false);
        inventoryMedicineTypeDialog.showModal();
        inventoryMedicineTypeName.focus();
    });
    inventoryMedicineTypeDialog?.querySelectorAll('[data-close-medicine-type-dialog]').forEach(button => {
        button.addEventListener('click', () => { if (!savingInventoryMedicineType) inventoryMedicineTypeDialog.close(); });
    });
    inventoryMedicineTypeDialog?.addEventListener('cancel', event => { if (savingInventoryMedicineType) event.preventDefault(); });
    inventoryMedicineTypeDialog?.addEventListener('close', () => medicineTypeDisplay?.focus({preventScroll: true}));
    inventoryMedicineTypeForm?.addEventListener('submit', async function(event) {
        event.preventDefault();
        event.stopPropagation();
        if (savingInventoryMedicineType) return;
        savingInventoryMedicineType = true;
        inventoryMedicineTypeError.hidden = true;
        inventoryMedicineTypeSave.textContent = 'Saving...';
        inventoryMedicineTypeDialog.querySelectorAll('button').forEach(button => { button.disabled = true; });
        try {
            const response = await fetch(inventoryMedicineTypeForm.action, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': inventoryMedicineTypeForm.elements._token.value},
                body: JSON.stringify({name: inventoryMedicineTypeName.value.trim()}),
            });
            const result = await response.json().catch(() => null);
            if (!response.ok) {
                throw new Error(result?.errors?.name?.[0] ||
                    (response.status === 419 ? 'Your session expired. Refresh the page before saving.' :
                    response.status === 403 ? 'You do not have permission to add medicine types.' :
                    'Could not save the medicine type. Please try again.'));
            }
            const type = result?.medicine_type;
            if (!type?.value || !type.label) throw new Error('Could not confirm the saved medicine type. Refresh the page to check the list.');
            const value = String(type.value);
            let option = Array.from(medicineSelect.options).find(option => option.value === value ||
                (option.value !== '__custom__' && option.text.trim().toLowerCase() === type.label.trim().toLowerCase()));
            const oldValue = option?.value;
            if (!option) {
                option = new Option(type.label, value);
                medicineSelect.appendChild(option);
            } else {
                option.value = value;
                option.text = type.label;
            }
            let button = medicineTypeOptions.find(button => button.dataset.medicineTypeValue === value ||
                (oldValue && button.dataset.medicineTypeValue === oldValue));
            if (!button) {
                button = document.createElement('button');
                button.type = 'button';
                button.className = 'inventory-medicine-type-option';
                medicineTypeMenu.querySelector('.inventory-medicine-type-options').appendChild(button);
            }
            button.dataset.medicineTypeValue = value;
            button.dataset.medicineTypeName = type.label.toLowerCase();
            button.textContent = type.label;
            medicineTypeOptions = Array.from(document.querySelectorAll('.inventory-medicine-type-option'));
            medicineSelect.value = value;
            medicineSelect.dispatchEvent(new Event('change', {bubbles: true}));
            syncMedicineTypeDisplay();
            inventoryMedicineTypeDialog.close();
        } catch (error) {
            inventoryMedicineTypeError.textContent = error instanceof TypeError ? 'Could not connect to the server. Please try again.' : error.message;
            inventoryMedicineTypeError.hidden = false;
            inventoryMedicineTypeName.setAttribute('aria-invalid', 'true');
            inventoryMedicineTypeName.focus();
        } finally {
            savingInventoryMedicineType = false;
            inventoryMedicineTypeSave.textContent = 'Save';
            inventoryMedicineTypeDialog.querySelectorAll('button').forEach(button => { button.disabled = false; });
        }
    });
    const restockQuantityInput = document.getElementById('restockQuantity');
    const restockCurrentStockDisplay = document.getElementById('restockCurrentStock');
    const restockPreviewLine = document.getElementById('restockPreviewLine');
    const issueModal = document.getElementById('issueModal');
    const issueForm = document.getElementById('issueForm');
    const issueQuantityInput = document.getElementById('issueQuantity');
    const issueCurrentStockDisplay = document.getElementById('issueCurrentStock');
    const issuePreviewLine = document.getElementById('issuePreviewLine');
    const issueSubmitBtn = document.getElementById('issueSubmitBtn');
    const issueQuantityNote = document.getElementById('issueQuantityNote');
    const issueRequestToken = document.getElementById('issueRequestToken');
    const issueReasonSelect = document.getElementById('issueReason');
    const issueReasonWrap = document.getElementById('issueReasonWrap');
    const issueReasonDisplay = document.getElementById('issueReasonDisplay');
    const issueReasonDisplayText = issueReasonDisplay ? issueReasonDisplay.querySelector('span') : null;
    const issueReasonOptions = Array.from(document.querySelectorAll('.issue-reason-option'));
    const historyMovementCount = document.getElementById('historyMovementCount');
    const historyNetChange = document.getElementById('historyNetChange');
    const historyList = document.getElementById('historyList');
    let restockCurrentQuantity = 0;
    let restockCurrentUnit = 'pcs';
    let issueCurrentQuantity = 0;
    let issueCurrentUnit = 'pcs';
    let issueFormSubmitting = false;
    let issueConversionReady = true;

    function formatInventoryNumber(value) {
        const rounded = Math.round((Number(value) + Number.EPSILON) * 100) / 100;
        return Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
    }

    function localIsoDate() {
        const now = new Date();
        const localTime = new Date(now.getTime() - (now.getTimezoneOffset() * 60000));
        return localTime.toISOString().split('T')[0];
    }

    function createIssueRequestToken() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }

        const bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, function(byte) {
            return byte.toString(16).padStart(2, '0');
        }).join('');

        return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
    }

    function updateRestockPreview() {
        if (!restockCurrentStockDisplay || !restockPreviewLine || !restockQuantityInput) return;
        const added = Number(restockQuantityInput.value) || 0;
        const newQty = restockCurrentQuantity + added;
        restockCurrentStockDisplay.textContent = `${restockCurrentQuantity} ${restockCurrentUnit}`;
        restockPreviewLine.textContent = added > 0
            ? `${newQty} ${restockCurrentUnit}`
            : '—';
    }

    if (restockQuantityInput) {
        restockQuantityInput.addEventListener('input', updateRestockPreview);
    }

    function updateIssuePreview() {
        if (!issueCurrentStockDisplay || !issuePreviewLine || !issueQuantityInput) return;
        const requested = Number(issueQuantityInput.value) || 0;
        const isTooHigh = requested > issueCurrentQuantity;
        const newQty = Math.max(0, issueCurrentQuantity - requested);

        issueCurrentStockDisplay.textContent = `${formatInventoryNumber(issueCurrentQuantity)} ${issueCurrentUnit}`;
        issuePreviewLine.textContent = requested > 0 && !isTooHigh
            ? `${formatInventoryNumber(newQty)} ${issueCurrentUnit}`
            : '-';

        issueQuantityInput.setCustomValidity(isTooHigh ? 'Quantity to issue cannot exceed available stock.' : '');
        if (issueQuantityNote) {
            issueQuantityNote.textContent = isTooHigh
                ? `Only ${formatInventoryNumber(issueCurrentQuantity)} ${issueCurrentUnit} available.`
                : `Maximum available: ${formatInventoryNumber(issueCurrentQuantity)} ${issueCurrentUnit}.`;
            issueQuantityNote.style.color = isTooHigh ? '#b91c1c' : '';
        }
        if (issueSubmitBtn) {
            issueSubmitBtn.disabled = !issueConversionReady || issueFormSubmitting || requested <= 0;
        }
    }

    if (issueQuantityInput) {
        issueQuantityInput.addEventListener('input', updateIssuePreview);
        issueQuantityInput.addEventListener('invalid', function(event) {
            if (!issueQuantityInput.validity.rangeOverflow && !issueQuantityInput.validity.customError) return;

            event.preventDefault();
            window.showAdminToast(
                'error',
                `You can issue at most ${formatInventoryNumber(issueCurrentQuantity)} ${issueCurrentUnit}. Reduce the quantity and try again.`,
                'Quantity exceeds available stock'
            );
        });
    }

    if (issueForm) {
        issueForm.addEventListener('submit', function(event) {
            if (issueFormSubmitting) {
                event.preventDefault();
                return;
            }

            issueFormSubmitting = true;
            if (issueSubmitBtn) {
                issueSubmitBtn.disabled = true;
                issueSubmitBtn.textContent = 'Saving...';
            }
        });
    }

    function syncIssueReasonDisplay() {
        if (!issueReasonSelect || !issueReasonDisplayText) return;

        const selectedOption = issueReasonSelect.options[issueReasonSelect.selectedIndex];
        issueReasonDisplayText.textContent = selectedOption ? selectedOption.text : 'Select a reason';

        issueReasonOptions.forEach(function(option) {
            const isSelected = option.dataset.issueReasonValue === issueReasonSelect.value;
            option.classList.toggle('is-selected', isSelected);
            option.setAttribute('aria-selected', isSelected ? 'true' : 'false');
        });
    }

    function setIssueReasonOpenState(isOpen) {
        if (!issueReasonWrap || !issueReasonDisplay) return;

        issueReasonWrap.classList.toggle('is-open', isOpen);
        issueReasonDisplay.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    }

    if (issueReasonDisplay && issueReasonSelect) {
        issueReasonDisplay.addEventListener('click', function(event) {
            event.preventDefault();
            setIssueReasonOpenState(!issueReasonWrap.classList.contains('is-open'));
        });

        issueReasonOptions.forEach(function(option) {
            option.addEventListener('click', function(event) {
                event.preventDefault();
                issueReasonSelect.value = option.dataset.issueReasonValue || 'Dispensed to Patient';
                issueReasonSelect.dispatchEvent(new Event('change', { bubbles: true }));
                syncIssueReasonDisplay();
                setIssueReasonOpenState(false);
                issueReasonDisplay.focus();
            });
        });

        issueReasonSelect.addEventListener('change', syncIssueReasonDisplay);

        document.addEventListener('click', function(event) {
            if (issueReasonWrap && !issueReasonWrap.contains(event.target)) {
                setIssueReasonOpenState(false);
            }
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && issueReasonWrap.classList.contains('is-open')) {
                setIssueReasonOpenState(false);
                issueReasonDisplay.focus();
            }
        });

        syncIssueReasonDisplay();
    }

    function syncCategoryDisplay() {
        if (!categorySelect || !categoryDisplay) return;

        const selectedOption = categorySelect.options[categorySelect.selectedIndex];
        categoryDisplay.textContent = selectedOption ? selectedOption.text : 'Select category';

        categoryOptions.forEach(function(option) {
            option.classList.toggle('is-selected', option.dataset.categoryValue === categorySelect.value);
        });
    }

    function setCategoryOpenState(isOpen) {
        if (!categoryWrap || !categoryDisplay) return;

        categoryWrap.classList.toggle('is-open', isOpen);
        categoryDisplay.classList.toggle('is-open', isOpen);
        categoryDisplay.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    }

    function syncSupplyUsageDisplay() {
        const selectedOption = supplyUsageSelect.options[supplyUsageSelect.selectedIndex];
        supplyUsageDisplay.textContent = selectedOption ? selectedOption.text : 'Select supply usage';
        supplyUsageOptions.forEach(function(option) {
            const selected = option.dataset.supplyUsageValue === supplyUsageSelect.value;
            option.classList.toggle('is-selected', selected);
            option.setAttribute('aria-selected', selected ? 'true' : 'false');
        });
    }

    function setSupplyUsageOpenState(isOpen) {
        supplyUsageWrap.classList.toggle('is-open', isOpen);
        supplyUsageDisplay.classList.toggle('is-open', isOpen);
        supplyUsageDisplay.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    }

    function syncMedicineTypeDisplay() {
        if (!medicineSelect || !medicineTypeDisplay) return;

        const selectedOption = medicineSelect.options[medicineSelect.selectedIndex];
        const isCustom = medicineSelect.value === '__custom__';
        const selectedText = isCustom
            ? (medicineTypeCustomInput && medicineTypeCustomInput.value.trim() ? medicineTypeCustomInput.value.trim() : 'Add new medicine type')
            : (selectedOption && selectedOption.value ? selectedOption.text : 'Select medicine type');
        medicineTypeDisplay.textContent = selectedText;

        medicineTypeOptions.forEach(function(option) {
            option.classList.toggle('is-selected', option.dataset.medicineTypeValue === medicineSelect.value);
        });
        if (medicineTypeCustomWrap) {
            medicineTypeCustomWrap.style.display = isCustom ? 'block' : 'none';
        }
        if (medicineTypeCustomInput) {
            medicineTypeCustomInput.required = isCustom;
            if (!isCustom) {
                medicineTypeCustomInput.value = '';
            }
        }
    }

    function syncMedicineTypeCustom() {
        if (!medicineSelect || !medicineTypeDisplay || !medicineTypeCustomInput) return;
        if (medicineSelect.value === '__custom__') {
            medicineTypeDisplay.textContent = medicineTypeCustomInput.value.trim() || 'Add new medicine type';
        }
    }

    function setMedicineTypeOpenState(isOpen) {
        if (!medicineTypeWrap || !medicineTypeDisplay) return;

        medicineTypeWrap.classList.toggle('is-open', isOpen);
        medicineTypeDisplay.classList.toggle('is-open', isOpen);
        medicineTypeDisplay.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        if (medicineTypeMenu) {
            medicineTypeMenu.classList.toggle('is-open', isOpen);
        }

        if (isOpen && medicineTypeSearch) {
            if (medicineTypeMenu && medicineTypeMenu.parentElement !== document.body) {
                document.body.appendChild(medicineTypeMenu);
            }
            positionMedicineTypeMenu();
            medicineTypeSearch.value = '';
            filterMedicineTypeOptions('');
            setTimeout(function() {
                positionMedicineTypeMenu();
                medicineTypeSearch.focus();
            }, 0);
        } else if (medicineTypeMenu) {
            medicineTypeMenu.style.left = '';
            medicineTypeMenu.style.top = '';
            medicineTypeMenu.style.width = '';
            medicineTypeMenu.style.maxHeight = '';
            if (medicineTypeMenuHome && medicineTypeMenu.parentElement !== medicineTypeMenuHome) {
                medicineTypeMenuHome.appendChild(medicineTypeMenu);
            }
        }
    }

    function syncUnitDisplay() {
        if (!unitSelect || !unitDisplay) return;

        const selectedOption = unitSelect.options[unitSelect.selectedIndex];
        unitDisplay.textContent = selectedOption && selectedOption.value ? selectedOption.text : 'Select unit';

        unitOptions.forEach(function(option) {
            option.classList.toggle('is-selected', option.dataset.unitValue === unitSelect.value);
        });
    }

    function setUnitOpenState(isOpen) {
        if (!unitWrap || !unitDisplay) return;

        unitWrap.classList.toggle('is-open', isOpen);
        unitDisplay.classList.toggle('is-open', isOpen);
        unitDisplay.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        if (unitMenu) {
            unitMenu.classList.toggle('is-open', isOpen);
        }

        if (isOpen && unitSearch) {
            if (unitMenu && unitMenu.parentElement !== document.body) {
                document.body.appendChild(unitMenu);
            }
            positionUnitMenu();
            unitSearch.value = '';
            filterUnitOptions('');
            setTimeout(function() {
                positionUnitMenu();
                unitSearch.focus();
            }, 0);
        } else if (unitMenu) {
            unitMenu.style.left = '';
            unitMenu.style.top = '';
            unitMenu.style.width = '';
            unitMenu.style.maxHeight = '';
            if (unitMenuHome && unitMenu.parentElement !== unitMenuHome) {
                unitMenuHome.appendChild(unitMenu);
            }
        }
    }

    function positionUnitMenu() {
        if (!unitDisplay || !unitMenu || !unitWrap.classList.contains('is-open')) return;

        const triggerRect = unitDisplay.getBoundingClientRect();
        const viewportPadding = 12;
        const menuGap = 6;
        const width = Math.min(triggerRect.width, window.innerWidth - (viewportPadding * 2));
        const left = Math.min(Math.max(triggerRect.left, viewportPadding), window.innerWidth - width - viewportPadding);
        const spaceBelow = window.innerHeight - triggerRect.bottom - viewportPadding - menuGap;
        const spaceAbove = triggerRect.top - viewportPadding - menuGap;
        const openUpward = spaceBelow < 240 && spaceAbove > spaceBelow;
        const availableHeight = openUpward ? spaceAbove : spaceBelow;
        const maxHeight = Math.max(180, Math.min(420, availableHeight));
        const top = openUpward
            ? Math.max(viewportPadding, triggerRect.top - menuGap - maxHeight)
            : triggerRect.bottom + menuGap;

        unitMenu.style.left = `${left}px`;
        unitMenu.style.width = `${width}px`;
        unitMenu.style.maxHeight = `${maxHeight}px`;
        unitMenu.style.top = `${top}px`;
    }

    function filterUnitOptions(query) {
        const normalizedQuery = String(query || '').trim().toLowerCase();
        let visibleCount = 0;

        unitOptions.forEach(function(option) {
            const searchableName = option.dataset.unitName || option.textContent.toLowerCase();
            const isVisible = searchableName.includes(normalizedQuery);

            option.style.display = isVisible ? '' : 'none';
            if (isVisible) {
                visibleCount += 1;
            }
        });

        if (unitMenu) {
            unitMenu.classList.toggle('is-filter-empty', visibleCount === 0);
        }

        if (unitEmpty) {
            unitEmpty.style.display = visibleCount === 0 ? 'block' : '';
        }
    }

    function syncDispensingUnitDisplay() {
        if (!dispensingUnitSelect || !dispensingUnitDisplay) return;

        const selectedOption = dispensingUnitSelect.options[dispensingUnitSelect.selectedIndex];
        dispensingUnitDisplay.textContent = selectedOption && selectedOption.value ? selectedOption.text : 'Select dispensing unit';

        dispensingUnitOptions.forEach(function(option) {
            option.classList.toggle('is-selected', option.dataset.dispensingUnitValue === dispensingUnitSelect.value);
        });
    }

    function setDispensingUnitOpenState(isOpen) {
        if (!dispensingUnitWrap || !dispensingUnitDisplay) return;

        dispensingUnitWrap.classList.toggle('is-open', isOpen);
        dispensingUnitDisplay.classList.toggle('is-open', isOpen);
        dispensingUnitDisplay.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        if (dispensingUnitMenu) {
            dispensingUnitMenu.classList.toggle('is-open', isOpen);
        }

        if (isOpen && dispensingUnitSearch) {
            if (dispensingUnitMenu && dispensingUnitMenu.parentElement !== document.body) {
                document.body.appendChild(dispensingUnitMenu);
            }
            positionDispensingUnitMenu();
            dispensingUnitSearch.value = '';
            filterDispensingUnitOptions('');
            setTimeout(function() {
                positionDispensingUnitMenu();
                dispensingUnitSearch.focus();
            }, 0);
        } else if (dispensingUnitMenu) {
            dispensingUnitMenu.style.left = '';
            dispensingUnitMenu.style.top = '';
            dispensingUnitMenu.style.width = '';
            dispensingUnitMenu.style.maxHeight = '';
            if (dispensingUnitMenuHome && dispensingUnitMenu.parentElement !== dispensingUnitMenuHome) {
                dispensingUnitMenuHome.appendChild(dispensingUnitMenu);
            }
        }
    }

    function positionDispensingUnitMenu() {
        if (!dispensingUnitDisplay || !dispensingUnitMenu || !dispensingUnitWrap.classList.contains('is-open')) return;

        const triggerRect = dispensingUnitDisplay.getBoundingClientRect();
        const viewportPadding = 12;
        const menuGap = 6;
        const width = Math.min(triggerRect.width, window.innerWidth - (viewportPadding * 2));
        const left = Math.min(Math.max(triggerRect.left, viewportPadding), window.innerWidth - width - viewportPadding);
        const spaceBelow = window.innerHeight - triggerRect.bottom - viewportPadding - menuGap;
        const spaceAbove = triggerRect.top - viewportPadding - menuGap;
        const openUpward = spaceBelow < 240 && spaceAbove > spaceBelow;
        const availableHeight = openUpward ? spaceAbove : spaceBelow;
        const maxHeight = Math.max(180, Math.min(420, availableHeight));
        const top = openUpward
            ? Math.max(viewportPadding, triggerRect.top - menuGap - maxHeight)
            : triggerRect.bottom + menuGap;

        dispensingUnitMenu.style.left = `${left}px`;
        dispensingUnitMenu.style.width = `${width}px`;
        dispensingUnitMenu.style.maxHeight = `${maxHeight}px`;
        dispensingUnitMenu.style.top = `${top}px`;
    }

    function filterDispensingUnitOptions(query) {
        const normalizedQuery = String(query || '').trim().toLowerCase();
        let visibleCount = 0;

        dispensingUnitOptions.forEach(function(option) {
            const searchableName = option.dataset.dispensingUnitName || option.textContent.toLowerCase();
            const isVisible = searchableName.includes(normalizedQuery);

            option.style.display = isVisible ? '' : 'none';
            if (isVisible) {
                visibleCount += 1;
            }
        });

        if (dispensingUnitMenu) {
            dispensingUnitMenu.classList.toggle('is-filter-empty', visibleCount === 0);
        }

        if (dispensingUnitEmpty) {
            dispensingUnitEmpty.style.display = visibleCount === 0 ? 'block' : '';
        }
    }

    function positionMedicineTypeMenu() {
        if (!medicineTypeDisplay || !medicineTypeMenu || !medicineTypeWrap.classList.contains('is-open')) return;

        const triggerRect = medicineTypeDisplay.getBoundingClientRect();
        const viewportPadding = 12;
        const menuGap = 6;
        const width = Math.min(triggerRect.width, window.innerWidth - (viewportPadding * 2));
        const left = Math.min(Math.max(triggerRect.left, viewportPadding), window.innerWidth - width - viewportPadding);
        const spaceBelow = window.innerHeight - triggerRect.bottom - viewportPadding - menuGap;
        const spaceAbove = triggerRect.top - viewportPadding - menuGap;
        const openUpward = spaceBelow < 240 && spaceAbove > spaceBelow;
        const availableHeight = openUpward ? spaceAbove : spaceBelow;
        const maxHeight = Math.max(180, Math.min(420, availableHeight));
        const top = openUpward
            ? Math.max(viewportPadding, triggerRect.top - menuGap - maxHeight)
            : triggerRect.bottom + menuGap;

        medicineTypeMenu.style.left = `${left}px`;
        medicineTypeMenu.style.width = `${width}px`;
        medicineTypeMenu.style.maxHeight = `${maxHeight}px`;
        medicineTypeMenu.style.top = `${top}px`;
    }

    function filterMedicineTypeOptions(query) {
        const normalizedQuery = String(query || '').trim().toLowerCase();
        let visibleCount = 0;

        medicineTypeOptions.forEach(function(option) {
            const searchableName = option.dataset.medicineTypeName || option.textContent.toLowerCase();
            const isVisible = searchableName.includes(normalizedQuery);

            option.style.display = isVisible ? '' : 'none';
            if (isVisible) {
                visibleCount += 1;
            }
        });

        if (medicineTypeMenu) {
            medicineTypeMenu.classList.toggle('is-filter-empty', visibleCount === 0);
        }

        if (medicineTypeEmpty) {
            medicineTypeEmpty.style.display = visibleCount === 0 ? 'block' : '';
        }
    }

    function toggleDispensingFields() {
        if (!medicineDispensingFields) return;

        const unitValue = String(document.getElementById('iUnit').value || '').trim().toLowerCase();
        const shouldHideDispensing = unitValue === 'pcs';

        if (shouldHideDispensing) {
            medicineDispensingFields.style.display = 'none';
            if (itemsPerUnitField) {
                itemsPerUnitField.style.display = 'none';
            }
            if (dispensingUnitInput) {
                dispensingUnitInput.value = '';
                syncDispensingUnitDisplay();
            }
            if (unitsPerStockUnitInput) {
                unitsPerStockUnitInput.value = '';
            }
            return;
        }

        syncDirectDispensingUnit();
        const category = categorySelect.value;
        medicineDispensingFields.style.display = category === 'Medicine' || category === 'Supplies' ? 'block' : 'none';
        if (itemsPerUnitField) {
            itemsPerUnitField.style.display = category === 'Medicine' || category === 'Supplies' ? 'flex' : 'none';
        }
    }

    function syncDirectDispensingUnit() {
        if (!unitInput || !dispensingUnitInput || !unitsPerStockUnitInput) return;

        const stockUnit = unitInput.value.trim().toLowerCase();
        const dispensingUnit = dispensingUnitInput.value.trim().toLowerCase();
        const directMatch = dispensingUnit !== '' && dispensingUnit === stockUnit;
        unitsPerStockUnitInput.readOnly = directMatch;
        if (directMatch) {
            unitsPerStockUnitInput.value = '1';
        }
    }

    function toggleMedicineFields() {
        const category = categorySelect.value;
        document.querySelectorAll('#itemModal [data-inventory-category-icon] svg').forEach(function(icon) {
            icon.toggleAttribute('hidden', icon.dataset.inventoryIconCategory !== (category === 'Medicine' ? 'Medicine' : 'other'));
        });
        const supportsExpiry = category === 'Medicine' || category === 'Supplies';
        document.getElementById('supplyUsageField').style.display = category === 'Supplies' ? 'block' : 'none';
        if (category !== 'Supplies') setSupplyUsageOpenState(false);
        syncCategoryDisplay();
        medicineExpiryField.style.display = supportsExpiry ? 'block' : 'none';
        expirationPicker?.setSupported(supportsExpiry);
        if (expDateHint) {
            expDateHint.hidden = true;
        }

        if (category === 'Medicine') {
            medicineFields.style.display = 'block';
            medicineSelect.setAttribute('required', 'required');
            toggleDispensingFields();
        } else {
            medicineFields.style.display = 'none';
            medicineSelect.removeAttribute('required');
            expDateInput.removeAttribute('required');
            medicineSelect.value = ''; 
            syncMedicineTypeDisplay();
            if (category !== 'Supplies') {
                if (dispensingUnitInput) {
                    dispensingUnitInput.value = '';
                    syncDispensingUnitDisplay();
                }
                if (unitsPerStockUnitInput) {
                    unitsPerStockUnitInput.value = '';
                }
            }
            if (!supportsExpiry) {
                expDateInput.value = '';
            }
            toggleDispensingFields();
        }
    }

    function openModal() {
        if (!itemModal) return;
        itemModal.style.display = 'flex';
        document.getElementById('modalTitle').innerText = 'Add New Item';
        document.getElementById('itemForm').action = "{{ url('/admin/inventory/store') }}";
        document.getElementById('methodField').innerHTML = ''; 
        
        // Reset inputs
        document.getElementById('iName').value = '';
        if (stockNumberInput) {
            stockNumberInput.value = '';
        }
        categorySelect.value = 'Medicine';
        document.getElementById('iConsultationIssuable').value = '1';
        syncSupplyUsageDisplay();
        document.getElementById('iQty').value = '';
        if (consumedQuantityInput) {
            consumedQuantityInput.value = '0';
        }
        updateAvailablePreview();
        document.getElementById('iMinimumStock').value = '10';
        document.getElementById('iUnit').value = 'pcs';
        syncUnitDisplay();
        if (dispensingUnitInput) {
            dispensingUnitInput.value = '';
            syncDispensingUnitDisplay();
        }
        if (unitsPerStockUnitInput) {
            unitsPerStockUnitInput.value = '';
        }
        document.getElementById('iDateAdded').value = new Date().toISOString().split('T')[0]; // Set today as default
        expirationPicker?.set('', 'month');
        medicineSelect.value = '';
        if (medicineTypeCustomInput) {
            medicineTypeCustomInput.value = '';
        }
        
        syncCategoryDisplay();
        toggleMedicineFields();
        syncMedicineTypeDisplay();
        syncMinStockUnitLabel();
    }

    function editItem(item) {
        closeInventoryActionMenus();
        if (!itemModal) return;
        itemModal.style.display = 'flex';
        document.getElementById('modalTitle').innerText = 'Edit Item';
        document.getElementById('itemForm').action = "/admin/inventory/" + item.id;
        
        document.getElementById('methodField').innerHTML = '<input type="hidden" name="_method" value="PUT">';

        document.getElementById('iName').value = item.name || '';
        if (stockNumberInput) {
            stockNumberInput.value = item.stock_number || '';
        }
        categorySelect.value = item.category || 'Medicine';
        const availableQuantity = Number(item.quantity) || 0;
        const consumedQuantity = Number(item.consumed) || 0;
        document.getElementById('iQty').value = String(Math.round(availableQuantity + consumedQuantity));
        if (consumedQuantityInput) {
            consumedQuantityInput.value = String(Math.round(consumedQuantity));
        }
        document.getElementById('iMinimumStock').value = String(Math.round(Number(item.minimum_stock ?? 10)));
        updateAvailablePreview();
        appendInventoryUnit(unitSelect, item.unit, item.unit);
        appendInventoryUnitButton(unitMenu, item.unit, item.unit);
        document.getElementById('iUnit').value = item.unit || 'pcs';
        document.getElementById('iConsultationIssuable').value = item.consultation_issuable === false ? '0' : '1';
        syncSupplyUsageDisplay();
        syncUnitDisplay();
        if (dispensingUnitInput) {
            appendInventoryUnit(dispensingUnitInput, item.dispensing_unit, item.dispensing_unit);
            appendInventoryUnitButton(dispensingUnitMenu, item.dispensing_unit, item.dispensing_unit, true);
            dispensingUnitInput.value = item.dispensing_unit || '';
            syncDispensingUnitDisplay();
        }
        if (unitsPerStockUnitInput) {
            unitsPerStockUnitInput.value = item.units_per_stock_unit || '';
        }
        document.getElementById('iDateAdded').value = item.date_added || '';
        
        syncCategoryDisplay();
        toggleMedicineFields();
        expirationPicker?.set(String(item.expiration_date || ''), item.expiration_precision || null);
        if((item.category || '') === 'Medicine') {
            const hasKnownType = Array.from(medicineSelect.options).some(function(option) {
                return String(option.value) === String(item.medicine_type_id || '');
            });
            if (item.medicine_type_id && hasKnownType) {
                medicineSelect.value = String(item.medicine_type_id);
                if (medicineTypeCustomInput) {
                    medicineTypeCustomInput.value = '';
                }
            } else {
                medicineSelect.value = '__custom__';
                if (medicineTypeCustomInput) {
                    medicineTypeCustomInput.value = item.medicine_type || '';
                }
            }
        }
        syncMedicineTypeDisplay();
        toggleDispensingFields();
        syncMinStockUnitLabel();
    }

    function closeModal() {
        if (!itemModal) return;
        itemModal.style.display = 'none';
        setCategoryOpenState(false);
        setSupplyUsageOpenState(false);
        setMedicineTypeOpenState(false);
        setUnitOpenState(false);
        setDispensingUnitOpenState(false);
    }

    function openInventoryImportModal() {
        if (!inventoryImportModal) return;
        if (inventoryImportManagerModal) inventoryImportManagerModal.style.display = 'none';
        closeInventoryImportDraftsModal();
        inventoryImportModal.style.display = 'flex';
        const fileInput = document.getElementById('inventoryImportFile');
        if (fileInput) fileInput.focus();
    }

    function closeInventoryImportModal() {
        if (!inventoryImportModal) return;
        inventoryImportModal.style.display = 'none';
    }

    function openInventoryImportManagerModal() {
        if (!inventoryImportManagerModal) return;
        closeInventoryImportModal();
        closeInventoryImportReviewModal();
        closeInventoryImportDraftsModal();
        inventoryImportManagerModal.style.display = 'flex';
    }

    function closeInventoryImportManagerModal() {
        if (inventoryImportManagerModal) inventoryImportManagerModal.style.display = 'none';
    }

    function closeInventoryImportDraftsModal() {
        if (inventoryImportDraftsModal) inventoryImportDraftsModal.style.display = 'none';
    }

    function openInventoryImportDraftsModal() {
        if (!inventoryImportDraftsModal) return;
        closeInventoryImportManagerModal();
        closeInventoryImportModal();
        closeInventoryImportReviewModal();
        inventoryImportDraftsModal.style.display = 'flex';
    }

    function closeInventoryImportReviewModal() {
        if (!inventoryImportReviewModal) return;
        const info = document.getElementById('inventoryImportInfo');
        if (info?.matches(':popover-open')) info.hidePopover();
        inventoryImportReviewModal.style.display = 'none';
    }

    if (inventoryImportAnalyzeForm && inventoryImportAnalyzeBtn) {
        inventoryImportAnalyzeForm.addEventListener('submit', function() {
            inventoryImportAnalyzeBtn.disabled = true;
            inventoryImportAnalyzeBtn.textContent = 'Analyzing...';
        });
    }

    const inventoryImportCommitForm = document.getElementById('inventoryImportCommitForm');
    function syncImportMedicineTypeFields() {
        if (!inventoryImportCommitForm) return;
        const rows = Array.from(inventoryImportCommitForm.querySelectorAll('tbody tr'));
        const hasMedicine = rows.some(row => row.querySelector('select[name$="[category]"]')?.value === 'Medicine');
        const header = inventoryImportCommitForm.querySelector('[data-import-medicine-column]');
        if (header) header.hidden = !hasMedicine;
        rows.forEach(row => {
            const isMedicine = row.querySelector('select[name$="[category]"]')?.value === 'Medicine';
            const cell = row.querySelector('[data-import-medicine-cell]');
            const field = row.querySelector('.inventory-import-medicine-field');
            const select = row.querySelector('select[name$="[medicine_type]"]');
            const notApplicable = row.querySelector('.inventory-import-medicine-na');
            if (cell) cell.hidden = !hasMedicine;
            if (field) field.hidden = !isMedicine;
            if (select) select.disabled = !isMedicine;
            if (notApplicable) notApplicable.hidden = isMedicine;
        });
    }
    syncImportMedicineTypeFields();
    inventoryImportCommitForm?.addEventListener('change', function (event) {
        if (event.target.matches('select[name$="[category]"]')) syncImportMedicineTypeFields();
    });
    const importInfo = document.getElementById('inventoryImportInfo');
    const importInfoToggle = document.getElementById('inventoryImportInfoToggle');
    const positionImportInfo = function () {
        if (!importInfo?.matches(':popover-open') || !importInfoToggle) return;
        const anchor = importInfoToggle.getBoundingClientRect();
        const width = importInfo.getBoundingClientRect().width;
        importInfo.style.right = 'auto';
        importInfo.style.left = `${Math.max(16, Math.min(anchor.right - width, window.innerWidth - width - 16))}px`;
        importInfo.style.bottom = `${window.innerHeight - anchor.top + 10}px`;
        importInfo.style.maxHeight = `${Math.max(80, anchor.top - 26)}px`;
    };
    importInfo?.addEventListener('toggle', positionImportInfo);
    window.addEventListener('resize', positionImportInfo);
    const inventoryImportCommitBtn = document.getElementById('inventoryImportCommitBtn');
    const inventoryImportSelectAllBtn = document.getElementById('inventoryImportSelectAllBtn');
    const inventoryImportUnselectAllBtn = document.getElementById('inventoryImportUnselectAllBtn');
    const inventoryImportBulkCategory = document.getElementById('inventoryImportBulkCategory');
    const inventoryImportApplyCategoryBtn = document.getElementById('inventoryImportApplyCategoryBtn');

    // Inventory Import Modal Functions
    if (inventoryImportCommitForm) {
        // Wait for elements to be available
        setTimeout(function() {
            // Sync top and bottom scrollbars
            const inventoryImportTableScrollTop = document.getElementById('inventoryImportTableScrollTop');
            const inventoryImportTableWrap = document.getElementById('inventoryImportTableWrap');

            if (inventoryImportTableScrollTop && inventoryImportTableWrap) {
                inventoryImportTableScrollTop.addEventListener('scroll', function () {
                    inventoryImportTableWrap.scrollLeft = inventoryImportTableScrollTop.scrollLeft;
                });

                inventoryImportTableWrap.addEventListener('scroll', function () {
                    inventoryImportTableScrollTop.scrollLeft = inventoryImportTableScrollTop.scrollLeft;
                });
            }
            const inventoryImportToggleSelectBtn = document.getElementById('inventoryImportToggleSelectBtn');

            // Toggle Select All / Unselect All Button
            if (inventoryImportToggleSelectBtn) {
                inventoryImportToggleSelectBtn.addEventListener('click', function () {
                    const checkboxes = inventoryImportCommitForm.querySelectorAll('.inventory-import-row-select:not(:disabled)');
                    const allChecked = Array.from(checkboxes).every(cb => cb.checked);
                    checkboxes.forEach(checkbox => checkbox.checked = !allChecked);
                    inventoryImportToggleSelectBtn.textContent = allChecked ? 'Select All' : 'Unselect All';
                });
            }

            // Category Button - Show/Hide Options
            const inventoryImportCategoryBtn = document.getElementById('inventoryImportCategoryBtn');
            const inventoryImportCategoryOptions = document.getElementById('inventoryImportCategoryOptions');
            let categoryOptionsVisible = false;

            if (inventoryImportCategoryBtn && inventoryImportCategoryOptions) {
                inventoryImportCategoryBtn.addEventListener('click', function () {
                    categoryOptionsVisible = !categoryOptionsVisible;
                    if (categoryOptionsVisible) {
                        inventoryImportCategoryOptions.style.display = 'flex';
                    } else {
                        inventoryImportCategoryOptions.style.display = 'none';
                    }
                });

                // Apply Category to All Selected Items
                const categoryOptions = inventoryImportCategoryOptions.querySelectorAll('.inventory-category-option');
                categoryOptions.forEach(btn => {
                    btn.addEventListener('click', function (e) {
                        e.preventDefault();
                        const category = this.getAttribute('data-category');
                        const checkboxes = inventoryImportCommitForm.querySelectorAll('.inventory-import-row-select:checked');

                        checkboxes.forEach(checkbox => {
                            const row = checkbox.closest('.inventory-import-row');
                            if (row) {
                                const categorySelect = row.querySelector('select[name$="[category]"]');
                                if (categorySelect) {
                                    categorySelect.value = category;
                                }
                            }
                        });
                        syncImportMedicineTypeFields();

                        // Hide category options after selection
                        categoryOptionsVisible = false;
                        inventoryImportCategoryOptions.style.display = 'none';
                    });
                });

                // Close category options when clicking outside
                document.addEventListener('click', function (e) {
                    if (!inventoryImportCategoryBtn.contains(e.target) && !inventoryImportCategoryOptions.contains(e.target)) {
                        categoryOptionsVisible = false;
                        inventoryImportCategoryOptions.style.display = 'none';
                    }
                });
            }
        }, 100);
    }

    if (inventoryImportCommitForm) {
        let pendingImportDirty = false;
        inventoryImportCommitForm.addEventListener('input', function () { pendingImportDirty = true; });
        inventoryImportCommitForm.addEventListener('change', function () { pendingImportDirty = true; });
        inventoryImportCommitForm.addEventListener('click', function (event) {
            if (event.target.closest('#inventoryImportToggleSelectBtn, .inventory-category-option')) pendingImportDirty = true;
        });
        window.addEventListener('beforeunload', function (event) {
            if (!pendingImportDirty) return;
            event.preventDefault();
            event.returnValue = '';
        });
        const refreshImportRowState = function (row) {
            const nameInput = row.querySelector('input[name$="[name]"]');
            const checkbox = row.querySelector('.inventory-import-row-select');
            const statusBadge = row.querySelector('.inventory-import-status-badge');
            const hasName = nameInput && nameInput.value.trim() !== '';
            const hasMatch = Boolean(row.querySelector('input[name$="[matched_item_id]"]')?.value);

            if (nameInput) {
                nameInput.classList.toggle('is-missing', !hasName);
            }

            if (checkbox) {
                const wasDisabled = checkbox.disabled;
                checkbox.disabled = !hasName;
                if (!hasName) {
                    checkbox.checked = false;
                } else if (wasDisabled) {
                    checkbox.checked = true;
                }
            }

            row.classList.toggle('import-row-needs-review', !hasName);

            if (statusBadge) {
                statusBadge.classList.toggle('is-review', !hasName);
                statusBadge.classList.toggle('is-match', hasName && hasMatch);
                statusBadge.classList.toggle('is-ready', hasName && !statusBadge.classList.contains('is-match'));
                statusBadge.textContent = hasName ? (statusBadge.classList.contains('is-match') ? 'Matched' : 'Ready') : 'Needs Review';
            }
        };

        inventoryImportCommitForm.querySelectorAll('tbody tr').forEach(function (row) {
            const nameInput = row.querySelector('input[name$="[name]"]');

            if (nameInput) {
                nameInput.addEventListener('input', function () {
                    refreshImportRowState(row);
                });
            }

        });

        if (inventoryImportSelectAllBtn) {
            inventoryImportSelectAllBtn.addEventListener('click', function () {
                inventoryImportCommitForm.querySelectorAll('.inventory-import-row-select').forEach(function (checkbox) {
                    if (!checkbox.disabled) {
                        checkbox.checked = true;
                    }
                });
            });
        }

        if (inventoryImportUnselectAllBtn) {
            inventoryImportUnselectAllBtn.addEventListener('click', function () {
                inventoryImportCommitForm.querySelectorAll('.inventory-import-row-select').forEach(function (checkbox) {
                    checkbox.checked = false;
                });
            });
        }

        if (inventoryImportApplyCategoryBtn && inventoryImportBulkCategory) {
            inventoryImportApplyCategoryBtn.addEventListener('click', function () {
                const category = inventoryImportBulkCategory.value;
                inventoryImportCommitForm.querySelectorAll('select[name$="[category]"]').forEach(function (select) {
                    select.value = category;
                });
                syncImportMedicineTypeFields();
            });
        }

        inventoryImportCommitForm.addEventListener('submit', function (event) {
            const submitter = event.submitter;
            if (submitter && submitter.hasAttribute('formnovalidate')) {
                pendingImportDirty = false;
                return;
            }

            const selectedRows = Array.from(inventoryImportCommitForm.querySelectorAll('.inventory-import-row-select:checked'));
            if (selectedRows.length === 0) {
                event.preventDefault();
                alert('Select at least one valid inventory row before importing.');
                return;
            }

            if (inventoryImportCommitBtn) {
                pendingImportDirty = false;
                inventoryImportCommitBtn.disabled = true;
                inventoryImportCommitBtn.textContent = 'Importing...';
            }
        });
    }

    function openRestockModal(item) {
        closeInventoryActionMenus();
        if (!restockModal || !restockForm) return;
        restockModal.style.display = 'flex';
        restockForm.action = `/admin/inventory/${item.id}/restock`;
        document.getElementById('restockItemName').textContent = `Add stock to ${item.name || 'this item'}. Current stock: ${item.quantity ?? 0} ${item.unit || 'pcs'}.`;
        restockCurrentQuantity = Number(item.quantity || 0);
        restockCurrentUnit = item.unit || 'pcs';
        document.getElementById('restockQuantity').value = '';
        document.getElementById('restockDate').value = localIsoDate();

        updateRestockPreview();
        if (restockQuantityInput) restockQuantityInput.focus();
    }

    // Wire quick-add preset buttons
    document.querySelectorAll('.restock-quick-btn[data-preset]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!restockQuantityInput) return;
            const preset = Number(btn.dataset.preset);
            restockQuantityInput.value = preset;
            restockQuantityInput.dispatchEvent(new Event('input'));
            restockQuantityInput.focus();
        });
    });

    function closeRestockModal() {
        if (!restockModal) return;
        restockModal.style.display = 'none';
    }

    function openIssueModal(item) {
        closeInventoryActionMenus();
        if (!issueModal || !issueForm) return;
        issueModal.style.display = 'flex';
        issueForm.action = `/admin/inventory/${item.id}/issue`;
        const stockQuantity = Number(item.quantity || 0);
        const unitsPerStockUnit = Math.max(1, Number.parseInt(item.units_per_stock_unit, 10) || 1);
        const dispensingUnit = String(item.dispensing_unit || '').trim();
        const stockUnit = String(item.unit || 'pcs').trim();
        const hasDirectDispensingUnitMatch = dispensingUnit !== ''
            && dispensingUnit.toLowerCase() === stockUnit.toLowerCase();
        const hasDispensingConversion = dispensingUnit !== ''
            && !hasDirectDispensingUnitMatch
            && unitsPerStockUnit > 1;
        const hasDispensingSetup = hasDirectDispensingUnitMatch || hasDispensingConversion;
        const packagedStockUnits = ['box', 'boxes', 'pack', 'packs', 'bottle', 'vial', 'ampule', 'ampoule', 'tube', 'sachet'];
        issueConversionReady = !packagedStockUnits.includes(String(item.unit || '').trim().toLowerCase())
            || hasDispensingSetup;
        issueCurrentQuantity = hasDispensingConversion
            ? stockQuantity * unitsPerStockUnit
            : stockQuantity;
        issueCurrentUnit = hasDispensingSetup ? dispensingUnit : (item.unit || 'pcs');
        issueFormSubmitting = false;

        const itemNameInput = document.getElementById('issueItemReadonly');
        const itemNameCopy = document.getElementById('issueItemName');
        const unitLabel = document.getElementById('issueUnitLabel');
        const dateInput = document.getElementById('issueDateConsumed');
        const reasonInput = document.getElementById('issueReason');
        const remarksInput = document.getElementById('issueRemarks');

        if (itemNameInput) itemNameInput.value = item.name || '';
        if (itemNameCopy) {
            itemNameCopy.textContent = !issueConversionReady
                ? `Set the dispensing unit and units per ${item.unit || 'stock unit'} before issuing ${item.name || 'this item'}.`
                : hasDispensingConversion
                ? `Issue ${item.name || 'this item'} in ${issueCurrentUnit}; stock is tracked in ${item.unit || 'pcs'}.`
                : hasDirectDispensingUnitMatch
                ? `Issue ${item.name || 'this item'} in ${issueCurrentUnit}; stock is tracked in ${item.unit || 'pcs'} (1:1).`
                : `Record consumed stock for ${item.name || 'this item'}.`;
        }
        if (unitLabel) unitLabel.textContent = issueCurrentUnit;
        if (dateInput) dateInput.value = localIsoDate();
        if (issueRequestToken) issueRequestToken.value = createIssueRequestToken();
        if (reasonInput) {
            reasonInput.value = 'Dispensed to Patient';
            syncIssueReasonDisplay();
        }
        if (remarksInput) remarksInput.value = '';
        if (issueQuantityInput) {
            issueQuantityInput.value = '';
            issueQuantityInput.max = issueCurrentQuantity;
            issueQuantityInput.disabled = !issueConversionReady;
            if (issueConversionReady) issueQuantityInput.focus();
        }
        if (issueSubmitBtn) {
            issueSubmitBtn.disabled = true;
            issueSubmitBtn.textContent = 'Save Issuance';
        }

        updateIssuePreview();
        if (!issueConversionReady && issueQuantityNote) {
            issueQuantityNote.textContent = 'Edit this item and configure its dispensing conversion first.';
            issueQuantityNote.style.color = '#b91c1c';
        }
        document.dispatchEvent(new Event('inventory:issue-open'));
    }

    function closeIssueModal() {
        if (!issueModal) return;
        setIssueReasonOpenState(false);
        issueModal.style.display = 'none';
        document.dispatchEvent(new Event('inventory:issue-close'));
    }

    const MOVEMENT_TYPE_META = {
        restock:    { badgeClass: 'badge-restock',    icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7-7 7 7"/></svg>' },
        dispensed:  { badgeClass: 'badge-dispensed',  icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12l7 7 7-7"/></svg>' },
        dispense:   { badgeClass: 'badge-dispense',   icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12l7 7 7-7"/></svg>' },
        used:       { badgeClass: 'badge-used',       icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12l7 7 7-7"/></svg>' },
        consumed:   { badgeClass: 'badge-consumed',   icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12l7 7 7-7"/></svg>' },
        created:    { badgeClass: 'badge-created',    icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 19H19M5 5h14"/></svg>' },
        adjusted:   { badgeClass: 'badge-adjusted',   icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>' },
        adjustment: { badgeClass: 'badge-adjustment', icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>' },
    };

    function inventoryMovementCategory(type) {
        const normalized = String(type || '').trim().toLowerCase();
        if (['created', 'initial', 'initial stock'].includes(normalized)) return 'initial';
        if (['restock', 'restocked', 'stock in'].includes(normalized)) return 'stock_in';
        if (['issued', 'dispensed', 'dispense', 'consumed', 'used'].includes(normalized)) return 'issued';
        if (['edited', 'details updated', 'details_updated'].includes(normalized)) return 'details_updated';
        if (['adjusted', 'adjustment'].includes(normalized)) return 'adjusted';
        return 'other';
    }

    function inventoryMovementLabel(type) {
        const category = inventoryMovementCategory(type);
        if (category === 'initial') return 'Initial Stock';
        if (category === 'stock_in') return 'Stock In';
        if (category === 'issued') return 'Issued';
        if (category === 'adjusted') return 'Adjusted';
        if (category === 'details_updated') return 'Details Updated';
        return String(type || 'Movement').replace(/[_-]+/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
    }

    function formatInventoryHistoryNumber(value) {
        return Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 6 });
    }

    function renderViewItemHistory() {
        if (!viewItemHistoryRows) return;

        const selectedCategory = viewItemHistoryFilter?.value || 'all';
        const fromDate = viewItemHistoryFromDate?.value || '';
        const toDate = viewItemHistoryToDate?.value || '';
        const invalidDateRange = Boolean(fromDate && toDate && fromDate > toDate);
        const filteredMovements = invalidDateRange ? [] : viewItemHistoryMovements.filter((movement) => {
            if (selectedCategory !== 'all' && inventoryMovementCategory(movement.type) !== selectedCategory) {
                return false;
            }
            const movementDate = movement.created_date_iso || '';
            if (!movementDate) return false;
            if (fromDate && movementDate < fromDate) return false;
            if (toDate && movementDate > toDate) return false;
            return true;
        });
        const pageCount = Math.max(1, Math.ceil(filteredMovements.length / viewItemHistoryPageSize));
        viewItemHistoryPage = Math.min(viewItemHistoryPage, pageCount);
        const startIndex = (viewItemHistoryPage - 1) * viewItemHistoryPageSize;
        const visibleMovements = filteredMovements.slice(startIndex, startIndex + viewItemHistoryPageSize);

        viewItemHistoryRows.replaceChildren();
        if (visibleMovements.length === 0) {
            const row = document.createElement('tr');
            row.className = 'view-item-history-empty-row';
            const cell = document.createElement('td');
            cell.colSpan = 7;
            cell.textContent = viewItemHistoryLoading
                ? 'Loading stock history...'
                : viewItemHistoryError || (invalidDateRange
                    ? 'From date must be on or before To date.'
                    : 'No stock history matches these filters.');
            row.appendChild(cell);
            viewItemHistoryRows.appendChild(row);
        } else {
            visibleMovements.forEach((movement) => {
                const category = inventoryMovementCategory(movement.type);
                const actionLabel = inventoryMovementLabel(movement.type);
                const quantity = Number(movement.quantity || 0);
                const unit = movement.unit || 'pcs';
                const row = document.createElement('tr');
                const dateCell = document.createElement('td');
                const dateLabel = document.createElement('span');
                const timeLabel = document.createElement('small');
                dateLabel.textContent = movement.created_date || movement.created_at || 'Not recorded';
                timeLabel.textContent = movement.created_time || '';
                dateCell.append(dateLabel, timeLabel);

                const actionCell = document.createElement('td');
                const actionBadge = document.createElement('span');
                actionBadge.className = `view-item-history-action is-${category}`;
                actionBadge.textContent = actionLabel;
                actionCell.appendChild(actionBadge);

                const quantityCell = document.createElement('td');
                const isDetailsUpdate = category === 'details_updated';
                quantityCell.className = `view-item-history-quantity ${isDetailsUpdate ? 'is-neutral' : quantity >= 0 ? 'is-positive' : 'is-negative'}`;
                quantityCell.textContent = isDetailsUpdate
                    ? '-'
                    : `${quantity > 0 ? '+' : ''}${formatInventoryHistoryNumber(quantity)} ${unit}`;

                const stockCell = document.createElement('td');
                stockCell.className = 'view-item-history-stock';
                stockCell.textContent = `${formatInventoryHistoryNumber(movement.stock_before)} → ${formatInventoryHistoryNumber(movement.stock_after)}`;

                const dispensedToCell = document.createElement('td');
                if (movement.patient_name) {
                    const patientName = document.createElement('strong');
                    patientName.textContent = String(movement.patient_name);
                    dispensedToCell.appendChild(patientName);
                    const patientDetails = [
                        movement.patient_type,
                        movement.patient_identifier_type && movement.patient_identifier
                            ? `${movement.patient_identifier_type}: ${movement.patient_identifier}`
                            : '',
                        movement.appointment_reference ? `Appointment: ${movement.appointment_reference}` : '',
                    ].filter(Boolean).join(' - ');
                    if (patientDetails) {
                        const details = document.createElement('small');
                        details.textContent = patientDetails;
                        dispensedToCell.appendChild(details);
                    }
                } else {
                    dispensedToCell.textContent = '-';
                }

                const remarksCell = document.createElement('td');
                remarksCell.textContent = [movement.notes, movement.reason]
                    .map((value) => String(value || '').trim())
                    .filter((value, index, values) => value && values.indexOf(value) === index)
                    .join(' · ') || '-';

                const recordedByCell = document.createElement('td');
                recordedByCell.textContent = String(movement.user_name || '').trim() || 'System';
                row.append(dateCell, actionCell, quantityCell, stockCell, dispensedToCell, remarksCell, recordedByCell);
                viewItemHistoryRows.appendChild(row);
            });
        }

        const firstRecord = filteredMovements.length ? startIndex + 1 : 0;
        const lastRecord = Math.min(startIndex + visibleMovements.length, filteredMovements.length);
        if (viewItemHistoryCount) {
            viewItemHistoryCount.textContent = `Showing ${firstRecord} to ${lastRecord} of ${filteredMovements.length} records`;
        }
        if (viewItemHistoryPageLabel) {
            viewItemHistoryPageLabel.textContent = filteredMovements.length ? String(viewItemHistoryPage) : '0';
            viewItemHistoryPageLabel.setAttribute('aria-label', filteredMovements.length ? `Page ${viewItemHistoryPage} of ${pageCount}` : 'No pages');
        }
        if (viewItemHistoryPrevious) viewItemHistoryPrevious.disabled = viewItemHistoryPage <= 1 || filteredMovements.length === 0;
        if (viewItemHistoryNext) viewItemHistoryNext.disabled = viewItemHistoryPage >= pageCount || filteredMovements.length === 0;
    }

    viewItemHistoryFilter?.addEventListener('change', function() {
        viewItemHistoryPage = 1;
        renderViewItemHistory();
    });
    [viewItemHistoryFromDate, viewItemHistoryToDate].forEach(function(input) {
        input?.addEventListener('change', function() {
            viewItemHistoryPage = 1;
            renderViewItemHistory();
        });
    });
    viewItemHistoryPrevious?.addEventListener('click', function() {
        viewItemHistoryPage = Math.max(1, viewItemHistoryPage - 1);
        renderViewItemHistory();
    });
    viewItemHistoryNext?.addEventListener('click', function() {
        viewItemHistoryPage += 1;
        renderViewItemHistory();
    });

    async function loadViewItemHistory(itemId) {
        const normalizedItemId = String(itemId || '');
        if (!normalizedItemId || viewItemHistoryLoadedItemId === normalizedItemId || viewItemHistoryLoading) return;

        const requestId = ++viewItemHistoryRequestId;
        viewItemHistoryLoading = true;
        viewItemHistoryError = '';
        renderViewItemHistory();

        try {
            const endpoint = viewItemModal.dataset.movementsUrl.replace('__ITEM_ID__', encodeURIComponent(normalizedItemId));
            const response = await fetch(endpoint, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) throw new Error('Request failed');

            const payload = await response.json();
            if (requestId !== viewItemHistoryRequestId || normalizedItemId !== viewItemHistoryActiveItemId) return;

            viewItemHistoryMovements = Array.isArray(payload.movements) ? payload.movements : [];
            viewItemHistoryLoadedItemId = normalizedItemId;
            viewItemHistoryPage = 1;
        } catch (error) {
            if (requestId !== viewItemHistoryRequestId || normalizedItemId !== viewItemHistoryActiveItemId) return;
            viewItemHistoryError = 'Stock history could not be loaded. Select this tab to retry.';
        } finally {
            if (requestId === viewItemHistoryRequestId) {
                viewItemHistoryLoading = false;
                renderViewItemHistory();
            }
        }
    }

    function openViewItemModal(item) {
        closeInventoryActionMenus();
        if (!viewItemModal) return;

        const quantity = Number(item.quantity) || 0;
        const unit = item.unit || 'pcs';
        const consumed = Number(item.consumed) || 0;
        const minimumStock = Number(item.minimum_stock) || 10;
        const unitsPerStockUnit = Number(item.units_per_stock_unit) || 1;
        const dispensingUnit = String(item.dispensing_unit || '').trim();
        const hasDirectDispensingUnitMatch = dispensingUnit !== ''
            && dispensingUnit.toLowerCase() === String(unit).trim().toLowerCase();
        const hasDispensingConversion = dispensingUnit !== ''
            && !hasDirectDispensingUnitMatch
            && unitsPerStockUnit > 1;
        const number = function(value) {
            return Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 6 });
        };
        const displayValue = function(value) {
            const text = String(value ?? '').trim();
            return text || 'Not specified';
        };
        const formatDate = function(value) {
            if (!value) return 'Not specified';
            const date = new Date(`${value}T00:00:00`);
            return Number.isNaN(date.getTime())
                ? displayValue(value)
                : new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric', year: 'numeric' }).format(date);
        };
        const formatExpirationDate = function(value) {
            if (!value) return item.expiration_precision === 'not_indicated' ? 'Not indicated' : 'Not specified';
            const date = new Date(`${value}T00:00:00`);
            if (Number.isNaN(date.getTime())) return displayValue(value);
            const isMonthEnd = item.expiration_precision === 'month' || (!item.expiration_precision && date.getDate() === new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate());
            return new Intl.DateTimeFormat(undefined, isMonthEnd
                ? { month: 'short', year: 'numeric' }
                : { month: 'short', day: 'numeric', year: 'numeric' }
            ).format(date);
        };
        const setValue = function(id, value) {
            const element = document.getElementById(id);
            if (element) element.textContent = value;
        };

        setValue('viewItemName', displayValue(item.name));
        setValue('viewItemCategory', displayValue(item.category));
        setValue('viewItemQuantity', number(quantity));
        setValue('viewItemQuantityUnit', unit);
        setValue('viewItemConsumed', number(consumed));
        setValue('viewItemConsumedUnit', unit);
        setValue('viewItemMinimumStock', number(minimumStock));
        setValue('viewItemMinimumStockUnit', item.minimum_stock_unit || unit);
        setValue('viewItemStockNumber', `Stock Number: ${displayValue(item.stock_number)}`);
        setValue('viewItemHistoryName', displayValue(item.name));
        setValue('viewItemHistoryStockNumber', `Stock Number: ${displayValue(item.stock_number)}`);
        setValue('viewItemHistoryCategory', displayValue(item.category));
        setValue('viewItemCategoryDetail', displayValue(item.category));
        setValue('viewItemMedicineType', displayValue(item.medicine_type));
        setValue('viewItemIllnessCategory', displayValue(item.illness_category));
        setValue('viewItemUnit', unit);
        setValue('viewItemDispensing', hasDispensingConversion
            ? `${dispensingUnit} (${number(unitsPerStockUnit)} per ${unit})`
            : hasDirectDispensingUnitMatch
            ? `${dispensingUnit} (1:1 with stock unit)`
            : 'Not applicable');
        setValue('viewItemAvailableDispense', hasDispensingConversion || hasDirectDispensingUnitMatch
            ? `${number(quantity * (hasDispensingConversion ? unitsPerStockUnit : 1))} ${dispensingUnit}`
            : 'Not applicable');
        setValue('viewItemBatchNumber', displayValue(item.batch_number));
        setValue('viewItemExpiration', formatExpirationDate(item.expiration_date));

        viewItemHistoryActiveItemId = String(item.id || '');
        viewItemHistoryLoadedItemId = '';
        viewItemHistoryLoading = false;
        viewItemHistoryError = '';
        viewItemHistoryRequestId += 1;
        viewItemHistoryMovements = [];
        viewItemHistoryPage = 1;
        if (viewItemHistoryFilter) viewItemHistoryFilter.value = 'all';
        if (viewItemHistoryFromDate) viewItemHistoryFromDate.value = '';
        if (viewItemHistoryToDate) viewItemHistoryToDate.value = '';
        renderViewItemHistory();

        const body = viewItemModal.querySelector('.inventory-modal-body');
        if (body) body.scrollTop = 0;
        setViewItemTab('details');
        viewItemModal.style.display = 'flex';
    }

    function setViewItemTab(tabName) {
        const activeTab = tabName === 'history' ? 'history' : 'details';
        viewItemTabButtons.forEach(function(button) {
            const selected = button.dataset.viewItemTab === activeTab;
            button.setAttribute('aria-selected', selected ? 'true' : 'false');
            button.tabIndex = selected ? 0 : -1;
        });

        const detailsPanel = document.getElementById('viewItemDetailsPanel');
        const historyPanel = document.getElementById('viewItemHistoryPanel');
        if (detailsPanel) detailsPanel.hidden = activeTab !== 'details';
        if (historyPanel) historyPanel.hidden = activeTab !== 'history';
        if (activeTab === 'history') loadViewItemHistory(viewItemHistoryActiveItemId);
    }

    viewItemTabButtons.forEach(function(button, index) {
        button.addEventListener('click', function() {
            setViewItemTab(button.dataset.viewItemTab);
        });
        button.addEventListener('keydown', function(event) {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
            event.preventDefault();
            const step = event.key === 'ArrowRight' ? 1 : -1;
            const nextButton = viewItemTabButtons[(index + step + viewItemTabButtons.length) % viewItemTabButtons.length];
            nextButton.focus();
            nextButton.click();
        });
    });

    function closeViewItemModal() {
        if (viewItemModal) viewItemModal.style.display = 'none';
    }

    function openHistoryModal(item) {
        closeInventoryActionMenus();
        if (!historyModal || !historyList || !historyMovementCount || !historyNetChange) return;
        historyModal.style.display = 'flex';
        document.getElementById('historyItemName').textContent = item.name ? `Recent activity for ${item.name}.` : 'Recent inventory activity.';

        const movements = Array.isArray(item.movements) ? item.movements : [];
        const unit = item.unit || 'pcs';

        let totalIn = 0, totalOut = 0;
        movements.forEach(function(m) {
            const q = Number(m.quantity) || 0;
            if (q > 0) totalIn += q; else totalOut += q;
        });
        const net = totalIn + totalOut;

        historyMovementCount.textContent = movements.length;

        const totalInEl  = document.getElementById('historyTotalIn');
        const totalOutEl = document.getElementById('historyTotalOut');
        const netChip    = document.getElementById('historyNetChip');
        if (totalInEl)  totalInEl.textContent  = `+${totalIn} ${unit}`;
        if (totalOutEl) totalOutEl.textContent  = `${totalOut} ${unit}`;
        historyNetChange.textContent = `${net >= 0 ? '+' : ''}${net} ${unit}`;
        if (netChip) {
            netChip.className = 'history-stat-chip ' + (net >= 0 ? 'chip-net-pos' : 'chip-net-neg');
        }

        if (!movements.length) {
            historyList.innerHTML = '<div class="history-card inventory-history-empty" data-movement-type="default"><div class="inventory-history-empty-copy">No movement history yet. This item has not been restocked or used.</div></div>';
            return;
        }

        historyList.innerHTML = movements.map(function(movement) {
            const typeKey  = (movement.type || '').toLowerCase();
            const typeMeta = MOVEMENT_TYPE_META[typeKey] || { badgeClass: 'badge-default', icon: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/></svg>' };
            const quantity = Number(movement.quantity || 0);
            const signedQuantity = quantity > 0 ? `+${quantity}` : `${quantity}`;
            const metaParts = [];
            const escapeHistoryText = value => String(value ?? '').replace(/[&<>"']/g, character => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
            }[character]));
            if (movement.user_name) metaParts.push(`By ${escapeHistoryText(movement.user_name)}`);
            const unitLabel = movement.unit || unit;
            const dispensedTo = movement.patient_name
                ? `<div class="history-card-meta"><strong>Dispensed to:</strong> ${escapeHistoryText(movement.patient_name)}${movement.patient_type ? ` (${escapeHistoryText(movement.patient_type)})` : ''}${movement.patient_identifier_type && movement.patient_identifier ? ` - ${escapeHistoryText(movement.patient_identifier_type)}: ${escapeHistoryText(movement.patient_identifier)}` : ''}${movement.appointment_reference ? ` - Appointment: ${escapeHistoryText(movement.appointment_reference)}` : ''}</div>`
                : '';

            return `
                <div class="history-card" data-movement-type="${typeKey}">
                    <div class="history-card-head">
                        <span class="history-card-type-badge ${typeMeta.badgeClass}">
                            ${typeMeta.icon}
                            ${escapeHistoryText(movement.type || 'Movement')}
                        </span>
                        <span class="inventory-history-timestamp">${escapeHistoryText(movement.created_at || '')}</span>
                    </div>
                    <div class="history-card-body">
                        <div class="history-card-quantity">${escapeHistoryText(signedQuantity)} ${escapeHistoryText(unitLabel)}</div>
                        <div class="history-card-stock">${escapeHistoryText(movement.stock_before ?? 0)} ${escapeHistoryText(unitLabel)} &rarr; ${escapeHistoryText(movement.stock_after ?? 0)} ${escapeHistoryText(unitLabel)}</div>
                        ${dispensedTo}
                        <div class="history-card-note">${escapeHistoryText(movement.notes || 'No notes.')}</div>
                        ${metaParts.length ? `<div class="history-card-meta">${metaParts.join(' &middot; ')}</div>` : ''}
                    </div>
                </div>
            `;
        }).join('');
    }

    function closeHistoryModal() {
        if (!historyModal) return;
        historyModal.style.display = 'none';
    }

    let activeInventoryActionMenu = null;
    let inventoryActionTooltip = null;
    let inventoryActionTooltipButton = null;

    function hideInventoryActionTooltip() {
        if (inventoryActionTooltip) inventoryActionTooltip.hidden = true;
        inventoryActionTooltipButton?.removeAttribute('aria-describedby');
        inventoryActionTooltipButton = null;
    }

    function positionInventoryActionTooltip() {
        if (!inventoryActionTooltipButton || !inventoryActionTooltip) return;
        const anchor = inventoryActionTooltipButton.getBoundingClientRect();
        const box = inventoryActionTooltip.getBoundingClientRect();
        const width = document.documentElement.clientWidth;
        const height = window.innerHeight;
        const left = Math.max(12, Math.min(anchor.left + (anchor.width - box.width) / 2, width - box.width - 12));
        const preferredTop = anchor.top - box.height - 8;
        const top = preferredTop >= 12 ? preferredTop : anchor.bottom + 8;
        inventoryActionTooltip.style.left = left + 'px';
        inventoryActionTooltip.style.top = Math.max(12, Math.min(top, height - box.height - 12)) + 'px';
    }

    function showInventoryActionTooltip(button) {
        hideInventoryActionTooltip();
        if (!inventoryActionTooltip) {
            inventoryActionTooltip = document.createElement('div');
            inventoryActionTooltip.id = 'inventoryActionTooltip';
            inventoryActionTooltip.className = 'inventory-action-tooltip';
            inventoryActionTooltip.setAttribute('role', 'tooltip');
            document.body.appendChild(inventoryActionTooltip);
        }
        inventoryActionTooltipButton = button;
        inventoryActionTooltip.textContent = button.getAttribute('aria-label');
        inventoryActionTooltip.hidden = false;
        button.setAttribute('aria-describedby', inventoryActionTooltip.id);
        positionInventoryActionTooltip();
    }

    function closeInventoryActionMenus() {
        hideInventoryActionTooltip();
        if (activeInventoryActionMenu) {
            const { dropdown, menu, button } = activeInventoryActionMenu;
            menu.classList.remove('is-floating');
            ['left', 'top', 'width', 'max-height'].forEach(property => menu.style.removeProperty(property));
            dropdown.appendChild(menu);
            button.setAttribute('aria-expanded', 'false');
            activeInventoryActionMenu = null;
        }
        document.querySelectorAll('.inventory-actions-dropdown.is-open').forEach(function(dropdown) {
            dropdown.classList.remove('is-open');
        });
    }

    function positionInventoryActionMenu() {
        if (!activeInventoryActionMenu) return;
        const { menu, button } = activeInventoryActionMenu;
        const anchor = button.getBoundingClientRect();
        const viewportWidth = document.documentElement.clientWidth;
        const viewportHeight = window.innerHeight;
        if (!button.getClientRects().length || anchor.bottom <= 0 || anchor.top >= viewportHeight
            || anchor.right <= 0 || anchor.left >= viewportWidth) {
            closeInventoryActionMenus();
            return;
        }

        const edge = 12;
        const gap = 10;
        const actionCount = menu.querySelectorAll('.inventory-actions-menu-item').length;
        const width = Math.min(actionCount * 40 + Math.max(0, actionCount - 1) * 8 + 18, Math.max(0, viewportWidth - edge * 2));
        menu.style.width = width + 'px';
        menu.style.maxHeight = Math.max(0, viewportHeight - edge * 2) + 'px';
        let height = menu.getBoundingClientRect().height;
        const fitsBeside = anchor.left - gap - width >= edge;
        let left = fitsBeside ? anchor.left - gap - width : anchor.right - width;
        let top = anchor.top + (anchor.height - height) / 2;
        if (!fitsBeside) {
            const below = Math.max(0, viewportHeight - edge - anchor.bottom - gap);
            const above = Math.max(0, anchor.top - edge - gap);
            const opensAbove = below < height && above > below;
            menu.style.maxHeight = (opensAbove ? above : below) + 'px';
            height = menu.getBoundingClientRect().height;
            top = opensAbove ? anchor.top - height - gap : anchor.bottom + gap;
        }
        left = Math.max(edge, Math.min(left, viewportWidth - edge - width));
        top = Math.max(edge, Math.min(top, viewportHeight - edge - height));
        menu.style.left = left + 'px';
        menu.style.top = top + 'px';
        positionInventoryActionTooltip();
    }

    function toggleInventoryActionMenu(event) {
        event.stopPropagation();
        const button = event.currentTarget;
        const dropdown = button.closest('.inventory-actions-dropdown');
        if (!dropdown) return;
        const isOpen = dropdown.classList.contains('is-open');
        closeInventoryActionMenus();
        if (isOpen) return;
        const menu = dropdown.querySelector('.inventory-actions-menu');
        if (!menu) return;
        activeInventoryActionMenu = { dropdown, menu, button };
        dropdown.classList.add('is-open');
        button.setAttribute('aria-expanded', 'true');
        // Escape the table's overflow clipping, including a one-row last page.
        document.body.appendChild(menu);
        menu.classList.add('is-floating');
        positionInventoryActionMenu();
    }

    window.addEventListener('resize', positionInventoryActionMenu);
    document.addEventListener('scroll', function(event) {
        // Do not remeasure/resize while the user scrolls the menu itself.
        if (activeInventoryActionMenu?.menu.contains(event.target)) {
            if (inventoryActionTooltipButton?.matches(':hover, :focus')) positionInventoryActionTooltip();
            else hideInventoryActionTooltip();
            return;
        }
        positionInventoryActionMenu();
    }, true);

    document.querySelectorAll('.inventory-actions-menu-item').forEach(function(button) {
        button.addEventListener('mouseenter', () => showInventoryActionTooltip(button));
        button.addEventListener('mouseleave', hideInventoryActionTooltip);
        button.addEventListener('focus', () => showInventoryActionTooltip(button));
        button.addEventListener('blur', hideInventoryActionTooltip);
    });

    const inventoryClickActions = new Map([
        ['open-import-manager', openInventoryImportManagerModal],
        ['close-import-manager', closeInventoryImportManagerModal],
        ['open-import', openInventoryImportModal],
        ['open-pending-import', openInventoryImportDraftsModal],
        ['open-item', openModal],
        ['close-import', closeInventoryImportModal],
        ['close-import-review', closeInventoryImportReviewModal],
        ['close-item', closeModal],
        ['close-restock', closeRestockModal],
        ['close-issue', closeIssueModal],
        ['close-view-item', closeViewItemModal],
        ['close-history', closeHistoryModal],
        ['toggle-actions', toggleInventoryActionMenu],
    ]);
    const inventoryItemActions = new Map([
        ['view-item', openViewItemModal],
        ['restock-item', openRestockModal],
        ['issue-item', openIssueModal],
        ['edit-item', editItem],
    ]);
    document.querySelectorAll('[data-inventory-action]').forEach(function(button) {
        button.addEventListener('click', function(event) {
            const action = button.dataset.inventoryAction;
            const itemHandler = inventoryItemActions.get(action);
            if (itemHandler) {
                closeInventoryActionMenus();
                const item = JSON.parse(button.closest('[data-inventory-item]').dataset.inventoryItem);
                itemHandler(item);
                return;
            }
            const handler = inventoryClickActions.get(action);
            if (handler) handler(event);
        });
    });
    document.querySelector('[data-inventory-change="medicine-fields"]')?.addEventListener('change', toggleMedicineFields);

    document.addEventListener('click', function(event) {
        if (!event.target.closest('.inventory-actions-dropdown, .inventory-actions-menu.is-floating')) {
            closeInventoryActionMenus();
        }
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            const actionToggle = activeInventoryActionMenu?.button;
            closeInventoryActionMenus();
            actionToggle?.focus();
            closeViewItemModal();
        }
    });

    if (categoryDisplay && categorySelect) {
        categoryDisplay.addEventListener('click', function(event) {
            event.preventDefault();
            const shouldOpen = !categoryWrap.classList.contains('is-open');
            setMedicineTypeOpenState(false);
            setUnitOpenState(false);
            setDispensingUnitOpenState(false);
            setSupplyUsageOpenState(false);
            setCategoryOpenState(shouldOpen);
        });

        categoryOptions.forEach(function(option) {
            option.addEventListener('click', function(event) {
                event.preventDefault();
                categorySelect.value = option.dataset.categoryValue || 'Medicine';
                categorySelect.dispatchEvent(new Event('change', { bubbles: true }));
                syncCategoryDisplay();
                setCategoryOpenState(false);
            });
        });

        categorySelect.addEventListener('change', syncCategoryDisplay);

        syncCategoryDisplay();
    }

    supplyUsageDisplay.addEventListener('click', function(event) {
        event.preventDefault();
        const shouldOpen = !supplyUsageWrap.classList.contains('is-open');
        setCategoryOpenState(false);
        setMedicineTypeOpenState(false);
        setUnitOpenState(false);
        setDispensingUnitOpenState(false);
        setSupplyUsageOpenState(shouldOpen);
    });

    supplyUsageOptions.forEach(function(option) {
        option.addEventListener('click', function(event) {
            event.preventDefault();
            supplyUsageSelect.value = option.dataset.supplyUsageValue;
            supplyUsageSelect.dispatchEvent(new Event('change', { bubbles: true }));
            setSupplyUsageOpenState(false);
            supplyUsageDisplay.focus();
        });
    });

    supplyUsageSelect.addEventListener('change', syncSupplyUsageDisplay);
    document.addEventListener('click', function(event) {
        if (!supplyUsageWrap.contains(event.target)) setSupplyUsageOpenState(false);
    });
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') setSupplyUsageOpenState(false);
    });
    syncSupplyUsageDisplay();

    if (medicineTypeDisplay && medicineTypeMenu && medicineSelect) {
        medicineTypeDisplay.addEventListener('click', function(event) {
            event.preventDefault();
            const shouldOpen = !medicineTypeWrap.classList.contains('is-open');
            setCategoryOpenState(false);
            setUnitOpenState(false);
            setDispensingUnitOpenState(false);
            setMedicineTypeOpenState(shouldOpen);
        });

        medicineTypeMenu.addEventListener('click', function(event) {
            const option = event.target.closest('.inventory-medicine-type-option');
            if (!option) return;
            event.preventDefault();
            medicineSelect.value = option.dataset.medicineTypeValue || '';
            medicineSelect.dispatchEvent(new Event('change', { bubbles: true }));
            syncMedicineTypeDisplay();
            setMedicineTypeOpenState(false);
        });

        medicineSelect.addEventListener('change', syncMedicineTypeDisplay);
        if (medicineTypeCustomInput) {
            medicineTypeCustomInput.addEventListener('input', function() {
                syncMedicineTypeCustom();
                syncMedicineTypeDisplay();
            });
        }

        if (medicineTypeSearch) {
            medicineTypeSearch.addEventListener('input', function(event) {
                filterMedicineTypeOptions(event.target.value);
            });

        medicineTypeSearch.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    setMedicineTypeOpenState(false);
                    medicineTypeDisplay.focus();
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    const firstVisibleOption = medicineTypeOptions.find(function(option) {
                        return option.style.display !== 'none';
                    });

                    if (firstVisibleOption) {
                        firstVisibleOption.click();
                    }
                }
            });
        }

        window.addEventListener('resize', positionMedicineTypeMenu);
        window.addEventListener('scroll', positionMedicineTypeMenu, true);

        document.addEventListener('click', function(event) {
            if (categoryWrap && !categoryWrap.contains(event.target)) {
                setCategoryOpenState(false);
            }

            if (
                medicineTypeWrap &&
                medicineTypeMenu &&
                !medicineTypeWrap.contains(event.target) &&
                !medicineTypeMenu.contains(event.target)
            ) {
                setMedicineTypeOpenState(false);
            }
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                setCategoryOpenState(false);
                setMedicineTypeOpenState(false);
            }
        });

        syncMedicineTypeDisplay();
    }

    if (unitDisplay && unitMenu && unitSelect) {
        unitDisplay.addEventListener('click', function(event) {
            event.preventDefault();
            const shouldOpen = !unitWrap.classList.contains('is-open');
            setCategoryOpenState(false);
            setMedicineTypeOpenState(false);
            setDispensingUnitOpenState(false);
            setUnitOpenState(shouldOpen);
        });

        unitMenu.addEventListener('click', function(event) {
            const option = event.target.closest('.inventory-unit-option');
            if (!option) return;
            event.preventDefault();
            unitSelect.value = option.dataset.unitValue || '';
            unitSelect.dispatchEvent(new Event('change', { bubbles: true }));
            syncUnitDisplay();
            setUnitOpenState(false);
        });

        unitSelect.addEventListener('change', function() {
            syncUnitDisplay();
            toggleDispensingFields();
            syncMinStockUnitLabel();
        });

        if (unitSearch) {
            unitSearch.addEventListener('input', function(event) {
                filterUnitOptions(event.target.value);
            });

            unitSearch.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    setUnitOpenState(false);
                    unitDisplay.focus();
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    const firstVisibleOption = unitOptions.find(function(option) {
                        return option.style.display !== 'none';
                    });

                    if (firstVisibleOption) {
                        firstVisibleOption.click();
                    }
                }
            });
        }

        window.addEventListener('resize', positionUnitMenu);
        window.addEventListener('scroll', positionUnitMenu, true);

        document.addEventListener('click', function(event) {
            if (
                unitWrap &&
                unitMenu &&
                !unitWrap.contains(event.target) &&
                !unitMenu.contains(event.target)
            ) {
                setUnitOpenState(false);
            }
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                setUnitOpenState(false);
            }
        });

        syncUnitDisplay();
    }

    if (dispensingUnitDisplay && dispensingUnitMenu && dispensingUnitSelect) {
        dispensingUnitDisplay.addEventListener('click', function(event) {
            event.preventDefault();
            const shouldOpen = !dispensingUnitWrap.classList.contains('is-open');
            setCategoryOpenState(false);
            setMedicineTypeOpenState(false);
            setUnitOpenState(false);
            setDispensingUnitOpenState(shouldOpen);
        });

        dispensingUnitMenu.addEventListener('click', function(event) {
            const option = event.target.closest('.inventory-dispensing-unit-option');
            if (!option) return;
            event.preventDefault();
            dispensingUnitSelect.value = option.dataset.dispensingUnitValue || '';
            dispensingUnitSelect.dispatchEvent(new Event('change', { bubbles: true }));
            syncDispensingUnitDisplay();
            syncMinStockUnitLabel();
            setDispensingUnitOpenState(false);
        });

        dispensingUnitSelect.addEventListener('change', function() {
            syncDispensingUnitDisplay();
            syncMinStockUnitLabel();
        });

        if (dispensingUnitSearch) {
            dispensingUnitSearch.addEventListener('input', function(event) {
                filterDispensingUnitOptions(event.target.value);
            });

            dispensingUnitSearch.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    setDispensingUnitOpenState(false);
                    dispensingUnitDisplay.focus();
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    const firstVisibleOption = dispensingUnitOptions.find(function(option) {
                        return option.style.display !== 'none';
                    });

                    if (firstVisibleOption) {
                        firstVisibleOption.click();
                    }
                }
            });
        }

        window.addEventListener('resize', positionDispensingUnitMenu);
        window.addEventListener('scroll', positionDispensingUnitMenu, true);

        document.addEventListener('click', function(event) {
            if (
                dispensingUnitWrap &&
                dispensingUnitMenu &&
                !dispensingUnitWrap.contains(event.target) &&
                !dispensingUnitMenu.contains(event.target)
            ) {
                setDispensingUnitOpenState(false);
            }
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                setDispensingUnitOpenState(false);
            }
        });

        syncDispensingUnitDisplay();
    }

    if (itemForm && medicineSelect && medicineTypeDisplay) {
        itemForm.addEventListener('submit', function(event) {
            const category = categorySelect.value;

            if (category === 'Medicine' && !medicineSelect.value) {
                event.preventDefault();
                setMedicineTypeOpenState(true);
                medicineTypeDisplay.focus();
                medicineTypeDisplay.setCustomValidity('Please select a medicine type.');
                medicineTypeDisplay.reportValidity();
                setTimeout(function() {
                    medicineTypeDisplay.setCustomValidity('');
                }, 0);
            } else if (category === 'Medicine' && medicineSelect.value === '__custom__' && (!medicineTypeCustomInput || !medicineTypeCustomInput.value.trim())) {
                event.preventDefault();
                setMedicineTypeOpenState(true);
                if (medicineTypeCustomInput) {
                    medicineTypeCustomInput.focus();
                }
            }
        });
    }

    const clearHighlightQueryParam = function (paramName) {
        const url = new URL(window.location.href);
        if (!url.searchParams.has(paramName)) {
            return;
        }
        url.searchParams.delete(paramName);
        window.history.replaceState({}, document.title, url.toString());
    };

    window.onclick = function(event) {
        if (inventoryImportManagerModal && event.target === inventoryImportManagerModal) closeInventoryImportManagerModal();
        if (inventoryImportDraftsModal && event.target === inventoryImportDraftsModal) closeInventoryImportDraftsModal();
        if (itemModal && event.target == itemModal) {
            closeModal();
        }
        if (inventoryImportModal && event.target == inventoryImportModal) {
            closeInventoryImportModal();
        }
        if (inventoryImportReviewModal && event.target == inventoryImportReviewModal) {
            closeInventoryImportReviewModal();
        }
    }

    if (inventoryImportModal && inventoryImportModal.dataset.openOnLoad === 'true') {
        inventoryImportModal.style.display = 'flex';
    }

    if (inventoryImportReviewModal && inventoryImportReviewModal.dataset.openOnLoad === 'true') {
        inventoryImportReviewModal.style.display = 'flex';
    }

    if (highlightedRow) {
        setTimeout(function () {
            highlightedRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, 180);
        setTimeout(function () {
            highlightedRow.classList.remove('inventory-row-highlight');
            clearHighlightQueryParam('highlight_item');
        }, 5000);
    }

    if (highlightedExpiredRow) {
        setTimeout(function () {
            highlightedExpiredRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, 180);
        setTimeout(function () {
            highlightedExpiredRow.classList.remove('inventory-row-highlight-expired');
            clearHighlightQueryParam('highlight_item');
        }, 5000);
    }

    if (inventorySearchInput) {
        function inventoryRowMatchesFilters(row) {
            const searchTerm = inventorySearchInput.value.trim().toLowerCase();
            const rowText = row.innerText.toLowerCase();
            const category = row.dataset.category || '';
            const medicineType = row.dataset.medicineType || '';
            const stock = Number(row.dataset.stock || 0);
            const effectiveQty = Number(row.dataset.effectiveQty ?? row.dataset.stock ?? 0);
            const minimumStock = Number(row.dataset.minimumStock || 10);
            const matchesSearch = rowText.includes(searchTerm);
            const matchesFilter = activeInventoryFilter === 'all'
                || activeInventoryFilter === category
                || (activeInventoryFilter === 'low' && stock > 0 && effectiveQty <= minimumStock)
                || (activeInventoryFilter === 'out' && stock <= 0)
                || (activeInventoryFilter === 'near-expiry' && row.dataset.nearExpiry === 'true');
            const matchesMedicineType = activeInventoryFilter !== 'medicine'
                || activeMedicineTypeFilter === 'all'
                || medicineType === activeMedicineTypeFilter;

            return matchesSearch && matchesFilter && matchesMedicineType;
        }

        function inventoryPaginationRange(totalPages) {
            if (totalPages <= 5) {
                return Array.from({ length: totalPages }, function(_, index) { return index + 1; });
            }

            let start = Math.max(1, currentInventoryPage - 2);
            let end = Math.min(totalPages, start + 4);
            start = Math.max(1, end - 4);

            return Array.from({ length: end - start + 1 }, function(_, index) { return start + index; });
        }

        function syncInventoryPageSize() {
            const selectedOption = inventoryPageSizeOptions.find(function(option) {
                return (option.dataset.inventoryPageSize || '') === currentInventoryPageSize;
            });

            if (inventoryPageSizeLabel) {
                inventoryPageSizeLabel.textContent = selectedOption ? selectedOption.textContent.trim() : '20 per page';
            }

            inventoryPageSizeOptions.forEach(function(option) {
                const isSelected = (option.dataset.inventoryPageSize || '') === currentInventoryPageSize;
                option.classList.toggle('is-selected', isSelected);
                option.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            });
        }

        function applyInventoryFilters(resetPage = true) {
            closeInventoryActionMenus();
            if (resetPage) {
                currentInventoryPage = 1;
            }

            const matchingRows = inventoryRows.filter(inventoryRowMatchesFilters);
            const numericPageSize = currentInventoryPageSize === 'all'
                ? Math.max(matchingRows.length, 1)
                : Math.max(1, Number.parseInt(currentInventoryPageSize, 10) || 20);
            const totalPages = Math.max(1, Math.ceil(matchingRows.length / numericPageSize));
            currentInventoryPage = Math.min(Math.max(1, currentInventoryPage), totalPages);

            const firstVisibleIndex = (currentInventoryPage - 1) * numericPageSize;
            const visibleRows = new Set(matchingRows.slice(firstVisibleIndex, firstVisibleIndex + numericPageSize));

            inventoryRows.forEach(function(row) {
                row.style.display = visibleRows.has(row) ? '' : 'none';
            });

            if (inventoryPaginationSummary) {
                if (matchingRows.length === 0) {
                    inventoryPaginationSummary.textContent = 'Showing 0 of 0 records';
                } else {
                    const firstRecord = firstVisibleIndex + 1;
                    const lastRecord = Math.min(firstVisibleIndex + numericPageSize, matchingRows.length);
                    inventoryPaginationSummary.textContent = 'Showing ' + firstRecord + ' to ' + lastRecord + ' of ' + matchingRows.length + ' records';
                }
            }

            if (inventoryPaginationPrevious) {
                inventoryPaginationPrevious.disabled = currentInventoryPage <= 1;
            }

            if (inventoryPaginationNext) {
                inventoryPaginationNext.disabled = currentInventoryPage >= totalPages;
            }

            if (inventoryPaginationPages) {
                inventoryPaginationPages.replaceChildren();
                inventoryPaginationRange(totalPages).forEach(function(pageNumber) {
                    const pageButton = document.createElement('button');
                    pageButton.type = 'button';
                    pageButton.className = 'inventory-pagination-btn' + (pageNumber === currentInventoryPage ? ' is-active' : '');
                    pageButton.textContent = String(pageNumber);
                    pageButton.setAttribute('aria-label', 'Page ' + pageNumber);

                    if (pageNumber === currentInventoryPage) {
                        pageButton.disabled = true;
                        pageButton.setAttribute('aria-current', 'page');
                    } else {
                        pageButton.addEventListener('click', function() {
                            currentInventoryPage = pageNumber;
                            applyInventoryFilters(false);
                        });
                    }

                    inventoryPaginationPages.appendChild(pageButton);
                });
            }

            if (inventoryPagination) {
                inventoryPagination.hidden = matchingRows.length === 0;
            }

            syncInventoryPageSize();
        }

        inventorySearchInput.addEventListener('input', function() {
            applyInventoryFilters();
        });

        const inventoryFilterBar    = document.getElementById('inventoryFilterBar');
        const inventoryFilterAllBtn = document.getElementById('inventoryFilterAllBtn');
        const inventoryFilterShell  = document.getElementById('inventoryFilterShell');

        function updateMedicineTypeFilterBarVisibility() {
            if (!inventoryMedicineTypeBar) return;
            const shouldShow = activeInventoryFilter === 'medicine';
            inventoryMedicineTypeBar.classList.toggle('is-visible', shouldShow);
        }

        function setMedicineTypeFilter(filter) {
            activeMedicineTypeFilter = filter || 'all';
            inventoryMedicineTypeItems.forEach(function(item) {
                item.classList.toggle('is-active', item.dataset.medicineFilter === activeMedicineTypeFilter);
            });
            updateMedicineTypeFilterBarVisibility();
            applyInventoryFilters();
        }

        function setInventoryFilter(filter) {
            activeInventoryFilter = filter || 'all';
            inventoryFilterItems.forEach(function(item) {
                item.classList.toggle('is-active', item.dataset.inventoryFilter === activeInventoryFilter);
            });

            if (activeInventoryFilter !== 'medicine') {
                setMedicineTypeFilter('all');
            } else {
                updateMedicineTypeFilterBarVisibility();
            }

            applyInventoryFilters();
        }

        inventoryMedicineTypeItems.forEach(function(item) {
            item.addEventListener('click', function() {
                setMedicineTypeFilter(item.dataset.medicineFilter || 'all');
                collapseFilterBar();
                updateMedicineTypeFilterBarVisibility();
            });
        });

        function collapseFilterBar() {
            if (inventoryFilterShell) inventoryFilterShell.classList.remove('is-open');
            if (inventoryFilterToggle) inventoryFilterToggle.setAttribute('aria-expanded', 'false');
            if (inventoryFilterMenu) inventoryFilterMenu.setAttribute('aria-hidden', 'true');
        }

        // All pill — toggles the option pills open/closed
        if (inventoryFilterToggle && inventoryFilterShell) {
            inventoryFilterToggle.addEventListener('click', function(event) {
                event.stopPropagation();
                const opening = !inventoryFilterShell.classList.contains('is-open');
                inventoryFilterShell.classList.toggle('is-open', opening);
                inventoryFilterToggle.setAttribute('aria-expanded', opening ? 'true' : 'false');
                if (inventoryFilterMenu) {
                    inventoryFilterMenu.setAttribute('aria-hidden', opening ? 'false' : 'true');
                }
            });
        }

        // Option pills — apply filter then collapse
        inventoryFilterItems.forEach(function(item) {
            item.addEventListener('click', function() {
                setInventoryFilter(item.dataset.inventoryFilter || 'all');
                collapseFilterBar();
            });
        });

        if (inventoryPaginationPrevious) {
            inventoryPaginationPrevious.addEventListener('click', function() {
                if (currentInventoryPage <= 1) return;
                currentInventoryPage -= 1;
                applyInventoryFilters(false);
            });
        }

        if (inventoryPaginationNext) {
            inventoryPaginationNext.addEventListener('click', function() {
                currentInventoryPage += 1;
                applyInventoryFilters(false);
            });
        }

        if (inventoryPageSizeTrigger && inventoryPageSize) {
            inventoryPageSizeTrigger.addEventListener('click', function(event) {
                event.stopPropagation();
                const opening = !inventoryPageSize.classList.contains('is-open');
                inventoryPageSize.classList.toggle('is-open', opening);
                inventoryPageSizeTrigger.setAttribute('aria-expanded', opening ? 'true' : 'false');
            });
        }

        inventoryPageSizeOptions.forEach(function(option) {
            option.addEventListener('click', function() {
                currentInventoryPageSize = option.dataset.inventoryPageSize || '20';
                currentInventoryPage = 1;
                inventoryPageSize?.classList.remove('is-open');
                inventoryPageSizeTrigger?.setAttribute('aria-expanded', 'false');
                applyInventoryFilters(false);
            });
        });

        // Click outside — collapse
        document.addEventListener('click', function(event) {
            if (inventoryFilterShell && !inventoryFilterShell.contains(event.target)) {
                collapseFilterBar();
            }

            if (inventoryPageSize && !inventoryPageSize.contains(event.target)) {
                inventoryPageSize.classList.remove('is-open');
                inventoryPageSizeTrigger?.setAttribute('aria-expanded', 'false');
            }
        });

        applyInventoryFilters(false);
    }

    if (inventorySearchShell && inventorySearchInput) {
        inventorySearchShell.classList.add('is-open');
    }

    const minStockUnitLabel = document.getElementById('iMinStockUnitLabel');

    function syncDispensingQuantityCopy() {
        const equation = document.getElementById('iDispensingQuantityEquation');
        const help = document.getElementById('iDispensingQuantityHelp');
        if (!equation || !help || !unitInput || !dispensingUnitInput || !unitsPerStockUnitInput) return;

        const stockUnit = unitInput.value.trim();
        const dispensingUnit = dispensingUnitInput.value.trim();
        equation.hidden = !stockUnit || !dispensingUnit;
        if (equation.hidden) {
            equation.textContent = '';
            help.textContent = 'Select a dispensing unit to see the conversion.';
            return;
        }

        const directMatch = dispensingUnit.toLowerCase() === stockUnit.toLowerCase();
        const quantity = unitsPerStockUnitInput.value.trim();
        const shownQuantity = directMatch ? '1' : (quantity !== '' && unitsPerStockUnitInput.validity.valid ? quantity : '...');
        equation.textContent = `1 ${stockUnit} = ${shownQuantity} ${dispensingUnit}`;
        help.textContent = directMatch
            ? 'Same unit: automatically set to 1 (1:1).'
            : 'Use the quantity stated on the product label, not the quantity you want to issue.';
    }

    function syncMinStockUnitLabel() {
        syncDispensingQuantityCopy();
        if (!minStockUnitLabel || !unitInput) return;
        const stockUnit      = unitInput.value.trim() || 'pcs';
        const dispensingInput = document.getElementById('iDispensingUnit');
        const unitsPerInput   = document.getElementById('iUnitsPerStockUnit');
        const dispensingUnit  = (dispensingInput ? dispensingInput.value.trim() : '');
        const unitsPerStock   = parseInt(unitsPerInput ? unitsPerInput.value : '0', 10) || 0;
        const hasDirectMatch  = dispensingUnit !== '' && dispensingUnit.toLowerCase() === stockUnit.toLowerCase();
        const hasConversion   = dispensingUnit !== '' && !hasDirectMatch && unitsPerStock > 1;

        // Show dispensing unit in the label when conversion is active
        minStockUnitLabel.textContent = hasConversion ? dispensingUnit : stockUnit;

        const note = document.getElementById('iMinStockNote');
        if (!note) return;
        note.textContent = hasConversion
            ? `Enter min in ${dispensingUnit}. 1 ${stockUnit} = ${unitsPerStock} ${dispensingUnit}.`
            : `Value is in the stock unit (${stockUnit}).`;
    }

    if (unitInput) {
        unitInput.addEventListener('input',  () => { syncUnitDisplay(); toggleDispensingFields(); syncMinStockUnitLabel(); });
        unitInput.addEventListener('change', () => { syncUnitDisplay(); toggleDispensingFields(); syncMinStockUnitLabel(); });
    }

    const dispensingUnitWatcher   = document.getElementById('iDispensingUnit');
    const unitsPerStockUnitWatcher = document.getElementById('iUnitsPerStockUnit');
    if (dispensingUnitWatcher) {
        dispensingUnitWatcher.addEventListener('input',  () => { syncDispensingUnitDisplay(); syncDirectDispensingUnit(); syncMinStockUnitLabel(); });
        dispensingUnitWatcher.addEventListener('change', () => { syncDispensingUnitDisplay(); syncDirectDispensingUnit(); syncMinStockUnitLabel(); });
    }
    if (unitsPerStockUnitWatcher) unitsPerStockUnitWatcher.addEventListener('input', syncMinStockUnitLabel);

    const inventoryPostConfirmDialog = document.getElementById('inventoryPostConfirmDialog');
    const inventoryPostConfirmTitle = document.getElementById('inventoryPostConfirmTitle');
    const inventoryPostConfirmCopy = document.getElementById('inventoryPostConfirmCopy');
    const inventoryPostConfirmCancel = document.getElementById('inventoryPostConfirmCancel');
    const inventoryPostConfirmProceed = document.getElementById('inventoryPostConfirmProceed');
    let pendingInventoryPost = null;
    let confirmedInventoryForm = null;
    let confirmedInventorySubmitter = null;

    function inventoryPostDetails(form, submitter) {
        const action = submitter?.hasAttribute('formaction') ? submitter.formAction : form.action;
        const path = new URL(action || window.location.href, window.location.href).pathname.replace(/\/$/, '');

        if (path.endsWith('/inventory/import/analyze')) {
            return {
                title: 'Analyze Inventory Upload?',
                message: 'Upload this file for analysis? This creates a review preview and does not change inventory stock yet.',
                confirm: 'Analyze Upload',
            };
        }
        if (path.endsWith('/inventory/import/commit')) {
            const selectedCount = form.querySelectorAll('.inventory-import-row-select:checked').length;
            if (selectedCount === 0) return null;
            const updateCount = Array.from(form.querySelectorAll('.inventory-import-row-select:checked')).filter(function (checkbox) {
                return Boolean(checkbox.closest('tr')?.querySelector('input[name$="[matched_item_id]"]')?.value);
            }).length;
            return {
                title: 'Import Inventory Items?',
                message: `Import ${selectedCount} selected row${selectedCount === 1 ? '' : 's'}? ${selectedCount - updateCount} new item(s), ${updateCount} existing item(s) to update. Unchecked or failed rows will stay in Pending Imports.`,
                confirm: 'Import Items',
            };
        }
        if (path.endsWith('/inventory/import/pending')) return null;
        if (path.endsWith('/inventory/import/clear')) {
            return {
                title: 'Discard Pending Import?',
                message: 'Discard the remaining pending rows? Successfully imported items and existing inventory stock will not be deleted or changed.',
                confirm: 'Discard Pending',
            };
        }
        if (/\/inventory\/\d+\/restock$/.test(path)) {
            const quantity = document.getElementById('restockQuantity')?.value || 'the entered quantity';
            const item = document.getElementById('restockItemName')?.textContent?.split('. Current stock:')[0] || 'this item';
            return {
                title: 'Confirm Restock?',
                message: `Add ${quantity} to ${item}? This will increase its recorded stock.`,
                confirm: 'Save Restock',
            };
        }
        if (/\/inventory\/\d+\/issue$/.test(path)) {
            const quantity = document.getElementById('issueQuantity')?.value || 'the entered quantity';
            const item = document.getElementById('issueItemReadonly')?.value || 'this item';
            const selectedAppointment = document.getElementById('issueAppointmentId')?.value
                ? document.getElementById('issuePatientSelectedName')?.textContent : '';
            return {
                title: 'Confirm Stock Issue?',
                message: `Record ${quantity} ${document.getElementById('issueUnitLabel')?.textContent || ''} issued from ${item}? This will reduce its recorded stock.`
                    + (selectedAppointment ? ` Save to appointment: ${selectedAppointment}.` : ''),
                confirm: 'Record Issue',
            };
        }
        if (form.id === 'itemForm') {
            const submitLabel = (submitter?.textContent || '').trim();
            const isUpdate = Boolean(form.querySelector('input[name="_method"][value="PUT"]'));
            const itemName = document.getElementById('iName')?.value?.trim();
            return {
                title: isUpdate ? 'Update Inventory Item?' : 'Save Inventory Item?',
                message: `${isUpdate ? 'Save changes to' : 'Add'} ${itemName || 'this item'} in inventory?`,
                confirm: submitLabel || (isUpdate ? 'Update Item' : 'Save Item'),
            };
        }

        return {
            title: 'Confirm Inventory Action',
            message: 'Continue with this inventory action?',
            confirm: (submitter?.textContent || 'Confirm').trim(),
        };
    }

    document.addEventListener('submit', function(event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.method.toUpperCase() !== 'POST') return;
        if (['inventoryUnitForm', 'inventoryMedicineTypeForm'].includes(form.id)) return;

        const submitter = event.submitter || null;
        if (confirmedInventoryForm === form && confirmedInventorySubmitter === submitter) {
            confirmedInventoryForm = null;
            confirmedInventorySubmitter = null;
            return;
        }

        const action = submitter?.hasAttribute('formaction') ? submitter.formAction : form.action;
        const path = new URL(action || window.location.href, window.location.href).pathname;
        if (!path.includes('/admin/inventory/') && !['itemForm', 'restockForm', 'issueForm', 'inventoryImportAnalyzeForm', 'inventoryImportCommitForm'].includes(form.id)) return;

        const confirmation = inventoryPostDetails(form, submitter);
        if (!confirmation || !inventoryPostConfirmDialog?.showModal) return;

        event.preventDefault();
        event.stopImmediatePropagation();
        pendingInventoryPost = { form, submitter };
        if (inventoryPostConfirmTitle) inventoryPostConfirmTitle.textContent = confirmation.title;
        if (inventoryPostConfirmCopy) inventoryPostConfirmCopy.textContent = confirmation.message;
        if (inventoryPostConfirmProceed) inventoryPostConfirmProceed.textContent = confirmation.confirm;
        if (!inventoryPostConfirmDialog.open) inventoryPostConfirmDialog.showModal();
        inventoryPostConfirmProceed?.focus({ preventScroll: true });
    }, true);

    function closeInventoryPostConfirm() {
        if (inventoryPostConfirmDialog?.open) inventoryPostConfirmDialog.close();
        pendingInventoryPost = null;
    }

    inventoryPostConfirmCancel?.addEventListener('click', closeInventoryPostConfirm);
    inventoryPostConfirmDialog?.addEventListener('cancel', function() {
        pendingInventoryPost = null;
    });
    inventoryPostConfirmProceed?.addEventListener('click', function() {
        if (!pendingInventoryPost) return;
        const { form, submitter } = pendingInventoryPost;
        pendingInventoryPost = null;
        confirmedInventoryForm = form;
        confirmedInventorySubmitter = submitter;
        if (inventoryPostConfirmDialog?.open) inventoryPostConfirmDialog.close();
        if (submitter) form.requestSubmit(submitter);
        else form.requestSubmit();
        window.setTimeout(function() {
            if (confirmedInventoryForm === form) {
                confirmedInventoryForm = null;
                confirmedInventorySubmitter = null;
            }
        }, 0);
    });
</script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/inventory-appointment-lookup.js') }}?v={{ filemtime(public_path('js/inventory-appointment-lookup.js')) }}"></script>
@endpush

