@extends('layouts.admin')

@section('title', 'Clinical Consultation')
@section('disable_voice_inputs', 'true')

@push('styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .consultation-workspace {
        display: flex;
        flex-wrap: nowrap;
        gap: 20px;
        align-items: start;
        width: 100%;
        overflow-x: auto;
        padding-bottom: 8px;
    }
    .consultation-documents {
        display: none;
        flex: 0 0 28%;
        width: 28%;
        min-width: 260px;
        max-width: 360px;
        position: sticky;
        top: 20px;
        max-height: calc(100vh - 40px);
        overflow-y: auto;
        padding: 18px;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        box-shadow: 0 4px 12px rgba(15, 23, 42, .06);
        scrollbar-width: thin;
    }
    .consultation-workspace.documents-open .consultation-documents {
        display: block;
        animation: consultationDocumentsIn .24s ease;
    }
    @keyframes consultationDocumentsIn {
        from {
            opacity: 0;
            transform: translateX(-14px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }
    .documents-heading,
    .inventory-drawer-heading {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 16px;
    }
    .documents-heading svg,
    .inventory-drawer-heading svg {
        width: 22px;
        height: 22px;
        color: #800000;
        flex: 0 0 auto;
    }
    .documents-heading h2,
    .inventory-drawer-heading h2 {
        margin: 0;
        color: #111827;
        font-size: 17px;
    }
    .documents-count {
        margin-left: auto;
        padding: 3px 8px;
        border-radius: 999px;
        background: #facc15;
        color: #111827;
        font-size: 11px;
        font-weight: 800;
    }
    .documents-panel-close {
        display: grid;
        place-items: center;
        width: 30px;
        height: 30px;
        padding: 0;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        background: #fff;
        color: #111827;
        font-size: 21px;
        line-height: 1;
        cursor: pointer;
    }
    .documents-panel-close:hover {
        border-color: #800000;
        background: #800000;
        color: #fff;
    }
    .document-list {
        display: grid;
        gap: 12px;
    }
    .document-card {
        overflow: hidden;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #f8fafc;
    }
    .document-preview {
        display: grid;
        place-items: center;
        width: 100%;
        height: 116px;
        background: #e5e7eb;
        color: #800000;
    }
    .document-preview img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .document-preview svg {
        width: 38px;
        height: 38px;
    }
    .document-card-body {
        padding: 11px;
    }
    .document-card-title {
        display: block;
        margin-bottom: 9px;
        color: #111827;
        font-size: 12px;
        font-weight: 800;
    }
    .document-open {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: #800000;
        font-size: 12px;
        font-weight: 800;
        text-decoration: none;
    }
    .document-open:hover {
        color: #a16207;
    }
    .document-open svg {
        width: 15px;
        height: 15px;
    }
    .documents-empty {
        padding: 24px 12px;
        border: 1px dashed #cbd5e1;
        border-radius: 8px;
        color: #64748b;
        font-size: 13px;
        line-height: 1.6;
        text-align: center;
    }
    .consultation-main {
        flex: 1 1 auto;
        width: 72%;
        min-width: 640px;
    }
    .consult-card {
        margin-bottom: 20px;
        padding: 22px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #fff;
        box-shadow: 0 4px 12px rgba(15, 23, 42, .05);
    }
    .consult-card h3 {
        margin: 0 0 18px;
        color: #111827;
        font-size: 18px;
    }
    .patient-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        border-left: 4px solid #800000;
        background: #f8fafc;
    }
    .patient-header-actions {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .documents-panel-trigger {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        min-height: 38px;
        padding: 8px 12px;
        border: 1px solid #800000;
        border-radius: 7px;
        background: #fff;
        color: #800000;
        font-size: 12px;
        font-weight: 800;
        cursor: pointer;
        white-space: nowrap;
        transition: background-color .18s ease, color .18s ease;
    }
    .documents-panel-trigger:hover,
    .documents-panel-trigger[aria-expanded="true"] {
        background: #800000;
        color: #fff;
    }
    .documents-panel-trigger svg {
        width: 18px;
        height: 18px;
    }
    .patient-name {
        margin: 0 0 8px;
        color: #111827;
        font-size: 20px;
    }
    .patient-badges {
        display: flex;
        flex-wrap: wrap;
        gap: 7px;
    }
    .patient-badge,
    .badge-source {
        display: inline-flex;
        align-items: center;
        padding: 4px 9px;
        border-radius: 6px;
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
    }
    .patient-badge {
        background: #e2e8f0;
        color: #334155;
    }
    .source-online {
        border: 1px solid #bfdbfe;
        background: #dbeafe;
        color: #1e40af;
    }
    .source-walkin {
        border: 1px solid #fde68a;
        background: #fef3c7;
        color: #92400e;
    }
    .consultation-date {
        flex: 0 0 auto;
        color: #334155;
        font-size: 13px;
        font-weight: 700;
        text-align: right;
    }
    .consultation-date span {
        display: block;
        margin-bottom: 3px;
        color: #64748b;
        font-size: 11px;
        font-weight: 600;
    }
    .form-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }
    .form-group {
        margin-bottom: 16px;
    }
    .form-group:last-child {
        margin-bottom: 0;
    }
    .form-group label {
        display: block;
        margin-bottom: 6px;
        color: #111827;
        font-size: 13px;
        font-weight: 800;
    }
    .form-control {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid #94a3b8;
        border-radius: 6px;
        background: #fff;
        color: #111827;
        font-size: 14px;
    }
    .form-control:focus {
        border-color: #800000;
        outline: 3px solid rgba(128, 0, 0, .12);
    }
    .form-control::placeholder {
        color: #64748b;
    }
    .form-help {
        margin-top: 6px;
        color: #64748b;
        font-size: 11px;
    }
    .form-error {
        margin-top: 6px;
        color: #dc2626;
        font-size: 12px;
        font-weight: 500;
        display: none;
    }
    .form-error.show,
    .form-error.form-error-server {
        display: block;
    }
    .form-success {
        margin-top: 6px;
        color: #16a34a;
        font-size: 12px;
        font-weight: 500;
        display: none;
    }
    .form-success.show {
        display: block;
    }
    .form-control.is-invalid {
        border-color: #dc2626;
        background-color: #fef2f2;
    }
    .form-control.is-invalid:focus {
        border-color: #dc2626;
        box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.1);
    }
    .form-control.is-valid {
        border-color: #16a34a;
        background-color: #f0fdf4;
    }
    .form-control.is-valid:focus {
        border-color: #16a34a;
        box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.1);
    }
    .mar-required {
        border-color: #fca5a5;
        background: #fff7f7;
    }
    .choice-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }
    .choice-input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }
    .choice-card {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 44px;
        border: 1px solid #cbd5e1;
        border-radius: 7px;
        background: #fff;
        color: #111827;
        font-size: 13px;
        font-weight: 800;
        cursor: pointer;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease;
    }
    .choice-input:checked + .choice-card {
        border-color: #800000;
        background: #800000;
        color: #fff;
    }
    .medicine-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 18px;
    }
    .medicine-header h3 {
        margin: 0;
    }
    .medicine-selection-row {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 10px;
        align-items: center;
    }
    .inventory-tally-trigger {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 38px;
        padding: 8px 12px;
        border: 1px solid #800000;
        border-radius: 7px;
        background: #fff;
        color: #800000;
        font-size: 12px;
        font-weight: 800;
        cursor: pointer;
        transition: background-color .18s ease, color .18s ease, transform .18s ease;
    }
    .inventory-tally-trigger:hover {
        background: #800000;
        color: #fff;
        transform: translateY(-1px);
    }
    .inventory-tally-trigger svg {
        width: 18px;
        height: 18px;
    }
    .selected-stock {
        display: none;
        align-items: center;
        gap: 7px;
        margin-top: 9px;
        padding: 8px 10px;
        border-radius: 6px;
        background: #ecfdf5;
        color: #166534;
        font-size: 12px;
        font-weight: 800;
    }
    .selected-stock.visible {
        display: flex;
    }
    .selected-stock.low {
        background: #fff7ed;
        color: #c2410c;
    }
    .medicine-quantity-group {
        display: none;
    }
    .medicine-quantity-group.is-visible {
        display: block;
    }
    .medicine-entries {
        display: grid;
        gap: 12px;
    }
    .medicine-entry {
        display: none;
        padding: 14px;
        border: 1px solid rgba(127, 29, 45, .16);
        border-radius: 10px;
        background: #fff;
        box-shadow: 0 5px 14px rgba(127, 29, 45, .05);
    }
    .medicine-entry.is-visible {
        display: block;
        animation: medicineEntryIn .2s ease;
    }
    .medicine-entry-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 12px;
    }
    .medicine-entry-title {
        display: flex;
        align-items: center;
        gap: 8px;
        color: #7f1d2d;
        font-size: .8rem;
        font-weight: 800;
        letter-spacing: .02em;
        text-transform: uppercase;
    }
    .medicine-entry-number {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 22px;
        height: 22px;
        border-radius: 6px;
        background: #7f1d2d;
        color: #fff;
        font-size: .72rem;
    }
    .medicine-remove-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 30px;
        height: 30px;
        padding: 0;
        border: 1px solid rgba(127, 29, 45, .2);
        border-radius: 7px;
        background: #fff7f8;
        color: #991b1b;
        cursor: pointer;
        transition: background-color .18s ease, color .18s ease, border-color .18s ease, transform .18s ease;
    }
    .medicine-remove-button:hover,
    .medicine-remove-button:focus-visible {
        border-color: #7f1d2d;
        background: #7f1d2d;
        color: #fff;
        transform: translateY(-1px);
        outline: none;
    }
    .medicine-remove-button svg {
        width: 16px;
        height: 16px;
    }
    .medicine-entry .form-group {
        margin-bottom: 10px;
        padding: 0;
        border: 0;
        background: transparent;
        box-shadow: none;
    }
    .medicine-entry .form-group:last-child {
        margin-bottom: 0;
    }
    .medicine-entry .medicine-quantity-group {
        display: none;
    }
    .medicine-entry .medicine-quantity-group.is-visible {
        display: block;
    }
    .medicine-entry .form-control {
        min-height: 42px;
    }
    .medicine-add-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-top: 12px;
    }
    .medicine-add-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        width: 100%;
        min-height: 40px;
        padding: 9px 14px;
        border: 1px dashed rgba(127, 29, 45, .42);
        border-radius: 8px;
        background: #fffafb;
        color: #7f1d2d;
        font-size: .8rem;
        font-weight: 800;
        cursor: pointer;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease, transform .18s ease;
    }
    .medicine-add-button:hover,
    .medicine-add-button:focus-visible {
        border-color: #7f1d2d;
        background: #7f1d2d;
        color: #fff;
        transform: translateY(-1px);
        outline: none;
    }
    .medicine-add-button:disabled {
        cursor: not-allowed;
        opacity: .45;
        transform: none;
    }
    .medicine-add-button svg {
        width: 17px;
        height: 17px;
    }
    .medicine-selection-count {
        flex: 0 0 auto;
        color: #7f1d2d;
        font-size: .74rem;
        font-weight: 800;
        white-space: nowrap;
    }
    @keyframes medicineEntryIn {
        from { opacity: 0; transform: translateY(-5px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .form-actions {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-top: 12px;
    }
    .btn-save {
        flex: 1;
        min-height: 46px;
        padding: 12px 22px;
        border: 0;
        border-radius: 8px;
        background: #800000;
        color: #fff;
        font-weight: 800;
        cursor: pointer;
        transition: background-color .2s ease, color .2s ease;
    }
    .btn-save:hover {
        background: #facc15;
        color: #111827;
    }
    .btn-cancel {
        padding: 12px;
        color: #111827;
        font-size: 13px;
        font-weight: 800;
        text-decoration: none;
    }
    .inventory-tally-list {
        display: grid;
        gap: 9px;
    }
    .inventory-tally-list[hidden] { display: none !important; }
    .inventory-stock-tabs {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 6px;
        margin: -4px 0 15px;
        padding: 4px;
        border: 1px solid #e2e8f0;
        border-radius: 9px;
        background: #f8fafc;
    }
    .inventory-stock-tab {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        min-width: 0;
        min-height: 34px;
        padding: 6px;
        border: 0;
        border-radius: 6px;
        background: transparent;
        color: #475569;
        font: inherit;
        font-size: 11px;
        font-weight: 800;
        cursor: pointer;
        transition: background .18s ease, color .18s ease, box-shadow .18s ease;
    }
    .inventory-stock-tab svg { width: 14px; height: 14px; flex: 0 0 14px; }
    .inventory-stock-tab.is-active { background: #800000; color: #fff; box-shadow: 0 3px 9px rgba(128, 0, 0, .18); }
    .inventory-stock-tab:not(.is-active):hover,
    .inventory-stock-tab:focus-visible { background: #facc15; color: #70131b; outline: none; }
    .inventory-stock-tab-count { font-size: 10px; white-space: nowrap; }
    .inventory-tally-item {
        padding: 12px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #f8fafc;
        cursor: pointer;
        transition: border-color .18s ease, background-color .18s ease, box-shadow .18s ease;
    }
    .inventory-tally-item:hover,
    .inventory-tally-item.selected {
        border-color: #800000;
        background: #fff7ed;
        box-shadow: 0 5px 14px rgba(128, 0, 0, .08);
    }
    .inventory-tally-row {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 10px;
    }
    .inventory-tally-name {
        color: #111827;
        font-size: 13px;
        font-weight: 800;
    }
    .inventory-tally-meta {
        margin-top: 5px;
        color: #64748b;
        font-size: 11px;
    }
    .inventory-tally-expiry {
        margin-top: 5px;
        color: #475569;
        font-size: 11px;
        line-height: 1.4;
    }
    .inventory-tally-actions {
        display: none;
        justify-content: flex-end;
        margin-top: 10px;
        padding-top: 9px;
        border-top: 1px solid #e2e8f0;
    }
    .inventory-tally-item.selected .inventory-tally-actions {
        display: flex;
    }
    .inventory-issue-button {
        min-height: 30px;
        padding: 6px 13px;
        border: 1px solid #800000;
        border-radius: 6px;
        background: #800000;
        color: #fff;
        font: inherit;
        font-size: 11px;
        font-weight: 900;
        cursor: pointer;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease;
    }
    .inventory-issue-button:hover {
        border-color: #facc15;
        background: #facc15;
        color: #111827;
    }
    .stock-badge {
        flex: 0 0 auto;
        padding: 4px 7px;
        border-radius: 999px;
        background: #dcfce7;
        color: #166534;
        font-size: 10px;
        font-weight: 900;
    }
    .stock-badge.low {
        background: #ffedd5;
        color: #c2410c;
    }
    html[data-theme="dark"] .consultation-documents,
    html[data-theme="dark"] .consult-card {
        border-color: #374151;
        background: #111827;
    }
    html[data-theme="dark"] .patient-header,
    html[data-theme="dark"] .document-card,
    html[data-theme="dark"] .inventory-tally-item {
        border-color: #374151;
        background: #1f2937;
    }
    html[data-theme="dark"] .documents-heading h2,
    html[data-theme="dark"] .inventory-drawer-heading h2,
    html[data-theme="dark"] .consult-card h3,
    html[data-theme="dark"] .patient-name,
    html[data-theme="dark"] .form-group label,
    html[data-theme="dark"] .document-card-title,
    html[data-theme="dark"] .inventory-tally-name,
    html[data-theme="dark"] .btn-cancel {
        color: #f8fafc;
    }
    html[data-theme="dark"] .inventory-tally-expiry {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .inventory-tally-meta { color: #cbd5e1; }
    html[data-theme="dark"] .inventory-stock-tabs { border-color: #374151; background: #172033; }
    html[data-theme="dark"] .inventory-stock-tab { color: #cbd5e1; }
    html[data-theme="dark"] .inventory-stock-tab.is-active { background: #8b1028; color: #fff; }
    html[data-theme="dark"] .inventory-stock-tab:not(.is-active):hover,
    html[data-theme="dark"] .inventory-stock-tab:focus-visible { background: #facc15; color: #70131b; }
    html[data-theme="dark"] .form-control,
    html[data-theme="dark"] .choice-card,
    html[data-theme="dark"] .inventory-tally-trigger,
    html[data-theme="dark"] .documents-panel-trigger,
    html[data-theme="dark"] .documents-panel-close {
        border-color: #4b5563;
        background: #0f172a;
        color: #f8fafc;
    }
    html[data-theme="dark"] .mar-required {
        background: #2b1720;
    }
    @media (max-width: 1180px) {
        .form-grid-2 {
            grid-template-columns: 1fr;
        }
    }
    @media (max-width: 820px) {
        .consultation-documents {
            flex-basis: 260px;
            width: 260px;
        }
        .document-list {
            grid-template-columns: 1fr;
        }
        .patient-header,
        .patient-header-actions {
            align-items: flex-start;
            flex-direction: column;
        }
        .consultation-date {
            text-align: left;
        }
    }
    @media (max-width: 520px) {
        .form-grid-2 {
            grid-template-columns: 1fr;
        }
        .consult-card,
        .consultation-documents {
            padding: 16px;
        }
        .btn-save {
            width: 100%;
        }
        .medicine-selection-row {
            grid-template-columns: minmax(360px, 1fr) auto;
        }
        .form-actions {
            align-items: stretch;
            flex-direction: column;
        }
        .btn-cancel {
            text-align: center;
        }
    }

    /* Right-side consultation utility ecosystem */
    .consultation-workspace {
        display: block;
        overflow: visible;
        padding-right: 144px;
    }
    .consultation-main {
        width: 100%;
        min-width: 0;
    }
    .medicine-selection-row {
        grid-template-columns: minmax(0, 1fr);
    }
    .consultation-utility-rail {
        position: fixed;
        z-index: 1049;
        top: 50%;
        right: 18px;
        display: grid;
        gap: 9px;
        width: 126px;
        transform: translateY(-50%);
        transition: right .3s ease, opacity .18s ease, transform .18s ease, visibility .18s ease;
    }
    .consultation-utility-rail.panel-open {
        right: 338px;
    }
    .consultation-utility-rail.quick-actions-active {
        visibility: hidden;
        opacity: 0;
        pointer-events: none;
        transform: translateY(-50%) translateX(28px);
    }
    .utility-rail-button {
        display: flex;
        align-items: center;
        gap: 9px;
        width: 100%;
        min-height: 48px;
        padding: 8px 10px;
        border: 1px solid #cbd5e1;
        border-radius: 7px;
        background: #fff;
        color: #334155;
        box-shadow: 0 5px 16px rgba(15, 23, 42, .12);
        font-size: 11px;
        font-weight: 800;
        line-height: 1.2;
        text-align: left;
        cursor: pointer;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease;
    }
    .utility-rail-button:hover,
    .utility-rail-button.active {
        border-color: #800000;
        background: #800000;
        color: #fff;
    }
    .utility-rail-button svg {
        width: 21px;
        height: 21px;
        flex: 0 0 auto;
    }
    .utility-rail-count {
        display: inline-grid;
        place-items: center;
        min-width: 19px;
        height: 19px;
        margin-left: auto;
        padding: 0 5px;
        border-radius: 999px;
        background: #facc15;
        color: #111827;
        font-size: 9px;
    }
    #right-utility-panel {
        position: fixed;
        z-index: 1050;
        top: 0;
        right: -350px;
        width: 320px;
        height: 100vh;
        padding: 20px;
        overflow-y: auto;
        border-left: 1px solid #e2e8f0;
        background: #fff;
        color: #111827;
        box-shadow: -2px 0 8px rgba(0, 0, 0, .18);
        transition: right .3s ease, width .3s ease;
    }
    #right-utility-panel.open {
        right: 0;
    }
    body:has(#right-utility-panel.open) .quick-actions-wrap {
        opacity: 0 !important;
        visibility: hidden !important;
        pointer-events: none !important;
    }
    #right-utility-panel.is-expanded {
        width: min(1100px, calc(100vw - 72px));
    }
    .consultation-utility-rail.panel-expanded {
        visibility: hidden;
        opacity: 0;
        pointer-events: none;
    }
    .utility-panel-header {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: -20px -20px 18px;
        padding: 18px 20px;
        border-bottom: 1px solid rgba(255, 255, 255, .16);
        background: linear-gradient(135deg, #70131b 0%, #8f2230 100%);
    }
    .utility-panel-header > svg {
        width: 23px;
        height: 23px;
        color: #ffffff;
    }
    .utility-panel-title {
        margin: 0;
        color: #ffffff !important;
        font-size: 18px;
        font-weight: 900;
    }
    .utility-panel-header,
    .utility-panel-header * {
        color: #ffffff;
    }
    .utility-panel-header > svg {
        color: #ffffff !important;
        stroke: currentColor;
    }
    #close-utility-panel {
        position: relative;
        overflow: hidden;
        display: grid;
        place-items: center;
        width: 32px;
        height: 32px;
        flex: 0 0 32px;
        margin-left: auto;
        padding: 0;
        border: 1px solid #facc15;
        border-radius: 999px;
        background: linear-gradient(90deg, #facc15 0 50%, rgba(255, 255, 255, .12) 50% 100%);
        background-size: 205% 100%;
        background-position: 100% 0;
        color: #ffffff;
        font-size: 20px;
        line-height: 1;
        cursor: pointer;
        transition: background-position .32s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
    }
    #close-utility-panel:hover,
    #close-utility-panel:focus {
        border-color: #facc15;
        background-position: 0 0;
        color: #70131b !important;
        transform: rotate(90deg);
        box-shadow: 0 8px 18px rgba(15, 23, 42, .2);
        outline: none;
    }
    #expand-utility-panel {
        position: absolute;
        top: 50%;
        left: 8px;
        z-index: 2;
        display: none;
        place-items: center;
        width: 24px;
        height: 36px;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: transparent;
        color: #70131b;
        font: inherit;
        font-size: 24px;
        font-weight: 900;
        line-height: 1;
        cursor: pointer;
        transform: translateY(-50%);
        transition: color .18s ease, transform .18s ease;
    }
    #expand-utility-panel.is-visible {
        display: grid;
    }
    #expand-utility-panel:hover,
    #expand-utility-panel:focus {
        background: transparent;
        color: #facc15;
        transform: translateY(-50%) scale(1.12);
        outline: none;
    }
    .utility-panel-pane {
        display: none;
    }
    .utility-panel-pane.active {
        display: block;
    }
    .utility-pane-note {
        margin: -6px 0 15px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.5;
    }
    .medical-condition-group {
        margin-bottom: 12px;
        padding: 13px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #f8fafc;
    }
    .medical-condition-group h3 {
        margin: 0 0 10px;
        color: #70131b;
        font-size: 13px;
        font-weight: 850;
    }
    .medical-condition-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 7px;
    }
    .medical-condition-chip {
        display: inline-flex;
        align-items: center;
        min-height: 28px;
        padding: 5px 9px;
        border: 1px solid rgba(127, 29, 45, .16);
        border-radius: 999px;
        background: #ffffff;
        color: #334155;
        font-size: 11px;
        font-weight: 750;
    }
    .medical-condition-detail {
        display: grid;
        gap: 4px;
        padding: 9px 0;
        border-top: 1px solid #e2e8f0;
    }
    .medical-condition-detail:first-of-type {
        padding-top: 0;
        border-top: 0;
    }
    .medical-condition-detail span {
        color: #64748b;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .medical-condition-detail strong {
        color: #111827;
        font-size: 12px;
        font-weight: 700;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }
    .medical-condition-detail .medical-review-note {
        white-space: pre-line;
    }
    .medical-condition-empty,
    .medical-condition-status {
        margin: 0;
        padding: 9px 10px;
        border-radius: 8px;
        color: #64748b;
        font-size: 11px;
        line-height: 1.45;
    }
    .medical-condition-empty {
        border: 1px dashed #cbd5e1;
        background: #ffffff;
    }
    .medical-condition-status.is-clear {
        border: 1px solid #bbf7d0;
        background: #f0fdf4;
        color: #166534;
        font-weight: 750;
    }
    .inventory-panel-search {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        min-height: 38px;
        margin: -4px 0 14px;
    }
    .inventory-panel-search-wrap {
        width: 0;
        flex: 0 0 0;
        opacity: 0;
        overflow: hidden;
        pointer-events: none;
        transform: translateX(8px) scaleX(.96);
        transform-origin: right center;
        transition:
            width .28s cubic-bezier(.22, 1, .36, 1),
            flex-basis .28s cubic-bezier(.22, 1, .36, 1),
            opacity .2s ease,
            transform .24s cubic-bezier(.22, 1, .36, 1);
    }
    .inventory-panel-search.is-open .inventory-panel-search-wrap {
        width: calc(100% - 44px);
        flex: 1 1 auto;
        opacity: 1;
        pointer-events: auto;
        transform: translateX(0) scaleX(1);
    }
    .inventory-panel-search-input {
        width: 100%;
        height: 36px;
        padding: 7px 9px;
        border: 0;
        border-bottom: 2px solid #8f2230;
        border-radius: 0 0 9px 9px;
        background: transparent;
        color: #111827;
        font: inherit;
        font-size: 12px;
        font-weight: 700;
        outline: none;
        transition: border-color .18s ease, transform .18s ease;
    }
    .inventory-panel-search-input::placeholder {
        color: #7f1d2d;
        opacity: 1;
    }
    .inventory-panel-search-input:focus {
        border-bottom-color: #70131b;
        transform: translateY(-1px);
    }
    .inventory-panel-search-toggle {
        display: grid;
        place-items: center;
        width: 36px;
        height: 36px;
        min-width: 36px;
        padding: 0;
        border: 1px solid #8f2230;
        border-radius: 999px;
        background: linear-gradient(135deg, #70131b, #8f2230);
        color: #ffffff;
        box-shadow:
            0 0 0 2px rgba(112, 19, 27, .1),
            0 7px 15px rgba(112, 19, 27, .18);
        cursor: pointer;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease, box-shadow .18s ease;
    }
    .inventory-panel-search-toggle svg {
        width: 19px;
        height: 19px;
        stroke-width: 2;
    }
    .inventory-panel-search-toggle:hover,
    .inventory-panel-search-toggle:focus,
    .inventory-panel-search-toggle.is-open {
        border-color: #facc15;
        background: #facc15;
        color: #111827;
        box-shadow:
            0 0 0 2px rgba(250, 204, 21, .16),
            0 9px 18px rgba(112, 19, 27, .16);
        outline: none;
    }
    .inventory-search-empty {
        display: none;
        padding: 22px 12px;
        border: 1px dashed #cbd5e1;
        border-radius: 8px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.5;
        text-align: center;
    }
    .inventory-search-empty.is-visible {
        display: block;
    }
    .consultation-treatment-table-wrap {
        width: 100%;
        overflow-x: auto;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
    }
    .consultation-treatment-table {
        width: 100%;
        min-width: 920px;
        border-collapse: collapse;
        table-layout: fixed;
    }
    .consultation-treatment-table th,
    .consultation-treatment-table td {
        padding: 10px 9px;
        border-right: 1px solid #cbd5e1;
        border-bottom: 1px solid #cbd5e1;
        vertical-align: top;
    }
    .consultation-treatment-table th:last-child,
    .consultation-treatment-table td:last-child {
        border-right: 0;
    }
    .consultation-treatment-table tbody tr:last-child td {
        border-bottom: 0;
    }
    .consultation-treatment-table th {
        background: #70131b;
        color: #ffffff;
        font-size: 10px;
        font-weight: 900;
        line-height: 1.35;
        text-align: center;
        text-transform: uppercase;
    }
    .consultation-treatment-table td {
        color: #1f2937;
        font-size: 11px;
        line-height: 1.45;
    }
    .consultation-treatment-table tbody tr:nth-child(even) {
        background: #f8fafc;
    }
    .consultation-treatment-table tbody tr:hover {
        background: #fffbea;
    }
    .consultation-treatment-table .treatment-date-col { width: 92px; }
    .consultation-treatment-table .treatment-time-col { width: 76px; }
    .consultation-treatment-table .treatment-service-col { width: 120px; }
    .consultation-treatment-table .treatment-complaint-col { width: 220px; }
    .consultation-treatment-table .treatment-medicine-col { width: 165px; }
    .consultation-treatment-table .treatment-quantity-col { width: 62px; text-align: center; }
    .consultation-treatment-table .treatment-staff-col { width: 145px; }
    .treatment-table-entry {
        display: block;
        margin-bottom: 6px;
    }
    .treatment-table-entry:last-child {
        margin-bottom: 0;
    }
    .treatment-table-entry-label {
        display: block;
        margin-bottom: 2px;
        color: #70131b;
        font-size: 8px;
        font-weight: 900;
        text-transform: uppercase;
    }
    .treatment-table-entry-value {
        display: block;
    }
    .consultation-treatment-empty {
        padding: 28px !important;
        color: #64748b !important;
        text-align: center;
    }
    html[data-theme="dark"] #right-utility-panel,
    html[data-theme="dark"] .utility-rail-button,
    html[data-theme="dark"] #close-utility-panel {
        border-color: #374151;
        background: #111827;
        color: #f8fafc;
    }
    html[data-theme="dark"] .utility-panel-title {
        color: #f8fafc;
    }
    html[data-theme="dark"] .utility-panel-header {
        border-bottom-color: rgba(255, 255, 255, .16);
        background: linear-gradient(135deg, #70131b 0%, #8f2230 100%);
    }
    html[data-theme="dark"] .utility-panel-header > svg,
    html[data-theme="dark"] .utility-panel-title {
        color: #ffffff;
    }
    html[data-theme="dark"] .medical-condition-group {
        border-color: #374151;
        background: #172033;
    }
    html[data-theme="dark"] .medical-condition-group h3 {
        color: #facc15;
    }
    html[data-theme="dark"] .medical-condition-chip {
        border-color: #465267;
        background: #202a3a;
        color: #f8fafc;
    }
    html[data-theme="dark"] .medical-condition-detail {
        border-top-color: #374151;
    }
    html[data-theme="dark"] .medical-condition-detail span,
    html[data-theme="dark"] .medical-condition-empty,
    html[data-theme="dark"] .medical-condition-status {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .medical-condition-detail strong {
        color: #f8fafc;
    }
    html[data-theme="dark"] .medical-condition-empty {
        border-color: #465267;
        background: #111827;
    }
    html[data-theme="dark"] .medical-condition-status.is-clear {
        border-color: #166534;
        background: rgba(22, 101, 52, .2);
        color: #bbf7d0;
    }
    html[data-theme="dark"] #close-utility-panel {
        border-color: #facc15;
        background: linear-gradient(90deg, #facc15 0 50%, rgba(255, 255, 255, .12) 50% 100%);
        background-size: 205% 100%;
        background-position: 100% 0;
        color: #ffffff;
    }
    html[data-theme="dark"] #close-utility-panel:hover,
    html[data-theme="dark"] #close-utility-panel:focus {
        border-color: #facc15;
        background-position: 0 0;
        color: #70131b;
    }
    html[data-theme="dark"] .consultation-treatment-table-wrap {
        border-color: #374151;
        background: #111827;
    }
    html[data-theme="dark"] .consultation-treatment-table th,
    html[data-theme="dark"] .consultation-treatment-table td {
        border-color: #374151;
    }
    html[data-theme="dark"] .consultation-treatment-table td {
        color: #e5e7eb;
    }
    html[data-theme="dark"] .treatment-table-entry-label {
        color: #facc15;
    }
    html[data-theme="dark"] .consultation-treatment-table tbody tr:nth-child(even) {
        background: #1f2937;
    }
    html[data-theme="dark"] .consultation-treatment-table tbody tr:hover {
        background: #332d19;
    }
    html[data-theme="dark"] .inventory-panel-search-input {
        border-bottom-color: #facc15;
        color: #ffffff;
    }
    html[data-theme="dark"] .inventory-panel-search-input::placeholder {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .inventory-panel-search-toggle {
        border-color: #facc15;
        background: #800000;
        color: #ffffff;
    }
    html[data-theme="dark"] .inventory-panel-search-toggle:hover,
    html[data-theme="dark"] .inventory-panel-search-toggle:focus,
    html[data-theme="dark"] .inventory-panel-search-toggle.is-open {
        background: #facc15;
        color: #111827;
    }
    html[data-theme="dark"] .inventory-search-empty {
        border-color: #465267;
        color: #cbd5e1;
    }
    @media (max-width: 760px) {
        .consultation-workspace {
            padding-right: 54px;
        }
        .consultation-utility-rail {
            right: 7px;
            width: 44px;
        }
        .consultation-utility-rail.panel-open {
            right: 327px;
        }
        #right-utility-panel.is-expanded {
            width: 100vw;
        }
        .utility-rail-button {
            justify-content: center;
            min-height: 44px;
            padding: 8px;
        }
        .utility-rail-button span:not(.utility-rail-count) {
            display: none;
        }
        .utility-rail-count {
            position: absolute;
            margin: -27px 0 0 27px;
        }
    }

    /* Student Health Profile visual language for the consultation form */
    .consultation-main {
        --clinic-form-maroon: #7f1d2d;
        --clinic-form-maroon-dark: #5f0012;
        --clinic-form-yellow: #facc15;
        --clinic-form-field: #f8fafc;
        --clinic-form-border: #d1d5db;
        font-family: "Segoe UI", Arial, sans-serif;
        color: #111827;
    }
    .consultation-main .consult-card {
        padding: 22px 24px;
        border: 1px solid rgba(127, 29, 45, .16);
        border-radius: 16px;
        background: rgba(255, 255, 255, .98);
        box-shadow: 0 10px 24px rgba(15, 23, 42, .06);
    }
    .consultation-main .patient-header {
        position: relative;
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        align-items: stretch;
        gap: 0;
        min-height: 0;
        padding: 14px 18px 16px;
        overflow: hidden;
        border-left: 0;
        border-top: 0;
        background:
            radial-gradient(circle at top left, rgba(250, 204, 21, .16), transparent 34%),
            linear-gradient(180deg, #fff 0%, #fffaf2 100%);
        box-shadow: 0 14px 30px rgba(127, 29, 45, .08);
    }
    .consultation-main .patient-header::after {
        content: "";
        position: absolute;
        z-index: 2;
        top: 0;
        right: 0;
        left: 0;
        height: 6px;
        background: linear-gradient(90deg, #8f2230 0%, #d30c3c 54%, #8f2230 100%);
    }
    .patient-identity {
        position: relative;
        z-index: 1;
        display: grid;
        grid-template-columns: 112px minmax(0, 1fr);
        align-items: center;
        gap: 20px;
        min-width: 0;
        padding: 8px 2px 14px;
        border-bottom: 1px solid rgba(148, 163, 184, .2);
    }
    .patient-identity-copy {
        min-width: 0;
    }
    .patient-identity-topline {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 18px;
        min-width: 0;
        margin-bottom: 11px;
    }
    .patient-identity-primary {
        min-width: 0;
    }
    .patient-avatar {
        display: grid;
        place-items: center;
        width: 112px;
        height: 112px;
        flex: 0 0 112px;
        overflow: hidden;
        border: 3px solid #ffffff;
        border-radius: 12px;
        background: linear-gradient(135deg, #70131b, #9f1d35);
        color: #facc15;
        box-shadow:
            0 0 0 2px rgba(112, 19, 27, .22),
            0 10px 24px rgba(112, 19, 27, .2);
        font-size: 25px;
        font-weight: 900;
    }
    .patient-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .consultation-main .patient-name {
        max-width: 100%;
        margin: 0 0 8px;
        color: #111827;
        font-size: clamp(1.3rem, 1.8vw, 1.65rem);
        font-weight: 900;
        line-height: 1.12;
        overflow-wrap: anywhere;
    }
    .consultation-main .patient-badges {
        justify-content: flex-start;
        gap: 7px;
        margin-bottom: 0;
    }
    .consultation-main .patient-badge {
        padding: 5px 9px;
        border: 1px solid rgba(127, 29, 45, .08);
        border-radius: 999px;
        background: #f3f4f6;
        color: #475569;
        font-size: .66rem;
        font-weight: 800;
    }
    .patient-appointment-source {
        flex: 0 0 auto;
        padding-top: 4px;
    }
    .consultation-main .consultation-source-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 38px;
        margin: 0;
        padding: 7px 12px;
        border-radius: 11px;
        font-size: .74rem;
        font-weight: 850;
        white-space: nowrap;
    }
    .consultation-source-badge svg {
        width: 21px;
        height: 21px;
        flex: 0 0 21px;
    }
    .patient-meta {
        display: grid;
        grid-template-columns: minmax(0, .82fr) minmax(0, 1.18fr);
        gap: 0;
        color: #4b5563;
        font-size: .86rem;
        font-weight: 650;
        line-height: 1.4;
    }
    .patient-meta-row {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
        padding: 2px 12px 2px 4px;
    }
    .patient-meta-row + .patient-meta-row {
        padding-right: 4px;
        padding-left: 12px;
        border-left: 1px solid rgba(148, 163, 184, .34);
    }
    .patient-meta-icon {
        display: grid;
        place-items: center;
        width: 38px;
        height: 38px;
        flex: 0 0 38px;
        border-radius: 50%;
        background: rgba(127, 29, 45, .07);
        color: #8f1027;
    }
    .patient-meta-icon svg {
        width: 21px;
        height: 21px;
    }
    .patient-meta-copy {
        display: grid;
        gap: 2px;
        min-width: 0;
    }
    .patient-meta-label {
        color: #64748b;
        font-size: .78rem;
        font-weight: 600;
    }
    .patient-meta-value {
        min-width: 0;
        color: #111827;
        font-size: .9rem;
        font-weight: 800;
        overflow-wrap: anywhere;
    }
    .patient-consultation-summary {
        margin-top: 12px;
        overflow: hidden;
        border: 1px solid rgba(127, 29, 45, .1);
        border-radius: 15px;
        background: rgba(255, 255, 255, .72);
    }
    .patient-consultation-heading {
        display: flex;
        align-items: center;
        gap: 11px;
        min-height: 48px;
        padding: 6px 14px;
        background: linear-gradient(90deg, rgba(127, 29, 45, .055), rgba(127, 29, 45, .025));
    }
    .patient-consultation-heading-icon {
        display: grid;
        place-items: center;
        width: 36px;
        height: 36px;
        flex: 0 0 36px;
        border-radius: 50%;
        background: linear-gradient(135deg, #8f1027, #70131b);
        color: #fff;
    }
    .patient-consultation-heading-icon svg {
        width: 21px;
        height: 21px;
    }
    .patient-consultation-heading h3 {
        margin: 0 !important;
        color: #8f1027 !important;
        font-size: 1.05rem !important;
        font-weight: 850 !important;
        line-height: 1.2 !important;
    }
    .patient-consultation-details {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        padding: 10px 8px 12px;
    }
    .patient-consultation-item {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
        padding: 0 12px;
    }
    .patient-consultation-item + .patient-consultation-item {
        border-left: 1px solid rgba(148, 163, 184, .34);
    }
    .patient-consultation-item-icon {
        display: grid;
        place-items: center;
        width: 40px;
        height: 40px;
        flex: 0 0 40px;
        border-radius: 50%;
        background: rgba(127, 29, 45, .06);
        color: #8f1027;
    }
    .patient-consultation-item-icon svg {
        width: 22px;
        height: 22px;
    }
    .patient-consultation-item-copy {
        display: grid;
        gap: 3px;
        min-width: 0;
    }
    .patient-consultation-item-copy > span {
        color: #64748b;
        font-size: .78rem;
        font-weight: 650;
    }
    .patient-consultation-item-copy strong {
        color: #111827;
        font-size: .98rem;
        font-weight: 850;
        line-height: 1.25;
        overflow-wrap: anywhere;
    }
    .patient-consultation-item-copy strong.consultation-appointment-number {
        color: #073b4c;
        font-size: .84rem;
    }
    .consultation-main .consultation-date {
        display: flex;
        align-items: center;
        flex-direction: column;
        justify-self: end;
        min-width: 142px;
        padding: 13px 14px;
        border: 1px solid rgba(127, 29, 45, .14);
        border-radius: 12px;
        background: rgba(255, 255, 255, .72);
        color: #111827;
        font-size: .9rem;
        font-weight: 800;
        box-shadow: 0 8px 18px rgba(112, 19, 27, .06);
        text-align: center;
    }
    .consultation-main .consultation-date .consultation-appointment-number {
        display: block;
        max-width: 100%;
        margin: -2px 0 8px;
        overflow-wrap: anywhere;
        color: #70131b;
        font-size: .68rem;
        font-weight: 900;
        line-height: 1.2;
        text-transform: none;
        letter-spacing: .01em;
    }
    .consultation-main .consultation-date .source-walkin {
        color: #111111;
    }
    .consultation-main .consultation-date span {
        color: #6b7280;
        font-size: .72rem;
        font-weight: 700;
        text-transform: uppercase;
    }
    .consultation-main .consult-card > h3,
    .consultation-main .medicine-header h3 {
        margin: 0;
        color: var(--clinic-form-maroon);
        font-size: 1.05rem;
        font-weight: 800;
    }
    .consult-section-heading {
        display: flex;
        align-items: center;
        gap: 11px;
        margin: -22px -24px 18px;
        padding: 14px 18px;
        border-bottom: 1px solid rgba(250, 204, 21, .24);
        border-radius: 15px 15px 0 0;
        background: linear-gradient(135deg, #70131b 0%, #8f2230 100%);
        box-shadow: 0 8px 18px rgba(112, 19, 27, .14);
    }
    .consult-section-icon {
        display: grid;
        place-items: center;
        width: 34px;
        height: 34px;
        flex: 0 0 34px;
        border: 1px solid rgba(250, 204, 21, .58);
        border-radius: 10px;
        background: rgba(255, 255, 255, .1);
        color: #facc15;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .12);
    }
    .consult-section-icon svg {
        width: 20px;
        height: 20px;
    }
    .consult-section-copy {
        min-width: 0;
    }
    .consult-section-copy h3 {
        margin: 2px 0 2px !important;
        padding: 0 !important;
        border: 0 !important;
        color: #ffffff !important;
        font-size: 1.11rem !important;
        line-height: 1.2 !important;
    }
    .consult-section-copy p {
        margin: 2px 0 0 !important;
        color: #ffffff !important;
        font-size: .87rem !important;
        font-weight: 600;
        letter-spacing: 0;
        opacity: 1 !important;
    }
    .consultation-main .medicine-header {
        display: block;
        width: 100%;
        margin-bottom: 0;
    }
    .consultation-main .medicine-header .consult-section-heading {
        width: auto;
    }
    .consultation-main .form-grid-2 {
        gap: 12px;
    }
    .consultation-main .form-group {
        position: relative;
        margin-bottom: 12px;
        padding: 10px 12px;
        border: 1px solid rgba(127, 29, 45, .12);
        border-radius: 12px;
        background: #fff;
    }
    .consultation-main .form-group label {
        display: block;
        margin: 0 0 5px;
        color: #6b7280;
        font-size: .74rem;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
    }
    .consultation-main .form-control {
        min-height: 46px;
        padding: 10px 12px;
        border: 1.5px solid rgba(127, 29, 45, .42);
        border-radius: 12px;
        background: linear-gradient(180deg, #fffafb 0%, #fff6f7 100%);
        box-shadow:
            0 8px 18px rgba(127, 29, 45, .06),
            inset 0 1px 0 rgba(255, 255, 255, .82);
        color: #111827;
        font-family: "Segoe UI", Arial, sans-serif;
        font-size: .9rem;
        font-weight: 700;
        transition: border-color .2s ease, box-shadow .2s ease, background-color .2s ease;
    }
    .consultation-main textarea.form-control {
        min-height: 118px;
        line-height: 1.55;
        resize: vertical;
    }
    .consultation-main .form-control:focus {
        border-color: var(--clinic-form-maroon);
        outline: none;
        background: linear-gradient(180deg, #fffafb 0%, #fff6f7 100%);
        box-shadow:
            0 0 0 .18rem rgba(127, 29, 45, .12),
            0 10px 22px rgba(127, 29, 45, .10);
    }
    .consultation-main .form-control[readonly] {
        border-color: rgba(209, 213, 219, .9);
        background: #f4f1f1;
        color: #4b5563;
        box-shadow: none;
    }
    .consultation-main .form-control::placeholder {
        color: #9ca3af;
        font-weight: 600;
    }
    .consultation-main select.form-control {
        cursor: pointer;
    }
    .clinic-select-shell {
        position: relative;
        width: 100%;
    }
    .clinic-select-native {
        position: absolute !important;
        width: 1px !important;
        height: 1px !important;
        padding: 0 !important;
        opacity: 0;
        pointer-events: none;
    }
    .document-service-hidden {
        display: none !important;
    }
    .clinic-select-display {
        position: relative;
        width: 100%;
        min-height: 52px;
        padding: 13px 52px 13px 16px;
        border: 1px solid rgba(127, 29, 29, .28);
        border-radius: 16px;
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, .1), transparent 36%),
            linear-gradient(180deg, #fff 0%, #fff8f6 100%);
        box-shadow: 0 10px 20px rgba(15, 23, 42, .07), inset 0 1px 0 rgba(255, 255, 255, .86);
        color: #111827;
        font: inherit;
        font-size: .86rem;
        font-weight: 750;
        text-align: left;
        cursor: pointer;
        transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
    }
    .clinic-select-display::before {
        content: "";
        position: absolute;
        top: 50%;
        right: 42px;
        width: 1px;
        height: 24px;
        background: rgba(148, 163, 184, .28);
        transform: translateY(-50%);
    }
    .clinic-select-display::after {
        content: "";
        position: absolute;
        top: 50%;
        right: 19px;
        width: 9px;
        height: 9px;
        border-right: 2px solid #800000;
        border-bottom: 2px solid #800000;
        transform: translateY(-70%) rotate(45deg);
        transition: transform .18s ease;
    }
    .clinic-select-display:hover,
    .clinic-select-display.is-open {
        border-color: #800000;
        box-shadow: 0 0 0 4px rgba(128, 0, 0, .06), 0 13px 24px rgba(128, 0, 0, .1);
        transform: translateY(-1px);
    }
    .clinic-select-display.is-open::after {
        transform: translateY(-20%) rotate(225deg);
    }
    .clinic-select-display:disabled {
        cursor: not-allowed;
        opacity: .72;
        transform: none;
    }
    .clinic-select-menu {
        position: absolute;
        z-index: 90;
        top: calc(100% + 9px);
        left: 0;
        right: 0;
        display: none;
        gap: 8px;
        max-height: 270px;
        padding: 12px;
        overflow-y: auto;
        border: 1px solid rgba(128, 0, 0, .14);
        border-radius: 16px;
        background: rgba(255, 255, 255, .98);
        box-shadow: 0 18px 34px rgba(15, 23, 42, .15);
        backdrop-filter: blur(8px);
    }
    .clinic-select-shell.is-open .clinic-select-menu {
        display: grid;
    }
    .clinic-select-option {
        width: 100%;
        padding: 11px 13px;
        border: 1px solid rgba(148, 163, 184, .24);
        border-radius: 999px;
        background: linear-gradient(180deg, #fff 0%, #f8fafc 100%);
        color: #1e293b;
        font: inherit;
        font-size: .8rem;
        font-weight: 800;
        text-align: left;
        cursor: pointer;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease, transform .18s ease;
    }
    .clinic-select-option:hover,
    .clinic-select-option.is-selected {
        border-color: #800000;
        background: linear-gradient(135deg, #800000, #70131b);
        color: #facc15;
        transform: translateY(-1px);
    }
    .clinic-select-option:disabled {
        display: none;
    }
    html[data-theme="dark"] .clinic-select-display,
    html[data-theme="dark"] .clinic-select-menu,
    html[data-theme="dark"] .clinic-select-option {
        border-color: #4b5563;
        background: #0f172a;
        color: #f8fafc;
    }
    html[data-theme="dark"] .clinic-select-option:hover,
    html[data-theme="dark"] .clinic-select-option.is-selected {
        border-color: #facc15;
        background: #800000;
        color: #facc15;
    }
    .consultation-main .mar-required {
        border-color: rgba(127, 29, 45, .52);
        background: linear-gradient(180deg, #fffafb 0%, #fff6f7 100%);
    }
    .consultation-main .form-help {
        margin-top: 7px;
        color: #7f1d2d;
        font-size: .75rem;
        font-weight: 650;
        line-height: 1.45;
    }
    .consultation-main .choice-grid {
        gap: 10px;
    }
    .consultation-main .choice-card {
        min-height: 44px;
        padding: 10px 14px;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        background: #f8fafc;
        color: #334155;
        font-size: .84rem;
        font-weight: 700;
    }
    .consultation-main .choice-input:checked + .choice-card {
        border-color: transparent;
        background: linear-gradient(135deg, var(--clinic-form-maroon) 0%, var(--clinic-form-maroon-dark) 100%);
        color: #fff;
        box-shadow: 0 8px 16px rgba(127, 29, 45, .2);
    }
    .consultation-main .selected-stock {
        border: 1px solid rgba(22, 101, 52, .14);
        border-radius: 10px;
        font-size: .76rem;
    }
    .consultation-main .btn-save {
        position: relative;
        z-index: 0;
        overflow: hidden;
        border-radius: 12px;
        background: linear-gradient(135deg, var(--clinic-form-maroon) 0%, var(--clinic-form-maroon-dark) 100%);
        color: #ffffff;
        box-shadow: 0 10px 22px rgba(127, 29, 45, .28);
        font-family: "Segoe UI", Arial, sans-serif;
        font-size: .9rem;
        font-weight: 700;
        isolation: isolate;
    }
    .consultation-main .btn-save::before {
        content: "";
        position: absolute;
        z-index: 0;
        inset: 0;
        background: #facc15;
        transform: translateX(-105%);
        transition: transform .34s ease;
    }
    .consultation-main .btn-save span {
        position: relative;
        z-index: 1;
    }
    .consultation-main .btn-save:hover,
    .consultation-main .btn-save:focus {
        background: var(--clinic-form-maroon);
        color: var(--clinic-form-maroon);
        box-shadow: 0 13px 26px rgba(127, 29, 45, .24);
        outline: none;
    }
    .consultation-main .btn-save:hover::before,
    .consultation-main .btn-save:focus::before {
        transform: translateX(0);
    }
    .consultation-main .btn-save.is-finalizing {
        color: var(--clinic-form-maroon);
        pointer-events: none;
    }
    .consultation-main .btn-save.is-finalizing::before {
        transform: translateX(0);
    }
    .consultation-main .btn-cancel {
        position: relative;
        z-index: 0;
        overflow: hidden;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-width: 122px;
        min-height: 46px;
        padding: 11px 18px;
        border: 1px solid #70131b;
        border-radius: 12px;
        background: #eef0f3;
        color: #70131b;
        box-shadow: 0 7px 16px rgba(15, 23, 42, .08);
        font-family: "Segoe UI", Arial, sans-serif;
        font-size: .86rem;
        font-weight: 800;
        text-decoration: none;
        isolation: isolate;
        transition: color .2s ease, border-color .2s ease, box-shadow .2s ease;
    }
    .consultation-main .btn-cancel::before {
        content: "";
        position: absolute;
        z-index: -1;
        inset: 0;
        background: #facc15;
        transform: translateX(-105%);
        transition: transform .32s ease;
    }
    .consultation-main .btn-cancel svg {
        width: 17px;
        height: 17px;
        flex: 0 0 17px;
    }
    .consultation-main .btn-cancel:hover,
    .consultation-main .btn-cancel:focus {
        border-color: #facc15;
        color: #70131b;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .14);
        outline: none;
    }
    .consultation-main .btn-cancel:hover::before,
    .consultation-main .btn-cancel:focus::before {
        transform: translateX(0);
    }
    .consultation-form-alert {
        display: grid;
        gap: 5px;
        margin: 0 0 18px;
        padding: 13px 16px;
        border: 1px solid #fca5a5;
        border-left: 4px solid #b91c1c;
        border-radius: 10px;
        background: #fff1f2;
        color: #7f1d1d;
        font-size: .84rem;
        line-height: 1.45;
    }
    .consultation-form-alert strong {
        color: #991b1b;
        font-weight: 800;
    }
    .consultation-form-alert ul {
        margin: 3px 0 0 18px;
        padding: 0;
    }
    .consultation-main .form-group {
        padding: 0;
        border: 0;
        border-radius: 0;
        background: transparent;
        box-shadow: none;
    }
    .consultation-main .form-control {
        min-height: 44px;
        padding: 10px 0;
        border: 0;
        border-bottom: 2px solid var(--clinic-form-maroon);
        border-radius: 0;
        background: transparent;
        box-shadow: none;
    }
    .consultation-main textarea.form-control {
        min-height: 108px;
        padding: 10px 0;
        border-bottom-width: 2px;
    }
    .consultation-main .form-control:focus,
    .consultation-main .form-control:hover {
        border-color: var(--clinic-form-maroon);
        background: transparent;
        box-shadow: 0 2px 0 rgba(127, 29, 45, .12);
    }
    .consultation-main .mar-required {
        border: 0;
        border-bottom: 2px solid var(--clinic-form-maroon);
        border-radius: 0;
        background: transparent;
    }
    .consultation-main .clinic-select-display {
        min-height: 44px;
        padding: 10px 32px 10px 0;
        border: 0;
        border-bottom: 2px solid var(--clinic-form-maroon);
        border-radius: 0;
        background: transparent;
        box-shadow: none;
    }
    .consultation-main .clinic-select-display::before {
        display: none;
    }
    .consultation-main .clinic-select-display::after {
        right: 4px;
    }
    .consultation-main .clinic-select-menu {
        gap: 8px;
        padding: 10px;
        border-radius: 8px;
    }
    .consultation-main .clinic-select-option {
        position: relative;
        isolation: isolate;
        min-height: 38px;
        overflow: hidden;
        padding: 0 12px;
        border: 1px solid #ead3d7;
        border-radius: 8px;
        background: #ffffff;
        color: #70131B;
        font-size: 13px;
        font-weight: 900;
        transform: none;
    }
    .consultation-main .clinic-select-option::after {
        content: "";
        position: absolute;
        z-index: -1;
        top: -40%;
        left: -130%;
        width: 120%;
        height: 180%;
        background: linear-gradient(115deg, rgba(255, 247, 181, 0) 0%, rgba(255, 247, 181, .72) 45%, rgba(255, 247, 181, 0) 100%);
        transform: skewX(-20deg);
        transition: left 1.05s ease;
        pointer-events: none;
    }
    .consultation-main .clinic-select-option:hover,
    .consultation-main .clinic-select-option:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        outline: none;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24);
    }
    .consultation-main .clinic-select-option:hover::after,
    .consultation-main .clinic-select-option:focus-visible::after {
        left: 125%;
    }
    .consultation-main .clinic-select-option.is-selected {
        border-color: #70131B;
        background: #70131B;
        color: #ffffff;
    }
    .referral-details-group {
        display: none;
        margin-top: 14px;
    }
    .referral-details-group.is-visible {
        display: block;
    }
    .referral-details-group .form-help {
        margin-top: 5px;
    }
    .certificate-details-group {
        display: none;
        margin-top: 14px;
    }
    .certificate-details-group.is-visible {
        display: block;
    }

    /* Dark mode overrides for the consultation form's health-profile styling. */
    html[data-theme="dark"] .consultation-main {
        --clinic-form-field: #172033;
        --clinic-form-border: #3b475b;
        color: #f8fafc;
    }
    html[data-theme="dark"] .consultation-main .consult-card {
        border-color: #354158;
        background: #101827;
        box-shadow: 0 12px 28px rgba(0, 0, 0, .24);
    }
    html[data-theme="dark"] .consultation-main .patient-header {
        background:
            radial-gradient(circle at top left, rgba(250, 204, 21, .08), transparent 34%),
            linear-gradient(180deg, #202c3d 0%, #1b2637 100%);
    }
    html[data-theme="dark"] .patient-identity {
        border-bottom-color: #3b475b;
    }
    html[data-theme="dark"] .patient-meta-row + .patient-meta-row,
    html[data-theme="dark"] .patient-consultation-item + .patient-consultation-item {
        border-color: #3b475b;
    }
    html[data-theme="dark"] .patient-meta-icon,
    html[data-theme="dark"] .patient-consultation-item-icon {
        background: rgba(250, 204, 21, .1);
        color: #facc15;
    }
    html[data-theme="dark"] .patient-meta-label,
    html[data-theme="dark"] .patient-consultation-item-copy > span {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .patient-meta-value,
    html[data-theme="dark"] .patient-consultation-item-copy strong {
        color: #f8fafc;
    }
    html[data-theme="dark"] .patient-consultation-summary {
        border-color: #3b475b;
        background: #172033;
    }
    html[data-theme="dark"] .patient-consultation-heading {
        background: linear-gradient(90deg, rgba(143, 34, 48, .3), rgba(143, 34, 48, .12));
    }
    html[data-theme="dark"] .patient-consultation-heading h3 {
        color: #f8fafc !important;
    }
    html[data-theme="dark"] .patient-consultation-item-copy strong.consultation-appointment-number {
        color: #d9f2ff;
    }
    html[data-theme="dark"] .consultation-main .patient-name,
    html[data-theme="dark"] .consultation-main .consultation-date,
    html[data-theme="dark"] .consultation-main .consult-card > h3,
    html[data-theme="dark"] .consultation-main .medicine-header h3 {
        color: #ffffff;
    }
    html[data-theme="dark"] .consultation-main .consult-card > h3,
    html[data-theme="dark"] .consultation-main .medicine-header h3 {
        border-bottom-color: rgba(248, 113, 113, .16);
    }
    html[data-theme="dark"] .consultation-main .consultation-date span,
    html[data-theme="dark"] .consultation-main .form-group label {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .patient-avatar {
        border-color: #263348;
        box-shadow:
            0 0 0 2px rgba(250, 204, 21, .45),
            0 10px 24px rgba(0, 0, 0, .32);
    }
    html[data-theme="dark"] .patient-meta {
        color: #e2e8f0;
    }
    html[data-theme="dark"] .patient-meta-label {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .consultation-main .consultation-date {
        border-color: #465267;
        background: rgba(13, 22, 40, .72);
        color: #ffffff;
    }
    html[data-theme="dark"] .consultation-main .consultation-date .source-walkin {
        color: #111111;
    }
    html[data-theme="dark"] .consultation-main .consultation-date .consultation-appointment-number {
        color: #facc15;
    }
    html[data-theme="dark"] .consult-section-heading {
        border-bottom-color: rgba(250, 204, 21, .24);
        background: linear-gradient(135deg, #70131b 0%, #8f2230 100%);
    }
    html[data-theme="dark"] .consult-section-icon {
        border-color: rgba(250, 204, 21, .34);
    }
    html[data-theme="dark"] .consultation-main .patient-badge {
        border-color: #536076;
        background: #f8fafc;
        color: #1f2937;
    }
    html[data-theme="dark"] .consultation-main .form-group {
        border-color: #3b475b;
        background: #182235;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .025);
    }
    html[data-theme="dark"] .consultation-main .form-control,
    html[data-theme="dark"] .consultation-main .mar-required {
        border-color: #536076;
        background: #0d1628;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .035);
        color: #f8fafc;
        color-scheme: dark;
    }
    html[data-theme="dark"] .consultation-main .form-control:hover {
        border-color: #6b7890;
    }
    html[data-theme="dark"] .consultation-main .form-control:focus,
    html[data-theme="dark"] .consultation-main .mar-required:focus {
        border-color: #facc15;
        background: #111c30;
        box-shadow:
            0 0 0 .18rem rgba(250, 204, 21, .12),
            0 10px 22px rgba(0, 0, 0, .2);
    }
    html[data-theme="dark"] .consultation-main .form-control[readonly] {
        border-color: #465267;
        background: #202a3a;
        color: #dbe4f0;
    }
    html[data-theme="dark"] .consultation-main .form-control::placeholder {
        color: #8491a5;
        opacity: 1;
    }
    html[data-theme="dark"] .consultation-main .form-help {
        color: #fca5a5;
    }
    html[data-theme="dark"] .consultation-main .choice-card {
        border-color: #536076;
        background: #0d1628;
        color: #f8fafc;
    }
    html[data-theme="dark"] .consultation-main .choice-card:hover {
        border-color: #facc15;
        background: #17233a;
    }
    html[data-theme="dark"] .consultation-main .choice-input:checked + .choice-card {
        border-color: #9f1d35;
        background: linear-gradient(135deg, #991b32 0%, #700018 100%);
        color: #ffffff;
    }
    html[data-theme="dark"] .consultation-main .clinic-select-display {
        border-color: #536076;
        background: #0d1628;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .035);
        color: #f8fafc;
    }
    html[data-theme="dark"] .consultation-main .clinic-select-display::before {
        background: #3b475b;
    }
    html[data-theme="dark"] .consultation-main .clinic-select-display::after {
        border-color: #facc15;
    }
    html[data-theme="dark"] .consultation-main .clinic-select-display:hover,
    html[data-theme="dark"] .consultation-main .clinic-select-display.is-open {
        border-color: #facc15;
        box-shadow: 0 0 0 4px rgba(250, 204, 21, .08);
    }
    html[data-theme="dark"] .consultation-main .clinic-select-menu {
        border-color: #465267;
        background: #111827;
        box-shadow: 0 18px 34px rgba(0, 0, 0, .35);
    }
    html[data-theme="dark"] .consultation-main .clinic-select-option {
        border-color: rgba(255, 255, 255, .16) !important;
        background: #223044 !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] .consultation-main .clinic-select-option:hover,
    html[data-theme="dark"] .consultation-main .clinic-select-option.is-selected {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }
    html[data-theme="dark"] .consultation-main .btn-cancel {
        border-color: #facc15;
        background: #273145;
        color: #ffffff;
    }
    html[data-theme="dark"] .consultation-main .btn-cancel:hover {
        border-color: #facc15;
        color: #70131b;
    }
    html[data-theme="dark"] .consultation-main .medicine-entry {
        border-color: #3b475b;
        background: #111827;
        box-shadow: 0 10px 24px rgba(0, 0, 0, .24);
    }
    html[data-theme="dark"] .consultation-main .medicine-entry-title {
        color: #facc15;
    }
    html[data-theme="dark"] .consultation-main .medicine-entry-number {
        background: #8f2230;
        color: #facc15;
    }
    html[data-theme="dark"] .consultation-main .medicine-remove-button {
        border-color: #536076;
        background: #202a3a;
        color: #fca5a5;
    }
    html[data-theme="dark"] .consultation-main .medicine-remove-button:hover,
    html[data-theme="dark"] .consultation-main .medicine-remove-button:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
    }
    html[data-theme="dark"] .consultation-main .medicine-add-button {
        border-color: rgba(250, 204, 21, .46);
        background: #182235;
        color: #facc15;
    }
    html[data-theme="dark"] .consultation-main .medicine-add-button:hover,
    html[data-theme="dark"] .consultation-main .medicine-add-button:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
    }
    html[data-theme="dark"] .consultation-main .medicine-selection-count {
        color: #facc15;
    }
    html[data-theme="dark"] .consultation-main .selected-stock {
        border-color: rgba(250, 204, 21, .24);
        background: #2b2114;
        color: #facc15;
    }
    html[data-theme="dark"] .consultation-main .selected-stock.low {
        border-color: rgba(248, 113, 113, .3);
        background: #351b24;
        color: #fca5a5;
    }
    html[data-theme="dark"] .consultation-form-alert {
        border-color: rgba(248, 113, 113, .46);
        border-left-color: #f87171;
        background: #351b24;
        color: #fecaca;
    }
    html[data-theme="dark"] .consultation-form-alert strong {
        color: #fca5a5;
    }
    html[data-theme="dark"] .consultation-main .form-group {
        border: 0;
        background: transparent;
        box-shadow: none;
    }
    html[data-theme="dark"] .consultation-main .form-control,
    html[data-theme="dark"] .consultation-main .mar-required {
        border: 0;
        border-bottom: 2px solid #facc15;
        border-radius: 0;
        background: transparent;
        box-shadow: none;
        color: #f8fafc;
    }
    html[data-theme="dark"] .consultation-main .form-control:focus,
    html[data-theme="dark"] .consultation-main .form-control:hover {
        border-color: #facc15;
        background: transparent;
        box-shadow: 0 2px 0 rgba(250, 204, 21, .16);
    }
    html[data-theme="dark"] .consultation-main .clinic-select-display {
        border: 0;
        border-bottom: 2px solid #facc15;
        border-radius: 0;
        background: transparent;
        box-shadow: none;
        color: #f8fafc;
    }
    html[data-theme="dark"] .consultation-main .clinic-select-display:hover,
    html[data-theme="dark"] .consultation-main .clinic-select-display.is-open {
        border-color: #facc15;
        background: transparent;
        box-shadow: 0 2px 0 rgba(250, 204, 21, .16);
    }
    .consultation-main input.form-control[data-vital],
    .consultation-main #consultDob {
        border: 0 !important;
        border-bottom: 2px solid var(--clinic-form-maroon) !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }
    .consultation-main input.form-control[data-vital]:hover,
    .consultation-main input.form-control[data-vital]:focus,
    .consultation-main #consultDob:hover,
    .consultation-main #consultDob:focus,
    .consultation-main input.form-control[data-vital].is-valid,
    .consultation-main input.form-control[data-vital].is-invalid {
        border: 0 !important;
        border-bottom: 2px solid var(--clinic-form-maroon) !important;
        box-shadow: 0 2px 0 rgba(127, 29, 45, .12) !important;
    }
    html[data-theme="dark"] .consultation-main input.form-control[data-vital],
    html[data-theme="dark"] .consultation-main #consultDob,
    html[data-theme="dark"] .consultation-main input.form-control[data-vital]:hover,
    html[data-theme="dark"] .consultation-main input.form-control[data-vital]:focus,
    html[data-theme="dark"] .consultation-main input.form-control[data-vital].is-valid,
    html[data-theme="dark"] .consultation-main input.form-control[data-vital].is-invalid,
    html[data-theme="dark"] .consultation-main #consultDob:hover,
    html[data-theme="dark"] .consultation-main #consultDob:focus {
        border: 0 !important;
        border-bottom: 2px solid #facc15 !important;
        background: transparent !important;
        box-shadow: 0 2px 0 rgba(250, 204, 21, .16) !important;
    }

    /* Reference-style physical assessment layout. */
    .consultation-main .physical-assessment-card {
        overflow: hidden;
        padding: 0 24px 18px;
        border-top: 3px solid var(--clinic-form-maroon) !important;
    }
    .physical-assessment-card > .consult-section-heading {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 0 -24px 20px;
        padding: 16px 24px;
        border-bottom: 1px solid rgba(127, 29, 45, .14);
        border-radius: 13px 13px 0 0;
        background: linear-gradient(135deg, #7f1d2d 0%, #991b32 100%);
    }
    .physical-assessment-card > .consult-section-heading .consult-section-icon {
        display: grid;
        flex: 0 0 42px;
        width: 42px;
        height: 42px;
        place-items: center;
        border: 1px solid rgba(255, 255, 255, .35);
        border-radius: 50%;
        background: rgba(255, 255, 255, .12);
        color: var(--clinic-form-yellow);
    }
    .physical-assessment-card > .consult-section-heading .consult-section-icon svg {
        width: 23px;
        height: 23px;
    }
    .physical-assessment-card > .consult-section-heading h3 {
        margin: 2px 0 2px;
        color: #ffffff;
        font-size: 1.11rem;
        font-weight: 800;
        letter-spacing: 0;
    }
    .physical-assessment-card > .physical-dob-group {
        display: grid;
        grid-template-columns: minmax(0, 1.08fr) minmax(250px, .92fr);
        column-gap: 26px;
        row-gap: 8px;
        align-items: center;
        margin: 0 0 22px;
        padding: 0;
    }
    .physical-assessment-card > .physical-dob-group > label {
        grid-column: 1;
        grid-row: 1;
        margin: 0;
        color: #5b6473;
        font-size: .71rem;
        font-weight: 800;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .physical-assessment-card > .physical-dob-group > #consultDob {
        grid-column: 1;
        grid-row: 2;
        min-height: 54px !important;
        padding: 13px 48px 13px 20px !important;
        border: 1px solid #e5e7eb !important;
        border-radius: 10px !important;
        background: linear-gradient(180deg, #ffffff 0%, #fafafa 100%) !important;
        box-shadow: 0 2px 5px rgba(15, 23, 42, .06) !important;
        color: #111827;
        font-size: .98rem;
        font-weight: 700;
    }
    .physical-assessment-card > .physical-dob-group > #consultDob:focus {
        border-color: var(--clinic-form-maroon) !important;
        box-shadow: 0 0 0 3px rgba(127, 29, 45, .1) !important;
    }
    .physical-assessment-card > .physical-dob-group > .form-help {
        grid-column: 2;
        grid-row: 2;
        align-self: center;
        display: flex;
        align-items: center;
        min-height: 44px;
        margin: 0;
        padding: 9px 14px;
        border: 1px solid #dbe6ff;
        border-radius: 8px;
        background: #f5f8ff;
        color: #4b5563;
        font-size: .8rem;
        line-height: 1.45;
    }
    .physical-assessment-card > .physical-dob-group > .form-help::before {
        content: 'i';
        display: inline-grid;
        flex: 0 0 19px;
        width: 19px;
        height: 19px;
        margin-right: 7px;
        place-items: center;
        border: 1px solid #2563eb;
        border-radius: 50%;
        color: #2563eb;
        font-weight: 800;
    }
    .physical-assessment-card > .physical-dob-group > #consultDob::after {
        content: '';
    }
    .physical-assessment-card > .form-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px 18px;
        margin: 0;
    }
    .physical-vitals-heading {
        display: block;
        margin: 4px 0 14px;
        padding-top: 4px;
    }
    .physical-vitals-heading .physical-assessment-icon {
        display: grid;
        flex: 0 0 42px;
        width: 42px;
        height: 42px;
        place-items: center;
        border: 1px solid rgba(127, 29, 45, .1);
        border-radius: 50%;
        background: #fff3f5;
        color: var(--clinic-form-maroon);
    }
    .physical-vitals-heading .physical-assessment-icon svg {
        width: 23px;
        height: 23px;
    }
    .physical-vitals-heading h3 {
        margin: 0;
        color: var(--clinic-form-maroon);
        font-size: 1.05rem;
        font-weight: 800;
        letter-spacing: 0;
    }
    .physical-assessment-card > .form-grid-2 > .form-group {
        display: grid;
        grid-template-columns: 1fr 68px;
        grid-template-rows: auto minmax(29px, auto);
        min-height: 60px;
        margin: 0;
        padding: 0;
        overflow: hidden;
        border: 1px solid #e5e7eb;
        border-radius: 10px;
        background: linear-gradient(180deg, #ffffff 0%, #fafafa 100%);
        box-shadow: 0 2px 5px rgba(15, 23, 42, .06);
    }
    .physical-assessment-card > .form-grid-2 > .form-group > label {
        grid-column: 1;
        grid-row: 1;
        align-self: end;
        margin: 0;
        padding: 8px 10px 0 18px;
        color: #667085;
        font-size: .68rem;
        font-weight: 800;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .physical-assessment-card .physical-vital-unit {
        grid-column: 2;
        grid-row: 1 / span 2;
        display: grid;
        min-width: 68px;
        place-items: center;
        border-left: 1px solid #eceff2;
        background: rgba(127, 29, 45, .035);
        color: #374151;
        font-size: .8rem;
        font-weight: 800;
    }
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control {
        grid-column: 1;
        grid-row: 2;
        min-height: 29px !important;
        padding: 1px 10px 9px 18px !important;
        border: 0 !important;
        border-bottom: 1px solid rgba(127, 29, 45, .38) !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        color: #111827;
        font-size: .95rem;
        font-weight: 700;
    }
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control::placeholder {
        color: #94a3b8;
        opacity: 1;
    }
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control:hover,
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control:focus,
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control.is-valid,
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control.is-invalid {
        border: 0 !important;
        border-bottom: 1px solid rgba(127, 29, 45, .5) !important;
        box-shadow: none !important;
    }
    .physical-assessment-card > .form-grid-2 > .form-group::after {
        grid-column: 2;
        grid-row: 1 / span 2;
        display: grid;
        min-width: 68px;
        place-items: center;
        border-left: 1px solid #eceff2;
        background: rgba(127, 29, 45, .035);
        color: #374151;
        font-size: .8rem;
        font-weight: 800;
    }
    .physical-assessment-card > .form-grid-2 > .form-group:nth-child(1)::after { content: 'ft / in'; }
    .physical-assessment-card > .form-grid-2 > .form-group:nth-child(2)::after { content: 'lbs'; }
    .physical-assessment-card > .form-grid-2 > .form-group:nth-child(3)::after { content: '\00b0C'; }
    .physical-assessment-card > .form-grid-2 > .form-group:nth-child(4)::after { content: 'mmHg'; }
    .physical-assessment-card > .form-grid-2 > .form-group:nth-child(5)::after { content: 'bpm'; }
    .physical-assessment-card > .form-grid-2 > .form-group:nth-child(6)::after { content: 'cpm'; }
    .physical-assessment-card > .form-grid-2 > .form-group > .form-error,
    .physical-assessment-card > .form-grid-2 > .form-group > .form-success {
        grid-column: 1 / -1;
        grid-row: 3;
        margin: 0 10px 6px 18px;
        font-size: .7rem;
    }
    .physical-assessment-card > .form-grid-2 > .form-group > .form-error.form-error-server {
        grid-row: 4;
    }
    .physical-assessment-card > .physical-covid-group {
        display: flex;
        align-items: flex-start;
        flex-direction: column;
        gap: 9px;
        margin: 18px 0 0;
        padding: 0;
    }
    .physical-assessment-card > .physical-covid-group > label {
        margin: 0;
        color: #374151;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .physical-assessment-card > .physical-covid-group .choice-grid {
        display: flex;
        flex: 0 0 auto;
        gap: 8px;
        width: 250px;
        margin: 0;
    }
    .physical-assessment-card > .physical-covid-group .choice-grid > label {
        flex: 1 1 0;
        min-width: 0;
    }
    .physical-assessment-card > .physical-covid-group .choice-card {
        position: relative;
        overflow: hidden;
        min-height: 44px;
        padding: 10px 14px;
        border-radius: 10px;
        font-size: .84rem;
        isolation: isolate;
        transition: border-color .2s ease, background-color .2s ease, color .2s ease, box-shadow .2s ease, transform .2s ease;
    }
    .physical-assessment-card > .physical-covid-group .choice-card::before {
        content: "";
        position: absolute;
        z-index: -1;
        inset: 0;
        background: linear-gradient(110deg, transparent 0%, rgba(255, 245, 180, .9) 45%, transparent 72%);
        transform: translateX(-120%);
        transition: transform .45s ease;
    }
    .physical-assessment-card > .physical-covid-group .choice-card:hover {
        border-color: var(--clinic-form-yellow);
        background: var(--clinic-form-yellow);
        color: var(--clinic-form-maroon);
        box-shadow: 0 8px 18px rgba(250, 204, 21, .25);
        transform: translateY(-1px);
    }
    .physical-assessment-card > .physical-covid-group .choice-card:hover::before {
        transform: translateX(120%);
    }
    .physical-assessment-card > .physical-covid-group .choice-input:checked + .choice-card {
        border-color: transparent;
        background: linear-gradient(135deg, var(--clinic-form-maroon) 0%, var(--clinic-form-maroon-dark) 100%);
        color: #ffffff;
    }
    .physical-covid-date-group {
        display: none;
        width: min(100%, 360px);
        margin-top: 6px;
    }
    .physical-covid-date-group.is-visible {
        display: block;
    }
    .physical-covid-date-group > label {
        display: block;
        margin: 0 0 7px;
        color: #374151;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .physical-covid-date-group > .form-control {
        min-height: 44px;
        padding: 10px 0;
    }
    .physical-covid-date-group > .form-error {
        margin: 6px 0 0;
    }
    .consultation-main .visit-details-card {
        position: relative;
        z-index: 5;
        overflow: visible;
        padding: 0 24px 24px;
        border-top: 3px solid var(--clinic-form-maroon) !important;
    }
    .visit-details-card > .consult-section-heading {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 0 -24px 22px;
        padding: 16px 24px;
        border-bottom: 1px solid rgba(127, 29, 45, .14);
        border-radius: 13px 13px 0 0;
        background: linear-gradient(135deg, #7f1d2d 0%, #991b32 100%);
    }
    .visit-details-card > .consult-section-heading .consult-section-icon {
        display: grid;
        flex: 0 0 42px;
        width: 42px;
        height: 42px;
        place-items: center;
        border: 1px solid rgba(250, 204, 21, .58);
        border-radius: 10px;
        background: rgba(255, 255, 255, .1);
        color: var(--clinic-form-yellow);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .12);
    }
    .visit-details-card > .consult-section-heading .consult-section-icon svg {
        width: 23px;
        height: 23px;
    }
    .visit-details-card > .consult-section-heading h3 {
        margin: 2px 0 2px;
        color: #ffffff;
        font-size: 1.11rem;
        font-weight: 850;
        letter-spacing: 0;
    }
    .visit-details-card > .form-group {
        margin-bottom: 18px;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: transparent;
        box-shadow: none;
    }
    .visit-details-card > .form-group:last-child {
        margin-bottom: 0;
    }
    .visit-details-card > .form-group > label {
        margin-bottom: 7px;
        color: #374151;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .04em;
    }
    .visit-subsection {
        position: relative;
        display: grid;
        gap: 16px;
        padding: 0 36px 22px;
    }
    .visit-subsection + .visit-subsection {
        margin: 0 -24px -24px;
        padding: 26px 60px 24px;
        border-top: 1px solid #eef1f5;
        background: linear-gradient(180deg, #ffffff 0%, #fbfdff 100%);
    }
    .visit-subsection-heading {
        display: flex;
        align-items: center;
        gap: 12px;
        width: fit-content;
        margin: 0 0 2px -36px;
        color: var(--clinic-form-maroon);
    }
    .visit-subsection-icon {
        display: grid;
        width: 38px;
        height: 38px;
        flex: 0 0 38px;
        place-items: center;
        border: 1px solid rgba(127, 29, 45, .12);
        border-radius: 50%;
        background: #fff3f5;
        color: var(--clinic-form-maroon);
    }
    .visit-subsection-icon svg {
        width: 20px;
        height: 20px;
    }
    .visit-subsection-heading h4 {
        margin: 0;
        color: var(--clinic-form-maroon);
        font-size: 1rem;
        font-weight: 850;
        letter-spacing: 0;
    }
    .visit-details-card .visit-field {
        margin: 0;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: transparent;
        box-shadow: none;
    }
    .visit-details-card .visit-field > label {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0 0 7px;
        color: #374151;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .visit-field-badge {
        display: inline-flex;
        align-items: center;
        min-height: 20px;
        padding: 3px 8px;
        border-radius: 999px;
        background: #f7e9ec;
        color: var(--clinic-form-maroon);
        font-size: .64rem;
        font-weight: 850;
        letter-spacing: 0;
        text-transform: none;
    }
    .visit-field-badge.is-muted {
        background: #eef0f3;
        color: #64748b;
    }
    .visit-details-card .visit-field > .form-control,
    .visit-details-card .visit-field .clinic-select-display {
        min-height: 44px;
        padding: 10px 44px 10px 14px;
        border: 1px solid #d9e1ec;
        border-radius: 8px;
        background: #ffffff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, .06);
        color: #111827;
    }
    .visit-details-card .visit-field > textarea.form-control {
        min-height: 78px;
        padding: 12px 14px;
        resize: vertical;
    }
    .visit-details-card .visit-field > .form-control:hover,
    .visit-details-card .visit-field > .form-control:focus,
    .visit-details-card .visit-field .clinic-select-display:hover,
    .visit-details-card .visit-field .clinic-select-display.is-open {
        border-color: rgba(127, 29, 45, .42);
        box-shadow: 0 0 0 3px rgba(127, 29, 45, .08);
    }
    .visit-details-card .visit-field .clinic-select-display::after {
        right: 18px;
    }
    .visit-details-card .visit-field .clinic-select-menu {
        z-index: 120;
        border-radius: 8px;
    }
    .visit-details-card .visit-field .clinic-select-shell.is-open {
        z-index: 120;
    }
    .visit-details-card .visit-field .form-help {
        display: flex;
        align-items: center;
        min-height: 36px;
        margin-top: 8px;
        padding: 8px 12px;
        border: 1px solid #dbe6ff;
        border-radius: 6px;
        background: #f5f8ff;
        color: #4b5563;
        font-size: .78rem;
        font-weight: 650;
    }
    .visit-details-card .visit-field .form-help::before {
        content: 'i';
        display: inline-grid;
        width: 18px;
        height: 18px;
        flex: 0 0 18px;
        margin-right: 8px;
        place-items: center;
        border: 1px solid #2563eb;
        border-radius: 50%;
        color: #2563eb;
        font-weight: 850;
    }
    html[data-theme="dark"] .consultation-main .physical-assessment-card {
        border-top-color: #facc15 !important;
        background: #101827;
    }
    html[data-theme="dark"] .physical-assessment-card > .consult-section-heading {
        border-bottom-color: rgba(250, 204, 21, .18);
        background: linear-gradient(135deg, #70131b 0%, #8f2230 100%);
    }
    html[data-theme="dark"] .physical-assessment-card > .consult-section-heading .consult-section-icon {
        border-color: rgba(250, 204, 21, .35);
        background: rgba(127, 29, 45, .55);
        color: #facc15;
    }
    html[data-theme="dark"] .physical-assessment-card > .consult-section-heading h3,
    html[data-theme="dark"] .physical-vitals-heading h3 {
        color: #ffffff;
    }
    html[data-theme="dark"] .physical-vitals-heading .physical-assessment-icon {
        border-color: rgba(250, 204, 21, .35);
        background: rgba(127, 29, 45, .55);
        color: #facc15;
    }
    html[data-theme="dark"] .physical-assessment-card > .physical-dob-group > label,
    html[data-theme="dark"] .physical-assessment-card > .physical-covid-group > label,
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > label {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .physical-assessment-card > .physical-dob-group > #consultDob,
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group {
        border-color: #3b475b !important;
        background: #182235 !important;
        box-shadow: none !important;
    }
    html[data-theme="dark"] .physical-assessment-card > .physical-dob-group > #consultDob,
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > input.form-control {
        color: #ffffff;
    }
    .physical-assessment-card > .physical-dob-group > #consultDob:disabled {
        opacity: 1;
        cursor: default;
    }
    html[data-theme="dark"] .physical-assessment-card > .physical-dob-group > #consultDob:focus {
        border-color: #facc15 !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .12) !important;
    }
    html[data-theme="dark"] .physical-assessment-card > .physical-dob-group > .form-help {
        border-color: #3b475b;
        background: #111c30;
        color: #cbd5e1;
    }
    html[data-theme="dark"] .physical-assessment-card > .physical-dob-group > .form-help::before {
        border-color: #facc15;
        color: #facc15;
    }
    html[data-theme="dark"] .physical-assessment-card > .physical-covid-group .choice-card:hover {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .18);
    }
    html[data-theme="dark"] .physical-assessment-card > .physical-covid-group .choice-input:checked + .choice-card {
        border-color: #9f1d35;
        background: linear-gradient(135deg, #991b32 0%, #700018 100%);
        color: #ffffff;
    }
    html[data-theme="dark"] .physical-covid-date-group > label {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .consultation-main .visit-details-card {
        border-top-color: #facc15 !important;
        background: #101827;
    }
    html[data-theme="dark"] .visit-details-card > .consult-section-heading {
        border-bottom-color: rgba(250, 204, 21, .18);
        background: linear-gradient(135deg, #70131b 0%, #8f2230 100%);
    }
    html[data-theme="dark"] .visit-details-card > .consult-section-heading .consult-section-icon {
        border-color: rgba(250, 204, 21, .35);
        background: rgba(127, 29, 45, .55);
        color: #facc15;
    }
    html[data-theme="dark"] .visit-details-card > .form-group > label {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .visit-subsection + .visit-subsection {
        border-top-color: #263449;
        background: #101827;
    }
    html[data-theme="dark"] .visit-subsection-heading h4 {
        color: #ffffff;
    }
    html[data-theme="dark"] .visit-subsection-icon {
        border-color: rgba(250, 204, 21, .35);
        background: rgba(127, 29, 45, .55);
        color: #facc15;
    }
    html[data-theme="dark"] .visit-details-card .visit-field > label {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .visit-details-card .visit-field > .form-control,
    html[data-theme="dark"] .visit-details-card .visit-field .clinic-select-display {
        border-color: #3b475b;
        background: #182235;
        color: #ffffff;
    }
    html[data-theme="dark"] .visit-details-card .visit-field .form-help {
        border-color: #3b475b;
        background: #111c30;
        color: #cbd5e1;
    }
    html[data-theme="dark"] .visit-details-card .visit-field .form-help::before {
        border-color: #facc15;
        color: #facc15;
    }
    html[data-theme="dark"] .consultation-main .clinic-select-option.is-selected {
        border-color: #9f1d2d !important;
        background: #9f1d2d !important;
        color: #ffffff !important;
    }
    .consultation-main .medicine-dispensing-card {
        position: relative;
        overflow: visible;
        padding: 0 24px 24px;
        border-top: 3px solid var(--clinic-form-maroon) !important;
    }
    .medicine-dispensing-card .medicine-header {
        display: block;
        width: auto;
        margin: 0 -24px 24px;
    }
    .medicine-dispensing-card .medicine-header .consult-section-heading {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 0;
        padding: 16px 24px;
        border-bottom: 1px solid rgba(127, 29, 45, .14);
        border-radius: 13px 13px 0 0;
        background: linear-gradient(135deg, #7f1d2d 0%, #991b32 100%);
        box-shadow: 0 8px 18px rgba(112, 19, 27, .14);
    }
    .medicine-dispensing-card .medicine-header .consult-section-icon {
        display: grid;
        width: 42px;
        height: 42px;
        flex: 0 0 42px;
        place-items: center;
        border: 1px solid rgba(250, 204, 21, .58);
        border-radius: 10px;
        background: rgba(255, 255, 255, .1);
        color: var(--clinic-form-yellow);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .12);
    }
    .medicine-dispensing-card .medicine-header .consult-section-icon svg {
        width: 23px;
        height: 23px;
    }
    .medicine-dispensing-card .medicine-header .consult-section-copy h3 {
        margin: 2px 0 2px;
        color: #ffffff !important;
        font-size: 1.11rem !important;
        font-weight: 850;
        letter-spacing: 0;
    }
    .medicine-dispensing-card .medicine-entries {
        display: grid;
        grid-template-columns: 1fr;
        gap: 16px;
    }
    .medicine-dispensing-card .medicine-entries.is-multi {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .medicine-dispensing-card .medicine-entries.is-multi.is-odd .medicine-entry.is-visible:last-child {
        grid-column: 1 / -1;
    }
    .medicine-dispensing-card .medicine-entry {
        min-width: 0;
        padding: 18px 20px;
        border: 1px solid rgba(127, 29, 45, .14);
        border-radius: 8px;
        background: #ffffff;
        box-shadow: 0 8px 18px rgba(15, 23, 42, .08);
    }
    .medicine-dispensing-card .medicine-entry-head {
        margin-bottom: 18px;
    }
    .medicine-dispensing-card .medicine-entry-title {
        gap: 10px;
        color: var(--clinic-form-maroon);
        font-size: .88rem;
        font-weight: 850;
        letter-spacing: .03em;
    }
    .medicine-dispensing-card .medicine-entry-number {
        width: 28px;
        height: 28px;
        border-radius: 6px;
        background: var(--clinic-form-maroon);
        color: #ffffff;
        font-size: .82rem;
        font-weight: 850;
    }
    .medicine-dispensing-card .medicine-remove-button {
        width: 36px;
        height: 36px;
        border-color: #efd2d7;
        border-radius: 8px;
        background: #fffafb;
    }
    .medicine-dispensing-card .medicine-remove-button:hover,
    .medicine-dispensing-card .medicine-remove-button:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: var(--clinic-form-maroon);
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24);
        transform: translateY(-1px);
        outline: none;
    }
    .medicine-dispensing-card .medicine-entry .form-group {
        margin-bottom: 14px;
    }
    .medicine-dispensing-card .medicine-entry .form-group > label {
        margin-bottom: 8px;
        color: #4b5563;
        font-size: .74rem;
        font-weight: 850;
        letter-spacing: .04em;
    }
    .medicine-dispensing-card .medicine-entry .clinic-select-display,
    .medicine-dispensing-card .medicine-entry .form-control {
        min-height: 50px;
        border: 1px solid #d9e1ec;
        border-radius: 8px;
        background: #ffffff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, .05);
    }
    .medicine-dispensing-card .medicine-entry .clinic-select-display {
        padding: 12px 56px 12px 14px;
    }
    .medicine-dispensing-card .medicine-entry input[data-medicine-quantity] {
        box-sizing: border-box;
        padding: 12px 30px 12px 16px !important;
    }
    .medicine-dispensing-card .medicine-entry .clinic-select-display::after {
        right: 22px;
    }
    .medicine-dispensing-card .medicine-add-row {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        gap: 18px;
        margin-top: 18px;
    }
    .medicine-dispensing-card .medicine-add-button {
        min-height: 50px;
        border-radius: 8px;
        background: #fffdfd;
        color: var(--clinic-form-maroon);
        font-size: .86rem;
        font-weight: 850;
    }
    .medicine-dispensing-card .medicine-selection-count {
        color: var(--clinic-form-maroon);
        font-size: .86rem;
        font-weight: 850;
    }
    html[data-theme="dark"] .consultation-main .medicine-dispensing-card {
        border-top-color: #facc15 !important;
        background: #101827;
    }
    html[data-theme="dark"] .medicine-dispensing-card .medicine-header .consult-section-heading {
        border-bottom-color: rgba(250, 204, 21, .18);
        background: linear-gradient(135deg, #70131b 0%, #8f2230 100%);
    }
    html[data-theme="dark"] .medicine-dispensing-card .medicine-entry {
        border-color: #3b475b;
        background: #111827;
        box-shadow: 0 10px 24px rgba(0, 0, 0, .24);
    }
    html[data-theme="dark"] .medicine-dispensing-card .medicine-entry .clinic-select-display,
    html[data-theme="dark"] .medicine-dispensing-card .medicine-entry .form-control {
        border-color: #3b475b;
        background: #182235;
        color: #ffffff;
    }
    html[data-theme="dark"] .medicine-dispensing-card .medicine-entry .form-group > label {
        color: #cbd5e1;
    }
    .supply-dispensing-card:not(.is-open) { padding-bottom: 0; }
    .supply-dispensing-card:not(.is-open) .medicine-header { margin-bottom: 0; }
    .supply-dispensing-card:not(.is-open) .medicine-header .consult-section-heading {
        border-radius: 13px; background: linear-gradient(120deg, #fff8fa, #f7edf0); box-shadow: none;
    }
    .supply-dispensing-card:not(.is-open) .medicine-header .consult-section-copy h3 { color: var(--clinic-form-maroon) !important; }
    .supply-dispensing-card:not(.is-open) .medicine-header .consult-section-copy p { color: #64748b !important; }
    .supply-dispensing-card .medicine-header .consult-section-copy { min-width: 0; }
    .supply-dispensing-card .supply-toggle-button {
        display: inline-flex; align-items: center; justify-content: center; gap: 7px; flex: 0 0 auto;
        margin-left: auto; min-height: 36px; padding: 7px 12px; border: 1px solid #9f1933;
        border-radius: 7px; background: #fff7f8; color: #8b1028; font: inherit; font-size: .75rem; font-weight: 850;
        cursor: pointer; transition: background .18s ease, color .18s ease, transform .18s ease;
    }
    .supply-dispensing-card.is-open .supply-toggle-button { border-color: rgba(255,255,255,.5); background: transparent; color: #fff; }
    .supply-dispensing-card .supply-toggle-button:hover,
    .supply-dispensing-card .supply-toggle-button:focus-visible { background: #facc15; border-color: #facc15; color: #70131b; transform: translateY(-1px); outline: none; }
    .supply-dispensing-card .supply-toggle-button:disabled { opacity: .5; cursor: not-allowed; transform: none; }
    .supply-dispensing-card .supply-toggle-button svg { display: block; width: 17px; height: 17px; }
    .supply-dispensing-card .supply-toggle-button [hidden],
    .supply-dispensing-card .supply-dispensing-body[hidden] { display: none !important; }
    .supply-dispensing-card .supply-entry-fields { display: grid; gap: 12px; }
    .supply-dispensing-card .supply-entry-fields .form-group { margin-bottom: 0; }
    .supply-dispensing-card .supply-quantity-group { display: none; }
    .supply-dispensing-card .supply-quantity-group.is-visible { display: block; }
    .supply-dispensing-card input[data-supply-quantity] { box-sizing: border-box; padding: 12px 30px 12px 16px !important; }
    .supply-dispensing-card .supply-preview-note,
    .supply-dispensing-card .supply-empty-note { margin: 12px 0 0; color: #64748b; font-size: .75rem; }
    .supply-dispensing-card:not(.is-open) .supply-empty-note { margin: 0 0 16px; }
    html[data-theme="dark"] .supply-dispensing-card:not(.is-open) .medicine-header .consult-section-heading {
        background: linear-gradient(120deg, #1c2637, #251b2c); border-bottom-color: #3b475b;
    }
    html[data-theme="dark"] .supply-dispensing-card:not(.is-open) .medicine-header .consult-section-copy h3 { color: #fff !important; }
    html[data-theme="dark"] .supply-dispensing-card:not(.is-open) .medicine-header .consult-section-copy p,
    html[data-theme="dark"] .supply-dispensing-card .supply-preview-note,
    html[data-theme="dark"] .supply-dispensing-card .supply-empty-note { color: #cbd5e1 !important; }
    html[data-theme="dark"] .supply-dispensing-card:not(.is-open) .supply-toggle-button { background: #182235; color: #facc15; border-color: #facc15; }
    html[data-theme="dark"] .supply-dispensing-card .supply-toggle-button:hover,
    html[data-theme="dark"] .supply-dispensing-card .supply-toggle-button:focus-visible { background: #facc15; color: #70131b; }
    @media (max-width: 680px) {
        .supply-dispensing-card .medicine-header .consult-section-heading { flex-wrap: wrap; }
        .supply-dispensing-card .supply-toggle-button { margin-left: 0; width: 100%; }
    }
    .consultation-main .clinical-findings-card {
        position: relative;
        z-index: 3;
        overflow: visible;
        padding: 0 24px 24px;
        border-top: 3px solid var(--clinic-form-maroon) !important;
    }
    .clinical-findings-card > .consult-section-heading {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 0 -24px 18px;
        padding: 16px 24px;
        border-bottom: 1px solid rgba(127, 29, 45, .14);
        border-radius: 13px 13px 0 0;
        background: linear-gradient(135deg, #7f1d2d 0%, #991b32 100%);
        box-shadow: 0 8px 18px rgba(112, 19, 27, .14);
    }
    .clinical-findings-card > .consult-section-heading .consult-section-icon {
        display: grid;
        width: 42px;
        height: 42px;
        flex: 0 0 42px;
        place-items: center;
        border: 1px solid rgba(250, 204, 21, .58);
        border-radius: 10px;
        background: rgba(255, 255, 255, .1);
        color: var(--clinic-form-yellow);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .12);
    }
    .clinical-findings-card > .consult-section-heading .consult-section-icon svg {
        width: 22px;
        height: 22px;
    }
    .clinical-findings-card > .form-group {
        margin-bottom: 14px;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: transparent;
        box-shadow: none;
    }
    .clinical-findings-card > .form-group > label {
        margin: 0 0 7px;
        color: #374151;
        font-size: .72rem;
        font-weight: 850;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .clinical-recommendation-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 18px;
        margin-bottom: 14px;
    }
    .clinical-recommendation-column { min-width: 0; }
    .clinical-recommendation-column .form-group { margin-bottom: 14px; }
    .clinical-recommendation-column .form-group > label {
        display: block;
        margin: 0 0 7px;
        color: #374151;
        font-size: .72rem;
        font-weight: 850;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .clinical-recommendation-column .form-group > .form-control,
    .clinical-recommendation-column .form-group .clinic-select-display {
        min-height: 44px;
        padding: 10px 44px 10px 14px;
        border: 1px solid #d9e1ec;
        border-radius: 8px;
        background: #ffffff;
        color: #111827;
    }
    .clinical-recommendation-column .form-group > .form-help {
        display: block;
        margin-top: 8px;
        color: #9a3412;
        font-size: .76rem;
    }
    .laboratory-imaging-request-group { display: none; }
    .laboratory-imaging-request-group.is-visible { display: block; }
    @media (max-width: 760px) {
        .clinical-recommendation-grid { grid-template-columns: 1fr; }
    }
    .clinical-findings-card > .form-group > .form-control,
    .clinical-findings-card > .form-group .clinic-select-display {
        min-height: 44px;
        padding: 10px 44px 10px 14px;
        border: 1px solid #d9e1ec;
        border-radius: 8px;
        background: #ffffff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, .06);
        color: #111827;
    }
    .clinical-findings-card > .form-group textarea.form-control {
        min-height: 78px;
        padding: 12px 14px;
        resize: vertical;
    }
    .clinical-findings-card > .form-group > .form-control:hover,
    .clinical-findings-card > .form-group > .form-control:focus,
    .clinical-findings-card > .form-group .clinic-select-display:hover,
    .clinical-findings-card > .form-group .clinic-select-display.is-open {
        border-color: rgba(127, 29, 45, .42);
        box-shadow: 0 0 0 3px rgba(127, 29, 45, .08);
    }
    .clinical-findings-card > .form-group .clinic-select-display::after {
        right: 18px;
    }
    .clinical-findings-card > .form-group .clinic-select-shell.is-open,
    .clinical-findings-card > .form-group .clinic-select-menu {
        z-index: 120;
    }
    .clinical-findings-card > .form-group > .form-help {
        display: flex;
        align-items: center;
        min-height: 34px;
        margin-top: 8px;
        padding: 8px 12px;
        border: 1px solid #f8ddb0;
        border-radius: 6px;
        background: #fff8e6;
        color: #9a3412;
        font-size: .76rem;
        font-weight: 650;
    }
    .clinical-findings-card > .form-group > .form-help::before {
        content: 'i';
        display: inline-grid;
        width: 18px;
        height: 18px;
        flex: 0 0 18px;
        margin-right: 8px;
        place-items: center;
        border: 1px solid #f59e0b;
        border-radius: 50%;
        color: #f59e0b;
        font-weight: 850;
    }
    .clinical-findings-card .referral-details-group {
        margin-top: 0;
    }
    html[data-theme="dark"] .consultation-main .clinical-findings-card {
        border-top-color: #facc15 !important;
        background: #101827;
    }
    html[data-theme="dark"] .clinical-findings-card > .consult-section-heading {
        border-bottom-color: rgba(250, 204, 21, .18);
        background: linear-gradient(135deg, #70131b 0%, #8f2230 100%);
    }
    html[data-theme="dark"] .clinical-findings-card > .consult-section-heading .consult-section-icon {
        border-color: rgba(250, 204, 21, .35);
        background: rgba(127, 29, 45, .55);
        color: #facc15;
    }
    html[data-theme="dark"] .clinical-findings-card > .form-group > label {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .clinical-recommendation-column .form-group > label { color: #cbd5e1; }
    html[data-theme="dark"] .clinical-recommendation-column .form-group > .form-control,
    html[data-theme="dark"] .clinical-recommendation-column .form-group .clinic-select-display {
        border-color: #3b475b;
        background: #182235;
        color: #ffffff;
    }
    html[data-theme="dark"] .clinical-recommendation-column .form-group > .form-help { color: #fde68a; }
    html[data-theme="dark"] .clinical-findings-card > .form-group > .form-control,
    html[data-theme="dark"] .clinical-findings-card > .form-group .clinic-select-display {
        border-color: #3b475b;
        background: #182235;
        color: #ffffff;
    }
    html[data-theme="dark"] .clinical-findings-card > .form-group > .form-help {
        border-color: rgba(250, 204, 21, .22);
        background: #1f2430;
        color: #fde68a;
    }
    html[data-theme="dark"] .clinical-findings-card > .form-group > .form-help::before {
        border-color: #facc15;
        color: #facc15;
    }
    @media (max-width: 980px) {
        .medicine-dispensing-card .medicine-entries.is-multi {
            grid-template-columns: 1fr;
        }
    }
    html[data-theme="dark"] .physical-assessment-card .physical-vital-unit {
        border-left-color: #3b475b;
        background: #202a3a;
        color: #facc15;
    }
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group::after {
        border-left-color: #3b475b;
        background: #202a3a;
        color: #facc15;
    }
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > input.form-control,
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > input.form-control:hover,
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > input.form-control:focus,
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > input.form-control.is-valid,
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > input.form-control.is-invalid {
        border: 0 !important;
        border-bottom: 1px solid rgba(250, 204, 21, .58) !important;
        box-shadow: none !important;
    }
    @media (max-width: 820px) {
        .physical-assessment-card {
            padding-right: 16px;
            padding-left: 16px;
        }
        .physical-assessment-card > .consult-section-heading {
            margin-right: -16px;
            margin-left: -16px;
            padding-right: 16px;
            padding-left: 16px;
        }
        .physical-assessment-card > .physical-dob-group {
            grid-template-columns: 1fr;
            gap: 10px;
        }
        .physical-assessment-card > .physical-dob-group > label,
        .physical-assessment-card > .physical-dob-group > #consultDob,
        .physical-assessment-card > .physical-dob-group > .form-help {
            grid-column: 1;
        }
        .physical-assessment-card > .physical-dob-group > .form-help { grid-row: 3; }
        .physical-assessment-card > .form-grid-2 {
            grid-template-columns: 1fr;
        }
        .visit-subsection,
        .visit-subsection + .visit-subsection {
            margin-right: -16px;
            margin-left: -16px;
            padding-right: 16px;
            padding-left: 16px;
        }
    }
    @media (max-width: 520px) {
        .physical-assessment-card > .physical-covid-group .choice-grid {
            width: 100%;
            max-width: 250px;
        }
    }
    @media (max-width: 820px) {
        .consultation-main .patient-header {
            padding: 13px 15px 14px;
        }
        .patient-identity {
            grid-template-columns: 94px minmax(0, 1fr);
            gap: 14px;
            padding-bottom: 12px;
        }
        .patient-avatar {
            width: 94px;
            height: 94px;
            flex-basis: 94px;
        }
        .patient-identity-topline {
            gap: 12px;
        }
        .patient-meta-icon {
            width: 36px;
            height: 36px;
            flex-basis: 36px;
        }
        .patient-meta-icon svg {
            width: 20px;
            height: 20px;
        }
        .patient-consultation-details {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            row-gap: 15px;
        }
        .patient-consultation-item:nth-child(2) {
            border-left: 1px solid rgba(148, 163, 184, .34);
        }
        .patient-consultation-item:nth-child(3) {
            grid-column: 1 / -1;
            padding-top: 10px;
            border-top: 1px solid rgba(148, 163, 184, .24);
            border-left: 0;
        }
        html[data-theme="dark"] .patient-consultation-item:nth-child(2) {
            border-left-color: #3b475b;
        }
        html[data-theme="dark"] .patient-consultation-item:nth-child(3) {
            border-top-color: #3b475b;
        }
    }
    @media (max-width: 600px) {
        .consultation-main .patient-header {
            padding: 15px 14px 16px;
        }
        .patient-identity {
            grid-template-columns: 78px minmax(0, 1fr);
            gap: 12px;
        }
        .patient-avatar {
            width: 78px;
            height: 78px;
            flex-basis: 78px;
            border-radius: 11px;
        }
        .patient-identity-topline {
            align-items: flex-start;
            flex-direction: column;
            gap: 10px;
            margin-bottom: 12px;
        }
        .consultation-main .patient-name {
            font-size: 1.4rem;
        }
        .consultation-main .patient-badges {
            gap: 6px;
        }
        .consultation-main .patient-badge {
            padding: 5px 8px;
            font-size: .62rem;
        }
        .consultation-main .consultation-source-badge {
            min-height: 38px;
            padding: 7px 11px;
            font-size: .72rem;
        }
        .consultation-source-badge svg {
            width: 22px;
            height: 22px;
            flex-basis: 22px;
        }
        .patient-meta {
            grid-template-columns: minmax(0, 1fr);
        }
        .patient-meta-row,
        .patient-meta-row + .patient-meta-row {
            gap: 10px;
            padding: 9px 0;
            border-left: 0;
        }
        .patient-meta-row + .patient-meta-row {
            border-top: 1px solid rgba(148, 163, 184, .24);
        }
        html[data-theme="dark"] .patient-meta-row + .patient-meta-row {
            border-top-color: #3b475b;
        }
        .patient-meta-icon {
            width: 38px;
            height: 38px;
            flex-basis: 38px;
        }
        .patient-meta-icon svg {
            width: 21px;
            height: 21px;
        }
        .patient-meta-label {
            font-size: .77rem;
        }
        .patient-meta-value {
            font-size: .86rem;
        }
        .patient-consultation-summary {
            margin-top: 14px;
        }
        .patient-consultation-heading {
            gap: 11px;
            min-height: 54px;
            padding: 7px 13px;
        }
        .patient-consultation-heading-icon {
            width: 38px;
            height: 38px;
            flex-basis: 38px;
        }
        .patient-consultation-heading h3 {
            font-size: 1.05rem !important;
        }
        .patient-consultation-details {
            grid-template-columns: minmax(0, 1fr);
            gap: 0;
            padding: 4px 14px 8px;
        }
        .patient-consultation-item,
        .patient-consultation-item:nth-child(2),
        .patient-consultation-item:nth-child(3) {
            grid-column: auto;
            gap: 12px;
            padding: 10px 0;
            border: 0;
            border-top: 1px solid rgba(148, 163, 184, .24);
        }
        .patient-consultation-item:first-child {
            border-top: 0;
        }
        html[data-theme="dark"] .patient-consultation-item,
        html[data-theme="dark"] .patient-consultation-item:nth-child(2),
        html[data-theme="dark"] .patient-consultation-item:nth-child(3) {
            border-top-color: #3b475b;
        }
        .patient-consultation-item-icon {
            width: 36px;
            height: 36px;
            flex-basis: 36px;
        }
        .patient-consultation-item-icon svg {
            width: 20px;
            height: 20px;
        }
        .patient-consultation-item-copy > span {
            font-size: .74rem;
        }
        .patient-consultation-item-copy strong {
            font-size: .92rem;
        }
        .patient-consultation-item-copy strong.consultation-appointment-number {
            font-size: .87rem;
        }
    }

    /* Subtle blue border for prefilled or populated fields */
    .consultation-main .form-control.has-value,
    .consultation-main .clinic-select-display.has-value,
    .consultation-main input.form-control[data-vital].has-value,
    .consultation-main #consultDob.has-value {
        border-color: #3b82f6 !important;
        border-bottom-color: #3b82f6 !important;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12) !important;
    }
    .physical-assessment-card > .form-grid-2 > .form-group.has-value {
        border-color: #93c5fd !important;
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.15) !important;
    }
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control.has-value {
        border-bottom-color: #3b82f6 !important;
    }

    /* Dark mode subtle blue border */
    html[data-theme="dark"] .consultation-main .form-control.has-value,
    html[data-theme="dark"] .consultation-main .clinic-select-display.has-value,
    html[data-theme="dark"] .consultation-main input.form-control[data-vital].has-value,
    html[data-theme="dark"] .consultation-main #consultDob.has-value {
        border-color: #60a5fa !important;
        border-bottom-color: #60a5fa !important;
        box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.18) !important;
    }
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group.has-value {
        border-color: #3b82f6 !important;
        box-shadow: 0 0 0 2px rgba(96, 165, 250, 0.2) !important;
    }
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > input.form-control.has-value {
        border-bottom-color: #60a5fa !important;
    }

    /* Remove the old yellow top accent from consultation section containers. */
    .consultation-main .physical-assessment-card,
    .consultation-main .visit-details-card,
    .consultation-main .medicine-dispensing-card,
    .consultation-main .clinical-findings-card,
    html[data-theme="dark"] .consultation-main .physical-assessment-card,
    html[data-theme="dark"] .consultation-main .visit-details-card,
    html[data-theme="dark"] .consultation-main .medicine-dispensing-card,
    html[data-theme="dark"] .consultation-main .clinical-findings-card {
        border-top: 0 !important;
    }

    /* Final consultation controls: shared dropdown and action-button treatment. */
    .consultation-main .clinic-select-display {
        min-height: 44px !important;
        padding: 10px 44px 10px 14px !important;
        border: 1px solid rgba(250, 204, 21, .18) !important;
        border-radius: 8px !important;
        background: #182235 !important;
        color: #f8fafc !important;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .035), 0 4px 12px rgba(0, 0, 0, .16) !important;
        font-size: .86rem;
        font-weight: 800;
        transform: none;
        transition: background-color .2s ease, border-color .2s ease, box-shadow .2s ease, color .2s ease, transform .2s ease;
    }
    .consultation-main .clinic-select-display::before {
        display: none !important;
    }
    .consultation-main .clinic-select-display::after {
        right: 16px !important;
        border-color: #facc15 !important;
    }
    .consultation-main .clinic-select-display:hover,
    .consultation-main .clinic-select-display.is-open,
    .consultation-main .clinic-select-display:focus-visible {
        border-color: #facc15 !important;
        background: #202d42 !important;
        color: #ffffff !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .10), 0 10px 20px rgba(0, 0, 0, .2) !important;
        outline: none;
        transform: translateY(-1px);
    }
    .consultation-main .clinic-select-menu {
        gap: 8px !important;
        padding: 10px !important;
        border: 1px solid rgba(250, 204, 21, .18) !important;
        border-radius: 10px !important;
        background: #111827 !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, .35) !important;
        backdrop-filter: none;
    }
    .consultation-main .clinic-select-option {
        position: relative;
        isolation: isolate;
        min-height: 38px !important;
        overflow: hidden;
        padding: 0 12px !important;
        border: 1px solid rgba(255, 255, 255, .16) !important;
        border-radius: 8px !important;
        background: #223044 !important;
        color: #f8fafc !important;
        font-size: 13px !important;
        font-weight: 800;
        transform: none;
        transition: background-color .2s ease, border-color .2s ease, color .2s ease, box-shadow .2s ease, transform .2s ease;
    }
    .consultation-main .clinic-select-option::after {
        content: "";
        position: absolute;
        z-index: 0;
        top: -40%;
        bottom: -40%;
        left: -135%;
        right: auto;
        width: 34%;
        opacity: 0;
        background: linear-gradient(105deg, rgba(255, 255, 255, 0) 0%, rgba(255, 248, 196, .72) 48%, rgba(255, 255, 255, 0) 100%);
        transform: translateX(0) skewX(-18deg);
        pointer-events: none;
    }
    .consultation-main .clinic-select-option:hover,
    .consultation-main .clinic-select-option:focus-visible,
    .consultation-main .clinic-select-option.is-selected {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .18);
        outline: none;
        transform: translateY(-1px);
    }
    .consultation-main .clinic-select-option:hover::after,
    .consultation-main .clinic-select-option:focus-visible::after {
        animation: consultationControlSweep .85s ease both;
    }

    .consultation-main .form-actions {
        display: grid;
        grid-template-columns: minmax(122px, auto) minmax(122px, auto) minmax(0, 1fr);
        align-items: stretch;
        gap: 12px;
    }
    .consultation-main .btn-cancel {
        grid-column: 1;
        grid-row: 1;
        min-width: 122px;
        width: 100%;
        min-height: 46px;
        padding: 12px 18px;
        border: 1px solid rgba(250, 204, 21, .18) !important;
        border-radius: 8px;
        background: #273145 !important;
        color: #ffffff !important;
        box-shadow: 0 7px 16px rgba(0, 0, 0, .16);
    }
    .consultation-main .btn-save {
        grid-column: 3;
        grid-row: 1;
        width: 100%;
        min-height: 46px;
        border: 1px solid #70131B !important;
        border-radius: 8px;
        background: #70131B !important;
        color: #ffffff !important;
        box-shadow: 0 10px 22px rgba(112, 19, 27, .28);
    }
    .consultation-main .btn-draft {
        grid-column: 2;
        grid-row: 1;
        cursor: pointer;
    }
    .consultation-main .btn-draft.is-saving {
        opacity: .74;
        pointer-events: none;
    }
    .consultation-main .btn-save::before,
    .consultation-main .btn-cancel::before {
        content: "";
        position: absolute;
        z-index: 0;
        top: -40%;
        bottom: -40%;
        left: -135%;
        width: 34%;
        opacity: 0;
        background: linear-gradient(105deg, rgba(255, 255, 255, 0) 0%, rgba(255, 248, 196, .72) 48%, rgba(255, 255, 255, 0) 100%);
        transform: translateX(0) skewX(-18deg);
        pointer-events: none;
    }
    .consultation-main .btn-save > span,
    .consultation-main .btn-cancel > * {
        position: relative;
        z-index: 1;
    }
    .consultation-main .btn-save:hover,
    .consultation-main .btn-save:focus-visible,
    .consultation-main .btn-cancel:hover,
    .consultation-main .btn-cancel:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .12), 0 12px 22px rgba(112, 19, 27, .2);
        outline: none;
        transform: translateY(-1px);
    }
    .consultation-main .btn-save:hover::before,
    .consultation-main .btn-save:focus-visible::before,
    .consultation-main .btn-cancel:hover::before,
    .consultation-main .btn-cancel:focus-visible::before {
        animation: consultationControlSweep .85s ease both;
    }
    .consultation-main .btn-save.is-finalizing {
        background: #facc15 !important;
        color: #70131B !important;
        pointer-events: none;
    }

    html:not([data-theme="dark"]) .consultation-main .clinic-select-display {
        border-color: rgba(112, 19, 27, .22) !important;
        background: #ffffff !important;
        color: #70131B !important;
        box-shadow: 0 4px 12px rgba(112, 19, 27, .08) !important;
    }
    html:not([data-theme="dark"]) .consultation-main .clinic-select-display::after {
        border-color: #70131B !important;
    }
    html:not([data-theme="dark"]) .consultation-main .clinic-select-display:hover,
    html:not([data-theme="dark"]) .consultation-main .clinic-select-display.is-open,
    html:not([data-theme="dark"]) .consultation-main .clinic-select-display:focus-visible {
        border-color: #facc15 !important;
        background: #fff8e6 !important;
        color: #70131B !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .12), 0 10px 20px rgba(112, 19, 27, .12) !important;
    }
    html:not([data-theme="dark"]) .consultation-main .clinic-select-menu {
        border-color: rgba(112, 19, 27, .18) !important;
        background: #ffffff !important;
        box-shadow: 0 18px 34px rgba(112, 19, 27, .16) !important;
    }
    html:not([data-theme="dark"]) .consultation-main .clinic-select-option {
        border-color: rgba(112, 19, 27, .16) !important;
        background: #ffffff !important;
        color: #70131B !important;
    }
    html:not([data-theme="dark"]) .consultation-main .btn-cancel {
        border-color: rgba(112, 19, 27, .24) !important;
        background: #f8fafc !important;
        color: #70131B !important;
        box-shadow: 0 7px 16px rgba(112, 19, 27, .08);
    }
    @keyframes consultationControlSweep {
        0% {
            opacity: 0;
            transform: translateX(0) skewX(-18deg);
        }
        18% {
            opacity: .72;
        }
        72% {
            opacity: .72;
        }
        100% {
            opacity: 0;
            transform: translateX(820%) skewX(-18deg);
        }
    }
    @media (max-width: 520px) {
        .consultation-main .form-actions {
            grid-template-columns: 1fr;
        }
        .consultation-main .btn-cancel,
        .consultation-main .btn-draft,
        .consultation-main .btn-save {
            grid-column: 1;
            grid-row: auto;
        }
    }

    /* Keep the utility rail interactive after the dark-mode surface overrides. */
    .consultation-utility-rail .utility-rail-button {
        position: relative;
        overflow: hidden;
        isolation: isolate;
        border-color: rgba(250, 204, 21, .18) !important;
        transition: background-color .2s ease, border-color .2s ease, color .2s ease, box-shadow .2s ease, transform .2s ease;
    }
    .consultation-utility-rail .utility-rail-button::before {
        content: "";
        position: absolute;
        z-index: 0;
        top: -40%;
        bottom: -40%;
        left: -135%;
        width: 34%;
        opacity: 0;
        background: linear-gradient(105deg, rgba(255, 255, 255, 0) 0%, rgba(255, 248, 196, .72) 48%, rgba(255, 255, 255, 0) 100%);
        transform: translateX(0) skewX(-18deg);
        pointer-events: none;
    }
    .consultation-utility-rail .utility-rail-button > * {
        position: relative;
        z-index: 1;
    }
    .consultation-utility-rail .utility-rail-button:hover,
    .consultation-utility-rail .utility-rail-button:focus-visible,
    .consultation-utility-rail .utility-rail-button.active {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .12), 0 12px 22px rgba(112, 19, 27, .24);
        outline: none;
        transform: translateY(-1px);
    }
    .consultation-utility-rail .utility-rail-button:hover::before,
    .consultation-utility-rail .utility-rail-button:focus-visible::before,
    .consultation-utility-rail .utility-rail-button.active::before {
        animation: consultationControlSweep .85s ease both;
    }
    .consultation-utility-rail .utility-rail-button:hover .utility-rail-count,
    .consultation-utility-rail .utility-rail-button:focus-visible .utility-rail-count,
    .consultation-utility-rail .utility-rail-button.active .utility-rail-count {
        background: #70131B;
        color: #facc15;
    }

    .document-version-list {
        display: grid;
        gap: 16px;
    }
    .document-version-group {
        display: grid;
        gap: 9px;
    }
    .document-version-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 10px;
        padding: 0 2px 8px;
        border-bottom: 1px solid rgba(250, 204, 21, .18);
    }
    .document-version-header > div {
        min-width: 0;
    }
    .document-version-kicker,
    .document-version-header strong,
    .document-version-header small {
        display: block;
    }
    .document-version-kicker {
        margin-bottom: 3px;
        color: #facc15;
        font-size: 10px;
        font-weight: 900;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .document-version-header strong {
        overflow: hidden;
        color: #f8fafc;
        font-size: 12px;
        font-weight: 900;
        line-height: 1.3;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .document-version-header small {
        margin-top: 3px;
        color: #94a3b8;
        font-size: 10px;
        font-weight: 700;
        line-height: 1.35;
    }
    .document-version-current {
        flex: 0 0 auto;
        border: 1px solid rgba(250, 204, 21, .5);
        border-radius: 999px;
        background: rgba(250, 204, 21, .12);
        color: #facc15;
        padding: 4px 7px;
        font-size: 9px;
        font-weight: 900;
        text-transform: uppercase;
    }
    .document-card {
        transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease;
    }
    .document-card:hover {
        border-color: rgba(250, 204, 21, .62);
        box-shadow: 0 10px 22px rgba(0, 0, 0, .18);
        transform: translateY(-1px);
    }
    .document-preview.is-missing {
        color: #64748b;
        opacity: .72;
    }
    .document-open.is-disabled {
        color: #94a3b8;
        cursor: default;
    }
    html:not([data-theme="dark"]) .document-version-header {
        border-bottom-color: rgba(112, 19, 27, .16);
    }
    html:not([data-theme="dark"]) .document-version-header strong {
        color: #70131B;
    }
    html:not([data-theme="dark"]) .document-version-header small {
        color: #64748b;
    }
    html:not([data-theme="dark"]) .document-version-current {
        border-color: rgba(112, 19, 27, .3);
        background: rgba(112, 19, 27, .08);
        color: #70131B;
    }

    /* Keep vital values aligned with their labels, away from the card edges. */
    .physical-vitals-grid .physical-vital-heading {
        grid-column: 1;
        grid-row: 1;
        display: flex;
        align-items: baseline;
        gap: 8px;
        min-width: 0;
        padding: 8px 16px 0 20px;
    }
    .physical-vitals-grid .physical-vital-heading > label {
        min-width: 0;
        margin: 0;
        overflow: hidden;
        color: #667085;
        font-size: .68rem;
        font-weight: 800;
        letter-spacing: .04em;
        text-transform: uppercase;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .physical-vitals-grid .physical-vital-heading > .form-success,
    .physical-vitals-grid .physical-vital-heading > .form-error {
        margin: 0;
        font-size: .68rem;
        line-height: 1.3;
    }
    .physical-vitals-grid .physical-vital-heading > .form-success {
        flex-shrink: 0;
        white-space: nowrap;
    }
    .physical-vitals-grid .physical-vital-heading > .form-error {
        min-width: 0;
        overflow-wrap: anywhere;
    }
    html[data-theme="dark"] .physical-vitals-grid .physical-vital-heading > label {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .physical-vitals-grid .physical-vital-heading > .form-success {
        color: #4ade80;
    }
    html[data-theme="dark"] .physical-vitals-grid .physical-vital-heading > .form-error {
        color: #fca5a5;
    }
    .physical-assessment-card > .physical-vitals-grid > .form-group > input.form-control {
        padding: 4px 16px 10px 20px !important;
        min-width: 0;
    }
    .physical-assessment-card > .physical-vitals-grid > .form-group:has(input:focus-visible) {
        outline: 2px solid #64748b;
        outline-offset: 2px;
    }

    /* Personal Information: avoid a second inner line inside each vital field. */
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control,
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control:hover,
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control:focus,
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control.is-valid,
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control.is-invalid {
        border: 0 !important;
        border-bottom: 0 !important;
        border-radius: 0 !important;
        box-shadow: none !important;
    }

    /* Birthday uses a soft radius without a colored bottom rule. */
    .physical-assessment-card > .physical-dob-group > #consultDob,
    .physical-assessment-card > .physical-dob-group > #consultDob:hover,
    .physical-assessment-card > .physical-dob-group > #consultDob:focus {
        border: 1px solid #e5e7eb !important;
        border-bottom: 0 !important;
        border-radius: 6px !important;
        background: linear-gradient(180deg, #ffffff 0%, #fafafa 100%) !important;
        box-shadow: 0 2px 5px rgba(15, 23, 42, .06) !important;
    }
    html[data-theme="dark"] .physical-assessment-card > .physical-dob-group > #consultDob,
    html[data-theme="dark"] .physical-assessment-card > .physical-dob-group > #consultDob:hover,
    html[data-theme="dark"] .physical-assessment-card > .physical-dob-group > #consultDob:focus {
        border: 1px solid #3b475b !important;
        border-bottom: 0 !important;
        border-radius: 6px !important;
        background: #182235 !important;
        box-shadow: none !important;
    }

    /* Match the Birthday field width to the first vital field on desktop. */
    @media (min-width: 821px) {
        .physical-assessment-card > .physical-dob-group {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            column-gap: 18px !important;
        }
    }

    /* Remove value-state blue/yellow lines from the Personal Information vitals. */
    .physical-assessment-card > .form-grid-2 > .form-group,
    .physical-assessment-card > .form-grid-2 > .form-group.has-value {
        border-color: #e5e7eb !important;
        box-shadow: 0 2px 5px rgba(15, 23, 42, .06) !important;
    }
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control,
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control.has-value,
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control:hover,
    .physical-assessment-card > .form-grid-2 > .form-group > input.form-control:focus {
        border: 0 !important;
        border-top: 0 !important;
        border-right: 0 !important;
        border-bottom: 0 !important;
        border-left: 0 !important;
        outline: none !important;
        box-shadow: none !important;
    }
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group,
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group.has-value {
        border-color: #3b475b !important;
        background: #182235 !important;
        box-shadow: none !important;
    }
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > input.form-control,
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > input.form-control.has-value,
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > input.form-control:hover,
    html[data-theme="dark"] .physical-assessment-card > .form-grid-2 > .form-group > input.form-control:focus {
        border: 0 !important;
        border-top: 0 !important;
        border-right: 0 !important;
        border-bottom: 0 !important;
        border-left: 0 !important;
        outline: none !important;
        box-shadow: none !important;
    }

    /* A selected COVID option uses the same active yellow treatment as the other controls. */
    .physical-assessment-card > .physical-covid-group .choice-input:checked + .choice-card,
    html[data-theme="dark"] .physical-assessment-card > .physical-covid-group .choice-input:checked + .choice-card {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .2) !important;
    }

    /* Helper copy stays lightweight: no box, border, background, or info badge. */
    .consultation-main .form-help {
        display: block !important;
        min-height: 0 !important;
        margin-top: 7px !important;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }
    .consultation-main .form-help::before {
        display: none !important;
        content: none !important;
    }

    /* Keep the helper indicator while leaving the helper copy unboxed. */
    .consultation-main .physical-assessment-card > .physical-dob-group > .form-help::before,
    .consultation-main .visit-details-card .visit-field .form-help::before,
    .consultation-main .clinical-findings-card > .form-group > .form-help::before {
        display: inline-grid !important;
        content: 'i' !important;
        width: 18px;
        height: 18px;
        flex: 0 0 18px;
        margin-right: 7px;
        place-items: center;
        border: 1px solid currentColor;
        border-radius: 50%;
        font-size: 11px;
        font-weight: 850;
        line-height: 1;
    }

    /* Keep the utility buttons and their count badges aligned while labels wrap. */
    @media (min-width: 761px) {
        .consultation-utility-rail {
            width: 126px !important;
        }
        .consultation-utility-rail .utility-rail-button {
            display: grid !important;
            grid-template-columns: 21px minmax(0, 1fr) 22px;
            align-items: center;
            column-gap: 9px;
            width: 126px !important;
            min-width: 126px !important;
            max-width: 126px !important;
            box-sizing: border-box;
        }
        .consultation-utility-rail .utility-rail-button > span:not(.utility-rail-count) {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: normal;
        }
        .consultation-utility-rail .utility-rail-count {
            width: 22px;
            min-width: 22px;
            height: 19px;
            margin-left: 0 !important;
            padding: 0;
            justify-self: end;
        }
    }

    /* Use the same maroon/yellow hover treatment for light-mode dropdown options. */
    html:not([data-theme="dark"]) .consultation-main .clinic-select-option:hover,
    html:not([data-theme="dark"]) .consultation-main .clinic-select-option:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .18);
        outline: none;
        transform: translateY(-1px);
    }
    html:not([data-theme="dark"]) .consultation-main .clinic-select-option:hover::after,
    html:not([data-theme="dark"]) .consultation-main .clinic-select-option:focus-visible::after {
        z-index: 0;
        animation: consultationControlSweep .85s ease both;
    }

    /* Keep the populated trigger on the default light surface. */
    html:not([data-theme="dark"]) .consultation-main .clinic-select-display.has-value {
        border-color: rgba(112, 19, 27, .22) !important;
        background: #ffffff !important;
        color: #70131B !important;
        box-shadow: 0 4px 12px rgba(112, 19, 27, .08) !important;
    }
    html:not([data-theme="dark"]) .consultation-main .clinic-select-display.has-value:hover,
    html:not([data-theme="dark"]) .consultation-main .clinic-select-display.has-value.is-open,
    html:not([data-theme="dark"]) .consultation-main .clinic-select-display.has-value:focus-visible {
        border-color: #facc15 !important;
        background: #fff8e6 !important;
        color: #70131B !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .12), 0 10px 20px rgba(112, 19, 27, .12) !important;
    }
    html:not([data-theme="dark"]) .consultation-main .clinic-select-display.has-value::after {
        border-color: #70131B !important;
    }
    html:not([data-theme="dark"]) .consultation-main .clinic-select-option.is-selected,
    html:not([data-theme="dark"]) .consultation-main .clinic-select-option.is-selected:hover,
    html:not([data-theme="dark"]) .consultation-main .clinic-select-option.is-selected:focus-visible {
        border-color: #70131B !important;
        background: #70131B !important;
        color: #ffffff !important;
        box-shadow: none !important;
        transform: none;
    }

    /* Document versions stay compact until the user opens one. */
    .document-version-toggle {
        position: relative;
        width: 100%;
        padding-right: 34px;
        border: 0;
        background: transparent;
        color: inherit;
        font: inherit;
        text-align: left;
        cursor: pointer;
    }
    .document-version-toggle:hover {
        background: rgba(250, 204, 21, .05);
    }
    .document-version-toggle:focus-visible {
        outline: 2px solid #facc15;
        outline-offset: 3px;
    }
    .document-version-toggle-icon {
        position: absolute;
        top: 50%;
        right: 7px;
        width: 9px;
        height: 9px;
        border-right: 2px solid #facc15;
        border-bottom: 2px solid #facc15;
        transform: translateY(-70%) rotate(45deg);
        transition: transform .18s ease;
    }
    .document-version-toggle[aria-expanded="true"] .document-version-toggle-icon {
        transform: translateY(-20%) rotate(225deg);
    }
    .document-version-content {
        display: grid;
        gap: 9px;
    }
    .document-version-content[hidden] {
        display: none !important;
    }
    html:not([data-theme="dark"]) .document-version-toggle-icon {
        border-color: #70131B;
    }

    /* Inventory search uses one straight underline, including on focus. */
    .inventory-panel-search-input,
    .inventory-panel-search-input:hover,
    .inventory-panel-search-input:focus {
        border: 0 !important;
        border-radius: 0 !important;
        border-bottom: 2px solid #8f2230 !important;
        background: transparent !important;
        box-shadow: none !important;
        transform: none !important;
    }
    html[data-theme="dark"] .inventory-panel-search-input,
    html[data-theme="dark"] .inventory-panel-search-input:hover,
    html[data-theme="dark"] .inventory-panel-search-input:focus {
        border: 0 !important;
        border-bottom: 2px solid #facc15 !important;
        background: transparent !important;
        box-shadow: none !important;
    }

    .consult-certificate-label-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 6px;
    }
    .consultation-main .consult-certificate-label-row > label {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 7px;
        margin: 0;
    }
    .consult-add-subcategory-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        min-height: 32px;
        padding: 0 10px;
        border: 1px solid #7f1d2d;
        border-radius: 8px;
        background: #7f1d2d;
        color: #ffffff;
        font: inherit;
        font-size: 11px;
        font-weight: 900;
        cursor: pointer;
        transition: background-color .18s ease, border-color .18s ease, box-shadow .18s ease, color .18s ease, transform .18s ease;
    }
    .consult-add-subcategory-button svg {
        width: 15px;
        height: 15px;
        flex: 0 0 15px;
    }
    .consult-add-subcategory-button:hover,
    .consult-add-subcategory-button:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .22);
        outline: none;
        transform: translateY(-1px);
    }
    .consult-add-subcategory-button:disabled {
        opacity: .45;
        cursor: not-allowed;
        transform: none;
        box-shadow: none;
    }

    .consultation-mar-modal {
        position: fixed;
        inset: 0;
        z-index: 10000;
        display: grid;
        place-items: center;
        padding: 20px;
        background: rgba(15, 23, 42, .58);
        backdrop-filter: blur(7px);
    }
    .consultation-mar-modal[hidden] {
        display: none !important;
    }
    .consultation-mar-dialog {
        width: min(540px, calc(100vw - 32px));
        overflow: hidden;
        border: 1px solid rgba(127, 29, 45, .22);
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 28px 80px rgba(15, 23, 42, .28), 0 0 0 3px rgba(250, 204, 21, .10);
        animation: consultationMarDialogIn .2s ease both;
    }
    @keyframes consultationMarDialogIn {
        from { opacity: 0; transform: translateY(12px) scale(.98); }
        to { opacity: 1; transform: translateY(0) scale(1); }
    }
    .consultation-mar-dialog-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        padding: 18px 20px;
        background: linear-gradient(135deg, #7f1d2d, #991b2e);
        color: #ffffff;
    }
    .consultation-mar-dialog-heading {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }
    .consultation-mar-dialog-icon {
        display: inline-grid;
        place-items: center;
        width: 40px;
        height: 40px;
        flex: 0 0 40px;
        border: 1px solid rgba(250, 204, 21, .68);
        border-radius: 8px;
        color: #facc15;
    }
    .consultation-mar-dialog-icon svg {
        width: 20px;
        height: 20px;
    }
    .consultation-mar-dialog-header h2 {
        margin: 0;
        font-size: 18px;
        line-height: 1.2;
        font-weight: 900;
        color: #ffffff !important;
    }
    .consultation-mar-dialog-header p {
        margin: 4px 0 0;
        font-size: 12px;
        line-height: 1.45;
        color: rgba(255, 255, 255, .82) !important;
    }
    .consultation-mar-dialog-close {
        display: inline-grid;
        place-items: center;
        width: 34px;
        height: 34px;
        flex: 0 0 34px;
        border: 1px solid rgba(250, 204, 21, .55);
        border-radius: 999px;
        background: transparent;
        color: #ffffff;
        line-height: 1;
        cursor: pointer;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease;
        transform: none;
        animation: none;
    }
    .consultation-mar-dialog-close svg {
        width: 17px;
        height: 17px;
    }
    .consultation-mar-dialog-close:hover,
    .consultation-mar-dialog-close:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        outline: none;
        transform: none;
    }
    .consultation-mar-dialog-body {
        display: grid;
        gap: 16px;
        padding: 22px 24px 24px;
    }
    .consultation-mar-parent {
        margin: 0;
        color: #475569;
        font-size: 13px;
        font-weight: 700;
    }
    .consultation-mar-parent strong {
        color: #7f1d2d;
        font-weight: 900;
    }
    .consultation-mar-field {
        display: grid;
        gap: 7px;
    }
    .consultation-mar-field label,
    .consultation-mar-source-box legend {
        color: #374151;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    .consultation-mar-field input,
    .consultation-mar-field select {
        width: 100%;
        min-height: 46px;
        padding: 0 14px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #f8fafc;
        color: #111827;
        font: inherit;
        font-size: 14px;
        font-weight: 700;
        outline: none;
        transition: border-color .18s ease, box-shadow .18s ease, background-color .18s ease;
    }
    .consultation-mar-field input:focus,
    .consultation-mar-field select:focus {
        border-color: #7f1d2d;
        background: #ffffff;
        box-shadow: 0 0 0 3px rgba(127, 29, 45, .12);
    }
    .consultation-mar-source-box {
        min-width: 0;
        margin: 0;
        padding: 12px 14px 14px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #f8fafc;
    }
    .consultation-mar-source-box legend {
        padding: 0 6px;
    }
    .consultation-mar-source-value {
        display: flex;
        align-items: center;
        gap: 10px;
        color: #111827;
    }
    .consultation-mar-source-icon {
        display: inline-grid;
        place-items: center;
        width: 34px;
        height: 34px;
        flex: 0 0 34px;
        border: 1px solid rgba(127, 29, 45, .22);
        border-radius: 8px;
        background: #fff1f2;
        color: #7f1d2d;
    }
    .consultation-mar-source-icon svg {
        width: 17px;
        height: 17px;
    }
    .consultation-mar-source-value strong,
    .consultation-mar-source-value small {
        display: block;
    }
    .consultation-mar-source-value strong {
        font-size: 13px;
        font-weight: 900;
    }
    .consultation-mar-source-value small {
        margin-top: 2px;
        color: #64748b;
        font-size: 11px;
        line-height: 1.4;
    }
    .consultation-mar-error {
        margin: -4px 0 0;
        padding: 10px 12px;
        border: 1px solid #fecaca;
        border-radius: 8px;
        background: #fef2f2;
        color: #991b1b;
        font-size: 12px;
        font-weight: 700;
        line-height: 1.45;
    }
    .consultation-mar-dialog-actions {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        padding-top: 2px;
    }
    .consultation-mar-cancel,
    .consultation-mar-save {
        min-height: 40px;
        padding: 0 16px;
        border-radius: 8px;
        font: inherit;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        transition: background-color .18s ease, border-color .18s ease, box-shadow .18s ease, color .18s ease, transform .18s ease;
    }
    .consultation-mar-cancel {
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
    }
    .consultation-mar-save {
        border: 1px solid #7f1d2d;
        background: #7f1d2d;
        color: #ffffff;
    }
    .consultation-mar-cancel:hover,
    .consultation-mar-cancel:focus-visible {
        border-color: #7f1d2d;
        background: #fff1f2;
        color: #7f1d2d;
        outline: none;
        transform: translateY(-1px);
    }
    .consultation-mar-save:hover,
    .consultation-mar-save:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .22);
        outline: none;
        transform: translateY(-1px);
    }
    .consultation-mar-save:disabled {
        opacity: .58;
        cursor: wait;
        transform: none;
        box-shadow: none;
    }
    html[data-theme="dark"] .consultation-mar-dialog {
        border-color: rgba(250, 204, 21, .22);
        background: #111827;
        box-shadow: 0 28px 80px rgba(0, 0, 0, .46), 0 0 0 3px rgba(250, 204, 21, .08);
    }
    html[data-theme="dark"] .consultation-mar-parent,
    html[data-theme="dark"] .consultation-mar-field label,
    html[data-theme="dark"] .consultation-mar-source-box legend {
        color: #cbd5e1;
    }
    html[data-theme="dark"] .consultation-mar-parent strong {
        color: #facc15;
    }
    html[data-theme="dark"] .consultation-mar-field input,
    html[data-theme="dark"] .consultation-mar-field select {
        border-color: #3b475b;
        background: #1f2937;
        color: #f8fafc;
    }
    html[data-theme="dark"] .consultation-mar-field input:focus,
    html[data-theme="dark"] .consultation-mar-field select:focus {
        border-color: #facc15;
        background: #202d42;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .12);
    }
    html[data-theme="dark"] .consultation-mar-source-box {
        border-color: #3b475b;
        background: #161d2b;
    }
    html[data-theme="dark"] .consultation-mar-source-value {
        color: #f8fafc;
    }
    html[data-theme="dark"] .consultation-mar-source-icon {
        border-color: rgba(250, 204, 21, .24);
        background: rgba(127, 29, 45, .38);
        color: #facc15;
    }
    html[data-theme="dark"] .consultation-mar-source-value small {
        color: #94a3b8;
    }
    html[data-theme="dark"] .consultation-mar-error {
        border-color: rgba(248, 113, 113, .38);
        background: rgba(127, 29, 45, .24);
        color: #fecaca;
    }
    html[data-theme="dark"] .consultation-mar-cancel {
        border-color: #3b475b;
        background: #1f2937;
        color: #f8fafc;
    }
    html[data-theme="dark"] .consultation-mar-cancel:hover,
    html[data-theme="dark"] .consultation-mar-cancel:focus-visible {
        border-color: #facc15;
        background: rgba(250, 204, 21, .12);
        color: #facc15;
    }
    #consultationMarSubcategoryModal, #consultationConditionModal {
        --mar-select-surface: #ffffff;
        --mar-select-text: #70131b;
        --mar-select-border: #e4cdd1;
        --mar-select-choice: #fffafb;
    }
    html[data-theme="dark"] #consultationMarSubcategoryModal, html[data-theme="dark"] #consultationConditionModal {
        --mar-select-surface: #172234;
        --mar-select-text: #f8fafc;
        --mar-select-border: #475569;
        --mar-select-choice: #202d42;
    }
    #consultationMarSubcategoryModal .clinic-select-display, #consultationConditionModal .clinic-select-display {
        min-height: 46px;
        padding: 11px 44px 11px 14px;
        border: 1px solid var(--mar-select-border) !important;
        border-radius: 8px;
        background: var(--mar-select-surface) !important;
        color: var(--mar-select-text) !important;
        font-size: 13px;
        line-height: 1.4;
        box-shadow: none;
        transform: none;
    }
    #consultationMarSubcategoryModal .clinic-select-display::before, #consultationConditionModal .clinic-select-display::before { display: none; }
    #consultationMarSubcategoryModal .clinic-select-display::after, #consultationConditionModal .clinic-select-display::after { right: 17px; border-color: currentColor; }
    #consultationMarSubcategoryModal .clinic-select-menu, #consultationConditionModal .clinic-select-menu {
        z-index: 110;
        top: calc(100% + 6px);
        gap: 5px;
        max-height: min(230px, 30vh);
        padding: 7px;
        border: 1px solid var(--mar-select-border) !important;
        border-radius: 10px;
        background: var(--mar-select-surface) !important;
        box-shadow: 0 12px 28px rgba(0, 0, 0, .22);
        backdrop-filter: none;
        scrollbar-width: thin;
    }
    #consultationMarSubcategoryModal .clinic-select-option, #consultationConditionModal .clinic-select-option {
        position: relative;
        overflow: hidden;
        min-height: 36px;
        padding: 8px 11px;
        border: 1px solid var(--mar-select-border) !important;
        border-radius: 7px;
        background: var(--mar-select-choice) !important;
        color: var(--mar-select-text) !important;
        font-size: 12px;
        line-height: 1.45;
        white-space: normal;
        transform: none;
    }
    #consultationMarSubcategoryModal .clinic-select-option.is-selected, #consultationConditionModal .clinic-select-option.is-selected {
        border-color: #9f3343 !important;
        background: #7f1d2d !important;
        color: #ffffff !important;
    }
    #consultationMarSubcategoryModal .clinic-select-option::after, #consultationConditionModal .clinic-select-option::after {
        content: "";
        position: absolute;
        inset: -40% auto -40% -55%;
        width: 35%;
        opacity: 0;
        background: linear-gradient(105deg, transparent, rgba(255, 255, 255, .75), transparent);
        pointer-events: none;
    }
    #consultationMarSubcategoryModal .clinic-select-display:hover,
    #consultationMarSubcategoryModal .clinic-select-display:focus-visible,
    #consultationMarSubcategoryModal .clinic-select-option:hover,
    #consultationMarSubcategoryModal .clinic-select-option:focus-visible,
    #consultationConditionModal .clinic-select-display:hover,
    #consultationConditionModal .clinic-select-display:focus-visible,
    #consultationConditionModal .clinic-select-option:hover,
    #consultationConditionModal .clinic-select-option:focus-visible {
        border-color: #e5bb28 !important;
        background: #fff3b0 !important;
        color: #70131b !important;
        box-shadow: 0 0 0 2px rgba(250, 204, 21, .14);
        outline: none;
        transform: none;
    }
    #consultationMarSubcategoryModal .clinic-select-option:hover::after,
    #consultationMarSubcategoryModal .clinic-select-option:focus-visible::after,
    #consultationConditionModal .clinic-select-option:hover::after,
    #consultationConditionModal .clinic-select-option:focus-visible::after {
        animation: consultationMarSelectSweep .7s ease both;
    }
    @keyframes consultationMarSelectSweep {
        from { opacity: 0; transform: translateX(0) skewX(-18deg); }
        20% { opacity: .8; }
        80% { opacity: .8; }
        to { opacity: 0; transform: translateX(480%) skewX(-18deg); }
    }
    @media (prefers-reduced-motion: reduce) {
        #consultationMarSubcategoryModal .clinic-select-option::after, #consultationConditionModal .clinic-select-option::after { animation: none !important; }
    }
    /* Readable native fallback before enhancement or when JavaScript is unavailable. */
    #consultationMarSubcategoryModal select option { background: var(--mar-select-surface); color: var(--mar-select-text); }
    #consultationConditionModal select option { background: var(--mar-select-surface); color: var(--mar-select-text); }
    html[data-theme="dark"] #consultationMarSubcategoryModal select { color-scheme: dark; }
    html[data-theme="dark"] #consultationConditionModal select { color-scheme: dark; }
    #consultationConditionModal .clinic-select-menu { max-height: min(170px, 25vh); }
    .consultation-condition-search-row { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
    .consultation-condition-search-row .clinic-select-search { flex: 1 1 0; min-width: 0; margin-bottom: 0 !important; }
    .consultation-condition-search-row .consult-add-subcategory-button { flex: 0 0 auto; white-space: nowrap; }
    @media (max-width: 380px) {
        .consultation-condition-search-row { gap: 5px; }
        .consultation-condition-search-row .consult-add-subcategory-button { padding: 8px 6px; font-size: 10px; }
    }
    @media (max-width: 600px) {
        .consult-certificate-label-row {
            align-items: flex-start;
            flex-direction: column;
            gap: 8px;
        }
        .consult-add-subcategory-button {
            width: 100%;
        }
        .consultation-mar-dialog-body {
            padding: 18px;
        }
        .consultation-mar-dialog-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
        }
        .consultation-mar-cancel,
        .consultation-mar-save {
            width: 100%;
        }
    }

    @media (max-width: 760px) {
        /* Keep the four consultation tools as centered icon buttons on mobile. */
        .consultation-utility-rail {
            width: 44px !important;
            min-width: 44px;
            right: 7px;
        }

        .consultation-utility-rail .utility-rail-button {
            display: grid !important;
            width: 44px !important;
            min-width: 44px !important;
            max-width: 44px !important;
            min-height: 44px;
            height: 44px;
            padding: 0 !important;
            place-items: center;
            gap: 0;
            box-sizing: border-box;
            text-align: center;
        }

        .consultation-utility-rail .utility-rail-button > span:not(.utility-rail-count),
        .consultation-utility-rail .utility-rail-count {
            display: none !important;
        }

        .consultation-utility-rail .utility-rail-button svg {
            width: 21px;
            height: 21px;
            margin: 0;
        }
    }
</style>
@endpush

@section('content')
@php
    $isAssistantWorkspace = request()->is('assistant/*');
    $walkinStoreRoute = $isAssistantWorkspace ? 'assistant.walkin.store' : 'walkin.store';
    $walkinIndexRoute = $isAssistantWorkspace ? 'assistant.walkin.index' : 'walkin.index';
    $studentDisplayRole = \App\Models\Appointment::normalizeUserType($student->user_role ?? $student->user_type ?? 'Student');
    $isAssistedIntake = ($user_source ?? '') === 'assisted';
    $studentDocuments = $studentDocuments ?? [];
    $studentPhotoDocument = collect($studentDocuments)->firstWhere('key', 'student_photo');
    $studentCourse = trim((string) ($student->course ?: optional($student->healthProfile)->course_college));
    $dependentProfile = $student->relationLoaded('dependentProfile') ? $student->dependentProfile : $student->dependentProfile()->first();
    $patientRoleMarkers = strtolower(trim(implode(' ', array_filter([
        (string) ($student->user_role ?? ''),
        (string) ($student->user_type ?? ''),
        (string) ($student->idp_role ?? ''),
        (string) $studentDisplayRole,
    ]))));
    $isDependentPatient = (bool) $dependentProfile || str_contains($patientRoleMarkers, 'dependent') || str_contains($patientRoleMarkers, 'guest');
    $employeeHealthProfileCandidate = $student->employeeHealthProfile ?? $student->healthProfileStaff;
    $isEmployeePatient = !$isDependentPatient && (
        str_contains($patientRoleMarkers, 'faculty')
        || str_contains($patientRoleMarkers, 'admin')
        || str_contains($patientRoleMarkers, 'employee')
        || str_contains($patientRoleMarkers, 'staff')
        || str_contains($patientRoleMarkers, 'designee')
        || (bool) ($student->is_admin ?? false)
        || $employeeHealthProfileCandidate !== null
    );
    $employeeHealthProfile = $isEmployeePatient ? $employeeHealthProfileCandidate : null;
    $patientSex = trim((string) (
        ($isDependentPatient ? ($dependentProfile?->sex ?? '') : '')
        ?: ($isEmployeePatient ? ($employeeHealthProfile?->sex ?? '') : '')
        ?: optional($student->healthProfile)->sex
        ?: ($student->gender ?? '')
    ));
    $patientContactNumber = trim((string) (
        ($isDependentPatient ? ($dependentProfile?->contact_no ?? '') : '')
        ?: ($isEmployeePatient ? ($employeeHealthProfile?->contact_no ?? '') : '')
        ?: ($student->contact_no ?? '')
    ));
    $emergencyContactName = trim((string) (
        $isDependentPatient
            ? ($dependentProfile?->emergency_contact_name ?? '')
            : ($isEmployeePatient
                ? ($employeeHealthProfile?->emergency_contact_person ?? '')
                : (optional($student->healthProfile)->guardian_name ?? ''))
    ));
    $emergencyContactNumber = trim((string) (
        $isDependentPatient
            ? ($dependentProfile?->emergency_contact_no ?? '')
            : ($isEmployeePatient
                ? ($employeeHealthProfile?->emergency_contact_no ?? '')
                : (optional($student->healthProfile)->cellphone ?? ''))
    ));
    $normalizeHealthEntries = static function ($value): array {
        $entries = is_array($value) ? $value : (is_string($value) ? [$value] : []);

        return collect($entries)
            ->flatten()
            ->map(static fn ($entry) => trim((string) $entry))
            ->filter()
            ->unique()
            ->values()
            ->all();
    };
    $patientHealthProfile = $student->healthProfile;
    $patientMedicalHistory = $isEmployeePatient
        ? $normalizeHealthEntries($employeeHealthProfile?->past_medical_history ?? [])
        : $normalizeHealthEntries(optional($patientHealthProfile)->medical_history ?? []);
    $patientOtherMedicalHistory = $isEmployeePatient
        ? trim((string) ($employeeHealthProfile?->past_medical_history_others ?? ''))
        : trim((string) (optional($patientHealthProfile)->other_illness ?? ''));
    $employeeHealthAnswer = static function ($value): string {
        return $value === null || $value === '' ? '' : ((bool) $value ? 'Yes' : 'No');
    };
    $patientEmployeeHistoryDetails = [];
    $patientEmployeeFamilyHistory = $isEmployeePatient
        ? $normalizeHealthEntries($employeeHealthProfile?->family_history ?? [])
        : [];
    $patientEmployeeFamilyHistoryOther = $isEmployeePatient
        ? trim((string) ($employeeHealthProfile?->family_history_others ?? ''))
        : '';
    $patientEmployeeLifestyleDetails = [];
    if ($isEmployeePatient) {
        foreach ([
            ['Previous hospitalization', $employeeHealthAnswer($employeeHealthProfile?->previous_hospitalization)],
            ['Hospitalization details', trim((string) ($employeeHealthProfile?->previous_hospitalization_details ?? ''))],
            ['Operation / surgery', $employeeHealthAnswer($employeeHealthProfile?->operation_surgery)],
            ['Operation / surgery details', trim((string) ($employeeHealthProfile?->operation_surgery_details ?? ''))],
        ] as [$label, $value]) {
            if ($value !== '') {
                $patientEmployeeHistoryDetails[] = ['label' => $label, 'value' => $value];
            }
        }

        foreach ([
            ['Cigarette smoking', $employeeHealthAnswer($employeeHealthProfile?->cigarette_smoking)],
            ['Alcohol drinking', $employeeHealthAnswer($employeeHealthProfile?->alcohol_drinking)],
            ['Traveled abroad', $employeeHealthAnswer($employeeHealthProfile?->traveled_abroad)],
        ] as [$label, $value]) {
            if ($value !== '') {
                $patientEmployeeLifestyleDetails[] = ['label' => $label, 'value' => $value];
            }
        }
    }
    $patientDisabilityDetails = '';
    if ($isEmployeePatient) {
        $employeeDisabilityAnswer = $employeeHealthAnswer($employeeHealthProfile?->has_disability);
        if ($employeeDisabilityAnswer !== '') {
            $patientDisabilityDetails = $employeeDisabilityAnswer === 'Yes'
                ? (trim((string) ($employeeHealthProfile?->disability_type ?? '')) ?: 'Yes')
                : 'No';
        }
    } elseif (optional($patientHealthProfile)->has_disability === 'Yes') {
        $patientDisabilityDetails = trim((string) (optional($patientHealthProfile)->disability_type ?? '')) ?: 'Disability reported';
    }
    $patientHasReportedIllness = !$isEmployeePatient && optional($patientHealthProfile)->has_illness === 'Yes';
    $patientFoodAllergies = $isEmployeePatient ? [] : $normalizeHealthEntries(optional($patientHealthProfile)->food_allergies ?? '');
    $patientMedicineAllergies = $isEmployeePatient ? [] : $normalizeHealthEntries(optional($patientHealthProfile)->medicine_allergies ?? []);
    $patientOtherAllergies = $isEmployeePatient ? [] : $normalizeHealthEntries(optional($patientHealthProfile)->other_med_allergies ?? '');
    $patientEmployeeAllergies = $isEmployeePatient
        ? trim((string) ($employeeHealthProfile?->allergies ?? ''))
        : '';
    $patientCurrentMedications = $isEmployeePatient
        ? trim((string) ($employeeHealthProfile?->current_medications ?? ''))
        : '';
    $patientWalkInReviewNotes = [];
    $addPatientWalkInReviewNote = static function (string $label, $value) use (&$patientWalkInReviewNotes): void {
        $value = trim((string) $value);
        if ($value === '') {
            return;
        }

        foreach ($patientWalkInReviewNotes as $reviewNote) {
            if ($reviewNote['value'] === $value) {
                return;
            }
        }

        $patientWalkInReviewNotes[] = [
            'label' => $label,
            'value' => $value,
        ];
    };
    if ($isEmployeePatient) {
        $employeeWorkingImpression = trim((string) ($employeeHealthProfile?->working_impression ?? ''));
        if (strcasecmp($employeeWorkingImpression, 'Fit to proceed') !== 0) {
            $addPatientWalkInReviewNote('Working impression', $employeeWorkingImpression);
        }
    } else {
        $patientAssessmentRemarks = collect([
            optional($patientHealthProfile)->med_assessment_remarks,
            optional($patientHealthProfile)->assessment_remarks,
        ])->map(static fn ($remark) => trim((string) $remark))
            ->filter()
            ->unique()
            ->implode("\n");
        $addPatientWalkInReviewNote('Remarks', $patientAssessmentRemarks);
        $medicalConditionRemark = trim((string) (optional($patientHealthProfile)->medical_condition_remarks ?? ''));
        if ($medicalConditionRemark !== '' && strcasecmp($medicalConditionRemark, $patientOtherMedicalHistory) !== 0) {
            $addPatientWalkInReviewNote('Medical condition remarks', $medicalConditionRemark);
        }
    }

    $walkInPendingReason = trim((string) (
        $isEmployeePatient
            ? ($employeeHealthProfile?->pending_reason ?? '')
            : (optional($patientHealthProfile)->pending_reason ?? '')
    ));
    if ($walkInPendingReason !== '') {
        $pendingReasonLines = preg_split('/\R/', $walkInPendingReason) ?: [];
        $pendingReviewLines = count($pendingReasonLines) > 1 ? array_slice($pendingReasonLines, 1) : [];
        $pendingReviewLines = array_values(array_filter($pendingReviewLines, static function ($line) {
            return trim((string) $line) !== ''
                && stripos(trim((string) $line), 'Medical condition:') !== 0;
        }));

        if (!$pendingReviewLines && count($pendingReasonLines) === 1) {
            $pendingReasonText = trim((string) $pendingReasonLines[0]);
            $isWorkflowReason = preg_match('/Incomplete Requirements|Document Resubmission|For Physician Evaluation|For Further Evaluation|Health Form Correction|With Medical Condition/i', $pendingReasonText);
            $isPendingProfile = trim((string) (
                $isEmployeePatient
                    ? ($employeeHealthProfile?->clearance_status ?? '')
                    : (optional($patientHealthProfile)->clearance_status ?? '')
            )) === 'Pending/Conditional';
            if ($isPendingProfile && !$isWorkflowReason) {
                $pendingReviewLines[] = $pendingReasonText;
            }
        }

        $addPatientWalkInReviewNote('Pending review remarks', implode("\n", $pendingReviewLines));
    }
    $hasSavedAllergyDetails = $patientEmployeeAllergies !== ''
        || count($patientFoodAllergies)
        || count($patientMedicineAllergies)
        || count($patientOtherAllergies);
    $patientNoKnownAllergies = !$hasSavedAllergyDetails
        && !$isEmployeePatient
        && optional($patientHealthProfile)->no_allergies === true;
    $patientMedicalInfoCount = count($patientMedicalHistory)
        + ($patientOtherMedicalHistory !== '' ? 1 : 0)
        + ($patientDisabilityDetails !== '' ? 1 : 0)
        + count($patientEmployeeHistoryDetails)
        + count($patientEmployeeFamilyHistory)
        + ($patientEmployeeFamilyHistoryOther !== '' ? 1 : 0)
        + count($patientEmployeeLifestyleDetails)
        + ($patientHasReportedIllness ? 1 : 0)
        + count($patientFoodAllergies)
        + count($patientMedicineAllergies)
        + count($patientOtherAllergies)
        + ($patientEmployeeAllergies !== '' ? 1 : 0)
        + ($patientCurrentMedications !== '' ? 1 : 0)
        + count($patientWalkInReviewNotes)
        + ($patientNoKnownAllergies ? 1 : 0);
    $patientAcademicLevel = collect([$student->year ?? '', $student->section ?? ''])
        ->map(fn ($value) => trim((string) $value))
        ->filter()
        ->implode(' / ');
    $patientIdLabel = $isDependentPatient ? 'Patient ID Number' : ($isEmployeePatient ? 'Employee Number' : 'Student Number');
    $patientIdNumber = $isDependentPatient
        ? ($dependentProfile?->id_number ?: ($student->student_number ?: $student->student_id ?: 'N/A'))
        : ($isEmployeePatient
            ? ($student->employee_number ?: ($student->student_number ?: $student->student_id ?: 'N/A'))
            : ($student->student_number ?: $student->student_id ?: 'N/A'));
    $patientIdNumberForSubmit = $patientIdNumber === 'N/A' ? '' : $patientIdNumber;
    $canManageMarConfiguration = (bool) (optional(auth()->user())->canAccessPermission('settings.medical') ?? false);
    $consultationSubcategoryStoreUrl = route('mar-clearance-subcategories.consultation.store', ['marClearanceType' => '__ID__']);
    $consultationDraftData = is_array($consultationDraftData ?? null) ? $consultationDraftData : [];
    $draftValue = static function (string $key, $default = '') use ($consultationDraftData) {
        return old($key, array_key_exists($key, $consultationDraftData) ? $consultationDraftData[$key] : $default);
    };
    $consultServiceLocked = ($user_source ?? '') === 'online' || !empty($selectedConsultationService);
    $currentConsultService = trim((string) (($user_source ?? '') !== 'online' && !empty($selectedConsultationService)
        ? $selectedConsultationService : $draftValue('service', optional($latestAppointment)->service)));
    $hasConfiguredClinicDocumentService = collect($otherServiceOptions ?? [])->contains(function ($serviceOption) {
        return trim((string) $serviceOption->serviceLabel()) === 'Clinic Document Services';
    });
    $consultationDisplayDob = trim((string) $draftValue('dob', $consultationDob ?? ''));
    $consultationAge = null;
    if ($consultationDisplayDob !== '') {
        try {
            $consultationBirthDate = \Carbon\Carbon::parse($consultationDisplayDob);
            if ($consultationBirthDate->lessThanOrEqualTo(today())) {
                $consultationAge = $consultationBirthDate->age;
            }
        } catch (\Throwable $exception) {
            $consultationAge = null;
        }
    }
    $legacyConsultationDraftStorageKey = 'consultation-draft:' . $patientIdNumberForSubmit . ':' . ($user_source ?? 'walkin') . ':' . ($appointmentNumber ?: ($consultationStartedAt ?? 'new'));
    $consultationDraftStorageKey = 'consultation-draft:' . hash_hmac('sha256', $legacyConsultationDraftStorageKey, (string) config('app.key'));
    $studentInitials = collect(preg_split('/\s+/', trim((string) $student->name)) ?: [])
        ->filter()
        ->take(2)
        ->map(fn ($namePart) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($namePart, 0, 1)))
        ->implode('');
    $consultationHeaderDate = (($user_source ?? '') === 'online' && $latestAppointment)
        ? \Carbon\Carbon::parse($latestAppointment->date)
        : now();
    $consultationHeaderTime = (($user_source ?? '') === 'online' && $latestAppointment)
        ? \Carbon\Carbon::parse($latestAppointment->time)
        : now();
@endphp

<div class="consultation-workspace">
    <div class="consultation-main">
        <header class="patient-header consult-card">
            <div class="patient-identity">
                <div class="patient-avatar" aria-label="{{ $student->name }} profile photo">
                    @if($studentPhotoDocument)
                        <img src="{{ $studentPhotoDocument['url'] }}" alt="{{ $student->name }} 2x2 photo">
                    @else
                        <span aria-hidden="true">{{ $studentInitials ?: 'ST' }}</span>
                    @endif
                </div>
                <div class="patient-identity-copy">
                    <div class="patient-identity-topline">
                        <div class="patient-identity-primary">
                            <h2 class="patient-name">{{ $student->name }}</h2>
                            <div class="patient-badges">
                                <span class="patient-badge">{{ $studentDisplayRole }}</span>
                                <span class="patient-badge">{{ $patientIdLabel }} {{ $patientIdNumber }}</span>
                            </div>
                        </div>
                        <div class="patient-appointment-source">
                            @if(($user_source ?? '') === 'online' && $latestAppointment)
                                <span class="badge-source source-online consultation-source-badge">
                                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="4" width="18" height="13" rx="1.5" stroke="currentColor" stroke-width="1.8"/><path d="M8 21h8M12 17v4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                                    Online Appointment
                                </span>
                            @elseif($isAssistedIntake)
                                <span class="badge-source source-walkin consultation-source-badge">Assisted Intake</span>
                            @else
                                <span class="badge-source source-walkin consultation-source-badge">Walk-in Patient</span>
                            @endif
                        </div>
                    </div>
                    <div class="patient-meta">
                        <div class="patient-meta-row">
                            <span class="patient-meta-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="m4 7 8 6 8-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </span>
                            <div class="patient-meta-copy">
                                <span class="patient-meta-label">Email Address</span>
                                <span class="patient-meta-value">{{ $student->email ?: 'Not provided' }}</span>
                            </div>
                        </div>
                        <div class="patient-meta-row">
                            <span class="patient-meta-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none"><path d="m2 9 10-5 10 5-10 5L2 9Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M6 11v5c3.3 2.7 8.7 2.7 12 0v-5M22 9v6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </span>
                            <div class="patient-meta-copy">
                                <span class="patient-meta-label">Course</span>
                                <span class="patient-meta-value">{{ $studentCourse ?: 'Not provided' }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <section class="patient-consultation-summary" aria-label="Today's consultation details">
                <div class="patient-consultation-heading">
                    <span class="patient-consultation-heading-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="M16 3v4M8 3v4M3 10h18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </span>
                    <h3>Today's Consultation</h3>
                </div>
                <div class="patient-consultation-details">
                    <div class="patient-consultation-item">
                        <span class="patient-consultation-item-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        </span>
                        <div class="patient-consultation-item-copy">
                            <span>Appointment Date</span>
                            <strong>{{ $consultationHeaderDate->format('F d, Y') }}</strong>
                        </div>
                    </div>
                    <div class="patient-consultation-item">
                        <span class="patient-consultation-item-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.8"/><path d="M12 7v5l3.5 2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                        <div class="patient-consultation-item-copy">
                            <span>Scheduled Time</span>
                            <strong>{{ $consultationHeaderTime->format('g:i A') }}</strong>
                        </div>
                    </div>
                    <div class="patient-consultation-item">
                        <span class="patient-consultation-item-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none"><path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10l-7-7Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M13 3v7h7M8 14h8M8 17h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        </span>
                        <div class="patient-consultation-item-copy">
                            <span>Appointment ID</span>
                            <strong class="consultation-appointment-number">{{ $appointmentNumber ?: 'N/A' }}</strong>
                        </div>
                    </div>
                </div>
            </section>
        </header>

        @if(session('error') || $errors->any())
            <div class="consultation-form-alert" role="alert" tabindex="-1">
                <strong>Consultation was not saved.</strong>
                @if(session('error'))
                    <span>{{ session('error') }}</span>
                @endif
                @if($errors->any())
                    <ul>
                        @foreach($errors->all() as $validationError)
                            <li>{{ $validationError }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        <form action="{{ route($walkinStoreRoute) }}" method="POST" id="consultationForm" data-no-navigation-loader>
            @csrf
            <input type="hidden" name="student_number" value="{{ $patientIdNumberForSubmit }}">
            <input type="hidden" name="user_role" value="{{ $studentDisplayRole }}">
            <input type="hidden" name="user_type" value="{{ $user_source ?? 'walkin' }}">
            <input type="hidden" name="consultation_started_at" value="{{ $draftValue('consultation_started_at', $consultationStartedAt ?? now()->format('H:i:s')) }}">

            <section class="consult-card physical-assessment-card">
                <div class="consult-section-heading">
                    <span class="consult-section-icon" aria-hidden="true"><x-outline-icon name="user-circle" /></span>
                    <div class="consult-section-copy">
                        <h3>Personal Information</h3>
                        <p>Review student vitals, measurements, and personal details.</p>
                    </div>
                </div>
                <div class="form-group physical-dob-group">
                    <label for="consultDob">Date of Birth</label>
                    @php
                        $lockedConsultationDob = $consultationDisplayDob;
                    @endphp
                    <input type="hidden" name="dob" value="{{ $lockedConsultationDob }}">
                    <input type="date" id="consultDob" class="form-control" value="{{ $lockedConsultationDob }}" disabled aria-readonly="true">
                </div>
                <div class="form-grid-2 patient-personal-details-grid" aria-label="Additional personal information">
                    <div class="form-group">
                        <label for="consultAgeDisplay">Age (years)</label>
                        <input type="text" id="consultAgeDisplay" class="form-control" value="{{ $consultationAge !== null ? $consultationAge : 'Not provided' }}" readonly aria-readonly="true">
                    </div>
                    <div class="form-group">
                        <label for="consultSexDisplay">Sex / Gender</label>
                        <input type="text" id="consultSexDisplay" class="form-control" value="{{ $patientSex ?: 'Not provided' }}" readonly aria-readonly="true">
                    </div>
                    <div class="form-group">
                        <label for="consultContactDisplay">Contact Number</label>
                        <input type="text" id="consultContactDisplay" class="form-control" value="{{ $patientContactNumber ?: 'Not provided' }}" readonly aria-readonly="true">
                    </div>
                    @if(!$isEmployeePatient && !$isDependentPatient)
                        <div class="form-group">
                            <label for="consultAcademicLevelDisplay">Year Level / Section</label>
                            <input type="text" id="consultAcademicLevelDisplay" class="form-control" value="{{ $patientAcademicLevel ?: 'Not provided' }}" readonly aria-readonly="true">
                        </div>
                    @endif
                    <div class="form-group" data-document-service-hide>
                        <label for="consultEmergencyContactNameDisplay">Emergency Contact Person</label>
                        <input type="text" id="consultEmergencyContactNameDisplay" class="form-control" value="{{ $emergencyContactName ?: 'Not on file' }}" readonly aria-readonly="true">
                    </div>
                    <div class="form-group" data-document-service-hide>
                        <label for="consultEmergencyContactNumberDisplay">Emergency Contact Number</label>
                        <input type="text" id="consultEmergencyContactNumberDisplay" class="form-control" value="{{ $emergencyContactNumber ?: 'Not on file' }}" readonly aria-readonly="true">
                    </div>
                </div>
                <div class="physical-vitals-heading" data-document-service-hide>
                    <h3>Measurements and Vitals (Optional)</h3>
                </div>
                <div class="form-grid-2 physical-vitals-grid" data-document-service-hide>
                    <div class="form-group">
                        <div class="physical-vital-heading">
                            <label for="consultHeight">Height (ft / in)</label>
                            <span class="form-error" id="heightError" aria-live="polite"></span>
                            <span class="form-success" id="heightSuccess" title="Valid height">✓ Valid</span>
                            @error('height')
                                <span class="form-error form-error-server">{{ $message }}</span>
                            @enderror
                        </div>
                        <input type="text" id="consultHeight" name="height" inputmode="numeric" maxlength="7" data-height-feet class="form-control @error('height') is-invalid @enderror" placeholder="e.g. 5'5" value="{{ \App\Support\HeightMeasurement::display($draftValue('height', $consultationHeight ?? '')) }}" data-vital="height" data-vital-min="1" data-vital-max="10" data-vital-name="Height" title="Feet and inches, e.g. 5'5. The apostrophe is added automatically.">
                    </div>
                    <div class="form-group">
                        <div class="physical-vital-heading">
                            <label for="consultWeight">Weight (lbs)</label>
                            <span class="form-error" id="weightError" aria-live="polite"></span>
                            <span class="form-success" id="weightSuccess" title="Valid weight">✓ Valid</span>
                            @error('weight')
                                <span class="form-error form-error-server">{{ $message }}</span>
                            @enderror
                        </div>
                        <input type="number" id="consultWeight" step="0.01" name="weight" class="form-control @error('weight') is-invalid @enderror" placeholder="143" value="{{ $draftValue('weight', $consultationWeight ?? '') }}" data-vital="weight" data-vital-min="1" data-vital-max="1100" data-vital-name="Weight">
                    </div>
                    <div class="form-group">
                        <div class="physical-vital-heading">
                            <label for="consultTemp">Temperature (C)</label>
                            <span class="form-error" id="tempError" aria-live="polite"></span>
                            <span class="form-success" id="tempSuccess" title="Valid temperature">✓ Valid</span>
                            @error('temp')
                                <span class="form-error form-error-server">{{ $message }}</span>
                            @enderror
                        </div>
                        <input type="number" id="consultTemp" step="0.1" name="temp" class="form-control @error('temp') is-invalid @enderror" placeholder="36.5" value="{{ $draftValue('temp') }}" data-vital="temp" data-vital-min="30" data-vital-max="45" data-vital-name="Temperature">
                    </div>
                    <div class="form-group">
                        <div class="physical-vital-heading">
                            <label for="consultBp">Blood Pressure</label>
                            <span class="form-error" id="bpError" aria-live="polite"></span>
                            <span class="form-success" id="bpSuccess" title="Valid blood pressure">✓ Valid</span>
                            @error('bp')
                                <span class="form-error form-error-server">{{ $message }}</span>
                            @enderror
                        </div>
                        <input type="text" id="consultBp" name="bp" class="form-control @error('bp') is-invalid @enderror" placeholder="120/80" value="{{ $draftValue('bp') }}" data-vital="bp" data-vital-name="Blood Pressure">
                    </div>
                    <div class="form-group">
                        <div class="physical-vital-heading">
                            <label for="consultPulse">Pulse Rate (bpm)</label>
                            <span class="form-error" id="pulseError" aria-live="polite"></span>
                            <span class="form-success" id="pulseSuccess" title="Valid pulse rate">✓ Valid</span>
                            @error('pulse_rate')
                                <span class="form-error form-error-server">{{ $message }}</span>
                            @enderror
                        </div>
                        <input type="number" id="consultPulse" name="pulse_rate" class="form-control @error('pulse_rate') is-invalid @enderror" placeholder="72" value="{{ $draftValue('pulse_rate') }}" data-vital="pulse_rate" data-vital-min="1" data-vital-max="300" data-vital-name="Pulse Rate">
                    </div>
                    <div class="form-group">
                        <div class="physical-vital-heading">
                            <label for="consultRespiratory">Respiratory Rate (cpm)</label>
                            <span class="form-error" id="respiratoryError" aria-live="polite"></span>
                            <span class="form-success" id="respiratorySuccess" title="Valid respiratory rate">✓ Valid</span>
                            @error('respiratory_rate')
                                <span class="form-error form-error-server">{{ $message }}</span>
                            @enderror
                        </div>
                        <input type="number" id="consultRespiratory" name="respiratory_rate" class="form-control @error('respiratory_rate') is-invalid @enderror" placeholder="18" value="{{ $draftValue('respiratory_rate') }}" data-vital="respiratory_rate" data-vital-min="1" data-vital-max="120" data-vital-name="Respiratory Rate">
                    </div>
                </div>
                <div class="form-group physical-covid-group" data-document-service-hide>
                    <label>Covid Positive?</label>
                    <div class="choice-grid">
                        <label>
                            <input type="radio" name="covid_status" class="choice-input" value="Yes" {{ $draftValue('covid_status') === 'Yes' ? 'checked' : '' }}>
                            <span class="choice-card">Yes</span>
                        </label>
                        <label>
                            <input type="radio" name="covid_status" class="choice-input" value="No" {{ $draftValue('covid_status', 'No') === 'No' ? 'checked' : '' }}>
                            <span class="choice-card">No</span>
                        </label>
                    </div>
                    <div class="physical-covid-date-group {{ $draftValue('covid_status', 'No') === 'Yes' ? 'is-visible' : '' }}" id="covidPositiveDateGroup">
                        <label for="consultCovidPositiveDate">Date Tested Positive</label>
                        <input
                            type="date"
                            id="consultCovidPositiveDate"
                            name="covid_positive_date"
                            class="form-control @error('covid_positive_date') is-invalid @enderror"
                            value="{{ $draftValue('covid_positive_date') }}"
                            max="{{ now()->format('Y-m-d') }}"
                            {{ $draftValue('covid_status', 'No') === 'Yes' ? 'required' : 'disabled' }}
                        >
                        @error('covid_positive_date')
                            <div class="form-error form-error-server">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            </section>

            <section class="consult-card visit-details-card">
                <div class="consult-section-heading">
                    <span class="consult-section-icon" aria-hidden="true"><x-outline-icon name="clipboard-document-list" /></span>
                    <div class="consult-section-copy">
                        <h3>Visit Details</h3>
                        <p>Provide details about the student's clinic visit.</p>
                    </div>
                </div>
                <div class="visit-subsection">
                    <div class="visit-subsection-heading">
                        <h4>1. Visit Information</h4>
                    </div>
                    <div class="form-group visit-field">
                        <label for="consultReason">{{ ($user_source ?? '') === 'online' ? 'Appointment Remarks' : 'Reason for Visiting Clinic' }}</label>
                        <textarea id="consultReason" name="reason_for_visit" class="form-control" rows="3" maxlength="255" placeholder="Describe the patient's concern or reason for visit..." {{ ($user_source ?? '') === 'online' ? 'readonly' : '' }}>{{ $draftValue('reason_for_visit', optional($latestAppointment)->reason) }}</textarea>
                    </div>
                    <div class="form-group visit-field">
                        <label for="consultService">Purpose of Visit / Service</label>
                        @php
                            $hasConfiguredBpMonitoring = collect($otherServiceOptions ?? [])->contains(function ($serviceOption) {
                                return strtolower(trim((string) $serviceOption->serviceLabel())) === 'bp monitoring';
                            });
                        @endphp
                        <select id="consultService" class="form-control" data-clinic-select @if($consultServiceLocked) disabled @else name="service" @endif required>
                            <option value="" disabled {{ !$currentConsultService ? 'selected' : '' }}>Select clinic service</option>
                            <option value="General Consultation" {{ $currentConsultService === 'General Consultation' ? 'selected' : '' }}>General Consultation</option>
                            @if(!$hasConfiguredClinicDocumentService)
                                <option value="Clinic Document Services" {{ $currentConsultService === 'Clinic Document Services' ? 'selected' : '' }}>Clinic Document Services</option>
                            @endif
                            @if(!$hasConfiguredBpMonitoring)
                                <option value="BP Monitoring" {{ $currentConsultService === 'BP Monitoring' ? 'selected' : '' }}>BP Monitoring</option>
                            @endif
                            @foreach(($otherServiceOptions ?? []) as $serviceOption)
                                <option value="{{ $serviceOption->serviceLabel() }}" {{ $currentConsultService === $serviceOption->serviceLabel() ? 'selected' : '' }}>{{ $serviceOption->serviceLabel() }}</option>
                            @endforeach
                        </select>
                        @if($consultServiceLocked)
                            <input type="hidden" name="service" value="{{ $currentConsultService }}">
                        @endif
                    </div>
                </div>
                <div class="visit-subsection">
                    <div class="visit-subsection-heading" data-document-service-hide>
                        <h4>2. Medical Classification</h4>
                    </div>
                    <div class="form-group visit-field" data-document-service-hide>
                        <label for="consultCondition">
                            Medical Condition
                            <span class="visit-field-badge">MAR Classification</span>
                        </label>
                        <select name="condition_id" id="consultCondition" class="form-control mar-required" data-clinic-select required>
                            <option value="" disabled {{ $draftValue('condition_id') ? '' : 'selected' }}>Select diagnosis / classification</option>
                            @foreach($conditions as $condition)
                                <option value="{{ $condition->id }}" {{ (string) $draftValue('condition_id') === (string) $condition->id ? 'selected' : '' }}>
                                    {{ $condition->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group visit-field">
                        <div class="consult-certificate-label-row">
                            <label for="consultCertificate">
                                Medical Certificate / Clearance
                                <span class="visit-field-badge is-muted">Optional</span>
                            </label>
                            @if($canManageMarConfiguration)
                                <button type="button" class="consult-add-subcategory-button" id="consultAddSubcategoryButton" data-mar-add-subcategory aria-haspopup="dialog">
                                    <x-outline-icon name="plus-circle" />
                                    <span>Add Subcategory</span>
                                </button>
                            @endif
                        </div>
                        <select name="certificate_type" id="consultCertificate" class="form-control" data-clinic-select>
                            <option value="none" {{ $draftValue('certificate_type', 'none') === 'none' ? 'selected' : '' }}>No certificate / clearance</option>
                            @foreach($clearanceTypes as $clearanceType)
                                @if($clearanceType->allow_direct_use && $clearanceType->sources->contains('source', \App\Models\MarClearanceSubcategorySource::CONSULTATION))
                                    <option value="{{ $clearanceType->code }}" data-clearance-type-id="{{ $clearanceType->id }}" data-clearance-type-name="{{ $clearanceType->name }}" data-requires-certificate-details="{{ strcasecmp(trim($clearanceType->name), 'Excused Letter') === 0 ? 'true' : 'false' }}" {{ $draftValue('certificate_type') === $clearanceType->code ? 'selected' : '' }}>
                                        {{ $clearanceType->name }}
                                    </option>
                                @endif
                                @if($clearanceType->subcategories->isNotEmpty())
                                    <optgroup label="{{ $clearanceType->name }}" data-clearance-type-id="{{ $clearanceType->id }}" data-clearance-type-name="{{ $clearanceType->name }}">
                                        @foreach($clearanceType->subcategories as $subcategory)
                                            <option value="{{ $subcategory->code }}" data-clearance-type-id="{{ $clearanceType->id }}" data-clearance-type-name="{{ $clearanceType->name }}" data-requires-certificate-details="{{ strcasecmp(trim($subcategory->name), 'Excused Letter') === 0 ? 'true' : 'false' }}" {{ $draftValue('certificate_type') === $subcategory->code ? 'selected' : '' }}>
                                                {{ $clearanceType->name }} - {{ $subcategory->name }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group certificate-details-group {{ $draftValue('certificate_type') && $draftValue('certificate_details') !== '' ? 'is-visible' : '' }}" id="certificateDetailsGroup">
                        <label for="consultCertificateDetails">Excused Letter Details <span class="text-danger">*</span></label>
                        <input type="text" name="certificate_details" id="consultCertificateDetails" class="form-control @error('certificate_details') is-invalid @enderror" value="{{ $draftValue('certificate_details') }}" maxlength="255" placeholder="e.g., Schedule for check up" autocomplete="off">
                        <small class="form-help">Enter the patient-specific reason or description for this Excused Letter.</small>
                        @error('certificate_details')<small class="form-help text-danger">{{ $message }}</small>@enderror
                    </div>
                </div>
            </section>

            <section class="consult-card medicine-dispensing-card" data-document-service-hide>
                <div class="medicine-header">
                    <div class="consult-section-heading">
                        <span class="consult-section-icon" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="5.2" y="3.8" width="6.6" height="14" rx="3.3" transform="rotate(-35 8.5 10.8)" />
                                <line x1="4.2" y1="9.8" x2="11.8" y2="4.4" />
                                <line x1="7.8" y1="4.8" x2="8.6" y2="3.6" stroke-width="1.4" />
                                <ellipse cx="16.5" cy="16.8" rx="5.2" ry="2.2" />
                                <path d="M 11.3 16.8 v 1.8 c 0 1.2 2.3 2.2 5.2 2.2 s 5.2 -1 5.2 -2.2 v -1.8" />
                                <circle cx="15.2" cy="19.7" r="0.4" fill="currentColor" stroke="none" />
                            </svg>
                        </span>
                        <div class="consult-section-copy">
                            <h3>Medicine Dispensing</h3>
                            <p>Select and manage medicines issued during the clinic visit.</p>
                        </div>
                    </div>
                </div>
                @php
                    $oldMedicineIds = $draftValue('item_id', []);
                    $oldMedicineQuantities = $draftValue('issued_quantity', []);
                    $oldMedicineIds = is_array($oldMedicineIds) ? $oldMedicineIds : [$oldMedicineIds];
                    $oldMedicineQuantities = is_array($oldMedicineQuantities) ? $oldMedicineQuantities : [$oldMedicineQuantities];
                @endphp
                <div class="medicine-entries" id="medicineEntries">
                    @for($medicineIndex = 0; $medicineIndex < 5; $medicineIndex++)
                        @php
                            $oldMedicineId = trim((string) ($oldMedicineIds[$medicineIndex] ?? ''));
                            $oldMedicineQuantity = $oldMedicineQuantities[$medicineIndex] ?? '';
                        @endphp
                        <div class="medicine-entry {{ $medicineIndex === 0 || $oldMedicineId !== '' ? 'is-visible' : '' }}" data-medicine-entry data-index="{{ $medicineIndex }}">
                            <div class="medicine-entry-head">
                                <div class="medicine-entry-title">
                                    <span class="medicine-entry-number">{{ $medicineIndex + 1 }}</span>
                                    <span>Medicine {{ str_pad((string) ($medicineIndex + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                </div>
                                <button type="button" class="medicine-remove-button" data-remove-medicine aria-label="Remove medicine {{ $medicineIndex + 1 }}" title="Remove medicine">
                                    <x-outline-icon name="trash" />
                                </button>
                            </div>
                            <div class="form-group">
                                <label for="consultMedicineSelect{{ $medicineIndex }}">Select Medicine (Inventory)</label>
                                <div class="medicine-selection-row">
                                    <select name="item_id[]" id="consultMedicineSelect{{ $medicineIndex }}" class="form-control" data-medicine-select data-clinic-select>
                                        <option value="">-- No Medicine Issued --</option>
                                        @foreach($items as $item)
                                            @php
                                                $availableDispensingQuantity = $item->hasDispensingConversion()
                                                    ? $item->availableDispensingQuantity()
                                                    : (float) $item->quantity;
                                                $issueUnit = $item->hasDispensingConversion()
                                                    ? ($item->dispensing_unit ?: $item->unit)
                                                    : ($item->unit ?: 'pcs');
                                                $stockDisplay = rtrim(rtrim(number_format((float) $item->quantity, 2, '.', ''), '0'), '.');
                                                $availableDisplay = rtrim(rtrim(number_format($availableDispensingQuantity, 2, '.', ''), '0'), '.');
                                                $isLowStock = (float) $item->quantity <= (float) ($item->minimum_stock ?? 0);
                                            @endphp
                                            <option
                                                value="{{ $item->id }}"
                                                data-stock-unit="{{ $item->unit ?: 'pcs' }}"
                                                data-dispensing-unit="{{ $issueUnit }}"
                                                data-has-conversion="{{ $item->hasDispensingConversion() ? '1' : '0' }}"
                                                data-units-per-stock="{{ $item->units_per_stock_unit ?: 1 }}"
                                                data-available-dispensing="{{ $availableDispensingQuantity }}"
                                                data-low-stock="{{ $isLowStock ? '1' : '0' }}"
                                                {{ $oldMedicineId === (string) $item->id ? 'selected' : '' }}
                                            >
                                                {{ $item->name }} (Available: {{ $availableDisplay }} {{ $issueUnit }}@if($item->hasDispensingConversion()) | {{ $stockDisplay }} {{ $item->unit }}@endif)
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="form-group medicine-quantity-group" data-medicine-quantity-group>
                                <label data-quantity-label for="consultIssuedQuantityInput{{ $medicineIndex }}">Quantity to Issue</label>
                                <input type="number" name="issued_quantity[]" id="consultIssuedQuantityInput{{ $medicineIndex }}" class="form-control" data-medicine-quantity min="0" step="0.01" placeholder="Enter amount" value="{{ $oldMedicineQuantity }}">
                            </div>
                        </div>
                    @endfor
                </div>
                <div class="medicine-add-row">
                    <button type="button" class="medicine-add-button" id="addMedicineButton">
                        <x-outline-icon name="plus-circle" />
                        <span>Add Another Medicine</span>
                    </button>
                    <span class="medicine-selection-count" id="medicineSelectionCount">0 of 5 selected</span>
                </div>
            </section>

            @php
                $oldSupplyIds = $draftValue('supply_item_id', []);
                $oldSupplyQuantities = $draftValue('supply_quantity', []);
                $oldSupplyIds = is_array($oldSupplyIds) ? $oldSupplyIds : [$oldSupplyIds];
                $oldSupplyQuantities = is_array($oldSupplyQuantities) ? $oldSupplyQuantities : [$oldSupplyQuantities];
                $suppliesOpen = (string) $draftValue('supplies_active', '0') === '1'
                    || collect($oldSupplyIds)->contains(fn ($id) => filled($id));
            @endphp
            <section class="consult-card medicine-dispensing-card supply-dispensing-card {{ $suppliesOpen ? 'is-open' : '' }}" id="supplyDispensingCard" data-document-service-hide>
                <div class="medicine-header">
                    <div class="consult-section-heading">
                        <span class="consult-section-icon" aria-hidden="true"><x-outline-icon name="cube" /></span>
                        <div class="consult-section-copy">
                            <h3>Supplies Dispensing</h3>
                            <p>Optional · Medical supplies used or issued during the clinic visit.</p>
                        </div>
                        <button type="button" class="supply-toggle-button" id="toggleSuppliesButton" aria-expanded="{{ $suppliesOpen ? 'true' : 'false' }}" aria-controls="supplyDispensingBody" {{ $supplyItems->isEmpty() && !$suppliesOpen ? 'disabled' : '' }}>
                            <span data-supply-add-icon {{ $suppliesOpen ? 'hidden' : '' }}><x-outline-icon name="plus-circle" /></span>
                            <span data-supply-remove-icon {{ $suppliesOpen ? '' : 'hidden' }}><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path stroke-linecap="round" d="M8 12h8" /></svg></span>
                            <span>{{ $suppliesOpen ? 'Remove Supplies' : 'Add Supplies' }}</span>
                        </button>
                    </div>
                </div>
                <input type="hidden" name="supplies_active" id="suppliesActiveInput" value="{{ $suppliesOpen ? '1' : '0' }}">
                @if($supplyItems->isEmpty())
                    <p class="supply-empty-note">No available supplies in inventory.</p>
                @endif
                <div class="supply-dispensing-body" id="supplyDispensingBody" {{ $suppliesOpen ? '' : 'hidden' }}>
                    <div class="medicine-entries" id="supplyEntries">
                        @for($supplyIndex = 0; $supplyIndex < 10; $supplyIndex++)
                            @php
                                $oldSupplyId = trim((string) ($oldSupplyIds[$supplyIndex] ?? ''));
                                $oldSupplyQuantity = $oldSupplyQuantities[$supplyIndex] ?? '';
                                $supplyEntryVisible = $suppliesOpen && ($supplyIndex === 0 || $oldSupplyId !== '' || filled($oldSupplyQuantity));
                            @endphp
                            <div class="medicine-entry {{ $supplyEntryVisible ? 'is-visible' : '' }}" data-supply-entry data-index="{{ $supplyIndex }}">
                                <div class="medicine-entry-head">
                                    <div class="medicine-entry-title">
                                        <span class="medicine-entry-number">{{ $supplyIndex + 1 }}</span>
                                        <span>Supply {{ str_pad((string) ($supplyIndex + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                    </div>
                                    <button type="button" class="medicine-remove-button" data-remove-supply aria-label="Remove supply {{ $supplyIndex + 1 }}" title="Remove supply"><x-outline-icon name="trash" /></button>
                                </div>
                                <div class="supply-entry-fields">
                                    <div class="form-group">
                                        <label for="consultSupplySelect{{ $supplyIndex }}">Select Supply (Inventory)</label>
                                        <select name="supply_item_id[]" id="consultSupplySelect{{ $supplyIndex }}" class="form-control" data-supply-select data-clinic-select {{ $supplyEntryVisible ? 'required' : 'disabled' }}>
                                            <option value="">-- Select Supply --</option>
                                            @foreach($supplyItems as $supplyItem)
                                                @php
                                                    $availableSupplyQuantity = $supplyItem->availableDispensingQuantity();
                                                    $supplyIssueUnit = $supplyItem->hasDispensingConversion() ? ($supplyItem->dispensing_unit ?: $supplyItem->unit) : ($supplyItem->unit ?: 'pcs');
                                                    $supplyAvailableDisplay = rtrim(rtrim(number_format($availableSupplyQuantity, 2, '.', ''), '0'), '.');
                                                @endphp
                                                <option value="{{ $supplyItem->id }}" data-available="{{ $availableSupplyQuantity }}" data-unit="{{ $supplyIssueUnit }}" {{ $oldSupplyId === (string) $supplyItem->id ? 'selected' : '' }}>{{ $supplyItem->name }} (Available: {{ $supplyAvailableDisplay }} {{ $supplyIssueUnit }})</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="form-group supply-quantity-group {{ $oldSupplyId !== '' ? 'is-visible' : '' }}" data-supply-quantity-group>
                                        <label for="consultSupplyQuantity{{ $supplyIndex }}" data-supply-quantity-label>Quantity</label>
                                        <input type="number" name="supply_quantity[]" id="consultSupplyQuantity{{ $supplyIndex }}" class="form-control" data-supply-quantity min="0.01" step="0.01" placeholder="Enter amount" value="{{ $oldSupplyQuantity }}" {{ $supplyEntryVisible && $oldSupplyId !== '' ? 'required' : 'disabled' }}>
                                    </div>
                                </div>
                            </div>
                        @endfor
                    </div>
                    <div class="medicine-add-row">
                        <button type="button" class="medicine-add-button" id="addSupplyButton"><x-outline-icon name="plus-circle" /><span>Add Another Supply</span></button>
                        <span class="medicine-selection-count" id="supplySelectionCount">0 of 10 selected</span>
                    </div>
                    <p class="supply-preview-note">Supply entries are for form preview only; stock is not deducted yet.</p>
                </div>
            </section>

            <section class="consult-card clinical-findings-card">
                <div class="consult-section-heading">
                    <span class="consult-section-icon" aria-hidden="true"><x-outline-icon name="document-text" /></span>
                    <div class="consult-section-copy">
                        <h3>Assessment and Recommendations</h3>
                        <p>Document the patient's findings and assessments.</p>
                    </div>
                </div>
                <div class="clinical-recommendation-grid" data-document-service-hide>
                    <div class="clinical-recommendation-column">
                        <div class="form-group">
                            <label for="consultLaboratoryImagingType">Additional Recommendation <span class="visit-field-badge is-muted">Optional</span></label>
                            <select name="laboratory_imaging_type" id="consultLaboratoryImagingType" class="form-control" data-clinic-select>
                                <option value="" {{ $draftValue('laboratory_imaging_type') === '' ? 'selected' : '' }}>None</option>
                                <option value="laboratories_imaging" {{ $draftValue('laboratory_imaging_type') === 'laboratories_imaging' ? 'selected' : '' }}>Laboratories / Imaging</option>
                                <option value="others" {{ $draftValue('laboratory_imaging_type') === 'others' ? 'selected' : '' }}>Others</option>
                            </select>
                        </div>
                        <div class="form-group laboratory-imaging-request-group {{ $draftValue('laboratory_imaging_type') ? 'is-visible' : '' }}" id="laboratoryImagingRequestGroup">
                            <label for="consultLaboratoryImagingRequest" id="consultLaboratoryImagingRequestLabel">{{ $draftValue('laboratory_imaging_type') === 'others' ? 'Other Recommendation' : 'Requested Test / Procedure' }}</label>
                            <input type="text" name="laboratory_imaging_request" id="consultLaboratoryImagingRequest" class="form-control @error('laboratory_imaging_request') is-invalid @enderror" value="{{ $draftValue('laboratory_imaging_request') }}" maxlength="500" placeholder="{{ $draftValue('laboratory_imaging_type') === 'others' ? 'Type the recommendation' : 'Type the requested laboratory test or imaging procedure' }}" {{ $draftValue('laboratory_imaging_type') ? 'required' : 'disabled' }}>
                            @error('laboratory_imaging_request')
                                <div class="form-error form-error-server">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="clinical-recommendation-column">
                        <div class="form-group">
                            <label for="consultReferral">Referral</label>
                            <select name="referral_type" id="consultReferral" class="form-control" data-clinic-select>
                                <option value="none" {{ $draftValue('referral_type', 'none') === 'none' ? 'selected' : '' }}>No Referral</option>
                                @foreach(($referralOptions ?? []) as $referralOption)
                                    <option value="{{ $referralOption->code }}" {{ $draftValue('referral_type') === $referralOption->code ? 'selected' : '' }}>{{ $referralOption->name }}</option>
                                @endforeach
                            </select>
                            <div class="form-help">Use this when the patient needs care beyond the school clinic.</div>
                        </div>
                        <div class="form-group referral-details-group {{ $draftValue('referral_type', 'none') === 'others' ? 'is-visible' : '' }}" id="referralDetailsGroup">
                            <label for="consultReferralDetails">Referral Details</label>
                            <input type="text" name="referral_details" id="consultReferralDetails" class="form-control" value="{{ $draftValue('referral_details') }}" maxlength="500" placeholder="Specify the referral destination or reason">
                            @error('referral_details')
                                <div class="form-error form-error-server">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label for="consultRemarks">Remarks / Assessment</label>
                    <textarea name="remarks" id="consultRemarks" class="form-control" rows="5" required placeholder="Describe symptoms or concerns...">{{ $draftValue('remarks') }}</textarea>
                </div>
                <div class="form-actions">
                    <a href="{{ route($walkinIndexRoute) }}" class="btn-cancel">
                        <x-outline-icon name="x-mark" />
                        <span>Cancel</span>
                    </a>
                    <button type="button" class="btn-cancel btn-draft" id="saveConsultationDraftButton">
                        <x-outline-icon name="document-text" />
                        <span>Save Draft</span>
                    </button>
                    <button type="submit" class="btn-save" id="finalizeConsultationButton">
                        <span>Save &amp; Finalize Consultation</span>
                    </button>
                </div>
            </section>
        </form>
    </div>
</div>

@if($canManageMarConfiguration)
    @include('admin.partials.consultation-add-condition')
    <div class="consultation-mar-modal" id="consultationMarSubcategoryModal" aria-hidden="true" hidden>
        <div class="consultation-mar-dialog" role="dialog" aria-modal="true" aria-labelledby="consultationMarDialogTitle">
            <div class="consultation-mar-dialog-header">
                <div class="consultation-mar-dialog-heading">
                    <span class="consultation-mar-dialog-icon" aria-hidden="true"><x-outline-icon name="plus-circle" /></span>
                    <div>
                        <h2 id="consultationMarDialogTitle">Add Subcategory</h2>
                        <p>Create a new numbered entry under the selected clearance type.</p>
                    </div>
                </div>
                <button type="button" class="consultation-mar-dialog-close" data-close-consultation-mar aria-label="Close Add Subcategory">
                    <x-outline-icon name="x-mark" />
                </button>
            </div>
            <form id="consultationMarSubcategoryForm" class="consultation-mar-dialog-body">
                <div class="consultation-mar-field">
                    <label for="consultationMarParentSelect" id="consultationMarParentLabel">Clearance Type</label>
                    <select id="consultationMarParentSelect" class="form-control" data-clinic-select required>
                        <option value="">Select clearance type</option>
                        @foreach($clearanceParentTypes as $clearanceType)
                            <option value="{{ $clearanceType->id }}" data-clearance-type-name="{{ $clearanceType->name }}">{{ $clearanceType->name }}</option>
                        @endforeach
                    </select>
                </div>
                <p class="consultation-mar-parent">Clearance type: <strong id="consultationMarParentName">Select a clearance</strong></p>
                <div class="consultation-mar-field">
                    <label for="consultationMarSubcategoryName">Subcategory Name</label>
                    <input type="text" id="consultationMarSubcategoryName" name="name" maxlength="160" placeholder="Enter subcategory name" required>
                </div>
                <fieldset class="consultation-mar-source-box">
                    <legend>MAR data source</legend>
                    <div class="consultation-mar-source-value">
                        <span class="consultation-mar-source-icon" aria-hidden="true"><x-outline-icon name="clipboard-document-list" /></span>
                        <span>
                            <strong>Consultation Records</strong>
                            <small>Automatically selected from the Consultation Form.</small>
                        </span>
                    </div>
                </fieldset>
                <p class="consultation-mar-error" id="consultationMarSubcategoryError" role="alert" hidden></p>
                <div class="consultation-mar-dialog-actions">
                    <button type="button" class="consultation-mar-cancel" data-close-consultation-mar>Cancel</button>
                    <button type="submit" class="consultation-mar-save" id="consultationMarSubcategorySave">Save Subcategory</button>
                </div>
            </form>
        </div>
    </div>
@endif

<nav class="consultation-utility-rail" id="consultationUtilityRail" aria-label="Consultation tools">
    <button type="button" class="utility-rail-button" data-utility-target="medical_conditions" title="Medical Conditions">
        <x-outline-icon name="heart-pulse" />
        <span>Medical Conditions</span>
        <span class="utility-rail-count">{{ $patientMedicalInfoCount }}</span>
    </button>
    <button type="button" class="utility-rail-button" data-utility-target="inventory" title="Live Stock Tally">
        <x-outline-icon name="cube" />
        <span>Stock Tally</span>
        <span class="utility-rail-count">{{ $items->count() + $supplyItems->count() }}</span>
    </button>
    @if($student)
        <button type="button" class="utility-rail-button" data-utility-target="recent_records" title="Recent Records">
            <x-outline-icon name="clock" />
            <span>Recent Records</span>
            <span class="utility-rail-count">{{ $studentRecentRecords->count() }}</span>
        </button>
    @endif
</nav>

<aside id="right-utility-panel" aria-hidden="true" aria-label="Consultation utility panel">
    <header class="utility-panel-header">
        <x-outline-icon name="heart-pulse" id="utilityPanelIcon" />
        <h2 class="utility-panel-title" id="utilityPanelTitle">Medical Conditions</h2>
        <button type="button" id="close-utility-panel" aria-label="Close utility panel">&times;</button>
    </header>
    <button type="button" id="expand-utility-panel" aria-label="Expand recent records panel" title="Expand recent records">&lt;</button>

    <section class="utility-panel-pane" data-utility-pane="medical_conditions">
        <p class="utility-pane-note">Saved health details. Confirm them with the patient.</p>

        <section class="medical-condition-group">
            <h3>{{ $isEmployeePatient ? 'Past Medical History' : 'Medical History' }}</h3>
            @if(count($patientMedicalHistory) || $patientOtherMedicalHistory !== '' || $patientDisabilityDetails !== '' || $patientHasReportedIllness)
                @if(count($patientMedicalHistory))
                    <div class="medical-condition-chips">
                        @foreach($patientMedicalHistory as $historyItem)
                            <span class="medical-condition-chip">{{ $historyItem }}</span>
                        @endforeach
                    </div>
                @endif
                @if($patientOtherMedicalHistory !== '')
                    <div class="medical-condition-detail">
                        <span>{{ $isEmployeePatient ? 'Other childhood illness' : 'Other details' }}</span>
                        <strong>{{ $patientOtherMedicalHistory }}</strong>
                    </div>
                @endif
                @if($patientDisabilityDetails !== '')
                    <div class="medical-condition-detail">
                        <span>Disability</span>
                        <strong>{{ $patientDisabilityDetails }}</strong>
                    </div>
                @endif
                @if($patientHasReportedIllness && !count($patientMedicalHistory) && $patientOtherMedicalHistory === '')
                    <p class="medical-condition-status">Medical condition reported; no further details are saved.</p>
                @endif
            @else
                <p class="medical-condition-empty">No medical history is listed in the saved profile.</p>
            @endif
        </section>

        @if($isEmployeePatient)
            <section class="medical-condition-group">
                <h3>Hospitalization &amp; Surgery</h3>
                @forelse($patientEmployeeHistoryDetails as $healthDetail)
                    <div class="medical-condition-detail">
                        <span>{{ $healthDetail['label'] }}</span>
                        <strong>{{ $healthDetail['value'] }}</strong>
                    </div>
                @empty
                    <p class="medical-condition-empty">No hospitalization or surgery details are saved.</p>
                @endforelse
            </section>

            <section class="medical-condition-group">
                <h3>Family History</h3>
                @if(count($patientEmployeeFamilyHistory) || $patientEmployeeFamilyHistoryOther !== '')
                    @if(count($patientEmployeeFamilyHistory))
                        <div class="medical-condition-chips">
                            @foreach($patientEmployeeFamilyHistory as $familyHistoryItem)
                                <span class="medical-condition-chip">{{ $familyHistoryItem }}</span>
                            @endforeach
                        </div>
                    @endif
                    @if($patientEmployeeFamilyHistoryOther !== '')
                        <div class="medical-condition-detail">
                            <span>Other family history</span>
                            <strong>{{ $patientEmployeeFamilyHistoryOther }}</strong>
                        </div>
                    @endif
                @else
                    <p class="medical-condition-empty">No family history details are saved.</p>
                @endif
            </section>

            <section class="medical-condition-group">
                <h3>Lifestyle &amp; Travel</h3>
                @forelse($patientEmployeeLifestyleDetails as $healthDetail)
                    <div class="medical-condition-detail">
                        <span>{{ $healthDetail['label'] }}</span>
                        <strong>{{ $healthDetail['value'] }}</strong>
                    </div>
                @empty
                    <p class="medical-condition-empty">No lifestyle or travel answers are saved.</p>
                @endforelse
            </section>
        @endif

        <section class="medical-condition-group">
            <h3>Allergies</h3>
            @if($patientNoKnownAllergies)
                <p class="medical-condition-status is-clear">No known allergies reported.</p>
            @elseif($hasSavedAllergyDetails)
                @if($patientEmployeeAllergies !== '')
                    <div class="medical-condition-detail">
                        <span>Reported allergies</span>
                        <strong>{{ $patientEmployeeAllergies }}</strong>
                    </div>
                @endif
                @if(count($patientFoodAllergies))
                    <div class="medical-condition-detail">
                        <span>Food</span>
                        <strong>{{ implode(', ', $patientFoodAllergies) }}</strong>
                    </div>
                @endif
                @if(count($patientMedicineAllergies))
                    <div class="medical-condition-detail">
                        <span>Medicine</span>
                        <strong>{{ implode(', ', $patientMedicineAllergies) }}</strong>
                    </div>
                @endif
                @if(count($patientOtherAllergies))
                    <div class="medical-condition-detail">
                        <span>Other</span>
                        <strong>{{ implode(', ', $patientOtherAllergies) }}</strong>
                    </div>
                @endif
            @else
                <p class="medical-condition-empty">
                    {{ optional($patientHealthProfile)->no_allergies === false ? 'Allergies reported, but no details are saved.' : 'No allergy details are saved.' }}
                </p>
            @endif
        </section>

        @if($patientCurrentMedications !== '')
            <section class="medical-condition-group">
                <h3>Current Medications</h3>
                <div class="medical-condition-detail">
                    <span>Saved medications</span>
                    <strong>{{ $patientCurrentMedications }}</strong>
                </div>
            </section>
        @endif

        <section class="medical-condition-group">
            <h3>Remarks</h3>
            @forelse($patientWalkInReviewNotes as $reviewNote)
                <div class="medical-condition-detail">
                    @if($reviewNote['label'] !== 'Remarks')
                        <span>{{ $reviewNote['label'] }}</span>
                    @endif
                    <strong class="medical-review-note">{{ $reviewNote['value'] }}</strong>
                </div>
            @empty
                <p class="medical-condition-empty">No remarks are saved for this patient.</p>
            @endforelse
        </section>
    </section>

    <section class="utility-panel-pane" data-utility-pane="inventory">
        <div class="inventory-stock-tabs" role="tablist" aria-label="Inventory stock category">
            <button type="button" class="inventory-stock-tab is-active" id="inventoryMedicineTab" data-stock-tab="medicine" role="tab" aria-selected="true" aria-controls="inventoryMedicineList">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="8" transform="rotate(45 12 12)" /><path d="m6.4 17.6 11.2-11.2" /></svg>
                <span>Medicines</span><span class="inventory-stock-tab-count">({{ $items->count() }})</span>
            </button>
            <button type="button" class="inventory-stock-tab" id="inventorySupplyTab" data-stock-tab="supply" role="tab" aria-selected="false" aria-controls="inventorySupplyList">
                <x-outline-icon name="cube" />
                <span>Supplies</span><span class="inventory-stock-tab-count">({{ $supplyItems->count() }})</span>
            </button>
        </div>
        <div class="inventory-panel-search" id="inventoryPanelSearch">
            <div class="inventory-panel-search-wrap">
                <input
                    type="search"
                    id="inventoryPanelSearchInput"
                    class="inventory-panel-search-input"
                    placeholder="Search medicine..."
                    autocomplete="off"
                    aria-label="Search medicine inventory"
                >
            </div>
            <button
                type="button"
                class="inventory-panel-search-toggle"
                id="inventoryPanelSearchToggle"
                aria-label="Open medicine search"
                aria-expanded="false"
                aria-controls="inventoryPanelSearchInput"
            >
                <x-outline-icon name="magnifying-glass" />
            </button>
        </div>
        <div class="inventory-tally-list" id="inventoryMedicineList" data-stock-list="medicine" role="tabpanel" aria-labelledby="inventoryMedicineTab">
            @forelse($items as $item)
                @php
                    $drawerAvailable = $item->hasDispensingConversion() ? $item->availableDispensingQuantity() : (float) $item->quantity;
                    $drawerUnit = $item->hasDispensingConversion() ? ($item->dispensing_unit ?: $item->unit) : ($item->unit ?: 'pcs');
                    $drawerAvailableDisplay = rtrim(rtrim(number_format($drawerAvailable, 2, '.', ''), '0'), '.');
                    $drawerStockDisplay = rtrim(rtrim(number_format((float) $item->quantity, 2, '.', ''), '0'), '.');
                    $drawerLowStock = (float) $item->quantity <= (float) ($item->minimum_stock ?? 0);
                @endphp
                <article class="inventory-tally-item" data-inventory-item="{{ $item->id }}" data-stock-card>
                    <div class="inventory-tally-row">
                        <span class="inventory-tally-name">{{ $item->name }}</span>
                        <span class="stock-badge {{ $drawerLowStock ? 'low' : '' }}">{{ $drawerLowStock ? 'Low' : 'In Stock' }}</span>
                    </div>
                    <div class="inventory-tally-meta">
                        {{ $drawerAvailableDisplay }} {{ $drawerUnit }} available
                        @if($item->hasDispensingConversion())
                            | {{ $drawerStockDisplay }} {{ $item->unit }} in storage
                        @endif
                    </div>
                    <div class="inventory-tally-expiry">
                        Expiration date: {{ optional($item->expiration_date)->format('M d, Y') ?: 'Not recorded' }}
                    </div>
                    <div class="inventory-tally-actions">
                        <button type="button" class="inventory-issue-button" data-issue-medicine="{{ $item->id }}">Issue</button>
                    </div>
                </article>
            @empty
                <div class="documents-empty">No medicines are currently available.</div>
            @endforelse
        </div>
        <div class="inventory-tally-list" id="inventorySupplyList" data-stock-list="supply" role="tabpanel" aria-labelledby="inventorySupplyTab" hidden>
            @forelse($supplyItems as $supplyItem)
                @php
                    $supplyAvailable = $supplyItem->availableDispensingQuantity();
                    $supplyUnit = $supplyItem->hasDispensingConversion() ? ($supplyItem->dispensing_unit ?: $supplyItem->unit) : ($supplyItem->unit ?: 'pcs');
                    $supplyAvailableDisplay = rtrim(rtrim(number_format($supplyAvailable, 2, '.', ''), '0'), '.');
                    $supplyStockDisplay = rtrim(rtrim(number_format((float) $supplyItem->quantity, 2, '.', ''), '0'), '.');
                    $supplyLowStock = (float) $supplyItem->quantity <= (float) ($supplyItem->minimum_stock ?? 0);
                @endphp
                <article class="inventory-tally-item inventory-supply-item" data-stock-card>
                    <div class="inventory-tally-row">
                        <span class="inventory-tally-name">{{ $supplyItem->name }}</span>
                        <span class="stock-badge {{ $supplyLowStock ? 'low' : '' }}">{{ $supplyLowStock ? 'Low' : 'In Stock' }}</span>
                    </div>
                    <div class="inventory-tally-meta">
                        {{ $supplyAvailableDisplay }} {{ $supplyUnit }} available
                        @if($supplyItem->hasDispensingConversion())
                            | {{ $supplyStockDisplay }} {{ $supplyItem->unit }} in storage
                        @endif
                    </div>
                    <div class="inventory-tally-expiry">
                        Expiration date: {{ optional($supplyItem->expiration_date)->format('M d, Y') ?: 'Not recorded' }}
                    </div>
                    <div class="inventory-tally-actions">
                        <button type="button" class="inventory-issue-button" data-issue-supply="{{ $supplyItem->id }}">Issue</button>
                    </div>
                </article>
            @empty
                <div class="documents-empty">No supplies are currently available.</div>
            @endforelse
        </div>
        <div class="inventory-search-empty" id="inventorySearchEmpty">
            No medicine matches your search.
        </div>
    </section>

    <section class="utility-panel-pane" data-utility-pane="recent_records">
        <p class="utility-pane-note">All recent records for this student.</p>
        <div class="consultation-treatment-table-wrap">
            <table class="consultation-treatment-table">
                <thead>
                    <tr>
                        <th class="treatment-date-col">Date</th>
                        <th class="treatment-time-col">Time In</th>
                        <th class="treatment-time-col">Time Out</th>
                        <th class="treatment-service-col">Service</th>
                        <th class="treatment-complaint-col">Complaints / Impression</th>
                        <th class="treatment-medicine-col">Treatment / Medicines</th>
                        <th class="treatment-quantity-col">Qty</th>
                        <th class="treatment-staff-col">Attending Staff</th>
                    </tr>
                </thead>
                <tbody>
                    @if($student && $studentRecentRecords->count())
                        @forelse($studentRecentRecords as $consultation)
                            @php
                                $consultationMedicineLines = $consultation->medicines->filter(fn ($line) => trim((string) ($line->medicine ?: optional($line->item)->name)) !== '');
                                $consultMedicine = $consultationMedicineLines->isNotEmpty()
                                    ? $consultationMedicineLines->map(fn ($line) => $line->medicine ?: optional($line->item)->name)->implode(', ')
                                    : trim((string) (optional($consultation->medicineItem)->name ?: $consultation->medicine));
                                $consultStaff = trim((string) ($consultation->attending_staff_name ?: optional($consultation->attendingStaff)->name));
                                $consultQuantity = $consultationMedicineLines->isNotEmpty()
                                    ? $consultationMedicineLines->map(fn ($line) => rtrim(rtrim(number_format((float) $line->quantity, 2, '.', ''), '0'), '.'))->implode(', ')
                                    : ((float) $consultation->medicine_quantity > 0 ? rtrim(rtrim(number_format((float) $consultation->medicine_quantity, 2, '.', ''), '0'), '.') : '');
                                $consultTimeIn = $consultation->time_in ?: optional($consultation->created_at)->format('H:i:s');
                                $consultTimeOut = $consultation->time_out ?: optional($consultation->updated_at)->format('H:i:s');
                                $consultComplaint = trim((string) $consultation->reason_for_visit);
                                $consultImpression = trim((string) $consultation->comments);
                                $consultReferralLabels = collect($referralOptions ?? [])
                                    ->mapWithKeys(fn ($option) => [$option->code => $option->name])
                                    ->union([
                                        'hospital_without_nurse' => 'Refer to Hospital (Without Nurse)',
                                        'hospital_with_nurse' => 'Refer to Hospital (With Nurse)',
                                        'general' => 'Referral (General)',
                                        'others' => 'Others',
                                    ])
                                    ->all();
                                $consultReferralType = trim((string) ($consultation->referral_type ?? ''));
                                $consultReferral = $consultReferralType !== '' && $consultReferralType !== 'none'
                                    ? ($consultReferralLabels[$consultReferralType] ?? $consultReferralType)
                                    : '';
                                if ($consultReferral !== '' && trim((string) ($consultation->referral_details ?? '')) !== '') {
                                    $consultReferral .= ': ' . trim((string) $consultation->referral_details);
                                }
                                $consultLaboratoryImagingRequest = trim((string) ($consultation->laboratory_imaging_request ?? ''));
                                $consultLaboratoryImagingType = $consultation->laboratory_imaging_type === 'others' ? 'Other Recommendation' : 'Laboratories / Imaging';
                            @endphp
                            <tr>
                                <td>{{ optional($consultation->consultation_date)->format('m/d/Y') ?: optional($consultation->created_at)->format('m/d/Y') ?: '-' }}</td>
                                <td>{{ $consultTimeIn ? \Carbon\Carbon::parse($consultTimeIn)->format('g:i A') : '-' }}</td>
                                <td>{{ $consultTimeOut ? \Carbon\Carbon::parse($consultTimeOut)->format('g:i A') : '-' }}</td>
                                <td>{{ $consultation->service ?: 'Consultation' }}</td>
                                <td>
                                    <span class="treatment-table-entry">
                                        <span class="treatment-table-entry-label">Complaint</span>
                                        <span class="treatment-table-entry-value">{{ $consultComplaint ?: 'No complaint recorded.' }}</span>
                                    </span>
                                    <span class="treatment-table-entry">
                                        <span class="treatment-table-entry-label">Impression</span>
                                        <span class="treatment-table-entry-value">{{ $consultImpression ?: 'No assessment recorded.' }}</span>
                                    </span>
                                    @if($consultReferral !== '')
                                        <span class="treatment-table-entry">
                                            <span class="treatment-table-entry-label">Referral</span>
                                            <span class="treatment-table-entry-value">{{ $consultReferral }}</span>
                                        </span>
                                    @endif
                                    @if($consultLaboratoryImagingRequest !== '')
                                        <span class="treatment-table-entry">
                                            <span class="treatment-table-entry-label">{{ $consultLaboratoryImagingType }}</span>
                                            <span class="treatment-table-entry-value">{{ $consultLaboratoryImagingRequest }}</span>
                                        </span>
                                    @endif
                                </td>
                                <td>{{ $consultMedicine !== '' && strtolower($consultMedicine) !== 'none' ? $consultMedicine : 'No medicine issued' }}</td>
                                <td class="treatment-quantity-col">{{ $consultQuantity !== '' ? $consultQuantity : '-' }}</td>
                                <td>{{ $consultStaff ?: 'Clinic Staff' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="consultation-treatment-empty">No recent records are available for this student.</td>
                            </tr>
                        @endforelse
                    @else
                        <tr>
                            <td colspan="8" class="consultation-treatment-empty">No recent records are available for this student.</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </section>

</aside>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    (function () {
        const medicineEntries = Array.from(document.querySelectorAll('[data-medicine-entry]'));
        const addMedicineButton = document.getElementById('addMedicineButton');
        const medicineSelectionCount = document.getElementById('medicineSelectionCount');
        const supplyEntries = Array.from(document.querySelectorAll('[data-supply-entry]'));
        const supplyCard = document.getElementById('supplyDispensingCard');
        const supplyBody = document.getElementById('supplyDispensingBody');
        const suppliesActiveInput = document.getElementById('suppliesActiveInput');
        const supplyToggleButton = document.getElementById('toggleSuppliesButton');
        const addSupplyButton = document.getElementById('addSupplyButton');
        const supplySelectionCount = document.getElementById('supplySelectionCount');
        const utilityPanel = document.getElementById('right-utility-panel');
        const utilityRail = document.getElementById('consultationUtilityRail');
        const utilityButtons = Array.from(document.querySelectorAll('[data-utility-target]'));
        const utilityPanes = Array.from(document.querySelectorAll('[data-utility-pane]'));
        const utilityTitle = document.getElementById('utilityPanelTitle');
        const utilityPanelIcon = document.getElementById('utilityPanelIcon');
        const expandUtilityPanel = document.getElementById('expand-utility-panel');
        const closeUtilityPanel = document.getElementById('close-utility-panel');
        const headerQuickActions = document.getElementById('headerQuickActions');
        const inventoryCards = Array.from(document.querySelectorAll('[data-stock-card]'));
        const issueButtons = Array.from(document.querySelectorAll('[data-issue-medicine]'));
        const supplyIssueButtons = Array.from(document.querySelectorAll('[data-issue-supply]'));
        const stockTabs = Array.from(document.querySelectorAll('[data-stock-tab]'));
        const stockLists = Array.from(document.querySelectorAll('[data-stock-list]'));
        const inventorySearchShell = document.getElementById('inventoryPanelSearch');
        const inventorySearchInput = document.getElementById('inventoryPanelSearchInput');
        const inventorySearchToggle = document.getElementById('inventoryPanelSearchToggle');
        const inventorySearchEmpty = document.getElementById('inventorySearchEmpty');
        const consultationForm = document.getElementById('consultationForm');
        const consultationServiceSelect = document.getElementById('consultService');
        const documentServiceHideFields = Array.from(document.querySelectorAll('[data-document-service-hide]'));
        const finalizeButton = document.getElementById('finalizeConsultationButton');
        const certificateSelect = document.getElementById('consultCertificate');
        const certificateDetailsGroup = document.getElementById('certificateDetailsGroup');
        const certificateDetailsInput = document.getElementById('consultCertificateDetails');
        const addSubcategoryButton = document.getElementById('consultAddSubcategoryButton');
        const marSubcategoryModal = document.getElementById('consultationMarSubcategoryModal');
        const marSubcategoryForm = document.getElementById('consultationMarSubcategoryForm');
        const marSubcategoryNameInput = document.getElementById('consultationMarSubcategoryName');
        const marSubcategoryParentSelect = document.getElementById('consultationMarParentSelect');
        const marSubcategoryParentName = document.getElementById('consultationMarParentName');
        const marSubcategoryError = document.getElementById('consultationMarSubcategoryError');
        const marSubcategorySave = document.getElementById('consultationMarSubcategorySave');
        const marSubcategoryStoreUrlTemplate = @json($consultationSubcategoryStoreUrl);
        const bpInput = document.getElementById('consultBp');
        const referralSelect = document.getElementById('consultReferral');
        const referralDetailsGroup = document.getElementById('referralDetailsGroup');
        const referralDetailsInput = document.getElementById('consultReferralDetails');
        const laboratoryImagingTypeSelect = document.getElementById('consultLaboratoryImagingType');
        const laboratoryImagingRequestGroup = document.getElementById('laboratoryImagingRequestGroup');
        const laboratoryImagingRequestInput = document.getElementById('consultLaboratoryImagingRequest');
        const laboratoryImagingRequestLabel = document.getElementById('consultLaboratoryImagingRequestLabel');
        const covidStatusInputs = Array.from(document.querySelectorAll('input[name="covid_status"]'));
        const covidPositiveDateGroup = document.getElementById('covidPositiveDateGroup');
        const covidPositiveDateInput = document.getElementById('consultCovidPositiveDate');
        const saveConsultationDraftButton = document.getElementById('saveConsultationDraftButton');
        const saveConsultationDraftUrl = @json(route($walkinStoreRoute === 'assistant.walkin.store' ? 'assistant.walkin.consultation-draft' : 'walkin.consultation-draft'));
        const walkinIndexUrl = @json(route($walkinIndexRoute));
        const consultationDraftStorageKey = @json($consultationDraftStorageKey);
        const legacyConsultationDraftStorageKey = @json($legacyConsultationDraftStorageKey);
        let isSubmittingConsultation = false;
        let activeUtility = '';
        let lastMarSubcategoryTrigger = null;
        let draftSaveTimer = null;
        let activeStockCategory = 'medicine';

        function syncPopulatedFieldState(field) {
            if (!field) return;
            const val = (field.value || '').trim();
            const hasVal = val !== '' && val !== 'none';

            field.classList.toggle('has-value', hasVal);

            const vitalGroup = field.closest('.physical-assessment-card .form-group');
            if (vitalGroup) {
                vitalGroup.classList.toggle('has-value', hasVal);
            }

            const shell = field.closest('.clinic-select-shell');
            if (shell) {
                const display = shell.querySelector('.clinic-select-display');
                if (display) {
                    display.classList.toggle('has-value', hasVal);
                }
            }
        }

        function collectConsultationDraftFields() {
            if (!consultationForm) return {};

            const fields = {};
            const formData = new FormData(consultationForm);
            formData.forEach(function (value, key) {
                if (key === '_token' || key === 'student_number' || key === 'user_role' || key === 'user_type') return;

                if (Object.prototype.hasOwnProperty.call(fields, key)) {
                    fields[key] = Array.isArray(fields[key]) ? fields[key].concat([String(value)]) : [fields[key], String(value)];
                    return;
                }

                fields[key] = String(value);
            });
            return fields;
        }

        function moveLegacyConsultationDraftsToSessionStorage() {
            try {
                const legacyLocalKeys = [];
                for (let index = 0; index < localStorage.length; index++) {
                    const key = localStorage.key(index);
                    if (key && key.startsWith('consultation-draft:')) legacyLocalKeys.push(key);
                }

                legacyLocalKeys.forEach(function (key) {
                    const value = localStorage.getItem(key);
                    if (value === null) return;
                    const targetKey = key === legacyConsultationDraftStorageKey
                        ? consultationDraftStorageKey
                        : key;
                    if (sessionStorage.getItem(targetKey) === null) sessionStorage.setItem(targetKey, value);
                    localStorage.removeItem(key);
                    if (targetKey !== key) sessionStorage.removeItem(key);
                });

                const currentLegacyDraft = sessionStorage.getItem(legacyConsultationDraftStorageKey);
                if (currentLegacyDraft !== null) {
                    if (sessionStorage.getItem(consultationDraftStorageKey) === null) {
                        sessionStorage.setItem(consultationDraftStorageKey, currentLegacyDraft);
                    }
                    sessionStorage.removeItem(legacyConsultationDraftStorageKey);
                }
            } catch (error) {
                console.warn('Unable to migrate the previous consultation draft to this tab session.', error);
            }
        }

        function persistSessionConsultationDraft() {
            if (!consultationForm || !consultationDraftStorageKey) return;

            try {
                sessionStorage.setItem(consultationDraftStorageKey, JSON.stringify({
                    saved_at: new Date().toISOString(),
                    fields: collectConsultationDraftFields(),
                }));
            } catch (error) {
                console.warn('Unable to keep the consultation draft for this tab session.', error);
            }
        }

        function scheduleLocalConsultationDraftSave() {
            window.clearTimeout(draftSaveTimer);
            draftSaveTimer = window.setTimeout(persistSessionConsultationDraft, 250);
        }

        function restoreSessionConsultationDraft() {
            if (!consultationForm || !consultationDraftStorageKey) return;

            moveLegacyConsultationDraftsToSessionStorage();

            let savedDraft;
            try {
                savedDraft = JSON.parse(sessionStorage.getItem(consultationDraftStorageKey) || 'null');
            } catch (error) {
                savedDraft = null;
            }

            const fields = savedDraft?.fields;
            if (!fields || typeof fields !== 'object') return;

            Object.entries(fields).forEach(function ([name, rawValue]) {
                const values = Array.isArray(rawValue) ? rawValue : [rawValue];
                const targets = Array.from(consultationForm.elements).filter(function (field) {
                    return field.name === name;
                });
                if (!targets.length) return;

                if (targets[0].type === 'radio' || targets[0].type === 'checkbox') {
                    targets.forEach(function (field) {
                        field.checked = values.includes(field.value);
                    });
                    return;
                }

                targets.forEach(function (field, index) {
                    const value = field.closest('[data-supply-entry]')
                        ? (values[index] ?? '')
                        : (values[index] ?? values[0] ?? '');
                    field.value = value;
                    if (field.closest('[data-medicine-entry]') && value !== '') {
                        field.closest('[data-medicine-entry]').classList.add('is-visible');
                    }
                    if (field.closest('[data-supply-entry]') && value !== '') {
                        field.closest('[data-supply-entry]').classList.add('is-visible');
                    }
                    field.dispatchEvent(new Event('change', { bubbles: true }));
                });
            });

            syncReferralDetails();
            syncLaboratoryImagingRequest();
            syncCovidPositiveDate();
            updateMedicineSelections();
            syncSupplyPanel();
            syncAllPopulatedFields();
        }

        async function saveConsultationDraft() {
            if (!consultationForm || !saveConsultationDraftButton) return;

            persistSessionConsultationDraft();
            saveConsultationDraftButton.classList.add('is-saving');
            saveConsultationDraftButton.disabled = true;
            const label = saveConsultationDraftButton.querySelector('span');
            const originalLabel = label?.textContent || 'Save Draft';
            if (label) label.textContent = 'Saving Draft...';

            try {
                const response = await fetch(saveConsultationDraftUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new FormData(consultationForm),
                });
                const payload = await response.json().catch(function () { return {}; });
                if (!response.ok || !payload.success) {
                    const validationMessage = Object.values(payload.errors || {})
                        .flat()
                        .find(function (message) { return typeof message === 'string' && message.trim() !== ''; });
                    throw new Error(validationMessage || payload.message || 'The consultation draft could not be saved.');
                }

                sessionStorage.removeItem(consultationDraftStorageKey);
                if (label) label.textContent = 'Draft Saved';
                window.AdminLoading?.showAction('Opening Walk-In');
                window.setTimeout(function () {
                    window.location.assign(walkinIndexUrl);
                }, 80);
            } catch (error) {
                console.error(error);
                if (label) label.textContent = 'Save Draft';
                window.setTimeout(function () {
                    if (label) label.textContent = originalLabel;
                }, 1800);
            } finally {
                saveConsultationDraftButton.classList.remove('is-saving');
                saveConsultationDraftButton.disabled = false;
            }
        }

        function selectedConsultationClearanceOption() {
            if (!certificateSelect || certificateSelect.selectedIndex < 0) return null;

            const selected = certificateSelect.options[certificateSelect.selectedIndex];
            return selected && selected.dataset.clearanceTypeId ? selected : null;
        }

        function syncAddSubcategoryButton() {
            if (!addSubcategoryButton) return;

            const selected = selectedConsultationClearanceOption();
            addSubcategoryButton.title = selected
                ? `Add a subcategory under ${selected.dataset.clearanceTypeName || 'this clearance'}`
                : 'Add a subcategory under any consultation clearance type';
        }

        function syncCertificateDetailsField() {
            const selected = certificateSelect?.options[certificateSelect.selectedIndex];
            const showDetails = selected?.dataset.requiresCertificateDetails === 'true';

            certificateDetailsGroup?.classList.toggle('is-visible', showDetails);
            if (certificateDetailsInput) {
                certificateDetailsInput.required = showDetails;
                certificateDetailsInput.disabled = !showDetails;
            }
        }

        function setConsultationMarError(message) {
            if (!marSubcategoryError) return;

            marSubcategoryError.textContent = message || '';
            marSubcategoryError.hidden = !message;
        }

        function closeConsultationMarModal() {
            if (!marSubcategoryModal) return;

            closeClinicSelects();
            marSubcategoryModal.classList.remove('is-open');
            marSubcategoryModal.setAttribute('aria-hidden', 'true');
            marSubcategoryModal.hidden = true;
            setConsultationMarError('');
            if (marSubcategoryForm) marSubcategoryForm.reset();
            marSubcategoryParentSelect?.dispatchEvent(new Event('change', { bubbles: true }));
            lastMarSubcategoryTrigger?.focus();
        }

        function openConsultationMarModal() {
            const selected = selectedConsultationClearanceOption();
            if (!marSubcategoryModal) return;

            lastMarSubcategoryTrigger = addSubcategoryButton;
            if (marSubcategoryParentSelect) {
                marSubcategoryParentSelect.value = selected?.dataset.clearanceTypeId || '';
                marSubcategoryParentSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            marSubcategoryParentName.textContent = selected?.dataset.clearanceTypeName || 'Select a clearance';
            setConsultationMarError('');
            marSubcategoryModal.hidden = false;
            marSubcategoryModal.classList.add('is-open');
            marSubcategoryModal.setAttribute('aria-hidden', 'false');
            window.setTimeout(function () {
                marSubcategoryNameInput?.focus();
            }, 80);
        }

        function appendConsultationSubcategoryOption(subcategory) {
            if (!certificateSelect || !subcategory) return;

            let group = Array.from(certificateSelect.querySelectorAll('optgroup')).find(function (candidate) {
                return candidate.dataset.clearanceTypeId === String(subcategory.clearance_type_id);
            });

            if (!group) {
                group = document.createElement('optgroup');
                group.label = subcategory.clearance_type_name;
                group.dataset.clearanceTypeId = String(subcategory.clearance_type_id);
                group.dataset.clearanceTypeName = subcategory.clearance_type_name;
                certificateSelect.appendChild(group);
            }

            const option = document.createElement('option');
            option.value = subcategory.code;
            option.textContent = subcategory.label;
            option.dataset.clearanceTypeId = String(subcategory.clearance_type_id);
            option.dataset.clearanceTypeName = subcategory.clearance_type_name;
            option.dataset.requiresCertificateDetails = String(
                String(subcategory.name || '').trim().toLowerCase() === 'excused letter'
            );
            group.appendChild(option);

            const shell = certificateSelect.closest('.clinic-select-shell');
            const menu = shell?.querySelector('.clinic-select-menu');
            if (menu) {
                const optionButton = document.createElement('button');
                optionButton.type = 'button';
                optionButton.className = 'clinic-select-option';
                optionButton.dataset.value = option.value;
                optionButton.textContent = option.textContent;
                optionButton.addEventListener('click', function () {
                    certificateSelect.value = option.value;
                    certificateSelect.dispatchEvent(new Event('change', { bubbles: true }));
                    closeClinicSelects();
                });
                menu.appendChild(optionButton);
            }

            certificateSelect.value = option.value;
            certificateSelect.dispatchEvent(new Event('change', { bubbles: true }));
            syncAddSubcategoryButton();
        }

        const syncLaboratoryImagingRequest = function () {
            const selectedType = laboratoryImagingTypeSelect?.value || '';
            const isDocumentService = String(consultationServiceSelect?.value || '').trim().toLowerCase() === 'clinic document services';
            const showRequest = ['laboratories_imaging', 'others'].includes(selectedType) && !isDocumentService;
            laboratoryImagingRequestGroup?.classList.toggle('is-visible', showRequest);
            if (laboratoryImagingRequestLabel) {
                laboratoryImagingRequestLabel.textContent = selectedType === 'others' ? 'Other Recommendation' : 'Requested Test / Procedure';
            }
            if (laboratoryImagingRequestInput) {
                laboratoryImagingRequestInput.required = showRequest;
                laboratoryImagingRequestInput.disabled = !showRequest;
                laboratoryImagingRequestInput.placeholder = selectedType === 'others'
                    ? 'Type the recommendation'
                    : 'Type the requested laboratory test or imaging procedure';
            }
        };

        laboratoryImagingTypeSelect?.addEventListener('change', syncLaboratoryImagingRequest);

        const syncDocumentServiceFields = function () {
            const isDocumentService = String(consultationServiceSelect?.value || '').trim().toLowerCase() === 'clinic document services';
            documentServiceHideFields.forEach(function (field) {
                field.classList.toggle('document-service-hidden', isDocumentService);
                field.querySelectorAll('input, select, textarea').forEach(function (control) {
                    if (isDocumentService && !control.disabled) {
                        control.disabled = true;
                        control.dataset.documentServiceDisabled = 'true';
                    } else if (!isDocumentService && control.dataset.documentServiceDisabled === 'true') {
                        control.disabled = false;
                        delete control.dataset.documentServiceDisabled;
                    }
                });
            });
            const conditionSelect = document.getElementById('consultCondition');
            if (conditionSelect) conditionSelect.required = !isDocumentService;
            if (!isDocumentService) {
                syncCovidPositiveDate();
                syncReferralDetails();
            }
            syncLaboratoryImagingRequest();
            syncSupplyPanel();
        };

        consultationServiceSelect?.addEventListener('change', syncDocumentServiceFields);

        const syncReferralDetails = function () {
            const showDetails = referralSelect?.value === 'others';
            referralDetailsGroup?.classList.toggle('is-visible', showDetails);
            if (referralDetailsInput) {
                referralDetailsInput.required = showDetails;
            }
        };

        referralSelect?.addEventListener('change', syncReferralDetails);

        const syncCovidPositiveDate = function () {
            const selectedStatus = covidStatusInputs.find(function (input) {
                return input.checked;
            })?.value || 'No';
            const showDate = selectedStatus === 'Yes';

            covidPositiveDateGroup?.classList.toggle('is-visible', showDate);
            if (covidPositiveDateInput) {
                covidPositiveDateInput.required = showDate;
                covidPositiveDateInput.disabled = !showDate;
                if (!showDate) {
                    covidPositiveDateInput.value = '';
                }
            }
        };

        covidStatusInputs.forEach(function (input) {
            input.addEventListener('change', syncCovidPositiveDate);
        });

        // Auto-format Blood Pressure with slash
        if (bpInput) {
            bpInput.addEventListener('input', function () {
                let value = this.value.replace(/[^\d]/g, '');
                if (value.length >= 3 && !this.value.includes('/')) {
                    value = value.slice(0, value.length - 2) + '/' + value.slice(-2);
                }
                this.value = value.slice(0, 8);
                validateVitalField(this);
            });
        }

        // Real-time vital validation
        function validateVitalField(input) {
            const vital = input.dataset.vital;
            const errorId = vital === 'height' ? 'heightError' :
                           vital === 'weight' ? 'weightError' :
                           vital === 'temp' ? 'tempError' :
                           vital === 'bp' ? 'bpError' :
                           vital === 'pulse_rate' ? 'pulseError' :
                           vital === 'respiratory_rate' ? 'respiratoryError' : null;

            const successId = vital === 'height' ? 'heightSuccess' :
                             vital === 'weight' ? 'weightSuccess' :
                             vital === 'temp' ? 'tempSuccess' :
                             vital === 'bp' ? 'bpSuccess' :
                             vital === 'pulse_rate' ? 'pulseSuccess' :
                             vital === 'respiratory_rate' ? 'respiratorySuccess' : null;

            const errorEl = document.getElementById(errorId);
            const successEl = document.getElementById(successId);
            const value = input.value.trim();

            if (!value) {
                input.classList.remove('is-valid', 'is-invalid');
                if (errorEl) errorEl.classList.remove('show');
                if (successEl) successEl.classList.remove('show');
                return;
            }

            let isValid = false;
            let errorMsg = '';

            if (vital === 'bp') {
                isValid = /^\d{2,3}\/\d{2,3}$/.test(value);
                errorMsg = 'Format: 120/80';
            } else if (vital === 'height') {
                const num = window.ClinicHeight.parse(value);
                isValid = num !== null && num >= 1 && num <= 10;
                errorMsg = "Use feet and inches, e.g. 5'5. Inches must be 0-11.";
            } else if (vital === 'weight') {
                const num = parseFloat(value);
                isValid = num >= 1 && num <= 1100;
                errorMsg = 'Weight must be 1-1100 lbs';
            } else if (vital === 'temp') {
                const num = parseFloat(value);
                isValid = num >= 30 && num <= 45;
                errorMsg = 'Temperature must be 30-45°C';
            } else if (vital === 'pulse_rate') {
                const num = parseInt(value);
                isValid = num >= 1 && num <= 300;
                errorMsg = 'Pulse rate must be 1-300 bpm';
            } else if (vital === 'respiratory_rate') {
                const num = parseInt(value);
                isValid = num >= 1 && num <= 120;
                errorMsg = 'Respiratory rate must be 1-120 cpm';
            }

            if (isValid) {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
                if (errorEl) errorEl.classList.remove('show');
                if (successEl) successEl.classList.add('show');
            } else {
                input.classList.remove('is-valid');
                input.classList.add('is-invalid');
                if (errorEl) {
                    errorEl.textContent = errorMsg;
                    errorEl.classList.add('show');
                }
                if (successEl) successEl.classList.remove('show');
            }
        }

        // Add validation listeners to all vital fields
        document.querySelectorAll('[data-vital]').forEach(function (field) {
            field.addEventListener('input', function () {
                validateVitalField(this);
            });
            field.addEventListener('change', function () {
                validateVitalField(this);
            });
        });

        const formatQty = function (value) {
            const numeric = Number(value || 0);
            if (Number.isNaN(numeric)) {
                return '0';
            }
            return Number.isInteger(numeric) ? String(numeric) : numeric.toFixed(2).replace(/\.?0+$/, '');
        };

        const utilityLabels = {
            medical_conditions: 'Medical Conditions',
            inventory: 'Live Inventory Stock',
            recent_records: 'Recent Records'
        };

        const setInventorySearchOpen = function (isOpen) {
            if (!inventorySearchShell || !inventorySearchToggle) return;
            inventorySearchShell.classList.toggle('is-open', isOpen);
            inventorySearchToggle.classList.toggle('is-open', isOpen);
            inventorySearchToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            const category = activeStockCategory === 'supply' ? 'supply' : 'medicine';
            inventorySearchToggle.setAttribute('aria-label', isOpen ? 'Close ' + category + ' search' : 'Open ' + category + ' search');
        };

        const filterInventoryCards = function () {
            const searchTerm = (inventorySearchInput?.value || '').trim().toLowerCase();
            const activeList = stockLists.find(function (list) { return list.dataset.stockList === activeStockCategory; });
            const cards = Array.from(activeList?.querySelectorAll('[data-stock-card]') || []);
            let visibleCount = 0;

            cards.forEach(function (card) {
                const matches = searchTerm === '' || card.textContent.toLowerCase().includes(searchTerm);
                card.style.display = matches ? '' : 'none';
                if (matches) visibleCount += 1;
            });

            inventorySearchEmpty?.classList.toggle('is-visible', cards.length > 0 && visibleCount === 0);
        };

        const setInventoryStockCategory = function (category) {
            activeStockCategory = category === 'supply' ? 'supply' : 'medicine';
            stockTabs.forEach(function (tab) {
                const selected = tab.dataset.stockTab === activeStockCategory;
                tab.classList.toggle('is-active', selected);
                tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            });
            stockLists.forEach(function (list) {
                list.hidden = list.dataset.stockList !== activeStockCategory;
            });
            if (inventorySearchInput) {
                inventorySearchInput.value = '';
                inventorySearchInput.placeholder = activeStockCategory === 'supply' ? 'Search supplies...' : 'Search medicines...';
                inventorySearchInput.setAttribute('aria-label', activeStockCategory === 'supply' ? 'Search supply inventory' : 'Search medicine inventory');
            }
            if (inventorySearchEmpty) {
                inventorySearchEmpty.textContent = activeStockCategory === 'supply'
                    ? 'No supply matches your search.'
                    : 'No medicine matches your search.';
            }
            setInventorySearchOpen(inventorySearchShell?.classList.contains('is-open') || false);
            filterInventoryCards();
        };

        const closeUtility = function () {
            utilityPanel.classList.remove('open');
            utilityPanel.classList.remove('is-expanded');
            utilityRail.classList.remove('panel-open');
            utilityRail.classList.remove('panel-expanded');
            utilityPanel.setAttribute('aria-hidden', 'true');
            expandUtilityPanel?.classList.remove('is-visible');
            expandUtilityPanel?.setAttribute('aria-expanded', 'false');
            if (expandUtilityPanel) expandUtilityPanel.textContent = '<';
            utilityButtons.forEach(function (button) {
                button.classList.remove('active');
                button.setAttribute('aria-expanded', 'false');
            });
            activeUtility = '';
        };

        const openUtility = function (target) {
            if (activeUtility === target && utilityPanel.classList.contains('open')) {
                closeUtility();
                return;
            }

            activeUtility = target;
            utilityTitle.textContent = utilityLabels[target] || 'Consultation Tools';
            const selectedUtilityButton = utilityButtons.find(function (button) {
                return button.dataset.utilityTarget === target;
            });
            const selectedUtilityIcon = selectedUtilityButton?.querySelector('svg');
            if (utilityPanelIcon && selectedUtilityIcon) {
                utilityPanelIcon.innerHTML = selectedUtilityIcon.innerHTML;
            }
            const isExpandablePanel = target === 'recent_records';
            expandUtilityPanel?.classList.toggle('is-visible', isExpandablePanel);
            if (!isExpandablePanel) {
                utilityPanel.classList.remove('is-expanded');
                utilityRail.classList.remove('panel-expanded');
                expandUtilityPanel?.setAttribute('aria-expanded', 'false');
                if (expandUtilityPanel) expandUtilityPanel.textContent = '<';
            }
            utilityPanes.forEach(function (pane) {
                pane.classList.toggle('active', pane.dataset.utilityPane === target);
            });
            utilityButtons.forEach(function (button) {
                const isActive = button.dataset.utilityTarget === target;
                button.classList.toggle('active', isActive);
                button.setAttribute('aria-expanded', isActive ? 'true' : 'false');
            });
            utilityPanel.classList.add('open');
            utilityRail.classList.add('panel-open');
            utilityPanel.setAttribute('aria-hidden', 'false');
        };

        const toggleUtilityExpansion = function () {
            if (activeUtility !== 'recent_records') return;
            const isExpanded = utilityPanel.classList.toggle('is-expanded');
            utilityRail.classList.toggle('panel-expanded', isExpanded);
            expandUtilityPanel?.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');

            const panelName = 'recent records';
            expandUtilityPanel?.setAttribute(
                'aria-label',
                isExpanded ? `Collapse ${panelName} panel` : `Expand ${panelName} panel`
            );
            expandUtilityPanel?.setAttribute(
                'title',
                isExpanded ? `Collapse ${panelName}` : `Expand ${panelName}`
            );
            if (expandUtilityPanel) {
                expandUtilityPanel.textContent = isExpanded ? '>' : '<';
            }
        };

        const syncQuickActionsState = function () {
            const quickActionsOpen = Boolean(headerQuickActions && headerQuickActions.classList.contains('is-open'));
            utilityRail.classList.toggle('quick-actions-active', quickActionsOpen);
            if (quickActionsOpen && utilityPanel.classList.contains('open')) {
                closeUtility();
                utilityRail.classList.add('quick-actions-active');
            }
        };

        const updateMedicineEntry = function (entry) {
            const select = entry.querySelector('[data-medicine-select]');
            const quantityGroup = entry.querySelector('[data-medicine-quantity-group]');
            const quantityInput = entry.querySelector('[data-medicine-quantity]');
            const quantityLabel = entry.querySelector('[data-quantity-label]');
            const selected = select?.options[select.selectedIndex];

            if (!select || !quantityInput || !quantityGroup || !quantityLabel) return;

            quantityInput.setCustomValidity('');
            if (!selected || !selected.value) {
                quantityGroup.classList.remove('is-visible');
                quantityLabel.textContent = 'Quantity to Issue';
                quantityInput.placeholder = 'Enter amount';
                quantityInput.value = '';
                quantityInput.removeAttribute('max');
                return;
            }

            const dispensingUnit = selected.dataset.dispensingUnit || selected.dataset.stockUnit || 'unit';
            const availableValue = Number(selected.dataset.availableDispensing || 0);

            quantityGroup.classList.add('is-visible');
            quantityLabel.textContent = 'Quantity to Issue (' + dispensingUnit + ')';
            quantityInput.placeholder = 'Enter ' + dispensingUnit + ' quantity';
            quantityInput.max = String(availableValue);
        };

        const updateMedicineSelections = function () {
            const selectedIds = medicineEntries
                .map(function (entry) { return entry.querySelector('[data-medicine-select]')?.value || ''; })
                .filter(Boolean);
            const visibleCount = medicineEntries.filter(function (entry) {
                return entry.classList.contains('is-visible');
            }).length;

            const medicineEntriesWrap = document.getElementById('medicineEntries');
            medicineEntriesWrap?.classList.toggle('is-multi', visibleCount > 1);
            medicineEntriesWrap?.classList.toggle('is-odd', visibleCount > 1 && visibleCount % 2 === 1);

            document.querySelectorAll('[data-inventory-item]').forEach(function (item) {
                item.classList.toggle('selected', selectedIds.includes(item.dataset.inventoryItem));
            });

            if (medicineSelectionCount) {
                medicineSelectionCount.textContent = selectedIds.length + ' of 5 selected';
            }
            if (addMedicineButton) {
                addMedicineButton.disabled = medicineEntries.every(function (entry) {
                    return entry.classList.contains('is-visible');
                });
            }
        };

        const showNextMedicineEntry = function () {
            const nextEntry = medicineEntries.find(function (entry) {
                return !entry.classList.contains('is-visible');
            });

            if (!nextEntry) return null;
            nextEntry.classList.add('is-visible');
            updateMedicineEntry(nextEntry);
            updateMedicineSelections();
            nextEntry.querySelector('[data-medicine-select]')?.focus();
            return nextEntry;
        };

        medicineEntries.forEach(function (entry) {
            const select = entry.querySelector('[data-medicine-select]');
            const quantityInput = entry.querySelector('[data-medicine-quantity]');
            const removeButton = entry.querySelector('[data-remove-medicine]');

            select?.addEventListener('change', function () {
                updateMedicineEntry(entry);
                updateMedicineSelections();
            });
            quantityInput?.addEventListener('input', function () {
                const selected = select?.options[select.selectedIndex];
                const available = selected && selected.value ? Number(selected.dataset.availableDispensing || 0) : 0;
                const requested = Number(quantityInput.value || 0);
                quantityInput.setCustomValidity(requested > available ? 'Quantity cannot exceed the available medicine stock.' : '');
            });
            removeButton?.addEventListener('click', function () {
                if (select) {
                    select.value = '';
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                }
                if (quantityInput) quantityInput.value = '';

                if (entry.dataset.index !== '0') {
                    entry.classList.remove('is-visible');
                }
                updateMedicineEntry(entry);
                updateMedicineSelections();
            });
        });

        addMedicineButton?.addEventListener('click', showNextMedicineEntry);

        const updateSupplyEntry = function (entry) {
            const select = entry.querySelector('[data-supply-select]');
            const quantity = entry.querySelector('[data-supply-quantity]');
            const label = entry.querySelector('[data-supply-quantity-label]');
            const quantityGroup = entry.querySelector('[data-supply-quantity-group]');
            const option = select?.options[select.selectedIndex];
            if (!select || !quantity || !label || !quantityGroup) return;

            const unit = option?.value ? (option.dataset.unit || 'pcs') : '';
            quantityGroup.classList.toggle('is-visible', Boolean(option?.value));
            label.textContent = unit ? 'Quantity (' + unit + ')' : 'Quantity';
            quantity.placeholder = unit ? 'Enter ' + unit + ' quantity' : 'Enter amount';
            if (option?.value) {
                quantity.max = option.dataset.available || '';
            } else {
                quantity.value = '';
                quantity.removeAttribute('max');
            }
            const available = Number(option?.dataset.available || 0);
            const requested = Number(quantity.value || 0);
            quantity.setCustomValidity(option?.value && requested > available
                ? 'Quantity cannot exceed the available supply stock.' : '');
        };

        const syncSupplyPanel = function () {
            if (!supplyCard || !supplyBody || !suppliesActiveInput) return;
            const hasSelection = supplyEntries.some(function (entry) {
                return Boolean(entry.querySelector('[data-supply-select]')?.value);
            });
            if (hasSelection) suppliesActiveInput.value = '1';
            const active = suppliesActiveInput.value === '1';
            const isDocumentService = String(consultationServiceSelect?.value || '').trim().toLowerCase() === 'clinic document services';
            supplyCard.classList.toggle('is-open', active);
            supplyBody.hidden = !active;
            supplyToggleButton?.setAttribute('aria-expanded', active ? 'true' : 'false');
            const toggleLabel = supplyToggleButton?.querySelector('span:last-child');
            if (toggleLabel) toggleLabel.textContent = active ? 'Remove Supplies' : 'Add Supplies';
            const addIcon = supplyToggleButton?.querySelector('[data-supply-add-icon]');
            const removeIcon = supplyToggleButton?.querySelector('[data-supply-remove-icon]');
            if (addIcon) addIcon.hidden = active;
            if (removeIcon) removeIcon.hidden = !active;

            supplyEntries.forEach(function (entry) {
                const enabled = active && entry.classList.contains('is-visible') && !isDocumentService;
                const select = entry.querySelector('[data-supply-select]');
                const quantity = entry.querySelector('[data-supply-quantity]');
                if (select) {
                    select.disabled = !enabled;
                    select.required = enabled;
                    const display = select.closest('.clinic-select-shell')?.querySelector('.clinic-select-display');
                    if (display) display.disabled = !enabled;
                }
                updateSupplyEntry(entry);
                if (quantity) {
                    const quantityEnabled = enabled && Boolean(select?.value);
                    quantity.disabled = !quantityEnabled;
                    quantity.required = quantityEnabled;
                }
            });

            const selectedCount = supplyEntries.filter(function (entry) {
                return entry.classList.contains('is-visible') && Boolean(entry.querySelector('[data-supply-select]')?.value);
            }).length;
            const visibleCount = supplyEntries.filter(function (entry) { return entry.classList.contains('is-visible'); }).length;
            const supplyEntriesWrap = document.getElementById('supplyEntries');
            supplyEntriesWrap?.classList.toggle('is-multi', visibleCount > 1);
            supplyEntriesWrap?.classList.toggle('is-odd', visibleCount > 1 && visibleCount % 2 === 1);
            if (supplySelectionCount) supplySelectionCount.textContent = selectedCount + ' of 10 selected';
            if (addSupplyButton) addSupplyButton.disabled = visibleCount >= 10;
        };

        supplyToggleButton?.addEventListener('click', function () {
            if (suppliesActiveInput.value === '1') {
                suppliesActiveInput.value = '0';
                supplyEntries.forEach(function (entry) {
                    entry.classList.remove('is-visible');
                    const select = entry.querySelector('[data-supply-select]');
                    const quantity = entry.querySelector('[data-supply-quantity]');
                    if (select) { select.value = ''; select.dispatchEvent(new Event('change', { bubbles: true })); }
                    if (quantity) { quantity.value = ''; quantity.setCustomValidity(''); }
                });
            } else {
                suppliesActiveInput.value = '1';
                supplyEntries[0]?.classList.add('is-visible');
            }
            syncSupplyPanel();
            supplyEntries[0]?.querySelector('[data-supply-select]')?.focus();
        });

        addSupplyButton?.addEventListener('click', function () {
            const next = supplyEntries.find(function (entry) { return !entry.classList.contains('is-visible'); });
            if (!next) return;
            next.classList.add('is-visible');
            syncSupplyPanel();
            next.querySelector('[data-supply-select]')?.focus();
        });

        supplyEntries.forEach(function (entry) {
            entry.querySelector('[data-supply-select]')?.addEventListener('change', function () {
                updateSupplyEntry(entry);
                syncSupplyPanel();
            });
            entry.querySelector('[data-supply-quantity]')?.addEventListener('input', function () { updateSupplyEntry(entry); });
            entry.querySelector('[data-remove-supply]')?.addEventListener('click', function () {
                entry.classList.remove('is-visible');
                const select = entry.querySelector('[data-supply-select]');
                const quantity = entry.querySelector('[data-supply-quantity]');
                if (select) { select.value = ''; select.dispatchEvent(new Event('change', { bubbles: true })); }
                if (quantity) { quantity.value = ''; quantity.setCustomValidity(''); }
                if (!supplyEntries.some(function (row) { return row.classList.contains('is-visible'); })) {
                    suppliesActiveInput.value = '0';
                }
                syncSupplyPanel();
            });
        });

        const closeClinicSelects = function (exceptShell) {
            document.querySelectorAll('.clinic-select-shell.is-open').forEach(function (shell) {
                if (shell === exceptShell) return;
                shell.classList.remove('is-open');
                const display = shell.querySelector('.clinic-select-display');
                if (display) {
                    display.classList.remove('is-open');
                    display.setAttribute('aria-expanded', 'false');
                }
            });
        };

        document.querySelectorAll('select[data-clinic-select]').forEach(function (select) {
            const shell = document.createElement('div');
            shell.className = 'clinic-select-shell';
            select.parentNode.insertBefore(shell, select);
            shell.appendChild(select);
            select.classList.add('clinic-select-native');

            const display = document.createElement('button');
            display.type = 'button';
            display.className = 'clinic-select-display';
            display.setAttribute('aria-haspopup', 'listbox');
            display.setAttribute('aria-expanded', 'false');
            display.disabled = select.disabled;

            const menu = document.createElement('div');
            menu.className = 'clinic-select-menu';
            menu.setAttribute('role', 'listbox');
            const isMarParentSelect = ['consultationMarParentSelect', 'consultationConditionCategorySelect'].includes(select.id);
            if (isMarParentSelect) {
                const prefix = select.id === 'consultationMarParentSelect' ? 'consultationMarParent' : 'consultationConditionCategory';
                select.tabIndex = -1;
                display.id = prefix + 'Trigger';
                display.setAttribute('aria-labelledby', prefix + 'Label ' + display.id);
                menu.id = prefix + 'Menu';
                display.setAttribute('aria-controls', menu.id);
                menu.setAttribute('aria-labelledby', prefix + 'Label');
                document.getElementById(prefix + 'Label')?.setAttribute('for', display.id);
                select.addEventListener('invalid', function (event) {
                    event.preventDefault(); display.setAttribute('aria-invalid', 'true'); display.focus();
                });
            }

            // Add search input for searchable dropdowns
            let searchInput = null;
            const isConditionSelect = select.id === 'consultCondition';
            const isMedicineSelect = select.matches('[data-medicine-select]');
            const isSupplySelect = select.matches('[data-supply-select]');
            const isSearchable = isConditionSelect || isMedicineSelect || isSupplySelect;

            if (isSearchable) {
                searchInput = document.createElement('input');
                searchInput.type = 'text';
                searchInput.className = 'clinic-select-search';
                searchInput.placeholder = isConditionSelect ? 'Search condition...' : (isSupplySelect ? 'Search supply...' : 'Search medicine...');
                searchInput.style.width = '100%';
                searchInput.style.padding = '8px 12px';
                searchInput.style.marginBottom = '8px';
                searchInput.style.border = '1px solid #d1d5db';
                searchInput.style.borderRadius = '4px';
                searchInput.style.fontSize = '14px';
            }

            const syncDisplay = function () {
                const selected = select.options[select.selectedIndex];
                display.textContent = selected ? selected.textContent.trim() : 'Select an option';
                if (isMarParentSelect && select.value) display.removeAttribute('aria-invalid');
                menu.querySelectorAll('.clinic-select-option').forEach(function (optionButton) {
                    optionButton.classList.toggle('is-selected', optionButton.dataset.value === select.value);
                    if (isMarParentSelect) optionButton.setAttribute('aria-selected', String(optionButton.dataset.value === select.value));
                });
                syncPopulatedFieldState(select);
            };

            Array.from(select.options).forEach(function (option) {
                const optionButton = document.createElement('button');
                optionButton.type = 'button';
                optionButton.className = 'clinic-select-option';
                optionButton.dataset.value = option.value;
                optionButton.textContent = option.textContent.trim();
                optionButton.disabled = option.disabled;
                if (isMarParentSelect) { optionButton.setAttribute('role', 'option'); optionButton.tabIndex = -1; }
                optionButton.addEventListener('click', function () {
                    select.value = option.value;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    syncDisplay();
                    closeClinicSelects();
                });
                menu.appendChild(optionButton);
            });

            display.addEventListener('click', function () {
                if (display.disabled) return;
                const opening = !shell.classList.contains('is-open');
                closeClinicSelects(shell);
                shell.classList.toggle('is-open', opening);
                display.classList.toggle('is-open', opening);
                display.setAttribute('aria-expanded', opening ? 'true' : 'false');
            });

            select.addEventListener('change', syncDisplay);
            if (isMarParentSelect) {
                shell.addEventListener('keydown', function (event) {
                    const choices = Array.from(menu.querySelectorAll('.clinic-select-option:not(:disabled)'));
                    if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key) && choices.length) {
                        event.preventDefault();
                        closeClinicSelects(shell);
                        shell.classList.add('is-open');
                        display.classList.add('is-open');
                        display.setAttribute('aria-expanded', 'true');
                        const index = choices.indexOf(document.activeElement);
                        const next = event.key === 'Home' ? 0 : event.key === 'End' ? choices.length - 1
                            : (index + (event.key === 'ArrowUp' ? -1 : 1) + choices.length) % choices.length;
                        choices[next].focus();
                    } else if (event.key === 'Escape' && shell.classList.contains('is-open')) {
                        event.preventDefault(); event.stopPropagation();
                        closeClinicSelects(); display.focus();
                    } else if (event.key === 'Tab') closeClinicSelects();
                });
            }

            // Add search input to menu for condition select
            if (searchInput) {
                menu.insertBefore(searchInput, menu.firstChild);

                searchInput.addEventListener('input', function () {
                    const searchTerm = searchInput.value.toLowerCase();
                    const options = menu.querySelectorAll('.clinic-select-option');
                    options.forEach(function (option) {
                        const optionText = option.textContent.toLowerCase();
                        const matches = optionText.includes(searchTerm) || searchTerm === '';
                        option.style.display = matches ? '' : 'none';
                    });
                });

                searchInput.addEventListener('click', function (event) {
                    event.stopPropagation();
                });

                searchInput.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') {
                        closeClinicSelects();
                    }
                });
            }

            shell.append(display, menu);
            syncDisplay();
        });

        certificateSelect?.addEventListener('change', function () {
            syncAddSubcategoryButton();
            syncCertificateDetailsField();
        });
        syncAddSubcategoryButton();
        syncCertificateDetailsField();

        addSubcategoryButton?.addEventListener('click', function () {
            closeClinicSelects();
            openConsultationMarModal();
        });

        marSubcategoryParentSelect?.addEventListener('change', function () {
            const selectedParent = marSubcategoryParentSelect.options[marSubcategoryParentSelect.selectedIndex];
            if (marSubcategoryParentName) {
                marSubcategoryParentName.textContent = selectedParent?.dataset.clearanceTypeName || 'Select a clearance';
            }
        });

        marSubcategoryModal?.addEventListener('click', function (event) {
            if (event.target === marSubcategoryModal) {
                closeConsultationMarModal();
            }
        });

        marSubcategoryModal?.querySelectorAll('[data-close-consultation-mar]').forEach(function (button) {
            button.addEventListener('click', closeConsultationMarModal);
        });

        marSubcategoryForm?.addEventListener('submit', async function (event) {
            event.preventDefault();

            const selected = selectedConsultationClearanceOption();
            const name = marSubcategoryNameInput?.value.trim() || '';
            const parentId = marSubcategoryParentSelect?.value || selected?.dataset.clearanceTypeId || '';
            if (!parentId) {
                setConsultationMarError('Select a clearance type before adding a subcategory.');
                marSubcategoryParentSelect?.focus();
                return;
            }
            if (!name) {
                setConsultationMarError('Enter a subcategory name.');
                marSubcategoryNameInput?.focus();
                return;
            }

            const endpoint = marSubcategoryStoreUrlTemplate.replace('__ID__', encodeURIComponent(parentId));
            const csrfToken = document.querySelector('input[name="_token"]')?.value
                || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                || '';

            setConsultationMarError('');
            if (marSubcategorySave) {
                marSubcategorySave.disabled = true;
                marSubcategorySave.textContent = 'Saving...';
            }

            try {
                const response = await fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ name }),
                });
                const payload = await response.json().catch(function () { return {}; });

                if (!response.ok) {
                    const validationMessage = Object.values(payload.errors || {})
                        .flat()
                        .find(function (message) { return typeof message === 'string' && message.trim() !== ''; });
                    throw new Error(validationMessage || payload.message || 'The subcategory could not be added.');
                }

                if (!payload.subcategory) {
                    throw new Error('The subcategory was saved, but the new option could not be loaded.');
                }

                appendConsultationSubcategoryOption(payload.subcategory);
                closeConsultationMarModal();
            } catch (error) {
                setConsultationMarError(error.message || 'The subcategory could not be added.');
            } finally {
                if (marSubcategorySave) {
                    marSubcategorySave.disabled = false;
                    marSubcategorySave.textContent = 'Save Subcategory';
                }
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && marSubcategoryModal?.classList.contains('is-open')) {
                closeConsultationMarModal();
            }
        });

        inventoryCards.forEach(function (card) {
            card.addEventListener('click', function (event) {
                if (event.target.closest('[data-issue-medicine], [data-issue-supply]')) return;
                const shouldSelect = !card.classList.contains('selected');
                inventoryCards.forEach(function (item) {
                    item.classList.remove('selected');
                });
                card.classList.toggle('selected', shouldSelect);
            });
        });

        issueButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                const itemId = button.dataset.issueMedicine || '';
                let targetEntry = medicineEntries.find(function (entry) {
                    const select = entry.querySelector('[data-medicine-select]');
                    return entry.classList.contains('is-visible') && select && !select.value;
                });

                if (!targetEntry) targetEntry = showNextMedicineEntry();
                const medicineSelect = targetEntry?.querySelector('[data-medicine-select]');
                const option = medicineSelect
                    ? Array.from(medicineSelect.options).find(function (medicineOption) {
                        return medicineOption.value === itemId;
                    })
                    : null;
                if (!medicineSelect || !option) return;

                medicineSelect.value = itemId;
                medicineSelect.dispatchEvent(new Event('change', { bubbles: true }));
                closeUtility();
                targetEntry.closest('.consult-card')?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });
                window.setTimeout(function () {
                    targetEntry.querySelector('[data-medicine-quantity]')?.focus();
                }, 350);
            });
        });

        supplyIssueButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                const itemId = button.dataset.issueSupply || '';
                let targetEntry = supplyEntries.find(function (entry) {
                    return entry.classList.contains('is-visible')
                        && entry.querySelector('[data-supply-select]')?.value === itemId;
                });

                if (!targetEntry) {
                    targetEntry = supplyEntries.find(function (entry) {
                        return entry.classList.contains('is-visible')
                            && !entry.querySelector('[data-supply-select]')?.value;
                    });
                }
                if (!targetEntry) {
                    targetEntry = supplyEntries.find(function (entry) {
                        return !entry.classList.contains('is-visible');
                    });
                    targetEntry?.classList.add('is-visible');
                }
                if (!targetEntry) {
                    window.alert('You can add up to 10 supplies per consultation.');
                    return;
                }

                const supplySelect = targetEntry.querySelector('[data-supply-select]');
                if (!Array.from(supplySelect?.options || []).some(function (option) { return option.value === itemId; })) return;
                suppliesActiveInput.value = '1';
                supplySelect.value = itemId;
                supplySelect.dispatchEvent(new Event('change', { bubbles: true }));
                syncSupplyPanel();
                closeUtility();
                targetEntry.closest('.consult-card')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                window.setTimeout(function () {
                    targetEntry.querySelector('[data-supply-quantity]')?.focus();
                }, 350);
            });
        });

        inventorySearchToggle?.addEventListener('click', function () {
            const isOpening = !inventorySearchShell.classList.contains('is-open');
            setInventorySearchOpen(isOpening);

            if (isOpening) {
                window.setTimeout(function () {
                    inventorySearchInput?.focus();
                }, 120);
            } else if (inventorySearchInput && inventorySearchInput.value.trim() === '') {
                inventorySearchInput.blur();
            }
        });
        inventorySearchInput?.addEventListener('input', filterInventoryCards);
        inventorySearchInput?.addEventListener('focus', function () {
            setInventorySearchOpen(true);
        });
        stockTabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                setInventoryStockCategory(tab.dataset.stockTab);
            });
        });
        setInventoryStockCategory('medicine');

        utilityButtons.forEach(function (button) {
            button.setAttribute('aria-expanded', 'false');
            button.addEventListener('click', function () {
                openUtility(button.dataset.utilityTarget);
            });
        });
        closeUtilityPanel.addEventListener('click', closeUtility);
        expandUtilityPanel?.addEventListener('click', toggleUtilityExpansion);
        if (headerQuickActions) {
            new MutationObserver(syncQuickActionsState).observe(headerQuickActions, {
                attributes: true,
                attributeFilter: ['class']
            });
            syncQuickActionsState();
        }
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && utilityPanel.classList.contains('open')) {
                closeUtility();
            }
            if (event.key === 'Escape') {
                closeClinicSelects();
            }
        });
        document.addEventListener('click', function (event) {
            if (!event.target.closest('.clinic-select-shell')) {
                closeClinicSelects();
            }
        });
        consultationForm?.addEventListener('submit', function (event) {
            if (!consultationForm.checkValidity()) {
                event.preventDefault();
                consultationForm.reportValidity();
                return;
            }

            if (!finalizeButton || isSubmittingConsultation) {
                event.preventDefault();
                return;
            }

            isSubmittingConsultation = true;
            finalizeButton.classList.add('is-finalizing');
            finalizeButton.setAttribute('aria-disabled', 'true');
            const label = finalizeButton.querySelector('span');
            if (label) label.textContent = 'Saving Consultation...';
        });

        const syncAllPopulatedFields = function () {
            const form = document.getElementById('consultationForm');
            if (!form) return;
            form.querySelectorAll('input, select, textarea').forEach(syncPopulatedFieldState);
        };

        const consultFormEl = document.getElementById('consultationForm');
        if (consultFormEl) {
            consultFormEl.addEventListener('input', function (e) {
                syncPopulatedFieldState(e.target);
                scheduleLocalConsultationDraftSave();
            });
            consultFormEl.addEventListener('change', function (e) {
                syncPopulatedFieldState(e.target);
                scheduleLocalConsultationDraftSave();
            });
        }

        saveConsultationDraftButton?.addEventListener('click', saveConsultationDraft);
        @if(session('consultation_evaluation_prompt'))
            try {
                sessionStorage.removeItem(consultationDraftStorageKey);
            } catch (error) {
                console.warn('Unable to clear the finalized consultation draft.', error);
            }
        @else
        window.addEventListener('beforeunload', persistSessionConsultationDraft);
        @endif

        medicineEntries.forEach(updateMedicineEntry);
        updateMedicineSelections();
        syncSupplyPanel();
        syncDocumentServiceFields();
        syncLaboratoryImagingRequest();
        syncReferralDetails();
        syncCovidPositiveDate();
        syncAllPopulatedFields();
        restoreSessionConsultationDraft();
        const saveError = document.querySelector('.consultation-form-alert');
        if (saveError) {
            saveError.scrollIntoView({ block: 'center' });
            saveError.focus({ preventScroll: true });
        }
    })();
</script>
@if($canManageMarConfiguration)
    <script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/consultation-add-condition.js') }}?v={{ filemtime(public_path('js/consultation-add-condition.js')) }}"></script>
@endif
@endsection
