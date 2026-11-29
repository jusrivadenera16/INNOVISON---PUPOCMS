@extends('layouts.admin')

@section('title', 'Health Forms Report')

@push('styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .health-forms-shell {
        max-width: 1380px;
        margin: 0 auto;
        padding: 22px;
    }
    .health-forms-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 18px;
        margin-bottom: 24px;
    }
    .health-forms-title {
        margin: 0;
        font-size: 30px;
        font-weight: 900;
        color: #111827;
        letter-spacing: -0.03em;
    }
    .health-forms-copy {
        margin: 8px 0 0;
        color: #475569;
        font-size: 14px;
        line-height: 1.6;
        max-width: 720px;
    }
    .health-forms-action {
        min-width: 112px;
        min-height: 50px;
        width: auto !important;
        flex: 0 0 auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-align: center;
        position: relative;
        overflow: hidden;
        gap: 7px;
        padding: 0 22px;
        border: 1px solid #7f1d2d;
        border-radius: 10px;
        background: #7f1d2d;
        color: #ffffff;
        font-size: 14px;
        font-weight: 900;
        text-decoration: none;
        white-space: nowrap;
        box-shadow: 0 0 0 2px rgba(112, 19, 27, 0.09), 0 10px 20px rgba(15, 23, 42, 0.08);
        transition: color .08s ease, border-color .18s ease, background .18s ease, box-shadow .18s ease;
    }

    .health-forms-action::after {
        content: "";
        position: absolute;
        top: -40%;
        left: -130%;
        width: 120%;
        height: 180%;
        background: linear-gradient(115deg, rgba(250, 204, 21, 0) 0%, rgba(250, 204, 21, 0.46) 45%, rgba(250, 204, 21, 0) 100%);
        transform: skewX(-20deg);
        transition: left 1.5s ease;
        pointer-events: none;
        z-index: 0;
    }

    .health-forms-action:hover::after {
        left: 125%;
    }

    .health-forms-action:hover,
    .health-forms-action:focus {
        color: #70131B;
        border-color: #facc15;
        background: #facc15;
        box-shadow: 0 0 0 2px rgba(112, 19, 27, 0.12), 0 12px 28px rgba(15, 23, 42, 0.12);
        outline: none;
    }
    .health-forms-stat-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 24px;
    }
    .health-forms-stat-card {
        background: #ffffff;
        border-radius: 18px;
        padding: 20px 22px;
        box-shadow: 0 14px 30px rgba(15, 23, 42, 0.12);
        border-top: 5px solid #7f1d2d;
    }
    .health-forms-stat-card span {
        display: block;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: #64748b;
    }
    .health-forms-stat-card strong {
        display: block;
        margin-top: 8px;
        font-size: 28px;
        line-height: 1.1;
        font-weight: 900;
        color: #111827;
    }
    .health-forms-layout {
        display: block;
    }
    .health-forms-filter-backdrop {
        position: fixed;
        inset: 0;
        z-index: 1100;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 18px;
        background: rgba(15, 23, 42, 0.52);
        backdrop-filter: blur(7px);
    }
    .health-forms-filter-backdrop.is-open {
        display: flex;
    }
    .health-forms-panel {
        width: min(760px, 96vw);
        background: #ffffff;
        border-radius: 22px;
        padding: 26px 28px;
        box-shadow: 0 24px 70px rgba(15, 23, 42, 0.24), 0 0 0 1px rgba(127, 29, 45, 0.10);
        position: relative;
        animation: healthFormsFilterIn .2s ease;
    }
    @keyframes healthFormsFilterIn {
        from { opacity: 0; transform: translateY(12px) scale(.98); }
        to { opacity: 1; transform: translateY(0) scale(1); }
    }
    .health-forms-panel h3 {
        margin: 0;
        font-size: 22px;
        font-weight: 900;
        color: #111827;
        letter-spacing: -0.02em;
    }
    .health-forms-panel-copy {
        margin: 8px 0 20px;
        color: #4b5563;
        font-size: 13px;
        line-height: 1.55;
    }
    .health-forms-filter-close {
        position: absolute;
        isolation: isolate;
        overflow: hidden;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        top: 22px;
        right: 22px;
        width: 40px;
        min-width: 40px;
        height: 40px;
        min-height: 40px;
        border-radius: 999px;
        border: 1px solid #8f2230;
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
        cursor: pointer;
        box-shadow: 0 8px 18px rgba(77, 13, 23, .24);
        transition: transform .18s ease, background .18s ease, color .18s ease, border-color .18s ease, box-shadow .18s ease;
    }
    .health-forms-filter-close::after {
        content: "";
        position: absolute;
        z-index: 0;
        top: -35%;
        left: -72%;
        width: 48%;
        height: 170%;
        border-radius: 999px;
        background: linear-gradient(120deg, transparent 0%, rgba(255, 244, 180, .18) 34%, rgba(255, 244, 180, .58) 50%, rgba(255, 244, 180, .18) 66%, transparent 100%);
        transform: skewX(-18deg);
        transition: left .48s ease;
        pointer-events: none;
    }
    .health-forms-filter-close svg {
        position: relative;
        z-index: 1;
        width: 18px;
        height: 18px;
        color: currentColor;
        stroke: currentColor;
    }
    .health-forms-filter-close:hover,
    .health-forms-filter-close:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        transform: translateY(-1px);
        box-shadow: 0 10px 22px rgba(250, 204, 21, .22);
        outline: none;
    }
    .health-forms-filter-close:hover::after,
    .health-forms-filter-close:focus-visible::after {
        left: 128%;
    }
    .health-forms-filter-form {
        display: grid;
        grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, 1fr);
        gap: 16px;
        align-items: end;
    }
    .health-forms-field label {
        display: block;
        margin-bottom: 7px;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: #475569;
    }
    .health-forms-field input,
    .health-forms-field select {
        width: 100%;
        height: 46px;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        padding: 0 14px;
        font-size: 14px;
        color: #111827;
        background: #ffffff;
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
        width: 100%;
        min-width: 0;
        z-index: 20;
    }
    .premium-select-button {
        width: 100%;
        min-height: 46px;
        border: 1px solid rgba(112, 19, 27, .22);
        border-radius: 8px;
        background: #ffffff;
        color: #111827;
        padding: 0 44px 0 14px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        font-size: 14px;
        font-weight: 800;
        text-align: left;
        cursor: pointer;
        box-shadow: 0 10px 18px rgba(15, 23, 42, .06);
        transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
    }
    .premium-select-button::after {
        content: "";
        position: absolute;
        right: 16px;
        width: 10px;
        height: 10px;
        border-right: 2px solid #8B0000;
        border-bottom: 2px solid #8B0000;
        transform: rotate(45deg);
        transition: transform .18s ease;
    }
    .premium-select-shell.is-open .premium-select-button {
        border-color: #8B0000;
        box-shadow: 0 0 0 4px rgba(139, 0, 0, .08);
    }
    .premium-select-shell.is-open .premium-select-button::after {
        transform: rotate(225deg);
    }
    .premium-select-menu {
        position: absolute;
        z-index: 40;
        top: calc(100% + 8px);
        left: 0;
        right: 0;
        max-height: 230px;
        overflow-y: auto;
        padding: 8px;
        border: 1px solid rgba(112, 19, 27, .16);
        border-radius: 10px;
        background: #ffffff;
        box-shadow: 0 22px 46px rgba(15, 23, 42, .18);
        display: none;
    }
    .premium-select-shell.is-open .premium-select-menu {
        display: grid;
        gap: 7px;
    }
    .premium-select-option {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        border: 1px solid rgba(148, 163, 184, .20);
        border-radius: 6px;
        background: #f8fafc;
        color: #111827;
        padding: 11px 14px;
        font-size: 13px;
        font-weight: 800;
        text-align: left;
        cursor: pointer;
        transition: background .18s ease, color .18s ease, border-color .18s ease, box-shadow .18s ease;
    }
    .premium-select-option::after {
        content: "";
        position: absolute;
        z-index: 0;
        top: -40%;
        bottom: -40%;
        left: -135%;
        width: 34%;
        opacity: 0;
        background: linear-gradient(105deg, rgba(255,255,255,0) 0%, rgba(255,248,196,.78) 48%, rgba(255,255,255,0) 100%);
        transform: translateX(0) skewX(-18deg);
        pointer-events: none;
    }
    .premium-select-option.is-selected {
        background: #8B0000;
        color: #ffffff;
        border-color: #8B0000;
    }
    .premium-select-option:hover,
    .premium-select-option:focus-visible,
    .premium-select-option.is-selected:hover,
    .premium-select-option.is-selected:focus-visible {
        background: #facc15;
        color: #70131B;
        border-color: #facc15;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .18);
        outline: none;
    }
    .premium-select-option:hover::after,
    .premium-select-option:focus-visible::after {
        animation: healthFormsOptionSweep .85s ease both;
    }
    @keyframes healthFormsOptionSweep {
        0% { opacity: 0; transform: translateX(0) skewX(-18deg); }
        18%, 72% { opacity: .72; }
        100% { opacity: 0; transform: translateX(820%) skewX(-18deg); }
    }
    .health-forms-filter-actions {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
        grid-column: 1 / -1;
    }
    .health-forms-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 44px;
        border-radius: 8px;
        padding: 0 16px;
        text-decoration: none;
        font-weight: 800;
        cursor: pointer;
        border: 1px solid #7f1d2d;
        position: relative;
        overflow: hidden;
        background: #7f1d2d;
        color: #ffffff;
        box-shadow: 0 12px 24px rgba(127, 29, 45, .18);
    }
    .health-forms-btn::after,
    .health-forms-filter-trigger::after {
        content: "";
        position: absolute;
        inset: -40% auto -40% -130%;
        width: 120%;
        background: linear-gradient(115deg, rgba(250, 204, 21, 0) 0%, rgba(255, 247, 181, .58) 45%, rgba(250, 204, 21, 0) 100%);
        transform: skewX(-20deg);
        transition: left 1.5s ease;
        pointer-events: none;
    }
    .health-forms-btn:hover::after,
    .health-forms-filter-trigger:hover::after,
    .health-forms-btn:focus-visible::after,
    .health-forms-filter-trigger:focus-visible::after {
        left: 125%;
    }
    .health-forms-btn:hover,
    .health-forms-btn:focus-visible {
        background: #facc15;
        border-color: #facc15;
        color: #70131B;
        outline: none;
    }
    .health-forms-filter-trigger {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        background: #7f1d2d;
        color: #ffffff;
        border: 1px solid #7f1d2d;
        border-radius: 8px;
        min-width: 112px;
        min-height: 50px;
        padding: 0 24px;
        font-size: 13px;
        font-weight: 900;
        cursor: pointer;
        box-shadow: 0 12px 24px rgba(15, 23, 42, 0.08);
        position: relative;
        overflow: hidden;
    }
    .health-forms-filter-trigger:hover,
    .health-forms-filter-trigger:focus-visible {
        background: #facc15;
        border-color: #facc15;
        color: #70131B;
        outline: none;
    }
    .health-forms-toolbar-icon {
        position: relative;
        z-index: 1;
        width: 18px;
        height: 18px;
        flex: 0 0 18px;
        color: currentColor;
        stroke: currentColor;
    }
    .health-forms-filter-trigger > span,
    .health-forms-action > span {
        position: relative;
        z-index: 1;
    }
    .health-forms-table-wrap {
        background: #ffffff;
        border-radius: 20px;
        padding: 12px 12px 4px;
        box-shadow: 0 14px 30px rgba(15, 23, 42, 0.12);
        overflow-x: auto;
    }
    .health-forms-table {
        width: 100%;
        border-collapse: collapse;
    }
    .health-forms-table th,
    .health-forms-table td {
        padding: 14px 12px;
        border-bottom: 1px solid #e2e8f0;
        font-size: 14px;
        text-align: left;
        color: #111827;
        vertical-align: middle;
    }
    .health-forms-table th {
        font-size: 12px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
    }
    .health-forms-type-link {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #7f1d2d;
        font-weight: 900;
        text-decoration: none;
    }
    .health-forms-type-link::after {
        content: "View records";
        padding: 4px 8px;
        border-radius: 999px;
        background: #fff7ed;
        color: #9a3412;
        font-size: 10px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
        opacity: 0;
        transform: translateX(-4px);
        transition: opacity .18s ease, transform .18s ease;
    }
    .health-forms-table tbody tr:hover .health-forms-type-link::after,
    .health-forms-type-link:focus-visible::after {
        opacity: 1;
        transform: translateX(0);
    }
    .health-forms-table tbody tr:hover td {
        background: #fffafa;
    }
    .health-status-badge {
        display: inline-flex;
        align-items: center;
        padding: 6px 10px;
        border-radius: 999px;
        background: #dcfce7;
        color: #166534;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
    }
    .health-condition-badge {
        display: inline-flex;
        align-items: center;
        padding: 6px 10px;
        border-radius: 999px;
        background: #fef2f2;
        color: #991b1b;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
    }
    .health-condition-badge.none {
        background: #eff6ff;
        color: #1d4ed8;
    }
    .health-condition-badge.pending {
        background: #fff7ed;
        color: #9a3412;
    }
    .health-forms-empty {
        padding: 44px 24px;
        text-align: center;
        color: #64748b;
        font-weight: 700;
    }
    .health-forms-pagination {
        margin-top: 18px;
        padding: 14px 18px;
        border: 1px solid #edf2f7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.06);
    }
    .health-forms-pagination .pagination {
        justify-content: center;
        align-items: center;
        gap: 10px;
        margin: 0;
        flex-wrap: wrap;
    }
    .health-forms-pagination .pagination li {
        margin: 0;
    }
    .health-forms-pagination .pagination a,
    .health-forms-pagination .pagination span {
        min-width: 38px;
        height: 38px;
        padding: 0 12px;
        border-radius: 8px !important;
        border: 1px solid #e2e8f0 !important;
        background: #ffffff !important;
        color: #334155 !important;
        font-size: 12px;
        font-weight: 900;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        box-shadow: none !important;
    }
    .health-forms-pagination .pagination a:hover {
        background: #fff7ed !important;
        border-color: #f8cfd4 !important;
        color: #70131B !important;
        box-shadow: 0 8px 18px rgba(112, 19, 27, 0.12) !important;
    }
    .health-forms-pagination .pagination .active span {
        background: #7f0010 !important;
        border-color: #7f0010 !important;
        color: #ffffff !important;
    }
    .health-forms-pagination .pagination .disabled span {
        opacity: 0.45;
        cursor: not-allowed;
    }
    .health-forms-pagination .pagination svg {
        width: 14px;
        height: 14px;
    }
    html[data-theme="dark"] .health-forms-shell {
        color: #f8fafc;
    }
    html[data-theme="dark"] .health-forms-title,
    html[data-theme="dark"] .health-forms-copy {
        color: #ffffff;
    }
    html[data-theme="dark"] .health-forms-stat-card,
    html[data-theme="dark"] .health-forms-table-wrap,
    html[data-theme="dark"] .health-forms-pagination,
    html[data-theme="dark"] .health-forms-panel {
        background: rgba(15, 23, 42, .96);
        border-color: rgba(250, 204, 21, .16);
        box-shadow: 0 18px 34px rgba(0, 0, 0, .26);
    }
    html[data-theme="dark"] .health-forms-stat-card span,
    html[data-theme="dark"] .health-forms-panel-copy,
    html[data-theme="dark"] .health-forms-field label,
    html[data-theme="dark"] .health-forms-empty {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .health-forms-stat-card strong,
    html[data-theme="dark"] .health-forms-panel h3,
    html[data-theme="dark"] .health-forms-table td {
        color: #ffffff;
    }
    html[data-theme="dark"] .health-forms-table th {
        color: #e5e7eb;
        background: rgba(17, 24, 39, .92);
    }
    html[data-theme="dark"] .health-forms-table th,
    html[data-theme="dark"] .health-forms-table td {
        border-bottom-color: rgba(250, 204, 21, .12);
    }
    html[data-theme="dark"] .health-forms-type-link {
        color: #facc15;
    }
    html[data-theme="dark"] .health-forms-type-link::after {
        background: rgba(250, 204, 21, .12);
        color: #fde68a;
    }
    html[data-theme="dark"] .health-status-badge,
    html[data-theme="dark"] .health-condition-badge,
    html[data-theme="dark"] .health-condition-badge.none,
    html[data-theme="dark"] .health-condition-badge.pending {
        border: 1px solid rgba(250, 204, 21, .20);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .04);
    }
    html[data-theme="dark"] .health-status-badge {
        background: rgba(22, 101, 52, .28);
        color: #bbf7d0;
    }
    html[data-theme="dark"] .health-condition-badge {
        background: rgba(127, 29, 45, .42);
        color: #fecdd3;
    }
    html[data-theme="dark"] .health-condition-badge.none {
        background: rgba(30, 64, 175, .28);
        color: #bfdbfe;
    }
    html[data-theme="dark"] .health-condition-badge.pending {
        background: rgba(146, 64, 14, .30);
        color: #fde68a;
    }
    html[data-theme="dark"] .health-forms-table tbody tr:hover td {
        background: rgba(127, 29, 45, .18);
    }
    html[data-theme="dark"] .health-forms-field input,
    html[data-theme="dark"] .health-forms-field select,
    html[data-theme="dark"] .premium-select-button,
    html[data-theme="dark"] .premium-select-menu,
    html[data-theme="dark"] .premium-select-option,
    html[data-theme="dark"] .health-forms-pagination .pagination a,
    html[data-theme="dark"] .health-forms-pagination .pagination span {
        background: rgba(17, 24, 39, .94) !important;
        border-color: rgba(250, 204, 21, .18) !important;
        color: #ffffff !important;
    }
    html[data-theme="dark"] .premium-select-option:hover,
    html[data-theme="dark"] .premium-select-option:focus-visible,
    html[data-theme="dark"] .premium-select-option.is-selected:hover,
    html[data-theme="dark"] .premium-select-option.is-selected:focus-visible {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #70131B !important;
    }
    html[data-theme="dark"] .health-forms-pagination .pagination .active span {
        background: #7f0010 !important;
        border-color: #facc15 !important;
        color: #ffffff !important;
    }
    html[data-theme="dark"] .premium-select-option.is-selected {
        background: #8B0000 !important;
        border-color: #8B0000 !important;
        color: #ffffff !important;
    }
    @media (max-width: 760px) {
        .health-forms-head {
            flex-direction: column;
        }
        .health-forms-filter-form {
            grid-template-columns: 1fr;
        }
        .health-forms-panel {
            padding: 24px 18px;
        }
    }

    .health-forms-head .health-forms-action,
    .health-forms-head .health-forms-action:visited,
    html[data-theme="dark"] .health-forms-head .health-forms-action,
    html[data-theme="dark"] .health-forms-head .health-forms-action:visited {
        color: #ffffff !important;
        min-width: 112px !important;
        min-height: 50px !important;
        padding: 0 22px !important;
        border-radius: 10px !important;
        font-size: 14px !important;
        font-weight: 900 !important;
    }

    .health-forms-head .health-forms-action span {
        min-width: 0 !important;
        min-height: 0 !important;
        padding: 0 !important;
        border-radius: 0 !important;
        color: inherit !important;
        font-size: inherit !important;
        font-weight: inherit !important;
    }

    .health-forms-head .health-forms-action:hover,
    .health-forms-head .health-forms-action:visited:hover,
    .health-forms-head .health-forms-action:focus-visible,
    html[data-theme="dark"] .health-forms-head .health-forms-action:hover,
    html[data-theme="dark"] .health-forms-head .health-forms-action:visited:hover,
    html[data-theme="dark"] .health-forms-head .health-forms-action:focus-visible {
        color: #70131B !important;
    }

    .health-forms-head .health-forms-action:is(:hover, :focus-visible) > *,
    html[data-theme="dark"] .health-forms-head .health-forms-action:is(:hover, :focus-visible) > * {
        color: #70131B !important;
        stroke: currentColor !important;
    }

    .health-forms-head .health-forms-action > * {
        position: relative;
        z-index: 1;
    }

    @media (prefers-reduced-motion: reduce) {
        .premium-select-option::after,
        .health-forms-filter-close::after {
            animation: none !important;
            transition: none !important;
        }
    }

    .health-forms-stat-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
        gap: 10px !important;
        margin: 0 0 16px !important;
    }

    .health-forms-stat-card {
        position: relative;
        min-height: 118px !important;
        display: grid;
        grid-template-columns: 44px minmax(0, 1fr);
        align-items: center;
        gap: 14px;
        padding: 14px !important;
        border-radius: 12px !important;
        border: 1px solid #e5e7eb !important;
        border-top: 0 !important;
        background: #ffffff !important;
        box-shadow: 0 12px 26px rgba(15, 23, 42, .06) !important;
        overflow: hidden;
        transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }

    .health-forms-stat-card::before {
        content: "";
        width: 44px;
        height: 44px;
        border-radius: 999px;
        grid-column: 1;
        grid-row: 1 / span 2;
        background: #f1f5f9;
        border: 1px solid transparent;
        box-shadow: none;
    }

    .health-forms-stat-card::after {
        content: "";
        position: absolute;
        left: 28px;
        top: 50%;
        width: 18px;
        height: 18px;
        transform: translateY(-50%);
        background: #64748b;
        -webkit-mask: var(--health-forms-stat-icon) center / contain no-repeat;
        mask: var(--health-forms-stat-icon) center / contain no-repeat;
    }

    .health-forms-stat-card:nth-child(1) {
        border-color: rgba(250, 204, 21, .28) !important;
    }

    .health-forms-stat-card:nth-child(1)::before {
        background: #f1f5f9;
    }

    .health-forms-stat-card:nth-child(1)::after {
        background: #64748b;
        --health-forms-stat-icon: url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M4 5h16v14H4zM8 9h8M8 13h5' stroke='black' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    }

    .health-forms-stat-card:nth-child(2) {
        border-color: rgba(250, 204, 21, .28) !important;
    }

    .health-forms-stat-card:nth-child(2)::before {
        background: #dcfce7;
    }

    .health-forms-stat-card:nth-child(2)::after {
        background: #16a34a;
        --health-forms-stat-icon: url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='m5 13 4 4L19 7' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    }

    .health-forms-stat-card:nth-child(3) {
        border-color: rgba(250, 204, 21, .28) !important;
    }

    .health-forms-stat-card:nth-child(3)::before {
        background: #fef3c7;
    }

    .health-forms-stat-card:nth-child(3)::after {
        background: #d97706;
        --health-forms-stat-icon: url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Ccircle cx='12' cy='12' r='8' stroke='black' stroke-width='2'/%3E%3Cpath d='M12 7v5l3 2' stroke='black' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E");
    }

    .health-forms-stat-card:nth-child(4) {
        border-color: rgba(250, 204, 21, .28) !important;
    }

    .health-forms-stat-card:nth-child(4)::before {
        background: #fee2e2;
    }

    .health-forms-stat-card:nth-child(4)::after {
        background: #e11d48;
        --health-forms-stat-icon: url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M12 21s-7-4.4-7-11a4 4 0 0 1 7-2.65A4 4 0 0 1 19 10c0 6.6-7 11-7 11Z' stroke='black' stroke-width='2.1' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    }

    .health-forms-stat-card:hover {
        transform: translateY(-3px);
        border-color: rgba(127, 29, 45, .36) !important;
        box-shadow: 0 16px 30px rgba(112, 19, 27, .12) !important;
    }

    .health-forms-stat-card span,
    .health-forms-stat-card strong {
        grid-column: 2;
        position: relative;
        z-index: 1;
    }

    .health-forms-stat-card span {
        color: #0f172a !important;
        font-size: 12px !important;
        line-height: 1.15;
        font-weight: 900 !important;
        letter-spacing: .04em !important;
    }

    .health-forms-stat-card strong {
        margin-top: 6px !important;
        color: #0f172a !important;
        font-size: 24px !important;
        line-height: 1 !important;
    }

    html[data-theme="dark"] .health-forms-stat-card {
        background: rgba(15, 23, 42, .98) !important;
        border-color: rgba(250, 204, 21, .18) !important;
    }

    html[data-theme="dark"] .health-forms-stat-card::before {
        background: #1e293b;
        border-color: rgba(250, 204, 21, .36);
    }

    html[data-theme="dark"] .health-forms-stat-card::after {
        background: #facc15;
    }

    html[data-theme="dark"] .health-forms-stat-card span,
    html[data-theme="dark"] .health-forms-stat-card strong {
        color: #ffffff !important;
    }

    @media (max-width: 1180px) {
        .health-forms-stat-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        }
    }

    @media (max-width: 768px) {
        .health-forms-stat-grid {
            grid-template-columns: 1fr !important;
        }
    }

    /* Outrank page ID rules without blocking inline CSSOM updates. */
    :is(#reports-csp-priority#reports-csp-priority, .health-forms-toolbar-actions) { display: flex; gap: 10px; }
</style>
@endpush

@section('content')
@php
    $role = \App\Models\User::normalizeRole(optional(auth()->user())->user_role ?? '');
    $reportsUrl = $role === \App\Models\User::ROLE_ADMIN ? url('/assistant/reports') : url('/admin/reports');
    $applicantsListUrl = $role === \App\Models\User::ROLE_ADMIN ? url('/assistant/reports/health-forms/applicants-list') : url('/admin/reports/health-forms/applicants-list');
    $userTypeDetailsUrl = function (string $type) use ($applicantsListUrl) {
        return $applicantsListUrl . '?' . http_build_query([
            'type' => $type,
            'per_page' => 'all',
        ]);
    };
@endphp
<div class="health-forms-shell">
    @include('admin.partials.report-breadcrumb', ['items' => [
        ['label' => 'Reports', 'url' => $reportsUrl],
        ['label' => 'Health Forms'],
    ]])
    <div class="health-forms-head">
        <div>
            <h1 class="health-forms-title">Health Forms</h1>
            <p class="health-forms-copy">Health form records summarized by user type for the selected date range.</p>
        </div>
        <div class="health-forms-toolbar-actions">
            <button type="button" class="health-forms-filter-trigger" data-open-health-forms-filter>
                <svg class="health-forms-toolbar-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 0 1-.659 1.591l-5.432 5.432a2.25 2.25 0 0 0-.659 1.591v2.927a2.25 2.25 0 0 1-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 0 0-.659-1.591L3.659 7.409A2.25 2.25 0 0 1 3 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0 1 12 3Z" />
                </svg>
                <span>Filter</span>
            </button>
            <a href="{{ $applicantsListUrl }}" class="health-forms-action">
                <x-outline-icon name="clipboard-document-list" class="health-forms-toolbar-icon" />
                <span>List</span>
            </a>
        </div>
    </div>

    <div class="health-forms-stat-grid">
        <div class="health-forms-stat-card">
            <span>Total List</span>
            <strong>{{ $totalList }}</strong>
        </div>
        <div class="health-forms-stat-card">
            <span>Total Issued</span>
            <strong>{{ $totalIssued }}</strong>
        </div>
        <div class="health-forms-stat-card">
            <span>Total Pending</span>
            <strong>{{ $totalPending }}</strong>
        </div>
        <div class="health-forms-stat-card">
            <span>With Conditions</span>
            <strong>{{ $withConditions }}</strong>
        </div>
    </div>

    <div class="health-forms-layout">
        <div class="health-forms-filter-backdrop" id="healthFormsFilterModal" data-health-forms-filter-backdrop>
        <aside class="health-forms-panel">
            <button type="button" class="health-forms-filter-close" data-close-health-forms-filter aria-label="Close filter">
                <x-outline-icon name="x-mark" />
            </button>
            <h3>Filter Health Forms</h3>
            <p class="health-forms-panel-copy">Narrow the health form list by user type and date range.</p>
            <form class="health-forms-filter-form" method="GET">
                <div class="health-forms-field">
                    <label for="healthFormsSearch">User Type</label>
                    <select id="healthFormsSearch" name="q">
                        <option value="">All User Types</option>
                        @foreach($allUserTypes as $userType)
                            <option value="{{ $userType }}" {{ $search === $userType ? 'selected' : '' }}>
                                {{ $userType }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="health-forms-field">
                    <label for="healthFormsDateFrom">From</label>
                    <input id="healthFormsDateFrom" type="text" name="date_from" value="{{ $dateFrom->format('d/m/Y') }}" placeholder="DD/MM/YYYY" inputmode="numeric" pattern="\d{2}/\d{2}/\d{4}" required>
                </div>
                <div class="health-forms-field">
                    <label for="healthFormsDateTo">To</label>
                    <input id="healthFormsDateTo" type="text" name="date_to" value="{{ $dateTo->format('d/m/Y') }}" placeholder="DD/MM/YYYY" inputmode="numeric" pattern="\d{2}/\d{2}/\d{4}" required>
                </div>
                <div class="health-forms-filter-actions">
                    <button type="submit" class="health-forms-btn primary">Apply</button>
                </div>
            </form>
        </aside>
        </div>

        <div>
            <div class="health-forms-table-wrap">
                <table class="health-forms-table">
                    <thead>
                        <tr>
                            <th>User Type</th>
                            <th>Total List</th>
                            <th>Total Issued</th>
                            <th>Total Pending</th>
                            <th>With Conditions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($userTypeRows as $row)
                            <tr>
                                <td>
                                    <a class="health-forms-type-link" href="{{ $userTypeDetailsUrl($row->user_type) }}" title="View {{ $row->user_type_label }}">
                                        {{ $row->user_type_label }}
                                    </a>
                                </td>
                                <td><span class="health-status-badge">{{ $row->total_count }}</span></td>
                                <td><span class="health-condition-badge">{{ $row->issued_count }}</span></td>
                                <td><span class="health-condition-badge pending">{{ $row->pending_count }}</span></td>
                                <td><span class="health-condition-badge">{{ $row->with_condition_count }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="health-forms-empty">No health form records found for this filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.querySelectorAll('[data-open-health-forms-filter]').forEach(function(button) {
    button.addEventListener('click', openHealthFormsFilter);
});
document.querySelectorAll('[data-close-health-forms-filter]').forEach(function(button) {
    button.addEventListener('click', function() { closeHealthFormsFilter(); });
});
document.querySelector('[data-health-forms-filter-backdrop]')?.addEventListener('click', closeHealthFormsFilter);

function openHealthFormsFilter() {
    document.getElementById('healthFormsFilterModal')?.classList.add('is-open');
}
function closeHealthFormsFilter(event) {
    if (event && event.target.id !== 'healthFormsFilterModal') return;
    document.getElementById('healthFormsFilterModal')?.classList.remove('is-open');
}

(function initHealthFormsPremiumSelects() {
    const shells = [];

    function enhance(select) {
        if (!select || select.dataset.premiumSelectReady === '1') return;

        select.dataset.premiumSelectReady = '1';
        select.classList.add('premium-select-native');

        const shell = document.createElement('div');
        shell.className = 'premium-select-shell';

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'premium-select-button';
        button.textContent = select.options[select.selectedIndex]?.textContent?.trim() || 'Select option';

        const menu = document.createElement('div');
        menu.className = 'premium-select-menu';

        Array.from(select.options).forEach((option) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'premium-select-option';
            item.textContent = option.textContent.trim();
            item.dataset.value = option.value;
            item.classList.toggle('is-selected', option.selected);

            item.addEventListener('click', () => {
                select.value = option.value;
                button.textContent = option.textContent.trim();
                menu.querySelectorAll('.premium-select-option').forEach((node) => {
                    node.classList.toggle('is-selected', node === item);
                });
                shell.classList.remove('is-open');
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });

            menu.appendChild(item);
        });

        select.parentNode.insertBefore(shell, select);
        shell.appendChild(button);
        shell.appendChild(menu);
        shell.appendChild(select);
        shells.push(shell);

        button.addEventListener('click', (event) => {
            event.stopPropagation();
            shells.forEach((otherShell) => {
                if (otherShell !== shell) otherShell.classList.remove('is-open');
            });
            shell.classList.toggle('is-open');
        });
    }

    document.querySelectorAll('#healthFormsSearch').forEach(enhance);
    document.addEventListener('click', () => shells.forEach((shell) => shell.classList.remove('is-open')));
})();
</script>
@endsection
