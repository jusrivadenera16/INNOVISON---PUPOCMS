@extends('layouts.admin')

@section('title', 'Health Records')

@push('styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    body:has(.health-records-overview) .main {
        background:
            linear-gradient(180deg, rgba(255, 255, 255, 0.84), rgba(255, 255, 255, 0.84)),
            url('{{ asset("images/admin-bg-light.png") }}?v={{ is_file(public_path("images/admin-bg-light.png")) ? md5_file(public_path("images/admin-bg-light.png")) : "missing" }}') center center / 100% 100% no-repeat fixed !important;
    }

    html[data-theme="dark"] body:has(.health-records-overview) .main {
        background:
            linear-gradient(180deg, rgba(42, 14, 22, 0.78), rgba(42, 14, 22, 0.78)),
            url('{{ asset("images/admin-bg-dark.png") }}?v={{ is_file(public_path("images/admin-bg-dark.png")) ? md5_file(public_path("images/admin-bg-dark.png")) : "missing" }}') center center / 100% 100% no-repeat fixed !important;
    }

    /* Table & Card Styling */
    .card {
        background: #fff;
        border-radius: 12px;
        padding: 24px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        border: 1px solid #f0f0f0;
        height: 100%; /* Para pantay ang taas nila */
    }
    .card.awaiting-links-btn {
        background: linear-gradient(135deg, #7f1d1d 0%, #991b1b 55%, #b91c1c 100%) !important;
        border: 1px solid #991b1b !important;
        color: #ffffff !important;
        cursor: pointer;
        transition: all 0.3s ease;
        box-shadow: 0 4px 12px rgba(112, 19, 27, 0.2) !important;
        position: relative;
        overflow: hidden;
    }
    .card.awaiting-links-btn * {
        background-color: transparent !important;
        color: #ffffff !important;
    }
    .card.awaiting-links-btn .health-summary-label {
        color: #ffffff !important;
    }
    .card.awaiting-links-btn .health-summary-label span {
        color: #ffffff !important;
    }
    .card.awaiting-links-btn h3 {
        color: #ffffff !important;
    }
    .card.awaiting-links-btn svg {
        stroke: #ffffff !important;
        color: #ffffff !important;
    }
    .workflow-card-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        color: #ffffff;
        flex: 0 0 34px;
        width: 34px;
        height: 34px;
    }
    .workflow-card-icon svg {
        width: 30px !important;
        height: 30px !important;
        stroke-width: 2.1;
    }
    .workflow-card-divider {
        width: 2px;
        height: 54px;
        align-self: center;
        background: rgba(255, 255, 255, 0.72);
        border-radius: 999px;
        box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.12);
        flex: 0 0 auto;
        position: relative;
        z-index: 2;
    }
    .workflow-card-text {
        flex: 1;
        min-width: 0;
        padding-right: 10px;
    }
    .workflow-card-text small {
        overflow-wrap: anywhere;
    }
    .workflow-card-label {
        display: block;
        font-size: 9px;
        font-weight: 800;
        line-height: 1.18;
        letter-spacing: 0.8px;
        text-transform: uppercase;
    }
    .workflow-card-count {
        margin: 3px 0 0 0;
        font-size: 22px;
        font-weight: 800;
        line-height: 1;
        color: #ffffff;
    }
    .card.awaiting-links-btn:hover .workflow-card-divider {
        background: rgba(112, 19, 27, 0.72);
        box-shadow: 0 0 0 1px rgba(112, 19, 27, 0.12);
    }
    .awaiting-links-btn::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg,
            rgba(255, 248, 196, 0) 0%,
            rgba(255, 239, 181, 0.14) 22%,
            rgba(255, 239, 181, 0.52) 48%,
            rgba(255, 239, 181, 0.14) 72%,
            rgba(255, 248, 196, 0) 100%);
        transform: translateX(-135%);
        transition: transform 1.5s ease;
        z-index: -1;
    }
    .awaiting-links-btn:hover {
        transform: translateY(-1px);
        background: #facc15 !important;
        color: #70131B !important;
        border-color: #facc15 !important;
        box-shadow: 0 14px 24px rgba(112, 19, 27, 0.2);
    }
    .card.awaiting-links-btn:hover * {
        color: #70131B !important;
    }
    .card.awaiting-links-btn:hover h3 {
        color: #70131B !important;
    }
    .card.awaiting-links-btn:hover small {
        color: #70131B !important;
    }
    .card.awaiting-links-btn:hover svg {
        stroke: #70131B !important;
        color: #70131B !important;
    }
    .awaiting-links-btn:hover::before {
        transform: translateX(135%);
    }
    .awaiting-links-btn:active {
        transform: translateY(0);
    }

    /* Read-only workflow modal styling */
    .awaiting-links-modal-shell {
        width: min(980px, 96%);
        max-height: 85vh;
        overflow: hidden;
        border-radius: 18px;
        background: #ffffff;
        box-shadow: 0 26px 60px rgba(15, 23, 42, 0.24);
        border: 1px solid rgba(255,255,255,0.5);
        display: flex;
        flex-direction: column;
    }
    .awaiting-links-modal-head {
        position: relative;
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        padding: 24px;
        background: linear-gradient(135deg, #7f1d1d, #991b1b 55%, #b91c1c);
        color: #ffffff;
        border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    .awaiting-links-modal-head-main {
        display: flex;
        align-items: flex-start;
        gap: 16px;
        min-width: 0;
    }
    .awaiting-links-modal-badge {
        width: 48px;
        height: 48px;
        flex: 0 0 auto;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255,255,255,0.2);
        border-radius: 12px;
        font-weight: 700;
        font-size: 16px;
        color: #ffffff;
        border: 1px solid rgba(255,255,255,0.3);
    }
    .awaiting-links-modal-copy h3 {
        margin: 0 0 4px 0;
        font-size: 18px;
        font-weight: 700;
        color: #ffffff !important;
    }
    .awaiting-links-modal-copy p {
        margin: 0;
        font-size: 13px;
        color: #ffffff !important;
    }
    .awaiting-links-modal-close {
        flex: 0 0 auto;
        background: rgba(255,255,255,0.15);
        border: 1px solid rgba(255,255,255,0.2);
        border-radius: 50%;
        width: 44px;
        height: 44px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #ffffff;
        cursor: pointer;
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
    }
    .awaiting-links-modal-close::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg,
            rgba(255, 248, 196, 0) 0%,
            rgba(255, 239, 181, 0.14) 22%,
            rgba(255, 239, 181, 0.52) 48%,
            rgba(255, 239, 181, 0.14) 72%,
            rgba(255, 248, 196, 0) 100%);
        transform: translateX(-135%);
        transition: transform 1.5s ease;
        border-radius: 50%;
        z-index: 0;
    }
    .awaiting-links-modal-close:hover {
        color: #70131B;
        background: #facc15;
        border-color: #facc15;
    }
    .awaiting-links-modal-close:hover::before {
        transform: translateX(135%);
    }
    .awaiting-links-modal-close svg {
        width: 20px;
        height: 20px;
        stroke-width: 2.5;
        stroke: currentColor;
        fill: none;
        position: relative;
        z-index: 1;
    }
    .awaiting-links-modal-body {
        flex: 1;
        overflow-y: auto;
        padding: 24px;
    }
    .awaiting-links-modal-body table {
        width: 100%;
        border-collapse: collapse;
    }
    .awaiting-links-modal-body thead tr {
        border-bottom: 2px solid #e2e8f0;
    }
    .awaiting-links-modal-body th {
        text-align: left;
        padding: 14px 16px;
        font-size: 12px;
        font-weight: 800;
        color: #475569;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .awaiting-links-modal-body tbody tr {
        border-bottom: 1px solid #f1f5f9;
        transition: background-color 0.2s ease;
    }
    .awaiting-links-modal-body tbody tr:hover {
        background-color: #f8fafc;
    }
    .awaiting-links-modal-body td {
        padding: 16px;
        color: #334155;
        font-size: 14px;
    }
    .awaiting-info-row {
        display: grid;
        gap: 4px;
        padding: 12px 14px;
        border-radius: 12px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        background: #fffaf7;
    }
    .awaiting-info-row span {
        color: #64748b;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .08em;
    }
    .awaiting-info-row strong {
        color: #111827;
        font-size: 14px;
        font-weight: 900;
        word-break: break-word;
    }
    .readonly-modal-tools { display: flex; align-items: center; gap: 12px; margin-bottom: 18px; position: relative; z-index: 5; }
    #pendingApprovalInfoModal .readonly-modal-tools,
    #pendingConditionalInfoModal .readonly-modal-tools { z-index: 30; }
    #pendingApprovalInfoModal .pending-approval-list,
    #pendingConditionalInfoModal .pending-approval-list { min-height: min(330px, 45vh); align-content: start; position: relative; z-index: 0; }
    #pendingApprovalInfoModal .readonly-modal-pagination,
    #pendingConditionalInfoModal .readonly-modal-pagination { position: relative; z-index: 1; }
    .readonly-modal-pagination[hidden], .pending-approval-empty[hidden] { display: none !important; }
    .readonly-modal-tools .readonly-modal-search { order: 1; flex: 1 1 auto; min-width: 0; margin: 0; position: relative; top: auto; }
    .readonly-user-category-label { order: 2; flex: 0 0 180px; min-width: 0; }
    .readonly-user-category-label .premium-select-shell { width: 100%; }
    .readonly-user-category-label .premium-select-button { min-height: 44px; padding: 10px 14px; border-radius: 12px; font-size: 12px; }
    .readonly-user-category-label .premium-select-menu { top: calc(100% + 8px); bottom: auto; max-height: min(310px, 45vh); overflow-y: auto; border-radius: 12px; }
    .readonly-user-category-label .premium-select-option { position: relative; isolation: isolate; overflow: hidden; flex-shrink: 0; min-height: 36px; border-radius: 8px; transition: background .18s ease, color .18s ease; }
    .readonly-user-category-label .premium-select-option > span { position: relative; z-index: 1; }
    .readonly-user-category-label .premium-select-option::before { content: ''; position: absolute; inset: 0; background: linear-gradient(110deg, transparent 15%, #fff7bd 50%, transparent 85%); transform: translateX(-110%); pointer-events: none; }
    .readonly-user-category-label .premium-select-option:hover::before,
    .readonly-user-category-label .premium-select-option:focus-visible::before { animation: readonlyCategorySweep .65s ease-out; }
    @keyframes readonlyCategorySweep { from { transform: translateX(-110%); } to { transform: translateX(110%); } }
    .readonly-user-category-label .premium-select-option.is-selected,
    html[data-theme="dark"] .readonly-user-category-label .premium-select-option.is-selected { background: #801b2d !important; color: #fff !important; border-color: #801b2d !important; }
    .readonly-user-category-label .premium-select-option:hover,
    .readonly-user-category-label .premium-select-option:focus-visible,
    html[data-theme="dark"] .readonly-user-category-label .premium-select-option:hover,
    html[data-theme="dark"] .readonly-user-category-label .premium-select-option:focus-visible { background: #facc15 !important; color: #70131b !important; border-color: #facc15 !important; outline: none; }
    @media (prefers-reduced-motion: reduce) { .readonly-user-category-label .premium-select-option::before { animation: none !important; } }
    .readonly-user-category-label select { width: 100%; padding: 12px; border: 1px solid #cbd5e1; border-radius: 12px; font: inherit; background: #fff; color: #70131b; }
    @media (max-width: 620px) { .readonly-modal-tools { flex-direction: column; } .readonly-user-category-label { flex: 0 0 auto; width: 100%; } .readonly-modal-tools .readonly-modal-search { width: 100%; box-sizing: border-box; } }
    .readonly-modal-search {
        position: sticky;
        top: -24px;
        z-index: 4;
        display: flex;
        align-items: center;
        gap: 10px;
        margin: -4px 0 18px;
        padding: 12px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        border-radius: 16px;
        background: rgba(255, 255, 255, 0.96);
        box-shadow: 0 14px 28px rgba(15, 23, 42, 0.08);
    }

    .readonly-modal-search:focus-within {
        border-color: rgba(112, 19, 27, 0.12);
        box-shadow: 0 14px 28px rgba(15, 23, 42, 0.08);
    }
    .readonly-modal-search svg {
        width: 18px;
        height: 18px;
        color: #70131B;
        flex: 0 0 auto;
    }
    .readonly-modal-search input {
        width: 100%;
        border: 0;
        outline: none !important;
        background: transparent;
        color: #111827;
        font-size: 14px;
        font-weight: 800;
        box-shadow: none !important;
        appearance: none;
        -webkit-appearance: none;
    }
    .readonly-modal-search input:focus {
        outline: none !important;
        border-color: transparent !important;
        box-shadow: none !important;
        background: transparent;
    }
    .readonly-modal-search input::placeholder {
        color: #94a3b8;
        font-weight: 700;
    }
    .readonly-search-empty {
        display: none;
        padding: 18px;
        border: 1px dashed rgba(112, 19, 27, 0.24);
        border-radius: 14px;
        background: #fffaf7;
        color: #64748b;
        font-size: 13px;
        font-weight: 800;
        text-align: center;
    }
    .readonly-search-empty.is-visible {
        display: block;
    }
    .pending-approval-list {
        display: grid;
        gap: 12px;
    }
    .pending-approval-card {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        gap: 14px;
        padding: 14px 16px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        border-radius: 14px;
        background: #fffaf7;
        transition: background-color 0.2s ease, border-color 0.2s ease, transform 0.2s ease;
    }
    .pending-approval-card:hover {
        background: #fff7df;
        border-color: rgba(112, 19, 27, 0.24);
        transform: translateY(-1px);
    }
    .pending-approval-name {
        margin: 0;
        color: #111827;
        font-size: 14px;
        font-weight: 900;
    }
    .pending-approval-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 6px 12px;
        margin-top: 5px;
        color: #64748b;
        font-size: 12px;
        font-weight: 700;
    }
    .pending-approval-empty {
        padding: 28px;
        border: 1px dashed rgba(112, 19, 27, 0.18);
        border-radius: 16px;
        color: #64748b;
        text-align: center;
        font-size: 14px;
        font-weight: 700;
    }
    .readonly-modal-pagination {
        display: none;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-top: 16px;
        padding: 14px 18px;
        border: 1px solid #edf2f7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 10px 24px rgba(15, 23, 42, 0.04);
    }
    .readonly-modal-pagination.is-visible {
        display: flex;
    }
    .readonly-pagination-summary {
        color: #64748b;
        font-size: 12px;
        font-weight: 900;
    }
    .readonly-pagination-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        justify-content: center;
        flex-wrap: wrap;
    }
    .readonly-pagination-btn {
        min-width: 38px;
        min-height: 38px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #fff;
        color: #334155;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        padding: 0 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease, transform 0.2s ease, box-shadow .2s ease;
    }
    .readonly-pagination-btn:hover:not(:disabled) {
        background: #fff7ed;
        border-color: #f8cfd4;
        color: #70131B;
        transform: translateY(-2px) scale(1.04);
        box-shadow: 0 10px 20px rgba(112, 19, 27, .10);
    }
    .readonly-pagination-btn.is-active,
    .readonly-pagination-btn.is-active:hover:not(:disabled) {
        background: #7f0010;
        border-color: #7f0010;
        color: #ffffff !important;
        box-shadow: 0 12px 24px rgba(127, 0, 16, 0.18);
        transform: translateY(-1px);
    }
    .readonly-pagination-btn:disabled {
        cursor: not-allowed;
        opacity: 0.45;
    }
    .readonly-pagination-btn.is-active:disabled {
        opacity: 1;
    }
    .readonly-pagination-per-page {
        min-height: 38px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        padding: 0 12px;
        font-size: 12px;
        font-weight: 900;
    }
    .readonly-pagination-per-page-form {
        margin: 0;
    }
    .readonly-pagination-per-page-select {
        min-height: 38px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        padding: 0 34px 0 12px;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        appearance: none;
        background-image:
            linear-gradient(135deg, transparent 50%, #70131B 50%),
            linear-gradient(45deg, #70131B 50%, transparent 50%);
        background-position:
            calc(100% - 17px) 50%,
            calc(100% - 11px) 50%;
        background-size: 6px 6px, 6px 6px;
        background-repeat: no-repeat;
        transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease;
    }
    .readonly-pagination-per-page-select:hover,
    .readonly-pagination-per-page-select:focus {
        outline: none;
        border-color: rgba(112, 19, 27, .32);
        box-shadow: 0 10px 20px rgba(112, 19, 27, .10);
        transform: translateY(-1px);
    }
    .premium-select-native {
        position: absolute !important;
        width: 1px !important;
        height: 1px !important;
        opacity: 0 !important;
        pointer-events: none !important;
    }
    .premium-select-shell {
        position: relative;
        display: inline-flex;
        min-width: 132px;
        z-index: 20;
    }
    .premium-select-button {
        width: 100%;
        min-height: 38px;
        display: inline-flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 0 12px;
        border-radius: 9px;
        border: 1px solid rgba(112, 19, 27, .24);
        background: #ffffff;
        color: #111827;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        box-shadow: 0 10px 20px rgba(15, 23, 42, .06);
    }
    .premium-select-button::after {
        content: "";
        width: 8px;
        height: 8px;
        border-right: 2px solid #70131B;
        border-bottom: 2px solid #70131B;
        transform: rotate(45deg) translateY(-2px);
        transition: transform .18s ease;
    }
    .premium-select-shell.is-open .premium-select-button::after {
        transform: rotate(225deg) translateY(-2px);
    }
    .premium-select-menu {
        position: absolute;
        left: 0;
        right: 0;
        bottom: calc(100% + 8px);
        top: auto;
        display: none;
        gap: 6px;
        flex-direction: column;
        padding: 8px;
        border-radius: 14px;
        border: 1px solid rgba(112, 19, 27, .16);
        background: #ffffff;
        box-shadow: 0 18px 36px rgba(15, 23, 42, .16);
        z-index: 80;
    }
    .premium-select-shell.is-open .premium-select-menu {
        display: flex;
    }
    .premium-select-option {
        min-height: 34px;
        border: 1px solid rgba(226, 232, 240, .9);
        border-radius: 999px;
        background: #ffffff;
        color: #111827;
        font-size: 12px;
        font-weight: 900;
        text-align: left;
        padding: 0 12px;
        cursor: pointer;
    }
    .premium-select-option:hover {
        background: #7f0010;
        color: #facc15;
        border-color: #7f0010;
    }
    .premium-select-option.is-selected {
        background: #7f0010;
        color: #ffffff;
        border-color: #7f0010;
    }
    .readonly-record-card {
        display: grid;
        gap: 14px;
        padding: 16px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        border-radius: 16px;
        background: #fffaf7;
        transition: transform .18s ease, background .18s ease, border-color .18s ease, box-shadow .18s ease;
    }
    .readonly-record-card:hover,
    .readonly-record-card:focus-within {
        transform: translateY(-2px);
        border-color: rgba(112, 19, 27, 0.3);
        background: linear-gradient(180deg, #fff7ed 0%, #fff1f2 100%);
        box-shadow: 0 14px 26px rgba(112, 19, 27, 0.12);
    }
    .readonly-record-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        padding-bottom: 12px;
        border-bottom: 1px solid rgba(112, 19, 27, 0.1);
    }
    .readonly-record-meta {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        flex-wrap: nowrap;
        text-align: right;
        flex: 0 0 auto;
        max-width: none;
    }
    .readonly-record-actions {
        display: flex;
        align-items: stretch;
        width: 126px;
        flex: 0 0 126px;
    }
    .readonly-record-pill {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 4px;
        min-width: 142px;
        height: 52px;
        padding: 6px 12px;
        border-radius: 12px;
        background: #ffffff;
        border: 1px solid rgba(112, 19, 27, 0.1);
    }
    .readonly-record-pill.reference-pill {
        min-width: 258px;
        height: 52px;
        align-items: center;
        flex-direction: column;
        justify-content: center;
        text-align: center;
    }
    .readonly-record-pill.reference-pill > span {
        white-space: nowrap;
    }
    .readonly-record-pill span {
        color: #64748b;
        font-size: 9px;
        font-weight: 900;
        letter-spacing: .07em;
        text-transform: uppercase;
    }
    .readonly-record-pill strong {
        color: #111827;
        font-size: 11px;
        font-weight: 900;
        word-break: break-word;
        line-height: 1.15;
    }
    .readonly-reference-value {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        color: #000000 !important;
        font-weight: 900;
        white-space: nowrap;
    }
    .readonly-reference-value span {
        color: #000000 !important;
    }
    .readonly-copy-btn {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        flex: 0 0 28px;
        border: 1.5px solid #d6a900;
        border-radius: 7px;
        background: #facc15;
        color: #7f1d2d;
        cursor: pointer;
        transition: background-color .22s ease, border-color .22s ease, color .22s ease, transform .18s ease, box-shadow .18s ease;
        padding: 4px;
    }
    .readonly-copy-btn svg {
        width: 16px;
        height: 16px;
        stroke-width: 2;
    }
    .readonly-copy-btn:hover {
        background: #fbbf24;
        border-color: #7f1d2d;
        color: #7f1d2d;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(250, 204, 21, 0.28);
    }
    .readonly-copy-btn.is-copied {
        background: #fef3c7;
        border-color: #facc15;
        color: #7f1d2d;
        animation: readonlyCopyFlash 1s ease;
    }
    .readonly-copy-btn.is-copied:hover {
        background: #fef3c7;
        color: #7f1d2d;
        box-shadow: 0 4px 12px rgba(250, 204, 21, 0.26);
    }
    .readonly-copy-btn::after {
        content: "Copied!";
        position: absolute;
        left: 50%;
        bottom: calc(100% + 8px);
        z-index: 10;
        padding: 5px 8px;
        border: 1px solid rgba(112, 19, 27, 0.14);
        border-radius: 999px;
        background: #fff7cc;
        color: #7f1d2d;
        font-size: 10px;
        font-weight: 900;
        line-height: 1;
        white-space: nowrap;
        box-shadow: 0 10px 20px rgba(112, 19, 27, 0.16);
        opacity: 0;
        pointer-events: none;
        transform: translate(-50%, 4px) scale(.94);
        transition: opacity .18s ease, transform .18s ease;
    }
    .readonly-copy-btn::before {
        content: "";
        position: absolute;
        left: 50%;
        bottom: calc(100% + 3px);
        z-index: 9;
        width: 8px;
        height: 8px;
        border-right: 1px solid rgba(112, 19, 27, 0.14);
        border-bottom: 1px solid rgba(112, 19, 27, 0.14);
        background: #fff7cc;
        opacity: 0;
        pointer-events: none;
        transform: translate(-50%, 4px) rotate(45deg) scale(.9);
        transition: opacity .18s ease, transform .18s ease;
    }
    .readonly-copy-btn.is-copied::after,
    .readonly-copy-btn.is-copied::before {
        opacity: 1;
    }
    .readonly-copy-btn.is-copied::after {
        transform: translate(-50%, 0) scale(1);
    }
    .readonly-copy-btn.is-copied::before {
        transform: translate(-50%, 0) rotate(45deg) scale(1);
    }
    @keyframes readonlyCopyFlash {
        0% {
            background: #fef3c7;
        }
        72% {
            background: #fef3c7;
        }
        100% {
            background: #facc15;
        }
    }
    .readonly-record-pill.condition-pill {
        background: #eff6ff;
        border-color: #bfdbfe;
        box-shadow: 0 8px 18px rgba(59, 130, 246, 0.1);
    }
    .readonly-record-pill.condition-pill.has-condition {
        background: #fef2f2;
        border-color: #fecaca;
        box-shadow: 0 8px 18px rgba(239, 68, 68, 0.1);
    }
    .readonly-record-pill.condition-pill span,
    .readonly-record-pill.condition-pill strong {
        color: #1d4ed8;
    }
    .readonly-record-pill.condition-pill.has-condition span,
    .readonly-record-pill.condition-pill.has-condition strong {
        color: #991b1b;
    }
    .readonly-expand-btn {
        position: relative;
        overflow: hidden;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        min-width: 0;
        min-height: 46px;
        border: 1px solid #70131B;
        border-radius: 12px;
        background: #70131B;
        color: #ffffff;
        font-size: 11px;
        font-weight: 900;
        cursor: pointer;
        transition: color .25s ease, background-color .25s ease, transform .25s ease;
    }
    .readonly-expand-btn::before {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(90deg,
            rgba(255, 248, 196, 0) 0%,
            rgba(255, 239, 181, 0.18) 22%,
            rgba(255, 239, 181, 0.62) 48%,
            rgba(255, 239, 181, 0.18) 72%,
            rgba(255, 248, 196, 0) 100%);
        transform: translateX(-135%);
        transition: transform 1.2s ease;
    }
    .readonly-expand-btn span {
        position: relative;
        z-index: 1;
    }
    .readonly-expand-btn:hover {
        background: #facc15;
        color: #70131B;
        transform: translateY(-1px);
    }
    .readonly-expand-btn:hover::before {
        transform: translateX(135%);
    }
    .readonly-review-btn {
        border-color: rgba(112, 19, 27, 0.22);
        background: #70131B;
        color: #ffffff;
    }
    .readonly-review-btn:hover {
        background: #facc15;
        color: #111827;
        border-color: #facc15;
    }
    .readonly-record-details {
        display: none;
        gap: 14px;
    }
    .readonly-record-card.is-expanded .readonly-record-details {
        display: grid;
    }
    .readonly-record-name {
        margin: 0;
        color: #111827;
        font-size: 15px;
        font-weight: 900;
    }
    .readonly-record-sub {
        margin: 4px 0 0;
        color: #64748b;
        font-size: 12px;
        font-weight: 700;
    }
    .readonly-record-status {
        flex: 0 0 auto;
        border-radius: 999px;
        padding: 6px 10px;
        background: #fef3c7;
        color: #70131B;
        font-size: 10px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .05em;
    }
    .readonly-record-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }
    .readonly-field {
        padding: 10px 12px;
        border-radius: 12px;
        background: #ffffff;
        border: 1px solid rgba(112, 19, 27, 0.08);
    }
    .readonly-field span {
        display: block;
        color: #64748b;
        font-size: 10px;
        font-weight: 900;
        letter-spacing: .07em;
        text-transform: uppercase;
    }
    .readonly-field strong {
        display: block;
        margin-top: 4px;
        color: #111827;
        font-size: 13px;
        font-weight: 900;
        word-break: break-word;
    }
    .readonly-docs-title {
        margin: 2px 0 0;
        color: #70131B;
        font-size: 12px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .06em;
    }
    .readonly-doc-list {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .readonly-doc-link,
    .readonly-doc-missing {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        min-height: 40px;
        padding: 9px 11px;
        border-radius: 12px;
        font-size: 12px;
        font-weight: 900;
        text-decoration: none;
    }
    .readonly-doc-link {
        border: 1px solid rgba(112, 19, 27, 0.18);
        background: #ffffff;
        color: #70131B;
        transition: background-color .2s ease, color .2s ease, transform .2s ease;
    }
    .readonly-doc-link:hover {
        background: #facc15;
        color: #70131B;
        border-color: #facc15;
        transform: translateY(-1px);
    }
    .readonly-doc-missing {
        border: 1px dashed rgba(100, 116, 139, 0.25);
        background: #f8fafc;
        color: #94a3b8;
        transition: background-color .2s ease, color .2s ease, border-color .2s ease;
    }
    .readonly-doc-missing:hover {
        background: #facc15;
        border-color: #facc15;
        color: #70131B;
    }
    @media (max-width: 860px) {
        .readonly-record-head {
            flex-direction: column;
            align-items: stretch;
        }
        .readonly-record-meta {
            justify-content: stretch;
            flex-wrap: wrap;
            max-width: none;
        }
        .readonly-record-pill {
            flex: 1 1 180px;
        }
        .readonly-record-pill.reference-pill {
            min-width: 0;
            flex: 1 1 100%;
        }
        .readonly-record-actions {
            width: 100%;
            flex: 1 1 100%;
        }
    }
    html[data-theme="dark"] .awaiting-info-row {
        background: rgba(17, 24, 39, .92);
        border-color: rgba(250, 204, 21, .18);
    }
    html[data-theme="dark"] .awaiting-links-modal-shell {
        background: rgba(15, 23, 42, .98);
        border-color: rgba(250, 204, 21, .18);
        box-shadow: 0 28px 72px rgba(0, 0, 0, .42);
    }
    html[data-theme="dark"] .awaiting-links-modal-body {
        background: rgba(15, 23, 42, .98);
        color: #ffffff;
    }
    html[data-theme="dark"] .awaiting-links-modal-body th {
        color: #e5e7eb;
        border-color: rgba(250, 204, 21, .14);
    }
    html[data-theme="dark"] .awaiting-links-modal-body td,
    html[data-theme="dark"] .awaiting-links-modal-body td * {
        color: #ffffff;
    }
    html[data-theme="dark"] .awaiting-links-modal-body tbody tr {
        border-color: rgba(250, 204, 21, .10);
    }
    html[data-theme="dark"] .awaiting-links-modal-body tbody tr:hover {
        background: rgba(250, 204, 21, .06);
    }
    html[data-theme="dark"] .readonly-modal-search {
        background: rgba(17, 24, 39, .96);
        border-color: rgba(250, 204, 21, .18);
        box-shadow: 0 14px 28px rgba(0, 0, 0, .28);
    }
    html[data-theme="dark"] .readonly-modal-search svg {
        color: #facc15;
    }
    html[data-theme="dark"] .readonly-modal-search input {
        color: #ffffff;
    }
    html[data-theme="dark"] .readonly-modal-search input::placeholder {
        color: #cbd5e1;
    }
    html[data-theme="dark"] #pendingApprovalInfoModal .readonly-modal-search,
    html[data-theme="dark"] #pendingApprovalInfoModal .readonly-modal-search:focus-within,
    html[data-theme="dark"] #pendingConditionalInfoModal .readonly-modal-search,
    html[data-theme="dark"] #pendingConditionalInfoModal .readonly-modal-search:focus-within,
    body.dark-mode #pendingApprovalInfoModal .readonly-modal-search,
    body.dark-mode #pendingApprovalInfoModal .readonly-modal-search:focus-within,
    body.dark-mode #pendingConditionalInfoModal .readonly-modal-search,
    body.dark-mode #pendingConditionalInfoModal .readonly-modal-search:focus-within {
        background: #0f172a !important;
        border-color: rgba(250, 204, 21, .18) !important;
        box-shadow: none !important;
    }
    html[data-theme="dark"] #pendingApprovalInfoModal .readonly-modal-search input,
    html[data-theme="dark"] #pendingConditionalInfoModal .readonly-modal-search input,
    body.dark-mode #pendingApprovalInfoModal .readonly-modal-search input,
    body.dark-mode #pendingConditionalInfoModal .readonly-modal-search input {
        background: transparent !important;
        background-color: transparent !important;
        border: 0 !important;
        box-shadow: none !important;
        outline: none !important;
    }
    html[data-theme="dark"] .readonly-search-empty {
        background: rgba(17, 24, 39, .92);
        border-color: rgba(250, 204, 21, .18);
        color: #ffffff;
    }
    html[data-theme="dark"] .awaiting-info-row span {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .awaiting-info-row strong {
        color: #ffffff;
    }
    html[data-theme="dark"] .pending-approval-card,
    html[data-theme="dark"] .pending-approval-empty,
    html[data-theme="dark"] .readonly-record-card {
        background: rgba(17, 24, 39, .92);
        border-color: rgba(250, 204, 21, .18);
    }
    html[data-theme="dark"] .pending-approval-card:hover {
        background: rgba(250, 204, 21, .08);
        border-color: rgba(250, 204, 21, .32);
    }
    html[data-theme="dark"] .pending-approval-name,
    html[data-theme="dark"] .readonly-record-name,
    html[data-theme="dark"] .readonly-field strong,
    html[data-theme="dark"] .readonly-record-pill strong {
        color: #ffffff;
    }
    html[data-theme="dark"] .pending-approval-meta,
    html[data-theme="dark"] .pending-approval-empty,
    html[data-theme="dark"] .readonly-record-sub,
    html[data-theme="dark"] .readonly-field span,
    html[data-theme="dark"] .readonly-record-pill span {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .readonly-field,
    html[data-theme="dark"] .readonly-record-pill,
    html[data-theme="dark"] .readonly-doc-link {
        background: rgba(15, 23, 42, .9);
        border-color: rgba(250, 204, 21, .14);
    }
    html[data-theme="dark"] .readonly-doc-link {
        color: #facc15;
    }
    html[data-theme="dark"] .readonly-doc-missing {
        background: rgba(15, 23, 42, .72);
        color: #94a3b8;
    }
    html[data-theme="dark"] .readonly-resubmission-summary {
        background: rgba(250, 204, 21, .1);
        border-color: rgba(250, 204, 21, .24);
        color: #facc15;
    }
    html[data-theme="dark"] .readonly-resubmission-help {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .readonly-resubmission-option {
        background: rgba(15, 23, 42, .86);
        border-color: rgba(250, 204, 21, .14);
        color: #f8fafc;
    }
    html[data-theme="dark"] .readonly-doc-preview-btn,
    html[data-theme="dark"] .readonly-doc-preview-empty {
        background: rgba(15, 23, 42, .86);
        border-color: rgba(250, 204, 21, .14);
        color: #f8fafc;
    }
    html[data-theme="dark"] .readonly-doc-preview-btn:hover {
        background: rgba(250, 204, 21, .1);
        border-color: rgba(250, 204, 21, .28);
        color: #facc15;
    }
    html[data-theme="dark"] .resubmission-progress-card {
        background: #111827;
        border-color: rgba(250, 204, 21, .28);
    }
    html[data-theme="dark"] .resubmission-progress-card strong {
        color: #facc15;
    }
    html[data-theme="dark"] .resubmission-progress-card span {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .readonly-modal-pagination {
        background: rgba(17, 24, 39, .96);
        border-color: rgba(250, 204, 21, .18);
        box-shadow: 0 12px 28px rgba(0, 0, 0, .26);
    }
    html[data-theme="dark"] .readonly-pagination-summary {
        color: #ffffff;
    }
    html[data-theme="dark"] .readonly-pagination-btn,
    html[data-theme="dark"] .readonly-pagination-per-page-select {
        background: rgba(15, 23, 42, .96);
        border-color: rgba(250, 204, 21, .18);
        color: #ffffff;
    }
    html[data-theme="dark"] .readonly-pagination-btn.is-active {
        background: #7f0010;
        border-color: #facc15;
        color: #ffffff;
    }
    .health-summary-card {
        position: relative;
        overflow: hidden;
    }
    .health-summary-card::before {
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
    .card,
    .card *:not(.status):not(.btn-action):not(.btn-sign) {
        color: #111827;
    }
    
    table { width: 100%; border-collapse: collapse; margin-top: 15px; }
    
    th {
        text-align: left;
        font-size: 12px;
        font-weight: 800;
        color: #111827;
        text-transform: uppercase;
        padding: 12px 16px;
        border-bottom: 2px solid #f1f5f9;
    }
    
    td {
        padding: 16px;
        border-bottom: 1px solid #f8fafc;
        font-size: 14px;
        color: #111827;
        vertical-align: middle;
    }

    /* Status Badges */
    .status { padding: 5px 12px; border-radius: 99px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
    .status.pending { background: #fff7ed; color: #c2410c; border: 1px solid #ffedd5; }
    .status.issued { background: #dcfce7; color: #15803d; }
    .status.review { background: #fee2e2; color: #b91c1c; }
    .status.submitted { background: #e0f2fe; color: #0369a1; }

    html[data-theme="dark"] .status.pending,
    body.dark-mode .status.pending {
        background: rgba(154, 52, 18, .35);
        color: #fed7aa !important;
        border: 1px solid rgba(251, 146, 60, .35);
    }

    html[data-theme="dark"] .status.issued,
    body.dark-mode .status.issued {
        background: rgba(22, 101, 52, .34);
        color: #bbf7d0 !important;
        border: 1px solid rgba(74, 222, 128, .32);
    }

    html[data-theme="dark"] .status.review,
    body.dark-mode .status.review {
        background: rgba(127, 29, 45, .34);
        color: #fecaca !important;
        border: 1px solid rgba(248, 113, 113, .34);
    }

    html[data-theme="dark"] .status.submitted,
    body.dark-mode .status.submitted {
        background: rgba(30, 64, 175, .30);
        color: #bfdbfe !important;
        border: 1px solid rgba(96, 165, 250, .35);
    }

    /* Buttons */
    .btn-action {
        min-width: 92px;
        min-height: 38px;
        padding: 8px 16px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 0.01em;
        cursor: pointer;
        border: 1px solid transparent;
        transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease, background 0.18s ease, color 0.18s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 10px 20px rgba(15, 23, 42, 0.08);
    }

    .btn-action svg {
        width: 14px;
        height: 14px;
        margin-right: 6px;
        flex: 0 0 auto;
        stroke-width: 2;
    }
    .btn-action:hover {
        transform: translateY(-1px);
        text-decoration: none;
    }

    .btn-view {
        background: linear-gradient(135deg, #ffffff, #fff3f5);
        color: #70131B;
        border-color: #f0d7dc;
    }

    .btn-view:hover {
        background: linear-gradient(135deg, #fff7f8, #ffe7ed);
        border-color: #d9a9b4;
        box-shadow: 0 14px 24px rgba(112, 19, 27, 0.12);
    }

    .btn-sign {
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
        border-color: #8f2230;
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.10),
            0 12px 24px rgba(112, 19, 27, 0.18);
    }

    .btn-sign:hover {
        color: #ffffff;
        border-color: #facc15;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.16),
            0 14px 26px rgba(112, 19, 27, 0.20);
    }

    .btn-signed,
    .btn-readonly {
        background: linear-gradient(135deg, #e2e8f0, #cbd5e1);
        color: #475569;
        border-color: #cbd5e1;
        cursor: not-allowed;
        box-shadow: none;
    }

    .btn-signed::before {
        content: "✓";
        margin-right: 6px;
        font-weight: 900;
    }

    .health-issued-badge {
        min-width: 118px;
        min-height: 38px;
        padding: 8px 14px;
        border-radius: 999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        background: linear-gradient(135deg, #dcfce7, #bbf7d0);
        color: #166534;
        border: 1px solid #86efac;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 0.01em;
        box-shadow:
            0 0 0 3px rgba(34, 197, 94, 0.10),
            0 10px 20px rgba(22, 101, 52, 0.10);
    }

    .health-issued-badge svg {
        width: 16px;
        height: 16px;
        flex: 0 0 auto;
        stroke-width: 2;
        margin-right: 0;
    }

    /* Custom Flex Grid para sa Summary Cards */
    .summary-container {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 20px;
        width: 100%;
        margin-bottom: 25px;
        align-items: stretch;
    }
    .summary-item {
        min-width: 0;
    }
    .health-summary-action-card {
        width: 100%;
        min-height: 90px;
        display: flex;
        align-items: center;
        justify-content: flex-start;
        text-align: left;
        cursor: default;
        transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease, background .18s ease;
    }
    .health-summary-metric-card {
        position: relative;
        overflow: hidden;
        min-height: 90px;
        align-items: center;
        justify-content: center;
        text-align: center;
        color: #111827 !important;
        box-shadow: none !important;
    }
    .health-summary-metric-card.is-approved {
        background: #eff6ff !important;
        border: 1.5px solid #93c5fd !important;
    }
    .health-summary-metric-card.is-condition {
        background: #fff1f2 !important;
        border: 1.5px solid #fda4af !important;
    }
    .health-summary-metric-card * {
        color: inherit !important;
    }
    .health-summary-metric-label {
        display: block;
        padding: 0;
        border-radius: 0;
        font-size: 11px;
        font-weight: 900;
        line-height: 1.1;
        letter-spacing: 0.8px;
        text-transform: uppercase;
        white-space: nowrap;
    }
    .health-summary-metric-card.is-approved .health-summary-metric-label {
        color: #1d4ed8 !important;
    }
    .health-summary-metric-card.is-condition .health-summary-metric-label {
        color: #dc2626 !important;
    }
    .health-summary-metric-count {
        display: block;
        margin: 10px 0 0;
        font-size: 28px;
        font-weight: 900;
        line-height: 1;
    }
    .health-summary-metric-card.is-approved .health-summary-metric-count {
        color: #1e3a8a !important;
    }
    .health-summary-metric-card.is-condition .health-summary-metric-count {
        color: #881337 !important;
    }
    .health-summary-info-btn {
        cursor: pointer;
    }
    .health-summary-info-btn:hover {
        transform: translateY(-2px);
        border-color: rgba(112, 19, 27, .42) !important;
        box-shadow: 0 14px 28px rgba(112, 19, 27, .14);
        background: #fffaf0;
    }
    .health-records-overview {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 16px;
        box-shadow: 0 14px 34px rgba(15, 23, 42, .06);
        overflow: hidden;
    }
    .health-records-overview-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        padding: 18px 20px;
        border-bottom: 1px solid #edf2f7;
    }
    .health-records-title-block {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }
    .health-records-title-icon {
        width: 54px;
        height: 54px;
        border-radius: 14px;
        display: grid;
        place-items: center;
        background: #fff1f2;
        color: #b91c1c;
        flex: 0 0 auto;
    }
    .health-records-title-icon svg {
        width: 28px;
        height: 28px;
    }
    .health-records-title-copy h2 {
        margin: 0;
        color: #0f172a;
        font-size: 26px;
        font-weight: 900;
        line-height: 1.08;
    }
    .health-records-title-copy p {
        margin: 6px 0 0;
        color: #64748b;
        font-size: 13px;
        font-weight: 700;
    }
    .health-records-last-updated {
        display: grid;
        grid-template-columns: 42px auto;
        gap: 10px;
        align-items: center;
        color: #0f172a;
        flex: 0 0 auto;
    }
    .health-records-last-updated-icon {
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
    .health-records-last-updated-icon svg {
        width: 20px !important;
        height: 20px !important;
        display: block !important;
        margin: auto !important;
        transform: none !important;
        position: static !important;
        inset: auto !important;
        flex: 0 0 20px !important;
    }
    .health-records-last-updated span {
        display: block;
        color: #64748b;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    .health-records-last-updated strong {
        display: block;
        margin-top: 2px;
        font-size: 13px;
        font-weight: 900;
        line-height: 1.25;
    }
    .health-records-last-updated > .health-records-last-updated-icon {
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        place-items: center !important;
        padding: 0 !important;
        text-align: center !important;
    }
    .health-records-last-updated > .health-records-last-updated-icon > svg {
        display: block !important;
        width: 20px !important;
        height: 20px !important;
        margin: 0 !important;
        transform: translate(0, 0) !important;
    }
    .health-records-overview-search {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 12px;
        padding: 18px 20px 8px;
    }
    .health-table-tools {
        width: min(100%, 620px);
        display: grid;
        grid-template-columns: minmax(220px, 1fr) auto;
        align-items: end;
        gap: 12px;
        margin-left: auto;
    }
    .health-table-tools .health-records-search-shell,
    .health-table-tools .health-records-search-wrap {
        width: 100%;
        opacity: 1;
        pointer-events: auto;
    }
    .health-table-tools .health-records-search-wrap {
        position: relative;
        display: flex;
        align-items: center;
        min-height: 42px;
        border: 0;
        border-radius: 0;
        background: transparent;
        border-bottom: 3px solid #8f2230;
        box-shadow: none;
    }
    .health-table-tools .health-records-search-wrap::before {
        content: "";
        width: 18px;
        height: 18px;
        margin: 0 12px 0 2px;
        background: currentColor;
        color: #9f1239;
        flex: 0 0 auto;
        mask: url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z' stroke='black' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E") center / contain no-repeat;
    }
    .health-table-tools .health-records-search {
        width: 100% !important;
        min-height: 40px;
        height: 40px;
        padding: 8px 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        color: #0f172a;
        font-weight: 800;
    }
    .health-table-tools .health-records-search:focus {
        outline: none;
    }
    .health-table-tools .health-records-search::placeholder {
        color: #94a3b8;
        font-weight: 800;
    }
    .health-records-overview-search .health-records-search-shell,
    .health-records-overview-search .health-records-search-wrap {
        width: 100%;
        flex: 1 1 auto;
        opacity: 1;
        pointer-events: auto;
    }
    .health-records-overview-search .health-records-search-wrap {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #fff;
        display: flex;
        align-items: center;
        min-height: 48px;
    }
    .health-records-overview-search .health-records-search-wrap::before {
        content: "";
        width: 20px;
        height: 20px;
        margin-left: 18px;
        background: currentColor;
        color: #9f1239;
        mask: url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z' stroke='black' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E") center / contain no-repeat;
    }
    .health-records-overview-search .health-records-search {
        width: 100% !important;
        min-height: 46px;
        height: 46px;
        border-radius: 0 !important;
        border: 0 !important;
        background: transparent !important;
        color: #0f172a;
        font-weight: 800;
    }
    .health-records-overview-search .health-records-search::placeholder {
        color: #94a3b8;
        font-weight: 800;
    }
    .health-records-search-submit {
        min-width: 116px;
        min-height: 48px;
        border: 1px solid #7f1d2d;
        border-radius: 12px;
        background: #7f1d2d;
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        font-size: 13px;
        font-weight: 900;
        cursor: pointer;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .08);
        overflow: hidden;
        position: relative;
        transition: color .18s ease, background .18s ease, border-color .18s ease, transform .18s ease, box-shadow .18s ease;
    }
    .health-records-search-submit::after {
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
    }
    .health-records-search-submit > * {
        position: relative;
        z-index: 1;
    }
    .health-records-search-submit svg {
        width: 18px;
        height: 18px;
    }
    .health-records-search-submit:hover,
    .health-records-search-submit:focus-visible {
        background: #facc15;
        border-color: #facc15;
        color: #7f1d2d;
        transform: translateY(-1px);
        outline: none;
    }
    .health-records-search-submit:hover::after,
    .health-records-search-submit:focus-visible::after {
        left: 125%;
    }
    .health-table-tools .health-records-search-submit {
        min-height: 42px;
        min-width: 106px;
        box-shadow: none;
    }
    .health-summary-modern-container {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 12px;
        padding: 14px 20px 18px;
    }
    .health-summary-modern-card {
        position: relative;
        min-height: 100px;
        border-radius: 14px;
        border: 1px solid #e5e7eb;
        background: #ffffff;
        padding: 14px 14px;
        display: grid;
        grid-template-columns: 44px minmax(0, 1fr) auto;
        align-items: center;
        gap: 14px;
        overflow: hidden;
        text-align: left;
        text-decoration: none;
        font: inherit;
        width: 100%;
        transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease, background .18s ease;
    }
    .health-summary-modern-card::before {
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
    .health-summary-modern-card.is-clickable:hover::before {
        opacity: 1;
        transform: translateX(510%) skewX(-18deg);
    }
    .health-summary-modern-card::after {
        content: "";
        position: absolute;
        left: 0;
        right: auto;
        bottom: 0;
        width: 100%;
        height: 74%;
        opacity: .24;
        background: #ffd700;
        display: none;
        border: 0;
        border-radius: 0;
        transform: none;
        pointer-events: none;
    }
    .health-summary-modern-card.is-approved {
        border-color: #bbf7d0;
        color: #16a34a;
    }
    .health-summary-modern-card.is-approved::after,
    .health-summary-modern-card.is-condition::after {
        background: #70131B;
        opacity: .16;
    }
    .health-summary-modern-card.is-pending::after,
    .health-summary-modern-card.is-compliance::after {
        background: #ffd700;
        opacity: .28;
    }
    .health-summary-modern-card.is-approved .health-summary-modern-icon-wrap {
        background: #dcfce7;
        color: #16a34a;
    }
    .health-summary-modern-card.is-condition {
        border-color: #fecaca;
        color: #dc2626;
    }
    .health-summary-modern-card.is-condition .health-summary-modern-icon-wrap {
        background: #fee2e2;
        color: #dc2626;
    }
    .health-summary-modern-card.is-pending {
        border-color: rgba(250, 204, 21, .62);
        background: linear-gradient(135deg, #70131B, #8f1727);
        color: #ffffff;
    }
    .health-summary-modern-card.is-pending .health-summary-modern-icon-wrap {
        background: rgba(255, 255, 255, .14);
        color: #ffffff;
    }
    .health-summary-modern-card.is-compliance {
        border-color: rgba(250, 204, 21, .62);
        background: linear-gradient(135deg, #70131B, #8f1727);
        color: #ffffff;
    }
    .health-summary-modern-card.is-compliance .health-summary-modern-icon-wrap {
        background: rgba(255, 255, 255, .14);
        color: #ffffff;
    }
    .health-summary-modern-card.is-clickable {
        cursor: pointer;
    }
    .health-summary-modern-card > * {
        position: relative;
        z-index: 2;
    }
    .health-summary-modern-card.is-clickable:hover {
        transform: translateY(-3px);
        box-shadow: 0 18px 34px rgba(112, 19, 27, .14);
        background: #fffaf0;
    }
    .health-summary-modern-card.is-pending.is-clickable:hover,
    .health-summary-modern-card.is-compliance.is-clickable:hover {
        background: #facc15;
        color: #70131B;
        border-color: #facc15;
    }
    .health-summary-modern-card.is-pending.is-clickable:hover::after,
    .health-summary-modern-card.is-compliance.is-clickable:hover::after {
        background: #7f1d2d;
        opacity: .22;
    }
    .health-summary-modern-card.is-pending.is-clickable:hover .health-summary-modern-copy,
    .health-summary-modern-card.is-pending.is-clickable:hover .health-summary-modern-label,
    .health-summary-modern-card.is-pending.is-clickable:hover .health-summary-modern-count,
    .health-summary-modern-card.is-pending.is-clickable:hover .health-summary-modern-note,
    .health-summary-modern-card.is-pending.is-clickable:hover .health-summary-modern-arrow,
    .health-summary-modern-card.is-compliance.is-clickable:hover .health-summary-modern-copy,
    .health-summary-modern-card.is-compliance.is-clickable:hover .health-summary-modern-label,
    .health-summary-modern-card.is-compliance.is-clickable:hover .health-summary-modern-count,
    .health-summary-modern-card.is-compliance.is-clickable:hover .health-summary-modern-note,
    .health-summary-modern-card.is-compliance.is-clickable:hover .health-summary-modern-arrow {
        color: #70131B;
    }
    .health-summary-modern-card.is-pending.is-clickable:hover .health-summary-modern-icon-wrap,
    .health-summary-modern-card.is-compliance.is-clickable:hover .health-summary-modern-icon-wrap {
        background: rgba(112, 19, 27, .14);
        color: #70131B;
    }
    .health-summary-modern-icon {
        width: 58px;
        height: 58px;
        border-radius: 999px;
        display: grid;
        place-items: center;
        background: currentColor;
        color: inherit;
        opacity: .12;
    }
    .health-summary-modern-icon svg {
        width: 30px;
        height: 30px;
        opacity: 7;
        stroke: currentColor;
    }
    .health-summary-modern-icon-wrap {
        width: 44px;
        height: 44px;
        border-radius: 999px;
        display: grid;
        place-items: center;
        color: inherit;
        z-index: 1;
    }
    .health-summary-modern-icon-wrap svg {
        width: 25px;
        height: 25px;
    }
    .health-summary-modern-copy {
        position: relative;
        z-index: 1;
        color: #0f172a;
        min-width: 0;
    }
    .health-summary-modern-label {
        display: block;
        color: #111827;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    .health-summary-modern-count {
        display: block;
        margin-top: 6px;
        color: #0f172a;
        font-size: 24px;
        font-weight: 900;
        line-height: 1;
        transition: color .22s ease, transform .22s ease;
    }
    .health-summary-modern-count.is-live-updated {
        animation: healthStatPulse .62s ease;
    }
    @keyframes healthStatPulse {
        0% { transform: scale(1); }
        45% { transform: scale(1.13); color: #9f1239; }
        100% { transform: scale(1); }
    }
    .health-summary-modern-note {
        display: block;
        margin-top: 7px;
        color: currentColor;
        font-size: 12px;
        font-weight: 900;
    }
    .health-summary-modern-card.is-pending .health-summary-modern-copy,
    .health-summary-modern-card.is-pending .health-summary-modern-label,
    .health-summary-modern-card.is-pending .health-summary-modern-count,
    .health-summary-modern-card.is-pending .health-summary-modern-note,
    .health-summary-modern-card.is-compliance .health-summary-modern-copy,
    .health-summary-modern-card.is-compliance .health-summary-modern-label,
    .health-summary-modern-card.is-compliance .health-summary-modern-count,
    .health-summary-modern-card.is-compliance .health-summary-modern-note {
        color: #ffffff;
    }
    .health-summary-modern-arrow {
        position: relative;
        z-index: 1;
        width: 38px;
        height: 38px;
        border-radius: 12px;
        display: grid;
        place-items: center;
        border: 1px solid #fecaca;
        background: #fff;
        color: #b91c1c;
        font-size: 26px;
        font-weight: 900;
    }
    .health-summary-modern-card.is-pending .health-summary-modern-arrow,
    .health-summary-modern-card.is-compliance .health-summary-modern-arrow {
        border-color: rgba(250, 204, 21, .52);
        background: rgba(255, 255, 255, .10);
        color: #ffffff;
    }
    @media (max-width: 1180px) {
        .health-summary-modern-container {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 768px) {
        .health-records-overview-head {
            align-items: flex-start;
            flex-direction: column;
        }
        .health-records-overview-search {
            grid-template-columns: 1fr;
            gap: 10px;
        }
        .health-records-overview-search .health-records-search-wrap {
            border-right: 1px solid #e2e8f0;
            border-radius: 12px;
        }
        .health-records-search-submit {
            width: 100%;
            border-radius: 12px;
        }
        .health-summary-modern-container {
            grid-template-columns: 1fr;
        }
        .health-summary-modern-card {
            min-height: 118px;
        }
    }
    .health-records-title {
        margin: 0;
        color: #111827;
        display: inline-flex;
        align-items: center;
        padding: 10px 18px;
        border-radius: 0 0 14px 14px;
        border: 0;
        border-bottom: 2px solid rgba(234, 215, 160, 0.9);
        background: transparent;
        box-shadow: none;
    }

    .health-records-title svg {
        width: 18px;
        height: 18px;
        margin-right: 10px;
        flex: 0 0 auto;
    }

    .health-records-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        width: 100%;
        margin-bottom: 20px;
        padding: 16px 18px;
        border-radius: 0 0 20px 20px;
        border: 0;
        border-bottom: 2px solid rgba(112, 19, 27, 0.72);
        background: linear-gradient(135deg, rgba(255, 253, 246, 0.76) 0%, rgba(255, 249, 231, 0.58) 42%, rgba(255, 255, 255, 0.82) 100%);
        box-shadow: 0 14px 26px rgba(112, 19, 27, 0.05);
    }

    .health-records-toolbar-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 12px;
        flex-wrap: wrap;
        margin-left: auto;
    }

    .health-medical-launch-btn {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        min-height: 50px;
        padding: 0 18px;
        border-radius: 999px;
        border: 1px solid #8f2230;
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
        font-size: 13px;
        font-weight: 900;
        letter-spacing: 0.01em;
        cursor: pointer;
        position: relative;
        overflow: hidden;
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.12),
            0 10px 22px rgba(112, 19, 27, 0.20);
        transition: color .08s linear, transform .18s ease, box-shadow .18s ease, border-color .18s ease;
        white-space: nowrap;
    }

    .health-medical-launch-btn::after {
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
    }

    .health-medical-launch-btn:hover,
    .health-medical-launch-btn:focus {
        transform: translateY(-1px);
        background: #facc15;
        color: #111827;
        border-color: #facc15;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(112, 19, 27, 0.16);
        outline: none;
    }

    .health-medical-launch-btn:hover::after,
    .health-medical-launch-btn:focus::after {
        transform: translateX(135%);
    }

    .health-medical-launch-icon {
        width: 28px;
        height: 28px;
        border-radius: 999px;
        background: rgba(255,255,255,0.16);
        border: 1px solid rgba(255,255,255,0.20);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 28px;
        position: relative;
        z-index: 1;
    }

    .health-medical-launch-btn svg {
        width: 16px;
        height: 16px;
        stroke-width: 2;
        flex: 0 0 auto;
        position: relative;
        z-index: 1;
    }

    .health-medical-launch-text {
        position: relative;
        z-index: 1;
    }
    .health-records-toolbar-actions {
        display: flex;
        align-items: center;
        gap: 12px;
        justify-content: flex-end;
    }

    .health-records-search-shell {
        display: inline-flex;
        align-items: center;
        gap: 0;
        justify-content: flex-end;
    }
    .health-records-search-wrap {
        width: 0;
        max-width: 100%;
        flex: 0 0 0;
        opacity: 0;
        overflow: hidden;
        pointer-events: none;
        transform: translateX(12px) scaleX(0.96);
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
    .health-records-search-shell.is-open .health-records-search-wrap {
        width: 320px;
        flex: 0 0 320px;
        opacity: 1;
        pointer-events: auto;
        transform: translateX(0) scaleX(1);
        background: #ffffff !important;
        border: 1px solid rgba(112, 19, 27, 0.18) !important;
        border-radius: 14px !important;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.08) !important;
        padding: 0 8px !important;
    }

    .health-filter-shell {
        display: flex;
        align-items: center;
    }

    .health-filter-toggle {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 50px;
        min-width: 140px !important;
        padding: 0 16px !important;
        gap: 8px !important;
        width: auto !important;
        border-radius: 14px !important;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #70131B;
        cursor: pointer;
        font-weight: 700;
        font-size: 13px;
        transition: all .18s ease;
        white-space: nowrap;
    }

    .health-filter-toggle svg {
        width: 18px !important;
        height: 18px !important;
        flex: 0 0 auto;
        stroke: currentColor;
        fill: none;
        stroke-width: 2;
    }

    .health-filter-toggle:hover,
    .health-filter-toggle.is-open {
        background: #fef3c7;
        border-color: #facc15;
        color: #111827 !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, 0.18);
    }

    .health-records-search-toggle {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 50px;
        min-width: 50px;
        padding: 0 14px;
        border-radius: 14px;
        border: none;
        background: linear-gradient(135deg, #0369a1 0%, #0284c7 100%);
        color: #ffffff;
        cursor: pointer;
        transition: all .18s ease;
        z-index: 1;
        position: relative;
        overflow: hidden;
        box-shadow: 0 4px 12px rgba(3, 105, 161, 0.2);
    }

    .health-records-search-toggle:hover,
    .health-records-search-toggle:focus {
        background: linear-gradient(135deg, #0284c7 0%, #0ea5e9 100%);
        color: #ffffff;
        outline: none;
        box-shadow: 0 8px 20px rgba(3, 105, 161, 0.3);
        transform: translateY(-2px);
    }

    .health-records-search-toggle:active {
        transform: translateY(0);
        box-shadow: 0 4px 12px rgba(3, 105, 161, 0.2);
    }

    .health-records-search-toggle svg {
        width: 20px;
        height: 20px;
        stroke-width: 2.5;
        stroke: currentColor;
        fill: none;
    }

    .health-filter-form {
        display: grid;
        grid-template-columns: 1fr;
        align-items: end;
        gap: 16px;
        padding: 8px;
    }

    .health-filter-field {
        display: flex;
        flex-direction: column;
        gap: 9px;
        min-width: 0;
    }

    .health-filter-field[hidden] {
        display: none !important;
    }

    .health-filter-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        justify-content: flex-end;
        grid-column: 1 / -1;
        flex-wrap: nowrap;
    }

    .health-filter-field label {
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #111827;
    }

    .health-records-search,
    .health-filter-select {
        min-height: 48px;
        height: 48px;
        padding: 12px 42px 12px 14px;
        border-radius: 12px;
        border: 1px solid #f3c7c7 !important;
        border-bottom: 3px solid #70131B !important;
        min-width: 180px;
        color: #111827;
        background: #ffffff !important;
        box-shadow: 0 10px 18px rgba(15, 23, 42, .04) !important;
        transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
        appearance: none;
        -webkit-appearance: none;
    }

    .health-filter-select-wrap {
        position: relative;
    }

    .health-filter-date {
        width: 100%;
        min-width: 0;
        padding-right: 14px;
        appearance: auto;
        -webkit-appearance: auto;
        cursor: pointer;
    }

    .health-filter-date::-webkit-calendar-picker-indicator {
        cursor: pointer;
        opacity: .72;
    }

    .health-filter-select-wrap:not(.has-custom-dropdown)::after {
        content: "";
        position: absolute;
        right: 15px;
        top: 50%;
        width: 10px;
        height: 10px;
        border-right: 2px solid #70131B;
        border-bottom: 2px solid #70131B;
        transform: translateY(-65%) rotate(45deg);
        pointer-events: none;
    }

    .health-filter-custom-source {
        position: absolute !important;
        width: 1px !important;
        height: 1px !important;
        opacity: 0 !important;
        pointer-events: none !important;
    }

    .health-filter-custom-trigger {
        width: 100%;
        min-height: 48px;
        border-radius: 14px;
        border: 1px solid #efc7c7;
        background: #fffdf8;
        color: #111827;
        padding: 12px 42px 12px 14px;
        font-size: 14px;
        font-weight: 800;
        text-align: left;
        box-shadow: 0 8px 16px rgba(112, 19, 27, .05);
        position: relative;
        cursor: pointer;
        transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
    }

    .health-filter-custom-trigger::after {
        content: "";
        position: absolute;
        right: 15px;
        top: 50%;
        width: 10px;
        height: 10px;
        border-right: 2px solid #70131B;
        border-bottom: 2px solid #70131B;
        transform: translateY(-65%) rotate(45deg);
        transition: transform .18s ease;
        pointer-events: none;
    }

    .health-filter-select-wrap.is-open .health-filter-custom-trigger {
        border-color: #8f0012;
        box-shadow: 0 0 0 3px rgba(112, 19, 27, .08), 0 10px 22px rgba(112, 19, 27, .10);
        transform: translateY(-1px);
    }

    .health-filter-select-wrap.is-open .health-filter-custom-trigger::after {
        transform: translateY(-35%) rotate(225deg);
    }

    .health-filter-custom-menu {
        position: absolute;
        z-index: 20;
        top: calc(100% + 8px);
        left: 0;
        right: 0;
        display: none;
        padding: 8px;
        border: 1px solid #f3c7c7;
        border-radius: 14px;
        background: #ffffff;
        box-shadow: 0 18px 32px rgba(112, 19, 27, 0.14);
        max-height: 180px;
        overflow-y: auto;
    }

    .health-filter-select-wrap.is-open .health-filter-custom-menu {
        display: grid;
        gap: 6px;
    }

    .health-filter-select-wrap.is-year-level .health-filter-custom-menu {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .health-filter-select-wrap.is-year-level .health-filter-custom-option:first-child {
        grid-column: 1 / -1;
    }

    .health-filter-select-wrap.is-year-level .health-filter-custom-option {
        text-align: center;
    }

    .health-filter-select-wrap.is-sort-order .health-filter-custom-menu {
        top: auto;
        bottom: calc(100% + 8px);
        z-index: 30;
        max-height: 150px;
    }

    .health-filter-custom-option {
        border: 0;
        border-radius: 9px;
        background: #ffffff;
        color: #111827;
        min-height: 34px;
        padding: 7px 14px;
        font-size: 13px;
        font-weight: 900;
        text-align: left;
        cursor: pointer;
        transition: background .18s ease, color .18s ease, transform .18s ease;
    }

    .health-filter-custom-option:hover,
    .health-filter-custom-option:focus {
        background: #facc15;
        color: #70131B;
        outline: 0;
    }

    .health-filter-custom-option.is-selected {
        background: #70131B;
        color: #ffffff;
    }

    .health-records-search {
        width: 280px;
        background: #ffffff !important;
        border: 0 !important;
        border-bottom: 0 !important;
        border-radius: 12px !important;
    }
    .health-records-search::placeholder {
        color: #7f1d2d;
        font-weight: 700;
    }

    .health-records-search:focus,
    .health-filter-select:focus {
        outline: none;
        border-bottom-color: #70131B !important;
        box-shadow: 0 10px 22px rgba(112, 19, 27, .10) !important;
        transform: translateY(-1px);
    }
    .health-records-search-toggle {
        width: 50px !important;
        height: 50px !important;
        min-width: 50px !important;
        min-height: 50px !important;
        flex: 0 0 50px !important;
        padding: 0 !important;
        gap: 0 !important;
        border-radius: 999px !important;
        appearance: none !important;
        -webkit-appearance: none !important;
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
        border: 1px solid #8f2230 !important;
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.12),
            0 10px 22px rgba(112, 19, 27, 0.20) !important;
        outline: none !important;
    }
    .health-records-search-toggle svg {
        width: 28px !important;
        height: 28px !important;
        stroke-width: 2 !important;
        display: block;
    }
    .health-records-search-toggle:hover,
    .health-records-search-toggle:focus {
        background: #facc15 !important;
        color: #111827 !important;
        border-color: #facc15 !important;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(112, 19, 27, 0.16) !important;
        outline: none !important;
    }

    .health-records-search-toggle:hover svg,
    .health-records-search-toggle:focus svg {
        color: #111827 !important;
        stroke: currentColor !important;
    }

    .health-filter-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        position: relative;
        overflow: hidden;
        min-height: 44px;
        padding: 0 22px;
        border-radius: 10px;
        border: 1px solid #7f1d2d !important;
        background: #7f1d2d !important;
        color: #ffffff !important;
        fill: #ffffff !important;
        stroke: #ffffff !important;
        font-size: 13px;
        font-weight: 800;
        text-decoration: none;
        cursor: pointer;
        box-shadow:
            0 0 0 3px rgba(127, 29, 45, 0.12),
            0 10px 22px rgba(127, 29, 45, 0.08) !important;
        transition: color .08s linear, transform .18s ease, box-shadow .18s ease, border-color .18s ease, background .18s ease;
        z-index: 0;
    }
    .health-filter-btn,
    .health-filter-btn * {
        color: #ffffff !important;
        fill: #ffffff !important;
    }

    .health-filter-actions .health-filter-btn {
        background: #7f1d2d !important;
        border-color: #7f1d2d !important;
        color: #ffffff !important;
    }

    .health-filter-actions .health-filter-btn-reset {
        background: #ffffff !important;
        border-color: #cbd5e1 !important;
        color: #111827 !important;
        -webkit-text-fill-color: #111827 !important;
    }
    .health-filter-actions .health-filter-btn-reset,
    .health-filter-actions .health-filter-btn-reset * {
        color: #111827 !important;
        -webkit-text-fill-color: #111827 !important;
    }

    .health-filter-actions button.health-filter-btn:not(.health-filter-btn-reset) {
        background: #7f1d2d !important;
        border-color: #7f1d2d !important;
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }

    .health-filter-actions button.health-filter-btn:not(.health-filter-btn-reset):hover,
    .health-filter-actions a.health-filter-btn-reset:hover {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #7f1d2d !important;
        -webkit-text-fill-color: #7f1d2d !important;
    }

    .health-filter-actions .health-filter-btn,
    .health-filter-actions .health-filter-btn *,
    button.health-filter-btn,
    .health-filter-form .health-filter-actions button.health-filter-btn,
    div.health-filter-actions button[type="submit"].health-filter-btn {
        color: white !important;
        -webkit-text-fill-color: white !important;
        fill: white !important;
        stroke: white !important;
    }

    button.health-filter-btn,
    button.health-filter-btn * {
        color: white !important;
        -webkit-text-fill-color: white !important;
    }

    .health-filter-form .health-filter-actions a.health-filter-btn-reset,
    .health-filter-form .health-filter-actions a.health-filter-btn-reset:visited,
    .health-filter-form .health-filter-actions a.health-filter-btn-reset *,
    div.health-filter-actions a.health-filter-btn-reset {
        color: #111827 !important;
        -webkit-text-fill-color: #111827 !important;
        fill: #111827 !important;
        stroke: #111827 !important;
    }

    .health-filter-form .health-filter-actions a.health-filter-btn-reset:hover,
    .health-filter-form .health-filter-actions a.health-filter-btn-reset:hover * {
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
    }

    .health-filter-btn::after {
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
        transition: transform .42s ease;
        z-index: -1;
    }

    .health-filter-btn:hover {
        transform: translateY(-1px);
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #7f1d2d !important;
        -webkit-text-fill-color: #7f1d2d !important;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(127, 29, 45, 0.16);
    }

    .health-filter-btn:hover * {
        color: #7f1d2d !important;
    }

    .health-filter-btn:hover::after {
        transform: translateX(135%);
    }

    .health-filter-btn-reset {
        background: #ffffff;
        border-color: #cbd5e1;
        color: #111827 !important;
        box-shadow:
            0 0 0 3px rgba(100, 116, 139, 0.08),
            0 10px 22px rgba(71, 85, 105, 0.12);
    }

    .health-filter-modal {
        position: fixed;
        inset: 0;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 24px;
        background: rgba(15, 23, 42, 0.62);
        backdrop-filter: blur(6px);
        z-index: 1200;
    }

    .health-filter-modal.is-open {
        display: flex;
    }

    .health-filter-modal-card {
        width: min(560px, 100%);
        border-radius: 18px;
        background: #ffffff;
        border: 1px solid #fecaca;
        border-bottom: 4px solid #70131B;
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28);
        overflow: visible;
        padding: 0;
    }

    .health-filter-modal-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        padding: 18px 20px;
        background: linear-gradient(135deg, #7f1d1d, #b91c1c);
        color: #ffffff;
        border-radius: 18px 18px 0 0;
    }

    .health-filter-modal-head-main {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    .health-filter-modal-badge {
        width: 48px;
        height: 48px;
        border-radius: 10px;
        border: 1px solid rgba(255, 255, 255, 0.26);
        background: rgba(255, 255, 255, 0.10);
        color: #facc15;
        display: grid;
        place-items: center;
        flex: 0 0 auto;
    }

    .health-filter-modal-badge svg {
        width: 22px;
        height: 22px;
    }

    .health-filter-modal-title {
        margin: 0;
        font-size: 20px;
        font-weight: 900;
        color: #ffffff !important;
    }

    .health-filter-modal-copy {
        margin: 6px 0 0;
        color: rgba(255, 255, 255, 0.88) !important;
        font-size: 13px;
        line-height: 1.6;
    }

    .health-filter-modal-close {
        position: relative;
        overflow: hidden;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 44px;
        min-width: 44px;
        height: 44px;
        min-height: 44px;
        flex: 0 0 44px;
        border: 1px solid rgba(255,255,255,0.24);
        border-radius: 999px;
        background: rgba(112, 19, 27, 0.45);
        color: #ffffff;
        cursor: pointer;
        transition: transform .18s ease, background .18s ease, color .18s ease, border-color .18s ease;
    }

    .health-filter-modal-close::after {
        content: "";
        position: absolute;
        top: -35%;
        left: -72%;
        width: 48%;
        height: 170%;
        background: linear-gradient(120deg, transparent 0%, rgba(255, 244, 180, .18) 34%, rgba(255, 244, 180, .58) 50%, rgba(255, 244, 180, .18) 66%, transparent 100%);
        transform: skewX(-18deg);
        transition: left .48s ease;
        pointer-events: none;
    }

    .health-filter-modal-close:hover,
    .health-filter-modal-close:focus {
        background: #facc15;
        border-color: #facc15;
        color: #70131B;
        transform: translateY(-1px);
    }

    .health-filter-modal-close:hover::after,
    .health-filter-modal-close:focus::after {
        left: 128%;
    }

    .health-filter-modal-close svg {
        width: 18px;
        height: 18px;
        position: relative;
        z-index: 1;
    }

    .health-summary-label {
        font-size: 17px;
        letter-spacing: 0.5px;
        display: inline-flex;
        flex-direction: column;
        line-height: 1.15;
    }

    .health-summary-value {
        color: #70131B;
        font-size: 17px;
    }

    .health-summary-row {
        display: flex;
        align-items: center;
        justify-content: center;
        flex-direction: column;
        gap: 0;
        width: 100%;
    }

    .health-table-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 12px;
        flex-wrap: wrap;
    }

    .health-table-title {
        margin: 0;
        font-size: 18px;
        font-weight: 900;
        color: #70131B;
        letter-spacing: 0.01em;
    }

    .health-highlight-row {
        position: relative;
        background: linear-gradient(180deg, rgba(243, 232, 255, 0.98), rgba(237, 233, 254, 0.98));
        box-shadow: inset 4px 0 0 #7c3aed;
        transition: background 0.3s ease, box-shadow 0.3s ease;
    }

    .health-row-clickable {
        cursor: pointer;
    }

    .health-row-clickable:hover td {
        background: rgba(220, 252, 231, 0.58);
    }

    .health-row-clickable td {
        transition: background 0.16s ease;
    }

    .health-highlight-row td {
        background: transparent;
    }

    .verification-doc-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 10px;
    }
    .verification-doc-card {
        min-height: 252px;
        border: 1px solid rgba(112, 19, 27, 0.14);
        border-radius: 14px;
        background: linear-gradient(180deg, #ffffff 0%, #fff7f7 100%);
        padding: 10px;
        text-decoration: none;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 8px;
        transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
    }
    .verification-doc-card:hover {
        transform: translateY(-2px);
        border-color: rgba(250, 204, 21, 0.75);
        box-shadow: 0 14px 24px rgba(112, 19, 27, 0.12);
    }
    .verification-doc-card strong {
        display: block;
        color: #70131B;
        font-size: 12px;
        margin-top: 8px;
    }
    .verification-doc-card span {
        color: #475569;
        font-size: 12px;
        font-weight: 900;
    }
    .verification-doc-card svg {
        width: 22px;
        height: 22px;
        color: #70131B;
        margin-bottom: 10px;
    }
    .verification-doc-card.health-form-doc-card {
        position: relative;
        overflow: hidden;
        border-color: rgba(250, 204, 21, 0.82);
        background: linear-gradient(180deg, #ffffff 0%, #fffafa 100%);
    }
    .health-form-doc-preview {
        position: relative;
        flex: 1 1 auto;
        min-height: 190px;
        border-radius: 12px;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        text-align: center;
        isolation: isolate;
    }
    .health-form-doc-preview::before {
        content: "";
        position: absolute;
        inset: 8px;
        background: url('{{ asset('images/pup_logo_print.jpg') }}') center / contain no-repeat;
        opacity: 0.12;
        filter: blur(1.2px);
        z-index: -1;
    }
    .health-form-doc-title {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 4px;
        color: #70131B;
        font-size: 16px;
        font-weight: 900;
        line-height: 1.02;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    .verification-doc-card.health-form-doc-card strong {
        margin-top: 8px;
        text-align: left;
    }
    .verification-doc-card.health-form-doc-card > span:last-child {
        text-align: left;
    }
    .verification-doc-preview {
        width: 100%;
        height: 190px;
        border-radius: 10px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        background: #ffffff;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .verification-doc-preview img,
    .verification-doc-preview iframe {
        width: 100%;
        height: 100%;
        border: 0;
        object-fit: cover;
        background: #ffffff;
    }
    #verifyApprovalModal .pending-document-preview img { object-fit: contain; }
    .verification-doc-card:not(a) {
        justify-content: center;
    }
    .verification-doc-card:not(a) strong,
    .verification-doc-card:not(a) span {
        text-align: center;
    }
    .verify-screening-grid {
        display: grid;
        gap: 12px;
    }
    .verify-screening-field label {
        display: block;
        margin-bottom: 5px;
        color: #64748b;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.06em;
        text-transform: uppercase;
    }
    .verify-screening-control {
        width: 100%;
        min-height: 42px;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        background: #ffffff;
        color: #111827;
        padding: 10px 12px;
        font-weight: 700;
    }

    select.verify-screening-control {
        appearance: none;
        background-image:
            linear-gradient(45deg, transparent 50%, #70131B 50%),
            linear-gradient(135deg, #70131B 50%, transparent 50%);
        background-position:
            calc(100% - 18px) 50%,
            calc(100% - 12px) 50%;
        background-size: 6px 6px, 6px 6px;
        background-repeat: no-repeat;
        padding-right: 38px;
    }

    .verify-screening-control:focus {
        outline: none;
        border-color: #facc15;
        box-shadow: 0 0 0 4px rgba(250, 204, 21, 0.18);
    }

    .verify-other-reason-field {
        display: none;
        margin-top: 10px;
    }

    .verify-other-reason-field.is-open {
        display: block;
    }
    .verify-check-row {
        display: flex;
        align-items: flex-start;
        gap: 9px;
        padding: 10px 12px;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #f8fafc;
        color: #111827;
        font-size: 13px;
        font-weight: 800;
    }
    .verify-check-row input {
        margin-top: 2px;
        accent-color: #70131B;
    }
    .verify-approval-btn-pending {
        background: #fff7ed;
        border-color: #fdba74;
        color: #9a3412;
    }

    @keyframes healthHighlightPulse {
        0%, 100% {
            box-shadow: inset 4px 0 0 #7c3aed, 0 0 0 rgba(124, 58, 237, 0);
        }
        50% {
            box-shadow: inset 4px 0 0 #7c3aed, 0 0 0 6px rgba(124, 58, 237, 0.12);
        }
    }

    html[data-theme="dark"] .health-records-overview {
        background: rgba(15, 23, 42, 0.96);
        border-color: rgba(250, 204, 21, 0.18);
        box-shadow: 0 18px 38px rgba(0, 0, 0, .28);
    }

    html[data-theme="dark"] .health-records-overview-head {
        border-bottom-color: rgba(250, 204, 21, 0.12);
        background: linear-gradient(135deg, rgba(112, 19, 27, .34), rgba(15, 23, 42, .88));
    }

    html[data-theme="dark"] .health-records-title-icon,
    html[data-theme="dark"] .health-records-last-updated-icon {
        background: rgba(250, 204, 21, .12);
        color: #facc15;
    }

    html[data-theme="dark"] .health-records-title-copy h2,
    html[data-theme="dark"] .health-records-last-updated strong {
        color: #f8fafc;
    }

    html[data-theme="dark"] .health-records-title-copy p,
    html[data-theme="dark"] .health-records-last-updated span {
        color: #cbd5e1;
    }

    html[data-theme="dark"] .health-records-overview-search {
        background: rgba(15, 23, 42, .92);
    }

    html[data-theme="dark"] .health-records-overview-search .health-records-search-wrap {
        background: rgba(17, 24, 39, .94);
        border-color: rgba(250, 204, 21, .20);
    }

    html[data-theme="dark"] .health-records-overview-search .health-records-search {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .health-records-overview-search .health-records-search::placeholder {
        color: #fecdd3 !important;
    }

    html[data-theme="dark"] .health-records-search-submit {
        background: rgba(127, 29, 45, .96);
        border-color: rgba(250, 204, 21, .22);
        color: #ffffff;
        box-shadow: 0 12px 24px rgba(0, 0, 0, .22);
    }

    html[data-theme="dark"] .health-records-search-submit:hover,
    html[data-theme="dark"] .health-records-search-submit:focus-visible {
        background: #facc15;
        border-color: #facc15;
        color: #7f1d2d;
    }

    html[data-theme="dark"] .health-summary-modern-card {
        background: rgba(17, 24, 39, .94);
        border-color: rgba(148, 163, 184, .18);
    }

    html[data-theme="dark"] .health-summary-modern-card.is-approved {
        background: rgba(20, 83, 45, .18);
        border-color: rgba(74, 222, 128, .42);
    }

    html[data-theme="dark"] .health-summary-modern-card.is-condition {
        background: rgba(127, 29, 29, .20);
        border-color: rgba(248, 113, 113, .42);
    }

    html[data-theme="dark"] .health-summary-modern-card.is-pending,
    html[data-theme="dark"] .health-summary-modern-card.is-compliance {
        background: linear-gradient(135deg, #70131B, #8f1727);
        border-color: rgba(250, 204, 21, .62);
    }

    html[data-theme="dark"] .health-summary-modern-card:not(.is-pending):not(.is-compliance) .health-summary-modern-copy,
    html[data-theme="dark"] .health-summary-modern-card:not(.is-pending):not(.is-compliance) .health-summary-modern-label,
    html[data-theme="dark"] .health-summary-modern-card:not(.is-pending):not(.is-compliance) .health-summary-modern-count {
        color: #f8fafc;
    }

    html[data-theme="dark"] .health-summary-modern-card:not(.is-pending):not(.is-compliance) .health-summary-modern-note {
        color: #cbd5e1;
    }

    html[data-theme="dark"] .health-summary-card {
        background: rgba(15, 23, 42, .96);
        border-color: rgba(250, 204, 21, .16);
        box-shadow: 0 18px 34px rgba(0, 0, 0, .24);
    }

    html[data-theme="dark"] .health-table-head {
        border-bottom-color: rgba(250, 204, 21, .18);
    }

    html[data-theme="dark"] #healthTable {
        background: rgba(15, 23, 42, .96);
        color: #f8fafc;
    }

    html[data-theme="dark"] #healthTable thead th {
        background: rgba(112, 19, 27, .58);
        color: #f8fafc !important;
        border-bottom-color: rgba(250, 204, 21, .22);
    }

    html[data-theme="dark"] #healthTable tbody tr {
        background: rgba(15, 23, 42, .92);
        border-bottom-color: rgba(148, 163, 184, .14);
    }

    html[data-theme="dark"] #healthTable tbody tr:nth-child(even) {
        background: rgba(17, 24, 39, .88);
    }

    html[data-theme="dark"] #healthTable tbody tr.health-row-clickable:hover td,
    html[data-theme="dark"] #healthTable tbody tr:hover td {
        background: rgba(250, 204, 21, .08) !important;
    }

    html[data-theme="dark"] #healthTable td {
        color: #f8fafc !important;
        border-bottom-color: rgba(148, 163, 184, .14);
    }

    html[data-theme="dark"] .readonly-modal-pagination {
        background: rgba(15, 23, 42, .96);
        border-color: rgba(148, 163, 184, .18);
        box-shadow: 0 12px 26px rgba(0, 0, 0, .24);
    }

    html[data-theme="dark"] .readonly-pagination-summary {
        color: #cbd5e1;
    }

    html[data-theme="dark"] .readonly-pagination-btn,
    html[data-theme="dark"] .readonly-pagination-per-page-select {
        background-color: rgba(17, 24, 39, .94);
        border-color: rgba(148, 163, 184, .24);
        color: #e2e8f0;
    }

    html[data-theme="dark"] .readonly-pagination-btn.is-active {
        background: #7f0010;
        border-color: #facc15;
        color: #ffffff !important;
    }

    html[data-theme="dark"] .readonly-pagination-btn:hover:not(:disabled) {
        background: #facc15;
        border-color: #facc15;
        color: #70131B;
    }

    html[data-theme="dark"] .readonly-pagination-per-page-select {
        background-image:
            linear-gradient(135deg, transparent 50%, #facc15 50%),
            linear-gradient(45deg, #facc15 50%, transparent 50%);
    }

    html[data-theme="dark"] .health-records-title,
    html[data-theme="dark"] .health-table-title,
    html[data-theme="dark"] .text-muted.health-summary-label,
    html[data-theme="dark"] .summary-item .health-summary-label span,
    html[data-theme="dark"] .health-filter-field label,
    html[data-theme="dark"] .health-records-search,
    html[data-theme="dark"] .health-records-search::placeholder,
    html[data-theme="dark"] .health-filter-select,
    html[data-theme="dark"] .health-summary-label,
    html[data-theme="dark"] .health-summary-value,
    html[data-theme="dark"] .summary-item h3,
    html[data-theme="dark"] .summary-item .text-danger {
        color: #ffffff !important;
    }

    html[data-theme="dark"] .health-summary-metric-card .health-summary-metric-label,
    html[data-theme="dark"] .health-summary-metric-card .health-summary-metric-label span,
    html[data-theme="dark"] .health-summary-metric-card .health-summary-metric-count {
        color: #ffffff !important;
    }

    html[data-theme="dark"] .health-summary-metric-card.is-approved {
        background: rgba(37, 99, 235, 0.16) !important;
        border: 1.5px solid #60a5fa !important;
    }

    html[data-theme="dark"] .health-summary-metric-card.is-condition {
        background: rgba(190, 18, 60, 0.16) !important;
        border: 1.5px solid #fb7185 !important;
    }

    html[data-theme="dark"] .health-summary-metric-card.is-approved .health-summary-metric-label,
    html[data-theme="dark"] .health-summary-metric-card.is-approved .health-summary-metric-label span {
        color: #bfdbfe !important;
    }

    html[data-theme="dark"] .health-summary-metric-card.is-condition .health-summary-metric-label,
    html[data-theme="dark"] .health-summary-metric-card.is-condition .health-summary-metric-label span {
        color: #fecdd3 !important;
    }

    html[data-theme="dark"] .health-summary-metric-card.is-approved .health-summary-metric-count {
        color: #dbeafe !important;
    }

    html[data-theme="dark"] .health-summary-metric-card.is-condition .health-summary-metric-count {
        color: #ffe4e6 !important;
    }

    html[data-theme="dark"] .health-records-search-toggle {
        background: rgba(17, 24, 39, 0.96);
        border-color: rgba(250, 204, 21, 0.16);
        color: #facc15;
    }

    html[data-theme="dark"] .health-records-search-toggle:hover,
    html[data-theme="dark"] .health-records-search-toggle:focus {
        background: rgba(250, 204, 21, 0.18);
        border-color: #facc15;
        color: #111827;
    }

    html[data-theme="dark"] .health-filter-toggle {
        background: rgba(17, 24, 39, 0.96);
        border-color: rgba(250, 204, 21, 0.16);
        color: #facc15;
    }

    html[data-theme="dark"] .health-filter-toggle:hover,
    html[data-theme="dark"] .health-filter-toggle.is-open {
        background: rgba(250, 204, 21, 0.18);
        border-color: #facc15;
        color: #111827 !important;
    }
    html[data-theme="dark"] .card .text-muted,
    html[data-theme="dark"] .card th,
    html[data-theme="dark"] .card td,
    html[data-theme="dark"] .card td *,
    html[data-theme="dark"] .student-name {
        color: #ffffff !important;
    }

    html[data-theme="dark"] .health-records-search::placeholder {
        color: #fecdd3 !important;
    }

    html[data-theme="dark"] .health-records-title {
        border-color: rgba(250, 204, 21, 0.30);
        background: transparent;
        box-shadow: none;
    }

    html[data-theme="dark"] .health-records-search,
    html[data-theme="dark"] .health-filter-select {
        background: rgba(18, 8, 12, 0.86);
        border-color: rgba(250, 204, 21, 0.28);
        border-bottom-color: #70131B !important;
        box-shadow:
            0 0 0 2px rgba(250, 204, 21, 0.06),
            0 10px 20px rgba(0, 0, 0, 0.20);
    }

    html[data-theme="dark"] .health-filter-select-wrap::after {
        border-color: #facc15;
    }

    html[data-theme="dark"] .health-filter-date {
        color-scheme: dark;
        color: #ffffff;
    }

    html[data-theme="dark"] .health-filter-custom-trigger {
        background: rgba(18, 8, 12, 0.86);
        border-color: rgba(250, 204, 21, 0.28);
        color: #ffffff;
        box-shadow:
            0 0 0 2px rgba(250, 204, 21, 0.06),
            0 10px 20px rgba(0, 0, 0, 0.20);
    }

    html[data-theme="dark"] .health-filter-custom-trigger::after {
        border-color: #facc15;
    }

    html[data-theme="dark"] .health-filter-custom-menu {
        background: #111827;
        border-color: rgba(250, 204, 21, 0.18);
        box-shadow: 0 18px 32px rgba(0, 0, 0, 0.34);
    }

    html[data-theme="dark"] .health-filter-custom-option {
        background: #111827;
        color: #ffffff;
    }

    html[data-theme="dark"] .health-filter-custom-option:hover,
    html[data-theme="dark"] .health-filter-custom-option:focus {
        background: #facc15;
        color: #70131B;
    }

    html[data-theme="dark"] .health-filter-custom-option.is-selected {
        background: #70131B;
        color: #ffffff;
    }

    html[data-theme="dark"] .health-records-search-toggle {
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
        border-color: rgba(250, 204, 21, 0.28) !important;
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.16),
            0 12px 22px rgba(0, 0, 0, 0.24) !important;
    }

    html[data-theme="dark"] .health-records-toolbar {
        border-color: rgba(250, 204, 21, 0.24);
        background: linear-gradient(135deg, rgba(112, 19, 27, 0.68) 0%, rgba(86, 16, 26, 0.64) 48%, rgba(44, 14, 18, 0.72) 100%);
        box-shadow:
            0 0 0 2px rgba(250, 204, 21, 0.07),
            0 16px 28px rgba(0, 0, 0, 0.22);
    }

    html[data-theme="dark"] .health-medical-launch-btn {
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.16),
            0 12px 22px rgba(0, 0, 0, 0.24);
    }

    html[data-theme="dark"] .health-medical-launch-btn:hover,
    html[data-theme="dark"] .health-medical-launch-btn:focus {
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(0, 0, 0, 0.22);
    }

    html[data-theme="dark"] .btn-view {
        background: linear-gradient(135deg, rgba(127, 29, 45, 0.22), rgba(148, 28, 57, 0.18));
        border-color: rgba(250, 204, 21, 0.18);
        color: #ffffff;
    }

    html[data-theme="dark"] .btn-view:hover {
        border-color: rgba(250, 204, 21, 0.4);
        box-shadow: 0 14px 24px rgba(0, 0, 0, 0.22);
    }

    html[data-theme="dark"] .btn-sign {
        color: #ffffff;
    }

    html[data-theme="dark"] .btn-signed,
    html[data-theme="dark"] .btn-readonly {
        background: linear-gradient(135deg, rgba(71, 85, 105, 0.78), rgba(51, 65, 85, 0.92));
        border-color: rgba(148, 163, 184, 0.28);
        color: #e2e8f0;
    }

    html[data-theme="dark"] .health-issued-badge {
        background: linear-gradient(135deg, rgba(20, 83, 45, 0.96), rgba(21, 128, 61, 0.84));
        border-color: rgba(74, 222, 128, 0.30);
        color: #ecfdf5;
        box-shadow:
            0 0 0 3px rgba(34, 197, 94, 0.10),
            0 12px 22px rgba(0, 0, 0, 0.24);
    }

    html[data-theme="dark"] .health-filter-modal-card {
        background: rgba(15, 23, 42, 0.98);
        border-color: rgba(248, 113, 113, 0.45);
        border-bottom-color: #70131B;
        box-shadow: 0 18px 32px rgba(0, 0, 0, 0.24);
    }

    html[data-theme="dark"] .health-filter-modal-head {
        background: linear-gradient(135deg, #7f1d1d, #b91c1c);
    }

    html[data-theme="dark"] .health-filter-modal-title,
    html[data-theme="dark"] .health-filter-modal-copy {
        color: #ffffff !important;
    }

    html[data-theme="dark"] .health-filter-modal-title,
    html[data-theme="dark"] .health-filter-modal-close {
        color: #ffffff;
    }

    html[data-theme="dark"] .health-filter-modal-copy {
        color: #cbd5e1;
    }

    html[data-theme="dark"] .health-filter-modal-close {
        background: rgba(112, 19, 27, 0.45);
        border-color: rgba(255, 255, 255, 0.24);
    }

    html[data-theme="dark"] .health-filter-modal-close:hover,
    html[data-theme="dark"] .health-filter-modal-close:focus {
        background: #facc15;
        border-color: #facc15;
        color: #70131B;
    }

    html[data-theme="dark"] .health-summary-card::before {
        background: #facc15;
    }

    html[data-theme="dark"] .summary-item .card {
        background: rgba(15, 23, 42, 0.96);
        border-color: rgba(148, 163, 184, 0.14);
    }

    html[data-theme="dark"] .health-highlight-row {
        background: linear-gradient(180deg, rgba(76, 29, 149, 0.34), rgba(91, 33, 182, 0.28));
        box-shadow: inset 4px 0 0 #a855f7;
    }

    html[data-theme="dark"] .health-row-clickable:hover td {
        background: rgba(20, 83, 45, 0.34);
    }
    .verify-approval-modal {
        position: fixed;
        inset: 0;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(6px);
        z-index: 1300;
    }

    .verify-approval-modal.is-open {
        display: flex;
    }

    .verify-approval-modal-card {
        width: min(980px, 100%);
        max-height: min(88vh, 760px);
        display: flex;
        flex-direction: column;
        border-radius: 20px;
        background: #ffffff;
        border: 1px solid rgba(112, 19, 27, 0.24);
        box-shadow: 0 28px 80px rgba(15, 23, 42, 0.30);
        overflow: hidden;
    }

    .verify-approval-modal-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 22px 24px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.16);
        background: linear-gradient(135deg, #9f1d24 0%, #b91c1c 100%);
        color: #ffffff;
    }

    .verify-approval-modal-head-main {
        display: flex;
        align-items: center;
        gap: 16px;
        min-width: 0;
    }

    .verify-approval-modal-badge {
        width: 48px;
        height: 48px;
        flex: 0 0 48px;
        border-radius: 12px;
        border: 1px solid rgba(255, 255, 255, 0.30);
        background: rgba(255, 255, 255, 0.16);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        font-weight: 900;
        letter-spacing: 0.04em;
    }

    .verify-approval-modal-title {
        margin: 0;
        font-size: 20px;
        font-weight: 900;
        color: #ffffff !important;
    }

    .verify-approval-modal-copy {
        margin: 4px 0 0;
        font-size: 13px;
        color: #ffffff !important;
    }

    .verify-approval-modal-close {
        width: 44px;
        height: 44px;
        border-radius: 999px;
        border: 1px solid rgba(255, 255, 255, 0.24);
        background: rgba(255, 255, 255, 0.14);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        position: relative;
        overflow: hidden;
        transition: all 0.3s ease;
    }

    .verify-approval-modal-close::before {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(90deg,
            rgba(255, 248, 196, 0) 0%,
            rgba(255, 239, 181, 0.14) 22%,
            rgba(255, 239, 181, 0.52) 48%,
            rgba(255, 239, 181, 0.14) 72%,
            rgba(255, 248, 196, 0) 100%);
        transform: translateX(-135%);
        transition: transform 1.5s ease;
        border-radius: 999px;
        z-index: 0;
    }

    .verify-approval-modal-close:hover {
        color: #70131B;
        background: #facc15;
        border-color: #facc15;
    }

    .verify-approval-modal-close:hover::before {
        transform: translateX(135%);
    }

    .verify-approval-modal-close svg {
        width: 20px;
        height: 20px;
        stroke-width: 2.5;
        position: relative;
        z-index: 1;
    }

    .verify-approval-body {
        padding: 22px 24px 24px;
        display: grid;
        gap: 14px;
        overflow-y: auto;
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.10), transparent 28%),
            #ffffff;
    }

    .verify-approval-student {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
    }

    .verify-approval-meta {
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        border-radius: 10px;
        padding: 10px 12px;
    }

    .verify-approval-meta-k {
        font-size: 10px;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
        font-weight: 700;
        margin-bottom: 4px;
    }

    .verify-approval-meta-v {
        font-size: 14px;
        font-weight: 700;
        color: #0f172a;
        word-break: break-word;
    }

    .verify-approval-doc-wrap {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px;
        background: #ffffff;
    }

    .verify-approval-doc-title,
    .verify-condition-title {
        margin: 0 0 8px;
        font-size: 13px;
        font-weight: 800;
        color: #1e293b;
    }

    .verify-condition-wrap {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px;
        background: #ffffff;
    }

    .verify-condition-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .verify-condition-item {
        min-height: 58px;
        border: 1px solid rgba(112, 19, 27, 0.10);
        border-radius: 12px;
        background: #fffaf7;
        padding: 10px 12px;
    }

    .verify-condition-item span {
        display: block;
        color: #64748b;
        font-size: 10px;
        font-weight: 900;
        letter-spacing: .06em;
        text-transform: uppercase;
        margin-bottom: 4px;
    }

    .verify-condition-item strong {
        display: block;
        color: #111827;
        font-size: 13px;
        font-weight: 900;
        word-break: break-word;
    }

    .verify-approval-doc-frame {
        height: 340px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        overflow: hidden;
        background: #f8fafc;
    }

    .verify-approval-doc-frame iframe {
        width: 100%;
        height: 100%;
        border: 0;
        background: #ffffff;
    }

    .verify-approval-doc-missing {
        border: 1px dashed #cbd5e1;
        background: #f8fafc;
        color: #64748b;
        border-radius: 10px;
        padding: 12px;
        font-size: 12px;
        font-weight: 600;
    }

    .verify-approval-actions {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 14px;
        padding-top: 14px;
        border-top: 1px solid rgba(112, 19, 27, 0.10);
    }

    #verifyApprovalModal .verify-approval-modal-card {
        min-height: 0;
    }

    #verifyApprovalModal .verify-approval-body {
        flex: 1 1 auto;
        min-height: 0;
        padding: 14px;
        gap: 10px;
        overflow-y: auto;
        overscroll-behavior: contain;
        scrollbar-width: thin;
        scrollbar-color: rgba(112, 19, 27, .42) transparent;
    }

    #verifyApprovalModal .verify-content-section {
        min-width: 0;
        padding: 10px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
    }

    #verifyApprovalModal .verify-content-section-heading {
        display: flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
        margin-bottom: 8px;
        color: #0f172a;
    }

    #verifyApprovalModal .verify-content-section-heading h4 {
        min-width: 0;
        margin: 0;
        font-size: 14px;
        line-height: 1.3;
        font-weight: 900;
        color: inherit;
    }

    #verifyApprovalModal .verify-section-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 22px;
        height: 22px;
        flex: 0 0 22px;
        border-radius: 6px;
        background: rgba(143, 34, 48, .14);
        color: #8f2230;
    }

    #verifyApprovalModal .verify-section-icon svg {
        width: 16px;
        height: 16px;
    }

    #verifyApprovalModal .verify-approval-student {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 8px;
    }

    #verifyApprovalModal .verify-approval-meta {
        display: grid;
        grid-template-columns: 18px minmax(0, 1fr);
        align-items: start;
        column-gap: 7px;
        min-width: 0;
        padding: 8px;
        border-radius: 8px;
    }

    #verifyApprovalModal .verify-meta-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 18px;
        height: 18px;
        color: #8f2230;
    }

    #verifyApprovalModal .verify-meta-icon svg {
        width: 16px;
        height: 16px;
    }

    #verifyApprovalModal .verify-approval-meta-k {
        margin-bottom: 3px;
        font-size: 10px;
        line-height: 1.3;
    }

    #verifyApprovalModal .verify-approval-meta-v {
        font-size: 14px;
        line-height: 1.3;
    }

    #verifyApprovalModal .verify-approval-doc-wrap,
    #verifyApprovalModal .verify-condition-wrap {
        padding: 10px;
        border-radius: 10px;
    }

    #verifyApprovalModal .verify-approval-doc-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 8px;
    }

    #verifyApprovalModal .verify-approval-doc-heading .verify-content-section-heading {
        margin: 0;
    }

    #verifyApprovalModal .verify-doc-count {
        flex: 0 0 auto;
        padding: 4px 8px;
        border: 1px solid #bbf7d0;
        border-radius: 999px;
        background: #ecfdf5;
        color: #166534;
        font-size: 11px;
        font-weight: 800;
        line-height: 1.2;
    }

    #verifyApprovalModal .verification-doc-grid {
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 8px;
    }

    #verifyApprovalModal .verification-doc-card {
        min-width: 0;
        min-height: 0;
        justify-content: flex-start;
        gap: 6px;
        padding: 8px;
        border-radius: 8px;
    }

    #verifyApprovalModal .verification-doc-card strong {
        margin: 0;
        font-size: 12px;
        line-height: 1.3;
        overflow-wrap: anywhere;
    }

    #verifyApprovalModal .verification-doc-card .verification-doc-status {
        display: flex;
        align-items: center;
        gap: 5px;
        color: #15803d;
        font-size: 12px;
        font-weight: 800;
    }

    #verifyApprovalModal .verification-doc-card .verification-doc-status-spacer {
        display: block;
        width: 100%;
        height: 18px;
        min-height: 18px;
        flex: 0 0 18px;
        visibility: hidden;
    }

    #verifyApprovalModal .verification-doc-status::before {
        content: none;
    }

    #verifyApprovalModal .verification-doc-status-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 18px;
        height: 18px;
        flex: 0 0 18px;
        border-radius: 50%;
        background: #22c55e;
        color: #ffffff;
    }

    #verifyApprovalModal .verification-doc-status-icon svg {
        width: 12px;
        height: 12px;
        stroke-width: 3;
    }

    #verifyApprovalModal .verification-doc-card.is-missing .verification-doc-status {
        color: #b91c1c;
    }

    #verifyApprovalModal .verification-doc-card.is-missing .verification-doc-status::before {
        background: #ef4444;
    }

    #verifyApprovalModal .verification-doc-preview {
        height: 128px;
        min-height: 128px;
        flex: 0 0 128px;
        border-radius: 6px;
    }

    #verifyApprovalModal .health-form-doc-preview {
        height: 128px;
        min-height: 128px;
        flex: 0 0 128px;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        background: #ffffff;
    }

    #verifyApprovalModal .health-form-doc-preview::before {
        inset: 4px;
    }

    #verifyApprovalModal .health-form-doc-title {
        font-size: 12px;
        line-height: 1.05;
    }

    #verifyApprovalModal .verification-doc-preview > svg {
        width: 28px;
        height: 28px;
        margin: 0;
        color: #8f2230;
    }

    #verifyApprovalModal .verification-doc-meta {
        min-height: 16px;
        color: #64748b;
        font-size: 11px;
        font-weight: 600;
        line-height: 1.3;
    }

    #verifyApprovalModal .verification-doc-open {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        min-height: 30px;
        margin-top: auto;
        padding: 5px 8px;
        border: 1px solid #8f2230;
        border-radius: 6px;
        color: #8f2230;
        font-size: 12px;
        font-weight: 800;
        text-align: center;
    }

    #verifyApprovalModal .verification-doc-open svg {
        width: 14px;
        height: 14px;
        flex: 0 0 14px;
        display: block;
        align-self: center;
        margin: 0 !important;
    }

    #verifyApprovalModal .verification-doc-open > span {
        display: block;
        line-height: 1.2;
    }

    #verifyApprovalModal .verify-condition-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
    }

    #verifyApprovalModal .verify-condition-item {
        min-width: 0;
        padding: 9px 10px;
        border-radius: 8px;
    }

    #verifyApprovalModal .verify-condition-item.is-no-condition {
        position: relative;
        display: grid;
        grid-template-columns: 22px minmax(0, 1fr);
        align-items: start;
        column-gap: 8px;
        grid-column: 1 / -1;
        border-color: #d8dde5;
        background: #f8fafc;
    }

    #verifyApprovalModal .verify-condition-status-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 18px;
        height: 18px;
        grid-column: 1;
        grid-row: 1 / span 2;
        border-radius: 50%;
        background: #22c55e;
        color: #ffffff;
    }

    #verifyApprovalModal .verify-condition-status-icon svg {
        width: 12px;
        height: 12px;
        stroke-width: 3;
    }

    #verifyApprovalModal .verify-condition-item.is-no-condition > span:not(.verify-condition-status-icon) {
        margin: 0;
        color: #166534;
        font-size: 13px;
        text-transform: none;
        letter-spacing: 0;
    }

    #verifyApprovalModal .verify-condition-item.is-no-condition > span:not(.verify-condition-status-icon),
    #verifyApprovalModal .verify-condition-item.is-no-condition > strong {
        grid-column: 2;
    }

    #verifyApprovalModal .verify-condition-item.is-no-condition strong {
        font-size: 12px;
        font-weight: 600;
    }

    #verifyApprovalModal .verify-condition-item.is-with-condition {
        background: #fff7f7;
        border-color: #fecaca;
    }

    #verifyApprovalModal .verify-resubmission-only-form {
        margin: 0;
        padding: 14px;
        border-radius: 12px;
    }

    #verifyApprovalModal .verify-resubmission-help-note {
        margin: 0 0 10px;
        font-size: 13px;
        line-height: 1.45;
    }

    #verifyApprovalModal .verify-resubmission-toggle-row {
        min-height: 44px;
        margin-bottom: 10px;
        padding: 10px 12px;
        border-radius: 8px;
    }

    #verifyApprovalModal .verify-resubmission-panel {
        display: none;
        gap: 12px;
        padding: 12px;
        border-radius: 8px;
    }

    #verifyApprovalModal .verify-resubmission-panel.is-open {
        display: grid;
    }

    #verifyApprovalModal .verify-resubmission-option input:disabled {
        cursor: not-allowed;
        opacity: .72;
    }

    #verifyApprovalModal .verify-resubmission-options {
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 7px;
    }

    #verifyApprovalModal .verify-resubmission-option {
        min-width: 0;
        min-height: 40px;
        padding: 8px 9px;
        border-radius: 7px;
        font-size: 13px;
        line-height: 1.35;
    }

    #verifyApprovalModal .verify-resubmission-only-form .verify-content-section-heading h4 {
        font-size: 18px;
    }

    #verifyApprovalModal .verify-resubmission-only-form .verify-section-icon {
        width: 30px;
        height: 30px;
        flex-basis: 30px;
        border-radius: 7px;
    }

    #verifyApprovalModal .verify-resubmission-only-form .verify-section-icon svg {
        width: 20px;
        height: 20px;
    }

    #verifyApprovalModal .verify-resubmission-title {
        margin: 0;
        font-size: 13px;
        font-weight: 800;
        text-transform: uppercase;
    }

    #verifyApprovalModal .verify-resubmission-only-form .verify-textarea-field textarea {
        min-height: 60px;
        font-size: 14px;
    }

    #verifyApprovalModal .verify-content-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        padding-top: 4px;
    }

    #verifyApprovalModal .verify-content-action-group {
        display: flex;
        justify-content: flex-end;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        min-width: 0;
    }

    #verifyApprovalModal .verify-assessment-dropdown {
        position: relative;
        display: inline-flex;
        align-items: center;
    }

    #verifyApprovalModal .verify-assessment-dropdown[hidden],
    #verifyApprovalModal .verify-assessment-menu[hidden] {
        display: none !important;
    }

    #verifyApprovalModal .verify-assessment-trigger {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    #verifyApprovalModal .verify-assessment-trigger svg {
        width: 15px;
        height: 15px;
        flex: 0 0 15px;
        transition: transform .18s ease;
    }

    #verifyApprovalModal .verify-assessment-trigger[aria-expanded="true"] svg {
        transform: rotate(180deg);
    }

    #verifyApprovalModal .verify-assessment-menu {
        position: absolute;
        right: 0;
        bottom: calc(100% + 8px);
        z-index: 40;
        display: grid;
        min-width: 190px;
        gap: 3px;
        padding: 5px;
        border: 1px solid #d8b6bb;
        border-radius: 9px;
        background: #ffffff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, .2);
    }

    #verifyApprovalModal .verify-content-actions .verify-assessment-menu-item {
        justify-content: flex-start;
        min-height: 38px;
        padding: 8px 10px;
        border: 0;
        border-radius: 6px;
        background: transparent;
        color: #334155;
        text-align: left;
        white-space: nowrap;
        isolation: auto;
        transition: background .16s ease, color .16s ease;
    }

    #verifyApprovalModal .verify-content-actions .verify-assessment-menu-item::before {
        content: none !important;
    }

    #verifyApprovalModal .verify-content-actions .verify-assessment-menu-item:hover,
    #verifyApprovalModal .verify-content-actions .verify-assessment-menu-item:focus-visible {
        background: #fef3c7;
        color: #70131b;
        outline: none;
    }

    #verifyApprovalModal .verify-content-actions button {
        min-height: 42px;
        padding: 9px 14px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #f8fafc;
        color: #334155;
        font: inherit;
        font-size: 12px;
        font-weight: 800;
        position: relative;
        overflow: hidden;
        isolation: isolate;
        cursor: pointer;
        transition: transform .18s ease, background .18s ease, border-color .18s ease, color .18s ease, box-shadow .18s ease;
    }

    #verifyApprovalModal .verify-content-actions button:disabled {
        cursor: not-allowed;
    }

    #verifyApprovalModal .verify-content-actions button > span {
        position: relative;
        z-index: 1;
    }

    #verifyApprovalModal .verify-content-actions button[hidden] {
        display: none !important;
    }

    #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw {
        border-color: #8f2230;
        background: #70131B;
        color: #ffffff;
    }

    #verifyApprovalModal .verify-content-actions .verify-proposed-walkin {
        border-color: #8f2230;
        background: #70131B;
        color: #ffffff;
    }

    #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw::before,
    #verifyApprovalModal .verify-content-actions .verify-proposed-walkin::before {
        content: '';
        position: absolute;
        inset: 0 auto 0 0;
        width: 42%;
        background: linear-gradient(90deg, transparent, rgba(255, 245, 184, .9), transparent);
        transform: translateX(-150%) skewX(-18deg);
        transition: transform .48s ease;
        pointer-events: none;
        z-index: 0;
    }

    #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:hover:not(:disabled),
    #verifyApprovalModal .verify-content-actions .verify-proposed-walkin:hover:not(:disabled),
    #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:focus-visible:not(:disabled),
    #verifyApprovalModal .verify-content-actions .verify-proposed-walkin:focus-visible:not(:disabled) {
        transform: translateY(-1px);
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 8px 18px rgba(112, 19, 27, .18);
        outline: none;
    }

    #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:hover:not(:disabled) > span,
    #verifyApprovalModal .verify-content-actions .verify-proposed-walkin:hover:not(:disabled) > span,
    #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:focus-visible:not(:disabled) > span,
    #verifyApprovalModal .verify-content-actions .verify-proposed-walkin:focus-visible:not(:disabled) > span {
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
    }

    #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:hover:not(:disabled)::before,
    #verifyApprovalModal .verify-content-actions .verify-proposed-walkin:hover:not(:disabled)::before,
    #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:focus-visible:not(:disabled)::before,
    #verifyApprovalModal .verify-content-actions .verify-proposed-walkin:focus-visible:not(:disabled)::before {
        transform: translateX(280%) skewX(-18deg);
    }

    #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:disabled {
        border-color: #8f5960;
        background: #65313a;
        color: #f0dfe1;
        opacity: .88;
    }

    #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:disabled::before {
        display: none;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-content-section {
        border-color: #334155;
        background: #111827;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-content-section-heading,
    html[data-theme="dark"] #verifyApprovalModal .verify-approval-meta-v,
    html[data-theme="dark"] #verifyApprovalModal .verify-approval-doc-title,
    html[data-theme="dark"] #verifyApprovalModal .verify-condition-title {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-section-icon,
    html[data-theme="dark"] #verifyApprovalModal .verify-meta-icon {
        color: #fca5a5 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-approval-meta {
        border-color: #334155;
        background: #1e293b;
    }

    html[data-theme="dark"] #verifyApprovalModal .verification-doc-card {
        border-color: #334155;
        background: #1e293b;
    }

    html[data-theme="dark"] #verifyApprovalModal .verification-doc-card strong {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verification-doc-card .verification-doc-status {
        color: #86efac !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verification-doc-card.is-missing .verification-doc-status {
        color: #fca5a5 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verification-doc-open {
        border-color: #b44a58;
        color: #fecdd3 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verification-doc-status-icon {
        background: #22c55e;
        color: #ffffff !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verification-doc-meta {
        color: #cbd5e1 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-doc-count {
        border-color: #166534;
        background: #052e16;
        color: #bbf7d0 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions button:not(.verify-proposed-withdraw):not(.verify-proposed-walkin) {
        border-color: #475569;
        background: #1e293b;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw {
        color: #fecaca !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-proposed-walkin {
        color: #ffffff !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-assessment-menu {
        border-color: #475569;
        background: #1e293b;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-assessment-menu-item {
        color: #e2e8f0;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-assessment-menu-item:hover,
    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-assessment-menu-item:focus-visible {
        background: #273449 !important;
        color: #facc15 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:hover:not(:disabled),
    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-proposed-walkin:hover:not(:disabled),
    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:focus-visible:not(:disabled),
    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-proposed-walkin:focus-visible:not(:disabled) {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:hover:not(:disabled) > span,
    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-proposed-walkin:hover:not(:disabled) > span,
    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:focus-visible:not(:disabled) > span,
    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-proposed-walkin:focus-visible:not(:disabled) > span {
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-content-actions .verify-proposed-withdraw:disabled {
        color: #f0dfe1 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-condition-item.is-no-condition {
        border-color: #34445b;
        background: #182437;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-condition-item.is-no-condition > span:not(.verify-condition-status-icon),
    html[data-theme="dark"] #verifyApprovalModal .verify-condition-item.is-no-condition strong {
        color: #e2e8f0 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-condition-status-icon {
        color: #ffffff !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-condition-item.is-with-condition {
        border-color: #7f1d1d;
        background: #3f1d26;
    }

    @media (max-width: 900px) {
        #verifyApprovalModal .verify-approval-student {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        #verifyApprovalModal .verification-doc-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        #verifyApprovalModal .verify-resubmission-options {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 600px) {
        #verifyApprovalModal .verify-approval-body {
            padding: 10px;
        }

        #verifyApprovalModal .verification-doc-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        #verifyApprovalModal .verify-resubmission-options {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        #verifyApprovalModal .verify-content-actions {
            align-items: stretch;
            flex-direction: column-reverse;
        }

        #verifyApprovalModal .verify-content-action-group {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        #verifyApprovalModal .verify-content-actions button {
            width: 100%;
        }

        #verifyApprovalModal .verify-assessment-dropdown {
            grid-column: 1 / -1;
            width: 100%;
        }

        #verifyApprovalModal .verify-assessment-trigger {
            justify-content: center;
            width: 100%;
        }

        #verifyApprovalModal .verify-assessment-menu {
            right: 0;
            left: 0;
            min-width: 0;
        }
    }

    @media (max-width: 420px) {
        #verifyApprovalModal .verify-approval-student,
        #verifyApprovalModal .verification-doc-grid,
        #verifyApprovalModal .verify-condition-grid,
        #verifyApprovalModal .verify-resubmission-options {
            grid-template-columns: 1fr;
        }

        #verifyApprovalModal .verify-approval-doc-heading {
            align-items: flex-start;
            flex-direction: column;
        }
    }

    .verify-approval-actions.is-hidden {
        display: none;
    }

    .verify-approval-review-form {
        margin-top: 18px;
        padding: 16px;
        border: 1px solid rgba(112, 19, 27, 0.14);
        border-radius: 18px;
        background: linear-gradient(180deg, #ffffff 0%, #fffafa 100%);
    }

    .verify-review-grid,
    .verify-pending-reason-row {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    .verify-select-field,
    .verify-text-field,
    .verify-textarea-field {
        display: flex;
        flex-direction: column;
        gap: 7px;
        font-size: 12px;
        font-weight: 800;
        color: #1f2937;
    }

    .verify-select-field select,
    .verify-text-field input,
    .verify-textarea-field textarea {
        width: 100%;
        border: 1px solid rgba(148, 163, 184, 0.55);
        border-radius: 12px;
        padding: 10px 12px;
        background: #ffffff;
        color: #111827;
        font-size: 13px;
        font-weight: 700;
        outline: none;
    }

    .verify-textarea-field {
        margin-top: 12px;
    }

    .verify-textarea-field textarea {
        min-height: 84px;
        resize: vertical;
    }

    .verify-pending-reason-row {
        margin-top: 12px;
    }

    .verify-text-field {
        display: none;
    }

    .verify-text-field.is-open {
        display: flex;
    }

    .verify-approval-btn svg {
        width: 16px;
        height: 16px;
        flex: 0 0 auto;
    }

    .readonly-review-routing-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
        margin-top: 8px;
    }

    .readonly-final-review-field {
        grid-column: 1 / -1;
        order: 50;
    }

    .readonly-final-review-field form {
        margin: 0;
    }

    .readonly-final-review-btn {
        width: 100%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border: 1px solid rgba(112, 19, 27, 0.28);
        border-radius: 12px;
        background: #70131B;
        color: #facc15;
        font-size: 12px;
        font-weight: 900;
        padding: 11px 12px;
        cursor: pointer;
        transition: transform 0.18s ease, background 0.18s ease, color 0.18s ease, border-color 0.18s ease;
    }

    .readonly-final-review-btn svg {
        width: 16px;
        height: 16px;
    }

    .readonly-final-review-btn:hover {
        transform: translateY(-1px);
        background: #facc15;
        color: #70131B;
        border-color: #f59e0b;
    }

    @media (max-width: 640px) {
        .readonly-review-routing-actions {
            grid-template-columns: 1fr;
        }
    }

    .readonly-resubmission-field {
        grid-column: 1 / -1;
    }

    .readonly-resubmission-form {
        margin: 0;
    }

    .readonly-resubmission-box {
        display: block;
    }

    .readonly-resubmission-summary {
        width: 100%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 11px 12px;
        border: 1px solid rgba(202, 138, 4, 0.34);
        border-radius: 12px;
        background: #fffbeb;
        color: #92400e;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        list-style: none;
    }

    .readonly-resubmission-summary::-webkit-details-marker {
        display: none;
    }

    .readonly-resubmission-summary svg {
        width: 16px;
        height: 16px;
    }

    .readonly-resubmission-panel {
        margin-top: 12px;
        display: grid;
        gap: 10px;
    }

    .readonly-resubmission-help {
        margin: 0;
        color: #64748b;
        font-size: 12px;
        line-height: 1.45;
    }

    .readonly-resubmission-options {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
    }

    .readonly-resubmission-option {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
        color: #334155;
        font-size: 12px;
        font-weight: 800;
    }

    .readonly-resubmission-submit {
        justify-self: start;
        border: 0;
        border-radius: 999px;
        background: #70131B;
        color: #facc15;
        padding: 10px 16px;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        transition: transform 0.18s ease, background 0.18s ease, color 0.18s ease;
    }

    .readonly-resubmission-submit:hover {
        transform: translateY(-1px);
        background: #facc15;
        color: #70131B;
    }

    .readonly-doc-preview-field {
        grid-column: 1 / -1;
    }

    .readonly-doc-preview-shell {
        margin-top: 8px;
    }

    .readonly-doc-preview-list {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 10px;
    }

    .readonly-doc-preview-btn {
        width: 100%;
        min-height: 174px;
        display: grid;
        grid-template-rows: 108px auto auto;
        gap: 7px;
        padding: 10px;
        border: 1px solid rgba(112, 19, 27, 0.14);
        border-radius: 12px;
        background: #fffafa;
        color: #334155;
        font-size: 12px;
        font-weight: 900;
        text-align: left;
        cursor: pointer;
        text-decoration: none;
        transition: border-color 0.18s ease, background 0.18s ease, color 0.18s ease, transform 0.18s ease;
    }

    .readonly-doc-preview-btn:hover {
        transform: translateY(-1px);
        border-color: rgba(112, 19, 27, 0.36);
        background: #fff7ed;
        color: #70131B;
    }

    .readonly-doc-preview-thumb {
        width: 100%;
        height: 108px;
        display: grid;
        place-items: center;
        border-radius: 9px;
        overflow: hidden;
        background:
            radial-gradient(circle at 50% 42%, rgba(112, 19, 27, .08), transparent 44%),
            #fff1f2;
    }

    .readonly-doc-preview-thumb.is-document-placeholder {
        position: relative;
        isolation: isolate;
        border: 1px solid #f3d0d0;
        background: linear-gradient(180deg, #fffafa, #ffffff);
    }

    .readonly-doc-preview-thumb.is-document-placeholder::before {
        content: '';
        position: absolute;
        inset: 5px;
        background: url('{{ asset('images/pup_logo.png') }}') center / contain no-repeat;
        opacity: .09;
        z-index: -1;
        pointer-events: none;
    }

    .readonly-doc-preview-placeholder-title {
        position: relative;
        z-index: 1;
        max-width: 95%;
        color: #475569;
        font-size: 10px;
        font-weight: 900;
        line-height: 1.15;
        text-align: center;
        text-transform: uppercase;
        overflow-wrap: anywhere;
    }

    .readonly-doc-preview-thumb img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .readonly-doc-preview-thumb svg {
        width: 34px;
        height: 34px;
        color: #8A1020;
    }

    .readonly-doc-preview-btn span,
    .readonly-doc-preview-btn small {
        display: block;
    }

    .readonly-doc-preview-btn span {
        color: #70131B;
        line-height: 1.25;
    }

    .readonly-doc-preview-btn small {
        color: #475569;
        font-size: 11px;
        font-weight: 800;
    }

    .readonly-doc-preview-empty {
        min-height: 52px;
        display: grid;
        place-items: center;
        padding: 16px;
        border: 1px dashed #cbd5e1;
        border-radius: 10px;
        color: #64748b;
        font-size: 12px;
        font-weight: 800;
        text-align: center;
    }

    .resubmission-progress-overlay {
        position: fixed;
        z-index: 1300;
        inset: 0;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 20px;
        background: rgba(15, 23, 42, 0.58);
        backdrop-filter: blur(5px);
    }

    .resubmission-progress-overlay.is-open {
        display: flex;
    }

    .resubmission-progress-card {
        width: min(360px, calc(100vw - 32px));
        padding: 24px 20px;
        border: 1px solid rgba(250, 204, 21, 0.38);
        border-radius: 18px;
        background: #ffffff;
        text-align: center;
        box-shadow: 0 24px 54px rgba(15, 23, 42, 0.3);
        animation: resubmissionPop 0.34s cubic-bezier(.2, .9, .25, 1.2);
    }

    .resubmission-progress-mark {
        width: 68px;
        height: 68px;
        margin: 0 auto 12px;
        border-radius: 999px;
        display: grid;
        place-items: center;
        background: #70131B;
        color: #facc15;
        position: relative;
    }

    .resubmission-progress-mark::before {
        content: "";
        position: absolute;
        inset: 8px;
        border-radius: inherit;
        border: 3px solid rgba(250, 204, 21, 0.28);
        border-top-color: #facc15;
        animation: resubmissionSpin 0.82s linear infinite;
    }

    .resubmission-progress-mark svg {
        width: 28px;
        height: 28px;
        position: relative;
        z-index: 1;
    }

    .resubmission-progress-card strong {
        display: block;
        color: #70131B;
        font-size: 18px;
        font-weight: 900;
    }

    .resubmission-progress-card span {
        display: block;
        margin-top: 6px;
        color: #64748b;
        font-size: 12px;
        font-weight: 700;
        line-height: 1.45;
    }

    @keyframes resubmissionPop {
        from { opacity: 0; transform: scale(.82) translateY(12px); }
        to { opacity: 1; transform: scale(1) translateY(0); }
    }

    @keyframes resubmissionSpin {
        to { transform: rotate(360deg); }
    }

    @media (max-width: 760px) {
        .readonly-doc-preview-list {
            grid-template-columns: 1fr;
        }

        .readonly-resubmission-options {
            grid-template-columns: 1fr;
        }

    }

    .verify-approval-btn {
        border-radius: 999px;
        padding: 9px 16px;
        font-size: 12px;
        font-weight: 800;
        border: 1px solid transparent;
        cursor: pointer;
        position: relative;
        overflow: hidden;
        transition: transform 0.18s ease, box-shadow 0.18s ease, background 0.18s ease, border-color 0.18s ease;
    }

    .verify-approval-btn::before {
        content: '';
        position: absolute;
        inset: 0;
        width: 42%;
        transform: translateX(-140%) skewX(-18deg);
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.45), transparent);
        transition: transform 0.42s ease;
    }

    .verify-approval-btn:hover::before {
        transform: translateX(260%) skewX(-18deg);
    }

    .verify-approval-btn:hover {
        transform: translateY(-1px);
    }

    .verify-approval-btn-cancel {
        background: linear-gradient(135deg, #f8fafc, #e2e8f0);
        color: #334155;
        border-color: #cbd5e1;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.70);
    }

    .verify-approval-btn-cancel:hover {
        border-color: #94a3b8;
        box-shadow: 0 12px 22px rgba(15, 23, 42, 0.12);
    }

    .verify-approval-btn-approve {
        background: #70131B;
        color: #ffffff;
        border-color: #8f2230;
    }

    .verify-approval-btn-approve:disabled {
        background: #cbd5e1;
        color: #64748b;
        border-color: #cbd5e1;
        cursor: not-allowed;
    }

    .verify-approval-btn-resubmit {
        background: linear-gradient(135deg, #70131B 0%, #9f1d24 100%);
        color: #ffffff;
        border-color: rgba(250, 204, 21, 0.40);
        box-shadow:
            0 14px 26px rgba(112, 19, 27, 0.28),
            inset 0 1px 0 rgba(255, 255, 255, 0.16);
    }

    .verify-approval-btn-resubmit:hover {
        background: linear-gradient(135deg, #facc15 0%, #f59e0b 100%);
        color: #111827;
        border-color: #fde047;
        box-shadow:
            0 18px 30px rgba(245, 158, 11, 0.34),
            inset 0 1px 0 rgba(255, 255, 255, 0.55);
    }

    .verify-resubmission-panel {
        display: none;
        gap: 12px;
        padding: 14px;
        border: 1px solid #fecaca;
        border-radius: 14px;
        background: #fff7f7;
    }

    .verify-resubmission-panel.is-open {
        display: grid;
    }

    .verify-resubmission-help-note {
        margin: 0 0 8px;
        color: #64748b;
        font-size: 11px;
        font-weight: 700;
        line-height: 1.45;
    }

    .verify-resubmission-title {
        margin: 0;
        color: #7f1d2d;
        font-size: 12px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .05em;
    }

    .verify-resubmission-options {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .verify-resubmission-option {
        display: flex;
        align-items: center;
        gap: 9px;
        min-height: 42px;
        padding: 9px 11px;
        border: 1px solid #f3d7dd;
        border-radius: 12px;
        background: #ffffff;
        color: #111827;
        font-size: 12px;
        font-weight: 800;
    }

    html[data-theme="dark"] .verify-approval-modal-card {
        background: #0f172a;
        border-color: #334155;
    }

    html[data-theme="dark"] .verify-approval-modal-head {
        background: linear-gradient(135deg, #8f1d24 0%, #b91c1c 100%);
        border-color: rgba(255, 255, 255, 0.16);
    }

    html[data-theme="dark"] .verify-approval-body,
    html[data-theme="dark"] .verify-approval-body * {
        color: #e5e7eb !important;
    }

    html[data-theme="dark"] .verify-approval-modal-title,
    html[data-theme="dark"] .verify-approval-meta-v,
    html[data-theme="dark"] .verify-approval-doc-title {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .verify-approval-modal-copy,
    html[data-theme="dark"] .verify-approval-meta-k,
    html[data-theme="dark"] .verify-approval-doc-missing {
        color: #cbd5e1 !important;
    }

    html[data-theme="dark"] .verify-approval-modal-head .verify-approval-modal-title,
    html[data-theme="dark"] .verify-approval-modal-head .verify-approval-modal-copy {
        color: #ffffff !important;
    }

    html[data-theme="dark"] .verify-approval-modal-close {
        background: #1e293b;
        border-color: #475569;
        color: #f8fafc;
    }

    html[data-theme="dark"] .verify-approval-meta {
        background: #111827;
        border-color: #334155;
    }

    html[data-theme="dark"] .verify-approval-doc-wrap {
        background: #0f172a;
        border-color: #334155;
    }

    html[data-theme="dark"] .verify-condition-wrap {
        background: #0f172a;
        border-color: #334155;
    }

    html[data-theme="dark"] .verify-condition-item {
        background: #111827;
        border-color: rgba(250, 204, 21, 0.18);
    }

    html[data-theme="dark"] .verify-condition-item span {
        color: #cbd5e1 !important;
    }

    html[data-theme="dark"] .verify-condition-item strong {
        color: #ffffff !important;
    }

    html[data-theme="dark"] .verification-doc-card {
        background: linear-gradient(180deg, #111827 0%, #1f2937 100%);
        border-color: rgba(250, 204, 21, 0.18);
    }

    html[data-theme="dark"] .verification-doc-card strong,
    html[data-theme="dark"] .verification-doc-card svg {
        color: #facc15 !important;
    }

    html[data-theme="dark"] .verification-doc-card span {
        color: #cbd5e1 !important;
    }

    html[data-theme="dark"] .verify-approval-doc-frame {
        border-color: #334155;
        background: #111827;
    }

    html[data-theme="dark"] .verify-approval-doc-missing {
        border-color: #475569;
        background: #111827;
    }

    html[data-theme="dark"] .verify-approval-btn-cancel {
        background: #1e293b;
        border-color: #475569;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .verify-approval-btn-approve {
        background: #70131B;
        border-color: #8f2230;
        color: #ffffff !important;
    }

    html[data-theme="dark"] .verify-approval-btn-approve:disabled {
        background: #334155;
        border-color: #475569;
        color: #cbd5e1 !important;
    }

    @media (max-width: 980px) {
        .health-records-toolbar {
            flex-direction: column;
            align-items: stretch;
            border-radius: 24px;
        }

        .verification-doc-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .health-records-toolbar-actions,
        .health-filter-shell {
            justify-content: flex-start;
            margin-left: 0;
            align-items: stretch;
        }

        .health-records-toolbar-actions {
            width: 100%;
        }

        .health-medical-launch-btn {
            width: 100%;
            justify-content: center;
        }

        .health-records-search-shell {
            width: 100%;
        }

        .health-records-search-wrap,
        .health-records-search-shell.is-open .health-records-search-wrap {
            width: 100%;
            flex: 1 1 100%;
        }

        .health-records-search-shell:not(.is-open) .health-records-search-wrap {
            width: 0;
            flex-basis: 0;
        }

        .health-records-search {
            width: 100%;
        }

        .verify-approval-student {
            grid-template-columns: 1fr;
        }
        .health-filter-form {
            grid-template-columns: 1fr;
        }
        .health-filter-actions {
            justify-content: stretch;
        }
        .health-filter-actions .health-filter-btn {
            flex: 1 1 0;
        }
        .verification-doc-grid {
            grid-template-columns: 1fr;
        }

        .summary-container {
            grid-template-columns: 1fr;
        }

    }

    .hr-modal-backdrop {
        display: none;
        position: fixed;
        inset: 0;
        z-index: 1300;
        align-items: center;
        justify-content: center;
        padding: clamp(12px, 2vw, 28px);
        background: rgba(15, 23, 42, 0.52);
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
    }
    .hr-modal-backdrop.show { display: flex; }
    .hr-modal-shell {
        width: min(520px, 100%);
        max-height: calc(100dvh - clamp(24px, 4vw, 56px));
        border-radius: 24px;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        background: rgba(255,255,255,0.96);
        border-left: 1px solid rgba(112,19,27,0.12);
        border-right: 1px solid rgba(112,19,27,0.12);
        border-top: 4px solid #facc15;
        border-bottom: 4px solid #70131B;
        box-shadow: 0 26px 60px rgba(15,23,42,0.22);
    }
    .hr-modal-shell.hr-ma-shell { width: min(880px, 100%); }
    .hr-modal-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: clamp(12px,1.4vw,18px) clamp(14px,1.6vw,22px);
        background: linear-gradient(135deg, #70131B, #8f2230);
        border-bottom: 1px solid rgba(255,255,255,0.12);
        flex: 0 0 auto;
    }
    .hr-modal-head-main { display:flex; align-items:center; gap:14px; min-width:0; flex:1 1 auto; }
    .hr-modal-head-badge {
        width:44px; height:44px; flex:0 0 44px; border-radius:14px;
        display:inline-flex; align-items:center; justify-content:center;
        background:rgba(255,255,255,0.16); border:1px solid rgba(255,255,255,0.24);
        color:#ffffff; font-size:12px; font-weight:900; letter-spacing:.06em;
    }
    .hr-modal-head h3 { margin:0; color:#ffffff !important; font-size:clamp(15px,1.4vw,18px); font-weight:900; }
    .hr-modal-head p  { margin:3px 0 0; color:rgba(255,255,255,0.82) !important; font-size:12px; line-height:1.5; }
    .hr-modal-close {
        width:38px; height:38px; flex:0 0 38px; border-radius:999px;
        border:1px solid rgba(255,255,255,0.22); background:rgba(255,255,255,0.12);
        color:#ffffff; display:inline-flex; align-items:center; justify-content:center;
        cursor:pointer; transition:background .18s ease, transform .18s ease;
    }
    .hr-modal-close:hover { background:rgba(255,255,255,0.26); transform:translateY(-1px); }
    .hr-modal-close svg { width:16px; height:16px; stroke-width:2.2; }
    .hr-modal-body {
        flex:1 1 auto; overflow-y:auto; padding:24px;
        min-height:0; scrollbar-width:none; -ms-overflow-style:none;
    }
    .hr-modal-body::-webkit-scrollbar { display:none; }
    /* Default pane */
    .hr-ref-default {
        display:flex; flex-direction:column;
        align-items:center; text-align:center; gap:16px; padding:8px 0;
    }
    .hr-ref-default h4 { margin:0; font-size:20px; font-weight:900; color:#111827; }
    .hr-ref-default p  { margin:0; font-size:13px; color:#64748b; line-height:1.55; max-width:360px; }
    /* Entry pane */
    .hr-ref-entry {
        display: none;
        position: relative;
        gap: 12px;
    }
    .hr-ref-entry.is-visible { display: grid; }
    .hr-ref-tip {
        position: relative;
        max-width: 100%;
        padding:10px 12px;
        border-radius:14px; background:#fff7ed;
        border:1px solid #fed7aa; color:#9a3412;
        font-size:12px; line-height:1.5;
        box-shadow:0 8px 18px rgba(180,83,9,0.10);
    }
    .hr-ref-tip strong { display:block; margin-bottom:3px; font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.06em; }
    .hr-ref-tip::before,
    .hr-ref-tip::after {
        display: none;
    }
    .hr-ref-label { font-size:11px; font-weight:900; text-transform:uppercase; letter-spacing:.06em; color:#475569; margin-bottom:6px; display:block; }
    .hr-ref-input {
        width:100%; min-height:52px; padding:14px 16px;
        border:1px solid rgba(112,19,27,0.18); border-radius:14px;
        background:linear-gradient(180deg,#ffffff,#fff8f6); color:#111827;
        font-size:14px; font-weight:700; outline:none;
        box-shadow:0 8px 18px rgba(15,23,42,0.06), inset 0 1px 0 rgba(255,255,255,0.9);
        transition:border-color .18s ease, box-shadow .18s ease;
        margin-bottom:10px;
    }
    .hr-ref-input:focus { border-color:#70131B; box-shadow:0 0 0 3px rgba(112,19,27,0.08), 0 8px 18px rgba(15,23,42,0.08); }
    .hr-ref-status { margin:8px 0; padding:10px 12px; border-radius:10px; font-size:12px; font-weight:700; display:none; }
    .hr-ref-status.info    { display:block; background:#eff6ff; border:1px solid #bfdbfe; color:#1d4ed8; }
    .hr-ref-status.success { display:block; background:#ecfdf5; border:1px solid #a7f3d0; color:#047857; }
    .hr-ref-status.error   { display:block; background:#fff1f2; border:1px solid #fecdd3; color:#be123c; }
    .hr-ref-actions { display:flex; gap:10px; margin-top:12px; }
    .hr-btn {
        flex:1; min-height:46px; border-radius:999px; padding:0 18px;
        font-size:13px; font-weight:900; cursor:pointer;
        border:1px solid transparent; display:inline-flex;
        align-items:center; justify-content:center; gap:8px;
        transition:transform .18s ease, background .18s ease, color .18s ease, box-shadow .18s ease;
    }
    .hr-btn:hover { transform:translateY(-1px); }
    .hr-btn-cancel { background:#f1f5f9; color:#334155; border-color:#cbd5e1; }
    .hr-btn-cancel:hover { background:#e2e8f0; }
    .hr-btn-primary {
        background:linear-gradient(135deg,#70131B,#8f2230);
        color:#ffffff; border-color:#8f2230;
        box-shadow:0 10px 22px rgba(112,19,27,0.22);
    }
    .hr-btn-primary:hover { background:#facc15; color:#111827; border-color:#facc15; }
    .hr-btn-toggle {
        background:#ffffff; color:#70131B; border-color:rgba(112,19,27,0.18);
        box-shadow:0 6px 14px rgba(15,23,42,0.06);
    }
    .hr-btn-toggle:hover { border-color:rgba(112,19,27,0.32); }
    /* MA form inside modal */
    .hr-ma-section {
        margin-bottom:14px; padding:16px 18px; border-radius:16px;
        border:1px solid rgba(112,19,27,0.12);
        background:linear-gradient(180deg,#ffffff,#f8fafc);
        box-shadow:inset 0 1px 0 rgba(255,255,255,0.9), 0 8px 20px rgba(15,23,42,0.05);
    }
    .hr-ma-section-title {
        margin:0 0 14px; font-size:12px; font-weight:900;
        text-transform:uppercase; letter-spacing:.08em; color:#70131B;
        display:flex; align-items:center; gap:8px;
    }
    .hr-ma-section-num {
        width:26px; height:26px; border-radius:999px;
        background:#fff1f2; border:1px solid #fecdd3;
        display:inline-flex; align-items:center; justify-content:center;
        font-size:11px; font-weight:900; color:#70131B; flex:0 0 auto;
    }
    .hr-ma-grid   { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; }
    .hr-ma-grid-3 { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; }
    .hr-ma-grid-4 { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; }
    .hr-ma-grid-1 { display:grid; grid-template-columns:1fr; gap:12px; }
    .hr-ma-field  { display:flex; flex-direction:column; gap:5px; }
    .hr-ma-label  { font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.06em; color:#64748b; }
    .hr-ma-control {
        width:100%; min-height:44px; padding:10px 14px;
        border:1px solid rgba(112,19,27,0.15); border-radius:12px;
        background:linear-gradient(180deg,#ffffff,#fff8f6); color:#111827;
        font-size:13px; font-weight:700; outline:none;
        box-shadow:inset 0 1px 0 rgba(255,255,255,0.92), 0 2px 4px rgba(112,19,27,0.04), 0 8px 16px rgba(112,19,27,0.07);
        transition:border-color .18s ease, box-shadow .2s ease, transform .18s ease;
    }
    .hr-ma-control:focus { border-color:#70131B; transform:translateY(-1px); box-shadow:inset 0 1px 0 rgba(255,255,255,0.92), 0 0 0 3px rgba(112,19,27,0.08), 0 10px 24px rgba(112,19,27,0.12); }
    .hr-ma-control[readonly] { background:#f8fafc; color:#64748b; border-color:#e2e8f0; }
    textarea.hr-ma-control { min-height:96px; resize:vertical; line-height:1.55; }
    .hr-ma-radio-group { display:flex; gap:8px; flex-wrap:wrap; }
    .hr-ma-radio {
        display:inline-flex; align-items:center; gap:6px; min-height:40px;
        padding:0 14px; border-radius:999px; background:#f8fafc;
        border:1px solid #e2e8f0; color:#334155; font-size:12px; font-weight:900; cursor:pointer;
    }
    .hr-ma-radio input { accent-color:#70131B; }
    .hr-ma-required { display:inline-flex; align-items:center; padding:2px 7px; border-radius:999px; background:#fff1f2; border:1px solid #fecdd3; color:#be123c; font-size:9px; font-weight:900; text-transform:uppercase; letter-spacing:.06em; margin-left:5px; }
    .hr-ma-actions { display:flex; justify-content:flex-end; gap:10px; padding:14px 0 4px; border-top:1px solid rgba(112,19,27,0.10); margin-top:6px; }
    @media (max-width:640px) {
        .hr-ma-grid, .hr-ma-grid-3, .hr-ma-grid-4 { grid-template-columns:1fr; }
    }
    html[data-theme="dark"] .hr-modal-shell { background:rgba(15,23,42,0.98); border-top-color:#facc15; border-bottom-color:#facc15; }
    html[data-theme="dark"] .hr-modal-head { background:#4d0d17; }
    html[data-theme="dark"] .hr-ma-section { background:linear-gradient(180deg,rgba(17,24,39,0.96),rgba(15,23,42,0.94)); border-color:rgba(250,204,21,0.14); }
    html[data-theme="dark"] .hr-ma-control { background:rgba(17,24,39,0.88); color:#f8fafc; border-color:rgba(148,163,184,0.22); }
    html[data-theme="dark"] .hr-ma-label { color:#94a3b8; }
    html[data-theme="dark"] .hr-ref-input { background:rgba(30,41,59,0.9); color:#f1f5f9; border-color:rgba(148,163,184,0.24); }
    html[data-theme="dark"] .hr-ref-default h4, html[data-theme="dark"] .hr-ref-default p { color:#f1f5f9; }
    html[data-theme="dark"] .hr-ma-radio { background:rgba(17,24,39,0.86); color:#f8fafc; border-color:rgba(148,163,184,0.18); }

    .health-table-tools .health-records-search-wrap,
    .health-records-overview .health-records-search-wrap {
        border: 0 !important;
        border-bottom: 3px solid #8f2230 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }

    .health-table-tools .health-records-search-wrap::before,
    .health-records-overview .health-records-search-wrap::before {
        content: "";
        width: 18px;
        height: 18px;
        margin: 0 12px 0 2px;
        flex: 0 0 auto;
        background: #9f1239;
        -webkit-mask: url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z' stroke='black' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E") center / contain no-repeat;
        mask: url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z' stroke='black' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E") center / contain no-repeat;
    }

    .health-table-tools .health-records-search,
    .health-records-overview .health-records-search {
        min-height: 42px !important;
        height: 42px !important;
        padding: 8px 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        color: #0f172a !important;
    }

    .health-table-tools .health-records-search::placeholder,
    .health-records-overview .health-records-search::placeholder {
        color: #94a3b8 !important;
        font-weight: 800;
    }

    html[data-theme="dark"] .health-table-tools .health-records-search-wrap,
    html[data-theme="dark"] .health-records-overview .health-records-search-wrap {
        border-bottom-color: #facc15 !important;
        background: transparent !important;
    }

    html[data-theme="dark"] .health-table-tools .health-records-search-wrap::before,
    html[data-theme="dark"] .health-records-overview .health-records-search-wrap::before {
        background: #facc15;
    }

    html[data-theme="dark"] .health-table-tools .health-records-search,
    html[data-theme="dark"] .health-records-overview .health-records-search {
        color: #ffffff !important;
        background: transparent !important;
    }

    html[data-theme="dark"] .health-table-tools .health-records-search::placeholder,
    html[data-theme="dark"] .health-records-overview .health-records-search::placeholder {
        color: #cbd5e1 !important;
    }

    html[data-theme="dark"] .health-records-search-submit {
        background: #7f1d2d !important;
        border-color: #7f1d2d !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] .health-records-search-submit:hover,
    html[data-theme="dark"] .health-records-search-submit:focus-visible {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #7f1d2d !important;
    }

    .health-records-overview .health-records-search-shell,
    .health-records-overview .health-records-search-shell.is-open,
    .health-records-overview .health-records-search-wrap,
    .health-records-overview .health-records-search-shell.is-open .health-records-search-wrap {
        width: 100% !important;
        flex: 1 1 auto !important;
        opacity: 1 !important;
        pointer-events: auto !important;
    }
    .health-records-overview .health-records-search {
        width: 100% !important;
    }

    .health-summary-modern-card.is-approved:hover,
    .health-summary-modern-card.is-condition:hover {
        transform: translateY(-4px) scale(1.015);
        box-shadow: 0 20px 36px rgba(112, 19, 27, .16);
        border-color: rgba(112, 19, 27, .24);
        background: #fffaf0;
    }
    .health-summary-modern-card.is-approved:hover::before,
    .health-summary-modern-card.is-condition:hover::before {
        opacity: 1;
        transform: translateX(510%) skewX(-18deg);
    }
    html[data-theme="dark"] .health-summary-modern-card.is-approved:hover,
    html[data-theme="dark"] .health-summary-modern-card.is-condition:hover {
        background: rgba(112, 19, 27, .92);
        border-color: rgba(250, 204, 21, .52);
        box-shadow: 0 20px 36px rgba(0, 0, 0, .32);
    }

    .premium-select-option:hover,
    .premium-select-option:focus-visible {
        background: #7f0010 !important;
        color: #ffffff !important;
        border-color: #7f0010 !important;
        outline: none;
    }
    .premium-select-option.is-selected {
        background: #7f0010 !important;
        color: #facc15 !important;
        border-color: #7f0010 !important;
    }
    .premium-select-option.is-selected:hover,
    .premium-select-option.is-selected:focus-visible {
        color: #ffffff !important;
    }
    html[data-theme="dark"] .premium-select-option:hover,
    html[data-theme="dark"] .premium-select-option:focus-visible {
        background: #7f0010 !important;
        color: #ffffff !important;
        border-color: #7f0010 !important;
    }
    html[data-theme="dark"] .premium-select-option.is-selected {
        background: #7f0010 !important;
        color: #facc15 !important;
        border-color: #facc15 !important;
    }
    html[data-theme="dark"] .premium-select-option.is-selected:hover,
    html[data-theme="dark"] .premium-select-option.is-selected:focus-visible {
        color: #ffffff !important;
    }

    .health-table-tools .health-records-search-submit,
    .health-table-tools .health-records-search-submit *,
    button#healthRecordsOverviewFilterBtn.health-records-search-submit {
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
        fill: #ffffff !important;
        stroke: #ffffff !important;
    }
    .health-table-tools .health-records-search-submit:hover,
    .health-table-tools .health-records-search-submit:focus-visible,
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:hover,
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:focus-visible {
        color: #7f1d2d !important;
        -webkit-text-fill-color: #7f1d2d !important;
    }
    .health-summary-card {
        margin-top: 16px !important;
    }
    .health-summary-modern-container .health-summary-modern-card {
        min-height: 98px !important;
        padding-top: 13px !important;
        padding-bottom: 13px !important;
    }

    html[data-theme="dark"] .readonly-record-card,
    html[data-theme="dark"] .pending-approval-card,
    html[data-theme="dark"] .pending-approval-empty {
        background: #111827 !important;
        border-color: rgba(250, 204, 21, .18) !important;
        color: #f8fafc !important;
        box-shadow: none !important;
    }
    html[data-theme="dark"] .readonly-record-card:hover,
    html[data-theme="dark"] .pending-approval-card:hover {
        background: #1e293b !important;
        border-color: rgba(250, 204, 21, .34) !important;
    }
    html[data-theme="dark"] .readonly-record-head {
        border-bottom-color: rgba(250, 204, 21, .14) !important;
    }
    html[data-theme="dark"] .readonly-reference-value,
    html[data-theme="dark"] .readonly-reference-value span,
    html[data-theme="dark"] .readonly-record-pill strong,
    html[data-theme="dark"] .readonly-field strong {
        color: #f8fafc !important;
        -webkit-text-fill-color: #f8fafc !important;
    }
    html[data-theme="dark"] .readonly-record-pill span,
    html[data-theme="dark"] .readonly-field span,
    html[data-theme="dark"] .readonly-doc-preview-btn small,
    html[data-theme="dark"] .readonly-doc-preview-btn span {
        color: #cbd5e1 !important;
        -webkit-text-fill-color: #cbd5e1 !important;
    }
    html[data-theme="dark"] .readonly-record-pill,
    html[data-theme="dark"] .readonly-field,
    html[data-theme="dark"] .readonly-doc-preview-btn,
    html[data-theme="dark"] .readonly-doc-preview-empty,
    html[data-theme="dark"] .readonly-doc-preview-thumb {
        background: #0f172a !important;
        border-color: rgba(250, 204, 21, .16) !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] .readonly-doc-preview-thumb.is-document-placeholder {
        background: linear-gradient(180deg, #fffafa, #ffffff) !important;
        border-color: #f3d0d0 !important;
    }
    html[data-theme="dark"] .readonly-doc-preview-placeholder-title {
        color: #475569 !important;
        -webkit-text-fill-color: #475569 !important;
    }
    html[data-theme="dark"] .readonly-record-pill.condition-pill,
    html[data-theme="dark"] .readonly-record-pill.condition-pill.has-condition {
        background: rgba(127, 29, 45, .34) !important;
        border-color: rgba(248, 113, 113, .34) !important;
        box-shadow: none !important;
    }
    html[data-theme="dark"] .readonly-record-pill.condition-pill span,
    html[data-theme="dark"] .readonly-record-pill.condition-pill strong,
    html[data-theme="dark"] .readonly-record-pill.condition-pill.has-condition span,
    html[data-theme="dark"] .readonly-record-pill.condition-pill.has-condition strong {
        color: #fecaca !important;
        -webkit-text-fill-color: #fecaca !important;
    }
    html[data-theme="dark"] .readonly-copy-btn {
        background: #1e293b !important;
        border-color: rgba(250, 204, 21, .34) !important;
        color: #facc15 !important;
    }
    html[data-theme="dark"] .readonly-copy-btn:hover {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #70131B !important;
    }
    html[data-theme="dark"] .readonly-copy-btn.is-copied,
    html[data-theme="dark"] .readonly-copy-btn.is-copied:hover {
        background: #fef3c7 !important;
        border-color: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 4px 12px rgba(250, 204, 21, 0.22) !important;
    }
    html[data-theme="dark"] .readonly-copy-btn::after {
        border-color: rgba(250, 204, 21, .28);
        background: #020617;
        color: #facc15;
        box-shadow: 0 12px 24px rgba(0, 0, 0, .26);
    }
    html[data-theme="dark"] .readonly-copy-btn::before {
        border-color: rgba(250, 204, 21, .28);
        background: #020617;
    }
    html[data-theme="dark"] .readonly-modal-pagination {
        background: #111827 !important;
        border-color: rgba(250, 204, 21, .18) !important;
        box-shadow: none !important;
    }
    html[data-theme="dark"] .readonly-pagination-summary {
        color: #f8fafc !important;
    }
    html[data-theme="dark"] .readonly-pagination-btn,
    html[data-theme="dark"] .readonly-pagination-per-page-select,
    html[data-theme="dark"] .premium-select-button,
    html[data-theme="dark"] .premium-select-menu,
    html[data-theme="dark"] .premium-select-option {
        background-color: #0f172a !important;
        border-color: rgba(250, 204, 21, .18) !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] .readonly-pagination-btn.is-active,
    html[data-theme="dark"] .readonly-pagination-btn.is-active:hover:not(:disabled) {
        background: #7f0010 !important;
        border-color: #facc15 !important;
        color: #ffffff !important;
    }
    html[data-theme="dark"] .readonly-pagination-btn:hover:not(:disabled) {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #70131B !important;
    }
    html[data-theme="dark"] .verify-approval-body {
        background: #0f172a !important;
    }
    html[data-theme="dark"] .verify-approval-student,
    html[data-theme="dark"] .verify-approval-doc-wrap,
    html[data-theme="dark"] .verify-condition-wrap,
    html[data-theme="dark"] .verify-approval-review-form,
    html[data-theme="dark"] .verify-resubmission-panel {
        background: #111827 !important;
        border-color: rgba(250, 204, 21, .16) !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] .verify-approval-meta,
    html[data-theme="dark"] .verify-condition-item,
    html[data-theme="dark"] .verification-doc-card,
    html[data-theme="dark"] .verify-resubmission-option,
    html[data-theme="dark"] .verify-check-row,
    html[data-theme="dark"] .verify-select-field select,
    html[data-theme="dark"] .verify-text-field input,
    html[data-theme="dark"] .verify-textarea-field textarea {
        background: #0f172a !important;
        border-color: rgba(250, 204, 21, .16) !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] .verify-resubmission-help-note,
    html[data-theme="dark"] .verify-resubmission-title,
    html[data-theme="dark"] .verify-select-field,
    html[data-theme="dark"] .verify-text-field,
    html[data-theme="dark"] .verify-textarea-field,
    html[data-theme="dark"] .verify-check-row {
        color: #f8fafc !important;
    }
    html[data-theme="dark"] .verify-resubmission-option span,
    html[data-theme="dark"] .verify-check-row span,
    html[data-theme="dark"] .verify-approval-meta-k {
        color: #cbd5e1 !important;
    }
    html[data-theme="dark"] .verify-resubmission-option input,
    html[data-theme="dark"] .verify-check-row input {
        accent-color: #facc15;
    }

    /* Final Health Records dark-mode surface pass */
    html[data-theme="dark"] .health-table-tools .health-records-search-wrap,
    html[data-theme="dark"] .health-records-overview .health-records-search-wrap,
    html[data-theme="dark"] .health-records-overview .health-records-search-shell.is-open .health-records-search-wrap {
        border: 1px solid rgba(250, 204, 21, 0.18) !important;
        border-bottom: 1px solid rgba(250, 204, 21, 0.18) !important;
        border-radius: 14px !important;
        background: #111827 !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.26), 0 4px 12px rgba(0, 0, 0, 0.18) !important;
    }

    html[data-theme="dark"] .health-table-tools .health-records-search,
    html[data-theme="dark"] .health-records-overview .health-records-search {
        background: transparent !important;
        border: 0 !important;
        box-shadow: none !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] .health-records-search-submit,
    html[data-theme="dark"] .health-records-search-toggle,
    html[data-theme="dark"] .health-filter-toggle,
    html[data-theme="dark"] .health-filter-btn,
    html[data-theme="dark"] .btn-view {
        border: 1px solid rgba(250, 204, 21, 0.18) !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.34), 0 4px 12px rgba(0, 0, 0, 0.22) !important;
    }

    html[data-theme="dark"] .health-filter-toggle,
    html[data-theme="dark"] .health-records-search-toggle,
    html[data-theme="dark"] .btn-view {
        background: #111827 !important;
        background-image: none !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] .health-records-search-submit:hover,
    html[data-theme="dark"] .health-records-search-submit:focus-visible,
    html[data-theme="dark"] .health-records-search-toggle:hover,
    html[data-theme="dark"] .health-records-search-toggle:focus,
    html[data-theme="dark"] .health-filter-toggle:hover,
    html[data-theme="dark"] .health-filter-toggle:focus,
    html[data-theme="dark"] .health-filter-toggle.is-open,
    html[data-theme="dark"] .btn-view:hover,
    html[data-theme="dark"] .btn-view:focus {
        background: #facc15 !important;
        background-image: none !important;
        border-color: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, 0.12), 0 20px 30px rgba(139, 0, 0, 0.22) !important;
    }

    html[data-theme="dark"] .health-summary-modern-card.is-approved:hover,
    html[data-theme="dark"] .health-summary-modern-card.is-condition:hover {
        transform: none !important;
        background: rgba(17, 24, 39, .94) !important;
        border-color: rgba(250, 204, 21, 0.18) !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.26), 0 4px 12px rgba(0, 0, 0, 0.18) !important;
    }

    html[data-theme="dark"] .health-summary-modern-card.is-approved:hover::before,
    html[data-theme="dark"] .health-summary-modern-card.is-condition:hover::before {
        opacity: 0 !important;
        transform: translateX(0) skewX(-18deg) !important;
    }

    /* Final light-mode surface pass */
    html:not([data-theme="dark"]) .health-summary-modern-card,
    html:not([data-theme="dark"]) .health-summary-modern-card.is-approved,
    html:not([data-theme="dark"]) .health-summary-modern-card.is-condition,
    html:not([data-theme="dark"]) .health-summary-modern-card.is-pending,
    html:not([data-theme="dark"]) .health-summary-modern-card.is-compliance {
        border: 1px solid rgba(250, 204, 21, 0.22) !important;
        box-shadow: 0 14px 28px rgba(112, 19, 27, 0.12), 0 4px 12px rgba(15, 23, 42, 0.06) !important;
    }

    html:not([data-theme="dark"]) .health-table-tools .health-records-search-wrap,
    html:not([data-theme="dark"]) .health-records-overview .health-records-search-wrap,
    html:not([data-theme="dark"]) .health-records-overview .health-records-search-shell.is-open .health-records-search-wrap,
    html:not([data-theme="dark"]) .readonly-modal-pagination {
        border: 1px solid rgba(250, 204, 21, 0.22) !important;
        box-shadow: 0 12px 24px rgba(112, 19, 27, 0.10), 0 3px 10px rgba(15, 23, 42, 0.05) !important;
    }

    html:not([data-theme="dark"]) .health-records-search-submit,
    html:not([data-theme="dark"]) .health-records-search-toggle,
    html:not([data-theme="dark"]) .health-filter-toggle,
    html:not([data-theme="dark"]) .health-filter-btn,
    html:not([data-theme="dark"]) .btn-view,
    html:not([data-theme="dark"]) .readonly-pagination-btn,
    html:not([data-theme="dark"]) .readonly-pagination-per-page-select,
    html:not([data-theme="dark"]) .premium-select-button {
        border: 1px solid rgba(250, 204, 21, 0.22) !important;
        box-shadow: 0 12px 24px rgba(112, 19, 27, 0.10), 0 3px 10px rgba(15, 23, 42, 0.05) !important;
    }

    /* Standard modal chrome: pending lists, submitted requirements, and filter */
    #pendingApprovalInfoModal .awaiting-links-modal-shell,
    #pendingConditionalInfoModal .awaiting-links-modal-shell,
    #verifyApprovalModal .verify-approval-modal-card,
    #healthFilterModal .health-filter-modal-card {
        border: 1px solid rgba(250, 204, 21, .34) !important;
    }

    #pendingApprovalInfoModal .awaiting-links-modal-head,
    #pendingConditionalInfoModal .awaiting-links-modal-head,
    #verifyApprovalModal .verify-approval-modal-head,
    #healthFilterModal .health-filter-modal-head,
    html[data-theme="dark"] #pendingApprovalInfoModal .awaiting-links-modal-head,
    html[data-theme="dark"] #pendingConditionalInfoModal .awaiting-links-modal-head,
    html[data-theme="dark"] #verifyApprovalModal .verify-approval-modal-head,
    html[data-theme="dark"] #healthFilterModal .health-filter-modal-head {
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
    }

    #pendingApprovalInfoModal .awaiting-links-modal-badge,
    #pendingConditionalInfoModal .awaiting-links-modal-badge,
    #verifyApprovalModal .verify-approval-modal-badge,
    #healthFilterModal .health-filter-modal-badge,
    #healthFilterModal .health-filter-modal-badge svg {
        color: #ffffff !important;
        stroke: currentColor !important;
    }

    #pendingApprovalInfoModal .awaiting-links-modal-close,
    #pendingConditionalInfoModal .awaiting-links-modal-close,
    #verifyApprovalModal .verify-approval-modal-close,
    #healthFilterModal .health-filter-modal-close,
    html[data-theme="dark"] #pendingApprovalInfoModal .awaiting-links-modal-close,
    html[data-theme="dark"] #pendingConditionalInfoModal .awaiting-links-modal-close,
    html[data-theme="dark"] #verifyApprovalModal .verify-approval-modal-close,
    html[data-theme="dark"] #healthFilterModal .health-filter-modal-close {
        position: relative !important;
        overflow: hidden !important;
        width: 40px !important;
        min-width: 40px !important;
        height: 40px !important;
        min-height: 40px !important;
        flex: 0 0 40px !important;
        border: 1px solid #8f2230 !important;
        border-radius: 999px !important;
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
        color: #ffffff !important;
        box-shadow: 0 8px 18px rgba(77, 13, 23, .24) !important;
        transition: transform .18s ease, background .18s ease, color .18s ease, border-color .18s ease, box-shadow .18s ease !important;
    }

    #pendingApprovalInfoModal .awaiting-links-modal-close::before,
    #pendingConditionalInfoModal .awaiting-links-modal-close::before,
    #verifyApprovalModal .verify-approval-modal-close::before,
    #healthFilterModal .health-filter-modal-close::after {
        content: "" !important;
        position: absolute !important;
        top: -35% !important;
        left: -72% !important;
        width: 48% !important;
        height: 170% !important;
        border-radius: 999px !important;
        background: linear-gradient(120deg, transparent 0%, rgba(255, 244, 180, .18) 34%, rgba(255, 244, 180, .58) 50%, rgba(255, 244, 180, .18) 66%, transparent 100%) !important;
        transform: skewX(-18deg) !important;
        transition: left .48s ease !important;
        pointer-events: none !important;
        z-index: 0 !important;
    }

    #pendingApprovalInfoModal .awaiting-links-modal-close svg,
    #pendingConditionalInfoModal .awaiting-links-modal-close svg,
    #verifyApprovalModal .verify-approval-modal-close svg,
    #healthFilterModal .health-filter-modal-close svg {
        position: relative !important;
        z-index: 1 !important;
        width: 18px !important;
        height: 18px !important;
        color: currentColor !important;
        stroke: currentColor !important;
    }

    #pendingApprovalInfoModal .awaiting-links-modal-close:hover,
    #pendingApprovalInfoModal .awaiting-links-modal-close:focus-visible,
    #pendingConditionalInfoModal .awaiting-links-modal-close:hover,
    #pendingConditionalInfoModal .awaiting-links-modal-close:focus-visible,
    #verifyApprovalModal .verify-approval-modal-close:hover,
    #verifyApprovalModal .verify-approval-modal-close:focus-visible,
    #healthFilterModal .health-filter-modal-close:hover,
    #healthFilterModal .health-filter-modal-close:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-1px) !important;
        box-shadow: 0 10px 22px rgba(250, 204, 21, .22) !important;
        outline: none !important;
    }

    #pendingApprovalInfoModal .awaiting-links-modal-close:hover::before,
    #pendingApprovalInfoModal .awaiting-links-modal-close:focus-visible::before,
    #pendingConditionalInfoModal .awaiting-links-modal-close:hover::before,
    #pendingConditionalInfoModal .awaiting-links-modal-close:focus-visible::before,
    #verifyApprovalModal .verify-approval-modal-close:hover::before,
    #verifyApprovalModal .verify-approval-modal-close:focus-visible::before,
    #healthFilterModal .health-filter-modal-close:hover::after,
    #healthFilterModal .health-filter-modal-close:focus-visible::after {
        left: 128% !important;
    }

    /* Inventory-style Health Records filter popup */
    button#healthRecordsOverviewFilterBtn.health-records-search-submit {
        min-width: 106px !important;
        min-height: 48px !important;
        height: 48px !important;
        padding: 0 16px !important;
        gap: 8px !important;
        border: 1px solid #7f1d2d !important;
        border-radius: 12px !important;
        background: #7f1d2d !important;
        color: #ffffff !important;
        font: inherit !important;
        font-size: 12px !important;
        font-weight: 800 !important;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .18) !important;
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease !important;
        z-index: 1;
    }
    button#healthRecordsOverviewFilterBtn.health-records-search-submit.is-open:not(:hover):not(:focus-visible) {
        border-color: #7f1d2d !important;
        background: #7f1d2d !important;
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }
    button#healthRecordsOverviewFilterBtn.health-records-search-submit::after {
        z-index: 0;
    }
    button#healthRecordsOverviewFilterBtn.health-records-search-submit > * {
        position: relative;
        z-index: 1;
        color: inherit !important;
    }
    button#healthRecordsOverviewFilterBtn.health-records-search-submit svg {
        width: 17px !important;
        height: 17px !important;
        color: #ffffff !important;
        stroke: #ffffff !important;
        fill: none !important;
    }
    button#healthRecordsOverviewFilterBtn.health-records-search-submit svg *,
    button#healthRecordsOverviewFilterBtn.health-records-search-submit path {
        fill: none !important;
        stroke: currentColor !important;
    }
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:hover,
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
    }
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:hover svg,
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:focus-visible svg,
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:hover span,
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:focus-visible span {
        color: #70131B !important;
        stroke: #70131B !important;
        fill: none !important;
        -webkit-text-fill-color: #70131B !important;
    }
    .health-summary-card,
    .health-table-head,
    .health-table-tools {
        overflow: visible !important;
    }
    .health-table-tools {
        position: relative;
    }
    #healthFilterModal {
        position: absolute !important;
        inset: auto 0 auto auto !important;
        top: calc(100% + 10px) !important;
        width: min(280px, calc(100vw - 32px)) !important;
        height: auto !important;
        padding: 0 !important;
        align-items: initial !important;
        justify-content: initial !important;
        background: transparent !important;
        backdrop-filter: none !important;
        z-index: 1200;
    }
    #healthFilterModal.is-open {
        display: block !important;
    }
    #healthFilterModal .health-filter-modal-card {
        width: 100% !important;
        max-height: none !important;
        overflow-x: visible !important;
        overflow-y: visible !important;
        border: 1px solid #ead3d7 !important;
        border-radius: 12px !important;
        background: #ffffff !important;
        box-shadow: 0 22px 48px rgba(15, 23, 42, .24) !important;
    }
    #healthFilterModal .health-filter-modal-head {
        min-height: 0 !important;
        padding: 14px 14px 0 !important;
        border-bottom: 0 !important;
        border-radius: 12px 12px 0 0 !important;
        background: #ffffff !important;
        color: #70131B !important;
    }
    #healthFilterModal .health-filter-modal-badge,
    #healthFilterModal .health-filter-modal-copy {
        display: none !important;
    }
    #healthFilterModal .health-filter-modal-title {
        margin: 0 !important;
        color: #70131B !important;
        font-size: 12px !important;
        font-weight: 900 !important;
        letter-spacing: .06em !important;
        text-transform: uppercase !important;
    }
    #healthFilterModal .health-filter-modal-close {
        display: none !important;
    }
    #healthFilterModal .health-filter-form {
        gap: 8px !important;
        padding: 14px !important;
    }
    #healthFilterModal .health-filter-field {
        gap: 5px !important;
    }
    #healthFilterModal .health-filter-field label {
        color: #70131B !important;
        font-size: 10px !important;
        font-weight: 900 !important;
    }
    #healthFilterModal .health-filter-custom-trigger,
    #healthFilterModal .health-filter-date {
        min-height: 36px !important;
        height: 36px !important;
        border: 1px solid #ead3d7 !important;
        border-radius: 8px !important;
        background: #ffffff !important;
        color: #70131B !important;
        font-size: 12px !important;
        font-weight: 800 !important;
        box-shadow: none !important;
    }
    #healthFilterModal .health-filter-custom-trigger::after {
        right: 14px !important;
        width: 7px !important;
        height: 7px !important;
        border-right-width: 1.6px !important;
        border-bottom-width: 1.6px !important;
    }
    #healthFilterModal .health-filter-custom-menu {
        gap: 8px !important;
        padding: 8px !important;
        border: 1px solid #ead3d7 !important;
        border-radius: 10px !important;
        background: #ffffff !important;
        box-shadow: 0 18px 34px rgba(15, 23, 42, .16) !important;
    }
    #healthFilterModal .health-filter-custom-option {
        position: relative;
        isolation: isolate;
        width: 100%;
        min-height: 38px;
        display: inline-flex;
        align-items: center;
        justify-content: flex-start;
        overflow: hidden;
        padding: 0 12px;
        border: 1px solid #ead3d7;
        border-radius: 8px;
        background: #ffffff;
        color: #70131B;
        font-size: 13px;
        font-weight: 900;
        text-align: left;
        transform: none;
    }
    #healthFilterModal .health-filter-custom-option::after {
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
    #healthFilterModal .health-filter-custom-option > span {
        position: relative;
        z-index: 1;
        color: inherit !important;
    }
    #healthFilterModal .health-filter-custom-option:hover,
    #healthFilterModal .health-filter-custom-option:focus-visible,
    #healthFilterModal .health-filter-custom-option.is-selected:hover,
    #healthFilterModal .health-filter-custom-option.is-selected:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        outline: none !important;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24) !important;
    }
    #healthFilterModal .health-filter-custom-option:hover::after,
    #healthFilterModal .health-filter-custom-option:focus-visible::after {
        left: 125%;
    }
    #healthFilterModal .health-filter-custom-option.is-selected {
        border-color: #70131B !important;
        background: #70131B !important;
        color: #ffffff !important;
    }
    #healthFilterModal .health-filter-actions {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px !important;
        margin-top: 2px;
    }
    #healthFilterModal .health-filter-btn {
        width: 100% !important;
        min-height: 36px !important;
        padding: 0 10px !important;
        border-radius: 8px !important;
        font-size: 12px !important;
    }
    html[data-theme="dark"] #healthFilterModal .health-filter-modal-card,
    html[data-theme="dark"] #healthFilterModal .health-filter-modal-head,
    html[data-theme="dark"] #healthFilterModal .health-filter-custom-menu {
        border-color: rgba(255, 255, 255, .16) !important;
        background: #182334 !important;
    }
    html[data-theme="dark"] #healthFilterModal .health-filter-modal-head {
        border-bottom-color: rgba(255, 255, 255, .12) !important;
    }
    html[data-theme="dark"] #healthFilterModal .health-filter-modal-title,
    html[data-theme="dark"] #healthFilterModal .health-filter-field label {
        color: #ffffff !important;
    }
    html[data-theme="dark"] #healthFilterModal .health-filter-custom-trigger,
    html[data-theme="dark"] #healthFilterModal .health-filter-date,
    html[data-theme="dark"] #healthFilterModal .health-filter-custom-option {
        border-color: rgba(255, 255, 255, .16) !important;
        background: #223044 !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] #healthFilterModal .health-filter-custom-option.is-selected {
        border-color: #9f1d2d !important;
        background: #9f1d2d !important;
        color: #ffffff !important;
    }
    html[data-theme="dark"] #healthFilterModal .health-filter-custom-option:hover,
    html[data-theme="dark"] #healthFilterModal .health-filter-custom-option:focus-visible,
    html[data-theme="dark"] #healthFilterModal .health-filter-custom-option.is-selected:hover,
    html[data-theme="dark"] #healthFilterModal .health-filter-custom-option.is-selected:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }
    html[data-theme="dark"] #healthFilterModal .health-filter-modal-close {
        border-color: rgba(255, 255, 255, .16) !important;
        background: #223044 !important;
        color: #ffffff !important;
    }
    html[data-theme="dark"] #healthFilterModal .health-filter-modal-close:hover,
    html[data-theme="dark"] #healthFilterModal .health-filter-modal-close:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }

    .health-table-action-group {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
        max-width: 100%;
        overflow: visible !important;
    }
    .health-more-actions {
        position: relative;
        flex: 0 0 auto;
        z-index: 1300;
        display: flex;
        align-items: center;
    }
    .health-more-actions-toggle {
        width: 42px;
        min-width: 42px;
        height: 42px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #8f2230;
        border-radius: 10px;
        background: #70131B;
        color: #ffffff;
        cursor: pointer;
        visibility: visible !important;
        opacity: 1 !important;
        box-shadow: 0 8px 18px rgba(15, 23, 42, .12);
        transition: background .18s ease, border-color .18s ease, color .18s ease, box-shadow .18s ease;
    }
    .health-more-actions-dots {
        width: 18px;
        height: 18px;
        display: block;
        flex: 0 0 18px;
        background: none;
        border-radius: 0;
        box-shadow: none;
    }
    .health-more-actions-dots circle {
        fill: #ffffff !important;
        stroke: none !important;
    }
    .health-more-actions-toggle:hover,
    .health-more-actions-toggle:focus-visible,
    .health-more-actions.is-open .health-more-actions-toggle {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        transform: none;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .14), 0 10px 20px rgba(112, 19, 27, .20);
        outline: none;
    }
    .health-more-actions-toggle:hover .health-more-actions-dots circle,
    .health-more-actions-toggle:focus-visible .health-more-actions-dots circle,
    .health-more-actions.is-open .health-more-actions-dots circle {
        fill: #70131B !important;
    }
    .health-more-actions-menu {
        position: absolute;
        top: calc(100% + 10px);
        right: 0;
        width: min(232px, calc(100vw - 32px));
        padding: 8px;
        border: 1px solid #ead3d7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 20px 44px rgba(15, 23, 42, .22);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transform: translateY(-6px) scale(.98);
        transform-origin: top right;
        transition: opacity .16s ease, transform .16s ease, visibility 0s linear .16s;
    }
    .health-more-actions.is-open .health-more-actions-menu {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
        transform: translateY(0) scale(1);
        transition-delay: 0s;
    }
    .health-more-actions-item {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        width: 100%;
        min-height: 42px;
        padding: 0 12px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        border: 1px solid #ead3d7;
        border-radius: 9px;
        background: #ffffff;
        color: #70131B;
        font: inherit;
        font-size: 12px;
        font-weight: 900;
        text-align: left;
        cursor: pointer;
        box-shadow: 0 8px 18px rgba(112, 19, 27, .20);
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
    }
    .health-more-actions-item::after {
        content: "";
        position: absolute;
        top: -45%;
        left: -125%;
        width: 80%;
        height: 190%;
        border-radius: 999px;
        background: linear-gradient(115deg, transparent 0%, rgba(255, 249, 196, .30) 30%, rgba(255, 249, 196, .92) 50%, rgba(255, 249, 196, .30) 70%, transparent 100%);
        transform: skewX(-20deg);
        transition: left .65s ease;
        pointer-events: none;
        z-index: 0;
    }
    .health-more-actions-item > span {
        position: relative;
        z-index: 1;
        color: inherit !important;
        -webkit-text-fill-color: currentColor !important;
    }
    .health-more-actions-item:hover,
    .health-more-actions-item:focus-visible,
    .health-more-actions-item:active {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        outline: none;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .14), 0 12px 24px rgba(250, 204, 21, .24);
    }
    .health-more-actions-item:hover,
    .health-more-actions-item:focus-visible {
        transform: translateY(-1px);
    }
    .health-more-actions-item:active {
        transform: translateY(0) scale(.985);
    }
    .health-more-actions-item:hover::after,
    .health-more-actions-item:focus-visible::after,
    .health-more-actions-item:active::after {
        left: 135%;
    }
    .health-more-actions-item span:last-child {
        flex: 0 0 auto;
        font-size: 18px;
        font-weight: 500;
        line-height: 1;
    }
    html[data-theme="dark"] .health-more-actions-menu {
        border-color: rgba(250, 204, 21, .28);
        background: #111827;
        box-shadow: 0 22px 48px rgba(0, 0, 0, .42);
    }
    html[data-theme="dark"] .health-more-actions-toggle {
        border-color: rgba(250, 204, 21, .24);
        background: #111827;
        color: #ffffff;
        box-shadow: 0 12px 24px rgba(0, 0, 0, .32);
    }
    html[data-theme="dark"] .health-more-actions-toggle:hover,
    html[data-theme="dark"] .health-more-actions-toggle:focus-visible,
    html[data-theme="dark"] .health-more-actions.is-open .health-more-actions-toggle {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .14), 0 12px 24px rgba(0, 0, 0, .36);
    }
    html[data-theme="dark"] .health-more-actions-item {
        border-color: #8f2230 !important;
        background: #70131B !important;
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }
    html[data-theme="dark"] .health-more-actions-item:hover,
    html[data-theme="dark"] .health-more-actions-item:focus-visible,
    html[data-theme="dark"] .health-more-actions-item:active {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
    }
    #healthFilterModal {
        right: 60px !important;
    }

    /* Final Appointments/Inventory parity pass for Health Records */
    .health-records-overview {
        margin-bottom: 16px !important;
        border-radius: 16px !important;
        box-shadow: 0 14px 34px rgba(15, 23, 42, .06) !important;
    }
    .health-summary-modern-container {
        grid-auto-rows: 1fr;
        padding: 12px 20px 18px !important;
    }
    .health-summary-modern-container .health-summary-modern-card {
        min-height: 118px !important;
        height: 100%;
        padding: 14px !important;
        border-radius: 14px !important;
        box-shadow: 0 10px 24px rgba(15, 23, 42, .04) !important;
    }
    .health-summary-modern-container .health-summary-modern-card:hover,
    .health-summary-modern-container .health-summary-modern-card:focus-visible {
        transform: translateY(-3px) !important;
        box-shadow: 0 18px 34px rgba(112, 19, 27, .14) !important;
        outline: none;
    }
    .health-summary-card {
        padding: 18px 20px 20px !important;
        border: 1px solid #e5e7eb !important;
        border-radius: 16px !important;
        background: #ffffff !important;
        box-shadow: 0 14px 34px rgba(15, 23, 42, .06) !important;
    }
    .health-table-head {
        align-items: center !important;
        margin: 0 0 14px !important;
        padding: 0 !important;
    }
    .health-table-tools {
        width: min(100%, 440px) !important;
        min-width: 0 !important;
        grid-template-columns: minmax(0, 1fr) auto !important;
        align-items: center !important;
    }
    .health-table-tools .health-records-search-wrap {
        min-height: 48px !important;
    }
    .health-table-tools .health-records-search {
        min-height: 46px !important;
        height: 46px !important;
    }
    .health-table-scroll {
        width: 100%;
        overflow-x: auto;
        overscroll-behavior-inline: contain;
        scrollbar-width: thin;
        scrollbar-color: rgba(112, 19, 27, .42) transparent;
    }
    .health-table-scroll::-webkit-scrollbar {
        height: 8px;
    }
    .health-table-scroll::-webkit-scrollbar-thumb {
        border-radius: 999px;
        background: rgba(112, 19, 27, .42);
    }
    #healthTable {
        min-width: 900px;
        margin-top: 0 !important;
    }
    #healthTable th {
        padding: 14px 12px !important;
        font-size: 12px !important;
        line-height: 1.25;
    }
    #healthTable td {
        padding: 14px 12px !important;
        font-size: 14px !important;
        line-height: 1.4;
    }
    #healthTable .student-name {
        font-size: 14px !important;
        line-height: 1.35;
    }
    #healthTable .health-record-name {
        display: grid;
        gap: 2px;
        min-width: 0;
    }
    #healthTable .health-record-name-last,
    #healthTable .health-record-name-given {
        display: block;
        min-width: 0;
        overflow-wrap: anywhere;
    }
    #healthTable .health-record-name-last {
        color: #111827;
        font-size: 14px;
        font-weight: 900;
    }
    #healthTable .health-record-name-given {
        color: #64748b;
        font-size: 12px;
        font-weight: 700;
    }
    html[data-theme="dark"] #healthTable .health-record-name-last {
        color: #ffffff;
    }
    html[data-theme="dark"] #healthTable .health-record-name-given {
        color: #cbd5e1;
    }
    #healthTable .btn-action {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        min-width: 96px;
        min-height: 42px;
        border-radius: 10px !important;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .12) !important;
    }
    #healthTable .btn-action::before {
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
    #healthTable .btn-action svg {
        position: relative;
        z-index: 1;
    }
    #healthTable .btn-action > span {
        position: relative;
        z-index: 1;
    }
    #healthTable .btn-action:hover,
    #healthTable .btn-action:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        outline: none;
    }
    #healthTable .btn-action:hover::before,
    #healthTable .btn-action:focus-visible::before {
        left: 125%;
    }
    .awaiting-links-modal-shell,
    .verify-approval-modal-card {
        max-height: calc(100dvh - 40px) !important;
    }
    .awaiting-links-modal-body,
    .verify-approval-modal-body {
        min-height: 0;
        overflow-y: auto !important;
        overscroll-behavior: contain;
        scrollbar-width: thin;
        scrollbar-color: rgba(112, 19, 27, .42) transparent;
    }
    .readonly-record-identity {
        min-width: 0;
    }
    .readonly-record-name-line {
        display: flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
        flex-wrap: wrap;
    }
    .health-user-type-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 24px;
        padding: 4px 9px;
        border: 1px solid transparent;
        border-radius: 999px;
        font-size: 10px;
        font-weight: 900;
        line-height: 1;
        letter-spacing: .03em;
        text-transform: uppercase;
        white-space: nowrap;
    }
    .health-user-type-badge.is-student {
        border-color: #bbf7d0;
        background: #dcfce7;
        color: #166534;
    }
    .health-user-type-badge.is-applicant,
    .health-user-type-badge.is-transferee {
        border-color: #bfdbfe;
        background: #dbeafe;
        color: #1d4ed8;
    }
    .health-user-type-badge.is-faculty {
        border-color: #fde68a;
        background: #fef3c7;
        color: #92400e;
    }
    .health-user-type-badge.is-admin {
        border-color: #fecdd3;
        background: #fff1f2;
        color: #9f1239;
    }
    .health-user-type-badge.is-dependent {
        border-color: #99f6e4;
        background: #ccfbf1;
        color: #0f766e;
    }
    :is(#pendingApprovalInfoModal, #pendingConditionalInfoModal) .health-user-type-badge.is-purpose-ojt {
        border-color: #bfdbfe; background: #eff6ff; color: #1d4ed8;
    }
    :is(#pendingApprovalInfoModal, #pendingConditionalInfoModal) .health-user-type-badge.is-purpose-ladderized {
        border-color: #facc15; background: #fff7d6; color: #801b2d;
    }
    html[data-theme="dark"] :is(#pendingApprovalInfoModal, #pendingConditionalInfoModal) .health-user-type-badge.is-purpose-ojt {
        border-color: #3b82f6; background: #172c4a; color: #bfdbfe;
    }
    html[data-theme="dark"] :is(#pendingApprovalInfoModal, #pendingConditionalInfoModal) .health-user-type-badge.is-purpose-ladderized {
        border-color: #a78316; background: #3b2819; color: #fde68a;
    }
    .readonly-modal-pagination .premium-select-shell,
    .readonly-pagination-per-page-form .premium-select-shell {
        min-width: 132px;
        z-index: 70;
    }
    .readonly-modal-pagination .premium-select-button,
    .readonly-pagination-per-page-form .premium-select-button {
        min-height: 42px;
        padding: 0 14px;
        border: 1px solid #ead3d7 !important;
        border-radius: 10px !important;
        background: #ffffff !important;
        color: #70131B !important;
        font-size: 12px;
        font-weight: 900;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .10) !important;
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
    }
    .readonly-modal-pagination .premium-select-button::after,
    .readonly-pagination-per-page-form .premium-select-button::after {
        width: 7px;
        height: 7px;
        border-right: 1.7px solid currentColor;
        border-bottom: 1.7px solid currentColor;
    }
    .readonly-modal-pagination .premium-select-button:hover,
    .readonly-modal-pagination .premium-select-button:focus-visible,
    .readonly-pagination-per-page-form .premium-select-button:hover,
    .readonly-pagination-per-page-form .premium-select-button:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-1px);
        box-shadow: 0 12px 22px rgba(250, 204, 21, .20) !important;
        outline: none;
    }
    .readonly-modal-pagination .premium-select-menu,
    .readonly-pagination-per-page-form .premium-select-menu {
        gap: 8px;
        padding: 8px;
        border: 1px solid #ead3d7 !important;
        border-radius: 12px !important;
        background: #ffffff !important;
        box-shadow: 0 18px 36px rgba(15, 23, 42, .18) !important;
    }
    .readonly-modal-pagination .premium-select-option,
    .readonly-pagination-per-page-form .premium-select-option {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        min-height: 38px;
        padding: 0 12px;
        border: 1px solid #ead3d7 !important;
        border-radius: 8px !important;
        background: #ffffff !important;
        color: #70131B !important;
        font-size: 12px;
        font-weight: 900;
        transition: background .18s ease, border-color .18s ease, color .18s ease, box-shadow .18s ease;
    }
    .readonly-modal-pagination .premium-select-option::before,
    .readonly-pagination-per-page-form .premium-select-option::before {
        content: "";
        position: absolute;
        top: -40%;
        left: -130%;
        width: 120%;
        height: 180%;
        background: linear-gradient(115deg, rgba(255, 247, 181, 0) 0%, rgba(255, 247, 181, .76) 45%, rgba(255, 247, 181, 0) 100%);
        transform: skewX(-20deg);
        transition: left 1.05s ease;
        pointer-events: none;
        z-index: 0;
    }
    .readonly-modal-pagination .premium-select-option > span,
    .readonly-pagination-per-page-form .premium-select-option > span {
        position: relative;
        z-index: 1;
        color: inherit !important;
    }
    .readonly-modal-pagination .premium-select-option.is-selected,
    .readonly-pagination-per-page-form .premium-select-option.is-selected {
        border-color: #70131B !important;
        background: #70131B !important;
        color: #ffffff !important;
    }
    .readonly-modal-pagination .premium-select-option:hover,
    .readonly-modal-pagination .premium-select-option:focus-visible,
    .readonly-modal-pagination .premium-select-option.is-selected:hover,
    .readonly-modal-pagination .premium-select-option.is-selected:focus-visible,
    .readonly-pagination-per-page-form .premium-select-option:hover,
    .readonly-pagination-per-page-form .premium-select-option:focus-visible,
    .readonly-pagination-per-page-form .premium-select-option.is-selected:hover,
    .readonly-pagination-per-page-form .premium-select-option.is-selected:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24) !important;
        outline: none;
    }
    .readonly-modal-pagination .premium-select-option:hover::before,
    .readonly-modal-pagination .premium-select-option:focus-visible::before,
    .readonly-pagination-per-page-form .premium-select-option:hover::before,
    .readonly-pagination-per-page-form .premium-select-option:focus-visible::before {
        left: 125%;
    }
    .verification-doc-card:not(a) {
        align-items: center !important;
        justify-content: center !important;
        text-align: center;
    }
    .verification-doc-card:not(a) > svg {
        display: block;
        align-self: center;
        margin: 0 auto 10px !important;
    }
    html[data-theme="dark"] .health-records-overview,
    html[data-theme="dark"] .health-summary-card {
        border-color: rgba(250, 204, 21, .18) !important;
        background: rgba(15, 23, 42, .98) !important;
        box-shadow: 0 18px 36px rgba(0, 0, 0, .24) !important;
    }
    html[data-theme="dark"] .health-table-scroll {
        scrollbar-color: rgba(250, 204, 21, .46) transparent;
    }
    html[data-theme="dark"] .health-table-scroll::-webkit-scrollbar-thumb {
        background: rgba(250, 204, 21, .46);
    }
    html[data-theme="dark"] .health-user-type-badge.is-student {
        border-color: rgba(74, 222, 128, .38);
        background: rgba(22, 101, 52, .32);
        color: #bbf7d0 !important;
    }
    html[data-theme="dark"] .health-user-type-badge.is-applicant,
    html[data-theme="dark"] .health-user-type-badge.is-transferee {
        border-color: rgba(96, 165, 250, .42);
        background: rgba(30, 64, 175, .30);
        color: #bfdbfe !important;
    }
    html[data-theme="dark"] .health-user-type-badge.is-faculty {
        border-color: rgba(250, 204, 21, .42);
        background: rgba(146, 64, 14, .30);
        color: #fde68a !important;
    }
    html[data-theme="dark"] .health-user-type-badge.is-admin {
        border-color: rgba(251, 113, 133, .42);
        background: rgba(159, 18, 57, .30);
        color: #fecdd3 !important;
    }
    html[data-theme="dark"] .health-user-type-badge.is-dependent {
        border-color: rgba(45, 212, 191, .42);
        background: rgba(15, 118, 110, .30);
        color: #99f6e4 !important;
    }
    html[data-theme="dark"] .readonly-modal-pagination .premium-select-button,
    html[data-theme="dark"] .readonly-pagination-per-page-form .premium-select-button,
    html[data-theme="dark"] .readonly-modal-pagination .premium-select-menu,
    html[data-theme="dark"] .readonly-pagination-per-page-form .premium-select-menu,
    html[data-theme="dark"] .readonly-modal-pagination .premium-select-option,
    html[data-theme="dark"] .readonly-pagination-per-page-form .premium-select-option {
        border-color: rgba(255, 255, 255, .16) !important;
        background: #182334 !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] .readonly-modal-pagination .premium-select-option.is-selected,
    html[data-theme="dark"] .readonly-pagination-per-page-form .premium-select-option.is-selected {
        border-color: #9f1d2d !important;
        background: #9f1d2d !important;
        color: #ffffff !important;
    }
    html[data-theme="dark"] .readonly-modal-pagination .premium-select-button:hover,
    html[data-theme="dark"] .readonly-modal-pagination .premium-select-button:focus-visible,
    html[data-theme="dark"] .readonly-modal-pagination .premium-select-option:hover,
    html[data-theme="dark"] .readonly-modal-pagination .premium-select-option:focus-visible,
    html[data-theme="dark"] .readonly-modal-pagination .premium-select-option.is-selected:hover,
    html[data-theme="dark"] .readonly-modal-pagination .premium-select-option.is-selected:focus-visible,
    html[data-theme="dark"] .readonly-pagination-per-page-form .premium-select-button:hover,
    html[data-theme="dark"] .readonly-pagination-per-page-form .premium-select-button:focus-visible,
    html[data-theme="dark"] .readonly-pagination-per-page-form .premium-select-option:hover,
    html[data-theme="dark"] .readonly-pagination-per-page-form .premium-select-option:focus-visible,
    html[data-theme="dark"] .readonly-pagination-per-page-form .premium-select-option.is-selected:hover,
    html[data-theme="dark"] .readonly-pagination-per-page-form .premium-select-option.is-selected:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }
    html[data-theme="dark"] .health-summary-modern-container .health-summary-modern-card,
    html[data-theme="dark"] .health-summary-modern-container .health-summary-modern-card.is-approved,
    html[data-theme="dark"] .health-summary-modern-container .health-summary-modern-card.is-condition,
    html[data-theme="dark"] .health-summary-modern-container .health-summary-modern-card.is-pending,
    html[data-theme="dark"] .health-summary-modern-container .health-summary-modern-card.is-compliance {
        box-shadow:
            0 16px 30px rgba(0, 0, 0, .48),
            0 5px 14px rgba(0, 0, 0, .34),
            0 0 0 1px rgba(250, 204, 21, .08) !important;
    }
    html[data-theme="dark"] .health-summary-modern-container .health-summary-modern-card:hover,
    html[data-theme="dark"] .health-summary-modern-container .health-summary-modern-card:focus-visible {
        box-shadow:
            0 22px 40px rgba(0, 0, 0, .58),
            0 7px 18px rgba(112, 19, 27, .32),
            0 0 0 1px rgba(250, 204, 21, .20) !important;
    }
    html[data-theme="dark"] button#healthRecordsOverviewFilterBtn.health-records-search-submit {
        box-shadow:
            0 14px 28px rgba(0, 0, 0, .52),
            0 5px 14px rgba(112, 19, 27, .36),
            0 0 0 1px rgba(250, 204, 21, .08) !important;
    }
    html[data-theme="dark"] button#healthRecordsOverviewFilterBtn.health-records-search-submit:hover,
    html[data-theme="dark"] button#healthRecordsOverviewFilterBtn.health-records-search-submit:focus-visible {
        box-shadow:
            0 16px 30px rgba(0, 0, 0, .50),
            0 7px 18px rgba(250, 204, 21, .22),
            0 0 0 1px rgba(250, 204, 21, .28) !important;
    }
    html[data-theme="dark"] #healthTable .btn-action.btn-view {
        box-shadow:
            0 12px 24px rgba(0, 0, 0, .52),
            0 4px 12px rgba(0, 0, 0, .34),
            0 0 0 1px rgba(250, 204, 21, .10) !important;
    }
    html[data-theme="dark"] #healthTable .btn-action.btn-view:hover,
    html[data-theme="dark"] #healthTable .btn-action.btn-view:focus-visible {
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
        box-shadow:
            0 16px 28px rgba(0, 0, 0, .50),
            0 6px 16px rgba(250, 204, 21, .22),
            0 0 0 1px rgba(250, 204, 21, .30) !important;
    }
    html[data-theme="dark"] #healthTable .btn-action.btn-view:hover span,
    html[data-theme="dark"] #healthTable .btn-action.btn-view:focus-visible span,
    html[data-theme="dark"] #healthTable .btn-action.btn-view:hover svg,
    html[data-theme="dark"] #healthTable .btn-action.btn-view:focus-visible svg {
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
        stroke: #70131B !important;
    }
    @media (max-width: 768px) {
        .health-records-overview-head {
            padding: 16px !important;
        }
        .health-summary-modern-container {
            padding: 12px 16px 16px !important;
        }
        .health-summary-card {
            padding: 16px !important;
        }
        .health-table-head,
        .health-table-tools {
            width: 100% !important;
            align-items: stretch !important;
        }
        .health-table-head {
            flex-direction: column;
        }
        .health-table-tools {
            grid-template-columns: 1fr !important;
        }
        button#healthRecordsOverviewFilterBtn.health-records-search-submit {
            width: 100% !important;
        }
        .health-table-action-group {
            width: 100%;
        }
        .health-table-action-group button#healthRecordsOverviewFilterBtn.health-records-search-submit {
            flex: 1 1 auto;
            width: auto !important;
            min-width: 0 !important;
        }
        #healthFilterModal {
            right: auto !important;
            left: 0 !important;
            width: 100% !important;
        }
        #pendingApprovalInfoModal,
        #pendingConditionalInfoModal,
        #verifyApprovalModal {
            padding: 10px !important;
        }
        .awaiting-links-modal-head,
        .verify-approval-modal-head {
            padding: 16px !important;
        }
        .awaiting-links-modal-body,
        .verify-approval-modal-body {
            padding: 16px !important;
        }
    }

</style>
@endpush

@push('late-styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .main .health-summary-card {
        width: 100%;
        max-width: 100%;
        min-width: 0;
        height: auto !important;
        min-height: 0;
        box-sizing: border-box;
        display: flex !important;
        flex-direction: column;
        align-items: stretch;
        overflow: visible !important;
    }
    .main .health-summary-card > .health-table-head,
    .main .health-summary-card > .health-table-scroll {
        width: 100%;
        max-width: 100%;
        min-width: 0;
        box-sizing: border-box;
    }
    .main .health-summary-card > .health-table-scroll {
        flex: 0 1 auto;
        overflow: visible !important;
        overscroll-behavior: auto;
    }
    .main .health-summary-card #healthTable {
        width: 100%;
        min-width: 0 !important;
    }
    .main .health-summary-card > .readonly-modal-pagination {
        align-self: stretch;
        flex: 0 0 auto;
        order: 3;
        position: static !important;
        inset: auto !important;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        display: grid !important;
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        align-items: center;
        gap: 10px;
        margin: 10px 0 0;
        padding: 8px 10px;
        border-radius: 10px;
        box-sizing: border-box;
        overflow: visible;
    }
    .main .health-summary-card > .health-table-head {
        position: static !important;
        inset: auto !important;
    }
    .main .health-summary-card .health-table-tools {
        position: relative !important;
        inset: auto !important;
        z-index: 60;
    }
    .main .health-summary-card #healthFilterModal {
        z-index: 70 !important;
    }
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:hover svg,
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:focus-visible svg,
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:hover svg *,
    button#healthRecordsOverviewFilterBtn.health-records-search-submit:focus-visible svg * {
        color: #70131B !important;
        stroke: #70131B !important;
    }
    .main .health-summary-card > .health-table-scroll {
        order: 2;
    }
    .main .health-summary-card #healthTable thead th {
        position: static !important;
        top: auto !important;
        z-index: auto;
        background: #fbf2f3 !important;
        box-shadow: 0 1px 0 rgba(112, 19, 27, .16);
    }
    html[data-theme="dark"] .main .health-summary-card #healthTable thead th {
        background: #2b1720 !important;
        box-shadow: 0 1px 0 rgba(250, 204, 21, .20);
    }
    .main .health-summary-card > .readonly-modal-pagination .readonly-pagination-summary {
        justify-self: start;
        min-width: 0;
        font-size: 11px;
        overflow-wrap: anywhere;
    }
    .main .health-summary-card > .readonly-modal-pagination .readonly-pagination-actions {
        justify-self: center;
        display: flex;
        gap: 6px;
        min-width: 0;
        max-width: 100%;
    }
    .main .health-summary-card > .readonly-modal-pagination .readonly-pagination-btn {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        min-width: 34px;
        width: 34px;
        height: 34px;
        min-height: 34px;
        padding: 0 8px;
        border-radius: 7px;
        font-size: 11px;
    }
    .main .health-summary-card > .readonly-modal-pagination .readonly-pagination-btn::before,
    .main .health-summary-card > .readonly-modal-pagination .premium-select-button::before {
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
    .main .health-summary-card > .readonly-modal-pagination .readonly-pagination-btn:hover:not(:disabled)::before,
    .main .health-summary-card > .readonly-modal-pagination .readonly-pagination-btn:focus-visible:not(:disabled)::before,
    .main .health-summary-card > .readonly-modal-pagination .premium-select-button:hover::before,
    .main .health-summary-card > .readonly-modal-pagination .premium-select-button:focus-visible::before {
        left: 135%;
    }
    .main .health-summary-card > .readonly-modal-pagination .readonly-pagination-btn.is-active {
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }
    .main .health-summary-card > .readonly-modal-pagination .readonly-pagination-per-page-form {
        justify-self: end;
        width: 132px;
        min-width: 0;
        max-width: 100%;
    }
    .main .health-summary-card > .readonly-modal-pagination .premium-select-shell,
    .main .health-summary-card > .readonly-modal-pagination .premium-select-button {
        width: 100%;
        max-width: 100%;
        min-height: 36px;
        height: 36px;
        font-size: 11px;
        box-sizing: border-box;
    }
    .main .health-summary-card > .readonly-modal-pagination .premium-select-button {
        position: relative;
        isolation: isolate;
        overflow: hidden;
    }
    .main .health-summary-card > .readonly-modal-pagination .premium-select-button > span {
        position: relative;
        z-index: 1;
        color: inherit !important;
    }
    @media (max-width: 900px) {
        .main .health-summary-card > .health-table-scroll {
            overflow-x: auto !important;
            overflow-y: visible !important;
            -webkit-overflow-scrolling: touch;
        }
        .main .health-summary-card #healthTable {
            min-width: 900px !important;
        }
    }
    @media (max-width: 560px) {
        .main .health-summary-card > .readonly-modal-pagination {
            grid-template-columns: minmax(0, 1fr) auto;
            padding: 8px;
        }
        .main .health-summary-card > .readonly-modal-pagination .readonly-pagination-summary {
            grid-column: 1 / -1;
            justify-self: center;
            text-align: center;
        }
        .main .health-summary-card > .readonly-modal-pagination .readonly-pagination-actions {
            justify-self: start;
        }
        .main .health-summary-card > .readonly-modal-pagination .readonly-pagination-per-page-form {
            justify-self: end;
        }
    }
    @media (max-width: 768px) {
        .main .health-summary-card .health-table-tools {
            grid-template-columns: minmax(0, 1fr) auto !important;
        }
        .main .health-summary-card .health-table-action-group {
            width: auto !important;
            max-width: 100%;
            gap: 8px;
        }
    }

    .health-bulk-request-modal {
        position: fixed;
        inset: 0;
        z-index: 1600;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 20px;
        background: rgba(15, 23, 42, .68);
        backdrop-filter: blur(5px);
    }
    body.health-bulk-request-modal-open {
        overflow: hidden;
    }
    .health-bulk-request-modal.is-open {
        display: flex;
    }
    .health-bulk-request-modal-card {
        width: min(980px, 96%);
        max-height: 85vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        border: 1px solid rgba(250, 204, 21, .34);
        border-radius: 18px;
        background: #ffffff;
        box-shadow: 0 28px 70px rgba(15, 23, 42, .34);
    }
    .health-bulk-request-modal-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        padding: 24px;
        border-bottom: 1px solid rgba(255, 255, 255, .16);
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
        color: #ffffff;
    }
    .health-bulk-request-modal-head-main {
        display: flex;
        align-items: center;
        gap: 16px;
        min-width: 0;
    }
    .health-bulk-request-modal-badge {
        width: 48px;
        height: 48px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 48px;
        border: 1px solid rgba(255, 255, 255, .30);
        border-radius: 12px;
        background: rgba(255, 255, 255, .16);
        color: #ffffff;
    }
    .health-bulk-request-modal-badge svg {
        width: 24px;
        height: 24px;
    }
    .health-bulk-request-modal-title {
        margin: 0;
        color: #ffffff !important;
        font-size: 20px;
        font-weight: 900;
        line-height: 1.15;
    }
    .health-bulk-request-modal-copy {
        margin: 5px 0 0;
        color: #ffffff !important;
        font-size: 13px;
        font-weight: 700;
        line-height: 1.4;
    }
    .health-bulk-request-modal-close {
        width: 44px;
        height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 44px;
        padding: 0;
        border: 1px solid rgba(255, 255, 255, .24);
        border-radius: 999px;
        background: rgba(255, 255, 255, .14);
        color: #ffffff;
        cursor: pointer;
        position: relative;
        overflow: hidden;
        transition: all .3s ease;
    }
    .health-bulk-request-modal-close svg {
        width: 18px;
        height: 18px;
    }
    .health-bulk-request-modal-close:hover,
    .health-bulk-request-modal-close:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        transform: translateY(-1px);
        box-shadow: 0 10px 22px rgba(250, 204, 21, .22);
        outline: none;
    }
    .health-bulk-request-modal-body {
        min-height: 0;
        display: flex;
        flex-direction: column;
        gap: 14px;
        padding: 18px 20px 20px;
        color: #1f2937;
    }
    .health-bulk-request-modal-summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
    }
    .health-bulk-request-modal-summary strong {
        color: #70131B;
        font-size: 14px;
        font-weight: 900;
    }
    .health-bulk-request-modal-summary span {
        color: #64748b;
        font-size: 12px;
        font-weight: 700;
    }
    .health-bulk-request-modal-field {
        display: grid;
        gap: 6px;
    }
    .health-bulk-request-modal-field label {
        color: #475569;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .health-bulk-request-modal-field select {
        width: 100%;
        min-height: 42px;
        padding: 8px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #f8fafc;
        color: #1f2937;
        font: inherit;
        font-size: 12px;
        font-weight: 800;
    }
    .health-bulk-request-modal-field select:focus-visible {
        border-color: #70131B;
        outline: 3px solid rgba(112, 19, 27, .12);
    }
    .health-bulk-request-modal-field .health-filter-select-wrap {
        width: min(100%, 360px);
    }
    .health-bulk-request-modal-field .health-filter-custom-trigger {
        min-height: 42px;
        border-radius: 10px;
        border-color: #cbd5e1;
        background: #f8fafc;
        box-shadow: none;
        font-size: 12px;
    }
    .health-bulk-request-modal-field .health-filter-custom-trigger::after {
        width: 8px;
        height: 8px;
        border-right-width: 1.6px;
        border-bottom-width: 1.6px;
        border-color: #70131B;
    }
    .health-bulk-request-modal-field .health-filter-custom-menu {
        z-index: 40;
        max-height: 190px;
    }
    .health-bulk-request-modal-count {
        color: #70131B !important;
        font-weight: 900 !important;
    }
    .health-bulk-request-modal-controls {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
    }
    .health-bulk-request-modal-selection-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .health-bulk-request-modal-select-btn,
    .health-bulk-request-modal-cancel,
    .health-bulk-request-modal-send {
        min-height: 38px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 8px 12px;
        border-radius: 9px;
        font: inherit;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        transition: background .18s ease, border-color .18s ease, color .18s ease, box-shadow .18s ease, transform .18s ease;
    }
    .health-bulk-request-modal-select-btn svg,
    .health-bulk-request-modal-cancel svg,
    .health-bulk-request-modal-send svg {
        width: 15px;
        height: 15px;
        flex: 0 0 15px;
    }
    .health-bulk-request-selection-mode {
        display: inline-flex;
        align-items: center;
    }
    .health-bulk-request-selection-mode-unselect,
    .health-bulk-request-selection-label-unselect {
        display: none;
    }
    .health-bulk-request-modal-select-btn.is-all-selected .health-bulk-request-selection-mode-select,
    .health-bulk-request-modal-select-btn.is-all-selected .health-bulk-request-selection-label-select {
        display: none;
    }
    .health-bulk-request-modal-select-btn.is-all-selected .health-bulk-request-selection-mode-unselect,
    .health-bulk-request-modal-select-btn.is-all-selected .health-bulk-request-selection-label-unselect {
        display: inline-flex;
    }
    .health-bulk-request-modal-select-btn:disabled {
        cursor: not-allowed;
        opacity: .56;
    }
    .health-bulk-request-modal-select-btn {
        border: 1px solid #cbd5e1;
        background: #f3f4f6;
        color: #334155;
    }
    .health-bulk-request-modal-select-btn:hover,
    .health-bulk-request-modal-select-btn:focus-visible {
        border-color: #70131B;
        background: #70131B;
        color: #ffffff;
        outline: none;
    }
    .health-bulk-request-modal-table-wrap {
        min-height: 0;
        max-height: min(460px, 52dvh);
        overflow: auto;
        border: 1px solid #dbe2ea;
        border-radius: 12px;
        scrollbar-width: thin;
        scrollbar-color: rgba(112, 19, 27, .42) transparent;
    }
    .health-bulk-request-modal-table-wrap::-webkit-scrollbar {
        width: 8px;
        height: 8px;
    }
    .health-bulk-request-modal-table-wrap::-webkit-scrollbar-thumb {
        border-radius: 999px;
        background: rgba(112, 19, 27, .42);
    }
    .health-bulk-request-modal-table {
        width: 100%;
        min-width: 620px;
        border-collapse: separate;
        border-spacing: 0;
    }
    .health-bulk-request-modal-table th,
    .health-bulk-request-modal-table td {
        padding: 12px 14px;
        border-bottom: 1px solid #e5e7eb;
        text-align: left;
        vertical-align: middle;
    }
    .health-bulk-request-modal-table th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: #f8fafc;
        color: #475569;
        font-size: 10px;
        font-weight: 900;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .health-bulk-request-modal-table td {
        background: #ffffff;
        color: #334155;
        font-size: 12px;
        font-weight: 700;
    }
    .health-bulk-request-modal-table tbody tr:last-child td {
        border-bottom: 0;
    }
    .health-bulk-request-modal-table tbody tr:hover td {
        background: #fffaf0;
    }
    .health-bulk-request-modal-table th:first-child,
    .health-bulk-request-modal-table td:first-child {
        width: 48px;
        text-align: center;
    }
    .health-bulk-request-modal-table td strong {
        color: #111827;
        font-weight: 900;
    }
    .health-bulk-request-modal-table input[type="checkbox"] {
        width: 17px;
        height: 17px;
        accent-color: #70131B;
        cursor: pointer;
    }
    .health-bulk-request-modal-empty {
        padding: 34px 18px !important;
        color: #64748b !important;
        text-align: center !important;
    }
    .health-bulk-request-modal-footer {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        margin-top: 8px;
        padding-top: 12px;
    }
    .health-bulk-request-modal-cancel {
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #475569;
    }
    .health-bulk-request-modal-cancel:hover,
    .health-bulk-request-modal-cancel:focus-visible {
        border-color: #70131B;
        background: #70131B;
        color: #ffffff;
        outline: none;
    }
    .health-bulk-request-modal-send {
        border: 1px solid #70131B;
        background: #70131B;
        color: #ffffff;
        box-shadow: 0 8px 18px rgba(112, 19, 27, .18);
    }
    .health-bulk-request-modal-send:hover,
    .health-bulk-request-modal-send:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .14), 0 12px 24px rgba(112, 19, 27, .22);
        outline: none;
        transform: translateY(-1px);
    }
    html[data-theme="dark"] .health-bulk-request-modal-card {
        border-color: rgba(250, 204, 21, .24);
        background: #0f172a;
        box-shadow: 0 28px 70px rgba(0, 0, 0, .48);
    }
    html[data-theme="dark"] .health-bulk-request-modal-body {
        color: #f8fafc;
    }
    html[data-theme="dark"] .health-bulk-request-modal-summary strong,
    html[data-theme="dark"] .health-bulk-request-modal-count {
        color: #facc15 !important;
    }
    html[data-theme="dark"] .health-bulk-request-modal-summary span {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .health-bulk-request-modal-field label {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .health-bulk-request-modal-field select {
        border-color: rgba(148, 163, 184, .34);
        background: #1e293b;
        color: #f8fafc;
    }
    html[data-theme="dark"] .health-bulk-request-modal-field .health-filter-custom-trigger {
        border-color: rgba(148, 163, 184, .34);
        background: #1e293b;
        color: #f8fafc;
    }
    html[data-theme="dark"] .health-bulk-request-modal-field .health-filter-custom-trigger::after {
        border-color: #facc15;
    }
    html[data-theme="dark"] .health-bulk-request-modal-field select:focus-visible {
        border-color: #facc15;
        outline-color: rgba(250, 204, 21, .14);
    }
    html[data-theme="dark"] .health-bulk-request-modal-select-btn,
    html[data-theme="dark"] .health-bulk-request-modal-cancel {
        border-color: rgba(148, 163, 184, .34);
        background: #1e293b;
        color: #f8fafc;
    }
    html[data-theme="dark"] .health-bulk-request-modal-select-btn:hover,
    html[data-theme="dark"] .health-bulk-request-modal-select-btn:focus-visible,
    html[data-theme="dark"] .health-bulk-request-modal-cancel:hover,
    html[data-theme="dark"] .health-bulk-request-modal-cancel:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
    }
    html[data-theme="dark"] .health-bulk-request-modal-table-wrap {
        border-color: rgba(250, 204, 21, .20);
        scrollbar-color: rgba(250, 204, 21, .46) transparent;
    }
    html[data-theme="dark"] .health-bulk-request-modal-table-wrap::-webkit-scrollbar-thumb {
        background: rgba(250, 204, 21, .46);
    }
    html[data-theme="dark"] .health-bulk-request-modal-table th {
        background: #111827;
        color: #cbd5e1;
        border-bottom-color: rgba(250, 204, 21, .20);
    }
    html[data-theme="dark"] .health-bulk-request-modal-table td {
        background: #182334;
        color: #e2e8f0;
        border-bottom-color: rgba(148, 163, 184, .16);
    }
    html[data-theme="dark"] .health-bulk-request-modal-table tbody tr:hover td {
        background: rgba(250, 204, 21, .08);
    }
    html[data-theme="dark"] .health-bulk-request-modal-table td strong {
        color: #ffffff;
    }
    html[data-theme="dark"] .health-bulk-request-modal-table input[type="checkbox"] {
        accent-color: #facc15;
    }
    html[data-theme="dark"] .health-bulk-request-modal-empty {
        color: #cbd5e1 !important;
    }

    .health-bulk-request-student-card {
        position: relative;
        width: min(980px, 100%);
        max-height: calc(100dvh - 16px);
        border-radius: 12px;
        border-color: rgba(250, 204, 21, .18);
        background: #ffffff;
        color: #1f2937;
        box-shadow: 0 28px 70px rgba(15, 23, 42, .34);
    }
    .health-bulk-request-student-card .health-bulk-request-modal-head {
        min-height: 64px;
        padding: 12px 18px;
        border-radius: 11px 11px 0 0;
    }
    .health-bulk-request-student-card .health-bulk-request-modal-head-main {
        gap: 12px;
    }
    .health-bulk-request-student-card .health-bulk-request-modal-badge {
        width: 40px;
        height: 40px;
        flex-basis: 40px;
        border-radius: 8px;
    }
    .health-bulk-request-student-card .health-bulk-request-modal-badge svg {
        width: 21px;
        height: 21px;
    }
    .health-bulk-request-student-card .health-bulk-request-modal-title {
        font-size: 20px;
    }
    .health-bulk-request-student-card .health-bulk-request-modal-copy {
        margin-top: 3px;
        font-size: 12px;
    }
    .health-bulk-request-student-card .health-bulk-request-modal-close {
        width: 34px;
        height: 34px;
        flex-basis: 34px;
    }
    .health-bulk-request-student-card .health-bulk-request-modal-close svg {
        width: 17px;
        height: 17px;
    }
    .health-bulk-request-student-card .health-bulk-request-modal-body {
        padding: 12px 18px 10px;
        color: #1f2937;
    }
    .health-bulk-request-student-card .sr-only {
        position: absolute !important;
        width: 1px !important;
        height: 1px !important;
        padding: 0 !important;
        margin: -1px !important;
        overflow: hidden !important;
        clip: rect(0, 0, 0, 0) !important;
        white-space: nowrap !important;
        border: 0 !important;
    }
    .health-bulk-request-student-form {
        display: grid;
        gap: 10px;
    }
    .health-bulk-request-student-step {
        display: grid;
        gap: 6px;
    }
    .health-bulk-request-student-step-heading {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        min-width: 0;
    }
    .health-bulk-request-student-step-number {
        width: 28px;
        height: 28px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 28px;
        border: 1px solid rgba(250, 204, 21, .68);
        border-radius: 999px;
        background: rgba(250, 204, 21, .08);
        color: #facc15;
        font-size: 14px;
        font-weight: 900;
    }
    .health-bulk-request-student-step-heading h3 {
        margin: 1px 0 2px;
        color: #f8fafc;
        font-size: 14px;
        font-weight: 900;
        line-height: 1.2;
    }
    .health-bulk-request-student-step-heading p {
        margin: 0;
        color: #94a3b8;
        font-size: 11px;
        font-weight: 700;
        line-height: 1.35;
    }
    .health-bulk-request-student-selection-heading {
        align-items: center;
    }
    .health-bulk-request-student-field,
    .health-bulk-request-student-filter-field {
        display: grid;
        gap: 4px;
    }
    .health-bulk-request-student-field label,
    .health-bulk-request-student-filter-field label {
        color: #94a3b8;
        font-size: 10px;
        font-weight: 900;
        letter-spacing: .05em;
        text-transform: uppercase;
    }
    .health-bulk-request-saved-info-note {
        margin: 0;
        padding: 9px 10px;
        border: 1px solid rgba(112, 19, 27, .14);
        border-radius: 8px;
        background: #fff8f0;
        color: #475569;
        font-size: 11px;
        font-weight: 600;
        line-height: 1.4;
    }
    .health-bulk-request-student-field .health-filter-select-wrap,
    .health-bulk-request-student-filter-field .health-filter-select-wrap {
        width: 100%;
    }
    .health-bulk-request-student-card .health-filter-custom-trigger {
        min-height: 41px;
        padding: 9px 38px 9px 12px;
        border-color: rgba(148, 163, 184, .28);
        border-radius: 8px;
        background: #1e293b;
        color: #e2e8f0;
        box-shadow: none;
        font-size: 12px;
    }
    .health-bulk-request-student-card .health-filter-custom-trigger::after {
        border-color: #facc15;
    }
    .health-bulk-request-student-card .health-filter-custom-menu {
        border-color: rgba(148, 163, 184, .30);
        border-radius: 8px;
        background: #111827;
        box-shadow: 0 18px 32px rgba(0, 0, 0, .42);
    }
    .health-bulk-request-category-wrap.is-open .health-filter-custom-menu {
        position: relative;
        top: auto;
        right: auto;
        left: auto;
        margin-top: 8px;
    }
    .health-bulk-request-student-card .health-filter-custom-option {
        border: 1px solid rgba(148, 163, 184, .30);
        background: #111827;
        color: #e2e8f0;
        font-size: 13px;
    }
    .health-bulk-request-student-card .health-filter-custom-option:hover,
    .health-bulk-request-student-card .health-filter-custom-option:focus {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
    }
    .health-bulk-request-student-card .health-filter-custom-option.is-selected {
        background: #70131B;
        color: #ffffff;
    }
    .health-bulk-request-student-controls {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        gap: 8px;
    }
    .health-bulk-request-student-search {
        align-self: end;
        min-height: 38px;
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 0 12px;
        border: 1px solid rgba(148, 163, 184, .28);
        border-radius: 8px;
        background: #1e293b;
        color: #94a3b8;
    }
    .health-bulk-request-student-search svg {
        width: 15px;
        height: 15px;
        flex: 0 0 15px;
    }
    .health-bulk-request-student-search:focus-within {
        border-color: #facc15;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .10);
    }
    .health-bulk-request-student-search input {
        width: 100%;
        min-width: 0;
        padding: 0;
        border: 0;
        outline: 0;
        background: transparent;
        color: #f8fafc;
        font: inherit;
        font-size: 12px;
    }
    .health-bulk-request-student-search input::placeholder {
        color: #94a3b8;
        opacity: 1;
    }
    .health-bulk-request-student-table-wrap {
        overflow: hidden;
        border: 1px solid rgba(148, 163, 184, .20);
        border-radius: 9px;
        background: #142034;
    }
    .health-bulk-request-student-table-bar {
        min-height: 32px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 4px 12px;
        border-bottom: 1px solid rgba(148, 163, 184, .16);
        background: #1e293b;
    }
    .health-bulk-request-student-select-all {
        min-height: 26px;
        padding: 2px 0;
        border: 0;
        background: transparent;
        color: #e2e8f0;
        font-size: 11px;
    }
    .health-bulk-request-student-select-all:hover,
    .health-bulk-request-student-select-all:focus-visible {
        border: 0;
        background: transparent;
        color: inherit;
        box-shadow: none;
        transform: none;
    }
    .health-bulk-request-student-select-all:not(.is-all-selected):hover .health-bulk-request-student-select-box,
    .health-bulk-request-student-select-all:not(.is-all-selected):focus-visible .health-bulk-request-student-select-box {
        border-color: #facc15;
        background: rgba(250, 204, 21, .14);
        color: #facc15;
    }
    .health-bulk-request-student-select-box {
        width: 13px;
        height: 13px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #cbd5e1;
        border-radius: 2px;
        color: transparent;
    }
    .health-bulk-request-student-select-box svg {
        width: 10px;
        height: 10px;
    }
    .health-bulk-request-student-select-all.is-all-selected .health-bulk-request-student-select-box {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
    }
    .health-bulk-request-student-select-all .health-bulk-request-selection-label-unselect {
        display: none;
    }
    .health-bulk-request-student-select-all.is-all-selected .health-bulk-request-selection-label-select {
        display: none;
    }
    .health-bulk-request-student-select-all.is-all-selected .health-bulk-request-selection-label-unselect {
        display: inline;
    }
    .health-bulk-request-student-selected-count,
    .health-bulk-request-student-footer-copy span {
        color: #94a3b8;
        font-size: 11px;
        font-weight: 700;
    }
    .health-bulk-request-student-table-scroll {
        max-height: min(220px, 30dvh);
        border: 0;
        border-radius: 0;
    }
    .health-bulk-request-student-table {
        min-width: 0;
        table-layout: fixed;
    }
    .health-bulk-request-student-table th,
    .health-bulk-request-student-table td {
        padding: 9px 11px;
        border-bottom-color: rgba(148, 163, 184, .14);
    }
    .health-bulk-request-student-table th:first-child,
    .health-bulk-request-student-table td:first-child {
        width: 38px;
    }
    .health-bulk-request-student-table th:nth-child(2),
    .health-bulk-request-student-table td:nth-child(2) {
        width: 42%;
    }
    .health-bulk-request-student-table th:nth-child(3),
    .health-bulk-request-student-table td:nth-child(3) {
        width: 31%;
    }
    .health-bulk-request-student-table th:nth-child(4),
    .health-bulk-request-student-table td:nth-child(4) {
        width: 18%;
    }
    .health-bulk-request-student-table th {
        background: #182334;
        color: #94a3b8;
        font-size: 9px;
    }
    .health-bulk-request-student-table td {
        background: #142034;
        color: #e2e8f0;
        font-size: 11px;
    }
    .health-bulk-request-student-table tbody tr:hover td {
        background: rgba(250, 204, 21, .07);
    }
    .health-bulk-request-student-table td strong {
        display: block;
        color: #f8fafc;
        font-size: 12px;
    }
    .health-bulk-request-student-email {
        display: block;
        margin-top: 2px;
        color: #94a3b8;
        font-size: 10px;
        font-weight: 600;
    }
    .health-bulk-request-student-type-label {
        color: #cbd5e1;
        font-size: 11px;
        font-weight: 800;
    }
    .health-bulk-request-student-table input[type="checkbox"] {
        accent-color: #facc15;
    }
    .health-bulk-request-student-footer {
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        margin-top: 0;
        padding-top: 10px;
        border-top: 1px solid rgba(148, 163, 184, .16);
    }
    .health-bulk-request-student-footer-copy {
        display: grid;
        gap: 2px;
    }
    .health-bulk-request-student-footer-copy strong {
        color: #e2e8f0;
        font-size: 12px;
        font-weight: 900;
    }
    .health-bulk-request-student-footer-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex: 0 0 auto;
    }
    .health-bulk-request-student-footer-actions > button {
        min-height: 38px;
        padding: 8px 16px;
        font-size: 12px;
    }
    .health-bulk-request-student-footer .health-bulk-request-modal-cancel,
    .health-bulk-request-student-footer .health-bulk-request-modal-send {
        min-width: 84px;
    }
    .health-bulk-request-student-footer .health-bulk-request-modal-send {
        min-width: 132px;
    }
    .health-bulk-request-student-footer .health-bulk-request-modal-cancel:hover,
    .health-bulk-request-student-footer .health-bulk-request-modal-cancel:focus-visible,
    .health-bulk-request-student-footer .health-bulk-request-modal-send:not(:disabled):hover,
    .health-bulk-request-student-footer .health-bulk-request-modal-send:not(:disabled):focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .14), 0 10px 20px rgba(250, 204, 21, .16);
        outline: none;
        transform: translateY(-1px);
    }
    .health-bulk-request-student-footer .health-bulk-request-modal-cancel {
        background: #1e293b;
        border-color: rgba(148, 163, 184, .32);
        color: #e2e8f0;
    }
    .health-bulk-request-student-footer .health-bulk-request-modal-send {
        min-width: 104px;
        background: #8f0012;
        border-color: #8f0012;
    }
    .health-bulk-request-student-footer .health-bulk-request-modal-send:disabled {
        cursor: not-allowed;
        opacity: .48;
        box-shadow: none;
    }

    html[data-theme="dark"] .health-bulk-request-student-card {
        background: #0f172a;
        color: #f8fafc;
        box-shadow: 0 28px 70px rgba(0, 0, 0, .48);
    }
    html[data-theme="dark"] .health-bulk-request-student-card .health-bulk-request-modal-body {
        color: #f8fafc;
    }
    html[data-theme="dark"] .health-bulk-request-student-step-heading h3,
    html[data-theme="dark"] .health-bulk-request-student-footer-copy strong {
        color: #f8fafc;
    }
    html[data-theme="dark"] .health-bulk-request-student-step-heading p,
    html[data-theme="dark"] .health-bulk-request-student-field label,
    html[data-theme="dark"] .health-bulk-request-student-filter-field label {
        color: #94a3b8;
    }
    html[data-theme="dark"] .health-bulk-request-saved-info-note {
        border-color: rgba(250, 204, 21, .2);
        background: #182334;
        color: #cbd5e1;
    }
    html[data-theme="dark"] .health-bulk-request-student-card .health-filter-custom-trigger,
    html[data-theme="dark"] .health-bulk-request-student-search,
    html[data-theme="dark"] .health-bulk-request-student-footer .health-bulk-request-modal-cancel {
        border-color: rgba(148, 163, 184, .28);
        background: #1e293b;
        color: #e2e8f0;
    }
    html[data-theme="dark"] .health-bulk-request-student-card .health-filter-custom-menu,
    html[data-theme="dark"] .health-bulk-request-student-card .health-filter-custom-option {
        border-color: rgba(148, 163, 184, .30);
        background: #111827;
        color: #e2e8f0;
    }
    html[data-theme="dark"] .health-bulk-request-student-table-wrap {
        border-color: rgba(148, 163, 184, .20);
        background: #142034;
    }
    html[data-theme="dark"] .health-bulk-request-student-table-bar,
    html[data-theme="dark"] .health-bulk-request-student-table th {
        background: #1e293b;
    }
    html[data-theme="dark"] .health-bulk-request-student-table td {
        background: #142034;
        color: #e2e8f0;
    }
    html[data-theme="dark"] .health-bulk-request-student-card .health-filter-custom-option:hover,
    html[data-theme="dark"] .health-bulk-request-student-card .health-filter-custom-option:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }
    html[data-theme="dark"] .health-bulk-request-student-card .health-filter-custom-option.is-selected {
        border-color: #70131B !important;
        background: #70131B !important;
        color: #ffffff !important;
    }
    html[data-theme="dark"] .health-bulk-request-student-select-all {
        color: #e2e8f0;
    }

    html[data-theme="light"] .health-bulk-request-student-card {
        border-color: rgba(112, 19, 27, .22);
        background: #ffffff;
        color: #1f2937;
        box-shadow: 0 28px 70px rgba(15, 23, 42, .24);
    }
    html[data-theme="light"] .health-bulk-request-student-card .health-bulk-request-modal-body {
        color: #1f2937;
    }
    html[data-theme="light"] .health-bulk-request-student-step-heading h3,
    html[data-theme="light"] .health-bulk-request-student-footer-copy strong {
        color: #1f2937;
    }
    html[data-theme="light"] .health-bulk-request-student-step-heading p,
    html[data-theme="light"] .health-bulk-request-student-field label,
    html[data-theme="light"] .health-bulk-request-student-filter-field label {
        color: #64748b;
    }
    html[data-theme="light"] .health-bulk-request-saved-info-note {
        border-color: #f1d5bd;
        background: #fff8f0;
        color: #475569;
    }
    html[data-theme="light"] .health-bulk-request-student-step-number {
        border-color: #70131B;
        background: rgba(112, 19, 27, .05);
        color: #70131B;
    }
    html[data-theme="light"] .health-bulk-request-student-card .health-filter-custom-trigger,
    html[data-theme="light"] .health-bulk-request-student-search {
        border-color: #cbd5e1;
        background: #f8fafc;
        color: #1f2937;
    }
    html[data-theme="light"] .health-bulk-request-student-card .health-filter-custom-trigger::after {
        border-color: #70131B;
    }
    html[data-theme="light"] .health-bulk-request-student-card .health-filter-custom-menu,
    html[data-theme="light"] .health-bulk-request-student-card .health-filter-custom-option {
        border-color: #cbd5e1;
        background: #ffffff;
        color: #1f2937;
    }
    html[data-theme="light"] .health-bulk-request-student-table-wrap {
        border-color: #dbe2ea;
        background: #f8fafc;
    }
    html[data-theme="light"] .health-bulk-request-student-table-bar,
    html[data-theme="light"] .health-bulk-request-student-table th {
        background: #eef2f7;
        color: #475569;
    }
    html[data-theme="light"] .health-bulk-request-student-table td {
        background: #ffffff;
        color: #334155;
        border-bottom-color: #e5e7eb;
    }
    html[data-theme="light"] .health-bulk-request-student-table-bar {
        color: #334155;
    }
    html[data-theme="light"] .health-bulk-request-student-select-all {
        color: #334155;
    }
    html[data-theme="light"] .health-bulk-request-student-select-box {
        border-color: #70131B;
    }
    html[data-theme="light"] .health-bulk-request-student-select-all.is-all-selected .health-bulk-request-student-select-box {
        border-color: #70131B;
        background: #70131B;
        color: #ffffff;
    }
    html[data-theme="light"] .health-bulk-request-student-select-all:not(.is-all-selected):hover .health-bulk-request-student-select-box,
    html[data-theme="light"] .health-bulk-request-student-select-all:not(.is-all-selected):focus-visible .health-bulk-request-student-select-box {
        border-color: #70131B;
        background: rgba(112, 19, 27, .10);
        color: #70131B;
    }
    html[data-theme="light"] .health-bulk-request-student-selected-count,
    html[data-theme="light"] .health-bulk-request-student-footer-copy span,
    html[data-theme="light"] .health-bulk-request-student-email {
        color: #64748b;
    }
    html[data-theme="light"] .health-bulk-request-student-type-label {
        color: #334155;
    }
    html[data-theme="light"] .health-bulk-request-student-table input[type="checkbox"] {
        accent-color: #70131B;
    }
    html[data-theme="light"] .health-bulk-request-student-table td strong {
        color: #111827;
    }
    html[data-theme="light"] .health-bulk-request-student-card .health-filter-custom-option:hover,
    html[data-theme="light"] .health-bulk-request-student-card .health-filter-custom-option:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }
    html[data-theme="light"] .health-bulk-request-student-card .health-filter-custom-option.is-selected {
        border-color: #70131B !important;
        background: #70131B !important;
        color: #ffffff !important;
    }
    html[data-theme="light"] .health-bulk-request-student-footer .health-bulk-request-modal-cancel {
        border-color: #cbd5e1;
        background: #ffffff;
        color: #475569;
    }
    html[data-theme="dark"] .health-bulk-request-student-footer .health-bulk-request-modal-cancel:hover,
    html[data-theme="dark"] .health-bulk-request-student-footer .health-bulk-request-modal-cancel:focus-visible,
    html[data-theme="dark"] .health-bulk-request-student-footer .health-bulk-request-modal-send:not(:disabled):hover,
    html[data-theme="dark"] .health-bulk-request-student-footer .health-bulk-request-modal-send:not(:disabled):focus-visible,
    html[data-theme="light"] .health-bulk-request-student-footer .health-bulk-request-modal-cancel:hover,
    html[data-theme="light"] .health-bulk-request-student-footer .health-bulk-request-modal-cancel:focus-visible,
    html[data-theme="light"] .health-bulk-request-student-footer .health-bulk-request-modal-send:not(:disabled):hover,
    html[data-theme="light"] .health-bulk-request-student-footer .health-bulk-request-modal-send:not(:disabled):focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }

    @media (min-width: 720px) {
        .health-bulk-request-student-form {
            grid-template-columns: minmax(0, .72fr) minmax(0, 1.28fr);
            column-gap: 18px;
            row-gap: 12px;
            align-items: start;
        }
        .health-bulk-request-student-form > .health-bulk-request-student-step {
            display: contents;
        }
        .health-bulk-request-student-form > .health-bulk-request-student-step:first-of-type > .health-bulk-request-student-step-heading {
            grid-column: 1;
            grid-row: 1;
        }
        .health-bulk-request-student-form > .health-bulk-request-student-step:first-of-type > .health-bulk-request-student-field {
            grid-column: 1;
            grid-row: 2;
        }
        .health-bulk-request-student-form > .health-bulk-request-student-selection-step > .health-bulk-request-student-step-heading {
            grid-column: 2;
            grid-row: 1;
        }
        .health-bulk-request-student-form > .health-bulk-request-student-selection-step > .health-bulk-request-student-controls {
            grid-column: 2;
            grid-row: 2;
        }
        .health-bulk-request-student-form > .health-bulk-request-student-selection-step > .health-bulk-request-student-table-wrap {
            grid-column: 1 / -1;
            grid-row: 3;
        }
        .health-bulk-request-student-form > .health-bulk-request-student-footer {
            grid-column: 1 / -1;
            grid-row: 4;
        }
    }

    #pendingApprovalInfoModal .awaiting-links-modal-close:hover,
    #pendingApprovalInfoModal .awaiting-links-modal-close:focus-visible,
    #pendingConditionalInfoModal .awaiting-links-modal-close:hover,
    #pendingConditionalInfoModal .awaiting-links-modal-close:focus-visible,
    html[data-theme="dark"] #pendingApprovalInfoModal .awaiting-links-modal-close:hover,
    html[data-theme="dark"] #pendingApprovalInfoModal .awaiting-links-modal-close:focus-visible,
    html[data-theme="dark"] #pendingConditionalInfoModal .awaiting-links-modal-close:hover,
    html[data-theme="dark"] #pendingConditionalInfoModal .awaiting-links-modal-close:focus-visible,
    body.dark-mode #pendingApprovalInfoModal .awaiting-links-modal-close:hover,
    body.dark-mode #pendingApprovalInfoModal .awaiting-links-modal-close:focus-visible,
    body.dark-mode #pendingConditionalInfoModal .awaiting-links-modal-close:hover,
    body.dark-mode #pendingConditionalInfoModal .awaiting-links-modal-close:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        background-color: #facc15 !important;
        background-image: none !important;
        color: #70131B !important;
    }

    #pendingApprovalInfoModal .awaiting-links-modal-close:hover svg,
    #pendingApprovalInfoModal .awaiting-links-modal-close:focus-visible svg,
    #pendingConditionalInfoModal .awaiting-links-modal-close:hover svg,
    #pendingConditionalInfoModal .awaiting-links-modal-close:focus-visible svg,
    html[data-theme="dark"] #pendingApprovalInfoModal .awaiting-links-modal-close:hover svg,
    html[data-theme="dark"] #pendingApprovalInfoModal .awaiting-links-modal-close:focus-visible svg,
    html[data-theme="dark"] #pendingConditionalInfoModal .awaiting-links-modal-close:hover svg,
    html[data-theme="dark"] #pendingConditionalInfoModal .awaiting-links-modal-close:focus-visible svg,
    body.dark-mode #pendingApprovalInfoModal .awaiting-links-modal-close:hover svg,
    body.dark-mode #pendingApprovalInfoModal .awaiting-links-modal-close:focus-visible svg,
    body.dark-mode #pendingConditionalInfoModal .awaiting-links-modal-close:hover svg,
    body.dark-mode #pendingConditionalInfoModal .awaiting-links-modal-close:focus-visible svg {
        color: #70131B !important;
        stroke: #70131B !important;
    }

    html[data-theme="dark"] .health-summary-modern-card.is-pending,
    html[data-theme="dark"] .health-summary-modern-card.is-compliance {
        border-color: rgba(143, 34, 48, .78) !important;
    }

    html[data-theme="dark"] .health-records-title-icon,
    html[data-theme="dark"] .health-summary-modern-card.is-approved .health-summary-modern-icon-wrap,
    html[data-theme="dark"] .health-summary-modern-card.is-condition .health-summary-modern-icon-wrap {
        background: #182334 !important;
        border: 1px solid rgba(250, 204, 21, .34) !important;
        color: #facc15 !important;
    }

    html[data-theme="dark"] .health-records-title-icon svg,
    html[data-theme="dark"] .health-summary-modern-card.is-approved .health-summary-modern-icon-wrap svg,
    html[data-theme="dark"] .health-summary-modern-card.is-condition .health-summary-modern-icon-wrap svg,
    html[data-theme="dark"] .health-records-title-icon svg *,
    html[data-theme="dark"] .health-summary-modern-card.is-approved .health-summary-modern-icon-wrap svg *,
    html[data-theme="dark"] .health-summary-modern-card.is-condition .health-summary-modern-icon-wrap svg * {
        color: #facc15 !important;
        stroke: #facc15 !important;
    }

    @media (max-width: 680px) {
        .health-bulk-request-modal {
            align-items: flex-start;
            padding: 12px;
        }
        .health-bulk-request-modal-card {
            width: 100%;
            max-height: calc(100dvh - 24px);
        }
        .health-bulk-request-modal-head,
        .health-bulk-request-modal-body {
            padding-left: 14px;
            padding-right: 14px;
        }
        .health-bulk-request-modal-table-wrap {
            max-height: 52dvh;
        }
        .health-bulk-request-student-table-scroll {
            max-height: min(220px, 30dvh);
        }
        .health-bulk-request-student-controls {
            grid-template-columns: minmax(0, 1fr);
        }
        .health-bulk-request-student-selection-heading {
            flex-wrap: wrap;
        }
        .health-bulk-request-modal-footer {
            justify-content: stretch;
        }
        .health-bulk-request-student-footer {
            align-items: stretch;
            flex-direction: column;
        }
        .health-bulk-request-student-footer-actions {
            width: 100%;
        }
        .health-bulk-request-student-footer-actions > button {
            flex: 1 1 0;
        }
    }

    #verifyApprovalModal .verify-content-section,
    #verifyApprovalModal .verify-resubmission-only-form {
        background: #f7f7f8 !important;
    }

    #verifyApprovalModal .verify-approval-meta,
    #verifyApprovalModal .verification-doc-card {
        background: #eff2f6 !important;
    }

    #verifyApprovalModal .verification-doc-card {
        border-color: #d8dde5;
    }

    #verifyApprovalModal .verify-content-section-heading .verify-section-icon {
        border: 1px solid rgba(143, 34, 48, .35);
        background: #8f2230 !important;
        color: #ffffff !important;
    }

    #verifyApprovalModal .verify-content-section-heading .verify-section-icon svg {
        color: #ffffff !important;
        stroke: #ffffff !important;
    }

    #verifyApprovalModal a.verification-doc-card > svg {
        display: none;
    }

    #verifyApprovalModal .verification-doc-preview {
        background: #ffffff;
    }

    #verifyApprovalModal .verify-resubmission-panel {
        border: 1px solid #d8dde5;
        background: #fbfbfc;
    }

    #verifyApprovalModal .verify-resubmission-toggle-row,
    #verifyApprovalModal .verify-resubmission-option,
    #verifyApprovalModal .verify-resubmission-only-form .verify-textarea-field textarea {
        border-color: #d8dde5;
        background: #ffffff;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-content-section,
    html[data-theme="dark"] #verifyApprovalModal .verify-approval-doc-wrap,
    html[data-theme="dark"] #verifyApprovalModal .verify-condition-wrap,
    html[data-theme="dark"] #verifyApprovalModal .verify-approval-review-form {
        background: #151f30 !important;
        border-color: #34445b !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-approval-meta,
    html[data-theme="dark"] #verifyApprovalModal .verification-doc-card,
    html[data-theme="dark"] #verifyApprovalModal .verify-resubmission-toggle-row,
    html[data-theme="dark"] #verifyApprovalModal .verify-resubmission-option,
    html[data-theme="dark"] #verifyApprovalModal .verify-resubmission-only-form .verify-textarea-field textarea {
        background: #1c2a3d !important;
        border-color: #3a4b63 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-resubmission-panel {
        border-color: #34445b !important;
        background: #182437 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verification-doc-preview {
        border-color: #3a4b63;
        background: #0f172a;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-condition-status-icon,
    html[data-theme="dark"] #verifyApprovalModal .verification-doc-status-icon {
        color: #ffffff !important;
    }

    #verifyApprovalModal .verification-doc-open {
        background: transparent !important;
        border-color: #8f2230 !important;
        color: #8f2230 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verification-doc-open {
        background: transparent !important;
        border-color: #b44a58 !important;
        color: #fecdd3 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-condition-item.is-no-condition {
        border-color: #34445b !important;
        background: #182437 !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-condition-item.is-no-condition > span:not(.verify-condition-status-icon),
    html[data-theme="dark"] #verifyApprovalModal .verify-condition-item.is-no-condition strong {
        color: #e2e8f0 !important;
    }

    #verifyApprovalModal .verify-approval-modal-close:hover,
    #verifyApprovalModal .verify-approval-modal-close:focus-visible {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #70131b !important;
    }

    #verifyApprovalModal .verify-approval-modal-close:hover svg,
    #verifyApprovalModal .verify-approval-modal-close:focus-visible svg {
        color: #70131b !important;
        stroke: #70131b !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-approval-modal-close:hover,
    html[data-theme="dark"] #verifyApprovalModal .verify-approval-modal-close:focus-visible {
        background: #facc15 !important;
        background-image: none !important;
        border-color: #facc15 !important;
        color: #70131b !important;
    }

    html[data-theme="dark"] #verifyApprovalModal .verify-approval-modal-close:hover svg,
    html[data-theme="dark"] #verifyApprovalModal .verify-approval-modal-close:focus-visible svg {
        color: #70131b !important;
        stroke: #70131b !important;
    }

    #verifyApprovalModal .verification-doc-card.is-missing {
        align-items: center;
        justify-content: center;
        text-align: center;
    }

    #verifyApprovalModal .verification-doc-card.is-missing > svg {
        align-self: center;
        margin: 0 !important;
    }

    #verifyApprovalModal .verification-doc-card.is-missing .verification-doc-status {
        justify-content: center;
    }

    #verifyApprovalModal .verify-assessment-dropdown.is-direct-review .verify-assessment-trigger svg {
        display: none;
    }

    .health-record-confirm-overlay {
        position: fixed;
        inset: 0;
        z-index: 2400;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 18px;
        background: rgba(15, 23, 42, .66);
        backdrop-filter: blur(5px);
    }

    .health-record-confirm-overlay.is-open { display: flex; }

    .health-record-confirm-card {
        width: min(430px, 100%);
        border: 1px solid rgba(112, 19, 27, .20);
        border-radius: 16px;
        background: #ffffff;
        padding: 26px;
        text-align: center;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .32);
    }

    .health-record-confirm-icon {
        width: 64px;
        height: 64px;
        display: grid;
        place-items: center;
        margin: 0 auto 16px;
        border-radius: 50%;
        background: #fff7d6;
        color: #70131b;
    }

    .health-record-confirm-icon svg { width: 30px; height: 30px; }
    .health-record-confirm-title { display: block; color: #111827; font-size: 19px; font-weight: 800; }
    .health-record-confirm-copy { margin: 8px 0 22px; color: #475569; font-size: 14px; line-height: 1.5; }

    .health-record-confirm-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }

    .health-record-confirm-actions button {
        min-height: 46px;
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

    .health-record-confirm-actions button:last-child {
        border-color: #70131b;
        background: #70131b;
        color: #ffffff;
    }

    .health-record-confirm-actions button:hover,
    .health-record-confirm-actions button:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        outline: none;
        transform: translateY(-1px);
    }

    html[data-theme="dark"] .health-record-confirm-card { border-color: rgba(250, 204, 21, .24); background: #111827; }
    html[data-theme="dark"] .health-record-confirm-title { color: #f8fafc; }
    html[data-theme="dark"] .health-record-confirm-copy { color: #cbd5e1; }
    html[data-theme="dark"] .health-record-confirm-actions button:first-child { border-color: #475569; background: #1e293b; color: #e2e8f0; }
    html[data-theme="dark"] .health-record-confirm-actions button:last-child { border-color: #9f1239; background: #9f1239; color: #ffffff; }
    html[data-theme="dark"] .health-record-confirm-actions button:hover,
    html[data-theme="dark"] .health-record-confirm-actions button:focus-visible { border-color: #facc15; background: #facc15; color: #70131b; }

    .main .health-summary-card #healthTable .health-record-actions-cell { text-align: center; }
    .main .health-summary-card #healthTable .health-record-verified-date { color: #94a3b8; font-size: 12px; }
    .main .health-summary-card #healthTable .health-record-empty-cell { text-align: center; padding: 40px; color: #94a3b8; }
    .main .health-summary-card > .readonly-modal-pagination a.readonly-pagination-btn.readonly-pagination-link {
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    #pendingApprovalInfoModal.health-record-status-modal,
    #pendingConditionalInfoModal.health-record-status-modal {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 1000;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }
    #pendingApprovalInfoModal .awaiting-links-modal-shell.health-record-status-modal-shell,
    #pendingConditionalInfoModal .awaiting-links-modal-shell.health-record-status-modal-shell { max-width: 980px; }
    .main #healthFilterModal .health-filter-btn.health-filter-apply { color: #ffffff !important; }

</style>
@endpush

@section('content')
    @php
        $role = \App\Models\User::normalizeRole(optional(auth()->user())->user_role ?? '');
        $basePrefix = $role === \App\Models\User::ROLE_ADMIN ? '/assistant' : '/admin';
        $canSignHealth = $role === \App\Models\User::ROLE_SUPERADMIN;
        $canRequestNewHealthForm = optional(auth()->user())->canAccessPermission('health_records.request_health_form') ?? false;
        $canReviewHealthDocuments = optional(auth()->user())->canAccessPermission('health_records.review_documents') ?? false;
        $canRequestHealthResubmission = optional(auth()->user())->canAccessPermission('health_records.request_resubmission') ?? false;
        $highlightHealthId = trim((string) request()->query('highlight_health', ''));
        $walkinReviewRouteName = $role === \App\Models\User::ROLE_ADMIN ? 'assistant.walkin.index' : 'walkin.index';
        $canViewWalkin = optional(auth()->user())->canAccessPermission('walkin.view') ?? false;
        $canEncodeApplicantInWalkin = optional(auth()->user())->canAccessPermission('walkin.encode_assessment') ?? false;
        $canReviewApplicantInWalkin = optional(auth()->user())->canAccessPermission('walkin.review_submission') ?? false;
        $canLookupEmployeeInWalkin = optional(auth()->user())->canAccessPermission('walkin.employee_lookup') ?? false;
        $walkinReviewUrlFor = static function ($reference, bool $isEmployee = false, string $workflow = 'final_review') use (
            $canViewWalkin,
            $canEncodeApplicantInWalkin,
            $canReviewApplicantInWalkin,
            $canLookupEmployeeInWalkin,
            $walkinReviewRouteName
        ): string {
            $reference = trim((string) $reference);
            $workflow = $workflow === 'encode' ? 'encode' : 'final_review';
            $canOpenLookup = $isEmployee
                ? $canLookupEmployeeInWalkin
                : ($workflow === 'encode' ? $canEncodeApplicantInWalkin : $canReviewApplicantInWalkin);
            if (!$canViewWalkin || !$canOpenLookup || $reference === '' || $reference === '-') {
                return '';
            }

            $parameters = [
                'review_reference' => $reference,
                'review_type' => $isEmployee ? 'employee' : 'applicant',
            ];
            if (!$isEmployee) {
                $parameters['review_workflow'] = $workflow;
            }

            return route($walkinReviewRouteName, $parameters);
        };
    @endphp

    @php
        $healthSummaryStats = [
            'total' => $records->count(),
            'with_conditions' => $issuedWithConditions ?? 0,
            'pending_approval' => 0,
            'pending_conditional' => 0,
        ];
        $pendingApprovalRecordIds = [];
        $pendingConditionalRecordIds = [];

        $resolveHealthRecordUserType = static fn ($record) =>
            \App\Support\HealthRecordIdentityResolver::userType($record);

        $resolveHealthRecordIdentifier = function ($record) use ($resolveHealthRecordUserType) {
            $user = optional($record->user);
            $userType = strtolower(trim((string) $resolveHealthRecordUserType($record)));
            $dependentProfile = optional($user)->dependentProfile;
            $isDisplayableStudentNumber = static function ($value): bool {
                return preg_match('/^\d{4}-\d{5}-[A-Za-z]{2}-\d+$/', trim((string) $value)) === 1;
            };
            $firstIdentifier = static function (array $values): string {
                foreach ($values as $value) {
                    $value = trim((string) $value);
                    if ($value !== '') {
                        return $value;
                    }
                }

                return '-';
            };

            if (in_array($userType, ['faculty', 'admin', 'employee', 'staff'], true)) {
                $employeeNumber = \App\Support\HealthRecordIdentityResolver::employeeNumber($record);

                return [
                    'label' => 'Employee Number',
                    'value' => $employeeNumber ?? '-',
                ];
            }

            if (in_array($userType, ['guest', 'dependent'], true)) {
                return [
                    'label' => 'ID Number',
                    'value' => $firstIdentifier([
                        optional($dependentProfile)->id_number,
                        $record->id_number,
                        $record->student_number,
                        $user->student_number,
                        $record->reference_number,
                    ]),
                ];
            }

            if ($userType === 'student') {
                $studentNumber = collect([
                    $record->student_number,
                    $user->student_number,
                ])->first($isDisplayableStudentNumber);

                return [
                    'label' => 'Student Number',
                    'value' => $studentNumber !== null ? trim((string) $studentNumber) : '-',
                ];
            }

            if ($userType === 'transferee') {
                return [
                    'label' => 'SIS Reference Number',
                    'value' => $firstIdentifier([
                        $record->sis_reference_number,
                        $user->sis_reference_number,
                    ]),
                ];
            }

            $applicantReference = collect([
                $record->reference_number,
                $record->student_number,
                $user->student_number,
                $user->reference_number,
            ])->map(static fn ($value) => trim((string) $value))
                ->first(static fn ($value) => $value !== '' && !\Illuminate\Support\Str::startsWith(strtoupper($value), 'CLN-'));

            return [
                'label' => 'Reference Number',
                'value' => $applicantReference ?: '-',
            ];
        };

        foreach ($records as $summaryRecord) {
            $summaryRecordSource = (string) ($summaryRecord->record_source ?? 'health');
            $summaryRecordKey = (string) ($summaryRecord->record_key ?? ($summaryRecordSource . ':' . $summaryRecord->id));
            $summaryStatus = trim((string) ($summaryRecord->clearance_status ?? ''));
            if (strcasecmp($summaryStatus, 'Withdrawn') === 0) {
                continue;
            }
            $summaryHasApprovedHealthForm = $summaryRecordSource === 'health'
                && filled(optional($summaryRecord->latestApprovedHealthFormSubmission)->approved_at)
                && !filled($summaryRecord->clearance_revoked_at ?? null)
                && !in_array($summaryRecord->pullout_status ?? null, [
                    \App\Models\HealthProfile::PULLOUT_PENDING,
                    \App\Models\HealthProfile::PULLOUT_COMPLETED,
                ], true);
            $summaryIsApproved = in_array($summaryStatus, ['Issued', 'Fully Cleared'], true)
                || $summaryHasApprovedHealthForm;
            $summaryIsRevokedPending = $summaryRecordSource === 'health'
                && filled($summaryRecord->clearance_revoked_at ?? null)
                && in_array($summaryStatus, ['Pending', 'For Verification'], true);
            $summaryIsConditional = !$summaryIsApproved && !$summaryIsRevokedPending && (
                in_array($summaryStatus, ['Pending/Conditional', 'Pending Resubmission', 'Rejected'], true)
                || trim((string) ($summaryRecord->pending_reason ?? '')) !== ''
                || trim((string) ($summaryRecord->medical_condition_remarks ?? '')) !== ''
            );

            if (!$summaryIsApproved && !$summaryIsConditional && in_array($summaryStatus, ['Pending', 'For Verification', ''], true)
                && $summaryRecord->pending_approval_eligible === true) {
                $healthSummaryStats['pending_approval']++;
                $pendingApprovalRecordIds[] = $summaryRecordKey;
            }

            if ($summaryIsConditional) {
                $healthSummaryStats['pending_conditional']++;
                $pendingConditionalRecordIds[] = $summaryRecordKey;
            }
        }

        $healthSummaryStats['total_approved'] = $issuedUserCount ?? $healthProfileSummaryRecords->total();
        $latestApprovedAt = $issuedLatestApprovedAt ?? $records
            ->filter(function ($summaryRecord) {
                return in_array(trim((string) ($summaryRecord->clearance_status ?? '')), ['Issued', 'Fully Cleared'], true)
                    && filled($summaryRecord->verified_at);
            })
            ->max('verified_at');
        $latestApprovedAt = $latestApprovedAt ? \Carbon\Carbon::parse($latestApprovedAt) : null;
        $formatHealthCourseCode = function ($courseName, $courseCode = '') {
            $courseCode = strtoupper(trim((string) $courseCode));
            if ($courseCode !== '') {
                return $courseCode;
            }

            $courseName = trim((string) $courseName);
            if ($courseName === '') {
                return '';
            }

            $words = preg_split('/\s+/', preg_replace('/[^A-Za-z0-9\s]/', ' ', $courseName)) ?: [];
            $stopWords = ['of', 'in', 'and', 'the', 'major'];
            $code = collect($words)
                ->map(fn ($word) => strtolower(trim((string) $word)))
                ->filter(fn ($word) => $word !== '' && !in_array($word, $stopWords, true))
                ->map(fn ($word) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($word, 0, 1)))
                ->implode('');

            return $code !== '' ? $code : $courseName;
        };
        $formatHealthYear = function ($year) {
            $year = trim((string) $year);
            if ($year === '') {
                return '';
            }

            if (preg_match('/[1-4]/', $year, $matches)) {
                return $matches[0];
            }

            return $year;
        };
        $formatHealthCourseYearSection = function ($courseName, $courseCode = '', $year = '', $section = '') use ($formatHealthCourseCode, $formatHealthYear) {
            $rawCourseName = trim((string) $courseName);
            $year = $formatHealthYear($year);
            $section = trim((string) $section);

            // Preserve academic suffixes when older records stored them in the course text.
            if (($year === '' || $section === '') && preg_match('/^(.*?)\s+([1-4])(?:\s*[-\/]\s*([A-Za-z0-9][A-Za-z0-9._-]*))?$/', $rawCourseName, $matches)) {
                $parsedCourseName = trim((string) ($matches[1] ?? ''));
                if ($parsedCourseName !== '') {
                    $courseName = $parsedCourseName;
                    $year = $year !== '' ? $year : $formatHealthYear($matches[2] ?? '');
                    $section = $section !== '' ? $section : trim((string) ($matches[3] ?? ''));
                }
            }

            $code = $formatHealthCourseCode($courseName, $courseCode);
            if (preg_replace('/[^A-Z0-9]/', '', strtoupper($code)) === 'BSEDENGLISH') {
                $code = 'BSED-ENG';
            }
            $suffix = trim($year . ($section !== '' ? ' - ' . $section : ''));
            $display = trim($code . ($suffix !== '' ? ' ' . $suffix : ''));

            return $display !== '' ? $display : trim((string) $courseName);
        };
    @endphp

    <section class="health-records-overview">
        <div class="health-records-overview-head">
            <div class="health-records-title-block">
                <span class="health-records-title-icon"><x-outline-icon name="document-text" /></span>
                <div class="health-records-title-copy">
                    <h2>Health Records</h2>
                    <p>View approved medical clearances and student health profiles.</p>
                </div>
            </div>
            <div class="health-records-last-updated">
                <span class="health-records-last-updated-icon"><x-outline-icon name="clock" /></span>
                <div>
                    <span>Last Updated</span>
                    <strong>
                        @if($latestApprovedAt)
                            {{ $latestApprovedAt->format('M d, Y') }}<br>{{ $latestApprovedAt->format('g:i A') }}
                        @else
                            N/A
                        @endif
                    </strong>
                </div>
            </div>
        </div>

        <div class="health-summary-modern-container">
            <div class="health-summary-modern-card is-approved">
                <span class="health-summary-modern-icon-wrap"><x-outline-icon name="check" /></span>
                <div class="health-summary-modern-copy">
                    <span class="health-summary-modern-label">Total Approved</span>
                    <span class="health-summary-modern-count" data-health-record-stat="total_approved">{{ $healthSummaryStats['total_approved'] }}</span>
                    <span class="health-summary-modern-note">Issued clearances</span>
                </div>
            </div>
            <div class="health-summary-modern-card is-condition">
                <span class="health-summary-modern-icon-wrap">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M20.8 5.8c-1.7-2-4.7-2.1-6.5-.3L12 7.8 9.7 5.5C7.9 3.7 4.9 3.8 3.2 5.8c-1.6 1.9-1.4 4.8.4 6.6L12 20.5l8.4-8.1c1.8-1.8 2-4.7.4-6.6Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                    </svg>
                </span>
                <div class="health-summary-modern-copy">
                    <span class="health-summary-modern-label">With Medical Conditions</span>
                    <span class="health-summary-modern-count" data-health-record-stat="with_conditions">{{ $healthSummaryStats['with_conditions'] }}</span>
                    <span class="health-summary-modern-note">Approved records</span>
                </div>
            </div>
            <button type="button" class="health-summary-modern-card health-summary-info-btn is-pending is-clickable" id="pendingApprovalInfoBtn">
                <span class="health-summary-modern-icon-wrap">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M7 4h7l4 4v12H7V4z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                        <path d="M14 4v4h4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M9.5 14l2 2 4-5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <div class="health-summary-modern-copy">
                    <span class="health-summary-modern-label">Pending Approval</span>
                    <span class="health-summary-modern-count" data-health-record-stat="pending_approval">{{ $healthSummaryStats['pending_approval'] }}</span>
                    <span class="health-summary-modern-note">Click to view</span>
                </div>
                <span class="health-summary-modern-arrow">&rarr;</span>
            </button>
            <button type="button" class="health-summary-modern-card health-summary-info-btn is-compliance is-clickable" id="pendingConditionalInfoBtn">
                <span class="health-summary-modern-icon-wrap"><x-outline-icon name="exclamation-triangle" /></span>
                <div class="health-summary-modern-copy">
                    <span class="health-summary-modern-label">Pending Compliance</span>
                    <span class="health-summary-modern-count" data-health-record-stat="pending_conditional">{{ $healthSummaryStats['pending_conditional'] }}</span>
                    <span class="health-summary-modern-note">Click to view</span>
                </div>
                <span class="health-summary-modern-arrow">&rarr;</span>
            </button>
        </div>
    </section>

    {{-- Main Table Card --}}
<div class="card health-summary-card">
    <div class="health-table-head">
        <div class="health-table-title">Issued Medical Clearance</div>
        <div class="health-table-tools">
            <form method="GET" action="{{ url()->current() }}" class="health-records-search-shell is-open" id="healthRecordsSearchShell">
                <div class="health-records-search-wrap">
                    <input
                        type="text"
                        id="recordSearch"
                        value=""
                        class="health-records-search"
                        placeholder="Search records..."
                        autocomplete="off"
                    >
                </div>
            </form>
            <div class="health-table-action-group">
                <button type="button" class="health-records-search-submit" id="healthRecordsOverviewFilterBtn" aria-expanded="false" aria-controls="healthFilterModal">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 0 1-.659 1.591l-5.432 5.432a2.25 2.25 0 0 0-.659 1.591v2.927a2.25 2.25 0 0 1-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 0 0-.659-1.591L3.659 7.409A2.25 2.25 0 0 1 3 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0 1 12 3Z" />
                    </svg>
                    <span>Filter</span>
                </button>
                @if ($canRequestNewHealthForm && in_array(strtolower((string) ($userTypeFilter ?? '')), ['student', 'faculty', 'admin'], true))
                    <div class="health-more-actions" id="healthMoreActions">
                        <button
                            type="button"
                            class="health-more-actions-toggle"
                            id="healthMoreActionsToggle"
                            aria-label="Open health record actions"
                            aria-haspopup="menu"
                            aria-expanded="false"
                            aria-controls="healthMoreActionsMenu"
                        >
                            <svg class="health-more-actions-dots" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
                                <circle cx="12" cy="5" r="1.8" fill="#ffffff" />
                                <circle cx="12" cy="12" r="1.8" fill="#ffffff" />
                                <circle cx="12" cy="19" r="1.8" fill="#ffffff" />
                            </svg>
                        </button>
                        <div class="health-more-actions-menu" id="healthMoreActionsMenu" role="menu" aria-hidden="true">
                            <button type="button" class="health-more-actions-item" id="healthBulkRequestOpen" role="menuitem">
                                <span>{{ strtolower((string) ($userTypeFilter ?? '')) === 'student' ? 'Request New Health Form' : 'Start New Health Assessment' }}</span>
                                <span aria-hidden="true">+</span>
                            </button>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="health-table-scroll">
    <table id="healthTable">
        <thead>
            <tr>
                <th>Full Name</th>
                <th>User Type</th>
                <th>Course / Yr / Sec / Office</th>
                <th>Medical Condition</th>
                <th>Clearance Status</th>
                <th>Approved At</th>
                <th class="health-record-actions-cell">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($healthProfileSummaryRecords as $record)
                @php
                    $recordSource = (string) ($record->record_source ?? 'health');
                    $recordIsEmployee = in_array($recordSource, ['employee', 'staff'], true);
                    $hasClinicRequirements = filled($record->medical_certificate)
                        && filled($record->chest_xray_result)
                        && filled($record->student_photo);
                    $recordStatus = trim((string) ($record->clearance_status ?? ''));
                    $recordStatusNormalized = strtolower($recordStatus);
                    $recordIsApproved = in_array($recordStatusNormalized, ['issued', 'fully cleared'], true);
                    $recordIsWithdrawn = strcasecmp($recordStatus, 'Withdrawn') === 0;
                    $recordPulloutStatus = $recordIsEmployee ? '' : trim((string) ($record->pullout_status ?? ''));
                    $recordIsRevokedPending = $recordSource === 'health'
                        && filled($record->clearance_revoked_at ?? null)
                        && in_array($recordStatus, ['Pending', 'For Verification'], true);
                    $isConditional = !$recordIsWithdrawn && !in_array($recordStatus, ['Issued', 'Fully Cleared'], true)
                        && !$recordIsRevokedPending && (
                        in_array($recordStatus, ['Pending/Conditional', 'Rejected'], true)
                        || trim((string) ($record->pending_reason ?? '')) !== ''
                        || trim((string) ($record->medical_condition_remarks ?? '')) !== ''
                    );
                    $healthTabState = $recordIsWithdrawn
                        ? 'withdrawn'
                        : ($isConditional
                            ? 'pending_conditional'
                            : (in_array($recordStatus, ['Pending', 'For Verification', ''], true) ? 'pending_approval' : 'cleared'));
                    $recordCourseName = trim((string) ($record->course_college ?: optional($record->user)->course ?: ''));
                    $recordCourseDisplay = $formatHealthCourseYearSection(
                        $recordCourseName,
                        $record->course_code ?? '',
                        optional($record->user)->year,
                        optional($record->user)->section
                    );
                    $recordUserType = $resolveHealthRecordUserType($record);
                    $recordUser = $record->user;
                    $recordUserTypeKey = strtolower(trim((string) $recordUserType));
                    $recordTableAffiliation = match ($recordUserTypeKey) {
                        'admin' => trim((string) ($record->office ?: $record->course_college ?: '')) ?: 'Office not recorded',
                        'faculty' => 'Faculty',
                        default => $recordCourseDisplay !== '' ? $recordCourseDisplay : '-',
                    };
                    $recordUsesApplicantReviewWorkflow = !$recordIsEmployee && (
                        in_array($recordUserTypeKey, ['applicant', 'transferee'], true)
                        || strtolower(trim((string) optional($recordUser)->account_type)) === 'applicant'
                        || strtolower(trim((string) optional($recordUser)->applicant_type)) === 'transferee'
                    );
                    $recordIsRegularStudent = !$recordIsEmployee
                        && !$recordUsesApplicantReviewWorkflow
                        && app(\App\Services\HealthRecordCategoryFilter::class)->isRegularStudentReview($record);
                    $recordIdentifier = $resolveHealthRecordIdentifier($record);
                    $recordFirstName = trim((string) optional($recordUser)->first_name);
                    $recordMiddleName = trim((string) optional($recordUser)->middle_name);
                    $recordLastName = trim((string) optional($recordUser)->last_name);
                    $recordMiddleInitial = $recordMiddleName !== ''
                        ? \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($recordMiddleName, 0, 1)) . '.'
                        : '';
                    $recordGivenName = trim(implode(' ', array_filter([$recordFirstName, $recordMiddleInitial])));
                    $recordFamilyName = $recordLastName !== ''
                        ? $recordLastName
                        : trim((string) optional($recordUser)->name);
                    $recordIsLocalOnly = $recordIsEmployee
                        || in_array($recordUserTypeKey, ['student', 'faculty', 'admin', 'dependent', 'guest'], true);
                    $puptasStatusRaw = strtolower(trim((string) ($record->puptas_sync_status ?? '')));
                    $puptasReference = strtoupper(trim((string) ($record->reference_number ?: $record->student_number ?: optional($record->user)->student_number)));
                    $isLocalPuptasReference = $puptasReference === ''
                        || \Illuminate\Support\Str::startsWith($puptasReference, ['CLN-', 'LOC-', 'TEST-LOCAL']);
                    if ($puptasStatusRaw === '' && $isLocalPuptasReference) {
                        $puptasStatusRaw = 'not_applicable';
                    }
                    if ($recordIsLocalOnly && in_array($recordStatus, ['Issued', 'Fully Cleared'], true)) {
                        $puptasStatusRaw = 'local_record';
                    }
                    $puptasStatusLabel = match ($puptasStatusRaw) {
                        'synced' => 'Synced',
                        'local_record' => 'Issued',
                        'failed' => 'Failed',
                        'syncing' => 'Syncing',
                        'pending' => 'Pending',
                        'not_applicable' => 'N/A',
                        'missing_reference_number' => 'Missing Ref',
                        default => 'Not Synced',
                    };
                    $puptasStatusClass = match ($puptasStatusRaw) {
                        'synced', 'local_record' => 'issued',
                        'failed', 'missing_reference_number' => 'review',
                        'syncing', 'pending' => 'pending',
                        'not_applicable' => 'submitted',
                        default => 'pending',
                    };
                    $recordPayload = [
                        'id' => $record->id,
                        'record_type' => $recordIsEmployee ? 'employee' : strtolower((string) $recordUserType),
                        'applicant_review_workflow' => $recordUsesApplicantReviewWorkflow,
                        'is_regular_student' => $recordIsRegularStudent,
                        'name' => optional($record->user)->name ?: '-',
                        'email' => optional($record->user)->email ?: '-',
                        'reference_number' => $recordIdentifier['value'] ?? '-',
                        'reference_label' => $recordIdentifier['label'] ?? 'Reference Number',
                        'student_id' => $record->student_id ?: optional($record->user)->student_id ?: '-',
                        'student_number' => $recordIdentifier['value'] ?? '-',
                        'course' => $recordCourseDisplay !== '' ? $recordCourseDisplay : '-',
                        'status' => $recordPulloutStatus === \App\Models\HealthProfile::PULLOUT_PENDING
                            ? 'Pullout Pending'
                            : ($recordPulloutStatus === \App\Models\HealthProfile::PULLOUT_COMPLETED
                                ? 'Pulled Out'
                                : ($recordStatus ?: 'For Verification')),
                        'clearance_status' => $recordStatus,
                        'withdraw_allowed' => !$recordIsWithdrawn && !$recordIsApproved,
                        'withdraw_disabled_reason' => $recordIsWithdrawn
                            ? 'This record is already marked as withdrawn.'
                            : ($recordIsApproved ? 'Approved records cannot be marked as withdrawn here.' : ''),
                        'pending_reason' => $record->pending_reason ?: '',
                        'medical_condition_remarks' => $record->medical_condition_remarks ?: '',
                        'physical_assessment_status' => $record->physical_assessment_status ?: 'Not Yet Conducted',
                        'documents_valid' => (bool) $record->documents_valid,
                        'approve_url' => $recordIsEmployee ? '' : route('admin.update_clearance', $record->id),
                        'correction_submission_id' => (int) $record->pending_approval_submission_id,
                        'correction_url' => $canRequestHealthResubmission
                            ? route('admin.health_records.return_for_correction', ['type' => $recordIsEmployee ? 'employee' : 'student', 'profile' => $record->id]) : '',
                        'resubmission_url' => $recordIsEmployee
                            ? route('admin.employee_health_profile.request_resubmission', $record->id)
                            : route('admin.health_profile.request_resubmission', $record->id),
                        'withdraw_url' => $canRequestHealthResubmission
                            ? ($recordIsEmployee
                                ? route('admin.employee_health_profile.withdraw', $record->id)
                                : route('admin.health_profile.withdraw', $record->id))
                            : '',
                        'walkin_url' => $walkinReviewUrlFor($recordIdentifier['value'] ?? '', !$recordUsesApplicantReviewWorkflow),
                        'walkin_encode_url' => $recordUsesApplicantReviewWorkflow
                            ? $walkinReviewUrlFor($recordIdentifier['value'] ?? '', false, 'encode')
                            : '',
                        'documents' => [
                            [
                                'title' => '2x2 Photo',
                                'url' => $record->student_photo ? ($recordIsEmployee ? route('walkin.employeeDocument', [
                                    'employeeProfile' => $record->id,
                                    'document' => 'student_photo',
                                ]) : route('walkin.document', [
                                    'healthProfile' => $record->id,
                                    'document' => 'student_photo',
                                ])) : '',
                                'meta' => [
                                    'Guideline' => 'Formal white-background photo.',
                                ],
                            ],
                            [
                                'title' => 'Health Information Form',
                                'url' => $recordIsEmployee ? route('walkin.employeeHealthForm', [
                                    'employeeProfile' => $record->id,
                                    'fresh' => 1,
                                ]) : route('walkin.healthForm', [
                                    'healthProfile' => $record->id,
                                ]),
                                'meta' => [
                                    'Type' => 'Official health form layout',
                                ],
                            ],
                            [
                                'title' => 'Medical Certificate',
                                'url' => $record->medical_certificate ? ($recordIsEmployee ? route('walkin.employeeDocument', [
                                    'employeeProfile' => $record->id,
                                    'document' => 'medical_certificate',
                                ]) : route('walkin.document', [
                                    'healthProfile' => $record->id,
                                    'document' => 'medical_certificate',
                                ])) : '',
                                'meta' => [
                                    'Doctor' => $record->doctor_name ?: '-',
                                    'Certificate Date' => optional($record->med_cert_date)->format('M d, Y') ?: '-',
                                    'Findings' => $record->med_cert_findings ?: '-',
                                ],
                            ],
                            [
                                'title' => 'Chest X-ray Result',
                                'url' => $record->chest_xray_result ? ($recordIsEmployee ? route('walkin.employeeDocument', [
                                    'employeeProfile' => $record->id,
                                    'document' => 'chest_xray_result',
                                ]) : route('walkin.document', [
                                    'healthProfile' => $record->id,
                                    'document' => 'chest_xray_result',
                                ])) : '',
                                'meta' => [
                                    'Exam Date' => optional($record->xray_date)->format('M d, Y') ?: '-',
                                    'Findings' => $record->xray_findings ?: '-',
                                ],
                            ],
                            [
                                'title' => 'Health Declaration',
                                'url' => $record->health_declaration ? ($recordIsEmployee ? route('walkin.employeeDocument', [
                                    'employeeProfile' => $record->id,
                                    'document' => 'health_declaration',
                                ]) : route('walkin.document', [
                                    'healthProfile' => $record->id,
                                    'document' => 'health_declaration',
                                ])) : '',
                                'meta' => [
                                    'Status' => $record->health_declaration ? 'Uploaded' : 'Missing / Not yet uploaded',
                                ],
                            ],
                        ],
                    ];
                @endphp
                <tr
                    data-health-row
                    data-health-id="{{ $record->id }}"
                    data-health-tab="{{ $healthTabState }}"
                    data-health-condition="{{ $record->hasMedicalCondition() ? 'with_conditions' : 'none' }}"
                    data-record-payload="{{ json_encode($recordPayload) }}"
                    data-view-url="{{ (!$recordIsEmployee && in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true)) ? route('admin.show_health', $record->id) : '' }}"
                    title="{{ (!$recordIsEmployee && in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true)) ? 'Click to view' : '' }}"
                    class="{{ implode(' ', array_filter([
                        $highlightHealthId !== '' && $highlightHealthId === (string) $record->id ? 'health-highlight-row' : '',
                        (!$recordIsEmployee && in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true)) ? 'health-row-clickable' : '',
                    ])) }}"
                >
                    <td>
                        <div class="student-name health-record-name">
                            <span class="health-record-name-last">{{ $recordFamilyName !== '' ? $recordFamilyName : '-' }}</span>
                            @if($recordGivenName !== '')
                                <span class="health-record-name-given">{{ $recordGivenName }}</span>
                            @endif
                        </div>
                    </td>
                    <td>
                        <span class="status {{ $recordUserType === 'Student' ? 'issued' : 'submitted' }}">{{ $recordUserType }}</span>
                    </td>
                    <td>{{ $recordTableAffiliation }}</td>
                    
                    {{-- Column 1: Medical Condition Status --}}
                    <td>
                        @if($record->hasMedicalCondition())
                            <span class="status review">With Condition</span>
                        @else
                            <span class="status submitted">No Condition</span>
                        @endif
                    </td>

                    {{-- Column 2: Clearance Issuance Status --}}
                    <td>
                        @if($recordPulloutStatus === \App\Models\HealthProfile::PULLOUT_PENDING)
                            <span class="status pending">Pullout Pending</span>
                        @elseif($recordPulloutStatus === \App\Models\HealthProfile::PULLOUT_COMPLETED)
                            <span class="status review">Pulled Out</span>
                        @elseif(in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true))
                            @if($recordIsLocalOnly || $puptasStatusRaw === 'synced')
                                <span class="status issued"><i class="fas fa-check-circle me-1"></i> Issued</span>
                            @else
                                <span class="status pending">Not Sync</span>
                            @endif
                        @elseif($record->clearance_status == 'Pending/Conditional')
                            <span class="status review">Pending/Conditional</span>
                        @elseif($record->clearance_status == 'Rejected')
                            <span class="status review">Rejected</span>
                        @elseif(in_array($record->clearance_status, ['Pending', 'For Verification'], true))
                            <span class="status pending">For Verification</span>
                        @else
                            <span class="status submitted">Not Processed</span>
                        @endif
                    </td>

                    <td class="health-record-verified-date">
                        {{ $record->verified_at ? \Carbon\Carbon::parse($record->verified_at)->format('M d, Y g:i A') : '-' }}
                    </td>

                            <td class="health-record-actions-cell">
                                <div class="d-flex justify-content-center">
                                    @if($recordIsEmployee)
                                <a href="{{ route('admin.employee_health_profile.show', $record->id) }}" class="btn-action btn-view">
                                    <x-outline-icon name="eye" />
                                    <span>View</span>
                                </a>
                            @else
                                <a href="{{ route('admin.show_health', $record->id) }}" class="btn-action btn-view">
                                    <x-outline-icon name="eye" />
                                    <span>View</span>
                                </a>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="health-record-empty-cell">No issued health profiles found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
    </div>
    @if($healthProfileSummaryRecords->total() > 0)
        @php
            $issuedCurrentPage = $healthProfileSummaryRecords->currentPage();
            $issuedLastPage = $healthProfileSummaryRecords->lastPage();
            $issuedPageStart = max(1, min($issuedCurrentPage - 2, $issuedLastPage - 4));
            $issuedPageEnd = min($issuedLastPage, $issuedPageStart + 4);
            $issuedPages = collect(range($issuedPageStart, $issuedPageEnd));
            $issuedPerPageOptions = [
                '20' => '20 per page',
                '40' => '40 per page',
                '80' => '80 per page',
                '100' => '100 per page',
                'all' => 'Show all',
            ];
        @endphp
        <div class="readonly-modal-pagination is-visible" aria-label="Issued medical clearance pagination">
            <span class="readonly-pagination-summary">
                Showing {{ $healthProfileSummaryRecords->firstItem() }} to {{ $healthProfileSummaryRecords->lastItem() }} of {{ $healthProfileSummaryRecords->total() }} records
            </span>
            <div class="readonly-pagination-actions">
                @if($healthProfileSummaryRecords->onFirstPage())
                    <button type="button" class="readonly-pagination-btn" disabled aria-label="Previous page">&larr;</button>
                @else
                    <a class="readonly-pagination-btn readonly-pagination-link" href="{{ $healthProfileSummaryRecords->previousPageUrl() }}" aria-label="Previous page">&larr;</a>
                @endif

                @foreach($issuedPages as $page)
                    @if($page === $issuedCurrentPage)
                        <button type="button" class="readonly-pagination-btn is-active" disabled>{{ $page }}</button>
                    @else
                        <a class="readonly-pagination-btn readonly-pagination-link" href="{{ $healthProfileSummaryRecords->url($page) }}">{{ $page }}</a>
                    @endif
                @endforeach

                @if($healthProfileSummaryRecords->hasMorePages())
                    <a class="readonly-pagination-btn" href="{{ $healthProfileSummaryRecords->nextPageUrl() }}" aria-label="Next page">&rarr;</a>
                @else
                    <button type="button" class="readonly-pagination-btn" disabled aria-label="Next page">&rarr;</button>
                @endif
            </div>
            <form method="GET" action="{{ url()->current() }}" class="readonly-pagination-per-page-form">
                @foreach(request()->except(['issued_page', 'per_page']) as $queryKey => $queryValue)
                    @if(is_array($queryValue))
                        @foreach($queryValue as $nestedValue)
                            <input type="hidden" name="{{ $queryKey }}[]" value="{{ $nestedValue }}">
                        @endforeach
                    @else
                        <input type="hidden" name="{{ $queryKey }}" value="{{ $queryValue }}">
                    @endif
                @endforeach
                <select name="per_page" class="readonly-pagination-per-page-select" data-submit-page-size aria-label="Issued medical clearance records per page">
                    @foreach($issuedPerPageOptions as $optionValue => $optionLabel)
                        <option value="{{ $optionValue }}" @selected(($issuedPerPage ?? '20') === $optionValue)>{{ $optionLabel }}</option>
                    @endforeach
                </select>
            </form>
        </div>
    @endif
</div>

<div id="pendingApprovalInfoModal" class="health-record-status-modal">
    <div class="awaiting-links-modal-shell health-record-status-modal-shell">
        <div class="awaiting-links-modal-head">
            <div class="awaiting-links-modal-head-main">
                <div class="awaiting-links-modal-badge">PA</div>
                <div class="awaiting-links-modal-copy">
                    <h3>Pending Approval</h3>
                    <p>Users in this state have uploaded clinic requirements and are waiting for final review.</p>
                </div>
            </div>
            <button type="button" class="awaiting-links-modal-close" id="closePendingApprovalInfoModal" aria-label="Close pending approval modal">
                <x-outline-icon name="x-mark" />
            </button>
        </div>
        <div class="awaiting-links-modal-body">
            <div class="readonly-modal-tools">
            @include('admin.partials.health-record-user-filter', ['filterListId' => 'pendingApprovalRecordsList'])
            <label class="readonly-modal-search" for="pendingApprovalSearchInput">
                <x-outline-icon name="magnifying-glass" />
                <input type="search" id="pendingApprovalSearchInput" data-readonly-modal-search="pendingApprovalRecordsList" placeholder="Search by name, email, or reference number">
            </label>
            </div>
            <div class="pending-approval-list" id="pendingApprovalRecordsList">
                @forelse($records->filter(fn ($record) => in_array((string) ($record->record_key ?? (($record->record_source ?? 'health') . ':' . $record->id)), $pendingApprovalRecordIds, true)) as $readonlyRecord)
                    @php
                        $readonlySource = (string) ($readonlyRecord->record_source ?? 'health');
                        $readonlyIsEmployee = in_array($readonlySource, ['employee', 'staff'], true);
                        $readonlyHealthFormUrl = $readonlyIsEmployee
                            ? route('walkin.employeeHealthForm', ['employeeProfile' => $readonlyRecord->id, 'fresh' => 1])
                            : route('walkin.healthForm', ['healthProfile' => $readonlyRecord->id]);
                        $readonlyDocumentUrl = function ($documentKey) use ($readonlyIsEmployee, $readonlyRecord) {
                            if (!$readonlyIsEmployee && $documentKey === 'health_declaration' && $readonlyRecord->relationLoaded('pendingHealthFormSubmission')) {
                                return route('admin.health_form_submissions.document', [$readonlyRecord->pendingHealthFormSubmission->id, $documentKey]);
                            }
                            return $readonlyIsEmployee
                                ? route('walkin.employeeDocument', ['employeeProfile' => $readonlyRecord->id, 'document' => $documentKey])
                                : route('walkin.document', ['healthProfile' => $readonlyRecord->id, 'document' => $documentKey]);
                        };
                        $readonlyDocs = [
                            '2x2 Photo' => [
                                'key' => 'student_photo',
                                'path' => $readonlyRecord->student_photo,
                                'url' => $readonlyRecord->student_photo ? $readonlyDocumentUrl('student_photo') : null,
                            ],
                            'Health Information Form' => [
                                'key' => 'health_form',
                                'path' => true,
                                'url' => $readonlyHealthFormUrl,
                            ],
                            'Medical Certificate' => [
                                'key' => 'medical_certificate',
                                'path' => $readonlyRecord->medical_certificate,
                                'url' => $readonlyRecord->medical_certificate ? $readonlyDocumentUrl('medical_certificate') : null,
                            ],
                            'Chest X-ray Result' => [
                                'key' => 'chest_xray_result',
                                'path' => $readonlyRecord->chest_xray_result,
                                'url' => $readonlyRecord->chest_xray_result ? $readonlyDocumentUrl('chest_xray_result') : null,
                            ],
                            'Health Declaration' => [
                                'key' => 'health_declaration',
                                'path' => $readonlyRecord->health_declaration,
                                'url' => $readonlyRecord->health_declaration ? $readonlyDocumentUrl('health_declaration') : null,
                            ],
                        ];

                        if ($readonlyRecord->pwd_id_proof) {
                            $readonlyDocs['PWD ID Proof'] = [
                                'key' => 'pwd_id_proof',
                                'path' => $readonlyRecord->pwd_id_proof,
                                'url' => $readonlyDocumentUrl('pwd_id_proof'),
                            ];
                        }

                        $readonlyUploadDocs = [
                            '2x2 Student Photo' => [
                                'key' => 'student_photo',
                                'path' => $readonlyRecord->student_photo,
                                'url' => $readonlyRecord->student_photo ? $readonlyDocumentUrl('student_photo') : null,
                            ],
                            'Health Information Form' => [
                                'key' => 'health_form',
                                'path' => true,
                                'url' => $readonlyHealthFormUrl,
                            ],
                            'Medical Certificate' => [
                                'key' => 'medical_certificate',
                                'path' => $readonlyRecord->medical_certificate,
                                'url' => $readonlyRecord->medical_certificate ? $readonlyDocumentUrl('medical_certificate') : null,
                            ],
                            'Chest X-ray Result' => [
                                'key' => 'chest_xray_result',
                                'path' => $readonlyRecord->chest_xray_result,
                                'url' => $readonlyRecord->chest_xray_result ? $readonlyDocumentUrl('chest_xray_result') : null,
                            ],
                            'Health Declaration' => [
                                'key' => 'health_declaration',
                                'path' => $readonlyRecord->health_declaration,
                                'url' => $readonlyRecord->health_declaration ? $readonlyDocumentUrl('health_declaration') : null,
                            ],
                        ];

                        if ($readonlyRecord->pwd_id_proof) {
                            $readonlyUploadDocs['PWD ID Proof'] = [
                                'key' => 'pwd_id_proof',
                                'path' => $readonlyRecord->pwd_id_proof,
                                'url' => $readonlyDocumentUrl('pwd_id_proof'),
                            ];
                        }

                        $readonlyHasCondition = $readonlyRecord->hasMedicalCondition();
                        $readonlyUserType = $resolveHealthRecordUserType($readonlyRecord);
                        $readonlyUserTypeClass = strtolower($readonlyUserType);
                        $readonlyUserTypeKey = strtolower(trim((string) $readonlyUserType));
                        $readonlyIsLadderized = $readonlyUserTypeKey === 'student'
                            && (
                                strtolower(trim((string) optional($readonlyRecord->user)->student_type)) === 'ladderized'
                                || str_contains(strtolower(trim((string) $readonlyRecord->health_form_category)), 'ladderized')
                            );
                        $readonlyUsesApplicantReviewWorkflow = !$readonlyIsEmployee && (
                            in_array($readonlyUserTypeKey, ['applicant', 'transferee'], true)
                            || strtolower(trim((string) optional($readonlyRecord->user)->account_type)) === 'applicant'
                            || strtolower(trim((string) optional($readonlyRecord->user)->applicant_type)) === 'transferee'
                        );
                        $readonlyIsRegularStudent = !$readonlyIsEmployee
                            && !$readonlyUsesApplicantReviewWorkflow
                            && app(\App\Services\HealthRecordCategoryFilter::class)->isRegularStudentReview($readonlyRecord);
                        $readonlyIdentifier = $resolveHealthRecordIdentifier($readonlyRecord);
                        $readonlyMedicalHistory = is_array($readonlyRecord->medical_history)
                            ? implode(', ', array_filter($readonlyRecord->medical_history))
                            : trim((string) $readonlyRecord->medical_history);
                        $readonlyMedicineAllergies = is_array($readonlyRecord->medicine_allergies)
                            ? implode(', ', array_filter($readonlyRecord->medicine_allergies))
                            : trim((string) $readonlyRecord->medicine_allergies);
                        $readonlyConditionItems = [];
                        if ($readonlyHasCondition) {
                            if (trim((string) $readonlyRecord->medical_condition_remarks) !== '') {
                                $readonlyConditionItems['Remarks'] = $readonlyRecord->medical_condition_remarks;
                            }
                            if (trim((string) $readonlyRecord->has_illness) !== '' && strcasecmp((string) $readonlyRecord->has_illness, 'No') !== 0) {
                                $readonlyConditionItems['Known Medical Illness'] = $readonlyRecord->has_illness;
                            }
                            if ($readonlyMedicalHistory !== '') {
                                $readonlyConditionItems['Medical History'] = $readonlyMedicalHistory;
                            }
                            if (trim((string) $readonlyRecord->other_illness) !== '') {
                                $readonlyConditionItems['Other Illness'] = $readonlyRecord->other_illness;
                            }
                            if (trim((string) $readonlyRecord->has_disability) !== '' && strcasecmp((string) $readonlyRecord->has_disability, 'No') !== 0) {
                                $readonlyConditionItems['Disability'] = $readonlyRecord->disability_type ?: $readonlyRecord->has_disability;
                            }
                            if (trim((string) $readonlyRecord->food_allergies) !== '') {
                                $readonlyConditionItems['Food Allergies'] = $readonlyRecord->food_allergies;
                            }
                            if ($readonlyMedicineAllergies !== '') {
                                $readonlyConditionItems['Medicine Allergies'] = $readonlyMedicineAllergies;
                            }
                            if (trim((string) $readonlyRecord->other_med_allergies) !== '') {
                                $readonlyConditionItems['Other Medicine Allergies'] = $readonlyRecord->other_med_allergies;
                            }
                            if (empty($readonlyConditionItems)) {
                                $readonlyConditionItems['Condition'] = 'With Medical Condition';
                            }
                        } else {
                            $readonlyConditionItems['Condition'] = 'No Medical Condition';
                        }
                        $readonlyReference = $readonlyIdentifier['value'];
                        $readonlyCourseName = trim((string) ($readonlyRecord->course_college ?: optional($readonlyRecord->user)->course ?: ''));
                        $readonlyYearSection = trim((string) implode('-', array_filter([
                            trim((string) optional($readonlyRecord->user)->year),
                            trim((string) optional($readonlyRecord->user)->section),
                        ])));
                        $readonlyCourseDisplay = trim($readonlyCourseName . ($readonlyYearSection !== '' ? ' ' . $readonlyYearSection : ''));
                        $readonlyStatusNormalized = strtolower(trim((string) ($readonlyRecord->clearance_status ?? '')));
                        $readonlyIsWithdrawn = $readonlyStatusNormalized === 'withdrawn';
                        $readonlyIsApproved = in_array($readonlyStatusNormalized, ['issued', 'fully cleared'], true);
                        $readonlyRecordPayload = [
                            'category_change_url' => config('health_form_features.temporary_student_category_change')
                                && !$readonlyIsEmployee && optional($readonlyRecord->user)->clinicAccountTypeKey() === 'student'
                                && optional(auth()->user())->canAccessPermission('health_records.update_assessment')
                                ? route('admin.health_profile.pending_category', $readonlyRecord->id) : '',
                            'id' => $readonlyRecord->id,
                            'record_type' => $readonlyIsEmployee ? 'employee' : strtolower((string) $readonlyUserType),
                            'applicant_review_workflow' => $readonlyUsesApplicantReviewWorkflow,
                            'is_regular_student' => $readonlyIsRegularStudent,
                            'condition_items' => $readonlyConditionItems,
                            'has_medical_condition' => $readonlyHasCondition,
                            'preview_documents' => true,
                            'name' => optional($readonlyRecord->user)->name ?: '-',
                            'email' => optional($readonlyRecord->user)->email ?: '-',
                            'reference_number' => $readonlyReference,
                            'reference_label' => $readonlyIdentifier['label'],
                            'student_id' => $readonlyRecord->student_id ?: optional($readonlyRecord->user)->student_id ?: '-',
                            'student_number' => $readonlyIdentifier['label'] === 'Student Number'
                                ? $readonlyReference
                                : '-',
                            'course' => $readonlyCourseDisplay !== '' ? $readonlyCourseDisplay : '-',
                            'status' => $readonlyRecord->clearance_status ?: 'For Verification',
                            'clearance_status' => trim((string) ($readonlyRecord->clearance_status ?? '')),
                            'withdraw_allowed' => !$readonlyIsWithdrawn && !$readonlyIsApproved,
                            'withdraw_disabled_reason' => $readonlyIsWithdrawn
                                ? 'This record is already marked as withdrawn.'
                                : ($readonlyIsApproved ? 'Approved records cannot be marked as withdrawn here.' : ''),
                            'pending_reason' => $readonlyRecord->pending_reason ?: '',
                            'medical_condition_remarks' => $readonlyRecord->medical_condition_remarks ?: '',
                            'physical_assessment_status' => $readonlyRecord->physical_assessment_status ?: 'Not Yet Conducted',
                            'documents_valid' => (bool) $readonlyRecord->documents_valid,
                            'approve_url' => $readonlyIsEmployee ? '' : route('admin.update_clearance', $readonlyRecord->id),
                            'correction_submission_id' => (int) $readonlyRecord->pending_approval_submission_id,
                            'correction_url' => $canRequestHealthResubmission
                                ? route('admin.health_records.return_for_correction', ['type' => $readonlyIsEmployee ? 'employee' : 'student', 'profile' => $readonlyRecord->id]) : '',
                            'resubmission_url' => $readonlyIsEmployee
                                ? route('admin.employee_health_profile.request_resubmission', $readonlyRecord->id)
                                : route('admin.health_profile.request_resubmission', $readonlyRecord->id),
                            'withdraw_url' => $canRequestHealthResubmission
                                ? ($readonlyIsEmployee
                                    ? route('admin.employee_health_profile.withdraw', $readonlyRecord->id)
                                    : route('admin.health_profile.withdraw', $readonlyRecord->id))
                                : '',
                            'walkin_url' => $walkinReviewUrlFor($readonlyIdentifier['value'] ?? '', !$readonlyUsesApplicantReviewWorkflow),
                            'walkin_encode_url' => $readonlyUsesApplicantReviewWorkflow
                                ? $walkinReviewUrlFor($readonlyIdentifier['value'] ?? '', false, 'encode')
                                : '',
                            'documents' => collect($readonlyUploadDocs)
                                ->filter(fn ($document) => filled($document['url'] ?? null))
                                ->map(fn ($document, $title) => [
                                'title' => $title,
                                'url' => $document['path'] ? $document['url'] : '',
                                'preview_type' => in_array(($document['key'] ?? ''), ['health_form', 'health_declaration'], true) ? 'placeholder'
                                    : (in_array(strtolower(pathinfo((string) $document['path'], PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) ? 'image'
                                        : (strtolower(pathinfo((string) $document['path'], PATHINFO_EXTENSION)) === 'pdf' ? 'pdf' : 'file')),
                                'format' => in_array(($document['key'] ?? ''), ['health_form', 'health_declaration'], true) ? 'PDF document'
                                    : (in_array(strtolower(pathinfo((string) $document['path'], PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) ? 'Image file' : 'PDF document'),
                                ])->values()->all(),
                        ];
                    @endphp
                    <article
                        class="readonly-record-card"
                        data-health-row
                        data-health-id="{{ $readonlyRecord->id }}"
                        @if($readonlyIsEmployee) data-employee-profile-id="{{ $readonlyRecord->id }}" @endif
                        @unless($readonlyIsEmployee) data-student-health-profile-id="{{ $readonlyRecord->id }}" @endunless
                        data-record-payload="{{ json_encode($readonlyRecordPayload) }}"
                        data-search-text="{{ strtolower(trim((string) (optional($readonlyRecord->user)->name . ' ' . optional($readonlyRecord->user)->email . ' ' . $readonlyReference))) }}"
                        data-user-category="{{ strtolower(trim((string) $readonlyUserType)) }}"
                        data-student-type="{{ $readonlyIsLadderized ? 'ladderized' : '' }}"
                    >
                        <div class="readonly-record-head">
                            <div class="readonly-record-identity">
                                <div class="readonly-record-name-line">
                                    <h4 class="readonly-record-name">{{ optional($readonlyRecord->user)->name ?: 'Unnamed User' }}</h4>
                                    @include('admin.partials.pending-health-form-user-badge', ['record' => $readonlyRecord])
                                </div>
                                <p class="readonly-record-sub">{{ optional($readonlyRecord->user)->email ?: '-' }}</p>
                            </div>
                            <div class="readonly-record-meta">
                                <div class="readonly-record-pill reference-pill">
                                    <span>{{ $readonlyIdentifier['label'] }}</span>
                                    <strong class="readonly-reference-value">
                                        <span>{{ $readonlyReference }}</span>
                                        @if($readonlyReference !== '-')
                                            <button type="button" class="readonly-copy-btn" data-copy-reference="{{ $readonlyReference }}" aria-label="Copy {{ strtolower($readonlyIdentifier['label']) }}">
                                                <x-outline-icon name="clipboard-document-list" />
                                            </button>
                                        @endif
                                    </strong>
                                </div>
                                <div class="readonly-record-pill condition-pill {{ $readonlyHasCondition ? 'has-condition' : '' }}">
                                    <span>Condition</span>
                                    <strong>{{ $readonlyHasCondition ? 'With Condition' : 'No Condition' }}</strong>
                                </div>
                                <div class="readonly-record-actions">
                                    <button
                                        type="button"
                                        class="readonly-expand-btn readonly-review-btn js-open-verify-modal"
                                        data-review-name="{{ optional($readonlyRecord->user)->name ?: 'Unnamed Student' }}"
                                        data-review-email="{{ optional($readonlyRecord->user)->email ?: '-' }}"
                                        data-review-reference="{{ $readonlyReference }}"
                                        data-review-reference-label="{{ $readonlyIdentifier['label'] }}"
                                        data-review-course="{{ $readonlyCourseDisplay !== '' ? $readonlyCourseDisplay : '-' }}"
                                        data-review-student-id="{{ $readonlyRecord->student_id ?: optional($readonlyRecord->user)->student_id ?: optional($readonlyRecord->user)->student_number ?: '-' }}"
                                        data-review-approve-url="{{ $readonlyIsEmployee ? '' : route('admin.update_clearance', $readonlyRecord->id) }}"
                                        data-review-resubmission-url="{{ $readonlyIsEmployee ? route('admin.employee_health_profile.request_resubmission', $readonlyRecord->id) : route('admin.health_profile.request_resubmission', $readonlyRecord->id) }}"
                                        data-review-walkin-url="{{ $walkinReviewUrlFor($readonlyReference, !$readonlyUsesApplicantReviewWorkflow) }}"
                                    >
                                        <span>View Info</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="pending-approval-empty">No students are currently waiting for approval.</div>
                @endforelse
                <div class="readonly-search-empty" data-readonly-search-empty>No matching pending approval records found.</div>
            </div>
            <div
                class="readonly-modal-pagination"
                data-readonly-pagination="pendingApprovalRecordsList"
                data-page-size="5"
                aria-label="Pending approval pagination"
            >
                <span class="readonly-pagination-summary" data-pagination-summary>Showing 0-0 of 0</span>
                <div class="readonly-pagination-actions">
                    <button type="button" class="readonly-pagination-btn" data-pagination-prev aria-label="Previous page">&larr;</button>
                    <button type="button" class="readonly-pagination-btn is-active" data-pagination-current>1</button>
                    <button type="button" class="readonly-pagination-btn" data-pagination-next aria-label="Next page">&rarr;</button>
                </div>
                <select class="readonly-pagination-per-page-select" data-pagination-page-size aria-label="Pending approval records per page">
                    <option value="5">5 per page</option>
                    <option value="10">10 per page</option>
                    <option value="15">15 per page</option>
                    <option value="20">20 per page</option>
                    <option value="all">Show all</option>
                </select>
            </div>
        </div>
    </div>
</div>

<div id="pendingConditionalInfoModal" class="health-record-status-modal">
    <div class="awaiting-links-modal-shell health-record-status-modal-shell">
        <div class="awaiting-links-modal-head">
            <div class="awaiting-links-modal-head-main">
                <div class="awaiting-links-modal-badge">PC</div>
                <div class="awaiting-links-modal-copy">
                    <h3>Pending Compliance / Conditional</h3>
                    <p>Read-only view of students needing correction, compliance, or further medical assessment.</p>
                </div>
            </div>
            <button type="button" class="awaiting-links-modal-close" id="closePendingConditionalInfoModal" aria-label="Close pending compliance modal">
                <x-outline-icon name="x-mark" />
            </button>
        </div>
        <div class="awaiting-links-modal-body">
            <div class="readonly-modal-tools">
            @include('admin.partials.health-record-user-filter', ['filterListId' => 'pendingComplianceRecordsList'])
            <label class="readonly-modal-search" for="pendingComplianceSearchInput">
                <x-outline-icon name="magnifying-glass" />
                <input type="search" id="pendingComplianceSearchInput" data-readonly-modal-search="pendingComplianceRecordsList" placeholder="Search by name, email, or reference number">
            </label>
            </div>
            <div class="pending-approval-list" id="pendingComplianceRecordsList">
                @forelse($records->filter(fn ($record) => in_array((string) ($record->record_key ?? (($record->record_source ?? 'health') . ':' . $record->id)), $pendingConditionalRecordIds, true)) as $readonlyRecord)
                    @php
                        $readonlySource = (string) ($readonlyRecord->record_source ?? 'health');
                        $readonlyIsEmployee = in_array($readonlySource, ['employee', 'staff'], true);
                        $readonlyUser = $readonlyRecord->user;
                        $readonlyUserType = $resolveHealthRecordUserType($readonlyRecord);
                        $readonlyUserTypeKey = strtolower(trim((string) $readonlyUserType));
                        $readonlyIsLadderized = $readonlyUserTypeKey === 'student'
                            && (
                                strtolower(trim((string) optional($readonlyRecord->user)->student_type)) === 'ladderized'
                                || str_contains(strtolower(trim((string) $readonlyRecord->health_form_category)), 'ladderized')
                            );
                        $readonlyIsRegularStudent = !$readonlyIsEmployee
                            && app(\App\Services\HealthRecordCategoryFilter::class)->isRegularStudentReview($readonlyRecord);
                        $pendingComplianceDocumentUrl = function ($documentKey) use ($readonlyIsEmployee, $readonlyRecord) {
                            return $readonlyIsEmployee
                                ? route('walkin.employeeDocument', ['employeeProfile' => $readonlyRecord->id, 'document' => $documentKey])
                                : route('walkin.document', ['healthProfile' => $readonlyRecord->id, 'document' => $documentKey]);
                        };
                        $readonlyHasCondition = $readonlyRecord->hasMedicalCondition();
                        $readonlyIdentifier = $resolveHealthRecordIdentifier($readonlyRecord);
                        $readonlyReference = $readonlyIdentifier['value'];
                        $pendingComplianceDocs = [
                            '2x2 Student Photo' => ['key' => 'student_photo', 'path' => $readonlyRecord->student_photo],
                            'Health Declaration' => ['key' => 'health_declaration', 'path' => $readonlyRecord->health_declaration],
                            'Medical Certificate' => ['key' => 'medical_certificate', 'path' => $readonlyRecord->medical_certificate],
                            'Chest X-ray Result' => ['key' => 'chest_xray_result', 'path' => $readonlyRecord->chest_xray_result],
                            'PWD ID Proof' => ['key' => 'pwd_id_proof', 'path' => $readonlyRecord->pwd_id_proof],
                            'Medical Assessment Copy' => ['key' => 'medical_assessment_upload', 'path' => $readonlyRecord->medical_assessment_upload],
                        ];
                        $pendingComplianceUploadedDocs = collect($pendingComplianceDocs)
                            ->filter(fn ($document) => filled($document['path']))
                            ->all();
                        $imagePreviewExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                    @endphp
                    <article class="readonly-record-card" data-user-category="{{ $readonlyUserTypeKey }}" data-student-type="{{ $readonlyIsLadderized ? 'ladderized' : '' }}" data-search-text="{{ strtolower(trim((string) (optional($readonlyRecord->user)->name . ' ' . optional($readonlyRecord->user)->email . ' ' . $readonlyReference))) }}">
                        <div class="readonly-record-head">
                            <div>
                                <div class="readonly-record-name-line">
                                    <h4 class="readonly-record-name">{{ optional($readonlyRecord->user)->name ?: 'Unnamed Student' }}</h4>
                                    @include('admin.partials.pending-health-form-user-badge', ['record' => $readonlyRecord])
                                </div>
                                <p class="readonly-record-sub">{{ optional($readonlyRecord->user)->email ?: '-' }}</p>
                            </div>
                            <div class="readonly-record-meta">
                                <div class="readonly-record-pill reference-pill">
                                    <span>{{ $readonlyIdentifier['label'] }}</span>
                                    <strong class="readonly-reference-value">
                                        <span>{{ $readonlyReference }}</span>
                                        @if($readonlyReference !== '-')
                                            <button type="button" class="readonly-copy-btn" data-copy-reference="{{ $readonlyReference }}" aria-label="Copy {{ strtolower($readonlyIdentifier['label']) }}">
                                                <x-outline-icon name="clipboard-document-list" />
                                            </button>
                                        @endif
                                    </strong>
                                </div>
                                <div class="readonly-record-pill condition-pill {{ $readonlyHasCondition ? 'has-condition' : '' }}">
                                    <span>Condition</span>
                                    <strong>{{ $readonlyHasCondition ? 'With Condition' : 'No Condition' }}</strong>
                                </div>
                                <div class="readonly-record-actions">
                                    <button
                                        type="button"
                                        class="readonly-expand-btn"
                                        aria-expanded="false"
                                        data-readonly-expand
                                    >
                                        <span>View</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="readonly-record-details">
                            <div class="readonly-record-grid">
                                <div class="readonly-field"><span>Status Flag</span><strong>Conditional / Flagged</strong></div>
                                <div class="readonly-field"><span>Previous Nurse Disapproval Notes</span><strong>{{ $readonlyRecord->pending_reason ?: '-' }}</strong></div>
                                <div class="readonly-field"><span>Student Full Name</span><strong>{{ optional($readonlyRecord->user)->name ?: 'Unnamed Student' }}</strong></div>
                                <div class="readonly-field"><span>{{ $readonlyIdentifier['label'] }}</span><strong>{{ $readonlyReference }}</strong></div>
                                <div class="readonly-field"><span>Last Updated Nurse Tracking Remarks</span><strong>{{ $readonlyRecord->medical_condition_remarks ?: $readonlyRecord->pending_reason ?: '-' }}</strong></div>
                                <div class="readonly-field readonly-doc-preview-field">
                                    <span>Uploaded Documents</span>
                                    <div class="readonly-doc-preview-shell">
                                        <div class="readonly-doc-preview-list">
                                            @forelse($pendingComplianceUploadedDocs as $docLabel => $document)
                                                @php
                                                    $documentUrl = $pendingComplianceDocumentUrl($document['key']);
                                                    $documentExtension = strtolower(pathinfo((string) $document['path'], PATHINFO_EXTENSION));
                                                    $isImagePreview = in_array($documentExtension, $imagePreviewExtensions, true);
                                                    $isHealthDeclaration = ($document['key'] ?? '') === 'health_declaration';
                                                @endphp
                                                <a
                                                    href="{{ $documentUrl }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="readonly-doc-preview-btn"
                                                >
                                                    <span class="readonly-doc-preview-thumb {{ $isHealthDeclaration ? 'is-document-placeholder' : '' }}">
                                                        @if($isHealthDeclaration)
                                                            <span class="readonly-doc-preview-placeholder-title">{{ $docLabel }}</span>
                                                        @elseif($isImagePreview)
                                                            <img src="{{ $documentUrl }}" alt="{{ $docLabel }} preview" loading="lazy" decoding="async">
                                                        @else
                                                            <x-outline-icon name="document-text" />
                                                        @endif
                                                    </span>
                                                    <span>{{ $docLabel }}</span>
                                                    <small>Open</small>
                                                </a>
                                            @empty
                                                <div class="readonly-doc-preview-empty">No uploaded documents are available.</div>
                                            @endforelse
                                        </div>
                                    </div>
                                </div>
                                @if($canReviewHealthDocuments)
                                    <div class="readonly-field readonly-final-review-field">
                                        <span>Move Record</span>
                                        <div class="readonly-review-routing-actions">
                                            @unless($readonlyIsRegularStudent)
                                                <form method="POST" action="{{ route('admin.health_profile.for_final_review', $readonlyRecord->id) }}">
                                                    @csrf
                                                    <button type="submit" class="readonly-final-review-btn">
                                                        <x-outline-icon name="check" />
                                                        For Final Review
                                                    </button>
                                                </form>
                                            @endunless
                                            <form method="POST" action="{{ route('admin.health_profile.for_approval', $readonlyRecord->id) }}">
                                                @csrf
                                                <button type="submit" class="readonly-final-review-btn">
                                                    <x-outline-icon name="clipboard-document-list" />
                                                    For Approval
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="pending-approval-empty">No students are currently pending compliance.</div>
                @endforelse
                <div class="readonly-search-empty" data-readonly-search-empty>No matching pending compliance records found.</div>
            </div>
            <div
                class="readonly-modal-pagination"
                data-readonly-pagination="pendingComplianceRecordsList"
                data-page-size="5"
                aria-label="Pending compliance pagination"
            >
                <span class="readonly-pagination-summary" data-pagination-summary>Showing 0-0 of 0</span>
                <div class="readonly-pagination-actions">
                    <button type="button" class="readonly-pagination-btn" data-pagination-prev aria-label="Previous page">&larr;</button>
                    <button type="button" class="readonly-pagination-btn is-active" data-pagination-current>1</button>
                    <button type="button" class="readonly-pagination-btn" data-pagination-next aria-label="Next page">&rarr;</button>
                </div>
                <select class="readonly-pagination-per-page-select" data-pagination-page-size aria-label="Pending compliance records per page">
                    <option value="5">5 per page</option>
                    <option value="10">10 per page</option>
                    <option value="15">15 per page</option>
                    <option value="20">20 per page</option>
                    <option value="all">Show all</option>
                </select>
            </div>
        </div>
    </div>
</div>

<div class="resubmission-progress-overlay" id="readonlyResubmissionProgress" aria-hidden="true" aria-live="assertive">
    <div class="resubmission-progress-card">
        <div class="resubmission-progress-mark" aria-hidden="true">
            <x-outline-icon name="clipboard-document-list" />
        </div>
        <strong>Preparing Resubmission</strong>
        <span>Clearing selected document references and notifying the student to upload replacements.</span>
    </div>
</div>

<div class="verify-approval-modal" id="verifyApprovalModal" aria-hidden="true">
    <div class="verify-approval-modal-card">
        <div class="verify-approval-modal-head">
            <div class="verify-approval-modal-head-main">
                <div class="verify-approval-modal-badge">VI</div>
                <div>
                    <h3 class="verify-approval-modal-title" id="verifyApprovalModalTitle">Health Record Information</h3>
                    <p class="verify-approval-modal-copy">Review personal information and submitted clinic requirements.</p>
                </div>
            </div>
            <button type="button" class="verify-approval-modal-close" id="verifyApprovalCloseBtn" aria-label="Close verification popup">
                <x-outline-icon name="x-mark" />
            </button>
        </div>
        <div class="verify-approval-body">
            <section class="verify-content-section">
                <div class="verify-content-section-heading">
                    <span class="verify-section-icon"><x-outline-icon name="document-text" /></span>
                    <h4 id="verifyApprovalIdentityHeading">Basic Information</h4>
                </div>
                <div class="verify-approval-student">
                    <div class="verify-approval-meta">
                        <span class="verify-meta-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="8" r="3.2"/><path d="M5.5 20c.4-3.6 2.6-5.5 6.5-5.5s6.1 1.9 6.5 5.5"/></svg></span>
                        <div><div class="verify-approval-meta-k" id="verifyApprovalNameLabel">Student Name</div><div class="verify-approval-meta-v" id="verifyApprovalStudentName">-</div></div>
                    </div>
                    <div class="verify-approval-meta">
                        <span class="verify-meta-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3.5" y="5" width="17" height="14" rx="2"/><path d="m4.5 7 7.5 5.5L19.5 7"/></svg></span>
                        <div><div class="verify-approval-meta-k">Email Address</div><div class="verify-approval-meta-v" id="verifyApprovalStudentNumber">-</div></div>
                    </div>
                    <div class="verify-approval-meta">
                        <span class="verify-meta-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="m2.5 8 9.5-5 9.5 5-9.5 5-9.5-5Z"/><path d="M6.5 10.2v5.1c3.4 2.6 7.6 2.6 11 0v-5.1M21.5 8v7"/></svg></span>
                        <div><div class="verify-approval-meta-k">Course</div><div class="verify-approval-meta-v" id="verifyApprovalStudentCourse">-</div></div>
                    </div>
                    <div class="verify-approval-meta">
                        <span class="verify-meta-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M7 3.5h7l4 4V20a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 6 20V5a1.5 1.5 0 0 1 1-1.5Z"/><path d="M14 3.5V8h4M9 12h6M9 15.5h6"/></svg></span>
                        <div><div class="verify-approval-meta-k" id="verifyApprovalReferenceLabel">Reference Number</div><div class="verify-approval-meta-v" id="verifyApprovalReferenceNumber">-</div></div>
                    </div>
                </div>
            </section>

            <section class="verify-approval-doc-wrap verify-content-section">
                <div class="verify-approval-doc-heading">
                    <div class="verify-content-section-heading">
                        <span class="verify-section-icon"><x-outline-icon name="document-text" /></span>
                        <h4 class="verify-approval-doc-title">Uploaded Documents</h4>
                    </div>
                    <span class="verify-doc-count" id="verificationDocsCount">0 of 0 documents uploaded</span>
                </div>
                <div class="verification-doc-grid" id="verificationDocsGrid"></div>
            </section>

            <section class="verify-condition-wrap verify-content-section">
                <div class="verify-content-section-heading">
                    <span class="verify-section-icon"><x-outline-icon name="clipboard-document-list" /></span>
                    <h4 class="verify-condition-title">Medical Conditions</h4>
                </div>
                <div class="verify-condition-grid" id="verificationConditionGrid"></div>
            </section>

            @if($canRequestHealthResubmission)
            <form method="POST" class="verify-approval-review-form verify-resubmission-only-form" id="verifyDocumentResubmissionForm">
                @csrf
                <input type="hidden" name="pending_reason" id="verifyDocumentResubmissionReason" value="Document Resubmission">
                <input type="hidden" name="return_to" value="health_records">

                <div class="verify-content-section-heading">
                    <span class="verify-section-icon"><x-outline-icon name="arrow-path" /></span>
                    <h4>Document Resubmission</h4>
                </div>
                <p class="verify-resubmission-help-note">Select the document(s) that need to be resubmitted. The record owner will be notified to upload a new file.</p>
                <label class="verify-check-row verify-resubmission-toggle-row">
                    <input type="checkbox" id="verifyNeedsDocumentResubmission" value="1">
                    <span>
                        <strong>Request document resubmission</strong>
                    </span>
                </label>

                <div class="verify-resubmission-panel" id="verifyDocumentResubmissionPanel">
                    <p class="verify-resubmission-title">Documents to Resubmit <span class="required">*</span></p>
                    <div class="verify-resubmission-options">
                        <label class="verify-resubmission-option">
                            <input type="checkbox" name="resubmission_required_documents[]" value="student_photo" disabled>
                            <span>2x2 Photo</span>
                        </label>
                        <label class="verify-resubmission-option">
                            <input type="checkbox" name="resubmission_required_documents[]" value="health_declaration" disabled>
                            <span>Health Declaration</span>
                        </label>
                        <label class="verify-resubmission-option">
                            <input type="checkbox" name="resubmission_required_documents[]" value="medical_certificate" disabled>
                            <span>Medical Certificate</span>
                        </label>
                        <label class="verify-resubmission-option">
                            <input type="checkbox" name="resubmission_required_documents[]" value="chest_xray_result" disabled>
                            <span>Chest X-ray Result</span>
                        </label>
                        <label class="verify-resubmission-option">
                            <input type="checkbox" name="resubmission_required_documents[]" value="pwd_id_proof" disabled>
                            <span>PWD ID Proof</span>
                        </label>
                        <label class="verify-resubmission-option">
                            <input type="checkbox" id="verifyNeedsHealthFormCorrection" name="needs_health_form_correction" value="1" disabled>
                            <span>Health Form Correction</span>
                        </label>
                    </div>
                    <label class="verify-textarea-field">
                        <span>Remarks <small>(Optional)</small></span>
                        <textarea id="verifyDocumentResubmissionRemarks" rows="3" disabled></textarea>
                    </label>
                </div>

            </form>
            @endif

            <form method="POST" class="is-hidden" id="verifyWithdrawHealthRecordForm">
                @csrf
            </form>
            <form method="POST" class="is-hidden" id="verifyRegularStudentDecisionForm">
                @csrf
                @method('PUT')
                <input type="hidden" name="clearance_status" id="verifyRegularStudentDecisionStatus" value="">
                <input type="hidden" name="physical_assessment_status" value="Not Yet Conducted">
                <input type="hidden" name="documents_valid" id="verifyRegularStudentDocumentsValid" value="0">
            </form>
            <div class="verify-content-actions" aria-label="Additional review actions">
                <div class="verify-content-action-group">
                    @if($canRequestHealthResubmission)
                        <button type="submit" form="verifyWithdrawHealthRecordForm" class="verify-proposed-withdraw" id="verifyWithdrawHealthRecordBtn" disabled><span>Mark as Withdrawn</span></button>
                        <button type="button" class="verify-proposed-walkin" id="verifyReturnForCorrectionBtn" disabled><span>Return for Correction</span></button>
                    @endif
                    @if($canSignHealth)
                        <button type="submit" form="verifyRegularStudentDecisionForm" class="verify-proposed-walkin" id="verifyRegularStudentApproveBtn" data-regular-decision="Fully Cleared" hidden><span>Approve</span></button>
                    @endif
                    @if($canRequestHealthResubmission)
                        <button type="submit" form="verifyDocumentResubmissionForm" class="verify-proposed-walkin is-hidden" id="verifyDocumentResubmissionSubmit" disabled hidden><span>Request Resubmission</span></button>
                    @endif
                    <div class="verify-assessment-dropdown" id="verifyApplicantNextStepWrap" hidden>
                        <select id="verifyApplicantNextStep" aria-label="Applicant assessment route" hidden>
                            @if($canEncodeApplicantInWalkin)
                                <option value="encode">Encode Assessment</option>
                            @endif
                            @if($canReviewApplicantInWalkin)
                                <option value="final_review">Final Review</option>
                            @endif
                        </select>
                        <button type="button" class="verify-proposed-walkin verify-assessment-trigger" id="verifyContinueToWalkinBtn" disabled aria-haspopup="menu" aria-expanded="false" aria-controls="verifyApplicantNextStepMenu">
                            <span>Continue Assessment</span>
                            <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        </button>
                        <div class="verify-assessment-menu" id="verifyApplicantNextStepMenu" role="menu" aria-label="Assessment route" hidden>
                            @if($canEncodeApplicantInWalkin)
                                <button type="button" class="verify-assessment-menu-item" role="menuitem" data-review-step="encode">Encode Assessment</button>
                            @endif
                            @if($canReviewApplicantInWalkin)
                                <button type="button" class="verify-assessment-menu-item" role="menuitem" data-review-step="final_review">Final Review</button>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<div class="health-record-confirm-overlay" id="studentHealthApprovalConfirmModal" aria-hidden="true">
    <div class="health-record-confirm-card" role="alertdialog" aria-modal="true" aria-labelledby="studentHealthApprovalConfirmTitle" aria-describedby="studentHealthApprovalConfirmCopy">
        <span class="health-record-confirm-icon" aria-hidden="true"><x-outline-icon name="question-mark-circle" /></span>
        <strong class="health-record-confirm-title" id="studentHealthApprovalConfirmTitle">Confirm Student Approval</strong>
        <p class="health-record-confirm-copy" id="studentHealthApprovalConfirmCopy">Approve this student's health record and issue the clearance?</p>
        <div class="health-record-confirm-actions">
            <button type="button" id="studentHealthApprovalConfirmCancel">Cancel</button>
            <button type="button" id="studentHealthApprovalConfirmProceed">Approve</button>
        </div>
    </div>
</div>

<div class="health-filter-modal" id="healthFilterModal" aria-hidden="true">
    <div class="health-filter-modal-card">
        <div class="health-filter-modal-head">
            <div class="health-filter-modal-head-main">
                <span class="health-filter-modal-badge" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 0 1-.659 1.591l-5.432 5.432a2.25 2.25 0 0 0-.659 1.591v2.927a2.25 2.25 0 0 1-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 0 0-.659-1.591L3.659 7.409A2.25 2.25 0 0 1 3 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0 1 12 3Z" />
                    </svg>
                </span>
                <div>
                    <h3 class="health-filter-modal-title">Health Records Filter</h3>
                    <p class="health-filter-modal-copy">Narrow and arrange the records by user type, Health Form category, course / department / office, year level, approval date, or sort order.</p>
                </div>
            </div>
            <button type="button" class="health-filter-modal-close" id="healthFilterCloseBtn" aria-label="Close filter popup">
                <x-outline-icon name="x-mark" />
            </button>
        </div>

        <form method="GET" class="health-filter-form" id="healthFilterForm">
            @if(request('q'))<input type="hidden" name="q" value="{{ request('q') }}">@endif
            @if(request('per_page'))<input type="hidden" name="per_page" value="{{ request('per_page') }}">@endif
            <div class="health-filter-field">
                <label for="healthFormCategoryFilter">Health Form Category</label>
                <div class="health-filter-select-wrap">
                    <select id="healthFormCategoryFilter" name="form_category" class="health-filter-select health-filter-custom-source">
                        <option value="">All Health Form Categories</option>
                        @foreach(($formCategoryOptions ?? collect()) as $categoryOption)
                            <option value="{{ $categoryOption }}" @selected(($formCategoryFilter ?? '') === $categoryOption)>{{ $categoryOption }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="health-filter-field">
                <label for="userTypeFilter">User Type</label>
                <div class="health-filter-select-wrap">
                    <select id="userTypeFilter" name="user_type" class="health-filter-select health-filter-custom-source">
                        <option value="">All User Types</option>
                        @foreach(($userTypeOptions ?? collect()) as $userTypeValue => $userTypeLabel)
                            <option value="{{ $userTypeValue }}" {{ ($userTypeFilter ?? '') === $userTypeValue ? 'selected' : '' }}>{{ $userTypeLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="health-filter-field" id="studentTypeFilterField" {{ ($userTypeFilter ?? '') === 'student' ? '' : 'hidden' }}>
                <label for="studentTypeFilter">Student Type</label>
                <div class="health-filter-select-wrap">
                    <select id="studentTypeFilter" name="student_type" class="health-filter-select health-filter-custom-source">
                        <option value="">All Student Types</option>
                        @foreach(($studentTypeOptions ?? []) as $studentTypeValue => $studentTypeLabel)
                            <option value="{{ $studentTypeValue }}" {{ ($studentTypeFilter ?? '') === $studentTypeValue ? 'selected' : '' }}>{{ $studentTypeLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="health-filter-field">
                <label for="courseFilter">{{ \App\Services\HealthRecordCourseFilter::fieldLabel($userTypeFilter ?? '') }}</label>
                <div class="health-filter-select-wrap">
                    <select id="courseFilter" name="course" class="health-filter-select health-filter-custom-source" data-course-choices="{{ json_encode($courseFilterChoices ?? []) }}">
                        <option value="">{{ \App\Services\HealthRecordCourseFilter::placeholder($userTypeFilter ?? '') }}</option>
                        @foreach(($courseOptions ?? collect()) as $courseOption)
                            <option value="{{ $courseOption }}" {{ ($courseFilter ?? '') === $courseOption ? 'selected' : '' }}>
                                {{ \App\Services\HealthRecordCourseFilter::optionLabel($courseOption, $userTypeFilter ?? '') }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="health-filter-field">
                <label for="yearFilter">Year Level</label>
                <div class="health-filter-select-wrap is-year-level">
                    <select id="yearFilter" name="year" class="health-filter-select health-filter-custom-source">
                        <option value="">All Year Levels</option>
                        @foreach(($yearOptions ?? collect()) as $yearOption)
                            <option value="{{ $yearOption }}" {{ (string) ($yearFilter ?? '') === (string) $yearOption ? 'selected' : '' }}>{{ $yearOption }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="health-filter-field">
                <label for="dateFilter">Date</label>
                <input
                    type="date"
                    id="dateFilter"
                    name="date"
                    value="{{ $dateFilter ?? '' }}"
                    class="health-filter-select health-filter-date"
                >
            </div>
            <div class="health-filter-field">
                <label for="sortFilter">Sort By</label>
                <div class="health-filter-select-wrap is-sort-order">
                    <select id="sortFilter" name="sort" class="health-filter-select health-filter-custom-source">
                        <option value="approved_date" {{ ($sortFilter ?? 'approved_date') === 'approved_date' ? 'selected' : '' }}>Approved Date</option>
                        <option value="alphabetical" {{ ($sortFilter ?? '') === 'alphabetical' ? 'selected' : '' }}>Last Name (A-Z)</option>
                        <option value="course" {{ ($sortFilter ?? '') === 'course' ? 'selected' : '' }}>Course (A-Z)</option>
                    </select>
                </div>
            </div>
            <div class="health-filter-actions">
                <a href="{{ route('admin.health_records') }}" class="health-filter-btn health-filter-btn-reset">Reset</a>
                <button type="submit" class="health-filter-btn health-filter-apply">Apply</button>
            </div>
        </form>
    </div>
</div>
@if ($canRequestNewHealthForm && in_array(strtolower((string) ($userTypeFilter ?? '')), ['student', 'faculty', 'admin'], true))
    @php
        $bulkRequestUserType = strtolower((string) ($userTypeFilter ?? ''));
        $bulkRequestIsStudent = $bulkRequestUserType === 'student';
        $bulkRequestRoleLabel = match ($bulkRequestUserType) {
            'student' => 'Students',
            'admin' => 'Admins',
            default => 'Faculty',
        };
        $bulkRequestIdentifierLabel = $bulkRequestIsStudent ? 'Student Number' : 'Employee Number';
        $bulkRequestIdentifierInput = $bulkRequestIsStudent ? 'health_profile_ids[]' : 'employee_profile_ids[]';
        $bulkRequestRecordLabel = $bulkRequestIsStudent ? 'student' : 'employee';
        $bulkRequestNounPlural = $bulkRequestIsStudent ? 'students' : 'employees';
        $bulkRequestTypeFilterLabel = $bulkRequestIsStudent ? 'Student Type' : 'User Type';
        $bulkRequestTypeFilterDefault = $bulkRequestIsStudent ? 'All Student Types' : 'All ' . $bulkRequestRoleLabel;
    @endphp
    @if($bulkRequestIsStudent) @include('admin.partials.student-health-form-action-choice') @endif
    <div class="health-bulk-request-modal" id="healthBulkRequestModal" role="dialog" aria-modal="true" aria-labelledby="healthBulkRequestTitle" aria-hidden="true" data-clinic-student-modal>
        <div class="health-bulk-request-modal-card health-bulk-request-student-card">
            <div class="health-bulk-request-modal-head">
                <div class="health-bulk-request-modal-head-main">
                    <span class="health-bulk-request-modal-badge" aria-hidden="true">
                        <x-outline-icon name="document-text" />
                    </span>
                    <div>
                        <h2 class="health-bulk-request-modal-title" id="healthBulkRequestTitle" data-clinic-form-heading>{{ $bulkRequestIsStudent ? 'Request New Health Form' : 'Start New Health Assessment' }}</h2>
                        <p class="health-bulk-request-modal-copy" data-clinic-form-description>{{ $bulkRequestIsStudent ? 'Select approved students to request an updated health form.' : 'Start fresh assessments using saved employee information, directly in Pending Approval.' }}</p>
                    </div>
                </div>
                <button type="button" class="health-bulk-request-modal-close" data-health-bulk-request-close aria-label="{{ $bulkRequestIsStudent ? 'Close request new health form modal' : 'Close health assessment modal' }}">
                    <x-outline-icon name="x-mark" />
                </button>
            </div>

            <div class="health-bulk-request-modal-body health-bulk-request-student-body">
                <form method="POST" action="{{ route('admin.health_records.bulk_request_health_form') }}" id="healthBulkRequestForm" class="health-bulk-request-form health-bulk-request-student-form">
                    @csrf
                    <input type="hidden" name="user_type" value="{{ strtolower((string) $userTypeFilter) }}">
                    @if($bulkRequestIsStudent)<input type="hidden" name="clinic_action" value="send">@endif

                    <section class="health-bulk-request-student-step">
                        <div class="health-bulk-request-student-step-heading">
                            <span class="health-bulk-request-student-step-number">1</span>
                            <div>
                                <h3>{{ $bulkRequestIsStudent ? 'Health Form Purpose' : 'Assessment Purpose' }}</h3>
                                <p>{{ $bulkRequestIsStudent ? 'Choose the purpose for the new Health Form cycle.' : 'Choose the purpose for the new health assessments.' }}</p>
                            </div>
                        </div>
                        <div class="health-bulk-request-student-field">
                            <label for="healthBulkRequestCategory">Category / Purpose</label>
                            <div class="health-filter-select-wrap health-bulk-request-category-wrap">
                                <select id="healthBulkRequestCategory" name="category" class="health-filter-select health-filter-custom-source" required>
                                    <option value="">Select category</option>
                                    @foreach($bulkHealthFormRequestCategories as $bulkRequestCategory)
                                        <option value="{{ $bulkRequestCategory }}">{{ $bulkRequestCategory }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        @unless($bulkRequestIsStudent)
                            <p class="health-bulk-request-saved-info-note">Assessments use each employee's saved information and preserve the previous approved form. No employee login is needed. Clinic staff can select <strong>Update Health Information</strong> during assessment before approval.</p>
                        @endunless
                    </section>

                    <section class="health-bulk-request-student-step health-bulk-request-student-selection-step">
                        <div class="health-bulk-request-student-step-heading health-bulk-request-student-selection-heading">
                            <span class="health-bulk-request-student-step-number">2</span>
                            <div>
                                <h3>Select {{ $bulkRequestRoleLabel }}</h3>
                                <p>{{ $bulkRequestIsStudent ? 'Filter and choose the students for the selected Health Form action.' : 'Filter and choose which approved employees should enter Pending Approval.' }}</p>
                            </div>
                        </div>

                        <div class="health-bulk-request-student-controls">
                            <div class="health-bulk-request-student-filter-field">
                                <label for="healthBulkRequestStudentType">{{ $bulkRequestTypeFilterLabel }}</label>
                                <div class="health-filter-select-wrap health-bulk-request-student-type-wrap">
                                    <select id="healthBulkRequestStudentType" class="health-filter-select health-filter-custom-source">
                                        <option value="">{{ $bulkRequestTypeFilterDefault }}</option>
                                        @if ($bulkRequestIsStudent)
                                            @foreach(\App\Models\HealthFormCategory::STUDENT_TYPE_LABELS as $studentTypeValue => $studentTypeLabel)
                                                <option value="{{ $studentTypeValue }}">{{ $studentTypeLabel }}</option>
                                            @endforeach
                                        @else
                                            <option value="{{ $bulkRequestUserType }}">{{ $bulkRequestRoleLabel }}</option>
                                        @endif
                                    </select>
                                </div>
                            </div>
                            <label class="health-bulk-request-student-search" for="healthBulkRequestSearch">
                                <span class="sr-only">Search by name or {{ strtolower($bulkRequestIdentifierLabel) }}</span>
                                <x-outline-icon name="magnifying-glass" aria-hidden="true" />
                                <input type="search" id="healthBulkRequestSearch" placeholder="Search by name or {{ strtolower($bulkRequestIdentifierLabel) }}" autocomplete="off">
                            </label>
                        </div>

                        <div class="health-bulk-request-student-table-wrap">
                            <div class="health-bulk-request-student-table-bar">
                                <button type="button" class="health-bulk-request-modal-select-btn health-bulk-request-student-select-all" id="healthBulkRequestToggleSelection" aria-pressed="false">
                                    <span class="health-bulk-request-student-select-box" aria-hidden="true">
                                        <x-outline-icon name="check" />
                                    </span>
                                    <span class="health-bulk-request-selection-label health-bulk-request-selection-label-select">Select all</span>
                                    <span class="health-bulk-request-selection-label health-bulk-request-selection-label-unselect">Unselect all</span>
                                </button>
                                <span class="health-bulk-request-student-selected-count" id="healthBulkRequestSelectionCount">0 selected</span>
                            </div>
                            <div class="health-bulk-request-modal-table-wrap health-bulk-request-student-table-scroll">
                                <table class="health-bulk-request-modal-table health-bulk-request-student-table">
                                    <thead>
                                        <tr>
                                            <th scope="col"><span class="sr-only">Select</span></th>
                                            <th scope="col">{{ $bulkRequestRoleLabel === 'Students' ? 'Student' : 'Employee' }}</th>
                                            <th scope="col">{{ $bulkRequestIdentifierLabel }}</th>
                                            <th scope="col">Type</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($bulkHealthFormRequestRecords as $bulkRequestRecord)
                                            @php
                                                $bulkRequestUser = optional($bulkRequestRecord->user);
                                                $bulkRequestName = trim((string) ($bulkRequestUser->name ?? ''));
                                                if ($bulkRequestName === '') {
                                                    $bulkRequestName = trim(implode(' ', array_filter([
                                                        $bulkRequestRecord->first_name ?? $bulkRequestUser->first_name ?? '',
                                                        $bulkRequestRecord->middle_name ?? $bulkRequestUser->middle_name ?? '',
                                                        $bulkRequestRecord->last_name ?? $bulkRequestUser->last_name ?? '',
                                                    ])));
                                                }
                                                $bulkRequestIdentifier = $bulkRequestIsStudent
                                                    ? trim((string) ($bulkRequestRecord->student_number ?: ($bulkRequestUser->student_number ?? '')))
                                                    : trim((string) ($bulkRequestRecord->employee_number ?: ($bulkRequestUser->employee_number ?? '')));
                                                $bulkRequestEmail = trim((string) ($bulkRequestUser->email ?? ''));
                                                $bulkRequestStudentType = strtolower(trim((string) ($bulkRequestUser->student_type ?? '')));
                                                $bulkRequestSearchText = strtolower(trim(implode(' ', [$bulkRequestName, $bulkRequestEmail, $bulkRequestIdentifier])));
                                            @endphp
                                            <tr data-bulk-student-type="{{ $bulkRequestStudentType }}" data-bulk-student-search="{{ $bulkRequestSearchText }}">
                                                <td>
                                                    <input type="checkbox" name="{{ $bulkRequestIdentifierInput }}" class="health-bulk-request-member-checkbox" value="{{ $bulkRequestRecord->id }}" aria-label="Select {{ $bulkRequestName !== '' ? $bulkRequestName : $bulkRequestRecordLabel }}">
                                                </td>
                                                <td>
                                                    <strong class="health-bulk-request-student-name">{{ $bulkRequestName !== '' ? $bulkRequestName : ('Unnamed ' . ucfirst($bulkRequestRecordLabel)) }}</strong>
                                                    <span class="health-bulk-request-student-email">{{ $bulkRequestEmail !== '' ? $bulkRequestEmail : '-' }}</span>
                                                </td>
                                                <td>{{ $bulkRequestIdentifier !== '' ? $bulkRequestIdentifier : '-' }}</td>
                                                <td><span class="health-bulk-request-student-type-label">{{ $bulkRequestIsStudent ? 'Student' : ucfirst($bulkRequestRecordLabel) }}</span></td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="4" class="health-bulk-request-modal-empty">No approved {{ strtolower($bulkRequestRoleLabel) }} found.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>

                    <div class="health-bulk-request-modal-footer health-bulk-request-student-footer">
                        <div class="health-bulk-request-student-footer-copy">
                            <strong id="healthBulkRequestFooterSelectionCount">0 selected</strong>
                            <span>Select one or more {{ $bulkRequestNounPlural }} to continue.</span>
                        </div>
                        <div class="health-bulk-request-student-footer-actions">
                            @if($bulkRequestIsStudent)<button type="button" class="health-bulk-request-modal-cancel" id="healthBulkRequestBack">Back</button>@endif
                            <button type="button" class="health-bulk-request-modal-cancel" data-health-bulk-request-close>Cancel</button>
                            <button type="submit" class="health-bulk-request-modal-send" disabled>
                                <span data-clinic-submit-label>{{ $bulkRequestIsStudent ? 'Send Request' : 'Start New Health Assessment' }}</span>
                                <x-outline-icon name="arrow-long-right" />
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
@if(config('health_form_features.temporary_student_category_change'))
    @include('admin.partials.temporary-student-category-assets')
@endif
@if(optional(auth()->user())->canAccessPermission('health_records.request_resubmission'))
    @include('admin.partials.return-for-correction-modal')
@endif
@include('admin.partials.withdraw-confirmation-modal')
@endsection

@push('scripts')
<script src="{{ asset('js/pending-approval-document-preview.js') }}?v={{ filemtime(public_path('js/pending-approval-document-preview.js')) }}"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    // Build condition detail only when View Info is opened, not once per hidden card.
    window.healthRecordConditionMarkup = function (payload) {
        const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#039;'}[char]));
        const hasCondition = payload.has_medical_condition === true;
        const items = payload.condition_items || {'Condition': 'No Medical Condition'};
        return Object.entries(items).map(([label, value]) =>
            `<div class="verify-condition-item ${hasCondition ? 'is-with-condition' : 'is-no-condition'}">${hasCondition ? '' : '<span class="verify-condition-status-icon" aria-hidden="true">✓</span>'}<span>${escape(label)}</span><strong>${escape(value)}</strong></div>`
        ).join('');
    };
    (function () {
        function closestMatch(element, selector) {
            while (element && element !== document) {
                if (element.matches && element.matches(selector)) {
                    return element;
                }
                element = element.parentNode;
            }
            return null;
        }

        function getNode(id) {
            return document.getElementById(id);
        }

        function setText(id, value) {
            var node = getNode(id);
            if (node) {
                node.textContent = value || '-';
            }
        }

        function setValue(id, value) {
            var node = getNode(id);
            if (node) {
                node.value = value || '';
            }
        }

        function escapeValue(value) {
            return String(value == null ? '' : value).replace(/[&<>"']/g, function (character) {
                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                }[character];
            });
        }

        function filledValue(primary, fallback) {
            var value = String(primary == null ? '' : primary).trim();
            if (value === '' || value === '-') {
                value = String(fallback == null ? '' : fallback).trim();
            }
            return value || '-';
        }

        function filledActionUrl(primary, fallback) {
            var value = String(primary == null ? '' : primary).trim();
            if (value === '' || value === '-') {
                value = String(fallback == null ? '' : fallback).trim();
            }
            return value === '-' ? '' : value;
        }

        function markCopied(button) {
            var originalLabel = button.getAttribute('aria-label') || 'Copy reference number';
            window.clearTimeout(button._copyResetTimer);
            button.classList.remove('is-copied');
            void button.offsetWidth;
            button.classList.add('is-copied');
            button.setAttribute('aria-label', 'Copied');
            button._copyResetTimer = window.setTimeout(function () {
                button.classList.remove('is-copied');
                button.setAttribute('aria-label', originalLabel);
            }, 1000);
        }

        function fallbackCopy(text, button) {
            var tempInput = document.createElement('textarea');
            tempInput.value = text;
            tempInput.setAttribute('readonly', 'readonly');
            tempInput.style.position = 'fixed';
            tempInput.style.left = '-9999px';
            tempInput.style.top = '0';
            document.body.appendChild(tempInput);
            tempInput.focus();
            tempInput.select();

            try {
                document.execCommand('copy');
                markCopied(button);
            } finally {
                document.body.removeChild(tempInput);
            }
        }

        window.copyHealthReferenceFromButton = function (button) {
            var text = (button && button.getAttribute('data-copy-reference') || '').trim();
            if (!text) {
                return false;
            }

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(function () {
                    markCopied(button);
                }).catch(function () {
                    fallbackCopy(text, button);
                });
            } else {
                fallbackCopy(text, button);
            }

            return false;
        };

        function setVerifyApprovalModalTitle(payload) {
            window.TemporaryStudentFormCategory?.configure(payload.category_change_url || '');
            var type = String(payload.record_type || payload.user_type || '').trim().toLowerCase();
            var titles = {
                applicant: 'Applicant Information',
                student: 'Student Information',
                employee: 'Employee Information',
                faculty: 'Employee Information',
                staff: 'Employee Information',
                admin: 'Admin Information',
                dependent: 'Dependent Information',
                guest: 'Guest Information',
            };
            var title = document.getElementById('verifyApprovalModalTitle');
            var identityHeading = document.getElementById('verifyApprovalIdentityHeading');
            var nameLabel = document.getElementById('verifyApprovalNameLabel');
            var nameLabels = {
                applicant: 'Applicant Name',
                student: 'Student Name',
                employee: 'Employee Name',
                faculty: 'Employee Name',
                staff: 'Employee Name',
                admin: 'Admin Name',
                dependent: 'Dependent Name',
                guest: 'Guest Name',
            };

            if (title) {
                title.textContent = titles[type] || 'Health Record Information';
            }
            if (identityHeading) {
                identityHeading.textContent = 'Basic Information';
            }
            if (nameLabel) {
                nameLabel.textContent = nameLabels[type] || 'Name';
            }
        }

        window.openHealthReviewFromButton = function (button) {
            var row = closestMatch(button, '[data-health-row]');
            var payload = {};
            var approvalModal = getNode('pendingApprovalInfoModal');
            var conditionalModal = getNode('pendingConditionalInfoModal');
            var docsGrid = getNode('verificationDocsGrid');
            var conditionGrid = getNode('verificationConditionGrid');
            var docsValid = getNode('verifyDocumentsValid');
            var approveBtn = getNode('verifyApprovalApproveBtn');
            var assessmentStatus = getNode('verifyAssessmentStatus');
            var verifyModal = getNode('verifyApprovalModal');
            var form = getNode('verifyApprovalForm');
            var resubmissionPanel = getNode('verifyResubmissionPanel');
            var rawPayload = row ? row.getAttribute('data-record-payload') : '';

            if (!row || !verifyModal) {
                return false;
            }

            try {
                payload = JSON.parse(rawPayload || '{}');
            } catch (error) {
                payload = {};
            }

            payload.name = filledValue(payload.name, button.getAttribute('data-review-name'));
            payload.email = filledValue(payload.email, button.getAttribute('data-review-email'));
            payload.reference_number = filledValue(payload.reference_number, button.getAttribute('data-review-reference'));
            payload.reference_label = filledValue(payload.reference_label, button.getAttribute('data-review-reference-label'));
            payload.course = filledValue(payload.course, button.getAttribute('data-review-course'));
            payload.student_id = filledValue(payload.student_id, button.getAttribute('data-review-student-id'));
            payload.approve_url = filledActionUrl(payload.approve_url, button.getAttribute('data-review-approve-url'));
            payload.resubmission_url = filledActionUrl(payload.resubmission_url, button.getAttribute('data-review-resubmission-url'));
            payload.walkin_url = filledActionUrl(payload.walkin_url, button.getAttribute('data-review-walkin-url'));

            setVerifyApprovalModalTitle(payload);
            setText('verifyApprovalStudentName', payload.name || '-');
            setText('verifyApprovalStudentNumber', payload.email || '-');
            setText('verifyApprovalStudentCourse', payload.course || '-');
            setText('verifyApprovalReferenceLabel', payload.reference_label || 'Reference Number');
            setText('verifyApprovalReferenceNumber', payload.reference_number || '-');

            if (form) {
                form.setAttribute('action', payload.approve_url || '');
            }

            var withdrawForm = getNode('verifyWithdrawHealthRecordForm');
            var withdrawButton = getNode('verifyWithdrawHealthRecordBtn');
            if (withdrawForm) {
                withdrawForm.setAttribute('action', payload.withdraw_url || '');
            }
            if (withdrawButton) {
                withdrawButton.disabled = !payload.withdraw_url || payload.withdraw_allowed === false;
                withdrawButton.title = !payload.withdraw_url
                    ? 'Withdrawal is unavailable for this record.'
                    : (payload.withdraw_disabled_reason || '');
            }

            var documentResubmissionForm = getNode('verifyDocumentResubmissionForm');
            var documentResubmissionToggle = getNode('verifyNeedsDocumentResubmission');
            var documentResubmissionPanel = getNode('verifyDocumentResubmissionPanel');
            var documentResubmissionSubmit = getNode('verifyDocumentResubmissionSubmit');
            var documentResubmissionRemarks = getNode('verifyDocumentResubmissionRemarks');
            var documentResubmissionReason = getNode('verifyDocumentResubmissionReason');

            if (documentResubmissionForm) {
                documentResubmissionForm.setAttribute('action', payload.resubmission_url || '');
            }
            if (window.configureHealthRecordCorrection) window.configureHealthRecordCorrection(payload);
            if (documentResubmissionToggle) {
                documentResubmissionToggle.checked = false;
            }
            var continueToWalkinButton = getNode('verifyContinueToWalkinBtn');
            if (typeof window.configureHealthRecordReviewDestination === 'function') {
                window.configureHealthRecordReviewDestination(payload);
            } else if (continueToWalkinButton) {
                continueToWalkinButton.dataset.walkinUrl = payload.walkin_url || '';
                continueToWalkinButton.disabled = !payload.walkin_url;
            }
            if (documentResubmissionPanel) {
                documentResubmissionPanel.classList.remove('is-open');
            }
            if (documentResubmissionSubmit) {
                documentResubmissionSubmit.disabled = true;
                documentResubmissionSubmit.hidden = true;
            }
            window.syncVerificationResubmissionActionState?.();
            if (documentResubmissionRemarks) {
                documentResubmissionRemarks.value = '';
                documentResubmissionRemarks.disabled = true;
            }
            if (documentResubmissionReason) {
                documentResubmissionReason.value = 'Document Resubmission';
            }
            Array.prototype.forEach.call(document.querySelectorAll('#verifyDocumentResubmissionForm input[name="resubmission_required_documents[]"]'), function (input) {
                input.checked = false;
                input.disabled = true;
            });
            var healthFormCorrectionInput = getNode('verifyNeedsHealthFormCorrection');
            if (healthFormCorrectionInput) {
                healthFormCorrectionInput.checked = false;
                healthFormCorrectionInput.disabled = true;
            }

            setValue('verifyMedicalRemarks', payload.medical_condition_remarks || '');
            setValue('verifyPendingReason', '');
            setValue('verifyPendingReasonSelect', '');
            setValue('verifyPendingReasonOther', '');
            setValue('verifyAssessmentStatus', payload.physical_assessment_status || 'Not Yet Conducted');
            setValue('verifyClearanceStatus', 'Fully Cleared');

            if (docsValid) {
                docsValid.checked = Boolean(payload.documents_valid);
            }

            if (resubmissionPanel) {
                resubmissionPanel.classList.remove('is-open');
            }

            Array.prototype.forEach.call(document.querySelectorAll('input[name="resubmission_required_documents[]"]'), function (input) {
                input.checked = false;
            });

            if (docsGrid) {
                var documentsTemplate = row.querySelector('[data-review-documents-template]');
                if (documentsTemplate) {
                    docsGrid.innerHTML = documentsTemplate.innerHTML.trim();
                } else {
                    var docs = Array.isArray(payload.documents) ? payload.documents : [];
                    docsGrid.innerHTML = docs.map(function (doc) {
                        if (doc && doc.url) {
                            var docTitle = doc.title || 'Requirement';
                            var isPhoto = /photo/i.test(docTitle);
                            var isHealthForm = String(docTitle).toLowerCase() === 'health information form';
                            var preview = window.PendingApprovalDocumentPreview?.render(doc, payload.preview_documents === true)
                                || '<span class="verification-doc-preview health-form-doc-preview" aria-hidden="true"><span class="health-form-doc-title">' + escapeValue(docTitle) + '</span></span>';
                            var format = isPhoto ? 'Image file' : (isHealthForm ? 'PDF document' : 'Uploaded file');
                            return '<a class="verification-doc-card" href="' + escapeValue(doc.url) + '" target="_blank" rel="noopener noreferrer"><strong>' + escapeValue(docTitle) + '</strong><span class="verification-doc-status verification-doc-status-spacer" aria-hidden="true"></span>' + preview + '<span class="verification-doc-meta">' + format + '</span><span class="verification-doc-open"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.644C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.437 0 .644C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.964-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg><span>Open</span></span></a>';
                        }

                        return '<div class="verification-doc-card is-missing"><strong>' + escapeValue(doc && doc.title ? doc.title : 'Requirement') + '</strong><span class="verification-doc-status">Missing upload</span></div>';
                    }).join('');
                }
                updateVerificationDocumentCount();
            }

            if (conditionGrid) {
                conditionGrid.innerHTML = window.healthRecordConditionMarkup(payload);
            }

            if (approveBtn && assessmentStatus && docsValid) {
                approveBtn.disabled = !(docsValid.checked && assessmentStatus.value === 'Completed / Passed');
            }

            verifyModal.classList.add('is-open');
            verifyModal.setAttribute('aria-hidden', 'false');
            verifyModal.style.display = 'flex';

            return false;
        };

        document.addEventListener('click', function (event) {
            var copyButton = closestMatch(event.target, '[data-copy-reference]');
            if (copyButton) {
                event.preventDefault();
                event.stopImmediatePropagation();
                window.copyHealthReferenceFromButton(copyButton);
                return;
            }

            var reviewButton = closestMatch(event.target, '.js-open-verify-modal');
            if (reviewButton) {
                event.preventDefault();
                event.stopImmediatePropagation();
                window.openHealthReviewFromButton(reviewButton);
            }
        }, true);

        document.addEventListener('submit', function (event) {
            var form = closestMatch(event.target, '[data-readonly-resubmission-form]');
            if (!form || form.dataset.submitting === '1') {
                return;
            }

            event.preventDefault();
            if (!form.querySelector('input[name="resubmission_required_documents[]"]:checked')) {
                alert('Select at least one document for resubmission.');
                return;
            }
            if (!confirm('Request resubmission and remove the selected uploaded document references from this record?')) {
                return;
            }

            var overlay = getNode('readonlyResubmissionProgress');
            var submitButton = form.querySelector('button[type="submit"]');
            form.dataset.submitting = '1';
            if (submitButton) {
                submitButton.disabled = true;
                submitButton.textContent = 'Submitting...';
            }
            if (overlay) {
                overlay.classList.add('is-open');
                overlay.setAttribute('aria-hidden', 'false');
            }

            window.setTimeout(function () {
                form.submit();
            }, 700);
        });
    })();

    // Simple search toggle function
    function toggleHealthSearch() {
        const shell = document.getElementById('healthRecordsSearchShell');
        const toggle = document.getElementById('healthRecordsSearchToggle');
        const input = document.getElementById('recordSearch');

        if (shell && toggle) {
            const isOpen = shell.classList.contains('is-open');
            shell.classList.toggle('is-open', !isOpen);
            toggle.setAttribute('aria-expanded', !isOpen ? 'true' : 'false');

            if (!isOpen && input) {
                setTimeout(() => input.focus(), 100);
            }
        }
    }

    const healthFilterToggle = document.getElementById('healthFilterToggle');
    const healthRecordsOverviewFilterBtn = document.getElementById('healthRecordsOverviewFilterBtn');
    const healthFilterModal = document.getElementById('healthFilterModal');
    const healthFilterCloseBtn = document.getElementById('healthFilterCloseBtn');
    const healthFilterForm = document.getElementById('healthFilterForm');
    const healthUserTypeFilter = document.getElementById('userTypeFilter');
    const healthStudentTypeFilterField = document.getElementById('studentTypeFilterField');
    const healthStudentTypeFilter = document.getElementById('studentTypeFilter');
    const healthMoreActions = document.getElementById('healthMoreActions');
    const healthMoreActionsToggle = document.getElementById('healthMoreActionsToggle');
    const healthMoreActionsMenu = document.getElementById('healthMoreActionsMenu');
    const healthBulkRequestModal = document.getElementById('healthBulkRequestModal');
    const healthBulkRequestForm = document.getElementById('healthBulkRequestForm');
    const healthBulkRequestOpen = document.getElementById('healthBulkRequestOpen');
    const healthBulkRequestSelectionCount = document.getElementById('healthBulkRequestSelectionCount');
    const healthBulkRequestToggleSelection = document.getElementById('healthBulkRequestToggleSelection');
    const healthBulkRequestCategory = document.getElementById('healthBulkRequestCategory');
    const healthBulkRequestStudentType = document.getElementById('healthBulkRequestStudentType');
    const healthBulkRequestSearch = document.getElementById('healthBulkRequestSearch');
    const healthBulkRequestFooterSelectionCount = document.getElementById('healthBulkRequestFooterSelectionCount');
    const healthBulkRequestSend = healthBulkRequestForm?.querySelector('.health-bulk-request-modal-send');
    const healthBulkRequestMembers = Array.from(document.querySelectorAll('.health-bulk-request-member-checkbox'));
    const healthBulkRequestRows = Array.from(document.querySelectorAll('tr[data-bulk-student-type]'));
    const healthBulkRequestMemberLabel = @json(isset($bulkRequestRecordLabel) ? $bulkRequestRecordLabel : 'employee');
    const healthBulkRequestIsStudent = @json(isset($bulkRequestIsStudent) && $bulkRequestIsStudent);
    const healthTableTools = healthRecordsOverviewFilterBtn?.closest('.health-table-tools');
    if (healthTableTools && healthFilterModal) {
        healthTableTools.appendChild(healthFilterModal);
    }
    const highlightedHealthId = @json($highlightHealthId);
    const healthRecordsSearchInput = document.getElementById('recordSearch');
    const healthRecordsSearchShell = document.getElementById('healthRecordsSearchShell');
    const healthRecordsSearchToggle = document.getElementById('healthRecordsSearchToggle');
    const healthRows = Array.from(document.querySelectorAll('#healthTable tbody tr[data-health-row]'));
    const verifyApprovalModal = document.getElementById('verifyApprovalModal');
    const verifyApprovalCloseBtn = document.getElementById('verifyApprovalCloseBtn');
    const verifyApprovalCancelBtn = document.getElementById('verifyApprovalCancelBtn');
    const verifyApprovalStudentName = document.getElementById('verifyApprovalStudentName');
    const verifyApprovalStudentNumber = document.getElementById('verifyApprovalStudentNumber');
    const verifyApprovalStudentCourse = document.getElementById('verifyApprovalStudentCourse');
    const verifyApprovalReferenceNumber = document.getElementById('verifyApprovalReferenceNumber');
    const verificationConditionGrid = document.getElementById('verificationConditionGrid');
    const verifyApprovalForm = document.getElementById('verifyApprovalForm');
    const verifyApprovalApproveBtn = document.getElementById('verifyApprovalApproveBtn');
    const verifyPendingBtn = document.getElementById('verifyPendingBtn');
    const verifyResubmissionBtn = document.getElementById('verifyResubmissionBtn');
    const verifyResubmissionPanel = document.getElementById('verifyResubmissionPanel');
    const verifyClearanceStatus = document.getElementById('verifyClearanceStatus');
    const verifyMedicalRemarks = document.getElementById('verifyMedicalRemarks');
    const verifyPendingReason = document.getElementById('verifyPendingReason');
    const verifyPendingReasonSelect = document.getElementById('verifyPendingReasonSelect');
    const verifyPendingReasonOther = document.getElementById('verifyPendingReasonOther');
    const verifyOtherReasonField = document.getElementById('verifyOtherReasonField');
    const verifyAssessmentStatus = document.getElementById('verifyAssessmentStatus');
    const verifyDocumentsValid = document.getElementById('verifyDocumentsValid');
    const verificationDocsToggle = document.getElementById('verificationDocsToggle');
    const verificationDocsGrid = document.getElementById('verificationDocsGrid');
    const verifyResubmissionInputs = Array.from(document.querySelectorAll('input[name="resubmission_required_documents[]"]'));
    const verifyDocumentResubmissionForm = document.getElementById('verifyDocumentResubmissionForm');
    const verifyNeedsDocumentResubmission = document.getElementById('verifyNeedsDocumentResubmission');
    const verifyProposedWalkinBtn = document.getElementById('verifyDocumentResubmissionSubmit');
    const verifyContinueToWalkinBtn = document.getElementById('verifyContinueToWalkinBtn');
    const verifyApplicantNextStepWrap = document.getElementById('verifyApplicantNextStepWrap');
    const verifyApplicantNextStep = document.getElementById('verifyApplicantNextStep');
    const verifyApplicantNextStepMenu = document.getElementById('verifyApplicantNextStepMenu');
    const verifyWithdrawHealthRecordForm = document.getElementById('verifyWithdrawHealthRecordForm');
    const verifyWithdrawHealthRecordBtn = document.getElementById('verifyWithdrawHealthRecordBtn');
    const verifyRegularStudentDecisionForm = document.getElementById('verifyRegularStudentDecisionForm');
    const verifyRegularStudentDecisionStatus = document.getElementById('verifyRegularStudentDecisionStatus');
    const verifyRegularStudentDocumentsValid = document.getElementById('verifyRegularStudentDocumentsValid');
    const verifyRegularStudentApproveBtn = document.getElementById('verifyRegularStudentApproveBtn');
    const studentHealthApprovalConfirmModal = document.getElementById('studentHealthApprovalConfirmModal');
    const studentHealthApprovalConfirmCopy = document.getElementById('studentHealthApprovalConfirmCopy');
    const studentHealthApprovalConfirmCancel = document.getElementById('studentHealthApprovalConfirmCancel');
    const studentHealthApprovalConfirmProceed = document.getElementById('studentHealthApprovalConfirmProceed');
    const verifyDocumentResubmissionPanel = document.getElementById('verifyDocumentResubmissionPanel');
    const verifyDocumentResubmissionSubmit = document.getElementById('verifyDocumentResubmissionSubmit');
    const verifyDocumentResubmissionRemarks = document.getElementById('verifyDocumentResubmissionRemarks');
    const verifyDocumentResubmissionReason = document.getElementById('verifyDocumentResubmissionReason');
    const verifyNeedsHealthFormCorrection = document.getElementById('verifyNeedsHealthFormCorrection');
    const verifyDocumentResubmissionInputs = Array.from(document.querySelectorAll('#verifyDocumentResubmissionForm input[name="resubmission_required_documents[]"]'));
    let activeHealthRecordReviewPayload = {};
    let hasMultipleApplicantReviewDestinations = false;
    let hasAvailableReviewDestination = false;
    let canDecideRegularStudentRecord = false;
    let studentHealthApprovalConfirmed = false;
    let regularStudentTimeInRequest = Promise.resolve(true);

    function setApplicantAssessmentMenuOpen(isOpen) {
        if (!verifyApplicantNextStepMenu || !verifyContinueToWalkinBtn) return;
        verifyApplicantNextStepMenu.hidden = !isOpen;
        verifyContinueToWalkinBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    }

    window.configureHealthRecordReviewDestination = function (payload) {
        const isNewRecord = payload && typeof payload === 'object';
        if (isNewRecord) {
            activeHealthRecordReviewPayload = payload;
        }

        const recordPayload = activeHealthRecordReviewPayload || {};
        const recordType = String(recordPayload.record_type || '').toLowerCase();
        const isApplicantWorkflow = recordPayload.applicant_review_workflow === true
            || ['applicant', 'transferee'].includes(recordType);
        const isRegularStudent = recordPayload.is_regular_student === true;
        const destinations = {
            encode: String(recordPayload.walkin_encode_url || ''),
            final_review: String(recordPayload.walkin_url || ''),
        };
        const options = verifyApplicantNextStep ? Array.from(verifyApplicantNextStep.options) : [];
        const validOptions = options.filter(function (option) {
            const isAvailable = Boolean(destinations[option.value]);
            option.hidden = !isAvailable;
            option.disabled = !isAvailable;
            return isAvailable;
        });
        const status = String(recordPayload.clearance_status || '').trim().toLowerCase();
        canDecideRegularStudentRecord = isRegularStudent
            && @json($canSignHealth)
            && Boolean(recordPayload.approve_url)
            && !['issued', 'fully cleared', 'withdrawn'].includes(status);
        if (isNewRecord) {
            regularStudentTimeInRequest = canDecideRegularStudentRecord
                ? fetch(@json(url($basePrefix . '/walkin/final-review/time-in')), {
                    method: 'POST', credentials: 'same-origin',
                    headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
                    body: JSON.stringify({record_type: 'student', profile_id: Number(recordPayload.id)}),
                }).then(response => response.ok).catch(() => false)
                : Promise.resolve(true);
        }
        if (verifyRegularStudentDecisionForm) {
            verifyRegularStudentDecisionForm.setAttribute('action', recordPayload.approve_url || '');
        }
        if (verifyRegularStudentApproveBtn) {
            verifyRegularStudentApproveBtn.hidden = !canDecideRegularStudentRecord;
        }
        if (verifyWithdrawHealthRecordBtn) {
            verifyWithdrawHealthRecordBtn.hidden = isRegularStudent;
        }
        let selectedStep = isNewRecord
            ? (status === 'for final review' ? 'final_review' : 'encode')
            : (verifyApplicantNextStep?.value || (status === 'for final review' ? 'final_review' : 'encode'));

        if (!validOptions.some(function (option) { return option.value === selectedStep; })) {
            selectedStep = validOptions[0]?.value || '';
        }
        if (verifyApplicantNextStep && selectedStep) {
            verifyApplicantNextStep.value = selectedStep;
        }

        hasMultipleApplicantReviewDestinations = isApplicantWorkflow && validOptions.length > 1;
        hasAvailableReviewDestination = isApplicantWorkflow
            ? validOptions.length > 0
            : Boolean(recordPayload.walkin_url);
        const isResubmissionRequested = Boolean(verifyNeedsDocumentResubmission?.checked);
        setApplicantAssessmentMenuOpen(false);
        if (verifyApplicantNextStepWrap) {
            verifyApplicantNextStepWrap.classList.toggle('is-direct-review', !hasMultipleApplicantReviewDestinations);
            verifyApplicantNextStepWrap.hidden = isRegularStudent || isResubmissionRequested || !hasAvailableReviewDestination;
        }

        const destination = isApplicantWorkflow
            ? (destinations[selectedStep] || '')
            : String(recordPayload.walkin_url || '');
        const continueLabel = isApplicantWorkflow ? 'Continue Assessment' : 'Continue to Approval';

        if (verifyContinueToWalkinBtn) {
            verifyContinueToWalkinBtn.dataset.walkinUrl = destination;
            verifyContinueToWalkinBtn.disabled = !hasAvailableReviewDestination;
            verifyContinueToWalkinBtn.hidden = isRegularStudent || !hasAvailableReviewDestination;
            verifyContinueToWalkinBtn.setAttribute('aria-haspopup', hasMultipleApplicantReviewDestinations ? 'menu' : 'false');
            if (hasMultipleApplicantReviewDestinations) {
                verifyContinueToWalkinBtn.setAttribute('aria-controls', 'verifyApplicantNextStepMenu');
            } else {
                verifyContinueToWalkinBtn.removeAttribute('aria-controls');
            }
            const label = verifyContinueToWalkinBtn.querySelector('span');
            if (label) label.textContent = continueLabel;
        }
    };

    verifyApplicantNextStep?.addEventListener('change', function () {
        window.configureHealthRecordReviewDestination();
    });

    function syncDocumentResubmissionActionState() {
        const isChecked = Boolean(verifyNeedsDocumentResubmission?.checked);
        const isRegularStudent = activeHealthRecordReviewPayload.is_regular_student === true;
        if (verifyContinueToWalkinBtn) {
            verifyContinueToWalkinBtn.hidden = isRegularStudent || isChecked || !hasAvailableReviewDestination;
        }
        if (verifyApplicantNextStepWrap) {
            verifyApplicantNextStepWrap.hidden = isRegularStudent || isChecked || !hasAvailableReviewDestination;
        }
        if (verifyRegularStudentApproveBtn) {
            verifyRegularStudentApproveBtn.hidden = !canDecideRegularStudentRecord || isChecked;
        }
        if (isChecked) setApplicantAssessmentMenuOpen(false);
        if (!verifyProposedWalkinBtn) return;
        verifyProposedWalkinBtn.hidden = !isChecked;
        verifyProposedWalkinBtn.classList.toggle('is-hidden', !isChecked);
        verifyProposedWalkinBtn.disabled = !isChecked || !verifyDocumentResubmissionForm?.getAttribute('action');
    }

    window.syncVerificationResubmissionActionState = syncDocumentResubmissionActionState;

    function navigateToHealthReview(url, step) {
        const targetUrl = String(url || '').trim();
        if (!targetUrl) return;

        if (verifyContinueToWalkinBtn) verifyContinueToWalkinBtn.disabled = true;
        window.AdminLoading?.showAction(
            step === 'encode' ? 'Opening Assessment' : 'Opening Final Review',
            'Preparing the selected review page.',
            'generic'
        );
        window.location.assign(targetUrl);
    }

    healthRecordsSearchShell?.addEventListener('submit', function (event) {
        event.preventDefault();
    });

    function setHealthFilterModalOpen(isOpen) {
        if (!healthFilterModal) return;
        if (isOpen) {
            setHealthMoreActionsOpen(false);
        }
        healthFilterModal.classList.toggle('is-open', isOpen);
        healthFilterModal.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
        healthFilterToggle?.classList.toggle('is-open', isOpen);
        healthRecordsOverviewFilterBtn?.classList.toggle('is-open', isOpen);
        healthRecordsOverviewFilterBtn?.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        if (!isOpen) {
            document.querySelectorAll('.health-filter-select-wrap.is-open').forEach(function (wrap) {
                wrap.classList.remove('is-open');
            });
        }
    }

    function setHealthMoreActionsOpen(isOpen) {
        if (!healthMoreActions || !healthMoreActionsToggle || !healthMoreActionsMenu) return;
        healthMoreActions.classList.toggle('is-open', isOpen);
        healthMoreActionsToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        healthMoreActionsMenu.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
    }

    function syncHealthBulkRequestSelectionCount() {
        const visibleMembers = healthBulkRequestMembers.filter(function (input) {
            return !input.closest('tr')?.hidden;
        });
        const selectedCount = visibleMembers.filter(function (input) {
            return input.checked;
        }).length;
        const totalCount = visibleMembers.length;
        if (healthBulkRequestSelectionCount) {
            healthBulkRequestSelectionCount.textContent = selectedCount + ' selected';
        }
        if (healthBulkRequestFooterSelectionCount) {
            healthBulkRequestFooterSelectionCount.textContent = selectedCount + ' selected';
        }
        if (healthBulkRequestToggleSelection) {
            const allSelected = totalCount > 0 && selectedCount === totalCount;
            healthBulkRequestToggleSelection.classList.toggle('is-all-selected', allSelected);
            healthBulkRequestToggleSelection.setAttribute('aria-pressed', allSelected ? 'true' : 'false');
            healthBulkRequestToggleSelection.setAttribute('aria-label', allSelected ? 'Unselect all ' + healthBulkRequestMemberLabel + 's' : 'Select all ' + healthBulkRequestMemberLabel + 's');
            healthBulkRequestToggleSelection.disabled = totalCount === 0;
        }
        healthBulkRequestMembers.forEach(function (input) {
            input.required = false;
        });
        if (visibleMembers[0]) {
            visibleMembers[0].required = selectedCount === 0;
        }
        if (healthBulkRequestSend) {
            healthBulkRequestSend.disabled = totalCount === 0 || selectedCount === 0 || !healthBulkRequestCategory?.value;
        }
    }

    function applyHealthBulkRequestStudentTypeFilter() {
        if (!healthBulkRequestStudentType) return;

        const selectedType = healthBulkRequestIsStudent ? healthBulkRequestStudentType.value : '';
        const searchTerm = (healthBulkRequestSearch?.value || '').trim().toLowerCase();
        healthBulkRequestRows.forEach(function (row) {
            const rowSearch = String(row.dataset.bulkStudentSearch || row.textContent || '').toLowerCase();
            const matchesType = selectedType === '' || row.dataset.bulkStudentType === selectedType;
            const matchesSearch = searchTerm === '' || rowSearch.includes(searchTerm);
            const matches = matchesType && matchesSearch;
            row.hidden = !matches;
            if (!matches) {
                row.querySelector('.health-bulk-request-member-checkbox')?.removeAttribute('checked');
                const checkbox = row.querySelector('.health-bulk-request-member-checkbox');
                if (checkbox) checkbox.checked = false;
            }
        });
        syncHealthBulkRequestSelectionCount();
    }

    function setHealthBulkRequestModalOpen(isOpen) {
        if (!healthBulkRequestModal) return;
        healthBulkRequestModal.classList.toggle('is-open', isOpen);
        healthBulkRequestModal.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
        document.body.classList.toggle('health-bulk-request-modal-open', isOpen);
        if (isOpen) {
            syncHealthBulkRequestSelectionCount();
        }
    }

    document.querySelectorAll('.health-filter-custom-source').forEach(function (select) {
        const wrap = select.closest('.health-filter-select-wrap');
        if (!wrap || wrap.dataset.customReady === '1') return;

        wrap.dataset.customReady = '1';
        wrap.classList.add('has-custom-dropdown');

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'health-filter-custom-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        const menu = document.createElement('div');
        menu.className = 'health-filter-custom-menu';
        menu.setAttribute('role', 'listbox');

        function selectedOption() {
            return select.options[select.selectedIndex] || select.options[0];
        }

        function syncTrigger() {
            const option = selectedOption();
            trigger.textContent = option ? option.textContent.trim() : '';
            menu.querySelectorAll('.health-filter-custom-option').forEach(function (button) {
                button.classList.toggle('is-selected', button.dataset.value === select.value);
                button.setAttribute('aria-selected', button.dataset.value === select.value ? 'true' : 'false');
            });
        }

        function renderOptions() {
            menu.replaceChildren();
            Array.prototype.forEach.call(select.options, function (option) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'health-filter-custom-option';
                button.dataset.value = option.value;
                const buttonLabel = document.createElement('span');
                buttonLabel.textContent = option.textContent.trim();
                button.appendChild(buttonLabel);
                button.setAttribute('role', 'option');
                button.addEventListener('click', function () {
                    select.value = option.value;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    syncTrigger();
                    wrap.classList.remove('is-open');
                    trigger.setAttribute('aria-expanded', 'false');
                });
                menu.appendChild(button);
            });
        }
        renderOptions();

        trigger.addEventListener('click', function () {
            const willOpen = !wrap.classList.contains('is-open');
            document.querySelectorAll('.health-filter-select-wrap.is-open').forEach(function (openWrap) {
                if (openWrap !== wrap) {
                    openWrap.classList.remove('is-open');
                    const openTrigger = openWrap.querySelector('.health-filter-custom-trigger');
                    if (openTrigger) openTrigger.setAttribute('aria-expanded', 'false');
                }
            });
            wrap.classList.toggle('is-open', willOpen);
            trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });

        select.addEventListener('change', syncTrigger);
        select.addEventListener('health-options-updated', function () {
            renderOptions();
            syncTrigger();
            wrap.classList.remove('is-open');
            trigger.setAttribute('aria-expanded', 'false');
        });
        wrap.appendChild(trigger);
        wrap.appendChild(menu);
        syncTrigger();
    });

    function syncHealthStudentTypeFilterVisibility() {
        if (!healthUserTypeFilter || !healthStudentTypeFilterField) return;

        const isStudent = healthUserTypeFilter.value === 'student';
        healthStudentTypeFilterField.hidden = !isStudent;
        if (!isStudent && healthStudentTypeFilter && healthStudentTypeFilter.value !== '') {
            healthStudentTypeFilter.value = '';
            healthStudentTypeFilter.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    healthUserTypeFilter?.addEventListener('change', syncHealthStudentTypeFilterVisibility);
    syncHealthStudentTypeFilterVisibility();

    function syncHealthCourseFilter() {
        const select = document.getElementById('courseFilter');
        if (!select || !healthUserTypeFilter) return;
        const choices = JSON.parse(select.dataset.courseChoices || '{}');
        const config = choices[healthUserTypeFilter.value] || choices[''];
        if (!config) return;

        const previous = select.value;
        const label = document.querySelector('label[for="courseFilter"]');
        if (label) label.textContent = config.label;
        select.replaceChildren(new Option(config.placeholder, ''), ...config.options.map(function (option) {
            return new Option(option.label, option.value);
        }));
        select.value = config.options.some(option => option.value === previous) ? previous : '';
        select.dispatchEvent(new Event('health-options-updated'));
    }

    healthUserTypeFilter?.addEventListener('change', syncHealthCourseFilter);
    syncHealthCourseFilter();

    document.addEventListener('click', function (event) {
        if (event.target.closest('.health-filter-select-wrap')) return;

        document.querySelectorAll('.health-filter-select-wrap.is-open').forEach(function (wrap) {
            wrap.classList.remove('is-open');
            const trigger = wrap.querySelector('.health-filter-custom-trigger');
            if (trigger) trigger.setAttribute('aria-expanded', 'false');
        });
    });

    healthRecordsOverviewFilterBtn?.addEventListener('click', function () {
        setHealthFilterModalOpen(!healthFilterModal?.classList.contains('is-open'));
    });

    healthMoreActionsToggle?.addEventListener('click', function () {
        const willOpen = !healthMoreActions?.classList.contains('is-open');
        if (willOpen) {
            setHealthFilterModalOpen(false);
        }
        setHealthMoreActionsOpen(willOpen);
    });

    healthBulkRequestOpen?.addEventListener('click', function () {
        setHealthMoreActionsOpen(false);
        if (healthBulkRequestIsStudent && typeof window.openClinicStudentFormChoice === 'function') {
            window.openClinicStudentFormChoice(function (mode) {
                window.configureClinicStudentForm(healthBulkRequestForm, mode);
                setHealthBulkRequestModalOpen(true);
            });
            return;
        }
        setHealthBulkRequestModalOpen(true);
    });
    document.getElementById('healthBulkRequestBack')?.addEventListener('click', function () {
        setHealthBulkRequestModalOpen(false);
        healthBulkRequestOpen?.click();
    });

    healthBulkRequestToggleSelection?.addEventListener('click', function () {
        const visibleMembers = healthBulkRequestMembers.filter(function (input) {
            return !input.closest('tr')?.hidden;
        });
        const allSelected = visibleMembers.length > 0 && visibleMembers.every(function (input) {
            return input.checked;
        });
        visibleMembers.forEach(function (input) {
            input.checked = !allSelected;
        });
        syncHealthBulkRequestSelectionCount();
    });

    healthBulkRequestMembers.forEach(function (input) {
        input.addEventListener('change', syncHealthBulkRequestSelectionCount);
    });
    healthBulkRequestCategory?.addEventListener('change', syncHealthBulkRequestSelectionCount);
    healthBulkRequestStudentType?.addEventListener('change', applyHealthBulkRequestStudentTypeFilter);
    healthBulkRequestSearch?.addEventListener('input', applyHealthBulkRequestStudentTypeFilter);
    applyHealthBulkRequestStudentTypeFilter();
    syncHealthBulkRequestSelectionCount();

    healthBulkRequestForm?.addEventListener('submit', function (event) {
        const hasSelectedMembers = healthBulkRequestMembers.some(function (input) {
            return input.checked;
        });
        if (!hasSelectedMembers) {
            event.preventDefault();
            healthBulkRequestMembers[0]?.focus();
            return;
        }

        if (!healthBulkRequestCategory?.value) {
            event.preventDefault();
            healthBulkRequestCategory?.reportValidity();
            healthBulkRequestCategory?.closest('.health-filter-select-wrap')?.querySelector('.health-filter-custom-trigger')?.focus();
            return;
        }

    });

    healthBulkRequestModal?.addEventListener('click', function (event) {
        if (event.target === healthBulkRequestModal) {
            setHealthBulkRequestModalOpen(false);
        }
    });

    document.querySelectorAll('[data-health-bulk-request-close]').forEach(function (button) {
        button.addEventListener('click', function () {
            setHealthBulkRequestModalOpen(false);
        });
    });

    healthFilterToggle?.addEventListener('click', function () {
        setHealthFilterModalOpen(true);
    });

    healthFilterCloseBtn?.addEventListener('click', function () {
        setHealthFilterModalOpen(false);
    });

    healthFilterModal?.addEventListener('click', function (event) {
        if (event.target === healthFilterModal) {
            setHealthFilterModalOpen(false);
        }
    });

    document.addEventListener('click', function (event) {
        if (!healthFilterModal?.classList.contains('is-open')) return;
        if (healthFilterModal.contains(event.target)) return;
        if (healthRecordsOverviewFilterBtn?.contains(event.target)) return;
        setHealthFilterModalOpen(false);
    });

    document.addEventListener('click', function (event) {
        if (!healthMoreActions?.classList.contains('is-open')) return;
        if (healthMoreActions.contains(event.target)) return;
        setHealthMoreActionsOpen(false);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !healthMoreActions?.classList.contains('is-open')) return;
        setHealthMoreActionsOpen(false);
        healthMoreActionsToggle?.focus();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !healthBulkRequestModal?.classList.contains('is-open')) return;
        setHealthBulkRequestModalOpen(false);
        healthBulkRequestOpen?.focus();
    });

    function syncDocumentResubmissionReason() {
        if (!verifyDocumentResubmissionReason) {
            return;
        }

        const remarks = verifyDocumentResubmissionRemarks ? verifyDocumentResubmissionRemarks.value.trim() : '';
        const needsHealthFormCorrection = Boolean(verifyNeedsHealthFormCorrection && verifyNeedsHealthFormCorrection.checked);
        let reason = remarks !== ''
            ? 'Document Resubmission: ' + remarks
            : 'Document Resubmission';

        if (needsHealthFormCorrection && reason.toLowerCase().indexOf('health form correction') === -1) {
            reason += '\nHealth Form Correction';
        }

        verifyDocumentResubmissionReason.value = reason;
    }

    function resetDocumentResubmissionForm(payload) {
        const recordPayload = payload || {};
        if (window.configureHealthRecordCorrection) window.configureHealthRecordCorrection(recordPayload);
        if (verifyDocumentResubmissionForm) {
            verifyDocumentResubmissionForm.setAttribute('action', recordPayload.resubmission_url || '');
        }
        if (verifyWithdrawHealthRecordForm) {
            verifyWithdrawHealthRecordForm.setAttribute('action', recordPayload.withdraw_url || '');
        }
        if (verifyWithdrawHealthRecordBtn) {
            verifyWithdrawHealthRecordBtn.disabled = !recordPayload.withdraw_url || recordPayload.withdraw_allowed === false;
            verifyWithdrawHealthRecordBtn.title = !recordPayload.withdraw_url
                ? 'Withdrawal is unavailable for this record.'
                : (recordPayload.withdraw_disabled_reason || '');
        }

        if (verifyNeedsDocumentResubmission) {
            verifyNeedsDocumentResubmission.checked = false;
        }
        window.configureHealthRecordReviewDestination(recordPayload);
        syncDocumentResubmissionActionState();

        if (verifyDocumentResubmissionPanel) {
            verifyDocumentResubmissionPanel.classList.remove('is-open');
        }

        if (verifyDocumentResubmissionSubmit) {
            verifyDocumentResubmissionSubmit.disabled = true;
        }

        if (verifyDocumentResubmissionRemarks) {
            verifyDocumentResubmissionRemarks.value = '';
            verifyDocumentResubmissionRemarks.disabled = true;
        }

        verifyDocumentResubmissionInputs.forEach(function (input) {
            input.checked = false;
            input.disabled = true;
        });
        if (verifyNeedsHealthFormCorrection) {
            verifyNeedsHealthFormCorrection.checked = false;
            verifyNeedsHealthFormCorrection.disabled = true;
        }

        syncDocumentResubmissionReason();
    }

    function setHealthFilterOpenState(isOpen) {
        if (!healthFilterToggle || !healthFilterModal) {
            return;
        }

        healthFilterToggle.classList.toggle('is-open', isOpen);
        healthFilterToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        healthFilterModal.classList.toggle('is-open', isOpen);
        healthFilterModal.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
    }

    if (healthFilterToggle && healthFilterModal) {
        healthFilterToggle.addEventListener('click', function () {
            setHealthFilterOpenState(true);
        });
    }

    if (healthFilterCloseBtn) {
        healthFilterCloseBtn.addEventListener('click', function () {
            setHealthFilterOpenState(false);
        });
    }

    if (healthFilterModal) {
        healthFilterModal.addEventListener('click', function (event) {
            if (event.target === healthFilterModal) {
                setHealthFilterOpenState(false);
            }
        });
    }

    if (healthFilterForm) {
        healthFilterForm.addEventListener('submit', function () {
            setHealthFilterOpenState(false);
        });
    }

    if (highlightedHealthId) {
        window.addEventListener('DOMContentLoaded', function () {
            const highlightedRow = document.querySelector('[data-health-row][data-health-id="' + highlightedHealthId + '"]');
            if (highlightedRow) {
                highlightedRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
                window.setTimeout(function () {
                    highlightedRow.classList.remove('health-highlight-row');

                    const url = new URL(window.location.href);
                    if (url.searchParams.has('highlight_health')) {
                        url.searchParams.delete('highlight_health');
                        window.history.replaceState({}, document.title, url.toString());
                    }
                }, 5000);
            }
        });
    }

    if (healthRecordsSearchInput) {
        healthRecordsSearchInput.addEventListener('input', function () {
            const searchTerm = this.value.trim().toLowerCase();

            healthRows.forEach(function (row) {
                const rowText = row.innerText.toLowerCase();
                row.style.display = rowText.includes(searchTerm) ? '' : 'none';
            });
        });
    }

    window.addEventListener('DOMContentLoaded', function () {
        const params = new URLSearchParams(window.location.search);
        const requestedTab = params.get('tab');
        if (requestedTab === 'pending_approval') {
            const pendingApprovalInfoModal = document.getElementById('pendingApprovalInfoModal');
            if (pendingApprovalInfoModal) pendingApprovalInfoModal.style.display = 'flex';
            const assessmentProfileId = Number(@json(session('open_employee_assessment')));
            if (Number.isSafeInteger(assessmentProfileId) && assessmentProfileId > 0) {
                const reviewButton = document.querySelector('#pendingApprovalRecordsList [data-employee-profile-id="' + assessmentProfileId + '"] .js-open-verify-modal');
                if (reviewButton && typeof window.openHealthReviewFromButton === 'function') {
                    window.openHealthReviewFromButton(reviewButton);
                }
            }
            const studentProfileId = Number(@json(session('open_student_health_form')));
            if (Number.isSafeInteger(studentProfileId) && studentProfileId > 0) {
                const reviewButton = document.querySelector('#pendingApprovalRecordsList [data-student-health-profile-id="' + studentProfileId + '"] .js-open-verify-modal');
                if (reviewButton && typeof window.openHealthReviewFromButton === 'function') window.openHealthReviewFromButton(reviewButton);
            }
        } else if (requestedTab === 'pending_conditional') {
            const pendingConditionalInfoModal = document.getElementById('pendingConditionalInfoModal');
            if (pendingConditionalInfoModal) pendingConditionalInfoModal.style.display = 'flex';
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        const healthRecordsSearchShell = document.getElementById('healthRecordsSearchShell');
        const healthRecordsSearchInput = document.getElementById('recordSearch');
        const healthRecordsSearchToggle = document.getElementById('healthRecordsSearchToggle');

        if (healthRecordsSearchShell && healthRecordsSearchInput && healthRecordsSearchToggle) {
            const setHealthRecordsSearchOpenState = function (isOpen) {
                healthRecordsSearchShell.classList.toggle('is-open', isOpen);
                healthRecordsSearchToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            };

            setHealthRecordsSearchOpenState(healthRecordsSearchInput.value.trim() !== '');

            healthRecordsSearchToggle.addEventListener('click', function () {
                const shouldOpen = !healthRecordsSearchShell.classList.contains('is-open');
                setHealthRecordsSearchOpenState(shouldOpen);

                if (shouldOpen) {
                    window.requestAnimationFrame(function () {
                        healthRecordsSearchInput.focus();
                    });
                }
            });
        }
    });

    window.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-health-row][data-view-url]').forEach(function (row) {
            const viewUrl = row.getAttribute('data-view-url') || '';
            if (viewUrl.trim() === '') {
                return;
            }

            row.addEventListener('click', function (event) {
                if (event.target.closest('a, button, input, select, textarea, label')) {
                    return;
                }

                window.location.href = viewUrl;
            });
        });
    });

    const setVerifyApprovalModalOpenState = function (isOpen) {
        if (!verifyApprovalModal) {
            return;
        }

        verifyApprovalModal.classList.toggle('is-open', isOpen);
        verifyApprovalModal.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
        verifyApprovalModal.style.display = isOpen ? 'flex' : 'none';
    };

    if (verifyApprovalCloseBtn) {
        verifyApprovalCloseBtn.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            setVerifyApprovalModalOpenState(false);
        });
    }

    if (verifyApprovalCancelBtn) {
        verifyApprovalCancelBtn.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            setVerifyApprovalModalOpenState(false);
        });
    }

    if (verifyApprovalModal) {
        verifyApprovalModal.addEventListener('click', function (event) {
            event.stopPropagation();
            if (event.target === verifyApprovalModal) {
                setVerifyApprovalModalOpenState(false);
            }
        });
    }

    if (verifyNeedsDocumentResubmission) {
        verifyNeedsDocumentResubmission.addEventListener('change', function () {
            const isChecked = verifyNeedsDocumentResubmission.checked;

            if (verifyDocumentResubmissionPanel) {
                verifyDocumentResubmissionPanel.classList.toggle('is-open', isChecked);
            }

            syncDocumentResubmissionActionState();

            verifyDocumentResubmissionInputs.forEach(function (input) {
                input.disabled = !isChecked;
            });
            if (verifyNeedsHealthFormCorrection) {
                verifyNeedsHealthFormCorrection.disabled = !isChecked;
            }
            if (verifyDocumentResubmissionRemarks) {
                verifyDocumentResubmissionRemarks.disabled = !isChecked;
            }

            if (!isChecked) {
                verifyDocumentResubmissionInputs.forEach(function (input) {
                    input.checked = false;
                });
                if (verifyNeedsHealthFormCorrection) {
                    verifyNeedsHealthFormCorrection.checked = false;
                }
            }

            syncDocumentResubmissionReason();
        });
    }

    if (verifyDocumentResubmissionRemarks) {
        verifyDocumentResubmissionRemarks.addEventListener('input', syncDocumentResubmissionReason);
    }
    if (verifyNeedsHealthFormCorrection) {
        verifyNeedsHealthFormCorrection.addEventListener('change', syncDocumentResubmissionReason);
    }

    if (verifyDocumentResubmissionForm) {
        verifyDocumentResubmissionForm.addEventListener('submit', function (event) {
            syncDocumentResubmissionReason();

            if (!verifyNeedsDocumentResubmission || !verifyNeedsDocumentResubmission.checked) {
                event.preventDefault();
                if (verifyNeedsDocumentResubmission) {
                    verifyNeedsDocumentResubmission.setCustomValidity('Check Needs Document Resubmission first.');
                    verifyNeedsDocumentResubmission.reportValidity();
                    verifyNeedsDocumentResubmission.setCustomValidity('');
                }
                return;
            }

            const hasSelectedDocument = verifyDocumentResubmissionInputs.some(function (input) {
                return input.checked;
            });
            const hasHealthFormCorrection = Boolean(verifyNeedsHealthFormCorrection && verifyNeedsHealthFormCorrection.checked);

            if (!hasSelectedDocument && !hasHealthFormCorrection) {
                event.preventDefault();
                const firstInput = verifyDocumentResubmissionInputs[0] || verifyNeedsHealthFormCorrection;
                if (firstInput) {
                    firstInput.setCustomValidity('Select at least one document or Health Form Correction.');
                    firstInput.reportValidity();
                    firstInput.setCustomValidity('');
                }
                return;
            }

            if (!verifyDocumentResubmissionForm.getAttribute('action')) {
                event.preventDefault();
            }
        });
    }

    if (verifyContinueToWalkinBtn) {
        verifyContinueToWalkinBtn.addEventListener('click', function () {
            const recordType = String(activeHealthRecordReviewPayload.record_type || '').toLowerCase();
            const isApplicantWorkflow = activeHealthRecordReviewPayload.applicant_review_workflow === true
                || ['applicant', 'transferee'].includes(recordType);
            if (isApplicantWorkflow && hasMultipleApplicantReviewDestinations) {
                setApplicantAssessmentMenuOpen(verifyApplicantNextStepMenu?.hidden !== false);
                return;
            }

            const targetUrl = verifyContinueToWalkinBtn.dataset.walkinUrl || '';
            const selectedStep = verifyApplicantNextStep?.value || 'final_review';
            navigateToHealthReview(targetUrl, selectedStep);
        });
    }

    verifyApplicantNextStepMenu?.addEventListener('click', function (event) {
        const option = event.target.closest('[data-review-step]');
        if (!option || !verifyApplicantNextStep) return;

        const selectedStep = option.getAttribute('data-review-step');
        const isAvailable = Array.from(verifyApplicantNextStep.options).some(function (item) {
            return item.value === selectedStep && !item.disabled;
        });
        if (!isAvailable) return;

        verifyApplicantNextStep.value = selectedStep;
        window.configureHealthRecordReviewDestination();
        const targetUrl = verifyContinueToWalkinBtn?.dataset.walkinUrl || '';
        navigateToHealthReview(targetUrl, selectedStep);
    });

    document.addEventListener('click', function (event) {
        if (verifyApplicantNextStepMenu && !verifyApplicantNextStepWrap?.contains(event.target)) {
            setApplicantAssessmentMenuOpen(false);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && verifyApplicantNextStepMenu && !verifyApplicantNextStepMenu.hidden) {
            setApplicantAssessmentMenuOpen(false);
            verifyContinueToWalkinBtn?.focus();
            event.stopPropagation();
        }
    });

    if (verifyWithdrawHealthRecordForm) {
        const withdrawDialog = document.getElementById('withdrawHealthRecordDialog');
        let confirmedWithdrawAction = null;
        withdrawDialog?.querySelector('[data-withdraw-cancel]').addEventListener('click', () => withdrawDialog.close());
        withdrawDialog?.querySelector('[data-withdraw-confirm]').addEventListener('click', () => {
            if (!verifyWithdrawHealthRecordBtn || verifyWithdrawHealthRecordBtn.disabled) return;
            confirmedWithdrawAction = verifyWithdrawHealthRecordForm.getAttribute('action');
            verifyWithdrawHealthRecordForm.requestSubmit();
        });
        verifyWithdrawHealthRecordForm.addEventListener('submit', function (event) {
            if (!verifyWithdrawHealthRecordForm.getAttribute('action')) {
                event.preventDefault();
                return;
            }

            if (!confirmedWithdrawAction || confirmedWithdrawAction !== verifyWithdrawHealthRecordForm.getAttribute('action')) {
                event.preventDefault();
                confirmedWithdrawAction = null;
                if (withdrawDialog && !verifyWithdrawHealthRecordBtn?.disabled) {
                    withdrawDialog.showModal();
                    withdrawDialog.querySelector('[data-withdraw-cancel]').focus();
                }
                return;
            }

            confirmedWithdrawAction = null;
            document.querySelectorAll('dialog[open]').forEach(dialog => dialog.close());
            if (verifyWithdrawHealthRecordBtn) {
                verifyWithdrawHealthRecordBtn.disabled = true;
            }
        });
    }

    if (verifyRegularStudentDecisionForm) {
        verifyRegularStudentDecisionForm.addEventListener('submit', function (event) {
            const decision = event.submitter?.getAttribute('data-regular-decision') || '';
            if (!verifyRegularStudentDecisionForm.getAttribute('action')
                || decision !== 'Fully Cleared') {
                event.preventDefault();
                return;
            }

            if (verifyRegularStudentDecisionStatus) {
                verifyRegularStudentDecisionStatus.value = decision;
            }
            if (verifyRegularStudentDocumentsValid) {
                verifyRegularStudentDocumentsValid.value = '1';
            }

            if (!studentHealthApprovalConfirmed) {
                event.preventDefault();
                const studentName = String(activeHealthRecordReviewPayload.name || '').trim();
                if (studentHealthApprovalConfirmCopy) {
                    studentHealthApprovalConfirmCopy.textContent = studentName && studentName !== '-'
                        ? `Approve ${studentName}'s health record and issue the clearance?`
                        : "Approve this student's health record and issue the clearance?";
                }
                studentHealthApprovalConfirmModal?.classList.add('is-open');
                studentHealthApprovalConfirmModal?.setAttribute('aria-hidden', 'false');
                studentHealthApprovalConfirmProceed?.focus({ preventScroll: true });
                return;
            }

            studentHealthApprovalConfirmed = false;
            if (verifyRegularStudentApproveBtn) verifyRegularStudentApproveBtn.disabled = true;
        });
    }

    function closeStudentHealthApprovalConfirm() {
        studentHealthApprovalConfirmModal?.classList.remove('is-open');
        studentHealthApprovalConfirmModal?.setAttribute('aria-hidden', 'true');
        verifyRegularStudentApproveBtn?.focus({ preventScroll: true });
    }

    studentHealthApprovalConfirmCancel?.addEventListener('click', closeStudentHealthApprovalConfirm);
    studentHealthApprovalConfirmModal?.addEventListener('click', function (event) {
        if (event.target === studentHealthApprovalConfirmModal) closeStudentHealthApprovalConfirm();
    });
    studentHealthApprovalConfirmProceed?.addEventListener('click', async function () {
        if (!verifyRegularStudentDecisionForm?.getAttribute('action') || !verifyRegularStudentApproveBtn) return;
        studentHealthApprovalConfirmProceed.disabled = true;
        const openingRequest = regularStudentTimeInRequest;
        const timeInSaved = await openingRequest;
        studentHealthApprovalConfirmProceed.disabled = false;
        if (openingRequest !== regularStudentTimeInRequest) return;
        if (!timeInSaved) {
            if (studentHealthApprovalConfirmCopy) studentHealthApprovalConfirmCopy.textContent = 'Time In was not saved. Close and reopen the record before approving.';
            return;
        }
        studentHealthApprovalConfirmed = true;
        studentHealthApprovalConfirmModal?.classList.remove('is-open');
        studentHealthApprovalConfirmModal?.setAttribute('aria-hidden', 'true');
        verifyRegularStudentDecisionForm.requestSubmit(verifyRegularStudentApproveBtn);
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && studentHealthApprovalConfirmModal?.classList.contains('is-open')) {
            closeStudentHealthApprovalConfirm();
        }
    });

    // Read-only clinic status modals - wrapped in DOMContentLoaded to ensure elements exist
    document.addEventListener('DOMContentLoaded', function() {
        const pendingApprovalInfoBtn = document.getElementById('pendingApprovalInfoBtn');
        const pendingApprovalInfoModal = document.getElementById('pendingApprovalInfoModal');
        const closePendingApprovalInfoModal = document.getElementById('closePendingApprovalInfoModal');
        const pendingConditionalInfoBtn = document.getElementById('pendingConditionalInfoBtn');
        const pendingConditionalInfoModal = document.getElementById('pendingConditionalInfoModal');
        const closePendingConditionalInfoModal = document.getElementById('closePendingConditionalInfoModal');
        document.querySelectorAll('[data-submit-page-size]').forEach(function (select) {
            select.addEventListener('change', function () {
                this.form.submit();
            });
        });
        document.querySelectorAll('[data-readonly-expand]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.stopPropagation();
                const card = this.closest('.readonly-record-card');
                if (!card) return;
                const expanded = !card.classList.contains('is-expanded');
                card.classList.toggle('is-expanded', expanded);
                this.setAttribute('aria-expanded', expanded ? 'true' : 'false');
                const label = this.querySelector('span');
                if (label) label.textContent = expanded ? 'Hide' : 'View';
            });
        });
        [pendingApprovalInfoModal, pendingConditionalInfoModal].forEach(function (modal) {
            modal?.addEventListener('click', function (event) {
                if (event.target === modal) modal.style.display = 'none';
            });
        });
        const copyReferenceValue = function (value, button) {
            const text = (value || '').trim();
            if (!text) return;

            const markCopied = function () {
                const originalLabel = button ? (button.getAttribute('aria-label') || 'Copy reference number') : 'Copy reference number';
                if (button) {
                    window.clearTimeout(button._copyResetTimer);
                    button.classList.remove('is-copied');
                    void button.offsetWidth;
                    button.setAttribute('aria-label', 'Copied');
                    button.classList.add('is-copied');
                }
                if (!button) return;
                button._copyResetTimer = window.setTimeout(function () {
                    if (button) {
                        button.setAttribute('aria-label', originalLabel);
                        button.classList.remove('is-copied');
                    }
                }, 1000);
            };

            const fallbackCopy = function () {
                const tempInput = document.createElement('textarea');
                tempInput.value = text;
                tempInput.setAttribute('readonly', 'readonly');
                tempInput.style.position = 'fixed';
                tempInput.style.top = '0';
                tempInput.style.left = '-9999px';
                tempInput.style.opacity = '0';
                tempInput.style.pointerEvents = 'none';
                document.body.appendChild(tempInput);
                tempInput.focus();
                tempInput.select();
                tempInput.setSelectionRange(0, tempInput.value.length);

                try {
                    const copied = document.execCommand('copy');
                    if (!copied && navigator.clipboard) {
                        navigator.clipboard.writeText(text).then(markCopied);
                        return;
                    }
                    if (copied) {
                        markCopied();
                    }
                } catch (error) {
                    if (navigator.clipboard) {
                        navigator.clipboard.writeText(text).then(markCopied).catch(function () {});
                    }
                } finally {
                    document.body.removeChild(tempInput);
                }
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(markCopied).catch(fallbackCopy);
                return;
            }

            fallbackCopy();
        };

        const getReadonlyPagination = function (list) {
            if (!list?.id) return null;
            return document.querySelector(`[data-readonly-pagination="${list.id}"]`);
        };

        const paginateReadonlyList = function (list) {
            if (!list) return;

            const pagination = getReadonlyPagination(list);
            const cards = Array.from(list.querySelectorAll('.readonly-record-card'));
            const visibleCards = cards.filter(function (card) {
                return card.dataset.searchVisible !== '0';
            });
            const pageSizeControl = pagination?.querySelector('[data-pagination-page-size]');
            const rawPageSize = pageSizeControl?.value || pagination?.getAttribute('data-page-size') || '5';
            const pageSize = rawPageSize === 'all'
                ? Math.max(1, visibleCards.length)
                : Math.max(1, parseInt(rawPageSize, 10) || 5);
            const totalPages = Math.max(1, Math.ceil(visibleCards.length / pageSize));
            let currentPage = parseInt(list.dataset.currentPage || '1', 10);
            if (!Number.isFinite(currentPage) || currentPage < 1) currentPage = 1;
            if (currentPage > totalPages) currentPage = totalPages;
            list.dataset.currentPage = String(currentPage);

            cards.forEach(function (card) {
                card.style.display = 'none';
            });

            const startIndex = (currentPage - 1) * pageSize;
            const endIndex = startIndex + pageSize;
            visibleCards.slice(startIndex, endIndex).forEach(function (card) {
                card.style.display = '';
            });

            if (!pagination) return;

            const shouldShowPagination = visibleCards.length > 0;
            pagination.hidden = !shouldShowPagination;
            pagination.classList.toggle('is-visible', shouldShowPagination);

            const summary = pagination.querySelector('[data-pagination-summary]');
            if (summary) {
                const showingStart = visibleCards.length === 0 ? 0 : startIndex + 1;
                const showingEnd = Math.min(endIndex, visibleCards.length);
                summary.textContent = `Showing ${showingStart}-${showingEnd} of ${visibleCards.length}`;
            }

            const previousBtn = pagination.querySelector('[data-pagination-prev]');
            const nextBtn = pagination.querySelector('[data-pagination-next]');
            const currentBtn = pagination.querySelector('[data-pagination-current]');
            if (previousBtn) previousBtn.disabled = currentPage <= 1;
            if (nextBtn) nextBtn.disabled = currentPage >= totalPages;
            if (currentBtn) currentBtn.textContent = String(totalPages === 0 ? 1 : currentPage);
        };

        const filterReadonlyCards = function (input) {
            const listId = input?.getAttribute('data-readonly-modal-search') || '';
            const list = listId ? document.getElementById(listId) : null;
            if (!list) return;

            const query = (input.value || '').trim().toLowerCase();
            const category = document.querySelector(`[data-readonly-user-category="${listId}"]`)?.value || '';
            const cards = Array.from(list.querySelectorAll('.readonly-record-card'));
            let visibleCount = 0;

            cards.forEach(function (card) {
                const searchText = (card.getAttribute('data-search-text') || card.innerText || '').toLowerCase();
                const isVisible = (query === '' || searchText.includes(query))
                    && (category === ''
                        || (category === 'ladderized'
                            ? card.dataset.studentType === 'ladderized'
                            : card.dataset.userCategory === category
                                && (category !== 'student' || card.dataset.studentType !== 'ladderized')));
                card.dataset.searchVisible = isVisible ? '1' : '0';
                if (isVisible) {
                    visibleCount += 1;
                }
            });

            list.dataset.currentPage = '1';
            paginateReadonlyList(list);

            const emptyState = list.querySelector('[data-readonly-search-empty]');
            const initialEmptyState = list.querySelector('.pending-approval-empty');
            if (initialEmptyState) initialEmptyState.hidden = query !== '' || category !== '';
            if (emptyState) {
                emptyState.classList.toggle('is-visible', (query !== '' || category !== '') && visibleCount === 0);
            }
        };

        document.querySelectorAll('[data-readonly-modal-search]').forEach(function (input) {
            input.addEventListener('input', function () {
                filterReadonlyCards(input);
            });
        });

        document.querySelectorAll('[data-readonly-user-category]').forEach(function (select) {
            select.addEventListener('change', function () {
                const input = document.querySelector(`[data-readonly-modal-search="${select.dataset.readonlyUserCategory}"]`);
                filterReadonlyCards(input);
            });
        });

        document.querySelectorAll('[data-readonly-pagination]').forEach(function (pagination) {
            const listId = pagination.getAttribute('data-readonly-pagination') || '';
            const list = listId ? document.getElementById(listId) : null;
            if (!list) return;

            pagination.querySelector('[data-pagination-prev]')?.addEventListener('click', function () {
                list.dataset.currentPage = String(Math.max(1, parseInt(list.dataset.currentPage || '1', 10) - 1));
                paginateReadonlyList(list);
            });

            pagination.querySelector('[data-pagination-next]')?.addEventListener('click', function () {
                list.dataset.currentPage = String(parseInt(list.dataset.currentPage || '1', 10) + 1);
                paginateReadonlyList(list);
            });

            pagination.querySelector('[data-pagination-page-size]')?.addEventListener('change', function () {
                list.dataset.currentPage = '1';
                pagination.setAttribute('data-page-size', this.value || '5');
                paginateReadonlyList(list);
            });

            list.querySelectorAll('.readonly-record-card').forEach(function (card) {
                card.dataset.searchVisible = '1';
            });
            paginateReadonlyList(list);
        });

        const resetReadonlyModalSearch = function (modal) {
            modal?.querySelectorAll('[data-readonly-user-category]').forEach(function (select) {
                select.value = '';
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });
            modal?.querySelectorAll('[data-readonly-modal-search]').forEach(function (input) {
                input.value = '';
                filterReadonlyCards(input);
            });
        };

        if (pendingApprovalInfoBtn && pendingApprovalInfoModal) {
            pendingApprovalInfoBtn.addEventListener('click', function () {
                resetReadonlyModalSearch(pendingApprovalInfoModal);
                pendingApprovalInfoModal.style.display = 'flex';
                pendingApprovalInfoModal.querySelector('[data-readonly-modal-search]')?.focus();
            });
        }

        if (closePendingApprovalInfoModal && pendingApprovalInfoModal) {
            closePendingApprovalInfoModal.addEventListener('click', function () {
                pendingApprovalInfoModal.style.display = 'none';
            });
        }

        if (pendingConditionalInfoBtn && pendingConditionalInfoModal) {
            pendingConditionalInfoBtn.addEventListener('click', function () {
                resetReadonlyModalSearch(pendingConditionalInfoModal);
                pendingConditionalInfoModal.style.display = 'flex';
                pendingConditionalInfoModal.querySelector('[data-readonly-modal-search]')?.focus();
            });
        }

        if (closePendingConditionalInfoModal && pendingConditionalInfoModal) {
            closePendingConditionalInfoModal.addEventListener('click', function () {
                pendingConditionalInfoModal.style.display = 'none';
            });
        }

    });

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (char) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[char];
        });
    }

    function updateVerificationDocumentCount() {
        const grid = document.getElementById('verificationDocsGrid');
        const count = document.getElementById('verificationDocsCount');
        if (!grid || !count) return;

        const documents = grid.querySelectorAll('.verification-doc-card');
        const uploaded = grid.querySelectorAll('a.verification-doc-card[href]');
        count.textContent = uploaded.length + ' of ' + documents.length + ' documents uploaded';
    }

    function renderVerificationDocuments(documents, allowPreviews = false) {
        if (!verificationDocsGrid) return;
        const docs = Array.isArray(documents) ? documents : [];
        verificationDocsGrid.innerHTML = docs.map(function (doc) {
            if (doc && doc.url) {
                const docTitle = doc.title || 'Requirement';
                const isPhoto = /photo/i.test(docTitle);
                const isHealthForm = String(docTitle).toLowerCase() === 'health information form';
                const preview = window.PendingApprovalDocumentPreview?.render(doc, allowPreviews)
                    || `<span class="verification-doc-preview health-form-doc-preview" aria-hidden="true"><span class="health-form-doc-title">${escapeHtml(docTitle)}</span></span>`;
                const format = doc.format || (isPhoto ? 'Image file' : (isHealthForm ? 'PDF document' : 'Uploaded file'));
                return `
                    <a class="verification-doc-card" href="${escapeHtml(doc.url)}" target="_blank" rel="noopener noreferrer">
                        <strong>${escapeHtml(docTitle)}</strong>
                        <span class="verification-doc-status verification-doc-status-spacer" aria-hidden="true"></span>
                        ${preview}
                        <span class="verification-doc-meta">${format}</span>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" /></svg>
                        <span class="verification-doc-open"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.644C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.437 0 .644C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.964-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg><span>Open</span></span>
                    </a>
                `;
            }

            return `
                <div class="verification-doc-card is-missing">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636" /></svg>
                    <strong>${escapeHtml(doc && doc.title ? doc.title : 'Requirement')}</strong>
                    <span class="verification-doc-status">Missing upload</span>
                </div>
            `;
        }).join('');
        updateVerificationDocumentCount();
    }

    function syncApprovalButtonState() {
        if (!verifyApprovalApproveBtn) return;
        const canApprove = Boolean(verifyDocumentsValid && verifyDocumentsValid.checked)
            && verifyAssessmentStatus
            && verifyAssessmentStatus.value === 'Completed / Passed';
        verifyApprovalApproveBtn.disabled = !canApprove;
    }

    function setResubmissionPanelState(isOpen) {
        if (verifyResubmissionPanel) {
            verifyResubmissionPanel.classList.toggle('is-open', Boolean(isOpen));
        }

        verifyResubmissionInputs.forEach(function (input) {
            input.disabled = !isOpen;
            if (!isOpen) {
                input.checked = false;
            }
        });

        if (verifyNeedsHealthFormCorrection) {
            verifyNeedsHealthFormCorrection.disabled = !isOpen;
            if (!isOpen) {
                verifyNeedsHealthFormCorrection.checked = false;
            }
        }

        if (verifyDocumentResubmissionRemarks) {
            verifyDocumentResubmissionRemarks.disabled = !isOpen;
        }
    }

    function syncResubmissionReason() {
        if (!verifyPendingReason || !verifyPendingReasonSelect) {
            return '';
        }

        const selectedValue = verifyPendingReasonSelect.value;
        const isOther = selectedValue === 'others';
        const otherValue = verifyPendingReasonOther ? verifyPendingReasonOther.value.trim() : '';
        const reason = isOther ? otherValue : selectedValue;

        if (verifyOtherReasonField) {
            verifyOtherReasonField.classList.toggle('is-open', isOther);
        }

        if (verifyPendingReasonOther) {
            verifyPendingReasonOther.required = isOther;
        }

        verifyPendingReason.value = reason;
        return reason;
    }

    function getRecordPayloadFromRow(row) {
        let payload = {};
        try {
            payload = JSON.parse(row?.dataset.recordPayload || '{}');
        } catch (error) {
            payload = {};
        }

        return payload;
    }

    function reviewFallbackValue(primary, fallback) {
        let value = String(primary ?? '').trim();
        if (value === '' || value === '-') {
            value = String(fallback ?? '').trim();
        }
        return value || '-';
    }

    function reviewActionUrl(primary, fallback) {
        let value = String(primary ?? '').trim();
        if (value === '' || value === '-') {
            value = String(fallback ?? '').trim();
        }
        return value === '-' ? '' : value;
    }

    function openVerificationModalFromRow(row, button = null) {
        if (!row) return;
        const payload = getRecordPayloadFromRow(row);
        if (button) {
            payload.name = reviewFallbackValue(payload.name, button.getAttribute('data-review-name'));
            payload.email = reviewFallbackValue(payload.email, button.getAttribute('data-review-email'));
            payload.reference_number = reviewFallbackValue(payload.reference_number, button.getAttribute('data-review-reference'));
            payload.reference_label = reviewFallbackValue(payload.reference_label, button.getAttribute('data-review-reference-label'));
            payload.course = reviewFallbackValue(payload.course, button.getAttribute('data-review-course'));
            payload.student_id = reviewFallbackValue(payload.student_id, button.getAttribute('data-review-student-id'));
            payload.approve_url = reviewActionUrl(payload.approve_url, button.getAttribute('data-review-approve-url'));
            payload.resubmission_url = reviewActionUrl(payload.resubmission_url, button.getAttribute('data-review-resubmission-url'));
            payload.walkin_url = reviewActionUrl(payload.walkin_url, button.getAttribute('data-review-walkin-url'));
        }

        setVerifyApprovalModalTitle(payload);

        if (verifyApprovalStudentName) {
            verifyApprovalStudentName.textContent = payload.name || '-';
        }
        if (verifyApprovalStudentNumber) {
            verifyApprovalStudentNumber.textContent = payload.email || '-';
        }
        if (verifyApprovalStudentCourse) {
            verifyApprovalStudentCourse.textContent = payload.course || '-';
        }
        const verifyApprovalReferenceLabel = document.getElementById('verifyApprovalReferenceLabel');
        if (verifyApprovalReferenceLabel) {
            verifyApprovalReferenceLabel.textContent = payload.reference_label || 'Reference Number';
        }
        if (verifyApprovalReferenceNumber) {
            verifyApprovalReferenceNumber.textContent = payload.reference_number || '-';
        }
        if (verifyApprovalForm) {
            verifyApprovalForm.setAttribute('action', payload.approve_url || '');
        }
        resetDocumentResubmissionForm(payload);
        if (verifyMedicalRemarks) {
            verifyMedicalRemarks.value = payload.medical_condition_remarks || '';
        }
        if (verifyPendingReason) {
            verifyPendingReason.value = '';
        }
        if (verifyPendingReasonSelect) {
            verifyPendingReasonSelect.value = '';
        }
        if (verifyPendingReasonOther) {
            verifyPendingReasonOther.value = '';
        }
        syncResubmissionReason();
        if (verifyAssessmentStatus) {
            verifyAssessmentStatus.value = payload.physical_assessment_status || 'Not Yet Conducted';
        }
        if (verifyDocumentsValid) {
            verifyDocumentsValid.checked = Boolean(payload.documents_valid);
        }
        if (verifyClearanceStatus) {
            verifyClearanceStatus.value = 'Pending Resubmission';
        }
        verifyResubmissionInputs.forEach(function (input) {
            input.checked = false;
        });
        setResubmissionPanelState(true);
        if (verificationDocsGrid) {
            const documentsTemplate = row.querySelector('[data-review-documents-template]');
            if (documentsTemplate) {
                verificationDocsGrid.innerHTML = documentsTemplate.innerHTML.trim();
            }
        }
        if (verificationConditionGrid) {
            verificationConditionGrid.innerHTML = window.healthRecordConditionMarkup(payload);
        }
        if (!row.querySelector('[data-review-documents-template]')) {
            renderVerificationDocuments(payload.documents || [], payload.preview_documents === true);
        } else {
            updateVerificationDocumentCount();
        }
        setVerifyApprovalModalOpenState(true);
    }

    function openHealthReviewFromButtonEnhanced(button) {
        if (!button) return;
        const row = button.closest('[data-health-row]');

        openVerificationModalFromRow(row, button);
    }

    if (verificationDocsToggle && verificationDocsGrid) {
        verificationDocsToggle.addEventListener('click', function () {
            verificationDocsGrid.classList.toggle('is-open');
        });
    }

    [verifyDocumentsValid, verifyAssessmentStatus].forEach(function (input) {
        if (input) {
            input.addEventListener('change', syncApprovalButtonState);
        }
    });

    if (verifyPendingBtn && verifyClearanceStatus && verifyApprovalForm) {
        verifyPendingBtn.addEventListener('click', function (event) {
            verifyClearanceStatus.value = 'Pending/Conditional';
            setResubmissionPanelState(false);
            if (verifyPendingReason && verifyPendingReason.value.trim() === '') {
                event.preventDefault();
                verifyPendingReason.setCustomValidity('Nurse remarks are required for pending or conditional records.');
                verifyPendingReason.reportValidity();
                verifyPendingReason.setCustomValidity('');
            }
        });
    }

    if (verifyResubmissionBtn && verifyClearanceStatus && verifyApprovalForm) {
        verifyResubmissionBtn.addEventListener('click', function (event) {
            verifyClearanceStatus.value = 'Pending Resubmission';
            setResubmissionPanelState(true);
            const resubmissionReason = syncResubmissionReason();

            const hasSelectedDocument = verifyResubmissionInputs.some(function (input) {
                return input.checked;
            });

            if (!hasSelectedDocument) {
                event.preventDefault();
                const firstInput = verifyResubmissionInputs[0];
                if (firstInput) {
                    firstInput.setCustomValidity('Select at least one document for resubmission.');
                    firstInput.reportValidity();
                    firstInput.setCustomValidity('');
                }
                return;
            }

            if (resubmissionReason === '') {
                event.preventDefault();
                if (verifyPendingReasonSelect && verifyPendingReasonSelect.value === 'others' && verifyPendingReasonOther) {
                    verifyPendingReasonOther.setCustomValidity('Type the resubmission reason.');
                    verifyPendingReasonOther.reportValidity();
                    verifyPendingReasonOther.setCustomValidity('');
                    return;
                }
                if (verifyPendingReasonSelect) {
                    verifyPendingReasonSelect.setCustomValidity('Select a resubmission reason.');
                    verifyPendingReasonSelect.reportValidity();
                    verifyPendingReasonSelect.setCustomValidity('');
                }
            }
        });
    }

    if (verifyPendingReasonSelect) {
        verifyPendingReasonSelect.addEventListener('change', syncResubmissionReason);
    }

    if (verifyPendingReasonOther) {
        verifyPendingReasonOther.addEventListener('input', syncResubmissionReason);
    }

    if (verifyApprovalApproveBtn && verifyClearanceStatus) {
        verifyApprovalApproveBtn.addEventListener('click', function (event) {
            verifyClearanceStatus.value = 'Fully Cleared';
            setResubmissionPanelState(false);
            syncApprovalButtonState();
            if (verifyApprovalApproveBtn.disabled) {
                event.preventDefault();
            }
        });
    }

    (function initHealthRecordStatsLiveSync() {
        const statEndpoint = @json(route('admin.health_records.stats'));
        const statNodes = document.querySelectorAll('[data-health-record-stat]');

        if (!statEndpoint || statNodes.length === 0) {
            return;
        }

        const formatter = new Intl.NumberFormat();
        let healthRecordStatsTimer = null;
        let healthRecordStatsRequest = null;

        function currentQueryString() {
            const params = new URLSearchParams(window.location.search);
            params.delete('issued_page');
            return params.toString();
        }

        function renderStat(key, rawValue) {
            const numericValue = Number(rawValue || 0);
            const nextValue = formatter.format(Number.isFinite(numericValue) ? numericValue : 0);

            document.querySelectorAll(`[data-health-record-stat="${key}"]`).forEach(function (node) {
                if ((node.textContent || '').trim() === nextValue) {
                    return;
                }

                node.textContent = nextValue;
                node.classList.remove('is-live-updated');
                void node.offsetWidth;
                node.classList.add('is-live-updated');
            });
        }

        function pullStats() {
            if (document.hidden) {
                return;
            }

            if (healthRecordStatsRequest) {
                return;
            }

            const query = currentQueryString();
            const url = query ? `${statEndpoint}?${query}` : statEndpoint;

            healthRecordStatsRequest = fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Unable to load health record stats.');
                    }
                    return response.json();
                })
                .then(function (payload) {
                    const stats = payload && payload.stats ? payload.stats : {};
                    Object.keys(stats).forEach(function (key) {
                        renderStat(key, stats[key]);
                    });
                })
                .catch(function () {
                    // Stats are convenience-only. Keep the current page usable if polling fails.
                })
                .finally(function () {
                    healthRecordStatsRequest = null;
                });
        }

        // Initial counts are already rendered by the server; avoid repeating that work on page load.
        healthRecordStatsTimer = window.setInterval(pullStats, 30000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) pullStats();
        });

        window.addEventListener('beforeunload', function () {
            if (healthRecordStatsTimer) {
                window.clearInterval(healthRecordStatsTimer);
            }
        });
    })();

    (function initHealthSummaryLiveSync() {
        const liveFeedNode = document.getElementById('adminLiveAlertFeedUrl');
        if (!liveFeedNode) {
            return;
        }

        let feedUrl = '';
        try {
            feedUrl = JSON.parse(liveFeedNode.textContent || '""') || '';
        } catch (error) {
            feedUrl = '';
        }

        if (!feedUrl) {
            return;
        }

        let knownNotificationIds = new Set();
        let healthLivePollTimer = null;
        let hasHydratedLiveFeed = false;
        let healthLiveFeedRequest = null;

        const isHealthNotification = function (notification) {
            const id = (notification && notification.id ? String(notification.id) : '').trim();
            return id.startsWith('health-form:');
        };

        const hydrateKnownIds = function (payload) {
            const notifications = Array.isArray(payload && payload.notifications) ? payload.notifications : [];
            knownNotificationIds = new Set(
                notifications
                    .filter(isHealthNotification)
                    .map(function (notification) {
                        return String(notification.id);
                    })
            );
        };

        const pullFeed = function () {
            if (document.hidden || healthLiveFeedRequest) {
                return;
            }

            healthLiveFeedRequest = fetch(feedUrl, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                credentials: 'same-origin'
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Failed to fetch live health updates.');
                    }
                    return response.json();
                })
                .then(function (payload) {
                    const notifications = Array.isArray(payload && payload.notifications) ? payload.notifications : [];
                    const healthNotifications = notifications.filter(isHealthNotification);

                    if (!hasHydratedLiveFeed) {
                        hydrateKnownIds(payload);
                        hasHydratedLiveFeed = true;
                        return;
                    }

                    const hasNewHealthSubmission = healthNotifications.some(function (notification) {
                        return !knownNotificationIds.has(String(notification.id));
                    });

                    if (hasNewHealthSubmission) {
                        window.location.reload();
                        return;
                    }

                    hydrateKnownIds(payload);
                })
                .catch(function () {
                    // Keep the page usable if the live notification feed is temporarily unavailable.
                })
                .finally(function () {
                    healthLiveFeedRequest = null;
                });
        };

        pullFeed();
        healthLivePollTimer = window.setInterval(pullFeed, 15000);

        window.addEventListener('beforeunload', function () {
            if (healthLivePollTimer) {
                window.clearInterval(healthLivePollTimer);
            }
        });
    })();

    (function initPremiumSelects() {
        function enhance(select) {
            if (!select || select.dataset.premiumEnhanced === 'true') return;
            select.dataset.premiumEnhanced = 'true';
            select.classList.add('premium-select-native');

            const shell = document.createElement('div');
            shell.className = 'premium-select-shell';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'premium-select-button';
            if (select.hasAttribute('data-readonly-user-category')) {
                button.setAttribute('aria-label', 'Filter by user category');
            }
            const menu = document.createElement('div');
            menu.className = 'premium-select-menu';
            menu.setAttribute('role', 'listbox');

            function selectedText() {
                const option = select.options[select.selectedIndex];
                return option ? option.textContent.trim() : 'Select';
            }

            function rebuild() {
                button.textContent = selectedText();
                menu.innerHTML = '';
                Array.from(select.options).forEach(function(option) {
                    const item = document.createElement('button');
                    item.type = 'button';
                    item.className = 'premium-select-option';
                    item.dataset.value = option.value;
                    const itemLabel = document.createElement('span');
                    itemLabel.textContent = option.textContent.trim();
                    item.appendChild(itemLabel);
                    item.classList.toggle('is-selected', option.selected);
                    item.addEventListener('click', function() {
                        select.value = option.value;
                        shell.classList.remove('is-open');
                        rebuild();
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                    menu.appendChild(item);
                });
            }

            button.addEventListener('click', function(event) {
                event.stopPropagation();
                document.querySelectorAll('.premium-select-shell.is-open').forEach(function(openShell) {
                    if (openShell !== shell) openShell.classList.remove('is-open');
                });
                shell.classList.toggle('is-open');
            });

            select.parentNode.insertBefore(shell, select.nextSibling);
            shell.appendChild(select);
            shell.appendChild(button);
            shell.appendChild(menu);
            rebuild();
            select.addEventListener('change', rebuild);
        }

        document.querySelectorAll('.readonly-pagination-per-page-select, .readonly-user-category-select').forEach(enhance);
        document.addEventListener('click', function() {
            document.querySelectorAll('.premium-select-shell.is-open').forEach(function(shell) {
                shell.classList.remove('is-open');
            });
        });
    })();
</script>
@endpush
