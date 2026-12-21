@extends('layouts.admin')

@section('title', 'Manage Appointments')

@push('styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    body:has(.appointments-summary-card) .main {
        background:
            linear-gradient(180deg, rgba(255, 255, 255, 0.84), rgba(255, 255, 255, 0.84)),
            url('{{ asset("images/admin-bg-light.png") }}?v={{ is_file(public_path("images/admin-bg-light.png")) ? md5_file(public_path("images/admin-bg-light.png")) : "missing" }}') center center / 100% 100% no-repeat fixed !important;
    }

    html[data-theme="dark"] body:has(.appointments-summary-card) .main {
        background:
            linear-gradient(180deg, rgba(42, 14, 22, 0.78), rgba(42, 14, 22, 0.78)),
            url('{{ asset("images/admin-bg-dark.png") }}?v={{ is_file(public_path("images/admin-bg-dark.png")) ? md5_file(public_path("images/admin-bg-dark.png")) : "missing" }}') center center / 100% 100% no-repeat fixed !important;
    }

    /* Table Styling */
    .card {
        background: #fff;
        border-radius: 12px;
        padding: 24px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        box-shadow:
            0 4px 12px rgba(0,0,0,0.05),
            inset 0 1px 0 rgba(255,255,255,0.72);
    }

    .appointments-summary-card {
        position: relative;
        overflow: visible;
    }

    .appointments-summary-card::before {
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

    .appointments-summary-title {
        font-weight: 800;
        transform: none;
    }

    .appointments-summary-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        margin-bottom: 8px;
        padding-top: 18px;
    }
    
    table { width: 100%; border-collapse: collapse; margin-top: 15px; }
    
    h2,
    .card,
    .card *:not(.status):not(.type-badge):not(.btn-action):not(.dialog-btn):not(.btn-add-walkin):not(.appointment-action-menu-toggle):not(.appointment-action-menu-toggle *):not(.appointment-action-menu-item):not(.appointment-action-menu-state):not(.appointment-action-menu-item *):not(.appointment-action-menu-state *) {
        color: #111827;
    }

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
    .status { padding: 5px 10px; border-radius: 99px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
    .status.pending { background: #fff7ed; color: #c2410c; }
    .status.approved { background: #dcfce7; color: #15803d; }
    .status.cancelled { background: #fee2e2; color: #b91c1c; }
    .status.completed { background: #e0f2fe; color: #0369a1; }
    .status.expired { background: #f3f4f6; color: #4b5563; }
    .status.missed { background: #ffedd5; color: #9a3412; }
    
    /* Type Badges */
    .type-badge { padding: 4px 8px; border-radius: 6px; font-size: 10px; font-weight: 800; text-transform: uppercase; border: 1px solid; }
    .type-online { background: #eff6ff; color: #1d4ed8; border-color: #dbeafe; }
    .type-walkin { background: #fdf2f8; color: #be185d; border-color: #fce7f3; }

    /* Buttons */
    .btn-action {
        padding: 6px 10px;
        border-radius: 6px;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        border: none;
        transition: 0.2s;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-right: 4px;
    }
    .action-list {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }
    .appointment-action-menu-wrap {
        position: relative;
        display: inline-flex;
        justify-content: center;
        z-index: 5;
    }
    .appointment-action-menu-wrap.is-open {
        z-index: 60;
    }
    .appointment-action-menu-toggle {
        width: 122px;
        min-width: 122px;
        max-width: 122px;
        min-height: 38px;
        padding: 8px 14px;
        border-radius: 999px;
        border: 1px solid #8f2230;
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 0.01em;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        cursor: pointer;
        color: #ffffff !important;
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.10),
            0 10px 20px rgba(112, 19, 27, 0.18);
        transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    .appointment-action-menu-toggle,
    .appointment-action-menu-toggle span,
    .appointment-action-menu-toggle svg {
        color: #ffffff !important;
    }
    .appointment-action-menu-toggle:hover,
    .appointment-action-menu-wrap.is-open .appointment-action-menu-toggle {
        transform: translateY(-1px);
        border-color: #facc15;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.16),
            0 14px 24px rgba(112, 19, 27, 0.18);
    }
    .appointment-action-menu-toggle svg {
        width: 16px;
        height: 16px;
        flex: 0 0 auto;
        stroke-width: 2;
    }
    .appointment-action-menu {
        position: absolute;
        top: calc(100% + 10px);
        right: 0;
        min-width: 220px;
        padding: 8px;
        border-radius: 16px;
        background: #ffffff;
        border: 1px solid rgba(127, 29, 45, 0.12);
        box-shadow: 0 18px 32px rgba(15, 23, 42, 0.14);
        display: none;
        z-index: 30;
    }
    #apptTable,
    #apptTable tbody,
    #apptTable tr,
    #apptTable td {
        overflow: visible;
    }
    .appointment-action-menu-wrap.is-open .appointment-action-menu {
        display: grid;
        gap: 6px;
    }
    .appointment-action-menu-item,
    .appointment-action-menu-state {
        width: 100%;
        min-height: 40px;
        padding: 10px 12px;
        border-radius: 12px;
        font-size: 12px;
        font-weight: 800;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: flex-start;
        gap: 10px;
        border: 1px solid transparent;
        background: #f8fafc;
        color: #334155;
        transition: transform .16s ease, border-color .16s ease, background .16s ease, box-shadow .16s ease;
        cursor: pointer;
    }
    .appointment-action-menu-item:hover {
        transform: translateY(-1px);
        text-decoration: none;
        box-shadow: 0 10px 18px rgba(15, 23, 42, 0.08);
    }
    .appointment-action-menu-item svg,
    .appointment-action-menu-state svg {
        width: 15px;
        height: 15px;
        flex: 0 0 auto;
        stroke-width: 2;
    }
    .appointment-action-menu-item.is-view {
        background: #fff3f5;
        color: #70131B !important;
        border-color: #f0d7dc;
    }
    .appointment-action-menu-item.is-view:hover {
        background: #fae9ed;
        border-color: #dfb7c0;
    }
    .appointment-action-menu-item.is-approve {
        background: #ecfdf5;
        color: #166534 !important;
        border-color: #bbf7d0;
    }
    .appointment-action-menu-item.is-approve:hover {
        background: #dcfce7;
        border-color: #86efac;
    }
    .appointment-action-menu-item.is-reschedule {
        background: #fffbeb;
        color: #92400e !important;
        border-color: #fde68a;
    }
    .appointment-action-menu-item.is-reschedule:hover {
        background: #fef3c7;
        border-color: #facc15;
    }
    .appointment-action-menu-item.is-consult {
        background: #eff6ff;
        color: #1d4ed8 !important;
        border-color: #bfdbfe;
    }
    .appointment-action-menu-item.is-consult:hover {
        background: #dbeafe;
        border-color: #93c5fd;
    }
    .appointment-action-menu-item.is-missed {
        background: #fff7ed;
        color: #9a3412 !important;
        border-color: #fed7aa;
    }
    .appointment-action-menu-item.is-missed:hover {
        background: #ffedd5;
        border-color: #fdba74;
    }
    .appointment-action-menu-item.is-reject {
        background: #fff1f2;
        color: #b91c1c !important;
        border-color: #fecdd3;
    }
    .appointment-action-menu-item.is-reject:hover {
        background: #ffe4e6;
        border-color: #fda4af;
    }
    .appointment-action-menu-state {
        background: #e2e8f0;
        color: #64748b !important;
        border-color: #cbd5e1;
        cursor: not-allowed;
    }
    .appointment-inline-pill {
        width: 122px;
        min-width: 122px;
        max-width: 122px;
        min-height: 38px;
        padding: 8px 14px;
        border-radius: 999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        font-size: 12px;
        font-weight: 800;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.14),
            0 10px 20px rgba(146, 64, 14, 0.10);
    }
    .appointment-inline-pill.is-view {
        background: linear-gradient(135deg, #fff8d6, #ffefb5);
        color: #7c2d12;
        border: 1px solid #facc15;
    }
    .appointment-inline-pill.is-consult {
        background: linear-gradient(135deg, #f7e4e8, #f1cfd7);
        color: #7f1d2d;
        border: 1px solid #e7aebd;
        box-shadow:
            0 0 0 3px rgba(190, 24, 93, 0.10),
            0 10px 20px rgba(127, 29, 45, 0.10);
    }
    .appointment-inline-pill.is-disabled {
        background: linear-gradient(135deg, #e2e8f0, #cbd5e1);
        color: #64748b;
        border: 1px solid #cbd5e1;
        box-shadow:
            0 0 0 3px rgba(148, 163, 184, 0.10),
            0 10px 20px rgba(71, 85, 105, 0.08);
        cursor: not-allowed;
    }
    .appointment-inline-pill svg {
        width: 16px;
        height: 16px;
        flex: 0 0 auto;
        stroke-width: 2;
    }
    .btn-view { background: #fff3f5; color: #70131B; border: 1px solid #f0d7dc; }
    .btn-view:hover { background: #fae9ed; color: #5a0f16; }
    
    .btn-approve { background: #fbecef; color: #70131B; border: 1px solid #f3d7dd; }
    .btn-approve:hover { background: #f7e2e7; }

    .btn-reschedule { background: #f9eef0; color: #7a1b28; border: 1px solid #f0d6dc; }
    .btn-reschedule:hover { background: #f4dde3; }

    .btn-missed { background: #fff7ed; color: #9a3412; border: 1px solid #fed7aa; }
    .btn-missed:hover { background: #ffedd5; }

    .btn-reject,
    .btn-cancel { background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }
    .btn-reject:hover,
    .btn-cancel:hover { background: #fecaca; }

    .btn-complete { background: #70131B; color: white; }
    .btn-complete:hover { background: #5a0f16; }

    /* Modal Overlay */
    .modal-overlay {
        display: none;
        position: fixed;
        top: 0; left: 0;
        width: 100%; height: 100%;
        background: rgba(15, 23, 42, 0.58);
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
        z-index: 1000;
        justify-content: center;
        align-items: center;
        padding: clamp(14px, 2.2vw, 28px);
        animation: fadeIn 0.2s;
    }
    .modal-box {
        background: rgba(255, 255, 255, 0.98);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
        padding: 0;
        border-radius: 18px;
        width: min(100%, 620px);
        max-width: 100%;
        max-height: min(760px, calc(100dvh - clamp(24px, 4vw, 56px)));
        position: relative;
        box-shadow: 0 24px 60px rgba(0, 0, 0, 0.16);
        border-left: 1px solid rgba(112, 19, 27, 0.12);
        border-right: 1px solid rgba(112, 19, 27, 0.12);
        border-top: 0;
        border-bottom: 0;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
        min-height: 0;
        scrollbar-width: none;
    }
    .modal-box::-webkit-scrollbar { display: none; }
    .main #infoModal .modal-box,
    .main #statusActionModal .modal-box,
    .main #rescheduleModal .modal-box {
        background: rgba(255, 255, 255, 0.98) !important;
        border-left: 1px solid rgba(112, 19, 27, 0.12) !important;
        border-right: 1px solid rgba(112, 19, 27, 0.12) !important;
        border-top: 0 !important;
        border-bottom: 0 !important;
        border-radius: 18px !important;
        backdrop-filter: none !important;
        -webkit-backdrop-filter: none !important;
    }
    #rescheduleModal .modal-box {
        width: min(100%, 680px);
    }
    .modal-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        padding: clamp(14px, 1.5vw, 18px) clamp(16px, 1.8vw, 24px);
        margin: 0;
        border-radius: 0;
        background: linear-gradient(135deg, #70131B, #8f2230);
        border-bottom: 1px solid rgba(255, 255, 255, 0.12);
        position: relative;
        overflow: hidden;
        flex: 0 0 auto;
        position: sticky;
        top: 0;
        z-index: 10;
    }
    .modal-header::after {
        content: "";
        position: absolute;
        right: 54px;
        top: 50%;
        width: 80px;
        height: 80px;
        transform: translateY(-50%);
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.06);
        pointer-events: none;
    }
    .modal-header-main {
        min-width: 0;
        flex: 1 1 auto;
        position: relative;
        z-index: 1;
    }
    .modal-status-badge {
        flex: 0 0 auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 34px;
        padding: 7px 12px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        border: 1px solid transparent;
        white-space: nowrap;
    }
    .modal-status-badge.pending { background: #fff7ed; color: #c2410c; border-color: #fed7aa; }
    .modal-status-badge.approved { background: #dcfce7; color: #15803d; border-color: #bbf7d0; }
    .modal-status-badge.completed { background: #dbeafe; color: #1d4ed8; border-color: #bfdbfe; }
    .modal-status-badge.cancelled { background: #fee2e2; color: #b91c1c; border-color: #fecaca; }
    .modal-status-badge.expired { background: #f3f4f6; color: #4b5563; border-color: #d1d5db; }
    .modal-status-badge.missed { background: #ffedd5; color: #9a3412; border-color: #fdba74; }
    .modal-row {
        margin-bottom: 12px;
        display: grid;
        grid-template-columns: 150px minmax(0, 1fr);
        gap: 16px;
        align-items: start;
        padding: 12px 14px;
        border-radius: 16px;
        border: 1px solid rgba(112, 19, 27, 0.15);
        background: linear-gradient(180deg, #ffffff 0%, #fff8f6 100%);
        box-shadow:
            inset 0 1px 0 rgba(255,255,255,0.82),
            0 8px 18px rgba(112, 19, 27, 0.05);
    }
    .modal-box > .modal-row,
    .modal-box > .dialog-actions,
    .modal-box form > .modal-row,
    .modal-box form > .dialog-actions {
        margin-left: clamp(16px, 2vw, 24px);
        margin-right: clamp(16px, 2vw, 24px);
    }
    .modal-box > .modal-row:first-of-type,
    .modal-box form > .modal-row:first-of-type {
        margin-top: calc(clamp(20px, 2.4vw, 30px) + 1.5px);
    }
    .modal-box form {
        display: flex;
        flex-direction: column;
        min-height: 0;
    }
    .modal-label { font-size: 12px; font-weight: 700; color: #111827; text-transform: uppercase; }
    .modal-val { font-size: 15px; color: #111827; font-weight: 500; }
    .modal-title {
        margin-top: 0;
        border-bottom: 0;
        padding-bottom: 0;
        margin-bottom: 4px;
        color: #ffffff !important;
        display: inline-flex;
        align-items: center;
        padding: 0;
        border-radius: 0;
        border: 0;
        background: transparent;
        box-shadow: none;
    }
    .modal-header .modal-subtitle {
        margin: 6px 0 0;
        color: #ffffff !important;
        font-size: 13px;
        line-height: 1.5;
    }
    .modal-header p,
    .modal-header .modal-header-main p,
    #statusActionSubtitle {
        color: #ffffff !important;
    }
    .modal-subtitle {
        font-size: 14px;
        color: #111827;
        margin-bottom: 16px;
    }
    .modal-header-close {
        width: 40px;
        height: 40px;
        min-width: 40px;
        min-height: 40px;
        border: 1px solid #8f2230;
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
        border-radius: 999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        overflow: hidden;
        position: relative;
        z-index: 2;
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.12),
            0 10px 22px rgba(112, 19, 27, 0.20);
        transition: color .08s linear, transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    .modal-header-close:hover {
        border-color: #facc15;
        transform: translateY(-1px);
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(112, 19, 27, 0.16);
    }
    .modal-header-close svg {
        width: 18px;
        height: 18px;
        stroke-width: 2.2;
        position: relative;
        z-index: 1;
    }
    .modal-header-close::after {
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
    .modal-header-close:hover::after {
        transform: translateX(135%);
    }
    .modal-status-badge.action-approve { background: #dcfce7; color: #15803d; border-color: #bbf7d0; }
    .modal-status-badge.action-reject { background: #fee2e2; color: #b91c1c; border-color: #fecaca; }
    .modal-status-badge.action-missed { background: #ffedd5; color: #9a3412; border-color: #fdba74; }
    .modal-status-badge.action-reschedule { background: #fef3c7; color: #92400e; border-color: #fde68a; }
    .modal-notes {
        background: #fff4c7;
        padding: 10px;
        border-radius: 14px;
        font-size: 13px;
        color: #111827;
        min-height: 72px;
        border: 1px solid rgba(112, 19, 27, 0.28);
    }
    #infoModal .appointment-detail-modal {
        width: min(100%, 1180px);
        max-height: min(820px, calc(100dvh - 42px));
        border: 1px solid rgba(255, 255, 255, 0.78) !important;
        border-top: 1px solid rgba(255, 255, 255, 0.86) !important;
        border-bottom: 1px solid rgba(255, 255, 255, 0.86) !important;
        border-radius: 20px !important;
        box-shadow: 0 34px 78px rgba(15, 23, 42, 0.28);
        background: #ffffff !important;
    }
    #infoModal .appointment-detail-header {
        padding: 28px 38px;
        min-height: 120px;
        align-items: center;
        background:
            radial-gradient(circle at 10% 0%, rgba(255, 255, 255, 0.10), transparent 32%),
            linear-gradient(135deg, #681219 0%, #7c1722 52%, #5a0f16 100%);
    }
    #infoModal .appointment-detail-header::after {
        display: none;
    }
    .appointment-detail-header-main .modal-title {
        display: block;
        margin: 0 0 8px;
        font-size: clamp(1.8rem, 3vw, 2.45rem);
        line-height: 1.08;
        font-weight: 900;
        letter-spacing: 0;
    }
    .appointment-detail-id-line {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin: 0;
        color: #ffffff;
        font-size: 1.08rem;
        font-weight: 800;
    }
    .appointment-detail-id-line strong {
        color: #ffffff;
    }
    #infoModal .appointment-detail-header-description {
        margin: 0;
        color: rgba(255, 255, 255, .9);
        font-size: .78rem;
        line-height: 1.35;
    }
    #infoModal .appointment-id-value {
        display: flex;
        align-items: center;
        gap: 6px;
        min-width: 0;
    }
    #infoModal .appointment-id-value strong {
        overflow-wrap: anywhere;
    }
    #infoModal .appointment-id-value .appointment-detail-copy {
        flex: none;
        background: rgba(112, 19, 27, .1);
        color: #70131b;
    }
    #infoModal .appointment-id-value .appointment-detail-copy:hover,
    #infoModal .appointment-id-value .appointment-detail-copy:focus-visible {
        background: #facc15;
        color: #70131b;
    }
    html[data-theme="dark"] #infoModal .appointment-id-value .appointment-detail-copy {
        background: rgba(250, 204, 21, .12);
        color: #facc15;
    }
    html[data-theme="dark"] #infoModal .appointment-id-value .appointment-detail-copy:hover,
    html[data-theme="dark"] #infoModal .appointment-id-value .appointment-detail-copy:focus-visible {
        background: #facc15;
        color: #70131b;
    }
    .appointment-detail-copy {
        width: 30px;
        height: 30px;
        border: 0;
        border-radius: 9px;
        background: rgba(255, 255, 255, 0.16);
        color: currentColor;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: background-color .18s ease, transform .18s ease;
    }
    .appointment-detail-copy:hover {
        background: rgba(250, 204, 21, 0.28);
        transform: translateY(-1px);
    }
    .appointment-detail-copy svg {
        width: 17px;
        height: 17px;
    }
    #infoModal .appointment-detail-status {
        min-width: 278px;
        min-height: 70px;
        display: grid;
        grid-template-columns: auto 1fr;
        grid-template-rows: auto auto;
        align-items: center;
        justify-content: start;
        column-gap: 12px;
        padding: 14px 24px;
        border-radius: 16px;
        background: linear-gradient(135deg, #fff7d8, #fffdf4);
        color: #92400e;
        border-color: rgba(250, 204, 21, 0.54);
        box-shadow: 0 18px 28px rgba(15, 23, 42, 0.16);
        text-align: left;
    }
    #infoModal .appointment-detail-status .appointment-status-dot {
        grid-row: 1 / span 2;
    }
    #mStatusText {
        font-size: 1.03rem;
        font-weight: 900;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    #mStatusHint {
        color: #1f2937;
        font-size: .9rem;
        font-weight: 600;
        text-transform: none;
        letter-spacing: 0;
    }
    .appointment-detail-body {
        display: grid;
        gap: 22px;
        padding: 28px 38px 24px;
    }
    .appointment-detail-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        gap: 22px;
    }
    .appointment-detail-card,
    .appointment-notes-panel,
    .appointment-timeline-panel {
        border: 1px solid rgba(148, 163, 184, 0.24);
        border-radius: 16px;
        background: #ffffff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.04);
    }
    .appointment-detail-card {
        padding: 22px;
    }
    .appointment-detail-card h4,
    .appointment-timeline-panel h4 {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 0 0 22px;
        color: #111827;
        font-size: .96rem;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .02em;
    }
    .appointment-detail-card h4 svg,
    .appointment-timeline-panel h4 svg,
    .appointment-notes-title svg,
    .appointment-info-list svg,
    .appointment-student-info svg,
    .appointment-detail-footer svg {
        width: 22px;
        height: 22px;
        color: #2563eb;
        flex: 0 0 auto;
    }
    .appointment-student-layout {
        display: grid;
        grid-template-columns: 132px minmax(0, 1fr);
        gap: 28px;
        align-items: center;
    }
    .appointment-avatar {
        width: 112px;
        height: 112px;
        border-radius: 999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, #e8e4ff, #d8d4f4);
        color: #111827;
        font-size: 2.15rem;
        font-weight: 900;
        box-shadow: inset 0 1px 0 rgba(255,255,255,.7);
        overflow: hidden;
    }
    .appointment-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .appointment-student-info {
        display: grid;
        gap: 14px;
        min-width: 0;
    }
    .appointment-student-info > strong {
        color: #0f172a;
        font-size: clamp(1.15rem, 2vw, 1.55rem);
        font-weight: 900;
        line-height: 1.2;
    }
    .appointment-student-info p {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 0;
        color: #111827;
        font-size: 1rem;
        font-weight: 600;
        min-width: 0;
    }
    .appointment-student-info p span {
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .appointment-info-list {
        display: grid;
        gap: 16px;
    }
    .appointment-info-list > div {
        display: grid;
        grid-template-columns: minmax(170px, .75fr) minmax(0, 1fr);
        gap: 18px;
        align-items: center;
    }
    .appointment-info-list span {
        display: inline-flex;
        align-items: center;
        gap: 12px;
        color: #111827;
        font-size: .98rem;
        font-weight: 600;
    }
    .appointment-info-list strong {
        color: #111827;
        font-size: 1rem;
        font-weight: 700;
    }
    .appointment-service-pill {
        width: fit-content;
        max-width: 100%;
        padding: 9px 18px;
        border-radius: 12px;
        background: #dbeafe;
        color: #111827;
        overflow-wrap: anywhere;
    }
    .appointment-inline-status {
        display: inline-flex;
        align-items: center;
        gap: 12px;
    }
    .appointment-status-dot {
        width: 16px;
        height: 16px;
        border-radius: 999px;
        background: #f6b51e;
        box-shadow: 0 0 0 5px rgba(246, 181, 30, 0.14);
        flex: 0 0 auto;
    }
    .appointment-notes-panel {
        padding: 22px 26px;
        background: linear-gradient(135deg, #fff9e7, #fffdf8);
        border-color: rgba(245, 158, 11, 0.28);
    }
    #infoModal #appointmentRemarksBlock[hidden] { display: none !important; }
    #infoModal #mStatusAtRow[hidden] { display: none !important; }
    .appointment-notes-title {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 14px;
        color: #111827;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .02em;
    }
    .appointment-notes-title > span {
        display: inline-flex;
        align-items: center;
        gap: 12px;
    }
    .appointment-notes-panel p {
        margin: 0;
        color: #111827;
        font-size: 1rem;
        line-height: 1.6;
        overflow-wrap: anywhere;
    }
    .appointment-clinical-findings {
        margin-top: 18px;
        padding-top: 16px;
        border-top: 1px solid rgba(245, 158, 11, 0.24);
    }
    .appointment-clinical-findings > span {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 8px;
        color: #70131B;
        font-size: .78rem;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    .appointment-clinical-findings svg {
        width: 17px;
        height: 17px;
    }
    .appointment-clinical-findings p {
        font-size: .95rem;
        font-weight: 700;
    }
    .appointment-consultation-panel {
        padding: 20px 24px;
    }
    .appointment-consultation-panel h4 {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0 0 14px;
        color: #111827;
        font-size: 1rem;
        font-weight: 800;
    }
    .appointment-consultation-panel h4 svg {
        width: 18px;
        height: 18px;
        color: #9f1239;
    }
    .appointment-consultation-group + .appointment-consultation-group {
        margin-top: 16px;
        padding-top: 14px;
        border-top: 1px solid #e2e8f0;
    }
    .appointment-consultation-group h5 {
        margin: 0 0 8px;
        color: #475569;
        font-size: .78rem;
        font-weight: 800;
        text-transform: uppercase;
    }
    .appointment-consultation-rows {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px 20px;
    }
    .appointment-consultation-row {
        display: grid;
        grid-template-columns: minmax(110px, .8fr) minmax(0, 1.2fr);
        gap: 12px;
        padding: 8px 0;
        border-bottom: 1px solid #edf0f5;
        font-size: .9rem;
    }
    .appointment-consultation-row span {
        color: #64748b;
        font-weight: 600;
    }
    .appointment-consultation-row strong {
        color: #111827;
        font-weight: 700;
        overflow-wrap: anywhere;
    }
    .appointment-consultation-panel[hidden],
    .appointment-clinical-findings[hidden],
    .appointment-consultation-group[hidden] {
        display: none !important;
    }
    @media (max-width: 720px) {
        .appointment-consultation-rows {
            grid-template-columns: minmax(0, 1fr);
        }
    }
    .appointment-timeline-panel {
        padding: 22px 26px 28px;
    }
    .appointment-timeline {
        display: grid;
        grid-template-columns: minmax(88px, 1fr) minmax(36px, .44fr) minmax(106px, 1fr) minmax(36px, .44fr) minmax(88px, 1fr) minmax(36px, .44fr) minmax(88px, 1fr) minmax(36px, .44fr) minmax(88px, 1fr);
        align-items: start;
        gap: 0;
        padding: 18px 18px 0;
    }
    .timeline-step {
        display: grid;
        justify-items: center;
        text-align: center;
        gap: 7px;
        color: #111827;
    }
    .timeline-dot {
        position: relative;
        width: 38px;
        height: 38px;
        border-radius: 999px;
        border: 6px solid #edf0f6;
        background: #cbd5e1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #ffffff;
    }
    .timeline-step.is-done .timeline-dot {
        border-color: #c8e9c0;
        background: #73bc64;
    }
    .timeline-step.is-current .timeline-dot {
        border-color: #fde7a6;
        background: #d58a00;
        box-shadow: 0 0 0 7px rgba(250, 204, 21, 0.16);
    }
    .timeline-step.is-muted .timeline-dot {
        border-color: #edf0f6;
        background: #cbd5e1;
        box-shadow: none;
    }
    .timeline-step.is-rejected .timeline-dot {
        border-color: #fecaca;
        background: #dc2626;
        box-shadow: 0 0 0 7px rgba(220, 38, 38, 0.14);
    }
    .timeline-step.is-rejected strong {
        color: #b91c1c;
    }
    .timeline-dot svg {
        width: 20px;
        height: 20px;
    }
    .timeline-step strong {
        font-size: .98rem;
        font-weight: 900;
    }
    .timeline-step small {
        color: #334155;
        font-size: .9rem;
        font-weight: 600;
        white-space: pre-line;
    }
    .timeline-line {
        height: 3px;
        margin-top: 18px;
        background: repeating-linear-gradient(90deg, #cbd5e1 0 8px, transparent 8px 16px);
    }
    .timeline-line.is-done {
        background: #73bc64;
    }
    .appointment-detail-footer {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        padding: 16px 24px;
        border-radius: 14px;
        background: #f5f7fb;
        color: #1f2937;
        font-size: .94rem;
        font-weight: 600;
    }
    .appointment-detail-footer span {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .appointment-detail-copy.is-copied {
        background: rgba(34, 197, 94, 0.22);
        color: #15803d;
    }
    #statusActionModal .status-action-detail-modal,
    #rescheduleModal .status-action-detail-modal {
        width: min(100%, 900px);
        max-height: min(640px, calc(100dvh - 42px));
        border: 1px solid rgba(255, 255, 255, 0.78) !important;
        border-top: 0 !important;
        border-bottom: 0 !important;
        border-radius: 20px !important;
        background: #ffffff !important;
        box-shadow: 0 34px 78px rgba(15, 23, 42, 0.28);
    }
    #statusActionModal .appointment-detail-header,
    #rescheduleModal .appointment-detail-header {
        min-height: 84px;
        padding: 18px 28px;
    }
    #statusActionModal .appointment-detail-status,
    #rescheduleModal .appointment-detail-status {
        min-width: 0;
        width: fit-content;
        min-height: 36px;
        grid-template-columns: auto auto;
        grid-template-rows: 1fr;
        padding: 8px 16px;
        border-radius: 999px;
        align-self: center;
    }
    #statusActionModal .appointment-detail-status small,
    #rescheduleModal .appointment-detail-status small {
        display: none !important;
    }
    #statusActionModal #sStatusText,
    #rescheduleModal #rStatusText {
        font-size: .76rem;
        line-height: 1;
    }
    .approval-details-panel {
        padding: 15px 18px 18px;
        border: 1px solid rgba(148, 163, 184, 0.24);
        border-radius: 16px;
        background: #ffffff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.04);
    }
    .approval-details-panel h4 {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0 0 13px;
        color: #111827;
        font-size: .76rem;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .03em;
    }
    .approval-details-panel h4 svg {
        width: 16px;
        height: 16px;
        color: #70131B;
    }
    .approval-detail-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }
    .approval-detail-card {
        min-height: 76px;
        padding: 13px 14px;
        border-radius: 14px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        background: linear-gradient(180deg, #ffffff 0%, #fffafa 100%);
    }
    .approval-detail-card.is-full {
        grid-column: 1 / -1;
    }
    .approval-detail-card span {
        display: block;
        color: #6b7a90;
        font-size: .68rem;
        font-weight: 900;
        letter-spacing: .06em;
        text-transform: uppercase;
        margin-bottom: 5px;
    }
    .approval-detail-card strong,
    .approval-detail-card p {
        display: block;
        margin: 0;
        color: #111827;
        font-size: .84rem;
        font-weight: 800;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }
    .approval-detail-card p {
        font-weight: 600;
        color: #334155;
    }
    .approval-reminder-list {
        display: grid;
        gap: 8px;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .approval-reminder-list li {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        color: #111827;
        font-size: .82rem;
        font-weight: 700;
        line-height: 1.35;
    }
    .approval-reminder-list input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }
    .approval-reminder-list label {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        cursor: pointer;
        color: #111827;
        transition: color .16s ease, transform .16s ease;
    }
    .approval-reminder-list label::before {
        content: "";
        width: 18px;
        height: 18px;
        border-radius: 5px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 auto;
        background: #ffffff;
        color: #ffffff;
        border: 1px solid rgba(112, 19, 27, .24);
        font-size: .72rem;
        font-weight: 900;
        transition: background-color .16s ease, border-color .16s ease, box-shadow .16s ease;
    }
    .approval-reminder-list input:checked + label::before {
        content: "✓";
        background: #70131B;
        border-color: #70131B;
        box-shadow: 0 8px 14px rgba(112, 19, 27, .16);
    }
    .approval-reminder-list label:hover {
        color: #70131B;
        transform: translateX(1px);
    }
    .approval-message-field {
        margin-top: 12px;
    }
    .approval-message-field label {
        display: block;
        margin-bottom: 7px;
        color: #6b7a90;
        font-size: .68rem;
        font-weight: 900;
        letter-spacing: .06em;
        text-transform: uppercase;
    }
    .approval-message-field textarea {
        width: 100%;
        min-height: 76px;
        resize: vertical;
        border-radius: 12px;
        border: 1px solid rgba(112, 19, 27, 0.15);
        padding: 10px 12px;
        color: #111827;
        font-size: .82rem;
        font-weight: 600;
        line-height: 1.45;
        background: #ffffff;
    }
    .approval-message-field textarea:focus {
        outline: none;
        border-color: #70131B;
        box-shadow: 0 0 0 3px rgba(112, 19, 27, .08);
    }
    .approval-detail-input {
        width: 100%;
        min-height: 44px;
        border-radius: 12px;
        border: 1px solid rgba(112, 19, 27, 0.15);
        padding: 10px 12px;
        color: #111827;
        font-size: .84rem;
        font-weight: 800;
        background: #ffffff;
    }
    .approval-detail-input:focus {
        outline: none;
        border-color: #70131B;
        box-shadow: 0 0 0 3px rgba(112, 19, 27, .08);
    }
    #rescheduleModal .approval-detail-card span,
    #rescheduleModal .approval-detail-input,
    #rescheduleModal .approval-message-field textarea {
        color: #111827 !important;
    }
    .approval-timeline-row {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 260px;
        gap: 14px;
    }
    .approval-timeline-row .appointment-timeline-panel {
        padding: 15px 18px 18px;
    }
    .approval-notice-card {
        display: grid;
        align-content: start;
        gap: 9px;
        padding: 18px;
        border-radius: 16px;
        border: 1px solid rgba(225, 29, 72, 0.16);
        background: linear-gradient(135deg, #fff1f2, #fff8f8);
        color: #70131B;
    }
    .approval-notice-card h4 {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0;
        font-size: .85rem;
        font-weight: 900;
    }
    .approval-notice-card svg {
        width: 17px;
        height: 17px;
    }
    .approval-notice-card p {
        margin: 0;
        color: #334155;
        font-size: .82rem;
        font-weight: 700;
        line-height: 1.5;
    }
    #sApprovalTimeline {
        grid-template-columns: minmax(70px, 1fr) minmax(34px, .44fr) minmax(88px, 1fr) minmax(34px, .44fr) minmax(70px, 1fr) minmax(34px, .44fr) minmax(70px, 1fr) minmax(34px, .44fr) minmax(70px, 1fr);
        padding: 8px 0 0;
    }
    #sApprovalTimeline .timeline-dot {
        width: 25px;
        height: 25px;
        border-width: 4px;
    }
    #sApprovalTimeline .timeline-dot svg {
        width: 14px;
        height: 14px;
    }
    #sApprovalTimeline .timeline-step strong {
        font-size: .72rem;
    }
    #sApprovalTimeline .timeline-step small {
        font-size: .64rem;
    }
    #sApprovalTimeline .timeline-line {
        margin-top: 12px;
    }
    .appointment-type-badge {
        width: fit-content;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 28px;
        padding: 6px 12px;
        border-radius: 999px;
        border: 1px solid rgba(112, 19, 27, 0.18);
        background: #fbecef;
        color: #70131B;
        font-size: .76rem;
        font-weight: 900;
    }
    .appointment-type-badge.is-online {
        background: #eff6ff;
        color: #1d4ed8;
        border-color: #bfdbfe;
    }
    .appointment-type-badge.is-walkin {
        background: #fff7ed;
        color: #c2410c;
        border-color: #fed7aa;
    }
    #statusActionModal .dialog-actions,
    #rescheduleModal .dialog-actions {
        margin: 0;
        padding-top: 2px;
    }
    #statusActionModal .dialog-btn,
    #rescheduleModal .dialog-btn {
        min-height: 44px;
        border-radius: 14px;
    }
    #statusActionModal [hidden],
    #rescheduleModal [hidden] {
        display: none !important;
    }
    #statusActionModal .dialog-btn-approve,
    #rescheduleModal .dialog-btn-approve {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 12px 18px;
        border: 1px solid #8f2230;
        background: linear-gradient(135deg, #70131B 0%, #8f2230 100%);
        color: #ffffff;
        box-shadow: 0 16px 30px rgba(112, 19, 27, .22);
        position: relative;
        overflow: hidden;
    }
    #statusActionModal .dialog-btn-approve::before,
    #rescheduleModal .dialog-btn-approve::before {
        content: "";
        position: absolute;
        inset: 0;
        background: linear-gradient(120deg, transparent 0%, rgba(250, 204, 21, .38) 45%, transparent 78%);
        transform: translateX(-120%);
        transition: transform .52s ease;
    }
    #statusActionModal .dialog-btn-approve:hover,
    #statusActionModal .dialog-btn-approve:focus-visible,
    #rescheduleModal .dialog-btn-approve:hover,
    #rescheduleModal .dialog-btn-approve:focus-visible {
        background: #facc15;
        border-color: #facc15;
        color: #111827;
        transform: translateY(-1px);
    }
    #statusActionModal .dialog-btn-approve:hover::before,
    #statusActionModal .dialog-btn-approve:focus-visible::before,
    #rescheduleModal .dialog-btn-approve:hover::before,
    #rescheduleModal .dialog-btn-approve:focus-visible::before {
        transform: translateX(120%);
    }
    #statusActionModal .dialog-btn-approve svg,
    #statusActionModal .dialog-btn-approve span,
    #rescheduleModal .dialog-btn-approve svg,
    #rescheduleModal .dialog-btn-approve span {
        position: relative;
        z-index: 1;
    }
    #statusActionModal .dialog-btn-approve svg,
    #rescheduleModal .dialog-btn-approve svg {
        width: 17px;
        height: 17px;
    }
    #statusActionModal .dialog-btn-reject,
    #statusActionModal .dialog-btn-warning {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 44px;
        padding: 10px 18px;
        border-radius: 14px;
        font-size: .86rem;
        line-height: 1.1;
        white-space: nowrap;
    }
    #statusActionModal .dialog-btn-reject svg,
    #statusActionModal .dialog-btn-warning svg {
        width: 17px;
        height: 17px;
        flex: 0 0 auto;
    }
    #statusActionModal .dialog-btn-secondary,
    #rescheduleModal .dialog-btn-secondary {
        background: #ffffff;
        color: #70131B;
        border: 1px solid rgba(112, 19, 27, 0.22);
        box-shadow: 0 12px 22px rgba(15, 23, 42, 0.06);
    }
    #statusActionModal .dialog-btn-secondary:hover,
    #statusActionModal .dialog-btn-secondary:focus-visible,
    #rescheduleModal .dialog-btn-secondary:hover,
    #rescheduleModal .dialog-btn-secondary:focus-visible {
        border-color: #facc15;
        transform: translateY(-1px);
    }
    @media (max-width: 900px) {
        .approval-timeline-row {
            grid-template-columns: 1fr;
        }
        .approval-detail-grid {
            grid-template-columns: 1fr;
        }
    }
    #infoModal .appointment-detail-modal {
        width: min(100%, 900px);
        max-height: min(640px, calc(100dvh - 42px));
    }
    #infoModal .appointment-detail-header {
        min-height: 84px;
        padding: 18px 28px;
    }
    .appointment-detail-header-main .modal-title {
        margin-bottom: 5px;
        font-size: clamp(1.15rem, 1.75vw, 1.45rem);
        line-height: 1.05;
    }
    .appointment-detail-id-line {
        font-size: .76rem;
        gap: 6px;
    }
    .appointment-detail-id-line strong {
        color: #ffffff !important;
    }
    .appointment-detail-copy {
        width: 25px;
        height: 25px;
        border-radius: 8px;
    }
    .appointment-detail-copy svg {
        width: 14px;
        height: 14px;
    }
    #infoModal .appointment-detail-status {
        min-width: 200px;
        min-height: 50px;
        padding: 9px 15px;
        column-gap: 10px;
    }
    #mStatusText {
        font-size: .8rem;
    }
    #mStatusHint {
        font-size: .72rem;
    }
    .appointment-detail-body {
        gap: 13px;
        padding: 18px 28px 18px;
    }
    .appointment-detail-grid {
        gap: 14px;
    }
    .appointment-detail-card {
        padding: 15px;
    }
    .appointment-detail-card h4,
    .appointment-timeline-panel h4 {
        gap: 8px;
        margin-bottom: 13px;
        font-size: .76rem;
        letter-spacing: .03em;
    }
    .appointment-detail-card h4 svg,
    .appointment-timeline-panel h4 svg,
    .appointment-notes-title svg,
    .appointment-info-list svg,
    .appointment-student-info svg,
    .appointment-detail-footer svg {
        width: 16px;
        height: 16px;
        color: #70131B;
    }
    .appointment-student-layout {
        grid-template-columns: 94px minmax(0, 1fr);
        gap: 16px;
    }
    .appointment-avatar {
        width: 78px;
        height: 78px;
        font-size: 1.52rem;
    }
    .appointment-student-info {
        gap: 8px;
    }
    .appointment-student-info > strong {
        font-size: clamp(.98rem, 1.45vw, 1.18rem);
    }
    .appointment-student-info p {
        gap: 8px;
        font-size: .82rem;
    }
    .appointment-info-list {
        gap: 9px;
    }
    .appointment-info-list > div {
        grid-template-columns: minmax(132px, .72fr) minmax(0, 1fr);
        gap: 10px;
    }
    .appointment-info-list span,
    .appointment-info-list strong {
        font-size: .82rem;
    }
    .appointment-service-pill {
        padding: 7px 12px;
        border-radius: 10px;
    }
    .appointment-status-dot {
        width: 13px;
        height: 13px;
        box-shadow: 0 0 0 4px rgba(246, 181, 30, 0.14);
    }
    .appointment-notes-panel {
        padding: 15px 18px;
    }
    .appointment-notes-title {
        margin-bottom: 8px;
        font-size: .8rem;
    }
    .appointment-notes-panel p {
        font-size: .82rem;
        line-height: 1.45;
    }
    #infoModal .appointment-consultation-panel {
        padding: 15px 18px;
        border-color: rgba(245, 158, 11, 0.28);
        background: linear-gradient(135deg, #fff9e7, #fffdf8);
        box-shadow: none;
    }
    #infoModal .appointment-consultation-panel h4 {
        margin-bottom: 8px;
        color: #70131B;
        font-size: .78rem;
        font-weight: 900;
        letter-spacing: .04em;
    }
    #infoModal .appointment-consultation-panel h4 svg {
        width: 17px;
        height: 17px;
    }
    #infoModal .appointment-consultation-panel .appointment-notes-title {
        margin-bottom: 5px;
        color: #70131B;
        font-size: .78rem;
    }
    #infoModal .appointment-consultation-panel .appointment-note-value {
        margin: 0;
        color: #111827;
        font-size: .82rem;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }
    #infoModal #appointmentRemarksBlock { margin-top: 12px; }
    #infoModal .appointment-clinical-panel {
        margin-top: 0;
        padding-top: 15px;
        border-top: 1px solid rgba(245, 158, 11, 0.28);
    }
    #infoModal .appointment-consultation-group {
        margin-top: 10px;
        padding-top: 9px;
        border-top: 1px solid rgba(245, 158, 11, 0.24);
    }
    #infoModal .appointment-consultation-group h5 { margin-bottom: 5px; }
    #infoModal .appointment-consultation-rows { gap: 3px 16px; }
    #infoModal .appointment-consultation-row {
        gap: 8px;
        padding: 5px 0;
        border-color: rgba(245, 158, 11, 0.16);
        font-size: .82rem;
        line-height: 1.45;
    }
    #infoModal .appointment-reason-value {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        min-width: 0;
    }
    #infoModal .appointment-reason-value strong {
        flex: 1;
        min-width: 0;
        white-space: pre-wrap;
    }
    .appointment-timeline-panel {
        padding: 15px 18px 18px;
    }
    .appointment-timeline {
        padding: 8px 8px 0;
    }
    .timeline-dot {
        width: 27px;
        height: 27px;
        border-width: 4px;
    }
    .timeline-dot svg {
        width: 15px;
        height: 15px;
    }
    .timeline-step strong {
        font-size: .78rem;
    }
    .timeline-step small {
        font-size: .7rem;
    }
    .timeline-line {
        margin-top: 13px;
    }
    .appointment-detail-footer {
        padding: 11px 16px;
        font-size: .74rem;
    }
    .dialog-actions {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
        margin-top: 22px;
        margin-bottom: clamp(16px, 2vw, 24px);
        padding-top: 10px;
    }
    .dialog-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        border: none;
        border-radius: 20px;
        padding: 10px 23px;
        font-size: 16px;
        font-weight: 700;
        cursor: pointer;
        transition: 0.2s;
    }
    .dialog-btn-confirm {
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
        border: 1px solid #8f2230;
        box-shadow: 0 12px 24px rgba(112, 19, 27, 0.20);
        gap: 8px;
    }
    .dialog-btn-confirm:hover,
    .dialog-btn-confirm:focus-visible {
        background: linear-gradient(135deg, #facc15, #fde68a);
        color: #70131B;
        border-color: #facc15;
        transform: translateY(-1px);
        outline: none;
    }
    .dialog-btn-confirm svg {
        width: 18px;
        height: 18px;
        stroke-width: 2.2;
        flex: 0 0 auto;
    }
    .dialog-btn-neutral {
        background: #eee;
        color: #333;
    }
    .dialog-btn-neutral:hover {
        background: #e5e7eb;
    }
    .dialog-btn-primary {
        background: #70131B;
        color: #fff;
    }
    .dialog-btn-primary:hover {
        background: #5a0f16;
    }
    .main .dialog-actions a.dialog-btn-primary,
    .main .dialog-actions a.dialog-btn-primary:visited,
    .main .dialog-actions a.dialog-btn-approve,
    .main .dialog-actions a.dialog-btn-approve:visited,
    .main .dialog-actions a.dialog-btn-reject,
    .main .dialog-actions a.dialog-btn-reject:visited,
    .main .dialog-actions a.dialog-btn-warning,
    .main .dialog-actions a.dialog-btn-warning:visited {
        color: #ffffff !important;
    }
    .main .dialog-actions a.dialog-btn-primary:hover,
    .main .dialog-actions a.dialog-btn-primary:focus-visible,
    .main .dialog-actions a.dialog-btn-approve:hover,
    .main .dialog-actions a.dialog-btn-approve:focus-visible,
    .main .dialog-actions a.dialog-btn-reject:hover,
    .main .dialog-actions a.dialog-btn-reject:focus-visible,
    .main .dialog-actions a.dialog-btn-warning:hover,
    .main .dialog-actions a.dialog-btn-warning:focus-visible {
        color: #ffffff !important;
        text-decoration: none;
    }
    .dialog-btn-approve {
        background: #70131B;
        color: #fff;
    }
    .dialog-btn-approve:hover {
        background: #5a0f16;
    }
    .dialog-btn-reject {
        background: #70131B;
        color: #fff;
    }
    .dialog-btn-reject:hover {
        background: #5a0f16;
    }
    .dialog-btn-warning {
        background: #b45309;
        color: #fff;
    }
    .dialog-btn-warning:hover {
        background: #92400e;
    }

    /* Form Inputs for Reschedule */
    .form-input {
        width: 100%;
        min-height: 42px;
        padding: 10px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        margin-top: 4px;
        background: rgba(255, 255, 255, 0.96);
        color: #111827;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.82);
    }
    .form-input:focus {
        outline: none;
        border-color: #8f2230;
        box-shadow:
            0 0 0 3px rgba(143, 34, 48, 0.12),
            inset 0 1px 0 rgba(255,255,255,0.82);
    }
    .modal-row.is-form {
        align-items: center;
    }

    .action-header { margin-bottom: 20px; }

    .appointments-page-title {
        margin: 0;
        color: #111827;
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

    .appointments-page-title svg {
        width: 42px;
        height: 42px;
        padding: 11px;
        margin-right: 10px;
        flex: 0 0 auto;
        border-radius: 12px;
        background: #fff1f2;
        color: #b91c1c;
    }

    .appointments-toolbar {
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

    .appointments-toolbar-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 12px;
        margin-left: auto;
        flex-wrap: wrap;
    }

    .appointments-search-shell {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        justify-content: flex-end;
    }

    .appointments-filter-shell {
        position: relative;
        display: inline-flex;
        align-items: center;
    }

    .appointments-search-wrap {
        width: 340px;
        max-width: 100%;
        flex: 0 0 340px;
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

    #appointmentsSearchStatus {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }

    .appointments-search-icon {
        width: 18px;
        height: 18px;
        flex: 0 0 auto;
        color: #8f2230;
        stroke: currentColor;
        transform: translateY(2px);
    }

    .appointments-search-wrap::before {
        content: none;
    }

    .appointments-search-shell.is-open .appointments-search-wrap {
        width: 340px;
        flex: 0 0 340px;
        opacity: 1;
        pointer-events: auto;
        transform: translateX(0) scaleX(1);
    }

    .appointments-search-wrap .voice-field-wrap {
        width: 100%;
        background: transparent !important;
        border: 0 !important;
        box-shadow: none !important;
        padding: 0 !important;
        border-radius: 0 !important;
    }

    .main .appointments-search-shell .appointments-search-input {
        width: 100%;
        min-height: 48px;
        padding: 10px 0;
        height: 48px;
        border-radius: 0 !important;
        -webkit-border-radius: 0 !important;
        -moz-border-radius: 0 !important;
        border: 0 !important;
        border-bottom: 3px solid #8f2230 !important;
        color: #111827;
        background: transparent !important;
        box-shadow: none !important;
        transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
        appearance: none;
        -webkit-appearance: none;
    }

    .main .appointments-search-shell .appointments-search-input::placeholder {
        color: #7f1d2d;
        font-weight: 700;
    }

    .main .appointments-search-shell .appointments-search-input:focus {
        outline: none;
        border-bottom-color: #70131B;
        box-shadow: none !important;
        transform: translateY(-1px);
    }

    .appointments-search-toggle {
        display: none !important;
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

    .appointments-search-toggle svg {
        width: 28px !important;
        height: 28px !important;
        stroke-width: 2 !important;
        position: relative;
        z-index: 1;
        display: block;
    }

    .appointments-search-toggle:hover,
    .appointments-search-toggle:focus {
        background: #facc15 !important;
        color: #111827 !important;
        border-color: #facc15 !important;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(112, 19, 27, 0.16) !important;
        outline: none !important;
    }

    .appointments-search-toggle:hover svg,
    .appointments-search-toggle:focus svg {
        color: #111827 !important;
        stroke: currentColor !important;
    }

    .appointments-filter-toggle {
        min-height: 50px;
        min-width: 140px !important;
        padding: 0 16px !important;
        gap: 8px !important;
        width: auto !important;
        border-radius: 14px !important;
        color: #ffffff !important;
    }

    .appointments-filter-toggle svg {
        width: 18px !important;
        height: 18px !important;
        flex: 0 0 auto;
        color: #ffffff !important;
        stroke: currentColor !important;
    }

    .appointments-filter-toggle .btn-text {
        color: #ffffff !important;
    }

    .appointments-filter-toggle:hover,
    .appointments-filter-toggle:focus-visible {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #70131B !important;
    }

    .appointments-filter-toggle:hover svg,
    .appointments-filter-toggle:focus-visible svg,
    .appointments-filter-toggle:hover .btn-text,
    .appointments-filter-toggle:focus-visible .btn-text {
        color: #70131B !important;
        stroke: currentColor !important;
    }

    .appointments-filter-panel {
        position: absolute;
        right: 0;
        top: calc(100% + 10px);
        z-index: 40;
        width: min(290px, 92vw);
        padding: 14px;
        border-radius: 18px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        background: rgba(255, 255, 255, 0.96);
        box-shadow: 0 24px 38px rgba(15, 23, 42, 0.12);
        display: none;
    }

    .appointments-filter-shell.is-open .appointments-filter-panel {
        display: block;
    }

    .appointments-filter-panel-title {
        margin: 0 0 10px;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: #70131B;
    }

    .appointments-status-wrap {
        position: relative;
    }

    .appointments-status-select {
        position: absolute;
        width: 1px !important;
        height: 1px !important;
        opacity: 0;
        pointer-events: none;
        padding: 0 !important;
        border: 0 !important;
        margin: 0 !important;
    }

    .appointments-status-display {
        width: 100%;
        min-height: 46px;
        padding: 12px 50px 12px 16px;
        border-radius: 16px;
        border: 1px solid rgba(127, 29, 29, 0.22);
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.10), transparent 36%),
            linear-gradient(180deg, #ffffff 0%, #fff8f6 100%);
        color: #111827;
        box-shadow:
            0 12px 22px rgba(15, 23, 42, 0.08),
            inset 0 1px 0 rgba(255,255,255,0.86);
        text-align: left;
        font-weight: 700;
        outline: none;
        cursor: pointer;
        transition: all .2s ease;
        position: relative;
    }

    .appointments-status-display:hover {
        border-color: rgba(139, 0, 0, 0.34);
        box-shadow:
            0 14px 24px rgba(15, 23, 42, 0.10),
            0 8px 18px rgba(139, 0, 0, 0.05),
            inset 0 1px 0 rgba(255,255,255,0.90);
        transform: translateY(-1px);
    }

    .appointments-status-display:focus,
    .appointments-status-display.is-open {
        border-color: #8B0000;
        box-shadow:
            0 0 0 4px rgba(139, 0, 0, 0.06),
            0 14px 24px rgba(139, 0, 0, 0.10),
            inset 0 1px 0 rgba(255,255,255,0.88);
    }

    .appointments-status-wrap::after {
        content: "";
        position: absolute;
        top: 23px;
        right: 18px;
        width: 10px;
        height: 10px;
        border-right: 2px solid #8B0000;
        border-bottom: 2px solid #8B0000;
        transform: translateY(-65%) rotate(45deg);
        pointer-events: none;
        transition: transform .18s ease;
    }

    .appointments-status-wrap::before {
        content: "";
        position: absolute;
        top: 23px;
        right: 42px;
        transform: translateY(-50%);
        width: 1px;
        height: 24px;
        background: rgba(148, 163, 184, 0.24);
        pointer-events: none;
    }

    .appointments-status-wrap.is-open::after {
        transform: translateY(-20%) rotate(225deg);
    }

    .appointments-status-menu {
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

    .appointments-status-wrap.is-open .appointments-status-menu {
        display: grid;
    }

    .appointments-status-options {
        display: grid;
        gap: 10px;
        max-height: 228px;
        overflow-y: auto;
        padding-right: 2px;
    }

    .appointments-status-option {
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
        transition: all .18s ease;
        box-shadow:
            0 12px 22px rgba(15, 23, 42, 0.08),
            inset 0 1px 0 rgba(255,255,255,0.82);
    }

    .appointments-status-option:hover,
    .appointments-status-option.is-selected {
        transform: translateY(-1px);
        border-color: #8B0000;
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #facc15;
        box-shadow: 0 12px 20px rgba(139, 0, 0, 0.16);
    }

    .appointments-filter-actions {
        display: flex;
        gap: 8px;
        margin-top: 12px;
    }

    .appointments-filter-reset,
    .appointments-filter-close {
        flex: 1 1 0;
        min-height: 42px;
        border-radius: 12px;
        border: 1px solid rgba(112, 19, 27, 0.12);
        background: #f8fafc;
        color: #475569;
        font-weight: 800;
        cursor: pointer;
    }

    .appointments-filter-reset:hover,
    .appointments-filter-close:hover {
        background: #fff3f5;
        color: #70131B;
    }

    html[data-theme="dark"] .appointments-filter-panel {
        background: rgba(15, 23, 42, 0.96);
        border-color: rgba(250, 204, 21, 0.14);
        box-shadow: 0 24px 38px rgba(0, 0, 0, 0.28);
    }

    html[data-theme="dark"] .appointments-filter-panel-title {
        color: #facc15;
    }

    html[data-theme="dark"] .appointments-status-display {
        background: rgba(15, 23, 42, 0.92);
        color: #e5eefb;
        border-color: rgba(148, 163, 184, 0.22);
    }

    html[data-theme="dark"] .appointments-status-menu {
        background: rgba(15, 23, 42, 0.98);
        border-color: rgba(250, 204, 21, 0.14);
        box-shadow: 0 24px 38px rgba(0, 0, 0, 0.28);
    }

    html[data-theme="dark"] .appointments-status-option {
        background: rgba(30, 41, 59, 0.92);
        color: #e2e8f0;
        border-color: rgba(148, 163, 184, 0.18);
    }

    html[data-theme="dark"] .appointments-status-option:hover,
    html[data-theme="dark"] .appointments-status-option.is-selected {
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #facc15;
        border-color: #facc15;
    }

    html[data-theme="dark"] .appointments-status-display,
    html[data-theme="dark"] .appointments-status-option,
    html[data-theme="dark"] .appointments-filter-reset,
    html[data-theme="dark"] .appointments-filter-close {
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }

    html[data-theme="dark"] .appointments-status-option:hover,
    html[data-theme="dark"] .appointments-status-option.is-selected {
        color: #facc15 !important;
        -webkit-text-fill-color: #facc15 !important;
    }

    html[data-theme="dark"] .appointments-filter-reset,
    html[data-theme="dark"] .appointments-filter-close {
        background: rgba(30, 41, 59, 0.92);
        color: #e2e8f0;
        border-color: rgba(148, 163, 184, 0.18);
    }

    html[data-theme="dark"] .appointments-filter-reset:hover,
    html[data-theme="dark"] .appointments-filter-reset:focus-visible,
    html[data-theme="dark"] .appointments-filter-close:hover,
    html[data-theme="dark"] .appointments-filter-close:focus-visible {
        background: #facc15;
        border-color: #facc15;
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
    }

    .appointments-search-toggle:focus-visible {
        outline: none !important;
    }

    .btn-add-walkin {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        position: relative;
        overflow: hidden;
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff !important; 
        padding: 11px 18px;
        border-radius: 999px;
        text-decoration: none;
        font-weight: 800;
        font-size: 14px;
        white-space: nowrap;
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.12),
            0 10px 22px rgba(112, 19, 27, 0.20);
        transition: color .08s linear, transform .18s ease, box-shadow .18s ease, border-color .18s ease;
        border: 1px solid #8f2230;
        z-index: 0;
    }

    .btn-add-walkin::after {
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

    .btn-icon {
        width: 28px;
        height: 28px;
        border-radius: 999px;
        background: #ffefb5;
        color: #70131B;
        font-size: 15px;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        position: relative;
        z-index: 1;
        margin-right: 0;
    }

    .btn-text {
        position: relative;
        z-index: 1;
    }

    .btn-add-walkin:hover {
        transform: translateY(-2px);
        background: #facc15;
        color: #111827 !important;
        border-color: #facc15;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(112, 19, 27, 0.16);
        text-decoration: none;
    }

    .btn-add-walkin:hover .btn-icon {
        background: #111827;
        color: #facc15;
    }
    .btn-add-walkin:hover::after {
        transform: translateX(135%);
    }

    .appointment-highlight-row {
        position: relative;
        background: linear-gradient(180deg, rgba(255, 248, 208, 0.98), rgba(255, 243, 191, 0.98));
        box-shadow: inset 4px 0 0 #f59e0b;
        transition: background 0.3s ease, box-shadow 0.3s ease;
    }

    .appointment-highlight-row td {
        background: transparent;
    }

    .appointment-row-clickable {
        cursor: pointer;
    }

    .appointment-row-clickable td {
        transition: background 0.16s ease;
    }

    .appointment-row-clickable:hover td {
        background: rgba(219, 234, 254, 0.52);
    }

    html[data-theme="dark"] .appointment-highlight-row {
        background: linear-gradient(180deg, rgba(120, 53, 15, 0.34), rgba(146, 64, 14, 0.28));
        box-shadow: inset 4px 0 0 #fbbf24;
    }

    html[data-theme="dark"] .appointment-row-clickable:hover td {
        background: rgba(30, 64, 175, 0.28);
    }

    @keyframes appointmentHighlightPulse {
        0%, 100% {
            box-shadow: inset 4px 0 0 #f59e0b, 0 0 0 rgba(245, 158, 11, 0);
        }
        50% {
            box-shadow: inset 4px 0 0 #f59e0b, 0 0 0 6px rgba(245, 158, 11, 0.14);
        }
    }

    html[data-theme="dark"] .appointments-page-title {
        color: #ffffff;
        border-bottom-color: rgba(143, 34, 48, 0.70);
        background: transparent;
        box-shadow: none;
    }

    html[data-theme="dark"] .appointments-toolbar {
        border-bottom-color: rgba(250, 204, 21, 0.28);
        background: linear-gradient(135deg, rgba(112, 19, 27, 0.68) 0%, rgba(86, 16, 26, 0.64) 48%, rgba(44, 14, 18, 0.72) 100%);
        box-shadow:
            0 16px 28px rgba(0, 0, 0, 0.22);
    }

    html[data-theme="dark"] .appointments-summary-card::before {
        background: #facc15;
    }

    html[data-theme="dark"] .card {
        box-shadow:
            0 14px 28px rgba(0, 0, 0, 0.22),
            inset 0 1px 0 rgba(255,255,255,0.04);
    }

    html[data-theme="dark"] .appointments-summary-title,
    html[data-theme="dark"] .student-name,
    html[data-theme="dark"] #apptTable td,
    html[data-theme="dark"] #apptTable td div,
    html[data-theme="dark"] #apptTable td span:not(.status):not(.type-badge),
    html[data-theme="dark"] #apptTable td[style],
    html[data-theme="dark"] #apptTable td div[style] {
        color: #ffffff !important;
    }

    html[data-theme="dark"] .main .appointments-search-shell .appointments-search-input {
        background: transparent !important;
        color: #ffffff;
        border-bottom-color: rgba(143, 34, 48, 0.92) !important;
        box-shadow: none !important;
    }

    html[data-theme="dark"] .main .appointments-search-shell .appointments-search-input::placeholder {
        color: #fecdd3;
    }

    html[data-theme="dark"] .appointments-search-toggle {
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
        border-color: rgba(250, 204, 21, 0.28) !important;
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.16),
            0 12px 22px rgba(0, 0, 0, 0.24) !important;
    }
    html[data-theme="dark"] .appointment-action-menu {
        background: rgba(17, 24, 39, 0.98);
        border-color: rgba(250, 204, 21, 0.12);
        box-shadow: 0 20px 34px rgba(0, 0, 0, 0.32);
    }
    html[data-theme="dark"] .appointment-action-menu-item,
    html[data-theme="dark"] .appointment-action-menu-state {
        color: #f8fafc;
    }
    html[data-theme="dark"] .appointment-action-menu-item.is-view {
        background: rgba(127, 29, 45, 0.26);
        border-color: rgba(250, 204, 21, 0.14);
    }
    html[data-theme="dark"] .appointment-action-menu-item.is-approve {
        background: rgba(20, 83, 45, 0.88);
        border-color: rgba(74, 222, 128, 0.22);
    }
    html[data-theme="dark"] .appointment-action-menu-item.is-reschedule {
        background: rgba(146, 64, 14, 0.86);
        border-color: rgba(250, 204, 21, 0.22);
    }
    html[data-theme="dark"] .appointment-action-menu-item.is-consult {
        background: rgba(30, 64, 175, 0.88);
        border-color: rgba(147, 197, 253, 0.24);
    }
    html[data-theme="dark"] .appointment-action-menu-item.is-missed {
        background: rgba(154, 52, 18, 0.88);
        border-color: rgba(253, 186, 116, 0.22);
    }
    html[data-theme="dark"] .appointment-action-menu-item.is-reject {
        background: rgba(127, 29, 29, 0.88);
        border-color: rgba(248, 113, 113, 0.22);
    }
    html[data-theme="dark"] .appointment-action-menu-item.is-view,
    html[data-theme="dark"] .appointment-action-menu-item.is-approve,
    html[data-theme="dark"] .appointment-action-menu-item.is-reschedule,
    html[data-theme="dark"] .appointment-action-menu-item.is-reject,
    html[data-theme="dark"] .appointment-action-menu-item.is-view span,
    html[data-theme="dark"] .appointment-action-menu-item.is-approve span,
    html[data-theme="dark"] .appointment-action-menu-item.is-reschedule span,
    html[data-theme="dark"] .appointment-action-menu-item.is-reject span {
        color: #ffffff !important;
    }
    html[data-theme="dark"] .appointment-action-menu-item.is-view svg,
    html[data-theme="dark"] .appointment-action-menu-item.is-approve svg,
    html[data-theme="dark"] .appointment-action-menu-item.is-reschedule svg,
    html[data-theme="dark"] .appointment-action-menu-item.is-reject svg,
    html[data-theme="dark"] .appointment-action-menu-item.is-view svg *,
    html[data-theme="dark"] .appointment-action-menu-item.is-approve svg *,
    html[data-theme="dark"] .appointment-action-menu-item.is-reschedule svg *,
    html[data-theme="dark"] .appointment-action-menu-item.is-reject svg * {
        color: #ffffff !important;
        stroke: #ffffff !important;
    }
    html[data-theme="dark"] .btn-view,
    html[data-theme="dark"] .btn-approve,
    html[data-theme="dark"] .btn-reschedule,
    html[data-theme="dark"] .btn-reject,
    html[data-theme="dark"] .btn-cancel,
    html[data-theme="dark"] .btn-view span,
    html[data-theme="dark"] .btn-approve span,
    html[data-theme="dark"] .btn-reschedule span,
    html[data-theme="dark"] .btn-reject span,
    html[data-theme="dark"] .btn-cancel span {
        color: #ffffff !important;
    }
    html[data-theme="dark"] .btn-view svg,
    html[data-theme="dark"] .btn-approve svg,
    html[data-theme="dark"] .btn-reschedule svg,
    html[data-theme="dark"] .btn-reject svg,
    html[data-theme="dark"] .btn-cancel svg,
    html[data-theme="dark"] .btn-view svg *,
    html[data-theme="dark"] .btn-approve svg *,
    html[data-theme="dark"] .btn-reschedule svg *,
    html[data-theme="dark"] .btn-reject svg *,
    html[data-theme="dark"] .btn-cancel svg * {
        color: #ffffff !important;
        stroke: #ffffff !important;
    }
    html[data-theme="dark"] .appointment-action-menu-state {
        background: rgba(71, 85, 105, 0.86);
        border-color: rgba(148, 163, 184, 0.22);
        color: #cbd5e1;
    }
    html[data-theme="dark"] .appointment-inline-pill.is-view {
        background: linear-gradient(135deg, rgba(112, 19, 27, 0.96), rgba(143, 34, 48, 0.92));
        border-color: rgba(244, 114, 182, 0.22);
        color: #ffffff !important;
        box-shadow:
            0 0 0 3px rgba(244, 114, 182, 0.10),
            0 12px 22px rgba(0, 0, 0, 0.24);
    }
    html[data-theme="dark"] .appointment-inline-pill.is-view,
    html[data-theme="dark"] .appointment-inline-pill.is-view span,
    html[data-theme="dark"] .appointment-inline-pill.is-view svg {
        color: #ffffff !important;
    }
    html[data-theme="dark"] .appointment-inline-pill.is-view svg,
    html[data-theme="dark"] .appointment-inline-pill.is-view svg * {
        stroke: #ffffff !important;
        color: #ffffff !important;
    }
    html[data-theme="dark"] .appointment-inline-pill.is-consult {
        background: linear-gradient(135deg, rgba(112, 19, 27, 0.94), rgba(143, 34, 48, 0.90));
        border-color: rgba(244, 114, 182, 0.24);
        color: #fff1f2;
        box-shadow:
            0 0 0 3px rgba(244, 114, 182, 0.10),
            0 12px 22px rgba(0, 0, 0, 0.24);
    }
    html[data-theme="dark"] .appointment-inline-pill.is-disabled {
        background: linear-gradient(135deg, rgba(71, 85, 105, 0.92), rgba(51, 65, 85, 0.92));
        border-color: rgba(148, 163, 184, 0.26);
        color: #e2e8f0;
        box-shadow:
            0 0 0 3px rgba(148, 163, 184, 0.10),
            0 12px 22px rgba(0, 0, 0, 0.22);
    }

    html[data-theme="dark"] .modal-box {
        background: rgba(15, 23, 42, 0.98);
        border-left: 1px solid rgba(143, 34, 48, 0.36);
        border-right: 1px solid rgba(143, 34, 48, 0.36);
        border-top: 0;
        border-bottom: 0;
        box-shadow:
            0 22px 38px rgba(0, 0, 0, 0.42),
            0 0 0 1px rgba(250, 204, 21, 0.06);
    }
    html[data-theme="dark"] .main #infoModal .modal-box,
    html[data-theme="dark"] .main #statusActionModal .modal-box,
    html[data-theme="dark"] .main #rescheduleModal .modal-box {
        background: rgba(15, 23, 42, 0.98) !important;
        border-left: 1px solid rgba(143, 34, 48, 0.36) !important;
        border-right: 1px solid rgba(143, 34, 48, 0.36) !important;
        border-top: 0 !important;
        border-bottom: 0 !important;
        border-radius: 18px !important;
    }

    html[data-theme="dark"] .modal-title,
    html[data-theme="dark"] .modal-label,
    html[data-theme="dark"] .modal-val,
    html[data-theme="dark"] .modal-subtitle {
        color: #ffffff !important;
    }

    html[data-theme="dark"] .modal-title {
        border-bottom-color: rgba(250, 204, 21, 0.82);
    }

    html[data-theme="dark"] .modal-header {
        border-bottom-color: rgba(255, 255, 255, 0.12);
    }
    html[data-theme="dark"] .modal-header .modal-subtitle {
        color: rgba(255, 255, 255, 0.76);
    }
    html[data-theme="dark"] .modal-header-close {
        background: linear-gradient(135deg, #70131B, #8f2230);
        border-color: rgba(250, 204, 21, 0.22);
        color: #ffffff;
    }
    html[data-theme="dark"] .modal-header-close:hover {
        background: linear-gradient(135deg, #70131B, #8f2230);
        border-color: rgba(250, 204, 21, 0.34);
    }

    html[data-theme="dark"] .modal-row {
        background: rgba(25, 25, 28, 0.96);
        border-color: rgba(250, 204, 21, 0.14);
        box-shadow:
            inset 0 1px 0 rgba(255, 255, 255, 0.04),
            0 8px 18px rgba(0, 0, 0, 0.18);
    }

    html[data-theme="dark"] .modal-notes {
        background: rgba(255, 255, 255, 0.06);
        color: #ffffff;
        border: 1px solid rgba(250, 204, 21, 0.12);
    }

    html[data-theme="dark"] .modal-status-badge.pending { background: rgba(194, 65, 12, 0.22); color: #fdba74; border-color: rgba(251, 146, 60, 0.30); }
    html[data-theme="dark"] .modal-status-badge.approved { background: rgba(21, 128, 61, 0.24); color: #bbf7d0; border-color: rgba(74, 222, 128, 0.28); }
    html[data-theme="dark"] .modal-status-badge.completed { background: rgba(29, 78, 216, 0.24); color: #bfdbfe; border-color: rgba(96, 165, 250, 0.30); }
    html[data-theme="dark"] .modal-status-badge.cancelled { background: rgba(127, 29, 29, 0.24); color: #fecaca; border-color: rgba(248, 113, 113, 0.28); }
    html[data-theme="dark"] .modal-status-badge.expired { background: rgba(71, 85, 105, 0.26); color: #e5e7eb; border-color: rgba(148, 163, 184, 0.30); }
    html[data-theme="dark"] .modal-status-badge.missed { background: rgba(154, 52, 18, 0.24); color: #fdba74; border-color: rgba(251, 146, 60, 0.28); }
    html[data-theme="dark"] .modal-status-badge.action-approve { background: rgba(21, 128, 61, 0.24); color: #bbf7d0; border-color: rgba(74, 222, 128, 0.28); }
    html[data-theme="dark"] .modal-status-badge.action-reject { background: rgba(127, 29, 29, 0.24); color: #fecaca; border-color: rgba(248, 113, 113, 0.28); }
    html[data-theme="dark"] .modal-status-badge.action-missed { background: rgba(154, 52, 18, 0.24); color: #fdba74; border-color: rgba(251, 146, 60, 0.28); }
    html[data-theme="dark"] .modal-status-badge.action-reschedule { background: rgba(146, 64, 14, 0.24); color: #fde68a; border-color: rgba(250, 204, 21, 0.3); }

    html[data-theme="dark"] .form-input {
        background: rgba(255, 255, 255, 0.06);
        color: #ffffff;
        border-color: rgba(250, 204, 21, 0.18);
    }
    html[data-theme="dark"] .form-input:focus {
        border-color: rgba(250, 204, 21, 0.36);
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.10),
            inset 0 1px 0 rgba(255,255,255,0.04);
    }

    html[data-theme="dark"] .form-input::placeholder {
        color: rgba(255, 255, 255, 0.62);
    }

    @media (max-width: 920px) {
        .appointments-toolbar {
            flex-direction: column;
            align-items: stretch;
            border-radius: 0 0 18px 18px;
        }

        .appointments-toolbar-actions {
            width: 100%;
            justify-content: stretch;
            margin-left: 0;
        }

        .appointments-search-shell {
            width: 100%;
        }

        .appointments-search-wrap,
        .appointments-search-shell.is-open .appointments-search-wrap {
            width: 100%;
            flex: 1 1 100%;
        }

        .appointments-search-shell:not(.is-open) .appointments-search-wrap {
            width: 100%;
            flex-basis: 100%;
            opacity: 1;
            pointer-events: auto;
            transform: none;
        }

        .btn-add-walkin {
            width: 100%;
        }

        .modal-box {
            width: min(92vw, 560px);
        }

        .modal-header {
            flex-direction: column;
            align-items: stretch;
        }

        .modal-row {
            grid-template-columns: 1fr;
            gap: 6px;
        }

        #infoModal .appointment-detail-modal {
            width: min(96vw, 760px);
        }

        #infoModal .appointment-detail-header {
            align-items: stretch;
            flex-direction: column;
            padding: 22px;
        }

        #infoModal .appointment-detail-status {
            min-width: 0;
            width: 100%;
        }

        .appointment-detail-body {
            padding: 18px;
        }

        .appointment-detail-grid,
        .appointment-detail-footer {
            grid-template-columns: 1fr;
        }

        .appointment-student-layout {
            grid-template-columns: 1fr;
            justify-items: center;
            text-align: center;
        }

        .appointment-student-info p {
            justify-content: center;
        }

        .appointment-info-list > div {
            grid-template-columns: 1fr;
            gap: 6px;
        }

        .appointment-timeline {
            grid-template-columns: 1fr;
            gap: 16px;
            padding: 8px 0 0;
        }

        .timeline-line {
            display: none;
        }

        .appointments-filter-panel {
            position: fixed !important;
            right: 16px !important;
            left: 16px !important;
            top: auto !important;
            bottom: auto !important;
            width: auto !important;
            max-height: 70vh !important;
            overflow-y: auto !important;
        }

        .appointments-filter-shell.is-open .appointments-filter-panel {
            display: block !important;
        }

        .card table,
        .appointments-table,
        table {
            display: block !important;
            overflow-x: auto !important;
            -webkit-overflow-scrolling: touch;
            width: 100% !important;
            max-width: 100% !important;
        }

        .card table,
        .appointments-table {
            min-width: 1200px !important;
        }

        .card table thead,
        .card table tbody,
        .card table tr {
            display: table !important;
            width: 100% !important;
        }

        /* MOBILE: Modal Responsive */
        .modal-box {
            max-height: 90vh !important;
            width: 95vw !important;
            max-width: 95vw !important;
            overflow-y: auto !important;
        }

        .modal-content {
            max-height: 80vh !important;
            overflow-y: auto !important;
        }

        .modal-form-grid {
            grid-template-columns: 1fr !important;
        }

        .modal-actions {
            flex-wrap: wrap !important;
            gap: 8px !important;
        }

        .modal-actions button {
            flex: 1 1 45% !important;
            min-width: 100px !important;
        }
    }

    html[data-theme="dark"] .appointments-filter-panel {
        background: rgba(35, 17, 25, 0.96) !important;
        border-color: rgba(255, 255, 255, 0.12) !important;
    }

    html[data-theme="dark"] .appointments-filter-panel-title {
        color: #f3d6da !important;
    }

    html[data-theme="dark"] .appointments-status-display {
        background: rgba(18, 18, 18, 0.55) !important;
        color: #f8fafc !important;
        border-color: rgba(255, 255, 255, 0.08) !important;
    }

    html[data-theme="dark"] .modal-box {
        background: rgba(35, 17, 25, 0.96) !important;
    }

    html[data-theme="dark"] .modal-header {
        border-color: rgba(255, 255, 255, 0.12) !important;
    }

    html[data-theme="dark"] .modal-form-label {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .modal-form-input,
    html[data-theme="dark"] .modal-form-select {
        background: rgba(18, 18, 18, 0.55) !important;
        color: #f8fafc !important;
        border-color: rgba(255, 255, 255, 0.08) !important;
    }

    html[data-theme="dark"] .appointments-table {
        background: rgba(18, 18, 18, 0.4) !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .appointments-table th {
        background: rgba(18, 18, 18, 0.55) !important;
        color: #f8fafc !important;
        border-color: rgba(255, 255, 255, 0.08) !important;
    }

    html[data-theme="dark"] .appointments-table td {
        border-color: rgba(255, 255, 255, 0.08) !important;
        color: #f8fafc !important;
    }

    /* Health Records-inspired appointments refresh */
    .appointments-toolbar {
        border-radius: 16px;
        border: 1px solid #e5e7eb;
        background: #ffffff;
        box-shadow: 0 14px 34px rgba(15, 23, 42, .06);
        margin-bottom: 12px;
    }
    .appointments-title-block {
        display: flex;
        flex-direction: column;
        gap: 6px;
        min-width: 0;
    }
    .appointments-page-title {
        color: #0f172a;
        font-size: 26px;
        line-height: 1.08;
        letter-spacing: 0;
    }
    .appointments-page-title svg {
        width: 54px;
        height: 54px;
        padding: 13px;
        border-radius: 14px;
        background: #fff1f2;
        color: #b91c1c;
    }
    .appointments-page-description {
        margin: 0;
        color: #64748b;
        font-size: 13px;
        font-weight: 700;
        line-height: 1.45;
    }
    .appointments-last-updated {
        display: grid;
        grid-template-columns: 42px auto;
        gap: 10px;
        align-items: center;
        color: #0f172a;
        flex: 0 0 auto;
    }
    .appointments-last-updated-icon {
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
    .appointments-last-updated-icon svg {
        width: 20px !important;
        height: 20px !important;
        display: block !important;
        margin: auto !important;
        transform: none !important;
        position: static !important;
        inset: auto !important;
        flex: 0 0 20px !important;
    }
    .appointments-last-updated span {
        display: block;
        color: #64748b;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    .appointments-last-updated strong {
        display: block;
        margin-top: 2px;
        font-size: 13px;
        font-weight: 900;
        line-height: 1.25;
    }
    .appointments-last-updated > .appointments-last-updated-icon {
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        place-items: center !important;
        padding: 0 !important;
        text-align: center !important;
    }
    .appointments-last-updated > .appointments-last-updated-icon > svg {
        display: block !important;
        width: 20px !important;
        height: 20px !important;
        margin: 0 !important;
        transform: translate(0, 0) !important;
    }
    .appointments-modern-summary {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 20px;
    }
    .appointments-modern-card {
        position: relative;
        min-height: 102px;
        border-radius: 14px;
        border: 1px solid #e5e7eb;
        background: #ffffff;
        padding: 14px;
        display: grid;
        grid-template-columns: 44px minmax(0, 1fr);
        align-items: center;
        gap: 14px;
        overflow: hidden;
        box-shadow: 0 10px 24px rgba(15, 23, 42, .04);
        transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease;
    }
    .appointments-modern-card::before {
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
    .appointments-modern-card:hover {
        transform: translateY(-3px);
        border-color: rgba(112, 19, 27, .22);
        box-shadow: 0 18px 34px rgba(112, 19, 27, .14);
    }
    .appointments-modern-card:hover::before {
        opacity: 1;
        transform: translateX(520%) skewX(-18deg);
    }
    .appointments-modern-card > * {
        position: relative;
        z-index: 2;
    }
    .appointments-modern-icon {
        width: 44px;
        height: 44px;
        border-radius: 999px;
        display: grid;
        place-items: center;
        background: #fff1f2;
        color: #b91c1c;
    }
    .appointments-modern-icon svg {
        width: 24px;
        height: 24px;
    }
    .appointments-modern-label {
        display: block;
        color: #111827;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    .appointments-modern-copy strong {
        display: block;
        margin-top: 6px;
        color: #0f172a;
        font-size: 24px;
        font-weight: 900;
        line-height: 1.05;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .appointments-modern-copy span:last-child {
        display: block;
        margin-top: 7px;
        color: #64748b;
        font-size: 12px;
        font-weight: 900;
    }
    .appointments-summary-card {
        border-radius: 16px;
        border: 1px solid #e5e7eb;
        box-shadow: 0 14px 34px rgba(15, 23, 42, .06);
        overflow: visible;
        padding: 18px 20px 20px;
    }
    .appointments-summary-head {
        align-items: center;
        padding: 0;
        margin-bottom: 12px;
    }
    .appointments-summary-title {
        color: #0f172a;
        font-size: 18px;
        font-weight: 900;
        line-height: 1.1;
    }
    .appointments-toolbar-actions {
        width: min(100%, 440px);
        display: grid;
        grid-template-columns: minmax(220px, 1fr) auto;
        align-items: center;
        gap: 12px;
    }
    .appointments-search-shell,
    .appointments-search-wrap,
    .appointments-search-shell.is-open .appointments-search-wrap {
        width: 100%;
        flex: 1 1 auto;
        opacity: 1;
        pointer-events: auto;
    }
    .appointments-search-wrap {
        position: relative;
        min-height: 42px;
        align-items: center;
        border-bottom: 3px solid #8f2230 !important;
    }
    .appointments-search-icon {
        width: 18px;
        height: 18px;
        margin: 0 2px;
        color: #9f1239;
        transform: none;
    }
    .main .appointments-search-shell .appointments-search-input {
        min-height: 40px;
        height: 40px;
        padding: 8px 0 !important;
        color: #0f172a;
        font-weight: 800;
    }
    .main .appointments-search-shell .appointments-search-input::placeholder {
        color: #94a3b8;
        font-weight: 800;
    }
    .appointments-filter-toggle {
        min-height: 42px !important;
        min-width: 106px !important;
        border-radius: 12px !important;
        border: 1px solid #7f1d2d !important;
        background: #7f1d2d !important;
        box-shadow: none !important;
        overflow: hidden;
    }
    .appointments-filter-toggle::after {
        content: "";
        position: absolute;
        top: -40%;
        left: -130%;
        width: 120%;
        height: 180%;
        background: linear-gradient(115deg, rgba(250,204,21,0) 0%, rgba(255,247,181,.58) 45%, rgba(250,204,21,0) 100%);
        transform: skewX(-20deg);
        transition: left 1.5s ease;
        pointer-events: none;
    }
    .appointments-filter-toggle:hover::after,
    .appointments-filter-toggle:focus-visible::after {
        left: 125%;
    }
    .appointments-filter-toggle:hover,
    .appointments-filter-toggle:focus-visible {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #7f1d2d !important;
    }
    @media (max-width: 1180px) {
        .appointments-modern-summary {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 768px) {
        .appointments-modern-summary,
        .appointments-toolbar-actions {
            grid-template-columns: 1fr;
        }
        .appointments-summary-head {
            align-items: stretch;
            flex-direction: column;
        }
        .appointments-filter-toggle {
            width: 100% !important;
        }
    }
    html[data-theme="dark"] .appointments-toolbar,
    html[data-theme="dark"] .appointments-modern-card,
    html[data-theme="dark"] .appointments-summary-card {
        background: rgba(15,23,42,.98) !important;
        border-color: rgba(250,204,21,.18) !important;
    }
    html[data-theme="dark"] .appointments-page-title,
    html[data-theme="dark"] .appointments-last-updated strong,
    html[data-theme="dark"] .appointments-summary-title,
    html[data-theme="dark"] .appointments-modern-label,
    html[data-theme="dark"] .appointments-modern-copy strong,
    html[data-theme="dark"] .main .appointments-search-shell .appointments-search-input {
        color: #ffffff !important;
    }
    html[data-theme="dark"] .appointments-page-description,
    html[data-theme="dark"] .appointments-last-updated span,
    html[data-theme="dark"] .appointments-modern-copy span:last-child,
    html[data-theme="dark"] .main .appointments-search-shell .appointments-search-input::placeholder {
        color: #cbd5e1 !important;
    }
    html[data-theme="dark"] .appointments-last-updated-icon {
        background: rgba(250, 204, 21, .12);
        color: #facc15;
    }

    .appointments-search-wrap,
    .appointments-search-shell.is-open .appointments-search-wrap {
        width: 100%;
        min-height: 48px !important;
        height: 48px;
        border: 1px solid rgba(143, 34, 48, .22) !important;
        border-radius: 16px !important;
        background: #ffffff !important;
        box-shadow: none !important;
        padding: 0 10px 0 14px !important;
        gap: 10px;
        overflow: hidden;
    }
    .appointments-search-wrap::before {
        content: none !important;
    }
    .appointments-search-wrap::after {
        content: none !important;
    }
    .appointments-search-icon {
        margin: 0 !important;
        color: #9f1239 !important;
        transform: none !important;
    }
    .main .appointments-search-shell .appointments-search-input {
        min-height: 46px !important;
        height: 46px !important;
        padding: 8px 0 !important;
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }
    .main .appointments-search-shell .appointments-search-input:focus {
        transform: none;
        box-shadow: none !important;
    }
    html[data-theme="dark"] .appointments-search-wrap,
    html[data-theme="dark"] .appointments-search-shell.is-open .appointments-search-wrap {
        background: rgba(15, 23, 42, .96) !important;
        border-color: rgba(250, 204, 21, .28) !important;
    }
    html[data-theme="dark"] .appointments-search-wrap::after {
        background-color: rgba(250, 204, 21, .18);
    }

    .appointments-status-option:hover,
    .appointments-status-option:focus-visible {
        transform: translateY(-1px);
        border-color: #8B0000;
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #ffffff !important;
        box-shadow: 0 12px 20px rgba(139, 0, 0, 0.16);
        outline: none;
    }
    .appointments-status-option.is-selected {
        transform: translateY(-1px);
        border-color: #8B0000;
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #facc15 !important;
        box-shadow: 0 12px 20px rgba(139, 0, 0, 0.16);
    }
    html[data-theme="dark"] .appointments-status-option:hover,
    html[data-theme="dark"] .appointments-status-option:focus-visible {
        background: linear-gradient(135deg, #8B0000, #70131B);
        border-color: #8B0000;
        color: #ffffff !important;
    }
    html[data-theme="dark"] .appointments-status-option.is-selected {
        background: linear-gradient(135deg, #8B0000, #70131B);
        border-color: #facc15;
        color: #facc15 !important;
    }

    .appointments-title-block {
        display: grid !important;
        grid-template-columns: 54px minmax(0, 1fr) !important;
        column-gap: 12px !important;
        row-gap: 2px !important;
        align-items: center !important;
    }
    .appointments-title-block .appointments-page-title {
        display: contents !important;
    }
    .appointments-title-block .appointments-page-title svg {
        grid-column: 1 !important;
        grid-row: 1 / span 2 !important;
    }
    .appointments-title-block .appointments-page-title span {
        grid-column: 2 !important;
        grid-row: 1 !important;
        color: #0f172a;
        font-size: 26px;
        line-height: 1.08;
        font-weight: 900;
    }
    .appointments-title-block .appointments-page-description {
        grid-column: 2 !important;
        grid-row: 2 !important;
        margin: 0 !important;
        align-self: start !important;
    }
    .appointments-modern-summary {
        gap: 10px !important;
        margin-bottom: 14px !important;
    }
    .appointments-modern-card {
        min-height: 118px !important;
        padding: 14px !important;
        grid-template-columns: 44px minmax(0, 1fr) !important;
        gap: 14px !important;
    }
    .appointments-modern-icon {
        width: 44px !important;
        height: 44px !important;
    }
    .appointments-modern-icon svg {
        width: 24px !important;
        height: 24px !important;
    }
    .appointments-modern-copy strong {
        margin-top: 6px !important;
        font-size: 24px !important;
    }
    .appointments-modern-copy span:last-child {
        margin-top: 7px !important;
        font-size: 12px !important;
    }
    html[data-theme="dark"] .appointments-title-block .appointments-page-title span {
        color: #ffffff !important;
    }
    .appointments-overview {
        margin-bottom: 16px !important;
        border-radius: 16px !important;
        border: 1px solid #e5e7eb !important;
        background: #ffffff !important;
        box-shadow: 0 14px 34px rgba(15, 23, 42, .06) !important;
        overflow: hidden !important;
    }
    .appointments-overview .appointments-toolbar {
        margin-bottom: 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        border-bottom: 1px solid #e5e7eb !important;
    }
    .appointments-overview .appointments-modern-summary {
        padding: 12px 20px 18px !important;
        margin-bottom: 0 !important;
    }
    html[data-theme="dark"] .appointments-overview {
        background: rgba(15, 23, 42, .98) !important;
        border-color: rgba(250, 204, 21, .18) !important;
        box-shadow: 0 18px 36px rgba(0, 0, 0, .22) !important;
    }
    html[data-theme="dark"] .appointments-overview .appointments-toolbar {
        border-bottom-color: rgba(255, 255, 255, .10) !important;
    }
    @media (max-width: 560px) {
        .appointments-title-block {
            grid-template-columns: 1fr !important;
        }
        .appointments-title-block .appointments-page-title svg,
        .appointments-title-block .appointments-page-title span,
        .appointments-title-block .appointments-page-description {
            grid-column: 1 !important;
            grid-row: auto !important;
        }
    }

    #infoModal.modal-overlay,
    #statusActionModal.modal-overlay,
    #rescheduleModal.modal-overlay {
        background: rgba(15, 23, 42, .68) !important;
        backdrop-filter: blur(8px);
        padding: 22px 18px !important;
        align-items: center;
        justify-content: center;
    }

    #infoModal .modal-box,
    #statusActionModal .modal-box,
    #rescheduleModal .modal-box {
        border: 1px solid rgba(255, 255, 255, .62) !important;
        border-top: 0 !important;
        border-bottom: 0 !important;
        border-radius: 24px !important;
        background: linear-gradient(180deg, rgba(255,255,255,.96), rgba(248,250,252,.98)) !important;
        box-shadow: 0 26px 60px rgba(15, 23, 42, .24) !important;
        overflow: hidden !important;
        display: flex !important;
        flex-direction: column !important;
        max-height: calc(100vh - 44px) !important;
    }

    #infoModal .modal-header,
    #statusActionModal .modal-header,
    #rescheduleModal .modal-header {
        position: relative;
        align-items: flex-start !important;
        gap: 16px !important;
        padding: 18px 20px 14px !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: linear-gradient(135deg, #7f1d1d, #991b1b 55%, #b91c1c) !important;
        color: #ffffff !important;
        box-shadow: none !important;
    }

    #infoModal .modal-header::after,
    #statusActionModal .modal-header::after,
    #rescheduleModal .modal-header::after {
        content: none !important;
    }

    #infoModal .modal-header-main,
    #statusActionModal .modal-header-main,
    #rescheduleModal .modal-header-main {
        display: flex !important;
        align-items: flex-start !important;
        gap: 14px !important;
        min-width: 0;
        width: auto !important;
    }

    #infoModal .modal-header-main {
        flex-wrap: nowrap !important;
    }

    #infoModal .modal-header-main h3,
    #infoModal .modal-header-main .appointment-detail-id-line {
        flex-basis: auto !important;
    }

    #infoModal .modal-header-main h3 {
        display: block !important;
    }

    #infoModal .modal-header-main {
        display: grid !important;
        grid-template-columns: 46px minmax(0, 1fr) !important;
        column-gap: 14px !important;
        row-gap: 4px !important;
    }

    #infoModal .modal-header-main::before,
    #statusActionModal .modal-header-main::before,
    #rescheduleModal .modal-header-main::before {
        content: "AP";
        width: 46px;
        height: 46px;
        flex: 0 0 46px;
        border-radius: 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, .16);
        border: 1px solid rgba(255, 255, 255, .24);
        color: #facc15;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: .08em;
        box-shadow: 0 12px 24px rgba(15, 23, 42, .16);
    }

    #statusActionModal .modal-header-main::before {
        content: "RA";
    }

    #rescheduleModal .modal-header-main::before {
        content: "RS";
    }

    #infoModal .modal-header-main::before {
        grid-column: 1 !important;
        grid-row: 1 / span 2 !important;
    }

    #infoModal .modal-title {
        grid-column: 2 !important;
        grid-row: 1 !important;
    }

    #infoModal .appointment-detail-id-line {
        grid-column: 2 !important;
        grid-row: 2 !important;
        display: flex !important;
        flex-wrap: wrap !important;
        gap: 4px 6px !important;
    }

    #infoModal .modal-title,
    #statusActionModal .modal-title,
    #rescheduleModal .modal-title {
        margin: 0 !important;
        color: #ffffff !important;
        font-size: 1rem !important;
        line-height: 1.2 !important;
        font-weight: 800 !important;
        letter-spacing: .08em !important;
        text-transform: uppercase !important;
    }

    #infoModal .appointment-detail-id-line,
    #statusActionModal .appointment-detail-id-line,
    #rescheduleModal .appointment-detail-id-line {
        margin: 6px 0 0 !important;
        color: rgba(255, 255, 255, .92) !important;
        font-size: 12px !important;
        line-height: 1.55 !important;
    }

    #infoModal .appointment-detail-id-line span,
    #statusActionModal .appointment-detail-id-line span,
    #rescheduleModal .appointment-detail-id-line span,
    #infoModal .appointment-detail-id-line strong,
    #statusActionModal .appointment-detail-id-line strong,
    #rescheduleModal .appointment-detail-id-line strong {
        color: #ffffff !important;
    }

    #infoModal .appointment-detail-header > .modal-status-badge,
    #statusActionModal .appointment-detail-header > .modal-status-badge,
    #rescheduleModal .appointment-detail-header > .modal-status-badge,
    #mStatus,
    #statusActionBadge {
        display: none !important;
    }

    #infoModal .modal-header-close,
    #statusActionModal .modal-header-close,
    #rescheduleModal .modal-header-close {
        width: 40px !important;
        height: 40px !important;
        min-width: 40px !important;
        min-height: 40px !important;
        margin-left: auto !important;
        flex: 0 0 40px !important;
        border-radius: 999px !important;
        border: 1px solid #8f2230 !important;
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
        color: #ffffff !important;
        box-shadow: 0 0 0 3px rgba(112, 19, 27, .12), 0 10px 22px rgba(112, 19, 27, .20) !important;
        transform: none !important;
    }

    #infoModal .modal-header-close::after,
    #statusActionModal .modal-header-close::after,
    #rescheduleModal .modal-header-close::after {
        background: linear-gradient(120deg, rgba(255,248,196,0) 0%, rgba(255,239,181,.14) 22%, rgba(255,239,181,.52) 48%, rgba(255,239,181,.14) 72%, rgba(255,248,196,0) 100%) !important;
    }

    #infoModal .modal-header-close:hover,
    #infoModal .modal-header-close:focus-visible,
    #statusActionModal .modal-header-close:hover,
    #statusActionModal .modal-header-close:focus-visible,
    #rescheduleModal .modal-header-close:hover,
    #rescheduleModal .modal-header-close:focus-visible {
        transform: translateY(-1px) !important;
        border-color: #facc15 !important;
        color: #70131B !important;
        background: #facc15 !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .18), 0 14px 24px rgba(112, 19, 27, .16) !important;
    }

    #infoModal .appointment-detail-copy,
    #statusActionModal .appointment-detail-copy,
    #rescheduleModal .appointment-detail-copy {
        color: inherit;
    }

    #infoModal .appointment-detail-body,
    #statusActionModal .appointment-detail-body,
    #rescheduleModal .appointment-detail-body {
        min-height: 0 !important;
        overflow-y: auto !important;
        overscroll-behavior: contain;
        scrollbar-width: thin;
        scrollbar-color: rgba(112, 19, 27, .42) transparent;
    }

    #infoModal .appointment-detail-body::-webkit-scrollbar,
    #statusActionModal .appointment-detail-body::-webkit-scrollbar,
    #rescheduleModal .appointment-detail-body::-webkit-scrollbar {
        width: 8px;
    }

    #infoModal .appointment-detail-body::-webkit-scrollbar-thumb,
    #statusActionModal .appointment-detail-body::-webkit-scrollbar-thumb,
    #rescheduleModal .appointment-detail-body::-webkit-scrollbar-thumb {
        border-radius: 999px;
        background: rgba(112, 19, 27, .42);
    }

    html[data-theme="dark"] #infoModal .modal-box,
    html[data-theme="dark"] #statusActionModal .modal-box,
    html[data-theme="dark"] #rescheduleModal .modal-box {
        background: linear-gradient(180deg, rgba(15, 23, 42, .98), rgba(17, 24, 39, .98)) !important;
        border-color: rgba(148, 163, 184, .20) !important;
        border-top: 0 !important;
        border-bottom: 0 !important;
        box-shadow: 0 26px 70px rgba(0, 0, 0, .48) !important;
    }

    html[data-theme="dark"] #infoModal .appointment-detail-card,
    html[data-theme="dark"] #infoModal .appointment-notes-panel,
    html[data-theme="dark"] #infoModal .appointment-timeline-panel,
    html[data-theme="dark"] #statusActionModal .appointment-detail-card,
    html[data-theme="dark"] #statusActionModal .appointment-notes-panel,
    html[data-theme="dark"] #statusActionModal .appointment-timeline-panel,
    html[data-theme="dark"] #rescheduleModal .appointment-detail-card,
    html[data-theme="dark"] #rescheduleModal .appointment-notes-panel,
    html[data-theme="dark"] #rescheduleModal .appointment-timeline-panel {
        background: #111827 !important;
        border-color: rgba(250, 204, 21, .16) !important;
        box-shadow: 0 18px 36px rgba(0, 0, 0, .34) !important;
    }

    html[data-theme="dark"] #infoModal .appointment-detail-card h4,
    html[data-theme="dark"] #infoModal .appointment-student-info > strong,
    html[data-theme="dark"] #infoModal .appointment-info-list strong,
    html[data-theme="dark"] #infoModal .appointment-notes-title,
    html[data-theme="dark"] #infoModal .appointment-consultation-panel .appointment-notes-title,
    html[data-theme="dark"] #infoModal .appointment-consultation-panel .appointment-note-value,
    html[data-theme="dark"] #infoModal .appointment-clinical-findings > span,
    html[data-theme="dark"] #infoModal .appointment-clinical-findings p,
    html[data-theme="dark"] #infoModal .appointment-consultation-panel h4,
    html[data-theme="dark"] #infoModal .appointment-consultation-row strong,
    html[data-theme="dark"] #infoModal .appointment-timeline-panel h4,
    html[data-theme="dark"] #infoModal .timeline-step strong,
    html[data-theme="dark"] #infoModal .appointment-detail-footer strong {
        color: #ffffff !important;
    }

    html[data-theme="dark"] #infoModal .appointment-student-info p,
    html[data-theme="dark"] #infoModal .appointment-student-info p span,
    html[data-theme="dark"] #infoModal .appointment-info-list span,
    html[data-theme="dark"] #infoModal .appointment-notes-panel p,
    html[data-theme="dark"] #infoModal .appointment-consultation-group h5,
    html[data-theme="dark"] #infoModal .appointment-consultation-row span,
    html[data-theme="dark"] #infoModal .timeline-step small {
        color: #cbd5e1 !important;
    }
    html[data-theme="dark"] #infoModal .appointment-detail-footer {
        background: #172235 !important;
        border: 1px solid rgba(250, 204, 21, .16) !important;
        color: #cbd5e1 !important;
        box-shadow: 0 10px 24px rgba(0, 0, 0, .22) !important;
    }
    html[data-theme="dark"] #infoModal .appointment-detail-footer svg {
        color: #facc15 !important;
        stroke: #facc15 !important;
    }

    html[data-theme="dark"] #infoModal .appointment-info-list > div,
    html[data-theme="dark"] #infoModal .appointment-clinical-findings,
    html[data-theme="dark"] #infoModal .appointment-consultation-group,
    html[data-theme="dark"] #infoModal .appointment-consultation-group + .appointment-consultation-group,
    html[data-theme="dark"] #infoModal .appointment-consultation-row {
        border-color: rgba(250, 204, 21, .14) !important;
    }

    html[data-theme="dark"] #infoModal .appointment-detail-card svg,
    html[data-theme="dark"] #infoModal .appointment-notes-panel svg,
    html[data-theme="dark"] #infoModal .appointment-timeline-panel svg {
        color: #facc15 !important;
        stroke: #facc15 !important;
    }

    .appointment-inline-pill.is-view,
    .appointment-action-menu-item.is-view {
        background: linear-gradient(135deg, #ffffff, #fff3f5) !important;
        color: #70131B !important;
        border: 1px solid #f0d7dc !important;
        box-shadow: 0 10px 20px rgba(15, 23, 42, .08) !important;
    }

    .appointment-inline-pill.is-view {
        width: auto !important;
        min-width: 94px !important;
        max-width: none !important;
        min-height: 36px !important;
        padding: 8px 18px !important;
        gap: 6px !important;
        font-size: 12px !important;
        font-weight: 800 !important;
    }

    .appointment-inline-pill.is-view:hover,
    .appointment-inline-pill.is-view:focus-visible,
    .appointment-action-menu-item.is-view:hover,
    .appointment-action-menu-item.is-view:focus-visible {
        transform: translateY(-1px);
        background: linear-gradient(135deg, #fff7f8, #ffe7ed) !important;
        border-color: #d9a9b4 !important;
        color: #70131B !important;
        box-shadow: 0 14px 24px rgba(112, 19, 27, .12) !important;
    }

    .appointment-inline-pill.is-view svg,
    .appointment-action-menu-item.is-view svg,
    .appointment-inline-pill.is-view svg *,
    .appointment-action-menu-item.is-view svg * {
        width: 14px !important;
        height: 14px !important;
        color: #70131B !important;
        stroke: #70131B !important;
    }

    html[data-theme="dark"] .appointment-inline-pill.is-view,
    html[data-theme="dark"] .appointment-action-menu-item.is-view {
        background: linear-gradient(135deg, rgba(127, 29, 45, .22), rgba(148, 28, 57, .18)) !important;
        border-color: rgba(250, 204, 21, .18) !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] .appointment-inline-pill.is-view:hover,
    html[data-theme="dark"] .appointment-inline-pill.is-view:focus-visible,
    html[data-theme="dark"] .appointment-action-menu-item.is-view:hover,
    html[data-theme="dark"] .appointment-action-menu-item.is-view:focus-visible {
        border-color: rgba(250, 204, 21, .4) !important;
        box-shadow: 0 14px 24px rgba(0, 0, 0, .22) !important;
    }

    html[data-theme="dark"] .appointment-inline-pill.is-view svg,
    html[data-theme="dark"] .appointment-action-menu-item.is-view svg,
    html[data-theme="dark"] .appointment-inline-pill.is-view svg *,
    html[data-theme="dark"] .appointment-action-menu-item.is-view svg * {
        color: #ffffff !important;
        stroke: #ffffff !important;
    }

    /* Final light-mode surface pass */
    html:not([data-theme="dark"]) .appointments-modern-card,
    html:not([data-theme="dark"]) .appointments-summary-card {
        border: 1px solid rgba(250, 204, 21, 0.22) !important;
        box-shadow: 0 14px 28px rgba(112, 19, 27, 0.12), 0 4px 12px rgba(15, 23, 42, 0.06) !important;
    }

    html:not([data-theme="dark"]) .appointments-search-wrap,
    html:not([data-theme="dark"]) .appointments-search-shell.is-open .appointments-search-wrap,
    html:not([data-theme="dark"]) .appointments-filter-toggle,
    html:not([data-theme="dark"]) .appointments-filter-reset,
    html:not([data-theme="dark"]) .appointments-filter-close,
    html:not([data-theme="dark"]) .modal-header-close {
        border: 1px solid rgba(250, 204, 21, 0.22) !important;
        box-shadow: 0 12px 24px rgba(112, 19, 27, 0.10), 0 3px 10px rgba(15, 23, 42, 0.05) !important;
    }

    html[data-theme="dark"] .appointments-filter-panel,
    html[data-theme="dark"] .appointments-status-menu {
        background: rgba(35, 17, 25, .98) !important;
        border-color: rgba(250, 204, 21, .22) !important;
    }
    html[data-theme="dark"] .appointments-status-option,
    html[data-theme="dark"] .appointments-filter-reset,
    html[data-theme="dark"] .appointments-filter-close {
        background: #1f2937 !important;
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
        border-color: rgba(148, 163, 184, .28) !important;
    }
    html[data-theme="dark"] .appointments-status-option:hover,
    html[data-theme="dark"] .appointments-status-option.is-selected {
        background: #8B0000 !important;
        color: #facc15 !important;
        -webkit-text-fill-color: #facc15 !important;
        border-color: #facc15 !important;
    }
    html[data-theme="dark"] .appointments-filter-reset:hover,
    html[data-theme="dark"] .appointments-filter-reset:focus-visible,
    html[data-theme="dark"] .appointments-filter-close:hover,
    html[data-theme="dark"] .appointments-filter-close:focus-visible {
        background: #facc15 !important;
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
        border-color: #facc15 !important;
    }

    /* Standard modal chrome: view, approve/reject, and reschedule */
    #infoModal .modal-box,
    #statusActionModal .modal-box,
    #rescheduleModal .modal-box,
    html[data-theme="dark"] #infoModal .modal-box,
    html[data-theme="dark"] #statusActionModal .modal-box,
    html[data-theme="dark"] #rescheduleModal .modal-box {
        border: 1px solid rgba(112, 19, 27, .18) !important;
    }

    #infoModal .modal-header,
    #statusActionModal .modal-header,
    #rescheduleModal .modal-header {
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
    }

    #infoModal .modal-header-close,
    #statusActionModal .modal-header-close,
    #rescheduleModal .modal-header-close {
        border: 1px solid #8f2230 !important;
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
        color: #ffffff !important;
    }

    #infoModal .modal-header-close:hover,
    #infoModal .modal-header-close:focus-visible,
    #statusActionModal .modal-header-close:hover,
    #statusActionModal .modal-header-close:focus-visible,
    #rescheduleModal .modal-header-close:hover,
    #rescheduleModal .modal-header-close:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }

    /* Final appointment modal and toolbar control pass */
    .main #infoModal .modal-box,
    .main #statusActionModal .modal-box,
    .main #rescheduleModal .modal-box {
        border: 0 !important;
        border-left: 1px solid rgba(112, 19, 27, .18) !important;
        border-right: 1px solid rgba(112, 19, 27, .18) !important;
        border-top: 0 !important;
        border-bottom: 0 !important;
    }

    html[data-theme="dark"] .main #infoModal .modal-box,
    html[data-theme="dark"] .main #statusActionModal .modal-box,
    html[data-theme="dark"] .main #rescheduleModal .modal-box {
        border: 0 !important;
        border-left: 1px solid rgba(148, 163, 184, .20) !important;
        border-right: 1px solid rgba(148, 163, 184, .20) !important;
        border-top: 0 !important;
        border-bottom: 0 !important;
    }

    #infoModal .modal-header-main::before,
    #statusActionModal .modal-header-main::before,
    #rescheduleModal .modal-header-main::before {
        color: #ffffff !important;
    }

    #statusActionModal .modal-header-main,
    #rescheduleModal .modal-header-main {
        display: grid !important;
        grid-template-columns: 46px minmax(0, 1fr) !important;
        column-gap: 14px !important;
        row-gap: 4px !important;
        align-items: start !important;
    }

    #statusActionModal .modal-header-main::before,
    #rescheduleModal .modal-header-main::before {
        grid-column: 1 !important;
        grid-row: 1 / span 2 !important;
    }

    #statusActionModal .modal-title,
    #rescheduleModal .modal-title {
        grid-column: 2 !important;
        grid-row: 1 !important;
    }

    #statusActionModal .appointment-detail-id-line,
    #rescheduleModal .appointment-detail-id-line {
        grid-column: 2 !important;
        grid-row: 2 !important;
        display: flex !important;
        flex-wrap: wrap !important;
        gap: 4px 6px !important;
        margin: 0 !important;
    }

    .appointments-search-wrap,
    .appointments-search-shell.is-open .appointments-search-wrap,
    .appointments-filter-toggle,
    .appointment-action-menu-toggle,
    .appointment-action-menu-item,
    .appointment-inline-pill.is-view {
        box-shadow: 0 12px 24px rgba(112, 19, 27, .10), 0 3px 10px rgba(15, 23, 42, .05) !important;
    }

    .appointments-filter-toggle,
    .appointment-action-menu-toggle,
    .appointment-inline-pill.is-view {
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
    }

    .appointment-action-menu-item,
    .appointment-action-menu-state {
        min-height: 42px !important;
        padding: 0 14px !important;
        border-radius: 12px !important;
    }

    #statusActionModal .dialog-actions,
    #rescheduleModal .dialog-actions {
        gap: 10px !important;
        align-items: center !important;
    }

    #statusActionModal .dialog-btn,
    #rescheduleModal .dialog-btn {
        min-width: 124px !important;
        min-height: 42px !important;
        height: 42px !important;
        padding: 0 16px !important;
        border-radius: 12px !important;
        border-bottom-width: 1px !important;
        font-size: 12px !important;
        font-weight: 800 !important;
        line-height: 1 !important;
        gap: 8px !important;
        white-space: nowrap !important;
        box-shadow: 0 12px 24px rgba(112, 19, 27, .10), 0 3px 10px rgba(15, 23, 42, .05) !important;
    }

    #statusActionModal .dialog-btn-secondary,
    #rescheduleModal .dialog-btn-secondary {
        border: 1px solid rgba(112, 19, 27, .20) !important;
        background: #ffffff !important;
        color: #70131B !important;
    }

    #statusActionModal .dialog-btn-approve,
    #statusActionModal .dialog-btn-reject,
    #statusActionModal .dialog-btn-warning,
    #rescheduleModal .dialog-btn-approve {
        position: relative !important;
        overflow: hidden !important;
        border: 1px solid #7f1d2d !important;
        background: #7f1d2d !important;
        color: #ffffff !important;
    }

    #statusActionModal .dialog-btn-approve::before,
    #statusActionModal .dialog-btn-reject::before,
    #statusActionModal .dialog-btn-warning::before,
    #rescheduleModal .dialog-btn-approve::before {
        content: "" !important;
        position: absolute !important;
        inset: 0 !important;
        background: linear-gradient(120deg, transparent 0%, rgba(255, 247, 181, .58) 45%, transparent 78%) !important;
        transform: translateX(-120%) !important;
        transition: transform .52s ease !important;
        pointer-events: none !important;
    }

    #statusActionModal .dialog-btn svg,
    #rescheduleModal .dialog-btn svg {
        position: relative !important;
        z-index: 1 !important;
        width: 16px !important;
        height: 16px !important;
        flex: 0 0 16px !important;
        color: currentColor !important;
        stroke: currentColor !important;
    }

    #statusActionModal .dialog-btn span,
    #rescheduleModal .dialog-btn span {
        position: relative !important;
        z-index: 1 !important;
    }

    #statusActionModal .dialog-btn-approve:hover,
    #statusActionModal .dialog-btn-approve:focus-visible,
    #statusActionModal .dialog-btn-reject:hover,
    #statusActionModal .dialog-btn-reject:focus-visible,
    #statusActionModal .dialog-btn-warning:hover,
    #statusActionModal .dialog-btn-warning:focus-visible,
    #rescheduleModal .dialog-btn-approve:hover,
    #rescheduleModal .dialog-btn-approve:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-1px) !important;
    }

    #statusActionModal .dialog-btn-approve:hover::before,
    #statusActionModal .dialog-btn-approve:focus-visible::before,
    #statusActionModal .dialog-btn-reject:hover::before,
    #statusActionModal .dialog-btn-reject:focus-visible::before,
    #statusActionModal .dialog-btn-warning:hover::before,
    #statusActionModal .dialog-btn-warning:focus-visible::before,
    #rescheduleModal .dialog-btn-approve:hover::before,
    #rescheduleModal .dialog-btn-approve:focus-visible::before {
        transform: translateX(120%) !important;
    }

    #statusActionModal .dialog-btn-secondary:hover,
    #statusActionModal .dialog-btn-secondary:focus-visible,
    #rescheduleModal .dialog-btn-secondary:hover,
    #rescheduleModal .dialog-btn-secondary:focus-visible {
        border-color: #facc15 !important;
        background: #fffbea !important;
        color: #70131B !important;
        transform: translateY(-1px) !important;
    }

    html[data-theme="dark"] .appointments-search-wrap,
    html[data-theme="dark"] .appointments-search-shell.is-open .appointments-search-wrap,
    html[data-theme="dark"] .appointments-filter-toggle,
    html[data-theme="dark"] .appointment-action-menu-toggle,
    html[data-theme="dark"] .appointment-action-menu-item,
    html[data-theme="dark"] .appointment-inline-pill.is-view,
    html[data-theme="dark"] #statusActionModal .dialog-btn,
    html[data-theme="dark"] #rescheduleModal .dialog-btn {
        box-shadow: 0 14px 28px rgba(0, 0, 0, .34), 0 3px 10px rgba(0, 0, 0, .22) !important;
    }

    html[data-theme="dark"] #statusActionModal .dialog-btn-secondary,
    html[data-theme="dark"] #rescheduleModal .dialog-btn-secondary {
        border-color: rgba(148, 163, 184, .28) !important;
        background: #111827 !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] #statusActionModal .dialog-btn-secondary:hover,
    html[data-theme="dark"] #statusActionModal .dialog-btn-secondary:focus-visible,
    html[data-theme="dark"] #rescheduleModal .dialog-btn-secondary:hover,
    html[data-theme="dark"] #rescheduleModal .dialog-btn-secondary:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }

    /* Keep the primary appointment controls on one identical shadow system. */
    .appointments-toolbar-actions .appointments-search-wrap,
    .appointments-toolbar-actions .appointments-filter-toggle,
    #apptTable .appointment-action-menu-toggle,
    #apptTable .appointment-inline-pill.is-view {
        box-shadow:
            0 15px 30px rgba(15, 23, 42, .22),
            0 6px 14px rgba(15, 23, 42, .14),
            0 0 0 1px rgba(15, 23, 42, .03) !important;
    }

    html:not([data-theme="dark"]) .appointments-toolbar-actions .appointments-filter-toggle,
    html:not([data-theme="dark"]) #apptTable .appointment-action-menu-toggle,
    html:not([data-theme="dark"]) #apptTable .appointment-inline-pill.is-view {
        position: relative !important;
        z-index: 2 !important;
        box-shadow:
            0 16px 30px rgba(15, 23, 42, .26),
            0 7px 15px rgba(15, 23, 42, .18),
            0 2px 4px rgba(15, 23, 42, .12) !important;
    }
    html:not([data-theme="dark"]) #apptTable .appointment-inline-pill.is-view {
        box-shadow:
            0 10px 18px rgba(15, 23, 42, .16),
            0 4px 9px rgba(15, 23, 42, .10),
            0 1px 2px rgba(15, 23, 42, .08) !important;
    }

    html[data-theme="dark"] .appointments-toolbar-actions .appointments-search-wrap,
    html[data-theme="dark"] .appointments-toolbar-actions .appointments-filter-toggle,
    html[data-theme="dark"] #apptTable .appointment-action-menu-toggle,
    html[data-theme="dark"] #apptTable .appointment-inline-pill.is-view {
        box-shadow:
            0 16px 30px rgba(0, 0, 0, .44),
            0 5px 14px rgba(0, 0, 0, .28) !important;
    }

    @media (max-width: 768px) {
        .appointments-filter-toggle {
            width: 100% !important;
            min-width: 100% !important;
            max-width: none !important;
        }
    }

    /* Appointment workflow summary and queue modals */
    button.appointments-modern-card {
        width: 100%;
        margin: 0;
        color: inherit;
        font: inherit;
        text-align: left;
        cursor: pointer;
    }
    .appointments-modern-card.is-workflow {
        grid-template-columns: 44px minmax(0, 1fr) 38px !important;
        border-color: #8f2230 !important;
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
        color: #ffffff;
        transition: transform .18s ease, border-color .18s ease, background .18s ease, color .18s ease, box-shadow .18s ease;
    }
    html:not([data-theme="dark"]) .appointments-modern-card.is-workflow,
    html[data-theme="dark"] .appointments-modern-card.is-workflow {
        border-color: #8f2230 !important;
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
        box-shadow: 0 16px 30px rgba(112, 19, 27, .24) !important;
    }
    .appointments-modern-card.is-workflow:hover,
    html:not([data-theme="dark"]) .appointments-modern-card.is-workflow:hover,
    html[data-theme="dark"] .appointments-modern-card.is-workflow:hover {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 18px 34px rgba(112, 19, 27, .22), 0 0 0 1px rgba(250, 204, 21, .28) !important;
    }
    .appointments-modern-card.is-workflow .appointments-modern-icon {
        background: rgba(255, 255, 255, .13) !important;
        color: #ffffff !important;
        transition: background .18s ease, color .18s ease;
    }
    .appointments-modern-card.is-workflow .appointments-modern-label,
    .appointments-modern-card.is-workflow .appointments-modern-copy strong,
    .appointments-modern-card.is-workflow .appointments-modern-copy span:last-child {
        color: #ffffff !important;
    }
    .appointments-modern-card.is-workflow:hover .appointments-modern-icon {
        background: rgba(112, 19, 27, .12) !important;
        color: #70131B !important;
    }
    .appointments-modern-card.is-workflow:hover .appointments-modern-label,
    .appointments-modern-card.is-workflow:hover .appointments-modern-copy strong,
    .appointments-modern-card.is-workflow:hover .appointments-modern-copy span:last-child {
        color: #70131B !important;
    }
    .appointments-modern-card.is-workflow .appointments-modern-arrow {
        width: 38px;
        height: 38px;
        border: 1px solid rgba(250, 204, 21, .72);
        border-radius: 10px;
        display: grid;
        place-items: center;
        color: #facc15;
        font-size: 19px;
        font-weight: 900;
        transition: background .18s ease, color .18s ease, transform .18s ease;
    }
    .appointments-modern-card.is-workflow:hover .appointments-modern-arrow {
        background: #70131B;
        border-color: #70131B;
        color: #ffffff;
        transform: translateX(2px);
    }
    html[data-theme="dark"] .appointments-modern-card:not(.is-workflow) {
        background: #111827 !important;
        border-color: rgba(250, 204, 21, .18) !important;
    }
    html[data-theme="dark"] .appointments-modern-card:not(.is-workflow) .appointments-modern-label,
    html[data-theme="dark"] .appointments-modern-card:not(.is-workflow) .appointments-modern-copy strong {
        color: #ffffff !important;
    }
    html[data-theme="dark"] .appointments-modern-card:not(.is-workflow) .appointments-modern-copy span:last-child {
        color: #cbd5e1 !important;
    }
    html[data-theme="dark"] .appointments-modern-summary .appointments-modern-card {
        box-shadow:
            0 18px 36px rgba(0, 0, 0, .42),
            0 7px 16px rgba(0, 0, 0, .30),
            0 0 0 1px rgba(250, 204, 21, .08) !important;
    }

    .appointment-queue-modal {
        position: fixed;
        inset: 0;
        z-index: 1300;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 20px;
        background: rgba(15, 23, 42, .68);
        backdrop-filter: blur(8px);
    }
    #infoModal { z-index: 1400 !important; }
    #statusActionModal,
    #rescheduleModal { z-index: 1500 !important; }
    .appointment-queue-shell {
        width: min(980px, 100%);
        max-height: min(86vh, 760px);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        border: 1px solid rgba(250, 204, 21, .26);
        border-radius: 18px;
        background: #ffffff;
        box-shadow: 0 28px 72px rgba(15, 23, 42, .32);
    }
    .appointment-queue-header {
        flex: 0 0 auto;
        min-height: 96px;
        padding: 18px 22px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
    }
    .appointment-queue-header-main {
        min-width: 0;
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .appointment-queue-badge {
        width: 48px;
        height: 48px;
        flex: 0 0 48px;
        display: grid;
        place-items: center;
        border: 1px solid rgba(255, 255, 255, .28);
        border-radius: 13px;
        background: rgba(255, 255, 255, .14);
        color: #ffffff;
        font-size: 12px;
        font-weight: 900;
    }
    .appointment-queue-header h3 {
        margin: 0;
        color: #ffffff;
        font-size: 20px;
        line-height: 1.2;
        font-weight: 900;
    }
    .appointment-queue-header p {
        margin: 5px 0 0;
        color: rgba(255, 255, 255, .92);
        font-size: 12px;
        line-height: 1.45;
    }
    .appointment-queue-header .modal-header-close {
        width: 40px !important;
        height: 40px !important;
        min-width: 40px !important;
        min-height: 40px !important;
        flex: 0 0 40px;
        border: 1px solid #8f2230 !important;
        border-radius: 999px !important;
        background: #70131B !important;
        color: #ffffff !important;
        box-shadow: 0 10px 22px rgba(15, 23, 42, .18) !important;
    }
    .appointment-queue-header .modal-header-close:hover,
    .appointment-queue-header .modal-header-close:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }
    .appointment-queue-body {
        min-height: 0;
        padding: 20px;
        display: grid;
        grid-template-rows: auto minmax(0, 1fr) auto;
        gap: 16px;
        background: #fffdfd;
    }
    .appointment-queue-search {
        height: 46px;
        padding: 0 14px;
        display: flex;
        align-items: center;
        gap: 10px;
        border: 1px solid #ead8dc;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 12px 24px rgba(112, 19, 27, .08);
    }
    .appointment-queue-search svg {
        width: 18px;
        height: 18px;
        color: #70131B;
    }
    .main .appointment-queue-search input[type="search"] {
        width: 100%;
        min-width: 0;
        height: auto !important;
        min-height: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        outline: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        appearance: none;
        -webkit-appearance: none;
        color: #111827;
        font-size: 13px;
    }
    .appointment-queue-list {
        min-height: 0;
        overflow-y: auto;
        padding-right: 4px;
        display: flex;
        flex-direction: column;
        gap: 12px;
        scrollbar-width: thin;
        scrollbar-color: rgba(112, 19, 27, .42) transparent;
    }
    .appointment-queue-record {
        min-height: 98px;
        padding: 16px;
        display: grid;
        grid-template-columns: minmax(190px, 1.5fr) minmax(180px, 1fr) 150px 126px;
        align-items: center;
        gap: 12px;
        border: 1px solid #efd8dd;
        border-radius: 14px;
        background: linear-gradient(135deg, #ffffff, #fff8f8);
        box-shadow: 0 8px 20px rgba(15, 23, 42, .04);
        position: relative;
        z-index: 0;
        transform: translateY(0);
        transition: transform .22s ease, border-color .22s ease, box-shadow .22s ease;
    }
    .appointment-queue-record:hover,
    .appointment-queue-record:focus-within {
        z-index: 1;
        transform: translateY(-3px);
        border-color: rgba(250, 204, 21, .58);
        box-shadow: 0 18px 34px rgba(112, 19, 27, .14);
    }
    .appointment-queue-identity,
    .appointment-queue-reference,
    .appointment-queue-condition {
        min-width: 0;
    }
    .appointment-queue-identity strong,
    .appointment-queue-reference strong,
    .appointment-queue-condition strong {
        display: block;
        color: #111827;
        font-size: 13px;
        font-weight: 900;
        overflow-wrap: anywhere;
    }
    .appointment-queue-identity span,
    .appointment-queue-identity small,
    .appointment-queue-reference span,
    .appointment-queue-condition span {
        display: block;
        margin-top: 4px;
        color: #64748b;
        font-size: 10px;
        font-weight: 800;
    }
    .appointment-queue-reference,
    .appointment-queue-condition {
        min-height: 62px;
        padding: 10px 12px;
        border: 1px solid #e7e5e4;
        border-radius: 11px;
        background: rgba(255, 255, 255, .86);
    }
    .appointment-queue-reference span,
    .appointment-queue-condition span {
        margin: 0 0 5px;
        text-transform: uppercase;
    }
    .appointment-queue-condition.has-condition {
        border-color: #fecaca;
        background: #fff1f2;
    }
    .appointment-queue-condition.has-condition strong { color: #b91c1c; }
    .appointment-queue-condition.no-condition {
        border-color: #bfdbfe;
        background: #eff6ff;
    }
    .appointment-queue-condition.no-condition strong { color: #1d4ed8; }
    .appointment-queue-view {
        width: 126px;
        height: 44px;
        border: 1px solid #7f1d2d;
        border-radius: 11px;
        background: #7f1d2d;
        color: #ffffff;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        box-shadow: 0 12px 24px rgba(112, 19, 27, .16);
        position: relative;
        isolation: isolate;
        overflow: hidden;
        transition: transform .18s ease, border-color .18s ease, background .18s ease, color .18s ease;
    }
    .appointment-queue-view::before {
        content: "";
        position: absolute;
        inset: 0;
        z-index: 0;
        background: linear-gradient(115deg, transparent 5%, rgba(255, 255, 255, .08) 36%, rgba(255, 255, 255, .72) 50%, rgba(255, 255, 255, .08) 64%, transparent 95%);
        transform: translateX(-130%);
        transition: transform .52s ease;
    }
    .appointment-queue-view > span {
        position: relative;
        z-index: 1;
    }
    .appointment-queue-view:hover,
    .appointment-queue-view:focus-visible {
        background: #facc15;
        border-color: #facc15;
        color: #70131B;
        transform: translateY(-1px);
    }
    .appointment-queue-view:hover::before,
    .appointment-queue-view:focus-visible::before {
        transform: translateX(130%);
    }
    .appointment-queue-empty {
        padding: 24px;
        border: 1px dashed #e7c8ce;
        border-radius: 12px;
        color: #64748b;
        text-align: center;
        font-size: 13px;
    }
    .appointment-queue-search-empty { display: none; }
    .appointment-queue-pagination {
        min-height: 64px;
        padding: 10px 14px;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        align-items: center;
        gap: 12px;
        border: 1px solid rgba(250, 204, 21, .30);
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 10px 24px rgba(112, 19, 27, .08);
    }
    .appointment-queue-pagination > span {
        color: #64748b;
        font-size: 12px;
        font-weight: 800;
    }
    .appointment-queue-page-actions {
        display: flex;
        gap: 8px;
    }
    .appointment-queue-page-actions button,
    .appointment-queue-page-size-trigger {
        height: 38px;
        border: 1px solid #ead8dc;
        border-radius: 9px;
        background: #ffffff;
        color: #70131B;
        font-size: 12px;
        font-weight: 900;
    }
    .appointment-queue-page-actions button {
        width: 38px;
        cursor: pointer;
    }
    .appointment-queue-page-actions button.is-current {
        border-color: #7f1d2d;
        background: #7f1d2d;
        color: #ffffff;
    }
    .appointment-queue-page-actions button:disabled {
        opacity: .42;
        cursor: not-allowed;
    }
    .appointment-queue-pagination select {
        position: absolute;
        inline-size: 1px;
        block-size: 1px;
        opacity: 0;
        pointer-events: none;
    }
    .appointment-queue-page-size {
        position: relative;
        justify-self: end;
        min-width: 112px;
    }
    .appointment-queue-page-size-trigger {
        position: relative;
        width: 100%;
        min-width: 112px;
        display: inline-flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        overflow: hidden;
        padding: 0 28px 0 12px;
        cursor: pointer;
        text-align: left;
        box-shadow: none;
        transition: background .18s ease, border-color .18s ease, color .18s ease, box-shadow .18s ease;
    }
    .appointment-queue-page-size-trigger::after {
        content: "";
        position: absolute;
        right: 12px;
        top: 50%;
        width: 7px;
        height: 7px;
        border-right: 1.8px solid currentColor;
        border-bottom: 1.8px solid currentColor;
        transform: translateY(-65%) rotate(45deg);
        transition: transform .18s ease;
        pointer-events: none;
    }
    .appointment-queue-page-size.is-open .appointment-queue-page-size-trigger::after {
        transform: translateY(-35%) rotate(225deg);
    }
    .appointment-queue-page-size-menu {
        position: absolute;
        right: 0;
        bottom: calc(100% + 8px);
        z-index: 30;
        display: none;
        width: 150px;
        padding: 8px;
        border: 1px solid #ead3d7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 22px 48px rgba(15, 23, 42, .18);
    }
    .appointment-queue-page-size.is-open .appointment-queue-page-size-menu {
        display: grid;
        gap: 8px;
    }
    .appointment-queue-page-size-option {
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
        cursor: pointer;
        box-shadow: none;
    }
    .appointment-queue-page-size-option::after {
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
    .appointment-queue-page-size-option > span {
        position: relative;
        z-index: 1;
        color: inherit;
    }
    .appointment-queue-page-size-option:hover,
    .appointment-queue-page-size-option:focus-visible,
    .appointment-queue-page-size-option.is-selected:hover,
    .appointment-queue-page-size-option.is-selected:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        outline: none;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24);
    }
    .appointment-queue-page-size-option:hover::after,
    .appointment-queue-page-size-option:focus-visible::after {
        left: 125%;
    }
    .appointment-queue-page-size-option.is-selected {
        border-color: #70131B;
        background: #70131B;
        color: #ffffff;
    }

    #infoModal .appointment-detail-actions {
        flex: 0 0 auto;
        padding: 14px 20px;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        border-top: 1px solid #ead8dc;
        background: #ffffff;
    }
    #infoModal .appointment-detail-actions[hidden] { display: none !important; }
    #infoModal .appointment-detail-actions .dialog-btn[hidden] { display: none !important; }
    #infoModal .appointment-detail-actions .dialog-btn {
        position: relative;
        overflow: hidden;
        min-width: 118px;
        height: 42px;
        padding: 0 15px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border-radius: 11px;
        font-size: 12px;
        font-weight: 900;
        text-decoration: none;
        cursor: pointer;
        box-shadow: 0 10px 22px rgba(15, 23, 42, .10);
    }
    #infoModal .appointment-detail-actions .dialog-btn::before,
    .appointment-action-dialog-body .dialog-btn::before {
        content: "";
        position: absolute;
        inset: 0;
        z-index: 0;
        pointer-events: none;
        background: linear-gradient(120deg, transparent 0%, rgba(255, 247, 181, .62) 46%, transparent 78%);
        transform: translateX(-125%);
        transition: transform .52s ease;
    }
    #infoModal .appointment-detail-actions .dialog-btn > *,
    .appointment-action-dialog-body .dialog-btn > * {
        position: relative;
        z-index: 1;
    }
    #infoModal .appointment-detail-actions .dialog-btn svg {
        width: 16px;
        height: 16px;
    }
    #infoModal .appointment-detail-actions .dialog-btn-secondary {
        border: 1px solid #d8dee8;
        background: #ffffff;
        color: #70131B;
    }
    #infoModal .appointment-detail-actions .dialog-btn-approve,
    #infoModal .appointment-detail-actions .dialog-btn-reject,
    #infoModal .appointment-detail-actions .dialog-btn-warning {
        border: 1px solid #7f1d2d;
        background: #7f1d2d;
        color: #ffffff;
    }
    #infoModal .appointment-detail-actions .dialog-btn:hover,
    #infoModal .appointment-detail-actions .dialog-btn:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        transform: translateY(-1px);
    }
    #infoModal .appointment-detail-actions .dialog-btn:hover::before,
    #infoModal .appointment-detail-actions .dialog-btn:focus-visible::before,
    .appointment-action-dialog-body .dialog-btn:hover::before,
    .appointment-action-dialog-body .dialog-btn:focus-visible::before {
        transform: translateX(125%) !important;
    }
    #infoModal .appointment-detail-consult.is-disabled {
        opacity: .55;
        cursor: not-allowed;
        transform: none !important;
    }

    #statusActionModal .appointment-action-dialog,
    #rescheduleModal .appointment-action-dialog {
        width: min(560px, 100%) !important;
        max-height: calc(100vh - 44px) !important;
    }
    .appointment-action-dialog-body {
        min-height: 0;
        overflow-y: auto;
        padding: 20px;
        background: #fffdfd;
    }
    .appointment-action-summary {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
        margin-bottom: 14px;
    }
    .appointment-action-summary > div,
    .appointment-reschedule-summary {
        padding: 12px;
        border: 1px solid #ead8dc;
        border-radius: 11px;
        background: #ffffff;
    }
    .appointment-action-summary span,
    .appointment-reschedule-summary > span {
        display: block;
        color: #64748b;
        font-size: 10px;
        font-weight: 900;
        text-transform: uppercase;
    }
    .appointment-action-summary strong,
    .appointment-reschedule-summary strong {
        display: block;
        margin-top: 5px;
        color: #111827;
        font-size: 12px;
        font-weight: 900;
        overflow-wrap: anywhere;
    }
    .appointment-action-confirmation {
        padding: 16px;
        display: flex;
        align-items: flex-start;
        gap: 12px;
        border: 1px solid #bbf7d0;
        border-radius: 12px;
        background: #f0fdf4;
    }
    .appointment-action-confirmation[hidden],
    .appointment-action-field[hidden] { display: none !important; }
    .appointment-action-confirmation-icon {
        width: 36px;
        height: 36px;
        flex: 0 0 36px;
        display: grid;
        place-items: center;
        border-radius: 999px;
        background: #dcfce7;
        color: #15803d;
    }
    .appointment-action-confirmation-icon svg { width: 19px; height: 19px; }
    .appointment-action-confirmation strong { color: #166534; font-size: 13px; }
    .appointment-action-confirmation p {
        margin: 4px 0 0;
        color: #3f6212;
        font-size: 12px;
        line-height: 1.5;
    }
    .appointment-action-field {
        min-width: 0;
    }
    .appointment-action-field label {
        display: block;
        margin-bottom: 7px;
        color: #111827;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
    }
    .appointment-action-field input,
    .appointment-action-field select,
    .appointment-action-field textarea {
        width: 100%;
        border: 1px solid #d8dee8;
        border-radius: 10px;
        background: #ffffff;
        color: #111827;
        font-size: 13px;
        outline: none;
    }
    .appointment-action-field input {
        height: 44px;
        padding: 0 12px;
    }
    .appointment-action-field select {
        height: 44px;
        padding: 0 12px;
    }
    .appointment-action-field textarea {
        min-height: 112px;
        padding: 12px;
        resize: vertical;
    }
    .appointment-action-field input:focus,
    .appointment-action-field select:focus,
    .appointment-action-field textarea:focus {
        border-color: #8f2230;
        box-shadow: 0 0 0 3px rgba(143, 34, 48, .10);
    }
    .appointment-action-field small {
        display: block;
        margin-top: 6px;
        color: #b91c1c;
        font-size: 11px;
        font-weight: 800;
    }
    .appointment-reschedule-summary {
        margin-bottom: 16px;
        background: #fff8f8;
    }
    .appointment-reschedule-summary p {
        margin: 5px 0 0;
        color: #64748b;
        font-size: 12px;
    }
    .appointment-reschedule-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }
    .appointment-reschedule-grid .is-full { grid-column: 1 / -1; }
    #statusActionModal .appointment-action-dialog-body .dialog-actions,
    #rescheduleModal .appointment-action-dialog-body .dialog-actions {
        margin-top: 28px !important;
        padding-top: 18px !important;
        border-top: 1px solid #ead8dc;
    }
    .appointment-action-dialog-body .dialog-btn {
        position: relative !important;
        overflow: hidden !important;
    }

    html[data-theme="dark"] .appointment-queue-shell,
    html[data-theme="dark"] .appointment-queue-body,
    html[data-theme="dark"] .appointment-action-dialog-body,
    html[data-theme="dark"] #infoModal .appointment-detail-actions {
        background: #0f172a !important;
    }
    html[data-theme="dark"] .appointment-queue-record,
    html[data-theme="dark"] .appointment-queue-search,
    html[data-theme="dark"] .appointment-queue-pagination,
    html[data-theme="dark"] .appointment-action-summary > div,
    html[data-theme="dark"] .appointment-reschedule-summary {
        border-color: rgba(250, 204, 21, .18);
        background: #111827;
    }
    html[data-theme="dark"] .appointment-queue-search input,
    html[data-theme="dark"] .appointment-queue-identity strong,
    html[data-theme="dark"] .appointment-queue-reference strong,
    html[data-theme="dark"] .appointment-action-summary strong,
    html[data-theme="dark"] .appointment-reschedule-summary strong,
    html[data-theme="dark"] .appointment-action-field label,
    html[data-theme="dark"] .appointment-action-field input,
    html[data-theme="dark"] .appointment-action-field select,
    html[data-theme="dark"] .appointment-action-field textarea {
        color: #ffffff;
    }
    html[data-theme="dark"] .appointment-queue-identity span,
    html[data-theme="dark"] .appointment-queue-identity small,
    html[data-theme="dark"] .appointment-queue-reference span,
    html[data-theme="dark"] .appointment-action-summary span,
    html[data-theme="dark"] .appointment-reschedule-summary p,
    html[data-theme="dark"] .appointment-queue-pagination > span {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .appointment-queue-reference,
    html[data-theme="dark"] .appointment-action-field input,
    html[data-theme="dark"] .appointment-action-field select,
    html[data-theme="dark"] .appointment-action-field textarea,
    html[data-theme="dark"] .appointment-queue-page-actions button,
    html[data-theme="dark"] .appointment-queue-page-size-trigger,
    html[data-theme="dark"] .appointment-queue-page-size-menu,
    html[data-theme="dark"] .appointment-queue-page-size-option {
        border-color: rgba(250, 204, 21, .18);
        background: #0f172a;
        color: #ffffff;
    }
    html[data-theme="dark"] .appointment-queue-page-size-menu {
        box-shadow: 0 22px 48px rgba(0, 0, 0, .34);
    }
    html[data-theme="dark"] .appointment-queue-page-size-option:hover,
    html[data-theme="dark"] .appointment-queue-page-size-option:focus-visible,
    html[data-theme="dark"] .appointment-queue-page-size-option.is-selected:hover,
    html[data-theme="dark"] .appointment-queue-page-size-option.is-selected:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
    }
    html[data-theme="dark"] .appointment-queue-page-size-option.is-selected {
        border-color: #9f1d2d;
        background: #9f1d2d;
        color: #ffffff;
    }
    .appointment-queue-header,
    .appointment-queue-header h3,
    .appointment-queue-header p,
    .appointment-queue-header .appointment-queue-badge,
    .appointment-queue-header .modal-header-close,
    .appointment-queue-header .modal-header-close svg {
        color: #ffffff !important;
    }
    .appointment-queue-header .modal-header-close:hover,
    .appointment-queue-header .modal-header-close:focus-visible,
    .appointment-queue-header .modal-header-close:hover svg,
    .appointment-queue-header .modal-header-close:focus-visible svg {
        color: #70131B !important;
        stroke: #70131B !important;
    }
    #infoModal .modal-header,
    #statusActionModal .modal-header,
    #rescheduleModal .modal-header {
        box-sizing: border-box;
        border: 1px solid rgba(250, 204, 21, .30) !important;
    }
    html[data-theme="dark"] #infoModal .modal-header,
    html[data-theme="dark"] #statusActionModal .modal-header,
    html[data-theme="dark"] #rescheduleModal .modal-header {
        border-color: rgba(250, 204, 21, .34) !important;
    }
    html[data-theme="dark"] .appointment-queue-condition.has-condition {
        border-color: rgba(248, 113, 113, .30);
        background: rgba(127, 29, 29, .28);
    }
    html[data-theme="dark"] .appointment-queue-condition.has-condition strong { color: #fecaca; }
    html[data-theme="dark"] .appointment-queue-condition.no-condition {
        border-color: rgba(96, 165, 250, .30);
        background: rgba(30, 64, 175, .24);
    }
    html[data-theme="dark"] .appointment-queue-condition.no-condition strong { color: #bfdbfe; }
    html[data-theme="dark"] #infoModal .appointment-detail-actions .dialog-btn-secondary {
        border-color: rgba(148, 163, 184, .28);
        background: #111827;
        color: #ffffff;
    }
    html[data-theme="dark"] #infoModal .appointment-detail-actions .dialog-btn:hover,
    html[data-theme="dark"] #infoModal .appointment-detail-actions .dialog-btn:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
    }
    html[data-theme="dark"] .appointment-action-confirmation {
        border-color: rgba(34, 197, 94, .30);
        background: rgba(22, 101, 52, .18);
    }
    html[data-theme="dark"] .appointment-action-confirmation strong { color: #bbf7d0; }
    html[data-theme="dark"] .appointment-action-confirmation p { color: #dcfce7; }

    @media (max-width: 820px) {
        .appointments-modern-summary { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
        .appointment-queue-record {
            grid-template-columns: minmax(0, 1fr) minmax(150px, .8fr);
        }
        .appointment-queue-view { width: 100%; }
    }
    @media (max-width: 560px) {
        .appointments-modern-summary { grid-template-columns: 1fr !important; }
        .appointment-queue-modal { padding: 10px; }
        .appointment-queue-shell { max-height: calc(100dvh - 20px); border-radius: 14px; }
        .appointment-queue-header { min-height: 88px; padding: 14px; }
        .appointment-queue-body { padding: 12px; }
        .appointment-queue-record { grid-template-columns: 1fr; }
        .appointment-queue-pagination { grid-template-columns: 1fr; justify-items: center; }
        .appointment-queue-pagination > span,
        .appointment-queue-pagination select { justify-self: center; }
        #infoModal .appointment-detail-actions { flex-wrap: wrap; padding: 12px; }
        #infoModal .appointment-detail-actions .dialog-btn { flex: 1 1 calc(50% - 8px); }
        .appointment-action-summary,
        .appointment-reschedule-grid { grid-template-columns: 1fr; }
        .appointment-reschedule-grid .is-full { grid-column: 1; }
    }

    /* Inventory-style appointment filter popover */
    .appointments-summary-card {
        position: relative !important;
        display: block !important;
        overflow: visible !important;
    }
    .appointments-summary-head {
        position: relative !important;
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        gap: 16px !important;
        overflow: visible !important;
    }
    .appointments-toolbar-actions {
        position: relative !important;
        width: min(100%, 440px) !important;
        display: grid !important;
        grid-template-columns: minmax(0, 1fr) 106px !important;
        align-items: center !important;
        gap: 12px !important;
        margin-left: auto !important;
        overflow: visible !important;
    }
    .appointments-filter-shell {
        position: relative !important;
        display: inline-flex !important;
        align-items: center !important;
        overflow: visible !important;
    }
    .appointments-filter-toggle {
        position: relative !important;
        min-width: 106px !important;
        min-height: 48px !important;
        padding: 0 16px !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 8px !important;
        overflow: hidden !important;
        border: 1px solid #7f1d2d !important;
        border-radius: 12px !important;
        background: #7f1d2d !important;
        color: #ffffff !important;
        font: inherit !important;
        font-size: 12px !important;
        font-weight: 800 !important;
        cursor: pointer !important;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .18) !important;
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease !important;
        z-index: 1 !important;
    }
    .appointments-filter-toggle::after {
        content: "" !important;
        position: absolute !important;
        top: -40% !important;
        left: -130% !important;
        width: 120% !important;
        height: 180% !important;
        background: linear-gradient(115deg, rgba(250, 204, 21, 0) 0%, rgba(255, 247, 181, .58) 45%, rgba(250, 204, 21, 0) 100%) !important;
        transform: skewX(-20deg) !important;
        transition: left 1.5s ease !important;
        pointer-events: none !important;
        z-index: 0 !important;
    }
    .appointments-filter-toggle > * {
        position: relative !important;
        z-index: 1 !important;
        color: inherit !important;
    }
    .appointments-filter-toggle svg {
        width: 17px !important;
        height: 17px !important;
        color: #ffffff !important;
        stroke: #ffffff !important;
    }
    .appointments-filter-toggle:hover::after,
    .appointments-filter-toggle:focus-visible::after {
        left: 125% !important;
    }
    .appointments-filter-toggle:hover,
    .appointments-filter-toggle:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-1px) !important;
        outline: none !important;
        box-shadow: 0 12px 22px rgba(112, 19, 27, .16) !important;
    }
    .appointments-filter-shell.is-open .appointments-filter-toggle:not(:hover):not(:focus-visible) {
        background: #7f1d2d !important;
        border-color: #7f1d2d !important;
        color: #ffffff !important;
    }
    .appointments-filter-toggle:hover svg,
    .appointments-filter-toggle:focus-visible svg,
    .appointments-filter-toggle:hover .btn-text,
    .appointments-filter-toggle:focus-visible .btn-text {
        color: #70131B !important;
        stroke: #70131B !important;
    }
    .appointments-filter-panel {
        position: absolute !important;
        top: calc(100% + 10px) !important;
        right: 0 !important;
        width: min(340px, calc(100vw - 40px)) !important;
        display: none !important;
        padding: 14px !important;
        max-height: min(80vh, 700px);
        border: 1px solid #ead3d7 !important;
        border-radius: 12px !important;
        background: #ffffff !important;
        box-shadow: 0 22px 48px rgba(15, 23, 42, .18) !important;
        overflow-y: auto !important;
        z-index: 80 !important;
    }
    .appointments-filter-shell.is-open .appointments-filter-panel {
        display: block !important;
    }
    .appointments-filter-panel-title {
        margin: 0 0 10px !important;
        color: #70131B !important;
        font-size: 12px !important;
        font-weight: 900 !important;
        letter-spacing: .06em !important;
        text-transform: uppercase !important;
    }
    .appointments-status-display {
        display: none !important;
    }
    .appointments-status-wrap,
    .appointments-status-menu,
    .appointments-status-options {
        position: static !important;
        width: 100% !important;
        max-height: none !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        overflow: visible !important;
    }
    .appointments-status-menu {
        display: block !important;
    }
    .appointments-status-options {
        display: grid !important;
        grid-template-columns: 1fr !important;
        gap: 8px !important;
    }
    .appointments-status-option {
        position: relative !important;
        isolation: isolate;
        width: 100% !important;
        min-height: 38px !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: flex-start !important;
        overflow: hidden !important;
        padding: 0 12px !important;
        border: 1px solid #ead3d7 !important;
        border-radius: 8px !important;
        background: #ffffff !important;
        color: #70131B !important;
        font-size: 13px !important;
        font-weight: 900 !important;
        text-align: left !important;
        box-shadow: none !important;
        transform: none !important;
    }
    .appointments-status-option::after {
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
    .appointments-status-option > span {
        position: relative;
        z-index: 1;
        color: inherit !important;
    }
    .appointments-status-option:hover,
    .appointments-status-option:focus-visible,
    .appointments-status-option.is-selected:hover,
    .appointments-status-option.is-selected:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        outline: none !important;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24) !important;
    }
    .appointments-status-option:hover::after,
    .appointments-status-option:focus-visible::after {
        left: 125%;
    }
    .appointments-status-option.is-selected {
        border-color: #70131B !important;
        background: #70131B !important;
        color: #ffffff !important;
    }
    html[data-theme="dark"] .appointments-filter-panel {
        border-color: rgba(255, 255, 255, .16) !important;
        background: #182334 !important;
        box-shadow: 0 22px 48px rgba(0, 0, 0, .34) !important;
    }
    html[data-theme="dark"] .appointments-filter-panel-title {
        color: #ffffff !important;
    }
    html[data-theme="dark"] .appointments-status-option {
        border-color: rgba(255, 255, 255, .16) !important;
        background: #223044 !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] .appointments-status-option.is-selected {
        border-color: #9f1d2d !important;
        background: #9f1d2d !important;
        color: #ffffff !important;
    }
    html[data-theme="dark"] .appointments-status-option:hover,
    html[data-theme="dark"] .appointments-status-option:focus-visible,
    html[data-theme="dark"] .appointments-status-option.is-selected:hover,
    html[data-theme="dark"] .appointments-status-option.is-selected:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }
    .appointments-filter-field {
        display: block;
        margin: 10px 0;
        color: #70131b;
        font-size: 12px;
        font-weight: 900;
        text-transform: uppercase;
    }
    .appointments-filter-field input,
    .appointments-filter-field select {
        display: block;
        width: 100%;
        min-height: 42px;
        margin-top: 6px;
        padding: 0 12px;
        border: 1px solid #ead3d7;
        border-radius: 8px;
        background: #ffffff;
        color: #1f2937;
        font-size: 13px;
        font-weight: 700;
        text-transform: none;
        box-shadow: none;
    }
    .appointments-filter-field input:focus-visible,
    .appointments-filter-field select:focus-visible {
        outline: 2px solid #facc15;
        outline-offset: 1px;
    }
    .appointments-filter-actions { display: flex !important; }
    .appointments-filter-actions .appointments-filter-close {
        background: #70131b;
        border-color: #70131b;
        color: #ffffff;
    }
    .appointments-filter-actions .appointments-filter-close:hover,
    .appointments-filter-actions .appointments-filter-close:focus-visible {
        background: #facc15;
        border-color: #facc15;
        color: #70131b;
    }
    html[data-theme="dark"] .appointments-filter-field { color: #ffffff; }
    html[data-theme="dark"] .appointments-filter-field input,
    html[data-theme="dark"] .appointments-filter-field select {
        background: #223044;
        border-color: rgba(255, 255, 255, .16);
        color: #ffffff;
        box-shadow: none;
        color-scheme: dark;
    }
    html[data-theme="dark"] .appointments-filter-actions .appointments-filter-close {
        background: #9f1d2d;
        border-color: #9f1d2d;
    }
    html[data-theme="dark"] .appointments-filter-actions .appointments-filter-close:is(:hover, :focus-visible) {
        background: #facc15;
        border-color: #facc15;
        color: #70131b !important;
        -webkit-text-fill-color: #70131b !important;
    }
    @media (max-width: 768px) {
        .appointments-summary-head {
            align-items: stretch !important;
            flex-direction: column !important;
        }
        .appointments-toolbar-actions {
            width: 100% !important;
            grid-template-columns: 1fr !important;
            margin-left: 0 !important;
        }
        .appointments-filter-shell,
        .appointments-filter-toggle {
            width: 100% !important;
        }
        .appointments-filter-panel {
            width: 100% !important;
        }
    }

    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
</style>
@endpush

@push('late-styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .appointments-summary-card {
        min-width: 0 !important;
    }

    .appointments-table-scroll {
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow-x: auto !important;
        overflow-y: hidden;
        overscroll-behavior-inline: contain;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: thin;
        scrollbar-color: rgba(127, 29, 45, .38) transparent;
    }

    .appointments-table-scroll::-webkit-scrollbar {
        height: 8px;
    }

    .appointments-table-scroll::-webkit-scrollbar-track {
        background: transparent;
    }

    .appointments-table-scroll::-webkit-scrollbar-thumb {
        border-radius: 999px;
        background: rgba(127, 29, 45, .38);
    }

    .appointments-table-scroll #apptTable {
        display: table !important;
        width: 100% !important;
        min-width: 980px !important;
        max-width: none !important;
        margin-top: 15px;
    }

    .appointments-table-scroll #apptTable thead {
        display: table-header-group !important;
        width: auto !important;
    }

    .appointments-table-scroll #apptTable tbody {
        display: table-row-group !important;
        width: auto !important;
    }

    .appointments-table-scroll #apptTable tr {
        display: table-row !important;
        width: auto !important;
    }

    .appointments-table-scroll #apptTable th,
    .appointments-table-scroll #apptTable td {
        display: table-cell !important;
        white-space: normal;
    }

    .appointments-table-scroll #apptTable .appointment-inline-pill.is-view {
        width: 92px !important;
        min-width: 92px !important;
        max-width: 92px !important;
        min-height: 38px !important;
        height: 38px !important;
        padding: 8px 16px !important;
        border-radius: 8px !important;
        gap: 6px !important;
        box-sizing: border-box;
    }

    .appointments-table-scroll #apptTable .appointment-inline-pill.is-view svg {
        width: 14px !important;
        height: 14px !important;
    }

    .appointments-summary-head,
    .appointments-toolbar-actions {
        position: static !important;
        inset: auto !important;
    }

    .appointments-table-scroll #apptTable thead th {
        position: sticky;
        top: 0;
        z-index: 12;
        background: #fbf2f3 !important;
        box-shadow: 0 1px 0 rgba(112, 19, 27, .16);
    }

    html[data-theme="dark"] .appointments-table-scroll #apptTable thead th {
        background: #2b1720 !important;
        box-shadow: 0 1px 0 rgba(250, 204, 21, .20);
    }

    html[data-theme="dark"] .appointments-table-scroll {
        scrollbar-color: rgba(250, 204, 21, .42) transparent;
    }

    html[data-theme="dark"] .appointments-table-scroll::-webkit-scrollbar-thumb {
        background: rgba(250, 204, 21, .42);
    }

    .appointments-table-pagination {
        width: 100%;
        max-width: 100%;
        min-width: 0;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        align-items: center;
        gap: 10px;
        position: static;
        margin-top: 10px;
        padding: 8px 10px;
        box-sizing: border-box;
        border: 1px solid rgba(250, 204, 21, .28);
        border-radius: 10px;
        background: #ffffff;
        box-shadow: 0 12px 24px rgba(112, 19, 27, .10), 0 3px 10px rgba(15, 23, 42, .05);
    }

    .appointments-table-pagination[hidden] {
        display: none !important;
    }

    .appointments-pagination-summary {
        justify-self: start;
        min-width: 0;
        color: #334155;
        font-size: 11px;
        font-weight: 900;
    }

    .appointments-pagination-actions {
        justify-self: center;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        flex-wrap: wrap;
    }

    .appointments-pagination-pages {
        display: contents;
    }

    .appointments-pagination-btn {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        min-width: 34px;
        width: 34px;
        min-height: 34px;
        height: 34px;
        padding: 0 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #ead8dc;
        border-radius: 7px;
        background: #ffffff;
        color: #70131B;
        font: inherit;
        font-size: 11px;
        font-weight: 900;
        cursor: pointer;
        box-shadow: 0 8px 18px rgba(15, 23, 42, .05);
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
    }

    .appointments-pagination-btn::before,
    .appointments-page-size-trigger::before,
    .appointments-page-size-option::before {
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

    .appointments-pagination-btn:hover:not(:disabled)::before,
    .appointments-pagination-btn:focus-visible:not(:disabled)::before,
    .appointments-page-size-trigger:hover::before,
    .appointments-page-size-trigger:focus-visible::before,
    .appointments-page-size-option:hover::before,
    .appointments-page-size-option:focus-visible::before {
        left: 135%;
    }

    .appointments-pagination-btn:hover:not(:disabled),
    .appointments-pagination-btn:focus-visible:not(:disabled) {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        transform: translateY(-1px);
        outline: none;
        box-shadow: 0 10px 20px rgba(250, 204, 21, .22);
    }

    .appointments-pagination-btn.is-active {
        border-color: #8f0015;
        background: #8f0015;
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
        cursor: default;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .20);
    }

    .appointments-pagination-btn:disabled:not(.is-active) {
        opacity: .45;
        cursor: not-allowed;
        box-shadow: none;
    }

    .appointments-page-size {
        position: relative;
        justify-self: end;
        width: 132px;
        min-width: 0;
    }

    .appointments-page-size-trigger {
        position: relative;
        isolation: isolate;
        width: 100%;
        min-height: 36px;
        height: 36px;
        padding: 0 34px 0 13px;
        display: inline-flex;
        align-items: center;
        justify-content: flex-start;
        overflow: hidden;
        border: 1px solid #ead3d7;
        border-radius: 10px;
        background: #ffffff;
        color: #70131B;
        font: inherit;
        font-size: 11px;
        font-weight: 900;
        cursor: pointer;
        text-align: left;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .10);
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
    }

    .appointments-page-size-trigger > span {
        position: relative;
        z-index: 1;
        color: inherit;
    }

    .appointments-page-size-trigger::after {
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

    .appointments-page-size.is-open .appointments-page-size-trigger::after {
        transform: translateY(-35%) rotate(225deg);
    }

    .appointments-page-size-trigger:hover,
    .appointments-page-size-trigger:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        transform: translateY(-1px);
        outline: none;
        box-shadow: 0 12px 22px rgba(250, 204, 21, .20);
    }

    .appointments-page-size-menu {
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

    .appointments-page-size.is-open .appointments-page-size-menu {
        display: grid;
    }

    .appointments-page-size-option {
        position: relative;
        isolation: isolate;
        overflow: hidden;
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
        transition: background .18s ease, border-color .18s ease, color .18s ease, box-shadow .18s ease;
    }

    .appointments-page-size-option.is-selected {
        border-color: #8f0015;
        background: #8f0015;
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }

    .appointments-page-size-option:hover,
    .appointments-page-size-option:focus-visible,
    .appointments-page-size-option.is-selected:hover,
    .appointments-page-size-option.is-selected:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        outline: none;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24);
    }

    html[data-theme="dark"] .appointments-table-pagination,
    html[data-theme="dark"] .appointments-page-size-menu {
        border-color: rgba(250, 204, 21, .18);
        background: #111827;
        box-shadow: 0 16px 32px rgba(0, 0, 0, .30);
    }

    html[data-theme="dark"] .appointments-pagination-summary {
        color: #f8fafc;
    }

    html[data-theme="dark"] .appointments-pagination-btn,
    html[data-theme="dark"] .appointments-page-size-trigger,
    html[data-theme="dark"] .appointments-page-size-option {
        border-color: rgba(255, 255, 255, .16);
        background: #182334;
        color: #f8fafc;
    }

    html[data-theme="dark"] .appointments-pagination-btn.is-active,
    html[data-theme="dark"] .appointments-page-size-option.is-selected {
        border-color: #9f1d2d;
        background: #9f1d2d;
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }

    html[data-theme="dark"] .appointments-pagination-btn:hover:not(:disabled),
    html[data-theme="dark"] .appointments-pagination-btn:focus-visible:not(:disabled),
    html[data-theme="dark"] .appointments-page-size-trigger:hover,
    html[data-theme="dark"] .appointments-page-size-trigger:focus-visible,
    html[data-theme="dark"] .appointments-page-size-option:hover,
    html[data-theme="dark"] .appointments-page-size-option:focus-visible,
    html[data-theme="dark"] .appointments-page-size-option.is-selected:hover,
    html[data-theme="dark"] .appointments-page-size-option.is-selected:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
    }

    /* Keep both appointments per-page pickers fully dark after global button styles. */
    html[data-theme="dark"] body .main .appointments-page-size-menu,
    html[data-theme="dark"] body .main .appointment-queue-page-size-menu {
        border-color: rgba(250, 204, 21, .22) !important;
        background: #111827 !important;
        box-shadow: 0 22px 48px rgba(0, 0, 0, .42) !important;
    }

    html[data-theme="dark"] body .main button.appointments-page-size-trigger,
    html[data-theme="dark"] body .main button.appointments-page-size-option,
    html[data-theme="dark"] body .main button.appointment-queue-page-size-trigger,
    html[data-theme="dark"] body .main button.appointment-queue-page-size-option {
        border-color: rgba(148, 163, 184, .28) !important;
        background: #182334 !important;
        color: #f8fafc !important;
        -webkit-text-fill-color: #f8fafc !important;
    }

    html[data-theme="dark"] body .main button.appointments-page-size-trigger > span,
    html[data-theme="dark"] body .main button.appointments-page-size-option > span,
    html[data-theme="dark"] body .main button.appointment-queue-page-size-trigger > span,
    html[data-theme="dark"] body .main button.appointment-queue-page-size-option > span {
        color: inherit !important;
        -webkit-text-fill-color: inherit !important;
    }

    html[data-theme="dark"] body .main button.appointments-page-size-option.is-selected,
    html[data-theme="dark"] body .main button.appointment-queue-page-size-option.is-selected {
        border-color: #be3445 !important;
        background: #9f1d2d !important;
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }

    html[data-theme="dark"] body .main button.appointments-page-size-trigger:hover,
    html[data-theme="dark"] body .main button.appointments-page-size-trigger:focus-visible,
    html[data-theme="dark"] body .main button.appointments-page-size-option:hover,
    html[data-theme="dark"] body .main button.appointments-page-size-option:focus-visible,
    html[data-theme="dark"] body .main button.appointment-queue-page-size-trigger:hover,
    html[data-theme="dark"] body .main button.appointment-queue-page-size-trigger:focus-visible,
    html[data-theme="dark"] body .main button.appointment-queue-page-size-option:hover,
    html[data-theme="dark"] body .main button.appointment-queue-page-size-option:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
    }

    @media (max-width: 768px) {
        .appointments-summary-card {
            padding-inline: 12px !important;
            overflow: visible !important;
        }

        .appointments-summary-head {
            padding-inline: 8px !important;
        }

        .appointments-table-scroll {
            touch-action: pan-x pan-y;
        }

        .appointments-table-pagination {
            grid-template-columns: minmax(0, 1fr) auto;
            padding: 8px;
        }

        .appointments-pagination-summary {
            grid-column: 1 / -1;
            justify-self: center;
            text-align: center;
        }

        .appointments-pagination-actions {
            justify-self: start;
        }

        .appointments-page-size {
            justify-self: end;
            width: 132px;
        }
    }

    html[data-theme="dark"] .appointments-page-title > svg,
    html[data-theme="dark"] .appointments-modern-card.is-total .appointments-modern-icon,
    html[data-theme="dark"] .appointments-modern-card.is-condition .appointments-modern-icon {
        background: #182334 !important;
        border: 1px solid rgba(250, 204, 21, .34) !important;
        color: #facc15 !important;
    }

    html[data-theme="dark"] .appointments-page-title > svg,
    html[data-theme="dark"] .appointments-modern-card.is-total .appointments-modern-icon svg,
    html[data-theme="dark"] .appointments-modern-card.is-condition .appointments-modern-icon svg,
    html[data-theme="dark"] .appointments-page-title > svg * ,
    html[data-theme="dark"] .appointments-modern-card.is-total .appointments-modern-icon svg *,
    html[data-theme="dark"] .appointments-modern-card.is-condition .appointments-modern-icon svg * {
        color: #facc15 !important;
        stroke: #facc15 !important;
    }

    .appointment-reason-dropdown {
        position: relative;
        width: 100%;
    }
    .appointment-reason-dropdown-toggle {
        position: relative;
        width: 100%;
        min-height: 44px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        overflow: hidden;
        padding: 0 12px;
        border: 1px solid #ead3d7;
        border-radius: 10px;
        background: #ffffff;
        color: #70131B;
        font: inherit;
        font-size: 13px;
        font-weight: 700;
        text-align: left;
        cursor: pointer;
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
    }
    .appointment-reason-dropdown-toggle::after {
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
    .appointment-reason-dropdown-toggle > * {
        position: relative;
        z-index: 1;
        color: inherit !important;
    }
    .appointment-reason-dropdown-toggle svg {
        width: 17px;
        height: 17px;
        flex: 0 0 auto;
    }
    .appointment-reason-dropdown-toggle:hover,
    .appointment-reason-dropdown-toggle:focus-visible,
    .appointment-reason-dropdown.is-open .appointment-reason-dropdown-toggle {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        outline: none;
        transform: translateY(-1px);
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24);
    }
    .appointment-reason-dropdown-toggle:hover::after,
    .appointment-reason-dropdown-toggle:focus-visible::after,
    .appointment-reason-dropdown.is-open .appointment-reason-dropdown-toggle::after {
        left: 125%;
    }
    .appointment-reason-dropdown-menu {
        position: absolute;
        top: calc(100% + 8px);
        right: 0;
        left: 0;
        z-index: 120;
        display: grid;
        gap: 8px;
        max-height: 220px;
        overflow-y: auto;
        padding: 10px;
        border: 1px solid #ead3d7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 22px 38px rgba(15, 23, 42, .20);
    }
    .appointment-reason-dropdown-menu[hidden] { display: none !important; }
    .appointment-reason-dropdown-menu .appointments-status-option {
        min-height: 38px !important;
        border-radius: 8px !important;
    }
    html[data-theme="dark"] .appointment-reason-dropdown-toggle {
        border-color: rgba(250, 204, 21, .24);
        background: #0f172a;
        color: #f8fafc;
    }
    html[data-theme="dark"] .appointment-reason-dropdown-menu {
        border-color: rgba(250, 204, 21, .22);
        background: #182334;
        box-shadow: 0 22px 38px rgba(0, 0, 0, .38);
    }
    html[data-theme="dark"] .appointment-reason-dropdown-menu .appointments-status-option {
        border-color: rgba(255, 255, 255, .16) !important;
        background: #223044 !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] .appointment-reason-dropdown-menu .appointments-status-option.is-selected {
        border-color: #9f1d2d !important;
        background: #9f1d2d !important;
        color: #ffffff !important;
    }
    .appointment-reason-dropdown-menu .appointments-status-option:hover,
    .appointment-reason-dropdown-menu .appointments-status-option:focus-visible,
    .appointment-reason-dropdown-menu .appointments-status-option.is-selected:hover,
    .appointment-reason-dropdown-menu .appointments-status-option.is-selected:focus-visible,
    html[data-theme="dark"] .appointment-reason-dropdown-menu .appointments-status-option:hover,
    html[data-theme="dark"] .appointment-reason-dropdown-menu .appointments-status-option:focus-visible,
    html[data-theme="dark"] .appointment-reason-dropdown-menu .appointments-status-option.is-selected:hover,
    html[data-theme="dark"] .appointment-reason-dropdown-menu .appointments-status-option.is-selected:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
    }

    #infoModal #mRejectAction.btn-cancel:hover,
    #infoModal #mRejectAction.btn-cancel:focus-visible,
    #statusActionModal #statusActionConfirm.dialog-btn-reject:hover,
    #statusActionModal #statusActionConfirm.dialog-btn-reject:focus-visible,
    .appointment-action-menu-item.is-reject:hover,
    .appointment-action-menu-item.is-reject:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
        transform: translateY(-1px) !important;
        box-shadow: 0 12px 22px rgba(250, 204, 21, .24) !important;
    }
    #infoModal #mRejectAction.btn-cancel:hover > span,
    #infoModal #mRejectAction.btn-cancel:focus-visible > span,
    #statusActionModal #statusActionConfirm.dialog-btn-reject:hover > span,
    #statusActionModal #statusActionConfirm.dialog-btn-reject:focus-visible > span {
        color: #70131B !important;
        -webkit-text-fill-color: #70131B !important;
    }
    .appointment-action-menu-item.is-reject:hover svg,
    .appointment-action-menu-item.is-reject:focus-visible svg,
    .appointment-action-menu-item.is-reject:hover svg *,
    .appointment-action-menu-item.is-reject:focus-visible svg * {
        color: #70131B !important;
        stroke: #70131B !important;
    }
    #infoModal #mRejectAction.btn-cancel:hover svg,
    #infoModal #mRejectAction.btn-cancel:focus-visible svg,
    #statusActionModal #statusActionConfirm.dialog-btn-reject:hover svg,
    #statusActionModal #statusActionConfirm.dialog-btn-reject:focus-visible svg {
        color: #70131B !important;
        stroke: #70131B !important;
    }
    #infoModal #mRejectAction.btn-cancel:hover::before,
    #infoModal #mRejectAction.btn-cancel:focus-visible::before,
    #statusActionModal #statusActionConfirm.dialog-btn-reject:hover::before,
    #statusActionModal #statusActionConfirm.dialog-btn-reject:focus-visible::before {
        transform: translateX(125%) !important;
    }

    #apptTable .student-name {
        font-weight: 700;
    }

    #apptTable .appointment-id-number {
        font-size: 12px;
        color: #111827;
    }

    #apptTable .appointment-schedule-time {
        font-size: 12px;
        color: #94a3b8;
    }

    #apptTable .appointments-empty-cell {
        text-align: center;
        padding: 40px;
        color: #94a3b8;
    }
    .appointments-filter-panel .appointments-filter-field select.is-enhanced {
        position: absolute !important;
        width: 1px !important;
        height: 1px !important;
        opacity: 0 !important;
        pointer-events: none !important;
    }
    .appointments-filter-panel .appointments-status-wrap,
    .appointments-filter-panel .appointments-ui-select {
        position: relative !important;
    }
    .appointments-filter-panel .appointments-status-display,
    .appointments-filter-panel .appointments-ui-select-trigger {
        display: flex !important;
        align-items: center !important;
        width: 100% !important;
        min-height: 42px !important;
        padding: 0 36px 0 12px !important;
        border: 1px solid #ead3d7 !important;
        border-radius: 6px !important;
        background: #fff !important;
        color: #1f2937 !important;
        font-size: 13px !important;
        font-weight: 700 !important;
        text-align: left !important;
        box-shadow: none !important;
        transform: none !important;
        cursor: pointer;
    }
    .appointments-filter-panel .appointments-ui-select {
        margin-top: 6px;
    }
    .appointments-filter-panel .appointments-ui-select::after {
        content: '';
        position: absolute;
        top: 17px;
        right: 15px;
        width: 8px;
        height: 8px;
        border-right: 2px solid #70131b;
        border-bottom: 2px solid #70131b;
        transform: rotate(45deg);
        pointer-events: none;
    }
    .appointments-filter-panel .appointments-status-wrap::before { display: none !important; }
    .appointments-filter-panel .appointments-status-wrap::after {
        top: 17px !important;
        right: 15px !important;
        width: 8px !important;
        height: 8px !important;
        border-color: #70131b !important;
        transform: rotate(45deg) !important;
    }
    .appointments-filter-panel .appointments-status-wrap.is-open::after,
    .appointments-filter-panel .appointments-ui-select.is-open::after {
        transform: rotate(225deg) !important;
        top: 20px !important;
    }
    .appointments-filter-panel .appointments-status-menu,
    .appointments-filter-panel .appointments-ui-select-menu {
        display: none !important;
        width: 100% !important;
        max-height: 200px !important;
        margin: 4px 0 0 !important;
        padding: 6px !important;
        border: 1px solid #ead3d7 !important;
        border-radius: 6px !important;
        background: #fff !important;
        box-shadow: 0 10px 24px rgba(15, 23, 42, .13) !important;
        overflow-y: auto !important;
    }
    .appointments-filter-panel .appointments-status-wrap.is-open .appointments-status-menu,
    .appointments-filter-panel .appointments-ui-select.is-open .appointments-ui-select-menu {
        display: block !important;
    }
    .appointments-filter-panel .appointments-status-options { gap: 4px !important; }
    .appointments-filter-panel .appointments-ui-select-option + .appointments-ui-select-option {
        margin-top: 6px !important;
    }
    .appointments-filter-panel .appointments-filter-date[hidden] {
        display: none !important;
    }
    .appointments-filter-panel .appointments-status-option,
    .appointments-filter-panel .appointments-ui-select-option {
        width: 100% !important;
        min-height: 34px !important;
        padding: 6px 10px !important;
        border: 1px solid transparent !important;
        border-radius: 4px !important;
        background: transparent !important;
        color: #1f2937 !important;
        font-size: 13px !important;
        font-weight: 700 !important;
        text-align: left !important;
        box-shadow: none !important;
        cursor: pointer;
        background-image: linear-gradient(110deg, transparent 35%, rgba(255, 249, 196, .9) 49%, transparent 63%) !important;
        background-size: 250% 100% !important;
        background-repeat: no-repeat !important;
        background-position: 100% 0 !important;
        transition: background-position .65s ease, background-color .18s ease !important;
    }
    .appointments-filter-panel .appointments-status-option::after {
        display: none !important;
    }
    .appointments-filter-panel .appointments-status-option.is-selected,
    .appointments-filter-panel .appointments-ui-select-option.is-selected {
        background: #70131b !important;
        color: #fff !important;
    }
    .appointments-filter-panel .appointments-status-option:is(:hover, :focus-visible),
    .appointments-filter-panel .appointments-ui-select-option:is(:hover, :focus-visible) {
        background: #facc15 !important;
        color: #70131b !important;
        outline: none !important;
        background-image: linear-gradient(110deg, transparent 35%, rgba(255, 249, 196, .9) 49%, transparent 63%) !important;
        background-size: 250% 100% !important;
        background-position: 0 0 !important;
    }
    html[data-theme="dark"] .appointments-filter-panel .appointments-ui-select::after,
    html[data-theme="dark"] .appointments-filter-panel .appointments-status-wrap::after {
        border-color: #facc15 !important;
    }
    html[data-theme="dark"] .appointments-filter-panel .appointments-status-display,
    html[data-theme="dark"] .appointments-filter-panel .appointments-ui-select-trigger {
        background: #223044 !important;
        border-color: rgba(255,255,255,.24) !important;
        color: #fff !important;
    }
    html[data-theme="dark"] .appointments-filter-panel .appointments-status-menu,
    html[data-theme="dark"] .appointments-filter-panel .appointments-ui-select-menu {
        background: #182334 !important;
        border-color: rgba(255,255,255,.24) !important;
    }
    html[data-theme="dark"] .appointments-filter-panel .appointments-status-option,
    html[data-theme="dark"] .appointments-filter-panel .appointments-ui-select-option {
        color: #fff !important;
        -webkit-text-fill-color: #fff !important;
    }
    html[data-theme="dark"] .appointments-filter-panel .appointments-status-option.is-selected,
    html[data-theme="dark"] .appointments-filter-panel .appointments-ui-select-option.is-selected {
        background: #9f1d2d !important;
        color: #fff !important;
        -webkit-text-fill-color: #fff !important;
    }
    html[data-theme="dark"] .appointments-filter-panel .appointments-status-option:is(:hover, :focus-visible),
    html[data-theme="dark"] .appointments-filter-panel .appointments-ui-select-option:is(:hover, :focus-visible) {
        background: #facc15 !important;
        color: #70131b !important;
        -webkit-text-fill-color: #70131b !important;
        background-image: linear-gradient(110deg, transparent 35%, rgba(255, 249, 196, .9) 49%, transparent 63%) !important;
        background-size: 250% 100% !important;
        background-position: 0 0 !important;
    }
    .appointments-filter-panel .appointments-filter-actions .appointments-filter-close,
    html[data-theme="dark"] .appointments-filter-panel .appointments-filter-actions .appointments-filter-close {
        background: #70131b !important;
        border-color: #70131b !important;
        color: #fff !important;
        -webkit-text-fill-color: #fff !important;
    }
    .appointments-filter-panel .appointments-filter-actions .appointments-filter-close:is(:hover, :focus-visible),
    html[data-theme="dark"] .appointments-filter-panel .appointments-filter-actions .appointments-filter-close:is(:hover, :focus-visible) {
        background: #8b1e2a !important;
        border-color: #8b1e2a !important;
        color: #fff !important;
        -webkit-text-fill-color: #fff !important;
    }
