@extends('layouts.admin')

@section('title', 'Personal Information')
@section('disable_voice_inputs', 'true')

@push('styles')
@include('admin.partials.settings-section-style')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .personal-settings-page {
        --personal-maroon: #7f0010;
        --personal-text: #172033;
        --personal-muted: #64748b;
        --personal-line: rgba(148, 163, 184, .22);
        display: grid;
        gap: 12px;
    }

    .personal-settings-page .settings-section-hero {
        align-items: center;
        margin-bottom: 0;
        padding: 14px 16px;
        border-radius: 12px;
        border-color: var(--personal-line);
        box-shadow: 0 8px 22px rgba(15, 23, 42, .05);
    }

    .personal-settings-page .settings-section-hero > div:first-child {
        display: grid;
        grid-template-columns: 54px minmax(0, 1fr);
        column-gap: 14px;
        align-items: center;
        min-width: 0;
    }
    .personal-settings-page .settings-section-title {
        display: contents;
        font-size: 26px;
    }
    .personal-settings-page .personal-title-icon {
        grid-column: 1;
        grid-row: 1 / span 2;
        display: grid;
        place-items: center;
        width: 54px;
        height: 54px;
        border-radius: 14px;
        background: #fff1f2;
        color: #b91c1c;
    }
    .personal-settings-page .personal-title-icon svg {
        width: 28px;
        height: 28px;
        padding: 0;
        border-radius: 0;
        background: transparent;
        color: currentColor;
    }
    .personal-settings-page .settings-section-title > span:not(.personal-title-icon) {
        grid-column: 2;
        grid-row: 1;
        color: var(--personal-text);
        font-size: 26px;
        font-weight: 900;
        line-height: 1.1;
    }
    .personal-settings-page .settings-section-hero p {
        grid-column: 2;
        grid-row: 2;
        margin: 6px 0 0;
        color: var(--personal-muted);
        font-size: 13px;
        font-weight: 700;
        line-height: 1.45;
    }
    .personal-settings-page .settings-back-link {
        min-height: 34px;
        border-radius: 8px;
        padding: 0 12px;
    }
    .personal-settings-page .settings-back-link svg { transform: rotate(180deg); }

    .personal-settings-form { display: grid; gap: 12px; }

    .personal-profile-summary,
    .personal-info-section,
    .personal-note {
        border: 1px solid var(--personal-line);
        border-radius: 12px;
        background: rgba(255, 255, 255, .96);
        box-shadow: 0 8px 22px rgba(15, 23, 42, .045);
    }

    .personal-profile-summary {
        display: flex;
        align-items: center;
        gap: 14px;
        min-height: 88px;
        padding: 14px 16px;
    }
    .personal-avatar {
        width: 60px;
        height: 60px;
        display: grid;
        place-items: center;
        flex: 0 0 auto;
        border-radius: 50%;
        background: var(--personal-maroon);
        color: #fff;
        font-size: 20px;
        font-weight: 900;
    }
    .personal-profile-copy { min-width: 0; flex: 1 1 auto; }
    .personal-profile-copy h2 {
        margin: 0;
        color: var(--personal-text);
        font-size: 17px;
        font-weight: 900;
    }
    .personal-profile-meta,
    .personal-profile-email {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 5px;
        color: var(--personal-muted);
        font-size: 12px;
    }
    .personal-profile-meta .personal-role {
        padding: 3px 8px;
        border-radius: 6px;
        background: #fee2e2;
        color: var(--personal-maroon);
        font-size: 11px;
        font-weight: 800;
    }
    .personal-profile-meta .personal-dot {
        width: 3px;
        height: 3px;
        border-radius: 50%;
        background: #94a3b8;
    }
    .personal-profile-email svg { width: 14px; height: 14px; color: #475569; }

    .personal-edit-button {
        flex: 0 0 auto;
        width: 34px;
        height: 34px;
        min-height: 34px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        border: 1px solid rgba(127, 0, 16, .42);
        border-radius: 7px;
        background: #fff;
        color: var(--personal-maroon);
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        position: relative;
        overflow: hidden;
    }
    .personal-edit-button::before {
        content: "";
        position: absolute;
        inset: 0;
        background: rgba(255, 255, 255, .5);
        transform: translateX(110%);
        z-index: 0;
    }
    .personal-edit-button > * { position: relative; z-index: 1; }
    .personal-edit-button svg { width: 15px; height: 15px; }
    .personal-edit-button:hover,
    .personal-edit-button:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: var(--personal-maroon);
        outline: none;
    }
    .personal-edit-button:hover::before,
    .personal-edit-button:focus-visible::before {
        animation: personalEditSweep .7s ease both;
    }

    @keyframes personalEditSweep {
        from { transform: translateX(110%); }
        to { transform: translateX(-110%); }
    }

    .personal-info-section { overflow: hidden; }
    .emergency-password-section > p { margin: 0 16px 12px; color: var(--personal-muted); font-size: 12px; line-height: 1.5; }
    .emergency-password-section > form:not(.emergency-password-form) { margin: 0 16px 14px; }
    .personal-settings-form.is-editing .personal-info-section { position: relative; overflow: visible; }
    .personal-settings-form.is-editing .personal-info-section.is-dropdown-open { z-index: 5; }
    .personal-section-heading {
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 11px 12px;
        color: var(--personal-maroon);
        font-size: 13px;
        font-weight: 900;
    }
    .personal-section-heading svg {
        width: 24px;
        height: 24px;
        padding: 5px;
        border-radius: 7px;
        background: #fff1f2;
        color: var(--personal-maroon);
    }
    .personal-section-description {
        margin: -2px 12px 10px;
        color: var(--personal-muted);
        font-size: 11px;
        font-weight: 600;
    }
    .personal-fields-grid {
        display: grid;
        border-top: 1px solid var(--personal-line);
        padding: 0 12px;
    }
    .personal-fields-grid.basic { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .personal-fields-grid.contact,
    .personal-fields-grid.emergency { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .personal-fields-grid.basic,
    .personal-fields-grid.contact { position: relative; }
    .personal-fields-grid.basic::before,
    .personal-fields-grid.contact::before {
        content: "";
        position: absolute;
        top: 50%;
        left: 12px;
        right: 12px;
        border-top: 1px solid var(--personal-line);
    }
    .personal-field {
        display: grid;
        align-content: center;
        gap: 4px;
        min-width: 0;
        min-height: 60px;
        padding: 7px 12px;
        position: relative;
        border: 0;
    }
    .personal-field.full { grid-column: 1 / -1; }
    .personal-address-heading {
        grid-column: 1 / -1;
        padding: 12px 12px 0;
        border-top: 1px solid var(--personal-line);
        color: var(--personal-maroon);
        font-size: 12px;
        font-weight: 900;
    }
    .personal-fields-grid.contact::before { display: none; }
    .personal-select-search {
        width: 100%;
        min-height: 34px;
        padding: 6px 9px;
        border: 1px solid var(--personal-line);
        border-radius: 5px;
        background: #fff;
        color: var(--personal-text);
        font: inherit;
        font-size: 13px;
    }
    .personal-address-status { grid-column: 1 / -1; min-height: 18px; padding: 0 12px 8px; color: var(--personal-muted); font-size: 11px; }
    .personal-address-status:empty { display: none; }

    .personal-fields-grid.basic .personal-field:not(:nth-child(4n))::after,
    .personal-fields-grid.contact .personal-field:not(:nth-child(2n))::after,
    .personal-fields-grid.emergency .personal-field:not(:nth-child(2n))::after {
        content: "";
        position: absolute;
        top: 14px;
        right: 0;
        bottom: 14px;
        width: 1px;
        background: var(--personal-line);
    }
    .personal-fields-grid.contact .personal-field::after { display: none; }
    .personal-fields-grid.contact .personal-field:nth-child(1)::after,
    .personal-fields-grid.contact .personal-field:nth-child(4)::after,
    .personal-fields-grid.contact .personal-field:nth-child(6)::after { display: block; }

    .personal-field label {
        color: var(--personal-text);
        font-size: 12px;
        font-weight: 900;
    }
    .personal-field input {
        width: 100%;
        min-height: 28px;
        padding: 0;
        border: 1px solid transparent;
        border-radius: 7px;
        background: transparent;
        color: var(--personal-text);
        font: inherit;
        font-size: 14px;
        font-weight: 600;
    }
    .personal-field select {
        width: 100%;
        min-height: 28px;
        padding: 0;
        border: 1px solid transparent;
        border-radius: 7px;
        appearance: none;
        background: transparent;
        color: var(--personal-text);
        font: inherit;
        font-size: 14px;
        font-weight: 600;
    }
    #personalPositionOtherWrap { margin-top: 7px; }
    .personal-field input:disabled {
        color: var(--personal-text);
        background: transparent;
        border-color: transparent;
        opacity: 1;
    }

    .personal-settings-form:not(.is-editing) .personal-field input,
    .personal-settings-form:not(.is-editing) .personal-field input:disabled {
        min-height: 28px;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0;
        background: transparent !important;
        box-shadow: none !important;
    }
    .personal-settings-form:not(.is-editing) .personal-field select {
        min-height: 28px;
        padding: 0 !important;
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }
    .personal-field input::placeholder { color: #475569; opacity: 1; }
    .personal-field input:focus {
        outline: none;
        border-color: var(--personal-maroon);
        background: #fff;
        padding: 0 8px;
        box-shadow: 0 0 0 3px rgba(127, 0, 16, .08);
    }
    .personal-settings-form.is-editing .personal-field input:not([readonly]) {
        border: 0 !important;
        border-bottom: 1px solid rgba(127, 0, 16, .28) !important;
        border-radius: 0 !important;
        background: transparent !important;
        padding: 0 !important;
        box-shadow: none !important;
    }
    .personal-settings-form.is-editing .personal-field select:not(:disabled) {
        border: 0 !important;
        border-bottom: 1px solid rgba(127, 0, 16, .28) !important;
        border-radius: 0 !important;
        appearance: auto;
        background: transparent !important;
        padding: 0 !important;
        box-shadow: none !important;
    }
    .personal-settings-form.is-editing .personal-field input:not([readonly]):focus {
        border: 0 !important;
        border-bottom: 1px solid var(--personal-maroon) !important;
        border-radius: 0 !important;
        background: transparent !important;
        padding: 0 !important;
        box-shadow: none !important;
    }
    .personal-settings-form.is-editing .personal-field input:disabled {
        border-color: transparent;
        background: transparent;
        padding: 0;
    }
    .personal-settings-form.is-editing .personal-field input[readonly] {
        border: 0;
        background: transparent;
        padding: 0;
        box-shadow: none;
        color: #64748b;
        opacity: .58;
        cursor: default;
    }
    .personal-settings-form.is-editing .personal-field select:disabled {
        border-color: transparent;
        background: transparent;
        padding: 0;
    }
    .personal-select { position: relative; min-width: 0; }
    .personal-select-trigger,
    .personal-select-menu { display: none; }
    .personal-settings-form.is-editing .personal-select.is-enhanced select { display: none; }
    .personal-settings-form.is-editing .personal-select.is-enhanced .personal-select-trigger {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        width: 100%;
        min-height: 36px;
        padding: 6px 10px;
        border: 1px solid rgba(127, 0, 16, .36);
        border-radius: 7px;
        background: #fff;
        color: var(--personal-text);
        font: inherit;
        font-size: 13px;
        font-weight: 700;
        text-align: left;
        cursor: pointer;
    }
    .personal-select-trigger svg { width: 15px; height: 15px; flex: 0 0 auto; transition: transform .18s ease; }
    .personal-select.is-open .personal-select-trigger svg { transform: rotate(180deg); }
    .personal-select-trigger:hover,
    .personal-select-trigger:focus-visible,
    .personal-select.is-open .personal-select-trigger {
        border-color: #facc15 !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .16);
        outline: none;
    }
    .personal-settings-form.is-editing .personal-select.is-enhanced.is-open .personal-select-menu {
        display: grid;
        gap: 4px;
        position: absolute;
        z-index: 20;
        top: calc(100% + 5px);
        left: 0;
        right: 0;
        max-height: 220px;
        overflow-y: auto;
        padding: 6px;
        border: 1px solid var(--personal-line);
        border-radius: 7px;
        background: #fff;
        box-shadow: 0 12px 24px rgba(15, 23, 42, .16);
    }
    .personal-select-option {
        position: relative;
        overflow: hidden;
        width: 100%;
        min-height: 34px;
        padding: 7px 10px;
        border: 1px solid transparent;
        border-radius: 5px;
        background: transparent;
        color: var(--personal-text);
        font: inherit;
        font-size: 13px;
        font-weight: 700;
        text-align: left;
        cursor: pointer;
    }
    .personal-select-option[hidden] { display: none; }
    .personal-select-option::before {
        content: "";
        position: absolute;
        inset: 0;
        background: rgba(255, 255, 255, .45);
        transform: translateX(-110%);
        pointer-events: none;
    }
    .personal-select-option:hover,
    .personal-select-option:focus-visible,
    .personal-select-option[aria-selected="true"]:hover,
    .personal-select-option[aria-selected="true"]:focus-visible {
        border-color: #eab308;
        background: #facc15;
        color: #70131b;
        outline: none;
    }
    .personal-select-option:hover::before,
    .personal-select-option:focus-visible::before { animation: personalSaveSweep .62s ease both; }
    .personal-select-option[aria-selected="true"] { background: #7f0010; color: #fff; }
    .personal-settings-page .settings-save-btn {
        background-color: #7f0010 !important;
        color: #ffffff !important;
    }
    .personal-settings-page .settings-save-btn::before {
        background: rgba(255, 248, 205, .72);
        transform: translateX(-110%);
    }
    .personal-settings-page .settings-save-btn:hover,
    .personal-settings-page .settings-save-btn:focus-visible {
        background-color: #facc15 !important;
        color: #7f0010 !important;
        outline: none;
    }
    .personal-settings-page .settings-save-btn:hover::before,
    .personal-settings-page .settings-save-btn:focus-visible::before {
        animation: personalSaveSweep .62s ease both;
    }

    @keyframes personalSaveSweep {
        from { transform: translateX(-110%); }
        to { transform: translateX(110%); }
    }

    .personal-settings-page .settings-cancel-btn::before { display: none; }
    .personal-settings-page .settings-cancel-btn:hover,
    .personal-settings-page .settings-cancel-btn:focus-visible {
        background-color: #4b5563 !important;
        color: #ffffff !important;
        outline: none;
    }

    .personal-note {
        display: flex;
        align-items: center;
        gap: 8px;
        min-height: 28px;
        padding: 6px 10px;
        color: var(--personal-muted);
        font-size: 10px;
    }
    .personal-note svg { width: 13px; height: 13px; flex: 0 0 auto; }
    .personal-settings-form .settings-action-row { margin-top: 0; }

    html[data-theme="dark"] .personal-settings-page .settings-section-hero,
    html[data-theme="dark"] .personal-settings-page .personal-profile-summary,
    html[data-theme="dark"] .personal-settings-page .personal-info-section,
    html[data-theme="dark"] .personal-settings-page .personal-note {
        background: rgba(15, 23, 42, .94);
        border-color: rgba(148, 163, 184, .2);
        box-shadow: 0 12px 28px rgba(0, 0, 0, .2);
    }
    html[data-theme="dark"] .personal-settings-page .settings-section-title,
    html[data-theme="dark"] .personal-settings-page .personal-profile-copy h2,
    html[data-theme="dark"] .personal-settings-page .personal-field label,
    html[data-theme="dark"] .personal-settings-page .personal-field input,
    html[data-theme="dark"] .personal-settings-page .personal-field select { color: #f8fafc; }
    html[data-theme="dark"] .personal-settings-page .report-identity .personal-field select {
        color-scheme: dark;
    }
    html[data-theme="dark"] .personal-settings-page .report-identity .personal-field select option {
        background-color: #1f2937;
        color: #f8fafc;
    }
    html[data-theme="dark"] .personal-settings-page .report-identity .personal-field select option:checked {
        background-color: #facc15;
        color: #70131b;
    }
    html[data-theme="dark"] .personal-settings-form.is-editing .personal-select.is-enhanced .personal-select-trigger,
    html[data-theme="dark"] .personal-select-menu { background: #1e293b; border-color: #475569; color: #f8fafc; }
    html[data-theme="dark"] .personal-select-option { color: #f8fafc; }
    html[data-theme="dark"] .personal-select-option:hover,
    html[data-theme="dark"] .personal-select-option:focus-visible,
    html[data-theme="dark"] .personal-select-option[aria-selected="true"]:hover,
    html[data-theme="dark"] .personal-select-option[aria-selected="true"]:focus-visible { background: #facc15; border-color: #facc15; color: #70131b; }
    html[data-theme="dark"] .personal-select-option[aria-selected="true"] { background: #7f0010; color: #fff; }
    html[data-theme="dark"] .personal-select-search { background: #111827; border-color: #475569; color: #f8fafc; }
    html[data-theme="dark"] .personal-settings-page .personal-address-heading { color: #facc15; }
    html[data-theme="dark"] .personal-settings-page .settings-section-hero p,
    html[data-theme="dark"] .personal-settings-page .personal-profile-meta,
    html[data-theme="dark"] .personal-settings-page .personal-profile-email,
    html[data-theme="dark"] .personal-settings-page .personal-note,
    html[data-theme="dark"] .personal-settings-page .personal-field input::placeholder { color: #cbd5e1; }
    html[data-theme="dark"] .personal-settings-page .personal-section-heading svg {
        background: rgba(127, 0, 16, .35);
        color: #fecdd3;
    }
    html[data-theme="dark"] .personal-settings-page .settings-section-title > span {
        color: #f8fafc;
    }
    html[data-theme="dark"] .personal-settings-page .personal-section-heading {
        color: #f8fafc;
    }
    html[data-theme="dark"] .personal-settings-page .personal-title-icon {
        background: rgba(127, 0, 16, .35);
        color: #fecdd3;
    }
    html[data-theme="dark"] .personal-settings-page .personal-field,
    html[data-theme="dark"] .personal-settings-page .personal-fields-grid { border-color: rgba(148, 163, 184, .16); }
    html[data-theme="dark"] .emergency-password-section > p { color: #cbd5e1; }
    html[data-theme="dark"] .personal-settings-page .personal-settings-form.is-editing .personal-field input[readonly] {
        color: #94a3b8;
        opacity: .62;
    }
    html[data-theme="dark"] .personal-settings-page .personal-edit-button {
        background: rgba(15, 23, 42, .7);
        color: #fecdd3;
        border-color: rgba(250, 204, 21, .45);
    }

    @media (max-width: 850px) {
        .personal-settings-page .settings-section-hero,
        .personal-profile-summary { align-items: flex-start; flex-wrap: wrap; }
        .personal-fields-grid.basic { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .personal-fields-grid.basic::before { display: none; }
        .personal-fields-grid.basic .personal-field:nth-child(2n + 3)::before {
            content: "";
            position: absolute;
            top: 0;
            left: 10px;
            right: calc(-100% + 10px);
            border-top: 1px solid var(--personal-line);
        }
        .personal-fields-grid.basic .personal-field:nth-child(2n)::after { display: none; }
    }
    @media (max-width: 560px) {
        .personal-settings-page .settings-section-hero,
        .personal-profile-summary { display: grid; }
        .personal-profile-summary { grid-template-columns: auto 1fr; }
        .personal-edit-button { grid-column: 1 / -1; width: 100%; }
        .personal-fields-grid.basic,
        .personal-fields-grid.contact,
        .personal-fields-grid.emergency { grid-template-columns: 1fr; }
        .personal-fields-grid.basic .personal-field::after,
        .personal-fields-grid.contact .personal-field::after,
        .personal-fields-grid.emergency .personal-field::after { display: none; }
        .personal-fields-grid.contact .personal-field:nth-child(1)::after,
        .personal-fields-grid.contact .personal-field:nth-child(4)::after,
        .personal-fields-grid.contact .personal-field:nth-child(6)::after { display: none; }
        .personal-fields-grid.basic .personal-field:nth-child(2n + 3)::before { display: none; }
        .personal-fields-grid.basic .personal-field:nth-child(n + 2)::before {
            content: "";
            position: absolute;
            top: 0;
            left: 10px;
            right: 10px;
            border-top: 1px solid var(--personal-line);
        }
    }
    .emergency-password-section .personal-password-action { display: flex; align-items: center; padding: 14px 16px; }
    .managed-password-modal[hidden] { display: none !important; }
    .managed-password-confirm[hidden], .managed-password-workflow[hidden] { display: none !important; }
    .managed-password-modal.is-confirmation { background: rgba(15,23,42,.38); backdrop-filter: blur(3px); -webkit-backdrop-filter: blur(3px); }
    .managed-password-confirm { transform: translateY(0) scale(1); animation: adminLogoutModalIn .24s cubic-bezier(.22,1,.36,1) both; }
    .managed-password-modal .managed-password-workflow { width: min(100%, 390px); max-width: 390px; }
    .managed-password-choices { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; margin: 0 0 18px; }
    .managed-password-choice { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 9px; width: 100%; min-width: 0; aspect-ratio: 1; padding: 10px 7px; border: 1px solid #d9dee8; border-radius: 9px; background: #fff; color: #172033; font: inherit; text-align: center; cursor: pointer; transition: transform .2s ease, border-color .2s ease, background .2s ease, box-shadow .2s ease; }
    .managed-password-choice svg { width: 20px; height: 20px; flex: none; color: #8b0000; }
    .managed-password-choice strong, .managed-password-choice small { display: block; }
    .managed-password-choice strong { font-size: 12px; }
    .managed-password-choice small { margin-top: 3px; color: #64748b; font-size: 10px; line-height: 1.3; overflow-wrap: anywhere; }
    .managed-password-choice:hover:not(:disabled), .managed-password-choice:focus-visible:not(:disabled) { transform: scale(1.015); border-color: #e0a3ad; background: #fff7f8; box-shadow: 0 10px 20px rgba(139,0,0,.13); outline: none; }
    .managed-password-choice.is-selected { border-color: #8b0000; background: #fff2f4; box-shadow: 0 0 0 2px rgba(139,0,0,.1); }
    .managed-password-choice:disabled { opacity: .55; cursor: not-allowed; }
    .managed-password-confirm .admin-logout-confirm-btn:disabled { background: #8b0000; border-color: #8b0000; color: #fff; opacity: .48; cursor: not-allowed; transform: none; box-shadow: none; }
    .managed-password-confirm .admin-logout-confirm-btn:disabled::before { display: none; }
    .managed-password-confirm .admin-logout-confirm-actions { justify-items: center; }
    .managed-password-confirm .admin-logout-confirm-btn { width: 100%; }
    html[data-theme="dark"] .managed-password-modal.is-confirmation { background: rgba(0,0,0,.56); }
    html[data-theme="dark"] .managed-password-choice { background: #17243a; border-color: #40506b; color: #f8fafc; }
    html[data-theme="dark"] .managed-password-choice small { color: #cbd5e1; }
    html[data-theme="dark"] .managed-password-choice:hover:not(:disabled), html[data-theme="dark"] .managed-password-choice:focus-visible:not(:disabled) { background: #302537; border-color: #e0a3ad; }
    html[data-theme="dark"] .managed-password-choice.is-selected { background: #3b2433; border-color: #facc15; }
    .managed-password-modal [data-managed-stage="password"] { text-align: center; }
    .managed-password-modal [data-managed-stage="code"] { text-align: center; }
    .managed-password-modal [data-managed-stage="code"] .primary-password-back { display: block; margin: 0 auto 11px; }
    .managed-password-modal [data-managed-stage="code"] .primary-password-digits,
    .managed-password-modal [data-managed-stage="code"] .primary-password-resend { justify-content: center; }
    .managed-password-modal [data-managed-stage="code"] .primary-password-verify { min-width: 156px; margin-inline: auto; }
    .managed-password-form { display: grid; gap: 12px; width: 100%; margin: 16px auto 0; }
    .managed-password-form .primary-password-row { grid-template-columns: 1fr; }
    .managed-password-field { display: grid; gap: 5px; }
    .managed-password-form label { color: #172033; font-size: 11px; font-weight: 800; text-align: center; }
    .managed-password-input { position: relative; }
    .managed-password-form input { width: 100%; min-height: 38px; padding: 8px 40px; border: 1px solid #d8dee8; border-radius: 8px; background: #fff; color: #172033; font: inherit; font-size: 12px; text-align: center; }
    .managed-password-form input:focus { border-color: #9e1530; outline: 2px solid rgba(158,21,48,.15); }
    .managed-password-toggle { position: absolute; top: 50%; right: 7px; display: grid; place-items: center; width: 28px; height: 28px; padding: 0; transform: translateY(-50%); border: 0; border-radius: 6px; background: transparent; color: #64748b; cursor: pointer; }
    .managed-password-toggle svg { width: 17px; height: 17px; }
    .managed-password-toggle:hover, .managed-password-toggle:focus-visible { background: #fff2d0; color: #8b0000; outline: none; }
    .managed-password-toggle.is-visible::after { position: absolute; width: 20px; border-top: 1.5px solid currentColor; transform: rotate(-42deg); content: ''; }
    .managed-password-guide { margin: 0; color: #64748b; font-size: 11px; line-height: 1.45; text-align: center; }
    .managed-password-form .primary-password-footer { justify-content: center; }
    .managed-password-form .primary-password-footer .settings-save-btn { width: min(100%, 220px); }
    .managed-password-modal .settings-save-btn { background: #8b0000 !important; color: #fff !important; transform: none !important; transition: background-color .2s ease, color .2s ease, box-shadow .2s ease; }
    .managed-password-modal .settings-save-btn::before { background: linear-gradient(110deg, transparent 5%, rgba(255,247,194,.08) 30%, rgba(255,247,194,.7) 50%, rgba(255,247,194,.08) 70%, transparent 95%); transform: translateX(-110%); transition: none; pointer-events: none; }
    .managed-password-modal .settings-save-btn:hover, .managed-password-modal .settings-save-btn:focus-visible { background: #facc15 !important; color: #8b0000 !important; transform: none !important; }
    .managed-password-modal .settings-save-btn:hover::before, .managed-password-modal .settings-save-btn:focus-visible::before { animation: personalSaveSweep .62s ease both; }
    .managed-password-modal .settings-save-btn > * { color: inherit !important; }
    .managed-password-confirm .admin-logout-confirm-btn:hover:not(:disabled), .managed-password-confirm .admin-logout-confirm-btn:focus-visible:not(:disabled) { background: #facc15; border-color: #facc15; color: #8b0000; transform: none; }
    .managed-password-confirm .admin-logout-confirm-btn > span { color: inherit !important; }
    .managed-password-modal .primary-password-back:hover, .managed-password-modal .primary-password-back:focus-visible { color: #8b0000; background: #facc15; }
    html[data-theme="dark"] .managed-password-form label { color: #f8fafc; }
    html[data-theme="dark"] .managed-password-form input { background: #17243a; border-color: #475569; color: #f8fafc; }
    html[data-theme="dark"] .managed-password-toggle { color: #cbd5e1; }
    html[data-theme="dark"] .managed-password-toggle:hover, html[data-theme="dark"] .managed-password-toggle:focus-visible { background: #4b3340; color: #facc15; }
    html[data-theme="dark"] .managed-password-guide { color: #cbd5e1; }
    .primary-password-modal[hidden], .primary-password-stage[hidden], .primary-password-message[hidden], .primary-password-resend[hidden], .primary-password-resend button[hidden] { display: none !important; }
    .primary-password-modal { position: fixed; inset: 0; z-index: 2147483500; display: flex; align-items: center; justify-content: center; padding: 20px; background: rgba(12, 18, 31, .78); backdrop-filter: blur(5px); }
    .primary-password-dialog { width: min(100%, 650px); max-height: 90vh; display: flex; flex-direction: column; overflow: hidden; border: 1px solid #ad3a4e; border-radius: 17px; background: #fff; box-shadow: 0 24px 70px rgba(0,0,0,.3); }
    .primary-password-modal.managed-password-modal > .primary-password-dialog.managed-password-workflow { width: min(100%, 390px); max-width: 390px; }
    .primary-password-header { display: flex; align-items: center; gap: 12px; padding: 17px 20px; background: linear-gradient(110deg,#791020,#a11830); color: #fff; }
    .primary-password-header-icon { display: grid; place-items: center; flex: none; width: 39px; height: 39px; border: 1px solid rgba(255,255,255,.25); border-radius: 10px; background: rgba(255,255,255,.12); }
    .primary-password-header-icon svg { width: 21px; height: 21px; }
    .primary-password-header > div { flex: 1; min-width: 0; }
    .primary-password-header h2 { margin: 0; color: #fff; font-size: 17px; }
    .primary-password-header p { margin: 4px 0 0; color: #ffe8eb; font-size: 11px; }
    .primary-password-close { display: grid; place-items: center; flex: none; width: 32px; height: 32px; border: 0; border-radius: 50%; background: rgba(255,255,255,.13); color: #fff; font-size: 25px; line-height: 1; cursor: pointer; }
    .primary-password-close:hover, .primary-password-close:focus-visible { background: #facc15; color: #70131b; outline: none; }
    .primary-password-body { overflow-y: auto; padding: 17px 20px 20px; }
    .primary-password-account { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border: 1px solid #e6e1e7; border-radius: 11px; background: #faf7f8; }
    .primary-password-avatar { display: grid; place-items: center; flex: none; width: 36px; height: 36px; border-radius: 50%; background: #f9e3e7; color: #8a1123; }
    .primary-password-avatar svg { width: 21px; height: 21px; }
    .primary-password-account > div { flex: 1; min-width: 0; }
    .primary-password-account strong, .primary-password-account small { display: block; overflow-wrap: anywhere; }
    .primary-password-account strong { color: #172033; font-size: 12px; }
    .primary-password-account small { color: #657187; font-size: 10px; }
    .primary-password-status { padding: 5px 8px; border-radius: 99px; background: #f9e3e7; color: #8a1123; font-size: 9px; font-weight: 800; }
    .primary-password-stage { padding-top: 18px; }
    .primary-password-stage h3 { margin: 0; color: #172033; font-size: 15px; }
    .primary-password-stage > p { margin: 5px 0 15px; color: #657187; font-size: 11px; }
    .primary-password-methods { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 12px; }
    .primary-password-methods button { display: grid; justify-items: start; align-content: start; gap: 7px; min-height: 122px; padding: 14px; border: 1px solid #e1dfe6; border-radius: 12px; background: #fff; text-align: left; cursor: pointer; }
    .primary-password-methods button:hover:not(:disabled), .primary-password-methods button:focus-visible:not(:disabled) { border-color: #9e1530; background: #fff5f6; outline: 2px solid rgba(158,21,48,.12); }
    .primary-password-methods button:disabled { opacity: .56; cursor: not-allowed; }
    .primary-password-methods svg { width: 27px; height: 27px; padding: 5px; border-radius: 8px; background: #fae7ea; color: #8a1123; }
    .primary-password-methods strong { color: #172033; font-size: 12px; }
    .primary-password-methods small { color: #657187; font-size: 10px; line-height: 1.4; overflow-wrap: anywhere; }
    .primary-password-back { margin: 0 0 11px; padding: 0; border: 0; background: none; color: #8a1123; font-size: 11px; font-weight: 800; cursor: pointer; }
    .primary-password-digits { display: flex; gap: 8px; margin: 15px 0 6px; }
    .primary-password-digits input { width: min(46px,calc((100% - 40px)/6)); height: 51px; border: 1px solid #d8dee8; border-radius: 9px; background: #fff; color: #172033; text-align: center; font-size: 22px; font-weight: 800; }
    .primary-password-digits input:focus { border-color: #9e1530; outline: 2px solid rgba(158,21,48,.15); }
    .primary-password-resend { display: flex; align-items: center; gap: 10px; margin: 5px 0 15px !important; }
    .primary-password-resend button { padding: 0; border: 0; background: none; color: #8a1123; font: inherit; font-weight: 800; cursor: pointer; }
    .primary-password-verify { margin-top: 9px; }
    .primary-password-verified { display: inline-flex; align-items: center; gap: 6px; margin-bottom: 10px; padding: 5px 9px; border-radius: 99px; background: #e4f5e8; color: #146b36; font-size: 10px; font-weight: 800; }
    .primary-password-verified svg { width: 14px; height: 14px; }
    .primary-password-form { display: grid; gap: 11px; margin-top: 14px; }
    .primary-password-form label { display: grid; gap: 5px; color: #172033; font-size: 11px; font-weight: 800; }
    .primary-password-form input { width: 100%; min-height: 38px; padding: 8px 10px; border: 1px solid #d8dee8; border-radius: 8px; background: #fff; color: #172033; font: inherit; font-size: 12px; }
    .primary-password-form input:focus { border-color: #9e1530; outline: 2px solid rgba(158,21,48,.15); }
    .primary-password-row { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 10px; }
    .primary-password-footer { display: flex; justify-content: flex-end; margin-top: 4px; padding-top: 13px; border-top: 1px solid #e6e1e7; }
    .primary-password-message { margin: 12px 0 0; padding: 9px 11px; border-radius: 8px; background: #e7f7eb; color: #166534; font-size: 11px; }
    .primary-password-message.is-error { background: #fff0f2; color: #9b1c2a; }
    html[data-theme="dark"] .primary-password-dialog { background: #111c2f; }
    html[data-theme="dark"] .primary-password-account, html[data-theme="dark"] .primary-password-methods button { background: #17243a; border-color: #40506b; }
    html[data-theme="dark"] .primary-password-account strong, html[data-theme="dark"] .primary-password-stage h3, html[data-theme="dark"] .primary-password-methods strong, html[data-theme="dark"] .primary-password-form label { color: #f8fafc; }
    html[data-theme="dark"] .primary-password-account small, html[data-theme="dark"] .primary-password-stage > p, html[data-theme="dark"] .primary-password-methods small { color: #cbd5e1; }
    html[data-theme="dark"] .primary-password-digits input, html[data-theme="dark"] .primary-password-form input { background: #17243a; border-color: #475569; color: #f8fafc; }
    html[data-theme="dark"] .primary-password-footer { border-color: #40506b; }
    html[data-theme="dark"] .primary-password-methods button:hover:not(:disabled) { background: #342333; }
    html[data-theme="dark"] .primary-password-message { background: #153525; color: #b9f4ce; }
    html[data-theme="dark"] .primary-password-message.is-error { background: #4b202b; color: #ffd7df; }
    @media (max-width: 560px) { .primary-password-modal { padding: 10px; } .primary-password-header { padding: 14px; } .primary-password-body { padding: 14px; } .primary-password-methods, .primary-password-row { grid-template-columns: 1fr; } .primary-password-methods button { min-height: 0; } }
    .csp-settings-personal-1.csp-settings-personal-1.csp-settings-personal-1 { margin:0; padding-left:18px; }
</style>
@endpush

@section('content')
@php
    $profileName = trim((string) ($cmsProfile['name'] ?? $admin->name ?? '')) ?: 'Administrator';
    $profileParts = preg_split('/\s+/', $profileName, -1, PREG_SPLIT_NO_EMPTY);
    $profileInitials = strtoupper(substr((string) ($profileParts[0] ?? 'A'), 0, 1) . substr((string) ($profileParts[count($profileParts) - 1] ?? ''), 0, 1));
    $profileEmail = strtolower(trim((string) ($cmsProfile['email'] ?? $admin->email ?? '')));
    $profileRole = strtolower(trim((string) ($cmsProfile['role'] ?? $admin->user_role ?? '')));
    $profileRoleLabel = $profileEmail === strtolower((string) config('app.system_developer_email', 'pupocms2027@gmail.com'))
        ? 'System Developer'
        : match ($profileRole) {
        'superadmin', 'super_admin' => 'Super Administrator',
        'student_assistant', 'assistant' => 'Student Assistant',
        default => 'Clinic Staff',
    };
    $profileOffice = trim((string) ($cmsProfile['office'] ?? '')) ?: 'Clinic Office';
    $reportPositionValue = trim((string) ($reportIdentity?->report_position ?? ''));
    $reportPositionChoice = match (strtolower($reportPositionValue)) {
        'doctor' => 'Doctor',
        'nurse' => 'Nurse',
        default => $reportPositionValue !== '' ? 'Other' : '',
    };
    $reportPositionOther = $reportPositionChoice === 'Other' ? $reportPositionValue : '';
    $civilStatusValue = trim((string) old('civil_status', $cmsProfile['civil_status'] ?? ''));
    $primaryResetGrant = session('emergency_password_reset_otp_verified', []);
    $primaryPasswordVerified = $isPrimaryEmergencyDeveloper && is_array($primaryResetGrant)
        && (int) ($primaryResetGrant['user_id'] ?? 0) === (int) $admin->getKey()
        && strtolower((string) ($primaryResetGrant['email'] ?? '')) === strtolower((string) $admin->email)
        && (int) ($primaryResetGrant['expires_at'] ?? 0) >= now()->timestamp;
    $managedResetGrant = session('managed_emergency_password_verified', []);
    $managedPasswordVerified = $emergencyAccount && $emergencyPasswordRequest?->status === 'approved'
        && is_array($managedResetGrant)
        && (int) ($managedResetGrant['user_id'] ?? 0) === (int) $admin->getKey()
        && (int) ($managedResetGrant['request_id'] ?? 0) === (int) $emergencyPasswordRequest->getKey()
        && (int) ($managedResetGrant['expires_at'] ?? 0) > now()->timestamp;
@endphp

<div class="settings-section-page personal-settings-page">
    @include('admin.partials.report-breadcrumb', ['items' => [
        ['label' => 'Settings', 'url' => route('admin.settings')],
        ['label' => 'Personal Information'],
    ]])
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">
            <ul class="csp-settings-personal-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="settings-section-hero">
        <div>
            <h1 class="settings-section-title"><span class="personal-title-icon"><x-outline-icon name="user-circle" /></span><span>Personal Information</span></h1>
            <p>View and manage your personal details and account credentials used in the clinic management workspace.</p>
        </div>
    </section>

    <form id="personalSettingsForm" action="{{ route('admin.profile.update') }}" method="POST" class="settings-editable-form personal-settings-form">
        @csrf
        @method('PUT')

        <section class="personal-profile-summary">
            <div class="personal-avatar">{{ $profileInitials }}</div>
            <div class="personal-profile-copy">
                <h2>{{ $profileName }}</h2>
                <div class="personal-profile-meta">
                    <span class="personal-role">{{ $profileRoleLabel }}</span>
                    <span class="personal-dot"></span>
                    <span>{{ $profileOffice }}</span>
                </div>
                <div class="personal-profile-email">
                    <x-outline-icon name="envelope" />
                    <span>{{ $cmsProfile['email'] ?? $admin->email ?? '—' }}</span>
                </div>
            </div>
            <button type="button" class="personal-edit-button" data-edit-trigger data-edit-target="personalSettingsForm" aria-label="Edit information" title="Edit information">
                <x-outline-icon name="pencil-square" />
            </button>
        </section>

        <section class="personal-info-section">
            <div class="personal-section-heading"><x-outline-icon name="user-circle" /><span>Basic Information</span></div>
            <div class="personal-fields-grid basic">
                <div class="personal-field">
                    <label for="first_name">First Name</label>
                    <input id="first_name" name="first_name" value="{{ old('first_name', $cmsProfile['first_name'] ?? $admin->first_name ?? '') }}" placeholder="—" required readonly>
                </div>
                <div class="personal-field">
                    <label for="last_name">Last Name</label>
                    <input id="last_name" name="last_name" value="{{ old('last_name', $cmsProfile['last_name'] ?? $admin->last_name ?? '') }}" placeholder="—" required readonly>
                </div>
                <div class="personal-field">
                    <label for="middle_name">Middle Name</label>
                    <input id="middle_name" name="middle_name" value="{{ old('middle_name', $cmsProfile['middle_name'] ?? $admin->middle_name ?? '') }}" placeholder="—" readonly>
                </div>
                <div class="personal-field">
                    <label for="suffix_name">Suffix</label>
                    <input id="suffix_name" name="suffix_name" value="{{ old('suffix_name', $cmsProfile['suffix_name'] ?? $admin->suffix_name ?? '') }}" placeholder="—" readonly>
                </div>
                <div class="personal-field">
                    <label for="birthday">Birthday</label>
                    <input id="birthday" name="birthday" type="date" value="{{ old('birthday', $cmsProfile['birthday'] ?? '') }}" placeholder="—" readonly>
                </div>
                <div class="personal-field">
                    <label for="gender">Gender</label>
                    <input id="gender" name="gender" value="{{ old('gender', $cmsProfile['gender'] ?? '') }}" placeholder="—" readonly>
                </div>
                <div class="personal-field">
                    <label for="civil_status">Civil Status</label>
                    <div class="personal-select" data-personal-select>
                        <select id="civil_status" name="civil_status" disabled data-edit-field>
                            <option value="" @selected($civilStatusValue === '')>Not specified</option>
                            @if($civilStatusValue !== '' && !in_array($civilStatusValue, ['Single', 'Married', 'Widowed', 'Separated'], true))
                                <option value="{{ $civilStatusValue }}" selected>{{ $civilStatusValue }}</option>
                            @endif
                            @foreach(['Single', 'Married', 'Widowed', 'Separated'] as $status)
                                <option value="{{ $status }}" @selected($civilStatusValue === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="personal-select-trigger" aria-label="Choose civil status" aria-expanded="false"><span></span><x-outline-icon name="chevron-down" /></button>
                        <div class="personal-select-menu" role="listbox" aria-label="Civil status options"></div>
                    </div>
                </div>
                <div class="personal-field">
                    <label for="office">Office</label>
                    <input id="office" name="office" value="{{ old('office', $cmsProfile['office'] ?? '') }}" placeholder="{{ $profileOffice }}" disabled data-edit-field>
                </div>
            </div>
        </section>

        <section class="personal-info-section">
            <div class="personal-section-heading"><x-outline-icon name="phone" /><span>Contact Information</span></div>
            <div class="personal-fields-grid contact">
                <div class="personal-field">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $cmsProfile['email'] ?? $admin->email ?? '') }}" placeholder="—" required readonly>
                </div>
                <div class="personal-field">
                    <label for="contact_number">Contact Number</label>
                    <input id="contact_number" name="contact_number" value="{{ old('contact_number', $cmsProfile['contact_number'] ?? '') }}" placeholder="—" disabled data-edit-field>
                </div>
                <div class="personal-address-heading">Address Information</div>
                @foreach([
                    ['province', 'Province', 'Select province'],
                    ['municipality', 'City / Municipality', 'Select city or municipality'],
                    ['barangay', 'Barangay', 'Select barangay'],
                ] as [$addressField, $addressLabel, $addressPlaceholder])
                    @php($addressValue = old('address_'.$addressField, $cmsProfile['address_'.$addressField] ?? ''))
                    <div class="personal-field">
                        <label for="address_{{ $addressField }}">{{ $addressLabel }}</label>
                        <div class="personal-select" data-personal-select data-address-level="{{ $addressField }}">
                            <select id="address_{{ $addressField }}" name="address_{{ $addressField }}" disabled data-edit-field>
                                <option value="">{{ $addressPlaceholder }}</option>
                                @if($addressValue !== '')<option value="{{ $addressValue }}" selected>{{ $addressValue }}</option>@endif
                            </select>
                            <button type="button" class="personal-select-trigger" aria-label="Choose {{ strtolower($addressLabel) }}" aria-expanded="false"><span></span><x-outline-icon name="chevron-down" /></button>
                            <div class="personal-select-menu" role="listbox" aria-label="{{ $addressLabel }} options"></div>
                        </div>
                    </div>
                @endforeach
                <div class="personal-field">
                    <label for="address_street">House No. / Street</label>
                    <input id="address_street" name="address_street" value="{{ old('address_street', $cmsProfile['address_street'] ?? '') }}" placeholder="House no. and street" maxlength="255" disabled data-edit-field>
                </div>
                <div class="personal-address-status" id="personalAddressStatus" role="status" aria-live="polite"></div>
            </div>
        </section>

    <section class="personal-info-section">
        <div class="personal-section-heading"><x-outline-icon name="shield-check" /><span>Emergency Contact</span></div>
        <div class="personal-fields-grid emergency">
                <div class="personal-field">
                    <label for="emergency_contact_person">Contact Person</label>
                    <input id="emergency_contact_person" name="emergency_contact_person" value="{{ old('emergency_contact_person', $cmsProfile['emergency_contact_person'] ?? '') }}" placeholder="—" disabled data-edit-field>
                </div>
                <div class="personal-field">
                    <label for="emergency_contact_no">Contact Number</label>
                    <input id="emergency_contact_no" name="emergency_contact_no" value="{{ old('emergency_contact_no', $cmsProfile['emergency_contact_no'] ?? '') }}" placeholder="—" disabled data-edit-field>
                </div>
            </div>
        </section>

        <section class="personal-info-section">
            <div class="personal-section-heading"><x-outline-icon name="document-text" /><span>Report Identity</span></div>
            <div class="personal-fields-grid report-identity">
                <div class="personal-field">
                    <label for="report_name">Name</label>
                    <input id="report_name" value="{{ $admin->name ?? $cmsProfile['name'] ?? '' }}" placeholder="—" readonly aria-readonly="true">
                </div>
                <div class="personal-field">
                    <label for="report_position">Position</label>
                    @if($canEditReportPosition)
                        <div class="personal-select" data-personal-select>
                            <select id="report_position" name="clinic_position" data-edit-field>
                                <option value="" @selected(old('clinic_position', $reportPositionChoice) === '')>Not specified</option>
                                <option value="Doctor" @selected(old('clinic_position', $reportPositionChoice) === 'Doctor')>Doctor</option>
                                <option value="Nurse" @selected(old('clinic_position', $reportPositionChoice) === 'Nurse')>Nurse</option>
                                <option value="Other" @selected(old('clinic_position', $reportPositionChoice) === 'Other')>Other</option>
                            </select>
                            <button type="button" class="personal-select-trigger" aria-label="Choose position" aria-expanded="false"><span></span><x-outline-icon name="chevron-down" /></button>
                            <div class="personal-select-menu" role="listbox" aria-label="Position options"></div>
                        </div>
                        <div id="personalPositionOtherWrap" @if(old('clinic_position', $reportPositionChoice) !== 'Other') hidden @endif>
                            <label for="report_position_other">Other Position</label>
                            <input id="report_position_other" name="clinic_position_other" value="{{ old('clinic_position_other', $reportPositionOther) }}" placeholder="e.g., Nurse II" maxlength="255" disabled data-edit-field>
                        </div>
                    @else
                        <input id="report_position" value="{{ $reportIdentity?->report_position ?? '' }}" placeholder="—" readonly aria-readonly="true">
                    @endif
                </div>
                <div class="personal-field">
                    <label for="report_credentials">Credentials</label>
                    @if($canEditReportCredentials)
                        <input id="report_credentials" name="report_credentials" value="{{ old('report_credentials', $reportIdentity?->report_credentials ?? '') }}" placeholder="e.g., MD, RN, PhD" maxlength="255" disabled data-edit-field>
                    @else
                        <input id="report_credentials" value="{{ $reportIdentity?->report_credentials ?? '' }}" placeholder="—" readonly aria-readonly="true">
                    @endif
                </div>
            </div>
        </section>

        <input type="hidden" name="role" value="{{ old('role', $cmsProfile['role'] ?? $admin->user_role ?? 'superadmin') }}">
        <input type="hidden" name="status" value="{{ old('status', $cmsProfile['status'] ?? $admin->status ?? 'active') }}">
        <div class="settings-action-row">
            <span class="settings-edit-actions">
                <button type="button" class="settings-cancel-btn" data-edit-cancel><span>Cancel</span></button>
                <button type="submit" class="settings-save-btn"><x-outline-icon name="check" /> <span>Save</span></button>
            </span>
        </div>
    </form>

    @if($isPrimaryEmergencyDeveloper || $emergencyAccount)
        <section class="personal-info-section emergency-password-section">
            <div class="personal-section-heading"><x-outline-icon name="shield-check" /><span>Emergency Account Password</span></div>
            @if($isPrimaryEmergencyDeveloper)
                <div class="personal-fields-grid personal-password-action"><button type="button" class="settings-save-btn" data-primary-password-open>Reset Password</button></div>
            @else
            @if($emergencyPasswordRequest?->status === 'pending')
                <p>Your password-change request is pending developer approval.</p>
            @elseif($emergencyPasswordRequest?->status === 'approved' && $emergencyPasswordRequest->expires_at?->isFuture())
                <div class="personal-fields-grid personal-password-action"><button type="button" class="settings-save-btn" data-managed-password-open>Change Password</button></div>
            @else
                <form method="POST" action="{{ route('admin.emergency-password.request') }}">
                    @csrf
                    <button type="submit" class="settings-save-btn">Request Password Change</button>
                </form>
            @endif
            @endif
        </section>
    @endif

    @if(!$isPrimaryEmergencyDeveloper && $emergencyAccount && $emergencyPasswordRequest?->status === 'approved' && $emergencyPasswordRequest->expires_at?->isFuture())
        <div class="primary-password-modal managed-password-modal" id="managedPasswordModal" hidden aria-hidden="true"
             data-send-url="{{ route('admin.emergency-password.otp') }}"
             data-verify-url="{{ route('admin.emergency-password.verify') }}"
             data-cancel-url="{{ route('admin.emergency-password.cancel') }}"
             data-csrf="{{ csrf_token() }}">
            <section class="admin-logout-confirm-dialog managed-password-confirm" data-managed-confirm role="dialog" aria-modal="true" aria-labelledby="managedPasswordConfirmTitle" aria-describedby="managedPasswordConfirmCopy">
                <span class="admin-logout-confirm-icon" aria-hidden="true"><x-outline-icon name="shield-check" /></span>
                <h2 class="admin-logout-confirm-title" id="managedPasswordConfirmTitle">Change Emergency Password?</h2>
                <p class="admin-logout-confirm-copy" id="managedPasswordConfirmCopy">
                    <span class="admin-logout-confirm-copy-line is-supporting">Approval is valid until {{ $emergencyPasswordRequest->expires_at->format('M d, Y g:i A') }}. Choose how to verify your identity.</span>
                </p>
                <div class="managed-password-choices" role="group" aria-label="Verification method">
                    <button type="button" class="managed-password-choice" data-managed-method="email" aria-pressed="false"><x-outline-icon name="envelope" /><span><strong>Email OTP</strong><small>Code sent to your emergency email</small></span></button>
                    <button type="button" class="managed-password-choice" data-managed-method="totp" aria-pressed="false" @disabled(!($hasManagedEmergencyAuthenticator ?? false))><x-outline-icon name="shield-check" /><span><strong>Authenticator</strong><small>{{ ($hasManagedEmergencyAuthenticator ?? false) ? 'Use your authenticator app' : 'Not configured for this account' }}</small></span></button>
                </div>
                <div class="admin-logout-confirm-actions">
                    <button type="button" class="admin-logout-confirm-btn is-primary" data-managed-continue disabled><span>Continue</span></button>
                    <button type="button" class="admin-logout-confirm-btn is-secondary" data-managed-password-close><span>Cancel</span></button>
                </div>
            </section>
            <section class="primary-password-dialog managed-password-workflow" data-managed-workflow hidden role="dialog" aria-modal="true" aria-labelledby="managedPasswordTitle" aria-describedby="managedPasswordDescription">
                <header class="primary-password-header">
                    <span class="primary-password-header-icon" aria-hidden="true"><x-outline-icon name="shield-check" /></span>
                    <div><h2 id="managedPasswordTitle">Change Emergency Password</h2><p id="managedPasswordDescription">Verify your identity before changing your emergency password.</p></div>
                    <button type="button" class="primary-password-close" data-managed-password-close aria-label="Close change password dialog">&times;</button>
                </header>
                <div class="primary-password-body">
                    <p class="primary-password-message" data-managed-message role="status" aria-live="polite" hidden></p>
                    <div class="primary-password-stage" data-managed-stage="code" hidden>
                        <button type="button" class="primary-password-back" data-managed-back>&larr; Verification methods</button>
                        <h3 data-managed-code-title>Enter verification code</h3>
                        <p data-managed-code-description></p>
                        <div class="primary-password-digits" role="group" aria-label="Six-digit verification code">
                            @for($digit = 0; $digit < 6; $digit++)
                                <input type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="Digit {{ $digit + 1 }}" data-managed-digit @if($digit === 0) autocomplete="one-time-code" @endif>
                            @endfor
                        </div>
                        <p class="primary-password-resend" data-managed-resend-wrap hidden><span data-managed-countdown></span><button type="button" data-managed-resend hidden>Resend OTP</button></p>
                        <button type="button" class="settings-save-btn primary-password-verify" data-managed-verify>Confirm Code</button>
                    </div>
                    <div class="primary-password-stage" data-managed-stage="password" hidden>
                        <div class="primary-password-verified"><x-outline-icon name="check" /> Identity verified</div>
                        <h3>Set your new password</h3>
                        <form method="POST" action="{{ route('admin.emergency-password.update') }}" class="managed-password-form" autocomplete="off">
                            @csrf @method('PUT')
                            <input type="hidden" name="password_flow" value="managed">
                            <div class="managed-password-field">
                                <label for="emergency_current_password">Current emergency password</label>
                                <div class="managed-password-input"><input id="emergency_current_password" name="current_password" type="password" required autocomplete="current-password"><button type="button" class="managed-password-toggle" data-managed-password-toggle="emergency_current_password" aria-label="Show current emergency password" aria-pressed="false" title="Show password"><x-outline-icon name="eye" /></button></div>
                            </div>
                            <div class="primary-password-row">
                                <div class="managed-password-field">
                                    <label for="emergency_new_password">New password</label>
                                    <div class="managed-password-input"><input id="emergency_new_password" name="password" type="password" minlength="12" required autocomplete="new-password" aria-describedby="managedPasswordGuide"><button type="button" class="managed-password-toggle" data-managed-password-toggle="emergency_new_password" aria-label="Show new password" aria-pressed="false" title="Show password"><x-outline-icon name="eye" /></button></div>
                                </div>
                                <div class="managed-password-field">
                                    <label for="emergency_confirm_password">Confirm new password</label>
                                    <div class="managed-password-input"><input id="emergency_confirm_password" name="password_confirmation" type="password" minlength="12" required autocomplete="new-password"><button type="button" class="managed-password-toggle" data-managed-password-toggle="emergency_confirm_password" aria-label="Show confirmed password" aria-pressed="false" title="Show password"><x-outline-icon name="eye" /></button></div>
                                </div>
                            </div>
                            <p class="managed-password-guide" id="managedPasswordGuide">Use at least 12 characters with uppercase and lowercase letters, a number, and a symbol.</p>
                            <footer class="primary-password-footer"><button type="submit" class="settings-save-btn">Save</button></footer>
                        </form>
                    </div>
                </div>
            </section>
        </div>
    @endif

    @if($isPrimaryEmergencyDeveloper)
        <div class="primary-password-modal" id="primaryPasswordModal" hidden aria-hidden="true"
             data-send-url="{{ route('admin.emergency-credentials.otp.send') }}"
             data-verify-url="{{ route('admin.emergency-credentials.otp.verify') }}"
             data-cancel-url="{{ route('admin.emergency-credentials.otp.cancel') }}"
             data-csrf="{{ csrf_token() }}">
            <section class="primary-password-dialog" role="dialog" aria-modal="true" aria-labelledby="primaryPasswordTitle" aria-describedby="primaryPasswordDescription">
                <header class="primary-password-header">
                    <span class="primary-password-header-icon" aria-hidden="true"><x-outline-icon name="shield-check" /></span>
                    <div><h2 id="primaryPasswordTitle">Reset Primary Password</h2><p id="primaryPasswordDescription">Verify your identity before setting a new emergency password.</p></div>
                    <button type="button" class="primary-password-close" data-primary-password-close aria-label="Close reset password dialog">&times;</button>
                </header>
                <div class="primary-password-body">
                    <div class="primary-password-account"><span class="primary-password-avatar" aria-hidden="true"><x-outline-icon name="user-circle" /></span><div><strong>{{ $profileName }}</strong><small>{{ $admin->email }}</small></div><span class="primary-password-status">Primary Account</span></div>
                    <p class="primary-password-message" data-password-message role="status" aria-live="polite" hidden></p>

                    <div class="primary-password-stage" data-password-stage="choice">
                        <h3>Choose a verification method</h3>
                        <p>Your password fields will appear after successful verification.</p>
                        <div class="primary-password-methods">
                            <button type="button" data-password-method="email"><x-outline-icon name="envelope" /><strong>Email OTP</strong><small>Send a code to {{ $admin->email }}</small></button>
                            <button type="button" data-password-method="totp" @disabled(!$hasPrimaryEmergencyAuthenticator)><x-outline-icon name="shield-check" /><strong>Authenticator</strong><small>{{ $hasPrimaryEmergencyAuthenticator ? 'Use the code from your authenticator app' : 'No authenticator is configured' }}</small></button>
                        </div>
                    </div>

                    <div class="primary-password-stage" data-password-stage="code" hidden>
                        <button type="button" class="primary-password-back" data-password-back>&larr; Verification methods</button>
                        <h3 data-password-code-title>Enter verification code</h3>
                        <p data-password-code-description></p>
                        <div class="primary-password-digits" role="group" aria-label="Six-digit verification code">
                            @for($digit = 0; $digit < 6; $digit++)
                                <input type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" aria-label="Digit {{ $digit + 1 }}" data-password-digit @if($digit === 0) autocomplete="one-time-code" @endif>
                            @endfor
                        </div>
                        <p class="primary-password-resend" data-password-resend-wrap hidden><span data-password-countdown></span><button type="button" data-password-resend hidden>Resend OTP</button></p>
                        <button type="button" class="settings-save-btn primary-password-verify" data-password-verify>Confirm Code</button>
                    </div>

                    <div class="primary-password-stage" data-password-stage="password" hidden>
                        <div class="primary-password-verified"><x-outline-icon name="check" /> Identity verified</div>
                        <h3>Set your new password</h3>
                        <p>Your emergency sign-in and matching database credentials will be updated together.</p>
                        <form method="POST" action="{{ route('admin.emergency-accounts.primary.password') }}" class="primary-password-form" autocomplete="off">
                            @csrf @method('PUT')
                            <input type="hidden" name="password_flow" value="primary">
                            <label for="primary_emergency_current_password">Current emergency password<input id="primary_emergency_current_password" name="current_password" type="password" required autocomplete="current-password"></label>
                            <div class="primary-password-row">
                                <label for="primary_emergency_new_password">New password<input id="primary_emergency_new_password" name="password" type="password" minlength="12" required autocomplete="new-password"></label>
                                <label for="primary_emergency_confirm_password">Confirm new password<input id="primary_emergency_confirm_password" name="password_confirmation" type="password" minlength="12" required autocomplete="new-password"></label>
                            </div>
                            <footer class="primary-password-footer"><button type="submit" class="settings-save-btn">Reset Password</button></footer>
                        </form>
                    </div>
                </div>
            </section>
        </div>
    @endif

    <div class="personal-note"><x-outline-icon name="information-circle" /> <span>Keep your personal information up to date to ensure accurate and secure communication within the clinic management system.</span></div>
</div>

@if($isPrimaryEmergencyDeveloper)
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('primaryPasswordModal');
    const openButton = document.querySelector('[data-primary-password-open]');
    if (!modal || !openButton) return;
    // Keep the backdrop above the layout's sticky header, sidebar and floating controls.
    document.body.appendChild(modal);
    const digits = Array.from(modal.querySelectorAll('[data-password-digit]'));
    const message = modal.querySelector('[data-password-message]');
    const resendWrap = modal.querySelector('[data-password-resend-wrap]');
    const countdown = modal.querySelector('[data-password-countdown]');
    const resendButton = modal.querySelector('[data-password-resend]');
    const verifyButton = modal.querySelector('[data-password-verify]');
    const codeTitle = modal.querySelector('[data-password-code-title]');
    const codeDescription = modal.querySelector('[data-password-code-description]');
    let method = null;
    let deadline = 0;
    let timer = null;
    let generation = 0;
    let previousFocus = null;
    let pendingAction = null;
    let cancellation = Promise.resolve();

    const showStage = name => {
        modal.querySelectorAll('[data-password-stage]').forEach(stage => { stage.hidden = stage.dataset.passwordStage !== name; });
    };
    const showMessage = (text, error = false) => {
        message.textContent = text;
        message.classList.toggle('is-error', error);
        message.hidden = !text;
    };
    const stopCountdown = () => { if (timer) clearInterval(timer); timer = null; deadline = 0; };
    const startCountdown = seconds => {
        stopCountdown();
        resendWrap.hidden = false;
        deadline = Date.now() + Math.max(0, Number(seconds) || 0) * 1000;
        const update = () => {
            const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            countdown.textContent = remaining ? `Resend in ${String(Math.floor(remaining / 60)).padStart(2, '0')}:${String(remaining % 60).padStart(2, '0')}` : '';
            resendButton.hidden = remaining > 0;
            if (!remaining) stopCountdown();
        };
        update();
        if (deadline) timer = setInterval(update, 1000);
    };
    const post = async (url, payload = {}) => {
        const response = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: {
            'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': modal.dataset.csrf,
        }, body: JSON.stringify(payload) });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.success) throw Object.assign(new Error(data.message || 'Could not complete verification. Please try again.'), { retryAfter: data.retry_after || 0 });
        return data;
    };
    const clearCode = () => { digits.forEach(input => { input.value = ''; }); };
    const reset = () => {
        generation++;
        method = null;
        stopCountdown();
        resendWrap.hidden = true;
        clearCode();
        modal.querySelector('.primary-password-form').reset();
        verifyButton.disabled = false;
        showMessage('');
        showStage('choice');
    };
    const cancel = () => post(modal.dataset.cancelUrl).catch(() => {});
    const close = () => {
        if (modal.hidden) return;
        const inFlight = pendingAction;
        reset();
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        cancellation = Promise.resolve(inFlight).catch(() => {}).then(cancel);
        previousFocus?.focus();
    };
    const open = (resume = false) => {
        previousFocus = document.activeElement;
        reset();
        if (!resume) cancellation = cancellation.then(cancel);
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        modal.querySelector('[data-password-method="email"]').focus();
    };
    const sendEmail = async () => {
        const run = ++generation;
        verifyButton.disabled = true;
        resendButton.disabled = true;
        showMessage('Sending your verification code…');
        try {
            await cancellation;
            if (run !== generation || modal.hidden) return;
            const request = post(modal.dataset.sendUrl);
            pendingAction = request;
            const data = await request;
            if (run !== generation || modal.hidden) return;
            showMessage('Code sent to your emergency email. It expires in 5 minutes.');
            startCountdown(data.retry_after || 45);
            digits[0].focus();
        } catch (error) {
            if (run !== generation || modal.hidden) return;
            showMessage(error.message, true);
            if (error.retryAfter) startCountdown(error.retryAfter);
        } finally {
            pendingAction = null;
            if (run === generation) { verifyButton.disabled = false; resendButton.disabled = false; }
        }
    };

    openButton.addEventListener('click', () => open());
    modal.querySelector('[data-primary-password-close]').addEventListener('click', close);
    modal.addEventListener('click', event => { if (event.target === modal) close(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && !modal.hidden) close(); });
    modal.querySelectorAll('[data-password-method]').forEach(button => button.addEventListener('click', () => {
        method = button.dataset.passwordMethod;
        clearCode();
        showMessage('');
        codeTitle.textContent = method === 'email' ? 'Enter Email OTP' : 'Enter Authenticator Code';
        codeDescription.textContent = method === 'email' ? 'Enter the 6-digit code sent to your email.' : 'Enter the current 6-digit code from your authenticator app.';
        resendWrap.hidden = method !== 'email';
        showStage('code');
        if (method === 'email') sendEmail(); else digits[0].focus();
    }));
    modal.querySelector('[data-password-back]').addEventListener('click', () => {
        const inFlight = pendingAction;
        reset();
        cancellation = Promise.resolve(inFlight).catch(() => {}).then(cancel);
        modal.querySelector('[data-password-method="email"]').focus();
    });
    resendButton.addEventListener('click', sendEmail);
    digits.forEach((input, index) => {
        input.addEventListener('input', () => {
            input.value = input.value.replace(/\D/g, '').slice(-1);
            if (input.value && index < digits.length - 1) digits[index + 1].focus();
        });
        input.addEventListener('keydown', event => {
            if (event.key === 'Backspace' && !input.value && index > 0) digits[index - 1].focus();
        });
        input.addEventListener('paste', event => {
            const pasted = (event.clipboardData?.getData('text') || '').replace(/\D/g, '').slice(0, 6);
            if (!pasted) return;
            event.preventDefault();
            pasted.split('').forEach((digit, offset) => { if (digits[index + offset]) digits[index + offset].value = digit; });
            digits[Math.min(index + pasted.length, 5)].focus();
        });
    });
    verifyButton.addEventListener('click', async () => {
        const code = digits.map(input => input.value).join('');
        if (code.length !== 6) { showMessage('Enter all six digits first.', true); return; }
        const run = ++generation;
        verifyButton.disabled = true;
        showMessage('Checking your code…');
        try {
            await cancellation;
            if (run !== generation || modal.hidden) return;
            const request = post(modal.dataset.verifyUrl, { method, code });
            pendingAction = request;
            await request;
            if (run !== generation || modal.hidden) return;
            stopCountdown();
            showMessage('');
            showStage('password');
            modal.querySelector('#primary_emergency_current_password').focus();
        } catch (error) {
            if (run !== generation || modal.hidden) return;
            showMessage(error.message, true);
            clearCode();
            digits[0].focus();
        } finally {
            pendingAction = null;
            if (run === generation) verifyButton.disabled = false;
        }
    });

    if (@json(session('primary_password_modal') || old('password_flow') === 'primary')) {
        open(true);
        if (@json($primaryPasswordVerified)) showStage('password');
        @if($errors->any())
            showMessage(@json($errors->first()), true);
        @endif
    }
});
</script>
@endif

@if(!$isPrimaryEmergencyDeveloper && $emergencyAccount && $emergencyPasswordRequest?->status === 'approved' && $emergencyPasswordRequest->expires_at?->isFuture())
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('managedPasswordModal');
    const openButton = document.querySelector('[data-managed-password-open]');
    if (!modal || !openButton) return;
    document.body.appendChild(modal);
    const digits = Array.from(modal.querySelectorAll('[data-managed-digit]'));
    const message = modal.querySelector('[data-managed-message]');
    const resendWrap = modal.querySelector('[data-managed-resend-wrap]');
    const resendButton = modal.querySelector('[data-managed-resend]');
    const countdown = modal.querySelector('[data-managed-countdown]');
    const verifyButton = modal.querySelector('[data-managed-verify]');
    const continueButton = modal.querySelector('[data-managed-continue]');
    const methodButtons = Array.from(modal.querySelectorAll('[data-managed-method]'));
    const passwordToggles = Array.from(modal.querySelectorAll('[data-managed-password-toggle]'));
    const confirmDialog = modal.querySelector('[data-managed-confirm]');
    const workflowDialog = modal.querySelector('[data-managed-workflow]');
    let method = null;
    let timer = null;
    let generation = 0;
    let previousFocus = null;
    let pendingAction = null;
    let cancellation = Promise.resolve();

    const showScreen = name => {
        confirmDialog.hidden = name !== 'confirm';
        workflowDialog.hidden = name !== 'workflow';
        modal.classList.toggle('is-confirmation', name === 'confirm');
    };
    const showStage = name => modal.querySelectorAll('[data-managed-stage]').forEach(stage => { stage.hidden = stage.dataset.managedStage !== name; });
    const showMessage = (value, error = false) => {
        message.textContent = value;
        message.classList.toggle('is-error', error);
        message.hidden = !value;
    };
    const stopCountdown = () => { if (timer) clearInterval(timer); timer = null; };
    const startCountdown = seconds => {
        stopCountdown();
        resendWrap.hidden = false;
        const deadline = Date.now() + Math.max(0, Number(seconds) || 0) * 1000;
        const update = () => {
            const left = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            countdown.textContent = left ? `Resend in ${String(Math.floor(left / 60)).padStart(2, '0')}:${String(left % 60).padStart(2, '0')}` : '';
            resendButton.hidden = left > 0;
            if (!left) stopCountdown();
        };
        update();
        if (deadline > Date.now()) timer = setInterval(update, 1000);
    };
    const post = async (url, payload = {}) => {
        const response = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: {
            'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': modal.dataset.csrf,
        }, body: JSON.stringify(payload) });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.success) throw Object.assign(new Error(data.message || 'Verification failed. Please try again.'), { retryAfter: data.retry_after || 0 });
        return data;
    };
    const clearCode = () => digits.forEach(input => { input.value = ''; });
    const reset = () => {
        generation++;
        method = null;
        methodButtons.forEach(button => { button.classList.remove('is-selected'); button.setAttribute('aria-pressed', 'false'); });
        continueButton.disabled = true;
        stopCountdown();
        resendWrap.hidden = true;
        clearCode();
        modal.querySelector('.managed-password-form').reset();
        passwordToggles.forEach(button => {
            modal.querySelector(`#${button.dataset.managedPasswordToggle}`).type = 'password';
            button.classList.remove('is-visible');
            button.setAttribute('aria-pressed', 'false');
            button.setAttribute('aria-label', button.dataset.hiddenLabel);
            button.title = 'Show password';
        });
        showMessage('');
        verifyButton.disabled = false;
        showStage('code');
        showScreen('confirm');
    };
    const cancel = () => post(modal.dataset.cancelUrl).catch(() => {});
    const close = () => {
        if (modal.hidden) return;
        const inFlight = pendingAction;
        reset();
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        cancellation = Promise.resolve(inFlight).catch(() => {}).then(cancel);
        previousFocus?.focus();
    };
    const open = (resume = false) => {
        previousFocus = document.activeElement;
        reset();
        if (!resume) cancellation = cancellation.then(cancel);
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        methodButtons[0].focus();
    };
    const sendEmail = async () => {
        const run = ++generation;
        resendButton.disabled = true;
        showMessage('Sending your email code…');
        try {
            await cancellation;
            if (run !== generation || modal.hidden) return;
            const request = post(modal.dataset.sendUrl);
            pendingAction = request;
            const data = await request;
            if (run !== generation || modal.hidden) return;
            showMessage('Code sent to your emergency email. It expires in 5 minutes.');
            startCountdown(data.retry_after || 45);
            digits[0].focus();
        } catch (error) {
            if (run !== generation || modal.hidden) return;
            showMessage(error.message, true);
            if (error.retryAfter) startCountdown(error.retryAfter);
        } finally {
            pendingAction = null;
            if (run === generation) resendButton.disabled = false;
        }
    };

    openButton.addEventListener('click', () => open());
    passwordToggles.forEach(button => {
        button.dataset.hiddenLabel = button.getAttribute('aria-label');
        button.addEventListener('click', () => {
            const input = modal.querySelector(`#${button.dataset.managedPasswordToggle}`);
            const visible = input.type === 'password';
            input.type = visible ? 'text' : 'password';
            button.classList.toggle('is-visible', visible);
            button.setAttribute('aria-pressed', String(visible));
            button.setAttribute('aria-label', visible ? button.dataset.hiddenLabel.replace(/^Show /, 'Hide ') : button.dataset.hiddenLabel);
            button.title = visible ? 'Hide password' : 'Show password';
        });
    });
    modal.querySelectorAll('[data-managed-password-close]').forEach(button => button.addEventListener('click', close));
    modal.addEventListener('click', event => { if (event.target === modal) close(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && !modal.hidden) close(); });
    methodButtons.forEach(button => button.addEventListener('click', () => {
        method = button.dataset.managedMethod;
        methodButtons.forEach(option => { const selected = option === button; option.classList.toggle('is-selected', selected); option.setAttribute('aria-pressed', String(selected)); });
        continueButton.disabled = false;
    }));
    continueButton.addEventListener('click', () => {
        if (!method) return;
        clearCode();
        showMessage('');
        modal.querySelector('[data-managed-code-title]').textContent = method === 'email' ? 'Enter Email OTP' : 'Enter Authenticator Code';
        modal.querySelector('[data-managed-code-description]').textContent = method === 'email' ? 'Enter the 6-digit code sent to your emergency email.' : 'Enter the current 6-digit code from your authenticator app.';
        resendWrap.hidden = method !== 'email';
        showScreen('workflow');
        showStage('code');
        if (method === 'email') sendEmail(); else digits[0].focus();
    });
    modal.querySelector('[data-managed-back]').addEventListener('click', () => {
        const inFlight = pendingAction;
        reset();
        cancellation = Promise.resolve(inFlight).catch(() => {}).then(cancel);
        methodButtons[0].focus();
    });
    resendButton.addEventListener('click', sendEmail);
    digits.forEach((input, index) => {
        input.addEventListener('input', () => { input.value = input.value.replace(/\D/g, '').slice(-1); if (input.value && index < 5) digits[index + 1].focus(); });
        input.addEventListener('keydown', event => { if (event.key === 'Backspace' && !input.value && index > 0) digits[index - 1].focus(); });
        input.addEventListener('paste', event => {
            const value = (event.clipboardData?.getData('text') || '').replace(/\D/g, '').slice(0, 6);
            if (!value) return;
            event.preventDefault();
            value.split('').forEach((digit, offset) => { if (digits[index + offset]) digits[index + offset].value = digit; });
            digits[Math.min(index + value.length, 5)].focus();
        });
    });
    verifyButton.addEventListener('click', async () => {
        const code = digits.map(input => input.value).join('');
        if (code.length !== 6) { showMessage('Enter all six digits first.', true); return; }
        const run = ++generation;
        verifyButton.disabled = true;
        showMessage('Checking your code…');
        try {
            await cancellation;
            if (run !== generation || modal.hidden) return;
            const request = post(modal.dataset.verifyUrl, { method, code });
            pendingAction = request;
            await request;
            if (run !== generation || modal.hidden) return;
            stopCountdown();
            showMessage('');
            showStage('password');
            modal.querySelector('#emergency_current_password').focus();
        } catch (error) {
            if (run !== generation || modal.hidden) return;
            showMessage(error.message, true);
            clearCode();
            digits[0].focus();
        } finally {
            pendingAction = null;
            if (run === generation) verifyButton.disabled = false;
        }
    });
    if (@json(session('managed_password_modal') || old('password_flow') === 'managed')) {
        open(true);
        showScreen('workflow');
        if (@json($managedPasswordVerified)) showStage('password');
        @if($errors->any())
            showMessage(@json($errors->first()), true);
        @endif
    }
});
</script>
@endif

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('personalSettingsForm');
    if (!form) return;
    const dropdowns = Array.from(form.querySelectorAll('[data-personal-select]'));

    function closeAll() {
        dropdowns.forEach(function (wrap) {
            wrap.classList.remove('is-open');
            wrap.closest('.personal-info-section')?.classList.remove('is-dropdown-open');
            wrap.querySelector('.personal-select-trigger').setAttribute('aria-expanded', 'false');
        });
    }

    dropdowns.forEach(function (wrap) {
        const select = wrap.querySelector('select');
        const trigger = wrap.querySelector('.personal-select-trigger');
        const label = trigger.querySelector('span');
        const menu = wrap.querySelector('.personal-select-menu');
        if (!select || !trigger || !menu) return;

        function rebuild() {
            menu.replaceChildren();
            if (wrap.dataset.addressLevel) {
                const search = document.createElement('input');
                search.type = 'search';
                search.className = 'personal-select-search';
                search.placeholder = 'Search locations...';
                search.setAttribute('aria-label', 'Search '+wrap.dataset.addressLevel+' options');
                search.addEventListener('input', function () {
                    const term = search.value.trim().toLowerCase();
                    menu.querySelectorAll('.personal-select-option').forEach(function (button) {
                        button.hidden = !button.textContent.toLowerCase().includes(term);
                    });
                });
                menu.appendChild(search);
            }
            Array.from(select.options).forEach(function (option) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'personal-select-option';
                button.setAttribute('role', 'option');
                button.dataset.value = option.value;
                button.textContent = option.textContent;
                button.addEventListener('click', function () {
                    select.value = option.value;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    closeAll();
                    trigger.focus();
                });
                menu.appendChild(button);
            });
            sync();
        }

        function sync() {
            label.textContent = select.selectedOptions[0]?.textContent || 'Not specified';
            menu.querySelectorAll('.personal-select-option').forEach(function (button) {
                button.setAttribute('aria-selected', String(button.dataset.value === select.value));
            });
        }
        select.addEventListener('change', sync);
        select.addEventListener('personal-options-updated', rebuild);
        form.addEventListener('reset', function () { window.setTimeout(sync, 0); closeAll(); });
        trigger.addEventListener('click', function () {
            if (select.disabled || !form.classList.contains('is-editing')) return;
            const wasOpen = wrap.classList.contains('is-open');
            closeAll();
            if (!wasOpen) {
                wrap.classList.add('is-open');
                wrap.closest('.personal-info-section')?.classList.add('is-dropdown-open');
                trigger.setAttribute('aria-expanded', 'true');
            }
        });
        trigger.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                wrap.classList.add('is-open');
                wrap.closest('.personal-info-section')?.classList.add('is-dropdown-open');
                trigger.setAttribute('aria-expanded', 'true');
                const options = Array.from(menu.querySelectorAll('.personal-select-option'));
                (options.find(function (button) { return button.dataset.value === select.value; }) || options[0])?.focus();
            }
        });
        menu.addEventListener('keydown', function (event) {
            const options = Array.from(menu.querySelectorAll('.personal-select-option'));
            const index = options.indexOf(document.activeElement);
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                options[(index + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length]?.focus();
            } else if (event.key === 'Escape') {
                closeAll();
                trigger.focus();
            }
        });
        rebuild();
        wrap.classList.add('is-enhanced');
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('[data-personal-select]')) closeAll();
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeAll();
    });
    form.querySelector('[data-edit-cancel]')?.addEventListener('click', closeAll);
});
</script>

<script src="{{ asset('js/clinic-address-lookup.js') }}"></script>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('personalSettingsForm');
    const status = document.getElementById('personalAddressStatus');
    const dataUrl = @json(asset('data/philippines-addresses-psgc-2026-10-12-flat.json'));
    const selects = Object.fromEntries(['province', 'municipality', 'barangay'].map(function (level) {
        return [level, document.getElementById('address_'+level)];
    }));
    if (!form || !selects.province || !window.ClinicAddressLookup) return;
    const initial = Object.fromEntries(Object.entries(selects).map(function ([level, select]) {
        return [level, select.value];
    }));
    let sequence = 0;

    function normalize(value) {
        return String(value || '').toLowerCase().replace(/^(city|municipality) of\s+/, '').replace(/\s+(city|municipality)$/, '').replace(/[^a-z0-9]+/g, ' ').trim();
    }

    function displayName(name, level) {
        if (level !== 'municipality') return name;
        if (/^City of\s+/i.test(name)) return name.replace(/^City of\s+/i, '') + ' City';
        if (/^Municipality of\s+/i.test(name)) return name.replace(/^Municipality of\s+/i, '') + ' Municipality';
        return name;
    }

    function populate(level, records, selectedValue) {
        const select = selects[level];
        const placeholder = select.options[0]?.textContent || 'Select location';
        select.replaceChildren(new Option(placeholder, ''));
        const sorted = [...records].sort(function (a, b) {
            return displayName(a.name, level).localeCompare(displayName(b.name, level), undefined, { sensitivity: 'base' });
        });
        const match = sorted.find(function (item) { return normalize(item.name) === normalize(selectedValue); });
        sorted.forEach(function (item) {
            const option = new Option(displayName(item.name, level), displayName(item.name, level));
            option.dataset.locationCode = item.code;
            select.add(option);
        });
        const value = match ? displayName(match.name, level) : String(selectedValue || '').trim();
        if (value && !Array.from(select.options).some(function (option) { return option.value === value; })) {
            select.add(new Option(value, value));
        }
        select.value = value;
        select.dispatchEvent(new Event('personal-options-updated'));
        return match?.code || '';
    }

    function selectedCode(level) {
        return selects[level].selectedOptions[0]?.dataset.locationCode || '';
    }

    async function fetchLocations(path) {
        return window.ClinicAddressLookup.fetchCollection(path, dataUrl);
    }

    async function loadBarangays(cityCode, value, current) {
        populate('barangay', [], value);
        if (!cityCode) return;
        const records = await fetchLocations('/cities-municipalities/'+encodeURIComponent(cityCode)+'/barangays/');
        if (current === sequence) populate('barangay', records, value);
    }

    async function loadCities(provinceCode, cityValue, barangayValue, current) {
        populate('municipality', [], cityValue);
        populate('barangay', [], barangayValue);
        if (!provinceCode) return;
        const path = provinceCode === '130000000'
            ? '/regions/130000000/cities-municipalities/'
            : '/provinces/'+encodeURIComponent(provinceCode)+'/cities-municipalities/';
        const records = await fetchLocations(path);
        if (current !== sequence) return;
        const cityCode = populate('municipality', records, cityValue);
        await loadBarangays(cityCode, barangayValue, current);
    }

    async function loadAll(values) {
        const current = ++sequence;
        status.textContent = 'Loading address options...';
        try {
            const provinces = [{ code: '130000000', name: 'Metro Manila' }, ...(await fetchLocations('/provinces/'))];
            if (current !== sequence) return;
            const provinceCode = populate('province', provinces, values.province);
            await loadCities(provinceCode, values.municipality, values.barangay, current);
            if (current === sequence) status.textContent = '';
        } catch (error) {
            if (current === sequence) status.textContent = 'Address options are unavailable. Existing values were kept; refresh to try again.';
        }
    }

    selects.province.addEventListener('change', function () {
        loadAll({ province: selects.province.value, municipality: '', barangay: '' });
    });
    selects.municipality.addEventListener('change', function () {
        const current = ++sequence;
        status.textContent = 'Loading barangays...';
        loadBarangays(selectedCode('municipality'), '', current)
            .then(function () { if (current === sequence) status.textContent = ''; })
            .catch(function () { if (current === sequence) status.textContent = 'Barangay options are unavailable. Refresh to try again.'; });
    });
    form.querySelector('[data-edit-cancel]')?.addEventListener('click', function () {
        window.setTimeout(function () { loadAll(initial); }, 0);
    });
    loadAll(initial);
});
</script>

@if($canEditReportPosition)
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        document.addEventListener('DOMContentLoaded', function () {
            const position = document.getElementById('report_position');
            const otherWrap = document.getElementById('personalPositionOtherWrap');
            const otherPosition = document.getElementById('report_position_other');
            if (!position || !otherWrap || !otherPosition) return;

            const syncOtherPosition = () => {
                const isOther = position.value === 'Other';
                otherWrap.hidden = !isOther;
                otherPosition.required = isOther;
            };

            position.addEventListener('change', syncOtherPosition);
            position.form?.addEventListener('reset', function () {
                window.setTimeout(syncOtherPosition, 0);
            });
            syncOtherPosition();
        });
    </script>
@endif

@include('admin.partials.settings-edit-script')
@endsection