</style>
@endpush

@section('content')
    @php
        $role = \App\Models\User::normalizeRole(optional(auth()->user())->user_role ?? '');
        $basePrefix = $role === \App\Models\User::ROLE_ADMIN ? '/assistant' : '/admin';
        $canApproveAppointments = optional(auth()->user())->canAccessPermission('appointments.approve') ?? false;
        $canRejectAppointments = optional(auth()->user())->canAccessPermission('appointments.reject') ?? false;
        $canRescheduleAppointments = optional(auth()->user())->canAccessPermission('appointments.reschedule') ?? false;
        $canOpenConsultation = optional(auth()->user())->canAccessPermission('walkin.view') ?? false;
        $highlightAppointmentId = trim((string) request()->query('highlight_appointment', ''));
        $appointmentCollection = $appointments instanceof \Illuminate\Contracts\Pagination\Paginator
            ? collect($appointments->items())
            : collect($appointments);
        $appointmentTotal = $summaryPage->total() + $appointmentCollection->count() - $summaryPage->count();
        $appointmentPeriodLabel = match ($period) {
            'today' => 'Today',
            'week' => 'This week',
            'month' => 'This month',
            'year' => 'This year',
            'custom' => \Carbon\Carbon::parse($dateFrom)->format('M j, Y') . ' - ' . \Carbon\Carbon::parse($dateTo)->format('M j, Y'),
            default => 'Within 90 days',
        };
        if ($searchFilter !== '' && !request()->filled('period') && !request()->filled('date_from') && !request()->filled('date_to')) {
            $appointmentPeriodLabel = 'Search results';
        }
        $appointmentHasMedicalCondition = function ($appointment): bool {
            $user = $appointment->user;
            $profile = $user?->healthProfileStaff ?: $user?->healthProfile;

            return $profile && method_exists($profile, 'hasMedicalCondition')
                ? $profile->hasMedicalCondition()
                : false;
        };
        $appointmentsWithMedicalConditions = $appointmentCollection
            ->filter($appointmentHasMedicalCondition);
        $consultationStatuses = ['approved', 'scheduled', 'rescheduled'];
        $summaryStatuses = ['completed', 'cancelled', 'rejected', 'missed', 'expired'];
        $forConsultationAppointments = $appointmentCollection
            ->filter(fn ($appointment) => in_array(strtolower(trim((string) $appointment->status)), $consultationStatuses, true))
            ->values();
        $forReviewAppointments = $appointmentCollection
            ->filter(fn ($appointment) => strtolower(trim((string) $appointment->status)) === 'pending')
            ->values();
        $summaryAppointments = $summaryPage->getCollection();
        $appointmentPresentation = function ($appointment) use ($appointmentHasMedicalCondition, $basePrefix, $consultationStatuses): array {
            $user = $appointment->user;
            $studentProfile = $user?->healthProfile;
            $employeeProfile = $user?->employeeHealthProfile ?: $user?->healthProfileStaff;
            $roleMarkers = strtolower(trim(implode(' ', array_filter([
                (string) ($user?->user_type ?? ''),
                (string) ($user?->user_role ?? ''),
                (string) ($user?->idp_role ?? ''),
            ]))));
            $isDependent = $user?->dependentProfile !== null
                || str_contains($roleMarkers, 'dependent');
            $isGuest = str_contains($roleMarkers, 'guest') && !$isDependent;
            $usesEmployeeNumber = !$isDependent && !$isGuest && collect(['faculty', 'admin', 'staff', 'employee'])
                ->contains(fn ($needle) => str_contains($roleMarkers, $needle));
            $usesEmployeeProfile = $usesEmployeeNumber
                || ($isDependent && strtolower(trim((string) ($employeeProfile?->health_form_category ?? ''))) === 'dependent');
            $currentStudentNumber = trim((string) ($studentProfile?->student_number ?: $user?->student_number ?: ''));
            $isApplicant = !$isDependent && !$isGuest && !$usesEmployeeNumber && str_contains($roleMarkers, 'applicant');
            $profile = $usesEmployeeProfile ? ($employeeProfile ?: $studentProfile) : ($studentProfile ?: $employeeProfile);
            $firstName = trim((string) ($user?->first_name ?: $profile?->first_name ?: ''));
            $middleName = trim((string) ($user?->middle_name ?: $profile?->middle_name ?: ''));
            $lastName = trim((string) ($user?->last_name ?: $profile?->last_name ?: ''));
            $middleInitial = $middleName !== '' ? mb_strtoupper(mb_substr($middleName, 0, 1)) . '.' : '';
            $displayName = $lastName !== '' && $firstName !== ''
                ? $lastName . ', ' . $firstName . ($middleInitial !== '' ? ' ' . $middleInitial : '')
                : trim(implode(' ', array_filter([$lastName, $firstName, $middleInitial])));
            $displayName = $displayName !== '' ? $displayName : trim((string) $appointment->name);
            $idNumber = $isDependent
                ? ($employeeProfile?->id_number ?: $user?->dependentProfile?->id_number ?: $appointment->student_number ?: $user?->student_number)
                : ($usesEmployeeNumber
                ? ($employeeProfile?->employee_number ?: $user?->employee_number ?: $appointment->student_number)
                : ($currentStudentNumber ?: $appointment->student_number ?: $studentProfile?->reference_number ?: $user?->reference_number));
            $idLabel = $isDependent
                ? 'ID Number'
                : ($isGuest
                    ? 'Patient ID Number'
                    : ($usesEmployeeNumber ? 'Employee Number' : ($isApplicant && $currentStudentNumber === '' ? 'Reference Number' : 'Student Number')));
            $photoPath = $profile?->student_photo;
            $photoUrl = '';

            if ($photoPath && $profile) {
                $isAssistant = request()->routeIs('assistant.*');
                $routeName = $usesEmployeeProfile
                    ? ($isAssistant ? 'assistant.walkin.employeeDocument' : 'walkin.employeeDocument')
                    : ($isAssistant ? 'assistant.walkin.document' : 'walkin.document');
                $routeParameters = $usesEmployeeProfile
                    ? ['employeeProfile' => $profile->id, 'document' => 'student_photo']
                    : ['healthProfile' => $profile->id, 'document' => 'student_photo'];
                $photoUrl = route($routeName, $routeParameters);
            }

            $type = strtolower(trim((string) ($appointment->type ?? '')));
            if ($type === '') {
                $legacyType = strtolower(trim((string) ($appointment->user_type ?? '')));
                if (in_array($legacyType, ['walkin', 'walk-in', 'online'], true)) {
                    $type = str_replace('-', '', $legacyType);
                }
            }

            $program = $isGuest
                ? 'Guest'
                : ($isDependent
                ? ($user?->course ?: $studentProfile?->course_college ?: 'Dependent')
                : ($usesEmployeeNumber
                ? ($employeeProfile?->course_college ?: $user?->department ?: 'Employee')
                : trim(implode(' ', array_filter([
                    $user?->course ?: $studentProfile?->course_college,
                    trim(implode('-', array_filter([$user?->year, $user?->section]))),
                ])))));
            $scheduledAt = in_array(strtolower(trim((string) $appointment->status)), $consultationStatuses, true)
                ? \Carbon\Carbon::parse($appointment->date . ' ' . $appointment->time)
                : null;
            $consultEligibleAt = $scheduledAt?->copy()->subMinutes(10);

            return [
                'display_name' => $displayName ?: 'N/A',
                'id_number' => $idNumber ?: '',
                'id_label' => $idLabel,
                'contact' => $user?->contact_no ?: $profile?->contact_no ?: $profile?->cellphone ?: '',
                'program' => $program ?: '',
                'photo_url' => $photoUrl,
                'type' => $type === 'walkin' ? 'Walk-in' : 'Online',
                'has_condition' => $appointmentHasMedicalCondition($appointment),
                'consult_url' => url($basePrefix . '/walkin/form/' . $appointment->student_id) . '?source=online',
                'consult_locked' => $consultEligibleAt ? \Carbon\Carbon::now()->lt($consultEligibleAt) : false,
            ];
        };
        $appointmentsLatestUpdatedAt = $appointmentCollection
            ->map(fn ($appt) => $appt->updated_at ?? $appt->created_at ?? null)
            ->filter()
            ->map(fn ($date) => \Carbon\Carbon::parse($date))
            ->sortDesc()
            ->first();
    @endphp

    <section class="appointments-overview">
        <div class="appointments-toolbar">
            <div class="appointments-title-block">
                <h2 class="appointments-page-title"><x-outline-icon name="calendar-days" /><span>Appointments</span></h2>
                <p class="appointments-page-description">Monitor appointment requests, clinic schedules, service types, and patient flow.</p>
            </div>
            <div class="appointments-last-updated">
                <span class="appointments-last-updated-icon"><x-outline-icon name="clock" /></span>
                <div>
                    <span>Last Updated</span>
                    <strong>
                        @if($appointmentsLatestUpdatedAt)
                            {{ $appointmentsLatestUpdatedAt->format('M d, Y') }}<br>{{ $appointmentsLatestUpdatedAt->format('g:i A') }}
                        @else
                            N/A
                        @endif
                    </strong>
                </div>
            </div>
        </div>
        <div class="appointments-modern-summary">
            <div class="appointments-modern-card is-total">
                <span class="appointments-modern-icon"><x-outline-icon name="calendar-days" /></span>
                <div class="appointments-modern-copy">
                    <span class="appointments-modern-label">Total Appointments</span>
                    <strong id="appointmentsTotalCount">{{ $appointmentTotal }}</strong>
                    <span id="appointmentsTotalPeriod">{{ $appointmentPeriodLabel }} + active</span>
                </div>
            </div>
            <div class="appointments-modern-card is-condition">
                <span class="appointments-modern-icon"><x-outline-icon name="heart-pulse" /></span>
                <div class="appointments-modern-copy">
                    <span class="appointments-modern-label">With Medical Conditions</span>
                    <strong>{{ $appointmentsWithMedicalConditions->count() }}</strong>
                    <span>Active + current page</span>
                </div>
            </div>
            <button type="button" class="appointments-modern-card is-workflow is-consultation" data-appointment-open-queue="consultationQueueModal">
                <span class="appointments-modern-icon"><x-outline-icon name="clipboard-document-list" /></span>
                <div class="appointments-modern-copy">
                    <span class="appointments-modern-label">For Consultations</span>
                    <strong>{{ $forConsultationAppointments->count() }}</strong>
                    <span>Click to view</span>
                </div>
                <span class="appointments-modern-arrow" aria-hidden="true">&rarr;</span>
            </button>
            <button type="button" class="appointments-modern-card is-workflow is-review" data-appointment-open-queue="reviewQueueModal">
                <span class="appointments-modern-icon"><x-outline-icon name="exclamation-triangle" /></span>
                <div class="appointments-modern-copy">
                    <span class="appointments-modern-label">For Review</span>
                    <strong id="appointmentsForReviewCount" aria-live="polite">{{ $forReviewAppointments->count() }}</strong>
                    <span>Click to view</span>
                </div>
                <span class="appointments-modern-arrow" aria-hidden="true">&rarr;</span>
            </button>
        </div>
    </section>
    <div class="card appointments-summary-card">
        <div class="appointments-summary-head">
            <div class="appointments-summary-title">Appointments Summary</div>
            <div class="appointments-toolbar-actions">
                <div class="appointments-search-shell" id="appointmentsSearchShell">
                    <div class="appointments-search-wrap">
                        <x-outline-icon name="magnifying-glass" class="appointments-search-icon" />
                        <input type="search" id="searchInput" class="appointments-search-input" placeholder="Search summary appointments..." value="{{ $searchFilter }}">
                        <span id="appointmentsSearchStatus" class="sr-only" role="status" aria-live="polite"></span>
                    </div>
                    <button type="button" class="btn-add-walkin appointments-search-toggle" id="appointmentsSearchToggle" aria-label="Open search" aria-expanded="false" aria-controls="searchInput">
                        <x-outline-icon name="magnifying-glass" />
                    </button>
                </div>
                <div class="appointments-filter-shell" id="appointmentsFilterShell">
                    <button type="button" class="btn-add-walkin appointments-filter-toggle" id="appointmentsFilterToggle" aria-label="Open appointment filters" aria-expanded="false" aria-controls="appointmentsFilterPanel">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 0 1-.659 1.591l-5.432 5.432a2.25 2.25 0 0 0-.659 1.591v2.927a2.25 2.25 0 0 1-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 0 0-.659-1.591L3.659 7.409A2.25 2.25 0 0 1 3 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0 1 12 3Z" />
                        </svg>
                        <span class="btn-text">Filter</span>
                    </button>
                    <div class="appointments-filter-panel" id="appointmentsFilterPanel" aria-hidden="true">
                        <div class="appointments-filter-panel-title">Filter Appointments</div>
                        <form method="GET" id="appointmentsFilterForm">
                        <input type="hidden" name="search" value="{{ $searchFilter }}">
                        <input type="hidden" name="per_page" value="{{ $perPage }}">
                        <label class="appointments-filter-field">Date Range
                            <select name="period" id="appointmentsPeriodFilter">
                                <option value="last90" @selected($period === 'last90')>Last 90 Days</option>
                                <option value="today" @selected($period === 'today')>Today</option>
                                <option value="week" @selected($period === 'week')>This Week</option>
                                <option value="month" @selected($period === 'month')>This Month</option>
                                <option value="year" @selected($period === 'year')>This Year</option>
                                <option value="custom" @selected($period === 'custom')>Custom</option>
                            </select>
                        </label>
                        <label class="appointments-filter-field appointments-filter-date" @if($period !== 'custom') hidden @endif>From
                            <input type="date" name="date_from" id="appointmentsDateFrom" value="{{ $dateFrom }}" @disabled($period !== 'custom')>
                        </label>
                        <label class="appointments-filter-field appointments-filter-date" @if($period !== 'custom') hidden @endif>To
                            <input type="date" name="date_to" id="appointmentsDateTo" value="{{ $dateTo }}" @disabled($period !== 'custom')>
                        </label>
                        <label class="appointments-filter-field">Appointment Type
                            <select name="type">
                                <option value="">All Types</option>
                                <option value="online" @selected($typeFilter === 'online')>Online</option>
                                <option value="walkin" @selected($typeFilter === 'walkin')>Walk-in</option>
                            </select>
                        </label>
                        <label class="appointments-filter-field">Service
                            <select name="service">
                                <option value="">All Services</option>
                                @foreach($serviceOptions as $serviceOption)
                                    <option value="{{ $serviceOption }}" @selected($serviceFilter === $serviceOption)>{{ $serviceOption }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="appointments-filter-field">Status</div>
                        <div class="appointments-status-wrap" id="appointmentsStatusWrap">
                            <select id="appointmentStatusFilter" name="status" class="appointments-status-select" aria-hidden="true" tabindex="-1">
                                <option value="">All Statuses</option>
                                <option value="Completed" @selected($statusFilter === 'Completed')>Completed</option>
                                <option value="Cancelled" @selected($statusFilter === 'Cancelled')>Cancelled</option>
                                <option value="Rejected" @selected($statusFilter === 'Rejected')>Rejected</option>
                                <option value="Missed" @selected($statusFilter === 'Missed')>Missed</option>
                                <option value="Expired" @selected($statusFilter === 'Expired')>Expired</option>
                            </select>
                            <button type="button" class="appointments-status-display" id="appointmentsStatusDisplay" aria-haspopup="listbox" aria-expanded="false">
                                All Statuses
                            </button>
                            <div class="appointments-status-menu" id="appointmentsStatusMenu" role="listbox" aria-label="Appointment status options">
                                <div class="appointments-status-options">
                                    <button type="button" class="appointments-status-option is-selected" data-status-value=""><span>All Statuses</span></button>
                                    <button type="button" class="appointments-status-option" data-status-value="Completed"><span>Completed</span></button>
                                    <button type="button" class="appointments-status-option" data-status-value="Cancelled"><span>Cancelled</span></button>
                                    <button type="button" class="appointments-status-option" data-status-value="Rejected"><span>Rejected</span></button>
                                    <button type="button" class="appointments-status-option" data-status-value="Missed"><span>Missed</span></button>
                                    <button type="button" class="appointments-status-option" data-status-value="Expired"><span>Expired</span></button>
                                </div>
                            </div>
                        </div>
                        <div class="appointments-filter-actions">
                            <button type="button" class="appointments-filter-reset" id="appointmentsFilterReset">Reset</button>
                            <button type="submit" class="appointments-filter-close" id="appointmentsFilterApply">Apply</button>
                        </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <div class="appointments-table-scroll" tabindex="0" aria-label="Appointments table. Scroll horizontally to view all columns.">
        @fragment('appointment-summary-table')
        <table id="apptTable" data-total-records="{{ $summaryPage->total() }}" data-last-page="{{ $summaryPage->lastPage() }}" data-first-item="{{ $summaryPage->firstItem() }}" data-last-item="{{ $summaryPage->lastItem() }}" data-current-page="{{ $summaryPage->currentPage() }}" data-total-appointments="{{ $appointmentTotal }}" data-total-period="{{ $appointmentPeriodLabel }} + active">
            <thead>
                <tr>
                    <th>Full Name</th>
                    <th>Appointment ID</th>
                    <th>Appointment Type</th> <th>Service</th>
                    <th>Date & Time</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($summaryAppointments as $appt)
                    @php
                        $appointmentMeta = $appointmentPresentation($appt);
                        $appointmentIdNumber = $appointmentMeta['id_number'];
                        $appointmentIdLabel = $appointmentMeta['id_label'];
                        $appointmentPhotoUrl = $appointmentMeta['photo_url'];
                    @endphp
                    <tr
                        data-appointment-row
                        data-appointment-id="{{ $appt->id }}"
                        data-view-apt-id="{{ $appt->apt_id ?: '' }}"
                        data-view-name="{{ $appointmentMeta['display_name'] }}"
                        data-view-service="{{ $appt->service }}"
                        data-view-date="{{ $appt->date }}"
                        data-view-time="{{ $appt->time }}"
                        data-view-reason="{{ $appt->reason ?? '' }}"
                        data-view-remarks="{{ $appt->remarks ?? '' }}"
                        data-view-clinical-findings="{{ $appt->clinical_findings_comment ?: '' }}"
                        data-view-email="{{ $appt->email }}"
                        data-view-status="{{ $appt->status }}"
                        data-view-type="{{ $appointmentMeta['type'] }}"
                        data-view-student-number="{{ $appointmentIdNumber ?: '' }}"
                        data-view-id-number-label="{{ $appointmentIdLabel }}"
                        data-view-contact="{{ $appointmentMeta['contact'] }}"
                        data-view-program="{{ $appointmentMeta['program'] }}"
                        data-view-photo-url="{{ $appointmentPhotoUrl }}"
                        data-view-created="{{ optional($appt->created_at)->format('M d, Y g:i A') }}"
                        data-view-updated="{{ optional($appt->updated_at)->format('M d, Y g:i A') }}"
                        data-view-approved-at="{{ optional($appt->approved_at_display)->format('M d, Y g:i A') }}"
                        data-view-consultation="{{ $appt->consultation_details_payload ? json_encode($appt->consultation_details_payload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) : '' }}"
                        data-view-inventory-dispensing="{{ json_encode($appt->inventory_dispensing_payload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}"
                        title="{{ $appt->status === 'Completed' ? 'Click to view' : '' }}"
                        class="{{ implode(' ', array_filter([
                            $highlightAppointmentId !== '' && $highlightAppointmentId === (string) $appt->id ? 'appointment-highlight-row' : '',
                            $appt->status === 'Completed' ? 'appointment-row-clickable' : '',
                        ])) }}"
                    >
                        <td>
                            <div class="student-name">{{ $appointmentMeta['display_name'] }}</div>
                            <div class="appointment-id-number">{{ $appointmentIdNumber ?: 'N/A' }}</div>
                        </td>
                        <td>{{ $appt->apt_id ?: 'N/A' }}</td>
                       <td>
    @if($appointmentMeta['type'] === 'Walk-in')
        <span class="type-badge type-walkin">Walk-in</span>
    @else
        <span class="type-badge type-online">Online</span>
    @endif
</td>
                        <td>{{ $appt->service }}</td>
                        <td>
                            <div>{{ \Carbon\Carbon::parse($appt->date)->format('M d, Y') }}</div>
                            <div class="appointment-schedule-time">{{ \Carbon\Carbon::parse($appt->time)->format('g:i A') }}</div>
                        </td>
                        <td>
                            <span class="status {{ strtolower($appt->status) }}">{{ $appt->status }}</span>
                        </td>
                        <td>
                            @php
                                $scheduledAt = $appt->status === 'Approved'
                                    ? \Carbon\Carbon::parse($appt->date . ' ' . $appt->time)
                                    : null;
                                $consultEligibleAt = $scheduledAt?->copy()->subMinutes(10);
                                $now = \Carbon\Carbon::now();
                                $consultLocked = $consultEligibleAt ? $now->lt($consultEligibleAt) : false;
                            @endphp

                            @if($appt->status === 'Approved')
                                @if($consultLocked)
                                    <span class="appointment-inline-pill is-disabled" title="Consult becomes available 10 minutes before the scheduled time on {{ \Carbon\Carbon::parse($appt->date)->format('M d, Y') }}">
                                        <x-outline-icon name="clipboard-document-list" />
                                        Consult
                                    </span>
                                @elseif($canOpenConsultation)
                                    <a href="{{ url($basePrefix . '/walkin/form/' . $appt->student_id) }}?source=online" class="appointment-inline-pill is-consult" title="Open consult form">
                                        <x-outline-icon name="clipboard-document-list" />
                                        Consult
                                    </a>
                                @endif
                            @elseif(in_array($appt->status, ['Completed', 'Cancelled', 'Rejected', 'Rescheduled', 'Expired', 'Missed'], true))
                                <button
                                    type="button"
                                    class="appointment-inline-pill is-view"
                                    title="Click to view"
                                    data-name="{{ $appointmentMeta['display_name'] }}"
                                    data-service="{{ $appt->service }}"
                                    data-date="{{ $appt->date }}"
                                    data-time="{{ $appt->time }}"
                                    data-reason="{{ $appt->reason ?? '' }}"
                                    data-remarks="{{ $appt->remarks ?? '' }}"
                                    data-clinical-findings="{{ $appt->clinical_findings_comment ?: '' }}"
                                    data-email="{{ $appt->email }}"
                                    data-status="{{ $appt->status }}"
                                    data-appointment-id="{{ $appt->id }}"
                                    data-submitted-at="{{ optional($appt->created_at)->format('M d, Y g:i A') }}"
                                    data-updated="{{ optional($appt->updated_at)->format('M d, Y g:i A') }}"
                                    data-approved-at="{{ optional($appt->approved_at_display)->format('M d, Y g:i A') }}"
                                    data-appointment-open-info>
                                    <x-outline-icon name="eye" />
                                    View
                                </button>
                            @else
                                <div class="appointment-action-menu-wrap" data-appointment-action-menu>
                                    <button type="button" class="appointment-action-menu-toggle" aria-expanded="false">
                                        <x-outline-icon name="bars-3" />
                                        Actions
                                    </button>
                                    <div class="appointment-action-menu">
                                        <button
                                            type="button"
                                            class="appointment-action-menu-item is-view"
                                            title="View Details"
                                            data-name="{{ $appointmentMeta['display_name'] }}"
                                            data-service="{{ $appt->service }}"
                                            data-date="{{ $appt->date }}"
                                            data-time="{{ $appt->time }}"
                                            data-reason="{{ $appt->reason ?? '' }}"
                                            data-remarks="{{ $appt->remarks ?? '' }}"
                                            data-clinical-findings="{{ $appt->clinical_findings_comment ?: '' }}"
                                            data-email="{{ $appt->email }}"
                                            data-status="{{ $appt->status }}"
                                            data-appointment-id="{{ $appt->id }}"
                                            data-appointment-open-info>
                                            <x-outline-icon name="eye" />
                                            View
                                        </button>

                                        @if($appt->status == 'Pending')
                                            @if($canApproveAppointments)
                                            <a href="{{ url($basePrefix . '/appointments/' . $appt->id . '/Approved') }}" class="appointment-action-menu-item is-approve btn-approve" title="Approve" data-id="{{ $appt->id }}" data-name="{{ $appointmentMeta['display_name'] }}" data-service="{{ $appt->service }}" data-date="{{ $appt->date }}" data-time="{{ $appt->time }}" data-status-target="Approved">
                                                <x-outline-icon name="check" />
                                                Approve
                                            </a>
                                            @endif
                                            @if($canRescheduleAppointments)
                                            <button type="button" class="appointment-action-menu-item is-reschedule btn-reschedule" title="Reschedule" data-id="{{ $appt->id }}" data-date="{{ $appt->date }}" data-time="{{ $appt->time }}" data-name="{{ $appointmentMeta['display_name'] }}" data-service="{{ $appt->service }}">
                                                <x-outline-icon name="calendar-days" />
                                                Reschedule
                                            </button>
                                            @endif
                                            @if($canRejectAppointments)
                                            <a href="{{ url($basePrefix . '/appointments/' . $appt->id . '/Rejected') }}" class="appointment-action-menu-item is-reject btn-reject btn-cancel" title="Reject" data-id="{{ $appt->id }}" data-name="{{ $appointmentMeta['display_name'] }}" data-service="{{ $appt->service }}" data-date="{{ $appt->date }}" data-time="{{ $appt->time }}" data-status-target="Rejected">
                                                <x-outline-icon name="x-mark" />
                                                Reject
                                            </a>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="appointments-empty-cell">No appointments found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        @endfragment
        </div>
        <div class="appointments-table-pagination" id="appointmentsTablePagination" aria-label="Appointments pagination">
            <span class="appointments-pagination-summary" id="appointmentsPaginationSummary" aria-live="polite"></span>
            <div class="appointments-pagination-actions">
                <button type="button" class="appointments-pagination-btn" id="appointmentsPaginationPrevious" aria-label="Previous page">&larr;</button>
                <div class="appointments-pagination-pages" id="appointmentsPaginationPages"></div>
                <button type="button" class="appointments-pagination-btn" id="appointmentsPaginationNext" aria-label="Next page">&rarr;</button>
            </div>
            <div class="appointments-page-size" id="appointmentsPageSize">
                <button type="button" class="appointments-page-size-trigger" id="appointmentsPageSizeTrigger" aria-haspopup="listbox" aria-expanded="false">
                    <span id="appointmentsPageSizeLabel">20 per page</span>
                </button>
                <div class="appointments-page-size-menu" id="appointmentsPageSizeMenu" role="listbox" aria-label="Appointments per page">
                    <button type="button" class="appointments-page-size-option is-selected" data-appointments-page-size="20" role="option" aria-selected="true">20 per page</button>
                    <button type="button" class="appointments-page-size-option" data-appointments-page-size="40" role="option" aria-selected="false">40 per page</button>
                    <button type="button" class="appointments-page-size-option" data-appointments-page-size="80" role="option" aria-selected="false">80 per page</button>
                    <button type="button" class="appointments-page-size-option" data-appointments-page-size="100" role="option" aria-selected="false">100 per page</button>
                </div>
            </div>
        </div>
    </div>

    @foreach([
        [
            'id' => 'consultationQueueModal',
            'badge' => 'FC',
            'title' => 'For Consultations',
            'description' => 'Approved and rescheduled appointments that are ready for clinic consultation.',
            'records' => $forConsultationAppointments,
            'review' => false,
            'empty' => 'No appointments are currently ready for consultation.',
        ],
        [
            'id' => 'reviewQueueModal',
            'badge' => 'FR',
            'title' => 'For Review',
            'description' => 'Pending appointment requests awaiting approval, rejection, or rescheduling.',
            'records' => $forReviewAppointments,
            'review' => true,
            'empty' => 'No appointment requests are currently waiting for review.',
        ],
    ] as $queue)
        <div id="{{ $queue['id'] }}" class="modal-overlay appointment-queue-modal" data-appointment-queue-backdrop>
            <div class="appointment-queue-shell" role="dialog" aria-modal="true" aria-labelledby="{{ $queue['id'] }}Title">
                <div class="appointment-queue-header">
                    <div class="appointment-queue-header-main">
                        <span class="appointment-queue-badge">{{ $queue['badge'] }}</span>
                        <div>
                            <h3 id="{{ $queue['id'] }}Title">{{ $queue['title'] }}</h3>
                            <p>{{ $queue['description'] }}</p>
                        </div>
                    </div>
                    <button type="button" class="modal-header-close" data-appointment-close-queue="{{ $queue['id'] }}" aria-label="Close {{ strtolower($queue['title']) }} modal">
                        <x-outline-icon name="x-mark" />
                    </button>
                </div>
                <div class="appointment-queue-body">
                    <label class="appointment-queue-search">
                        <x-outline-icon name="magnifying-glass" />
                        <input type="search" data-queue-search placeholder="Search by name, email, ID, or appointment number">
                    </label>
                    <div class="appointment-queue-list" data-queue-list>
                        @forelse($queue['records'] as $queueAppointment)
                            @php($queueMeta = $appointmentPresentation($queueAppointment))
                            <article
                                class="appointment-queue-record"
                                data-queue-record
                                data-search-text="{{ strtolower(implode(' ', array_filter([$queueMeta['display_name'], $queueAppointment->name, $queueAppointment->email, $queueAppointment->apt_id, $queueMeta['id_number'], $queueAppointment->service]))) }}"
                            >
                                <div class="appointment-queue-identity">
                                    <strong>{{ $queueMeta['display_name'] }}</strong>
                                    <span>{{ $queueAppointment->email ?: 'No email available' }}</span>
                                    <small>{{ $queueMeta['id_label'] }}: {{ $queueMeta['id_number'] ?: 'N/A' }}</small>
                                </div>
                                <div class="appointment-queue-reference">
                                    <span>Appointment Number</span>
                                    <strong>{{ $queueAppointment->apt_id ?: 'N/A' }}</strong>
                                </div>
                                <div class="appointment-queue-condition {{ $queueMeta['has_condition'] ? 'has-condition' : 'no-condition' }}">
                                    <span>Condition</span>
                                    <strong>{{ $queueMeta['has_condition'] ? 'With Condition' : 'No Condition' }}</strong>
                                </div>
                                <button
                                    type="button"
                                    class="appointment-queue-view"
                                    data-queue-modal="{{ $queue['id'] }}"
                                    data-show-review-actions="{{ $queue['review'] ? '1' : '0' }}"
                                    data-show-consult-action="{{ !$queue['review'] ? '1' : '0' }}"
                                    data-show-timeline="0"
                                    data-consult-url="{{ $queueMeta['consult_url'] }}"
                                    data-consult-locked="{{ $queueMeta['consult_locked'] ? '1' : '0' }}"
                                    data-name="{{ $queueMeta['display_name'] }}"
                                    data-service="{{ $queueAppointment->service }}"
                                    data-date="{{ $queueAppointment->date }}"
                                    data-time="{{ $queueAppointment->time }}"
                                    data-reason="{{ $queueAppointment->reason ?? '' }}"
                                    data-remarks="{{ $queueAppointment->remarks ?? '' }}"
                                    data-clinical-findings="{{ $queueAppointment->clinical_findings_comment ?: '' }}"
                                    data-email="{{ $queueAppointment->email }}"
                                    data-status="{{ $queueAppointment->status }}"
                                    data-appointment-id="{{ $queueAppointment->id }}"
                                    data-apt-id="{{ $queueAppointment->apt_id ?: '' }}"
                                    data-student-number="{{ $queueMeta['id_number'] }}"
                                    data-id-number-label="{{ $queueMeta['id_label'] }}"
                                    data-contact="{{ $queueMeta['contact'] }}"
                                    data-program="{{ $queueMeta['program'] }}"
                                    data-photo-url="{{ $queueMeta['photo_url'] }}"
                                    data-type="{{ $queueMeta['type'] }}"
                                    data-created="{{ optional($queueAppointment->created_at)->format('M d, Y g:i A') }}"
                                    data-updated="{{ optional($queueAppointment->updated_at)->format('M d, Y g:i A') }}"
                                    data-submitted-at="{{ optional($queueAppointment->created_at)->format('M d, Y g:i A') }}"
                                    data-approved-at="{{ optional($queueAppointment->approved_at_display)->format('M d, Y g:i A') }}"
                                    data-consultation="{{ $queueAppointment->consultation_details_payload ? json_encode($queueAppointment->consultation_details_payload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) : '' }}"
                                    data-inventory-dispensing="{{ json_encode($queueAppointment->inventory_dispensing_payload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}"
                                    data-appointment-open-from-queue
                                >
                                    <span>View Info</span>
                                </button>
                            </article>
                        @empty
                            <div class="appointment-queue-empty">{{ $queue['empty'] }}</div>
                        @endforelse
                        <div class="appointment-queue-empty appointment-queue-search-empty" data-queue-search-empty>No matching appointments found.</div>
                    </div>
                    <div class="appointment-queue-pagination" data-queue-pagination data-page-size="5">
                        <span data-queue-summary>Showing 0-0 of 0</span>
                        <div class="appointment-queue-page-actions">
                            <button type="button" data-queue-prev aria-label="Previous page">&larr;</button>
                            <button type="button" class="is-current" data-queue-current>1</button>
                            <button type="button" data-queue-next aria-label="Next page">&rarr;</button>
                        </div>
                        <div class="appointment-queue-page-size" data-queue-page-size-shell>
                            <select data-queue-page-size aria-label="Appointments per page">
                                <option value="5">5 per page</option>
                                <option value="10">10 per page</option>
                                <option value="15">15 per page</option>
                                <option value="all">Show all</option>
                            </select>
                            <button type="button" class="appointment-queue-page-size-trigger" data-queue-page-size-trigger aria-haspopup="listbox" aria-expanded="false">
                                <span data-queue-page-size-label>5 per page</span>
                            </button>
                            <div class="appointment-queue-page-size-menu" data-queue-page-size-menu role="listbox" aria-label="Appointments per page">
                                <button type="button" class="appointment-queue-page-size-option is-selected" data-queue-page-size-option data-value="5" role="option" aria-selected="true"><span>5 per page</span></button>
                                <button type="button" class="appointment-queue-page-size-option" data-queue-page-size-option data-value="10" role="option" aria-selected="false"><span>10 per page</span></button>
                                <button type="button" class="appointment-queue-page-size-option" data-queue-page-size-option data-value="15" role="option" aria-selected="false"><span>15 per page</span></button>
                                <button type="button" class="appointment-queue-page-size-option" data-queue-page-size-option data-value="all" role="option" aria-selected="false"><span>Show all</span></button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach

    <div id="infoModal" class="modal-overlay">
        <div class="modal-box appointment-detail-modal">
            <div class="modal-header appointment-detail-header">
                <div class="modal-header-main appointment-detail-header-main">
                    <h3 class="modal-title">Appointment Details</h3>
                    <p class="appointment-detail-header-description">Review the request, schedule, and status.</p>
                </div>
                <span class="modal-status-badge appointment-detail-status" id="mStatus">
                    <span class="appointment-status-dot"></span>
                    <span id="mStatusText">N/A</span>
                    <small id="mStatusHint">Appointment status</small>
                </span>
                <button type="button" class="modal-header-close" data-appointment-close-info aria-label="Close appointment details modal">
                    <x-outline-icon name="x-mark" />
                </button>
            </div>
            <div class="appointment-detail-body">
                <div class="appointment-detail-grid">
                    <section class="appointment-detail-card">
                        <h4><x-outline-icon name="users" /> Student Information</h4>
                        <div class="appointment-student-layout">
                            <div class="appointment-avatar" id="mAvatar">NA</div>
                            <div class="appointment-student-info">
                                <strong id="mName">N/A</strong>
                                <p>
                                    <x-outline-icon name="envelope" />
                                    <span id="mEmail">N/A</span>
                                    <button type="button" class="appointment-detail-copy" data-copy-target="mEmail" aria-label="Copy email">
                                        <x-outline-icon name="clipboard-document-list" />
                                    </button>
                                </p>
                                <p><x-outline-icon name="phone" /> <span id="mContact">N/A</span></p>
                                <p><x-outline-icon name="information-circle" /> <span id="mStudentId">ID Number: N/A</span></p>
                                <p><x-outline-icon name="academic-cap" /> <span id="mProgram">Program: N/A</span></p>
                            </div>
                        </div>
                    </section>

                    <section class="appointment-detail-card">
                        <h4><x-outline-icon name="calendar-days" /> Appointment Information</h4>
                        <div class="appointment-info-list">
                            <div>
                                <span><x-outline-icon name="document-text" /> Appointment ID</span>
                                <div class="appointment-id-value">
                                    <strong id="mAppointmentId">N/A</strong>
                                    <button type="button" class="appointment-detail-copy" data-copy-target="mAppointmentId" aria-label="Copy appointment ID">
                                        <x-outline-icon name="clipboard-document-list" />
                                    </button>
                                </div>
                            </div>
                            <div>
                                <span><x-outline-icon name="clipboard-document-list" /> Service Request</span>
                                <strong id="mService">N/A</strong>
                            </div>
                            <div>
                                <span><x-outline-icon name="calendar-days" /> Scheduled Date</span>
                                <strong id="mDate">N/A</strong>
                            </div>
                            <div>
                                <span><x-outline-icon name="clock" /> Scheduled Time</span>
                                <strong id="mTime">N/A</strong>
                            </div>
                            <div>
                                <span><x-outline-icon name="check" /> Status</span>
                                <strong id="mStatusInline">N/A</strong>
                            </div>
                            <div>
                                <span><x-outline-icon name="document-text" /> Submitted At</span>
                                <strong id="mCreated">N/A</strong>
                            </div>
                            <div id="mStatusAtRow" hidden>
                                <span><x-outline-icon name="check" /> <span id="mStatusAtLabel">Status Updated At</span></span>
                                <strong id="mApprovedAt">N/A</strong>
                            </div>
                        </div>
                    </section>
                </div>

                <section class="appointment-detail-card appointment-consultation-panel" id="appointmentConsultationPanel">
                    <h4><x-outline-icon name="clipboard-document-list" /> Consultation Details</h4>
                    <div class="appointment-consultation-rows">
                        <div class="appointment-consultation-row">
                            <span>Reason</span>
                            <div class="appointment-reason-value">
                                <strong id="mReason">N/A</strong>
                            </div>
                        </div>
                    </div>
                    <div id="appointmentRemarksBlock" hidden>
                        <div class="appointment-notes-title">
                            <span><x-outline-icon name="document-text" /> <span id="mRemarksLabel">Appointment Remarks</span></span>
                            <button type="button" class="appointment-detail-copy" data-copy-target="mRemarks" aria-label="Copy remarks">
                                <x-outline-icon name="clipboard-document-list" />
                            </button>
                        </div>
                        <p class="appointment-note-value" id="mRemarks">N/A</p>
                    </div>
                    <div class="appointment-consultation-group" id="consultationDetailsGroup" hidden>
                        <div class="appointment-consultation-rows" id="mConsultationDetails"></div>
                    </div>
                    <div class="appointment-consultation-group" id="consultationVitalsGroup" hidden>
                        <h5>Vitals</h5>
                        <div class="appointment-consultation-rows" id="mConsultationVitals"></div>
                    </div>
                    <div class="appointment-consultation-group" id="consultationMedicinesGroup" hidden>
                        <h5>Dispensed Medicines</h5>
                        <div class="appointment-consultation-rows" id="mConsultationMedicines"></div>
                    </div>
                    <div class="appointment-consultation-group" id="consultationSuppliesGroup" hidden>
                        <h5>Dispensed Supplies</h5>
                        <div class="appointment-consultation-rows" id="mConsultationSupplies"></div>
                    </div>
                    <div class="appointment-consultation-group" id="consultationClearancesGroup" hidden>
                        <h5>Medical Certificate / Clearance</h5>
                        <div class="appointment-consultation-rows" id="mConsultationClearances"></div>
                    </div>
                    <div class="appointment-consultation-group" id="consultationReferralsGroup" hidden>
                        <h5>Referral</h5>
                        <div class="appointment-consultation-rows" id="mConsultationReferrals"></div>
                    </div>
                </section>
                <section class="appointment-notes-panel appointment-clinical-findings appointment-clinical-panel" id="appointmentClinicalFindings" hidden>
                    <span><x-outline-icon name="clipboard-document-list" /> Remarks / Assessment</span>
                    <p id="mClinicalFindings">N/A</p>
                </section>
            </div>
            <div class="appointment-detail-actions" id="appointmentDetailActions" hidden>
                <button type="button" class="dialog-btn dialog-btn-secondary" data-appointment-close-info><span>Cancel</span></button>
                @if($canRejectAppointments)
                <a id="mRejectAction" href="#" class="dialog-btn dialog-btn-reject btn-reject btn-cancel" data-status-target="Rejected">
                    <x-outline-icon name="x-mark" />
                    <span>Reject</span>
                </a>
                @endif
                @if($canRescheduleAppointments)
                <button id="mRescheduleAction" type="button" class="dialog-btn dialog-btn-warning btn-reschedule">
                    <x-outline-icon name="calendar-days" />
                    <span>Reschedule</span>
                </button>
                @endif
                @if($canApproveAppointments)
                <a id="mApproveAction" href="#" class="dialog-btn dialog-btn-approve btn-approve" data-status-target="Approved">
                    <x-outline-icon name="check" />
                    <span>Approve</span>
                </a>
                @endif
                @if($canOpenConsultation)
                <a id="mConsultAction" href="#" class="dialog-btn dialog-btn-approve appointment-detail-consult" data-loader-scope="screen" hidden>
                    <x-outline-icon name="clipboard-document-list" />
                    <span>Start Consultation</span>
                </a>
                @endif
            </div>
        </div>
    </div>

    <div id="statusActionModal" class="modal-overlay">
        <div class="modal-box appointment-action-dialog">
            <div class="modal-header appointment-detail-header">
                <div class="modal-header-main appointment-detail-header-main">
                    <h3 id="statusActionTitle" class="modal-title">Appointment Action</h3>
                    <p class="appointment-detail-id-line">
                        <span>Appointment ID:</span>
                        <strong id="sAppointmentId">N/A</strong>
                    </p>
                </div>
                <button type="button" class="modal-header-close" data-appointment-close-status aria-label="Close action modal">
                    <x-outline-icon name="x-mark" />
                </button>
            </div>
            <div class="appointment-action-dialog-body">
                <section class="appointment-action-summary" id="statusActionSummary">
                    <div>
                        <span>Patient</span>
                        <strong id="sName">N/A</strong>
                    </div>
                    <div>
                        <span>Service</span>
                        <strong id="sService">N/A</strong>
                    </div>
                    <div>
                        <span>Schedule</span>
                        <strong id="sSchedule">N/A</strong>
                    </div>
                </section>
                <div class="appointment-action-confirmation" id="statusApprovePrompt">
                    <span class="appointment-action-confirmation-icon"><x-outline-icon name="check" /></span>
                    <div>
                        <strong>Approve this appointment?</strong>
                        <p>The appointment will be moved to For Consultations and the patient will be notified.</p>
                    </div>
                </div>
                <div class="appointment-action-field" id="statusReasonGroup" hidden>
                    <div id="statusPresetReasonGroup">
                        <label for="sApprovalReasonToggle" id="statusReasonLabel">Reason for Rejection</label>
                        <select id="sApprovalReason" hidden>
                            <option value="">Select a reason</option>
                            <option value="Duplicate appointment">Duplicate appointment</option>
                            <option value="Incomplete or invalid appointment details">Incomplete or invalid appointment details</option>
                            <option value="Requested service is unavailable">Requested service is unavailable</option>
                            <option value="Appointment slot is unavailable">Appointment slot is unavailable</option>
                            <option value="other">Other</option>
                        </select>
                        <div class="appointment-reason-dropdown" id="sApprovalReasonDropdown">
                            <button type="button" class="appointment-reason-dropdown-toggle" id="sApprovalReasonToggle" aria-haspopup="listbox" aria-expanded="false" aria-controls="sApprovalReasonMenu">
                                <span data-selected-label>Select a reason</span>
                                <x-outline-icon name="chevron-down" />
                            </button>
                            <div class="appointment-reason-dropdown-menu" id="sApprovalReasonMenu" role="listbox" aria-label="Rejection reasons" hidden>
                                <button type="button" class="appointments-status-option is-selected" role="option" aria-selected="true" data-reason-value=""><span>Select a reason</span></button>
                                <button type="button" class="appointments-status-option" role="option" aria-selected="false" data-reason-value="Duplicate appointment"><span>Duplicate appointment</span></button>
                                <button type="button" class="appointments-status-option" role="option" aria-selected="false" data-reason-value="Incomplete or invalid appointment details"><span>Incomplete or invalid appointment details</span></button>
                                <button type="button" class="appointments-status-option" role="option" aria-selected="false" data-reason-value="Requested service is unavailable"><span>Requested service is unavailable</span></button>
                                <button type="button" class="appointments-status-option" role="option" aria-selected="false" data-reason-value="Appointment slot is unavailable"><span>Appointment slot is unavailable</span></button>
                                <button type="button" class="appointments-status-option" role="option" aria-selected="false" data-reason-value="other"><span>Other</span></button>
                            </div>
                        </div>
                    </div>
                    <div class="appointment-action-field" id="statusMessageGroup" hidden>
                        <label for="sApprovalMessage" id="statusMessageLabel">Additional details</label>
                        <textarea id="sApprovalMessage" placeholder="Enter the reason."></textarea>
                    </div>
                    <small id="statusReasonError" hidden>Please enter a reason for rejection.</small>
                </div>
                <div class="dialog-actions">
                    <button type="button" class="dialog-btn dialog-btn-secondary" data-appointment-close-status><span>Cancel</span></button>
                    <a id="statusActionConfirm" href="#" class="dialog-btn dialog-btn-confirm" data-loader-scope="screen">
                        <x-outline-icon name="check" />
                        <span>Confirm</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div id="rescheduleModal" class="modal-overlay">
        <div class="modal-box appointment-action-dialog">
            <form id="rescheduleForm" method="POST" action="" data-loader-message="Rescheduling Appointment" data-loader-detail="Saving the new appointment date, time, and rescheduling reason.">
                @csrf
                <div class="modal-header appointment-detail-header">
                    <div class="modal-header-main appointment-detail-header-main">
                        <h3 class="modal-title">Reschedule Appointment</h3>
                        <p class="appointment-detail-id-line">
                            <span>Appointment ID:</span>
                            <strong id="rAppointmentId">N/A</strong>
                        </p>
                    </div>
                    <button type="button" class="modal-header-close" data-appointment-close-reschedule aria-label="Close reschedule modal">
                        <x-outline-icon name="x-mark" />
                    </button>
                </div>
                <div class="appointment-action-dialog-body">
                    <div class="appointment-reschedule-grid">
                        <div class="appointment-action-field">
                            <label for="rDate">New Date</label>
                            <input type="date" name="date" id="rDate" required>
                        </div>
                        <div class="appointment-action-field">
                            <label for="rTime">New Time</label>
                            <input type="time" name="time" id="rTime" required>
                        </div>
                        <div class="appointment-action-field is-full">
                            <label for="rReasonTypeToggle">Reason for Rescheduling</label>
                            <select id="rReasonType" hidden>
                                <option value="">Select a reason (optional)</option>
                                <option value="Requester asked to change the schedule">Requester asked to change the schedule</option>
                                <option value="Clinic schedule conflict">Clinic schedule conflict</option>
                                <option value="Staff availability">Staff availability</option>
                                <option value="Temporary clinic closure">Temporary clinic closure</option>
                                <option value="other">Other</option>
                            </select>
                            <div class="appointment-reason-dropdown" id="rReasonTypeDropdown">
                                <button type="button" class="appointment-reason-dropdown-toggle" id="rReasonTypeToggle" aria-haspopup="listbox" aria-expanded="false" aria-controls="rReasonTypeMenu">
                                    <span data-selected-label>Select a reason (optional)</span>
                                    <x-outline-icon name="chevron-down" />
                                </button>
                                <div class="appointment-reason-dropdown-menu" id="rReasonTypeMenu" role="listbox" aria-label="Rescheduling reasons" hidden>
                                    <button type="button" class="appointments-status-option is-selected" role="option" aria-selected="true" data-reason-value=""><span>No reason (optional)</span></button>
                                    <button type="button" class="appointments-status-option" role="option" aria-selected="false" data-reason-value="Requester asked to change the schedule"><span>Requester asked to change the schedule</span></button>
                                    <button type="button" class="appointments-status-option" role="option" aria-selected="false" data-reason-value="Clinic schedule conflict"><span>Clinic schedule conflict</span></button>
                                    <button type="button" class="appointments-status-option" role="option" aria-selected="false" data-reason-value="Staff availability"><span>Staff availability</span></button>
                                    <button type="button" class="appointments-status-option" role="option" aria-selected="false" data-reason-value="Temporary clinic closure"><span>Temporary clinic closure</span></button>
                                    <button type="button" class="appointments-status-option" role="option" aria-selected="false" data-reason-value="other"><span>Other</span></button>
                                </div>
                            </div>
                            <input type="hidden" name="reschedule_reason" id="rReason">
                            <div class="appointment-action-field" id="rescheduleOtherReasonGroup" hidden>
                                <label for="rReasonOther">Please specify</label>
                                <textarea id="rReasonOther" placeholder="Enter the reason for changing this schedule."></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="dialog-actions">
                        <button type="button" class="dialog-btn dialog-btn-secondary" data-appointment-close-reschedule><span>Cancel</span></button>
                        <button type="submit" class="dialog-btn dialog-btn-approve">
                            <x-outline-icon name="calendar-days" />
                            <span>Confirm New Schedule</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

@endsection

@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    const appointmentsBaseUrl = @json(url($basePrefix . '/appointments'));
    const highlightedAppointmentId = @json($highlightAppointmentId);

    function safeText(value) {
        return (value ?? '').toString().trim() || '-';
    }

    function initializeAppointmentReasonDropdown(selectId, dropdownId, toggleId, menuId) {
        const select = document.getElementById(selectId);
        const dropdown = document.getElementById(dropdownId);
        const toggle = document.getElementById(toggleId);
        const menu = document.getElementById(menuId);
        const selectedLabel = toggle?.querySelector('[data-selected-label]');
        const options = Array.from(menu?.querySelectorAll('[data-reason-value]') || []);
        if (!select || !dropdown || !toggle || !menu || !selectedLabel) return;

        const closeMenu = () => {
            menu.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
            dropdown.classList.remove('is-open');
        };
        const refreshSelection = () => {
            const selectedOption = Array.from(select.options).find((option) => option.value === select.value);
            selectedLabel.textContent = selectedOption?.textContent.trim() || 'Select a reason';
            options.forEach((optionButton) => {
                const isSelected = optionButton.dataset.reasonValue === select.value;
                optionButton.classList.toggle('is-selected', isSelected);
                optionButton.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            });
        };
        select.refreshReasonDropdown = refreshSelection;
        select.closeReasonDropdown = closeMenu;
        select.addEventListener('change', refreshSelection);

        toggle.addEventListener('click', () => {
            menu.hidden = !menu.hidden;
            toggle.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
            dropdown.classList.toggle('is-open', !menu.hidden);
        });
        options.forEach((optionButton) => {
            optionButton.addEventListener('click', () => {
                select.value = optionButton.dataset.reasonValue || '';
                refreshSelection();
                closeMenu();
                select.dispatchEvent(new Event('change', { bubbles: true }));
                toggle.focus();
            });
        });
        document.addEventListener('click', (event) => {
            if (!dropdown.contains(event.target)) closeMenu();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !menu.hidden) {
                event.preventDefault();
                closeMenu();
                toggle.focus();
            }
        });
    }

    function getNameInitials(value) {
        const parts = (value || 'NA')
            .toString()
            .trim()
            .split(/\s+/)
            .filter(Boolean);

        if (!parts.length) {
            return 'NA';
        }

        return ((parts[0]?.charAt(0) || '') + (parts.length > 1 ? parts[parts.length - 1].charAt(0) : ''))
            .toUpperCase() || 'NA';
    }

    function formatSchedule(date, time) {
        const rawDate = (date || '').toString().trim();
        const rawTime = (time || '').toString().trim();

        if (!rawDate && !rawTime) {
            return '-';
        }

        const normalizedTime = rawTime && rawTime.length === 5 ? rawTime + ':00' : rawTime;
        const parsed = rawDate ? new Date(rawDate + 'T' + (normalizedTime || '00:00:00')) : null;

        if (parsed && !Number.isNaN(parsed.getTime())) {
            const datePart = parsed.toLocaleDateString(undefined, { month: 'short', day: '2-digit', year: 'numeric' });
            const timePart = parsed.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
            return datePart + ' at ' + timePart;
        }

        return rawTime ? rawDate + ' at ' + rawTime : rawDate;
    }

    function formatDateLong(date) {
        const rawDate = (date || '').toString().trim();
        if (!rawDate) return '-';

        const parsed = new Date(rawDate + 'T00:00:00');
        if (!Number.isNaN(parsed.getTime())) {
            return parsed.toLocaleDateString(undefined, {
                month: 'long',
                day: 'numeric',
                year: 'numeric',
                weekday: 'long'
            });
        }

        return rawDate;
    }

    function formatTime(time) {
        const rawTime = (time || '').toString().trim();
        if (!rawTime) return '-';

        const normalizedTime = rawTime.length === 5 ? rawTime + ':00' : rawTime;
        const parsed = new Date('1970-01-01T' + normalizedTime);
        if (!Number.isNaN(parsed.getTime())) {
            return parsed.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
        }

        return rawTime;
    }

    function getRowDataFromElement(element) {
        const row = element ? element.closest('tr') : null;
        if (!row) {
            return { name: '', service: '', date: '', time: '' };
        }

        const name = row.querySelector('.student-name')?.textContent?.trim() || '';
        const service = row.cells?.[3]?.textContent?.trim() || '';
        const dateNode = row.cells?.[4]?.querySelector('div');
        const timeNode = row.cells?.[4]?.querySelectorAll('div')?.[1];
        const date = dateNode?.textContent?.trim() || '';
        const time = timeNode?.textContent?.trim() || '';

        return { name, service, date, time };
    }

    function openInfoModal(triggerOrName, service, date, time, reason, email, remarks) {
        let payload = {
            name: triggerOrName,
            service,
            date,
            time,
            reason,
            remarks,
            clinicalFindings: '',
            email,
            status: '',
            id: '',
            aptId: '',
            studentNumber: '',
            contact: '',
            program: '',
            photoUrl: '',
            type: '',
            submittedAt: '',
            approvedAt: '',
            updatedAt: '',
            consultation: null,
            inventoryDispensing: null,
            showReviewActions: false,
            showConsultAction: false,
            consultUrl: '',
            consultLocked: false
        };

        if (triggerOrName && typeof triggerOrName === 'object' && triggerOrName.dataset) {
            const row = triggerOrName.closest?.('[data-appointment-row]') || null;
            const rowData = row?.dataset || {};
            let consultation = null;
            let inventoryDispensing = null;
            try {
                inventoryDispensing = JSON.parse(triggerOrName.dataset.inventoryDispensing || rowData.viewInventoryDispensing || 'null');
            } catch (error) { /* Keep older rows usable without dispensing metadata. */ }
            try {
                const rawConsultation = triggerOrName.dataset.consultation || rowData.viewConsultation || '';
                consultation = rawConsultation ? JSON.parse(rawConsultation) : null;
            } catch (error) {
                consultation = null;
            }
            payload = {
                name: triggerOrName.dataset.name || rowData.viewName || '',
                service: triggerOrName.dataset.service || rowData.viewService || '',
                date: triggerOrName.dataset.date || rowData.viewDate || '',
                time: triggerOrName.dataset.time || rowData.viewTime || '',
                reason: triggerOrName.dataset.reason || rowData.viewReason || '',
                remarks: triggerOrName.dataset.remarks || rowData.viewRemarks || '',
                clinicalFindings: triggerOrName.dataset.clinicalFindings || rowData.viewClinicalFindings || '',
                email: triggerOrName.dataset.email || rowData.viewEmail || '',
                status: triggerOrName.dataset.status || triggerOrName.dataset.viewStatus || rowData.viewStatus || '',
                id: triggerOrName.dataset.appointmentId || rowData.appointmentId || '',
                aptId: triggerOrName.dataset.aptId || rowData.viewAptId || '',
                studentNumber: triggerOrName.dataset.studentNumber || rowData.viewStudentNumber || '',
                idNumberLabel: triggerOrName.dataset.idNumberLabel || rowData.viewIdNumberLabel || 'ID Number',
                contact: triggerOrName.dataset.contact || rowData.viewContact || '',
                program: triggerOrName.dataset.program || rowData.viewProgram || '',
                photoUrl: triggerOrName.dataset.photoUrl || rowData.viewPhotoUrl || '',
                type: triggerOrName.dataset.type || rowData.viewType || '',
                submittedAt: triggerOrName.dataset.submittedAt || triggerOrName.dataset.created || rowData.viewCreated || '',
                approvedAt: triggerOrName.dataset.approvedAt || rowData.viewApprovedAt || '',
                updatedAt: triggerOrName.dataset.updated || rowData.viewUpdated || '',
                consultation,
                inventoryDispensing,
                showReviewActions: triggerOrName.dataset.showReviewActions === '1',
                showConsultAction: triggerOrName.dataset.showConsultAction === '1',
                consultUrl: triggerOrName.dataset.consultUrl || '',
                consultLocked: triggerOrName.dataset.consultLocked === '1'
            };
        }

        const safeOrNA = (value) => {
            const text = safeText(value);
            return text === '-' ? 'N/A' : text;
        };
        const dateText = safeOrNA(payload.date ? formatDateLong(payload.date) : '');
        const timeText = safeOrNA(payload.time ? formatTime(payload.time) : '');
        const appointmentId = safeOrNA(payload.aptId);

        document.getElementById('mAppointmentId').innerText = appointmentId;
        const avatar = document.getElementById('mAvatar');
        if (avatar) {
            const initials = getNameInitials(payload.name);
            avatar.innerHTML = '';
            avatar.classList.toggle('has-photo', Boolean(payload.photoUrl));

            if (payload.photoUrl) {
                const photo = document.createElement('img');
                photo.src = payload.photoUrl;
                photo.alt = safeOrNA(payload.name) + ' 2x2 photo';
                photo.addEventListener('error', function () {
                    avatar.classList.remove('has-photo');
                    avatar.innerHTML = '';
                    avatar.textContent = initials;
                }, { once: true });
                avatar.appendChild(photo);
            } else {
                avatar.textContent = initials;
            }
        }
        document.getElementById('mName').innerText = safeOrNA(payload.name);
        document.getElementById('mService').innerText = safeOrNA(payload.service);
        document.getElementById('mDate').innerText = dateText;
        document.getElementById('mTime').innerText = timeText;
        document.getElementById('mReason').innerText = safeOrNA(
            (String(payload.status).toLowerCase() === 'completed' ? payload.consultation?.reason : '') || payload.reason
        );
        document.getElementById('mRemarks').innerText = safeOrNA(payload.remarks);
        document.getElementById('mClinicalFindings').innerText = safeOrNA(payload.clinicalFindings);
        document.getElementById('mEmail').innerText = safeOrNA(payload.email);
        document.getElementById('mContact').innerText = safeOrNA(payload.contact);
        document.getElementById('mStudentId').innerText = (payload.idNumberLabel || 'ID Number') + ': ' + safeOrNA(payload.studentNumber);
        document.getElementById('mProgram').innerText = 'Program: ' + safeOrNA(payload.program);
        document.getElementById('mCreated').innerText = safeOrNA(payload.submittedAt);
        const statusEl = document.getElementById('mStatus');
        const normalizedStatus = safeText(payload.status);
        const statusText = normalizedStatus === '-' ? 'N/A' : normalizedStatus;
        const statusKey = statusText.toLowerCase();
        const remarksBlock = document.getElementById('appointmentRemarksBlock');
        const outcomeRemarksLabels = {
            rejected: 'Reason for Rejection',
            cancelled: 'Cancellation Details',
            canceled: 'Cancellation Details',
            missed: 'Missed Appointment Reason',
            rescheduled: 'Rescheduling Reason'
        };
        const outcomeRemarksLabel = outcomeRemarksLabels[statusKey];
        remarksBlock.hidden = (statusKey !== 'completed' && !outcomeRemarksLabel)
            || safeText(payload.remarks) === '-';
        document.getElementById('mRemarksLabel').innerText = outcomeRemarksLabel || 'Appointment Remarks';

        const statusAtLabels = {
            approved: 'Approved At',
            scheduled: 'Scheduled At',
            rejected: 'Rejected At',
            cancelled: 'Cancelled At',
            canceled: 'Cancelled At',
            completed: 'Completed At',
            rescheduled: 'Rescheduled At',
            expired: 'Expired At',
            missed: 'Missed At'
        };
        const statusAtRow = document.getElementById('mStatusAtRow');
        const statusAtLabel = document.getElementById('mStatusAtLabel');
        const statusAtValue = statusKey === 'approved' ? payload.approvedAt : payload.updatedAt;
        statusAtRow.hidden = !statusKey || statusKey === 'pending' || statusKey === 'n/a';
        statusAtLabel.innerText = statusAtLabels[statusKey] || 'Status Updated At';
        document.getElementById('mApprovedAt').innerText = safeOrNA(statusAtValue);
        document.getElementById('mStatusText').innerText = statusText;
        document.getElementById('mStatusInline').innerText = statusText;
        statusEl.className = 'modal-status-badge ' + normalizedStatus.toLowerCase().replace(/\s+/g, '-');
        statusEl.classList.add('appointment-detail-status');

        const isCompleted = statusText.toLowerCase() === 'completed';
        const clinicalFindingsPanel = document.getElementById('appointmentClinicalFindings');
        const clinicalFindings = safeText(payload.clinicalFindings);
        clinicalFindingsPanel.hidden = !isCompleted || clinicalFindings === '-' || clinicalFindings === '';

        const consultation = isCompleted ? payload.consultation : null;
        const renderRows = (containerId, entries) => {
            const container = document.getElementById(containerId);
            container.replaceChildren();
            (Array.isArray(entries) ? entries : []).forEach((entry) => {
                const labelText = safeText(entry?.label);
                const valueText = safeText(entry?.value);
                if (labelText === '-' || valueText === '-') return;

                const row = document.createElement('div');
                row.className = 'appointment-consultation-row';
                const label = document.createElement('span');
                label.textContent = labelText;
                const value = document.createElement('strong');
                value.textContent = valueText;
                row.append(label, value);
                container.appendChild(row);
            });
            return container.childElementCount;
        };

        const details = consultation?.details || [];
        const vitals = consultation?.showVitals ? (consultation?.vitals || []) : [];
        const medicines = Array.isArray(consultation?.medicines)
            ? consultation.medicines.map((medicine) => ({ label: 'Medicine', value: medicine }))
            : [];
        const supplies = Array.isArray(consultation?.supplies)
            ? consultation.supplies.map((supply) => ({ label: 'Supply', value: supply }))
            : [];
        if (Array.isArray(payload.inventoryDispensing?.medicines)) {
            medicines.push(...payload.inventoryDispensing.medicines.map(value => ({ label: 'Medicine (Inventory)', value })));
        }
        if (Array.isArray(payload.inventoryDispensing?.supplies)) {
            supplies.push(...payload.inventoryDispensing.supplies.map(value => ({ label: 'Supply (Inventory)', value })));
        }
        document.getElementById('consultationDetailsGroup').hidden = renderRows('mConsultationDetails', details) === 0;
        document.getElementById('consultationVitalsGroup').hidden = renderRows('mConsultationVitals', vitals) === 0;
        document.getElementById('consultationMedicinesGroup').hidden = renderRows('mConsultationMedicines', medicines) === 0;
        document.getElementById('consultationSuppliesGroup').hidden = renderRows('mConsultationSupplies', supplies) === 0;
        document.getElementById('consultationClearancesGroup').hidden = renderRows('mConsultationClearances', consultation?.clearances) === 0;
        document.getElementById('consultationReferralsGroup').hidden = renderRows('mConsultationReferrals', consultation?.referrals) === 0;

        const detailActions = document.getElementById('appointmentDetailActions');
        const approveAction = document.getElementById('mApproveAction');
        const rejectAction = document.getElementById('mRejectAction');
        const rescheduleAction = document.getElementById('mRescheduleAction');
        const consultAction = document.getElementById('mConsultAction');
        const normalizedStatusKey = statusText.toLowerCase();
        const shouldShowReviewActions = payload.showReviewActions || normalizedStatusKey === 'pending';
        const shouldShowConsultAction = payload.showConsultAction && ['approved', 'scheduled'].includes(normalizedStatusKey);
        const actionPayload = {
            id: payload.id,
            aptId: payload.aptId,
            name: payload.name,
            service: payload.service,
            date: payload.date,
            time: payload.time,
            reason: payload.reason,
            remarks: payload.remarks,
            email: payload.email,
            contact: payload.contact,
            studentNumber: payload.studentNumber,
            idNumberLabel: payload.idNumberLabel || 'ID Number',
            program: payload.program,
            type: payload.type,
            created: payload.submittedAt,
            updated: payload.approvedAt
        };

        [approveAction, rejectAction, rescheduleAction].filter(Boolean).forEach((action) => {
            Object.entries(actionPayload).forEach(([key, value]) => {
                action.dataset[key] = value ?? '';
            });
        });

        if (approveAction) {
            approveAction.href = appointmentsBaseUrl + '/' + payload.id + '/Approved';
            approveAction.hidden = !shouldShowReviewActions;
        }
        if (rejectAction) {
            rejectAction.href = appointmentsBaseUrl + '/' + payload.id + '/Rejected';
            rejectAction.hidden = !shouldShowReviewActions;
        }
        if (rescheduleAction) {
            rescheduleAction.hidden = !shouldShowReviewActions;
        }
        if (consultAction) {
            consultAction.hidden = !shouldShowConsultAction;
            consultAction.classList.toggle('is-disabled', payload.consultLocked);
            consultAction.setAttribute('aria-disabled', payload.consultLocked ? 'true' : 'false');
            consultAction.href = payload.consultLocked ? '#' : (payload.consultUrl || '#');
            consultAction.title = payload.consultLocked
                ? 'Consultation opens 10 minutes before the scheduled time.'
                : 'Open consultation form';
        }
        if (detailActions) {
            detailActions.hidden = !(shouldShowReviewActions || shouldShowConsultAction);
        }

        document.getElementById('infoModal').style.display = 'flex';
    }

    function closeInfoModal() {
        document.getElementById('infoModal').style.display = 'none';
    }

    function openAppointmentQueueModal(modalId) {
        const modal = document.getElementById(modalId);
        if (!modal) return;
        modal.style.display = 'flex';
        const search = modal.querySelector('[data-queue-search]');
        window.setTimeout(() => search?.focus(), 80);
    }

    function closeAppointmentQueueModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) modal.style.display = 'none';
    }

    function openAppointmentFromQueue(trigger) {
        openInfoModal(trigger);
    }

    function initializeAppointmentQueue(modal) {
        if (!modal || modal.dataset.queueReady === '1') return;

        const search = modal.querySelector('[data-queue-search]');
        const records = Array.from(modal.querySelectorAll('[data-queue-record]'));
        const searchEmpty = modal.querySelector('[data-queue-search-empty]');
        const pagination = modal.querySelector('[data-queue-pagination]');
        const summary = modal.querySelector('[data-queue-summary]');
        const previous = modal.querySelector('[data-queue-prev]');
        const current = modal.querySelector('[data-queue-current]');
        const next = modal.querySelector('[data-queue-next]');
        const pageSizeSelect = modal.querySelector('[data-queue-page-size]');
        const pageSizeShell = modal.querySelector('[data-queue-page-size-shell]');
        const pageSizeTrigger = modal.querySelector('[data-queue-page-size-trigger]');
        const pageSizeLabel = modal.querySelector('[data-queue-page-size-label]');
        const pageSizeOptions = Array.from(modal.querySelectorAll('[data-queue-page-size-option]'));
        let page = 1;

        const syncPageSizePicker = function () {
            if (!pageSizeSelect) return;
            const selected = pageSizeOptions.find((option) => option.dataset.value === pageSizeSelect.value);
            if (pageSizeLabel) {
                pageSizeLabel.textContent = selected?.textContent?.trim() || pageSizeSelect.selectedOptions?.[0]?.textContent || '5 per page';
            }
            pageSizeOptions.forEach((option) => {
                const isSelected = option.dataset.value === pageSizeSelect.value;
                option.classList.toggle('is-selected', isSelected);
                option.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            });
        };

        const render = function () {
            const term = (search?.value || '').trim().toLowerCase();
            const matches = records.filter((record) => (record.dataset.searchText || '').includes(term));
            const requestedSize = pageSizeSelect?.value || '5';
            const pageSize = requestedSize === 'all' ? Math.max(matches.length, 1) : Math.max(parseInt(requestedSize, 10) || 5, 1);
            const pages = Math.max(Math.ceil(matches.length / pageSize), 1);
            page = Math.min(Math.max(page, 1), pages);
            const start = (page - 1) * pageSize;
            const end = Math.min(start + pageSize, matches.length);

            records.forEach((record) => {
                record.style.display = 'none';
            });
            matches.slice(start, end).forEach((record) => {
                record.style.display = 'grid';
            });

            if (searchEmpty) searchEmpty.style.display = term && matches.length === 0 ? 'block' : 'none';
            if (summary) summary.textContent = matches.length ? `Showing ${start + 1}-${end} of ${matches.length}` : 'Showing 0-0 of 0';
            if (current) current.textContent = page;
            if (previous) previous.disabled = page <= 1;
            if (next) next.disabled = page >= pages;
            if (pagination) pagination.classList.toggle('has-records', records.length > 0);
            syncPageSizePicker();
        };

        search?.addEventListener('input', () => {
            page = 1;
            render();
        });
        pageSizeSelect?.addEventListener('change', () => {
            page = 1;
            render();
        });
        pageSizeTrigger?.addEventListener('click', (event) => {
            event.stopPropagation();
            const isOpen = !pageSizeShell?.classList.contains('is-open');
            pageSizeShell?.classList.toggle('is-open', isOpen);
            pageSizeTrigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
        pageSizeOptions.forEach((option) => {
            option.addEventListener('click', (event) => {
                event.stopPropagation();
                if (pageSizeSelect) {
                    pageSizeSelect.value = option.dataset.value || '5';
                    pageSizeSelect.dispatchEvent(new Event('change', { bubbles: true }));
                }
                pageSizeShell?.classList.remove('is-open');
                pageSizeTrigger?.setAttribute('aria-expanded', 'false');
            });
        });
        previous?.addEventListener('click', () => {
            page -= 1;
            render();
        });
        next?.addEventListener('click', () => {
            page += 1;
            render();
        });
        modal.addEventListener('click', (event) => {
            if (!pageSizeShell?.contains(event.target)) {
                pageSizeShell?.classList.remove('is-open');
                pageSizeTrigger?.setAttribute('aria-expanded', 'false');
            }
        });

        modal.dataset.queueReady = '1';
        render();
    }

    function openStatusActionModal(trigger) {
        const fallback = getRowDataFromElement(trigger);
        const row = trigger?.closest?.('[data-appointment-row]') || null;
        const rowData = row?.dataset || {};
        const href = trigger?.getAttribute?.('href') || '';
        const matches = href.match(/\/appointments\/(\d+)\/([^/?#]+)/i);
        const decodedStatus = matches ? decodeURIComponent(matches[2]) : '';
        const statusTarget = trigger?.dataset?.statusTarget || decodedStatus || (href.includes('/Approved') ? 'Approved' : 'Cancelled');
        const id = trigger?.dataset?.id || (matches ? matches[1] : '');
        if (!id) return;

        const actionUrl = id ? (appointmentsBaseUrl + '/' + id + '/' + encodeURIComponent(statusTarget)) : href;
        const name = trigger?.dataset?.name || rowData.viewName || fallback.name;
        const service = trigger?.dataset?.service || rowData.viewService || fallback.service;
        const date = trigger?.dataset?.date || rowData.viewDate || fallback.date;
        const time = trigger?.dataset?.time || rowData.viewTime || fallback.time;
        const appointmentId = trigger?.dataset?.aptId || rowData.viewAptId || 'N/A';
        const normalizedTarget = statusTarget.toLowerCase();
        const isApprove = normalizedTarget === 'approved';
        const isMissed = normalizedTarget.includes('missed');

        document.getElementById('statusActionTitle').innerText = isApprove
            ? 'Approve Appointment'
            : (isMissed ? 'Mark Appointment as Missed' : 'Reject Appointment');
        document.getElementById('sAppointmentId').innerText = appointmentId || 'N/A';
        document.getElementById('sName').innerText = safeText(name);
        document.getElementById('sService').innerText = safeText(service);
        document.getElementById('sSchedule').innerText = formatSchedule(date, time);

        const summary = document.getElementById('statusActionSummary');
        const approvePrompt = document.getElementById('statusApprovePrompt');
        const reasonGroup = document.getElementById('statusReasonGroup');
        const presetReasonGroup = document.getElementById('statusPresetReasonGroup');
        const reasonSelect = document.getElementById('sApprovalReason');
        const reasonDropdown = document.getElementById('sApprovalReasonDropdown');
        const messageGroup = document.getElementById('statusMessageGroup');
        const messageLabel = document.getElementById('statusMessageLabel');
        const reasonError = document.getElementById('statusReasonError');
        const decisionMessage = document.getElementById('sApprovalMessage');
        const isRejection = !isApprove && !isMissed;

        if (summary) summary.hidden = !isApprove;
        if (approvePrompt) approvePrompt.hidden = !isApprove;
        if (reasonGroup) reasonGroup.hidden = isApprove;
        if (reasonError) reasonError.hidden = true;
        if (reasonSelect) {
            reasonSelect.closeReasonDropdown?.();
            reasonSelect.value = '';
            reasonSelect.required = isRejection;
            reasonSelect.refreshReasonDropdown?.();
        }
        if (presetReasonGroup) presetReasonGroup.hidden = !isRejection;
        if (reasonDropdown) reasonDropdown.hidden = !isRejection;
        if (decisionMessage) {
            decisionMessage.value = '';
            decisionMessage.placeholder = isMissed
                ? 'Enter why this appointment is being marked as missed.'
                : 'Enter additional details.';
            decisionMessage.required = isMissed;
        }
        if (messageLabel) messageLabel.textContent = isMissed ? 'Missed Appointment Reason' : 'Additional Details';
        if (messageGroup) messageGroup.hidden = !isMissed;

        const syncReasonFields = () => {
            const needsOtherDetails = isRejection && reasonSelect?.value === 'other';
            if (messageGroup) messageGroup.hidden = !isMissed && !needsOtherDetails;
            if (decisionMessage) decisionMessage.required = isMissed || needsOtherDetails;
            if (reasonError) reasonError.hidden = true;
        };
        if (reasonSelect) reasonSelect.onchange = syncReasonFields;
        if (decisionMessage) decisionMessage.oninput = () => {
            if (reasonError) reasonError.hidden = true;
        };

        const confirmBtn = document.getElementById('statusActionConfirm');
        confirmBtn.href = actionUrl;
        confirmBtn.dataset.loaderMessage = isApprove
            ? 'Approving Appointment'
            : (isMissed ? 'Updating Missed Status' : 'Rejecting Appointment');
        confirmBtn.dataset.loaderDetail = isApprove
            ? 'Saving the approval and updating the appointment status.'
            : (isMissed
                ? 'Saving the attendance status and reason for this appointment.'
                : 'Saving the rejection reason and updating the appointment status.');
        confirmBtn.onclick = function (event) {
            const selectedReason = reasonSelect?.value || '';
            const otherDetails = (decisionMessage?.value || '').trim();
            const message = isRejection
                ? (selectedReason === 'other' ? (otherDetails ? 'Other: ' + otherDetails : '') : selectedReason)
                : (isMissed ? otherDetails : '');
            if ((isRejection && (!selectedReason || (selectedReason === 'other' && !otherDetails))) || (isMissed && !message)) {
                event.preventDefault();
                if (reasonError) reasonError.hidden = false;
                reasonError.textContent = isRejection && !selectedReason
                    ? 'Please select a reason for rejection.'
                    : (isRejection ? 'Please enter the reason for rejection.' : 'Please enter a reason for marking this appointment as missed.');
                if (isRejection && !selectedReason) reasonSelect?.focus();
                else decisionMessage?.focus();
                return false;
            }

            const params = new URLSearchParams();
            if (message) params.append('message', message);
            confirmBtn.href = params.toString()
                ? actionUrl + (actionUrl.includes('?') ? '&' : '?') + params.toString()
                : actionUrl;
            return true;
        };
        const confirmText = isApprove
            ? 'Confirm Approval'
            : (isMissed ? 'Confirm Missed Status' : 'Confirm Rejection');
        const confirmIcon = isApprove
            ? '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>'
            : (isMissed
                ? '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"/><path d="M12 7v5l3 2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
                : '<svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>');
        confirmBtn.innerHTML = confirmIcon + '<span>' + confirmText + '</span>';
        confirmBtn.className = 'dialog-btn ' + (isApprove ? 'dialog-btn-approve' : (isMissed ? 'dialog-btn-warning' : 'dialog-btn-reject'));

        document.getElementById('statusActionModal').style.display = 'flex';
    }

    function closeStatusActionModal() {
        document.getElementById('statusActionModal').style.display = 'none';
    }

    function openRescheduleModal(triggerOrId, currentDate, currentTime) {
        const form = document.getElementById('rescheduleForm');
        let id = '';
        let date = currentDate || '';
        let time = currentTime || '';
        let name = '';
        let service = '';
        let rowData = {};

        if (triggerOrId && typeof triggerOrId === 'object' && triggerOrId.dataset) {
            const row = triggerOrId.closest?.('[data-appointment-row]');
            rowData = row?.dataset || {};
            id = triggerOrId.dataset.id || '';
            name = triggerOrId.dataset.name || rowData.viewName || '';
            service = triggerOrId.dataset.service || rowData.viewService || '';
            date = triggerOrId.dataset.date || rowData.viewDate || '';
            time = triggerOrId.dataset.time || rowData.viewTime || '';

            if (!id) {
                const fallback = getRowDataFromElement(triggerOrId);
                name = name || fallback.name;
                service = service || fallback.service;
                date = date || fallback.date;
                time = time || fallback.time;

                const href = triggerOrId.closest('td')?.querySelector('a.btn-approve')?.getAttribute('href') || '';
                const matches = href.match(/\/appointments\/(\d+)\/Approved/i);
                id = matches ? matches[1] : '';
            }
        } else {
            id = (triggerOrId ?? '').toString();
            const lookupTrigger = document.querySelector('a.btn-approve[href$="/' + id + '/Approved"]');
            const row = lookupTrigger?.closest?.('[data-appointment-row]');
            rowData = row?.dataset || {};
            const fallback = getRowDataFromElement(lookupTrigger);
            name = rowData.viewName || fallback.name;
            service = rowData.viewService || fallback.service;
            date = date || fallback.date;
            time = time || fallback.time;
        }

        if (!id) {
            return;
        }

        form.action = appointmentsBaseUrl + '/' + id + '/reschedule';
        const appointmentId = triggerOrId?.dataset?.aptId || rowData.viewAptId || 'N/A';

        document.getElementById('rAppointmentId').innerText = appointmentId || 'N/A';
        document.getElementById('rDate').value = date;
        document.getElementById('rTime').value = (time || '').toString().slice(0, 5);
        const reasonType = document.getElementById('rReasonType');
        const otherReasonGroup = document.getElementById('rescheduleOtherReasonGroup');
        const otherReason = document.getElementById('rReasonOther');
        const storedReason = document.getElementById('rReason');
        reasonType.value = '';
        reasonType.closeReasonDropdown?.();
        reasonType.refreshReasonDropdown?.();
        otherReason.value = '';
        storedReason.value = '';
        const syncRescheduleReason = () => {
            const isOther = reasonType.value === 'other';
            otherReasonGroup.hidden = !isOther;
            otherReason.required = isOther;
            storedReason.value = isOther
                ? (otherReason.value.trim() ? 'Other: ' + otherReason.value.trim() : '')
                : reasonType.value;
        };
        reasonType.onchange = syncRescheduleReason;
        otherReason.oninput = syncRescheduleReason;
        form.onsubmit = syncRescheduleReason;
        syncRescheduleReason();
        document.getElementById('rDate').setAttribute('min', new Date().toISOString().slice(0, 10));
        document.getElementById('rescheduleModal').style.display = 'flex';
    }

    function closeRescheduleModal() {
        document.getElementById('rescheduleModal').style.display = 'none';
    }

    document.addEventListener('click', function(event) {
        const infoModal = document.getElementById('infoModal');
        const statusModal = document.getElementById('statusActionModal');
        const rescheduleModal = document.getElementById('rescheduleModal');
        const queueModal = event.target.closest('[data-appointment-queue-backdrop]');

        if (event.target === queueModal) {
            closeAppointmentQueueModal(queueModal.id);
        }
        if (event.target === infoModal) {
            closeInfoModal();
        }
        if (event.target === statusModal) {
            closeStatusActionModal();
        }
        if (event.target === rescheduleModal) {
            closeRescheduleModal();
        }
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            const openReasonDropdown = document.querySelector('.appointment-reason-dropdown.is-open');
            if (openReasonDropdown) {
                const reasonMenu = openReasonDropdown.querySelector('.appointment-reason-dropdown-menu');
                const reasonToggle = openReasonDropdown.querySelector('.appointment-reason-dropdown-toggle');
                if (reasonMenu && reasonToggle) {
                    reasonMenu.hidden = true;
                    reasonToggle.setAttribute('aria-expanded', 'false');
                    openReasonDropdown.classList.remove('is-open');
                    reasonToggle.focus();
                    event.preventDefault();
                    return;
                }
            }

            const rescheduleModal = document.getElementById('rescheduleModal');
            const statusModal = document.getElementById('statusActionModal');
            const infoModal = document.getElementById('infoModal');
            const visibleQueue = Array.from(document.querySelectorAll('.appointment-queue-modal'))
                .reverse()
                .find((modal) => modal.style.display === 'flex');

            if (rescheduleModal?.style.display === 'flex') {
                closeRescheduleModal();
            } else if (statusModal?.style.display === 'flex') {
                closeStatusActionModal();
            } else if (infoModal?.style.display === 'flex') {
                closeInfoModal();
            } else if (visibleQueue) {
                closeAppointmentQueueModal(visibleQueue.id);
            }
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('[data-appointment-open-queue]').forEach((button) => {
            button.addEventListener('click', function() {
                openAppointmentQueueModal(this.dataset.appointmentOpenQueue);
            });
        });
        document.querySelectorAll('[data-appointment-close-queue]').forEach((button) => {
            button.addEventListener('click', function() {
                closeAppointmentQueueModal(this.dataset.appointmentCloseQueue);
            });
        });
        document.getElementById('apptTable')?.addEventListener('click', function(event) {
            const button = event.target.closest('[data-appointment-open-info]');
            if (button) {
                openInfoModal(button);
                return;
            }
            const row = event.target.closest('[data-appointment-row].appointment-row-clickable');
            if (row && !event.target.closest('a, button, input, select, textarea, label')) {
                openInfoModal(row);
            }
        });
        document.querySelectorAll('[data-appointment-open-from-queue]').forEach((button) => {
            button.addEventListener('click', function() {
                openAppointmentFromQueue(this);
            });
        });
        document.querySelectorAll('[data-appointment-close-info]').forEach((button) => {
            button.addEventListener('click', closeInfoModal);
        });
        document.querySelectorAll('[data-appointment-close-status]').forEach((button) => {
            button.addEventListener('click', closeStatusActionModal);
        });
        document.querySelectorAll('[data-appointment-close-reschedule]').forEach((button) => {
            button.addEventListener('click', closeRescheduleModal);
        });

        initializeAppointmentReasonDropdown('sApprovalReason', 'sApprovalReasonDropdown', 'sApprovalReasonToggle', 'sApprovalReasonMenu');
        initializeAppointmentReasonDropdown('rReasonType', 'rReasonTypeDropdown', 'rReasonTypeToggle', 'rReasonTypeMenu');
        document.querySelectorAll('.appointment-queue-modal').forEach(initializeAppointmentQueue);

        const consultAction = document.getElementById('mConsultAction');
        consultAction?.addEventListener('click', function (event) {
            if (this.classList.contains('is-disabled')) {
                event.preventDefault();
            }
        });

        const liveFeedNode = document.getElementById('adminLiveAlertFeedUrl');
        let appointmentsLivePollTimer = null;

        const initAppointmentsSummaryLiveSync = function () {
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

            const isAppointmentNotification = function (notification) {
                const id = (notification && notification.id ? String(notification.id) : '').trim();
                return id.startsWith('appointment-pending:');
            };

            const hydrateKnownIds = function (payload) {
                const notifications = Array.isArray(payload && payload.notifications) ? payload.notifications : [];
                knownNotificationIds = new Set(
                    notifications
                        .filter(isAppointmentNotification)
                        .map(function (notification) {
                            return String(notification.id);
                        })
                );
            };

            const pullFeed = function () {
                if (document.hidden) {
                    return;
                }

                fetch(feedUrl, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    credentials: 'same-origin'
                })
                    .then(function (response) {
                        if (!response.ok) {
                            throw new Error('Failed to fetch live appointment updates.');
                        }
                        return response.json();
                    })
                    .then(function (payload) {
                        const notifications = Array.isArray(payload && payload.notifications) ? payload.notifications : [];
                        const appointmentNotifications = notifications.filter(isAppointmentNotification);
                        const hasNewAppointment = appointmentNotifications.some(function (notification) {
                            return !knownNotificationIds.has(String(notification.id));
                        });

                        if (hasNewAppointment) {
                            window.location.reload();
                            return;
                        }

                        hydrateKnownIds(payload);
                    })
                    .catch(function () {
                        // Keep the page usable even if polling fails.
                    });
            };

            fetch(feedUrl, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                credentials: 'same-origin'
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Failed to initialize live appointment updates.');
                    }
                    return response.json();
                })
                .then(function (payload) {
                    hydrateKnownIds(payload);
                })
                .catch(function () {
                    knownNotificationIds = new Set();
                });

            appointmentsLivePollTimer = window.setInterval(pullFeed, 10000);
            window.addEventListener('beforeunload', function () {
                if (appointmentsLivePollTimer) {
                    window.clearInterval(appointmentsLivePollTimer);
                }
            }, { once: true });
        };

        initAppointmentsSummaryLiveSync();

        const clearHighlightQueryParam = function(paramName) {
            const url = new URL(window.location.href);
            if (!url.searchParams.has(paramName)) {
                return;
            }
            url.searchParams.delete(paramName);
            window.history.replaceState({}, document.title, url.toString());
        };

        if (highlightedAppointmentId) {
            const highlightedRow = document.querySelector('[data-appointment-row][data-appointment-id="' + highlightedAppointmentId + '"]');
            if (highlightedRow) {
                highlightedRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
                window.setTimeout(function() {
                    highlightedRow.classList.remove('appointment-highlight-row');
                    clearHighlightQueryParam('highlight_appointment');
                }, 5000);
            }
        }

        const searchInput = document.getElementById('searchInput');
        const searchShell = document.getElementById('appointmentsSearchShell');
        const searchToggle = document.getElementById('appointmentsSearchToggle');
        const filterShell = document.getElementById('appointmentsFilterShell');
        const filterToggle = document.getElementById('appointmentsFilterToggle');
        const filterPanel = document.getElementById('appointmentsFilterPanel');
        const periodFilter = document.getElementById('appointmentsPeriodFilter');
        const dateFromFilter = document.getElementById('appointmentsDateFrom');
        const dateToFilter = document.getElementById('appointmentsDateTo');
        const enhancedFilters = [];
        document.querySelectorAll('#appointmentsFilterForm .appointments-filter-field select').forEach(function(select, index) {
            const wrapper = document.createElement('div');
            wrapper.className = 'appointments-ui-select';
            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'appointments-ui-select-trigger';
            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');
            const menu = document.createElement('div');
            menu.className = 'appointments-ui-select-menu';
            menu.id = 'appointmentsFilterOptions' + index;
            menu.setAttribute('role', 'listbox');
            trigger.setAttribute('aria-controls', menu.id);
            Array.from(select.options).forEach(function(item) {
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'appointments-ui-select-option';
                option.setAttribute('role', 'option');
                option.dataset.value = item.value;
                option.textContent = item.textContent;
                option.addEventListener('click', function(event) {
                    event.preventDefault();
                    select.value = item.value;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    closeEnhancedFilters();
                    trigger.focus();
                });
                menu.appendChild(option);
            });
            select.after(wrapper);
            wrapper.append(trigger, menu);
            select.classList.add('is-enhanced');
            function sync() {
                trigger.textContent = select.selectedOptions[0]?.textContent || '';
                menu.querySelectorAll('.appointments-ui-select-option').forEach(function(option) {
                    const selected = option.dataset.value === select.value;
                    option.classList.toggle('is-selected', selected);
                    option.setAttribute('aria-selected', selected ? 'true' : 'false');
                });
            }
            select.addEventListener('change', sync);
            trigger.addEventListener('click', function(event) {
                event.preventDefault();
                const shouldOpen = !wrapper.classList.contains('is-open');
                closeEnhancedFilters();
                setStatusDropdownOpen(false);
                wrapper.classList.toggle('is-open', shouldOpen);
                trigger.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
            });
            trigger.addEventListener('keydown', function(event) {
                if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    trigger.click();
                    if (wrapper.classList.contains('is-open')) menu.querySelector('.is-selected, .appointments-ui-select-option')?.focus();
                }
            });
            menu.addEventListener('keydown', function(event) {
                const options = Array.from(menu.querySelectorAll('.appointments-ui-select-option'));
                const current = options.indexOf(document.activeElement);
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    options[(current + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length]?.focus();
                } else if (event.key === 'Escape') {
                    closeEnhancedFilters();
                    trigger.focus();
                }
            });
            enhancedFilters.push({ wrapper, trigger });
            sync();
        });
        function closeEnhancedFilters() {
            enhancedFilters.forEach(function(filter) {
                filter.wrapper.classList.remove('is-open');
                filter.trigger.setAttribute('aria-expanded', 'false');
            });
        }
        const statusFilter = document.getElementById('appointmentStatusFilter');
        const statusWrap = document.getElementById('appointmentsStatusWrap');
        const statusDisplay = document.getElementById('appointmentsStatusDisplay');
        const statusMenu = document.getElementById('appointmentsStatusMenu');
        const statusOptions = Array.from(document.querySelectorAll('#appointmentsStatusMenu .appointments-status-option'));
        const filterReset = document.getElementById('appointmentsFilterReset');
        const filterClose = document.getElementById('appointmentsFilterClose');
        const appointmentTable = document.getElementById('apptTable');
        const appointmentSearchStatus = document.getElementById('appointmentsSearchStatus');
        const appointmentPagination = document.getElementById('appointmentsTablePagination');
        const appointmentPaginationSummary = document.getElementById('appointmentsPaginationSummary');
        const appointmentPaginationPrevious = document.getElementById('appointmentsPaginationPrevious');
        const appointmentPaginationNext = document.getElementById('appointmentsPaginationNext');
        const appointmentPaginationPages = document.getElementById('appointmentsPaginationPages');
        const appointmentPageSize = document.getElementById('appointmentsPageSize');
        const appointmentPageSizeTrigger = document.getElementById('appointmentsPageSizeTrigger');
        const appointmentPageSizeLabel = document.getElementById('appointmentsPageSizeLabel');
        const appointmentPageSizeOptions = Array.from(document.querySelectorAll('[data-appointments-page-size]'));
        let currentAppointmentPage = @json($summaryPage->currentPage());
        let currentAppointmentPageSize = @json((string) $perPage);
        let appointmentTotalRecords = @json($summaryPage->total());
        let appointmentLastPage = @json($summaryPage->lastPage());
        let appointmentFirstItem = @json($summaryPage->firstItem());
        let appointmentLastItem = @json($summaryPage->lastItem());
        function navigateAppointments(updates) {
            const url = new URL(window.location.href);
            Object.entries(updates).forEach(function([key, value]) {
                if (value === '' || value == null) url.searchParams.delete(key);
                else url.searchParams.set(key, String(value));
            });
            window.location.assign(url.toString());
        }

        function setSearchOpenState(isOpen) {
            if (!searchShell || !searchToggle) {
                return;
            }

            searchShell.classList.toggle('is-open', isOpen);
            searchToggle.classList.toggle('is-open', isOpen);
            searchToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }

        function setFilterOpenState(isOpen) {
            if (!filterShell || !filterToggle || !filterPanel) {
                return;
            }

            filterShell.classList.toggle('is-open', isOpen);
            filterToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            filterPanel.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
        }

        function setStatusDropdownOpen(isOpen) {
            if (!statusWrap || !statusDisplay) {
                return;
            }

            statusWrap.classList.toggle('is-open', isOpen);
            statusDisplay.classList.toggle('is-open', isOpen);
            statusDisplay.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

            if (statusMenu) {
                statusMenu.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
            }
        }

        function syncStatusDisplay() {
            if (!statusFilter || !statusDisplay) {
                return;
            }

            const selectedOption = statusOptions.find(function(option) {
                return (option.dataset.statusValue || '') === statusFilter.value;
            });

            statusDisplay.textContent = selectedOption ? selectedOption.textContent : 'All Statuses';

            statusOptions.forEach(function(option) {
                option.classList.toggle('is-selected', (option.dataset.statusValue || '') === statusFilter.value);
            });
        }

        function appointmentPaginationRange(totalPages) {
            if (totalPages <= 5) {
                return Array.from({ length: totalPages }, function(_, index) { return index + 1; });
            }

            let start = Math.max(1, currentAppointmentPage - 2);
            let end = Math.min(totalPages, start + 4);
            start = Math.max(1, end - 4);

            return Array.from({ length: end - start + 1 }, function(_, index) { return start + index; });
        }

        function syncAppointmentPageSize() {
            const selectedOption = appointmentPageSizeOptions.find(function(option) {
                return (option.dataset.appointmentsPageSize || '') === currentAppointmentPageSize;
            });

            if (appointmentPageSizeLabel) {
                appointmentPageSizeLabel.textContent = selectedOption ? selectedOption.textContent.trim() : '20 per page';
            }

            appointmentPageSizeOptions.forEach(function(option) {
                const isSelected = (option.dataset.appointmentsPageSize || '') === currentAppointmentPageSize;
                option.classList.toggle('is-selected', isSelected);
                option.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            });
        }

        function applyAppointmentFilters() {
            if (appointmentPaginationSummary) {
                if (appointmentTotalRecords === 0) {
                    appointmentPaginationSummary.textContent = 'Showing 0 of 0 records';
                } else {
                    appointmentPaginationSummary.textContent = 'Showing ' + appointmentFirstItem + ' to ' + appointmentLastItem + ' of ' + appointmentTotalRecords + ' records';
                }
            }

            if (appointmentPaginationPrevious) {
                appointmentPaginationPrevious.disabled = currentAppointmentPage <= 1;
            }

            if (appointmentPaginationNext) {
                appointmentPaginationNext.disabled = currentAppointmentPage >= appointmentLastPage;
            }

            if (appointmentPaginationPages) {
                appointmentPaginationPages.replaceChildren();
                appointmentPaginationRange(appointmentLastPage).forEach(function(pageNumber) {
                    const pageButton = document.createElement('button');
                    pageButton.type = 'button';
                    pageButton.className = 'appointments-pagination-btn' + (pageNumber === currentAppointmentPage ? ' is-active' : '');
                    pageButton.textContent = String(pageNumber);
                    pageButton.setAttribute('aria-label', 'Page ' + pageNumber);

                    if (pageNumber === currentAppointmentPage) {
                        pageButton.disabled = true;
                        pageButton.setAttribute('aria-current', 'page');
                    } else {
                        pageButton.addEventListener('click', function() {
                            navigateAppointments({ page: pageNumber });
                        });
                    }

                    appointmentPaginationPages.appendChild(pageButton);
                });
            }

            if (appointmentPagination) {
                appointmentPagination.hidden = appointmentTotalRecords === 0;
            }

            syncAppointmentPageSize();
        }

        if (searchInput && searchInput.value.trim() !== '') {
            setSearchOpenState(true);
        }

        if (searchToggle && searchInput) {
            searchToggle.addEventListener('click', function() {
                const isOpening = !searchShell.classList.contains('is-open');
                setSearchOpenState(isOpening);

                if (isOpening) {
                    setTimeout(function() {
                        searchInput.focus();
                    }, 120);
                } else if (searchInput.value.trim() === '') {
                    searchInput.blur();
                }
            });
        }

        if (searchInput) {
            let searchTimer;
            let searchRequest;
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimer);
                searchRequest?.abort();
                const term = searchInput.value.trim();
                searchTimer = setTimeout(async function() {
                    const url = new URL(window.location.href);
                    if (term) url.searchParams.set('search', term);
                    else url.searchParams.delete('search');
                    url.searchParams.delete('page');
                    const requestUrl = new URL(url);
                    requestUrl.searchParams.set('summary_only', '1');
                    searchRequest = new AbortController();
                    appointmentTable?.setAttribute('aria-busy', 'true');
                    if (appointmentSearchStatus) appointmentSearchStatus.textContent = 'Searching appointments...';
                    try {
                        const response = await fetch(requestUrl, {
                            signal: searchRequest.signal,
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
                            credentials: 'same-origin'
                        });
                        if (!response.ok) throw new Error('Search failed');
                        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                        const nextTable = page.getElementById('apptTable');
                        if (!nextTable || term !== searchInput.value.trim()) throw new Error('Search response is outdated');
                        appointmentTable.querySelector('tbody').replaceWith(nextTable.querySelector('tbody'));
                        appointmentTotalRecords = Number(nextTable.dataset.totalRecords);
                        appointmentLastPage = Number(nextTable.dataset.lastPage);
                        appointmentFirstItem = Number(nextTable.dataset.firstItem);
                        appointmentLastItem = Number(nextTable.dataset.lastItem);
                        currentAppointmentPage = Number(nextTable.dataset.currentPage);
                        document.getElementById('appointmentsTotalCount').textContent = nextTable.dataset.totalAppointments;
                        document.getElementById('appointmentsTotalPeriod').textContent = nextTable.dataset.totalPeriod;
                        document.querySelector('#appointmentsFilterForm input[name="search"]').value = term;
                        applyAppointmentFilters();
                        window.history.replaceState({}, '', url);
                        if (appointmentSearchStatus) appointmentSearchStatus.textContent = appointmentTotalRecords + ' appointments found';
                    } catch (error) {
                        if (error.name !== 'AbortError' && term === searchInput.value.trim() && appointmentSearchStatus) {
                            appointmentSearchStatus.textContent = 'Search failed. Please try again.';
                        }
                    } finally {
                        if (term === searchInput.value.trim()) appointmentTable?.removeAttribute('aria-busy');
                    }
                }, 400);
            });

            searchInput.addEventListener('focus', function() {
                setSearchOpenState(true);
            });
        }

        if (filterToggle) {
            filterToggle.addEventListener('click', function() {
                if (!filterShell) {
                    return;
                }
                setFilterOpenState(!filterShell.classList.contains('is-open'));
            });
        }

        periodFilter?.addEventListener('change', function() {
            const custom = this.value === 'custom';
            [dateFromFilter, dateToFilter].forEach(function(input) {
                if (!input) return;
                input.disabled = !custom;
                input.closest('.appointments-filter-date').hidden = !custom;
            });
        });

        if (statusFilter) {
            statusFilter.addEventListener('change', function() {
                syncStatusDisplay();
            });
        }

        if (statusDisplay) {
            statusDisplay.addEventListener('click', function(event) {
                event.stopPropagation();
                const isOpen = statusWrap ? statusWrap.classList.contains('is-open') : false;
                closeEnhancedFilters();
                setStatusDropdownOpen(!isOpen);
            });
        }

        statusOptions.forEach(function(option) {
            option.addEventListener('click', function() {
                const nextValue = this.dataset.statusValue || '';
                if (statusFilter) {
                    statusFilter.value = nextValue;
                    statusFilter.dispatchEvent(new Event('change', { bubbles: true }));
                }
                setStatusDropdownOpen(false);
            });
        });

        if (filterReset) {
            filterReset.addEventListener('click', function() {
                window.location.assign(window.location.pathname);
            });
        }

        if (filterClose) {
            filterClose.addEventListener('click', function() {
                setFilterOpenState(false);
                setStatusDropdownOpen(false);
            });
        }

        if (appointmentPaginationPrevious) {
            appointmentPaginationPrevious.addEventListener('click', function() {
                if (currentAppointmentPage <= 1) {
                    return;
                }

                navigateAppointments({ page: currentAppointmentPage - 1 });
            });
        }

        if (appointmentPaginationNext) {
            appointmentPaginationNext.addEventListener('click', function() {
                navigateAppointments({ page: currentAppointmentPage + 1 });
            });
        }

        if (appointmentPageSizeTrigger && appointmentPageSize) {
            appointmentPageSizeTrigger.addEventListener('click', function(event) {
                event.stopPropagation();
                const shouldOpen = !appointmentPageSize.classList.contains('is-open');
                appointmentPageSize.classList.toggle('is-open', shouldOpen);
                appointmentPageSizeTrigger.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
            });
        }

        appointmentPageSizeOptions.forEach(function(option) {
            option.addEventListener('click', function(event) {
                event.stopPropagation();
                appointmentPageSize?.classList.remove('is-open');
                appointmentPageSizeTrigger?.setAttribute('aria-expanded', 'false');
                navigateAppointments({ per_page: option.dataset.appointmentsPageSize || '20', page: 1 });
            });
        });

        document.addEventListener('click', function(event) {
            if (filterShell && !filterShell.contains(event.target)) {
                setFilterOpenState(false);
            }

            if (!event.target.closest('.appointments-ui-select')) closeEnhancedFilters();

            if (statusWrap && !statusWrap.contains(event.target)) {
                setStatusDropdownOpen(false);
            }

            if (appointmentPageSize && !appointmentPageSize.contains(event.target)) {
                appointmentPageSize.classList.remove('is-open');
                appointmentPageSizeTrigger?.setAttribute('aria-expanded', 'false');
            }
        });

        syncStatusDisplay();
        applyAppointmentFilters(false);

        const actionMenus = document.querySelectorAll('[data-appointment-action-menu]');
        const closeActionMenus = function(exceptMenu = null) {
            actionMenus.forEach(function(menu) {
                if (exceptMenu && menu === exceptMenu) {
                    return;
                }

                menu.classList.remove('is-open');
                const toggle = menu.querySelector('.appointment-action-menu-toggle');
                if (toggle) {
                    toggle.setAttribute('aria-expanded', 'false');
                }
            });
        };

        actionMenus.forEach(function(menu) {
            const toggle = menu.querySelector('.appointment-action-menu-toggle');
            if (!toggle) {
                return;
            }

            toggle.addEventListener('click', function(event) {
                event.preventDefault();
                event.stopPropagation();

                const shouldOpen = !menu.classList.contains('is-open');
                closeActionMenus(menu);
                menu.classList.toggle('is-open', shouldOpen);
                toggle.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
            });

            menu.querySelectorAll('.appointment-action-menu-item, .appointment-action-menu-state').forEach(function(item) {
                item.addEventListener('click', function() {
                    closeActionMenus();
                });
            });
        });

        document.addEventListener('click', function(event) {
            if (!event.target.closest('[data-appointment-action-menu]')) {
                closeActionMenus();
            }
        });

        document.querySelectorAll('a.btn-approve, a.btn-cancel, a.btn-missed, button.btn-reject').forEach((el) => {
            el.addEventListener('click', function(event) {
                event.preventDefault();
                openStatusActionModal(this);
            });
        });

        document.querySelectorAll('button.btn-reschedule').forEach((el) => {
            if (!el.dataset.name || !el.dataset.service) {
                const fallback = getRowDataFromElement(el);
                el.dataset.name = el.dataset.name || fallback.name;
                el.dataset.service = el.dataset.service || fallback.service;
            }

            el.addEventListener('click', function() {
                openRescheduleModal(this);
            });
        });


        document.querySelectorAll('#infoModal [data-copy-target]').forEach((button) => {
            button.addEventListener('click', function () {
                const target = document.getElementById(button.dataset.copyTarget || '');
                const text = (target?.innerText || '').trim();
                if (!text || text === 'N/A') {
                    return;
                }

                const markCopied = () => {
                    button.classList.add('is-copied');
                    window.setTimeout(() => button.classList.remove('is-copied'), 900);
                };

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(markCopied).catch(() => {});
                    return;
                }

                const tempInput = document.createElement('textarea');
                tempInput.value = text;
                tempInput.setAttribute('readonly', 'readonly');
                tempInput.style.position = 'fixed';
                tempInput.style.left = '-9999px';
                document.body.appendChild(tempInput);
                tempInput.select();
                try {
                    if (document.execCommand('copy')) {
                        markCopied();
                    }
                } catch (error) {
                    // Copy feedback is non-critical.
                } finally {
                    document.body.removeChild(tempInput);
                }
            });
        });
    });
</script>
@endpush
