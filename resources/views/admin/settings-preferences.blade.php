@extends('layouts.admin')

@section('title', 'System Preferences')

@push('styles')
@include('admin.partials.settings-section-style')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .settings-schedule-note {
        grid-column: 1 / -1;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        min-height: 54px;
        padding: 12px 14px;
        border: 1px solid rgba(250, 204, 21, .34);
        border-radius: 10px;
        background: rgba(127, 0, 0, .035);
        color: #334155;
    }
    .settings-schedule-note strong { color: #7f0000; }
    .settings-schedule-note a {
        flex: 0 0 auto;
        color: #970014;
        font-size: 12px;
        font-weight: 850;
        text-decoration: none;
    }
    html[data-theme="dark"] .settings-schedule-note {
        background: rgba(15, 23, 42, .7);
        color: #e2e8f0;
    }
    html[data-theme="dark"] .settings-schedule-note strong,
    html[data-theme="dark"] .settings-schedule-note a { color: #facc15; }
    @media (max-width: 640px) {
        .settings-schedule-note { align-items: flex-start; flex-direction: column; }
    }

    /* System preferences parity with the Personal Information surface. */
    .preferences-settings-page {
        --preferences-maroon: #7f0010;
        --preferences-text: #172033;
        --preferences-muted: #64748b;
        --preferences-line: rgba(148, 163, 184, .22);
        display: grid;
        gap: 12px;
    }
    .preferences-settings-page::before { content: none; }
    .preferences-settings-page .settings-section-hero {
        align-items: center;
        margin-bottom: 0;
        padding: 14px 16px;
        border-radius: 12px;
        border-color: var(--preferences-line);
        box-shadow: none;
    }
    .preferences-settings-page .settings-section-hero > div:first-child {
        display: grid;
        grid-template-columns: 54px minmax(0, 1fr);
        column-gap: 14px;
        align-items: center;
        min-width: 0;
    }
    .preferences-settings-page .settings-section-title { display: contents; }
    .preferences-settings-page .preferences-title-icon {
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
    .preferences-settings-page .preferences-title-icon svg {
        width: 28px;
        height: 28px;
        padding: 0;
        background: transparent;
        color: currentColor;
    }
    .preferences-settings-page .settings-section-title > span:not(.preferences-title-icon) {
        grid-column: 2;
        grid-row: 1;
        color: var(--preferences-text);
        font-size: 26px;
        font-weight: 900;
        line-height: 1.1;
    }
    .preferences-settings-page .settings-section-hero p {
        grid-column: 2;
        grid-row: 2;
        margin: 6px 0 0;
        color: var(--preferences-muted);
        font-size: 13px;
        font-weight: 700;
        line-height: 1.45;
    }
    .preferences-settings-page .preferences-hero-save-meta {
        grid-column: 2;
        grid-row: 3;
        justify-self: start;
        flex-wrap: wrap;
        margin: 3px 0 0;
    }
    .preferences-settings-page .settings-back-link {
        min-height: 34px;
        border-radius: 8px;
        padding: 0 12px;
    }
    .preferences-settings-page .settings-back-link svg { transform: rotate(180deg); }
    .preferences-settings-page .settings-panel {
        overflow: hidden;
        border-radius: 12px;
        border: 1px solid var(--preferences-line);
        background: rgba(255, 255, 255, .96);
        box-shadow: none;
    }
    .preferences-settings-page .settings-panel-head {
        align-items: center;
        min-height: 54px;
        padding: 11px 12px;
        border-bottom: 1px solid var(--preferences-line);
        background: transparent;
    }
    .preferences-settings-page .settings-panel-head > div {
        display: flex;
        align-items: center;
        gap: 9px;
    }
    .preferences-settings-page .settings-panel-head h3 {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0;
        color: var(--preferences-maroon);
        font-size: 14px;
        font-weight: 900;
    }
    .preferences-settings-page .settings-panel-head h3 svg {
        width: 24px;
        height: 24px;
        flex: 0 0 auto;
        padding: 5px;
        border-radius: 7px;
        background: #fff1f2;
        color: var(--preferences-maroon);
    }
    .preferences-settings-page .settings-panel-head p { display: none; }
    .preferences-settings-page .settings-edit-btn {
        width: 34px;
        height: 34px;
        min-height: 34px;
        padding: 0;
        border-radius: 7px;
        background: #fff !important;
        color: var(--preferences-maroon) !important;
        border: 1px solid rgba(127, 0, 16, .25);
    }
    .preferences-settings-page .settings-edit-btn span { display: none; }
    .preferences-settings-page .settings-edit-btn svg { width: 16px; height: 16px; }
    .preferences-settings-page .settings-panel-body { padding: 0; }
    .preferences-settings-page .settings-form-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0;
        padding: 0 12px;
    }
    .preferences-settings-page .settings-field,
    .preferences-settings-page .settings-schedule-note {
        position: relative;
        display: grid;
        align-content: center;
        gap: 4px;
        min-width: 0;
        min-height: 60px;
        padding: 7px 12px;
    }
    .preferences-settings-page .settings-field.full,
    .preferences-settings-page .settings-schedule-note { grid-column: 1 / -1; }
    .preferences-settings-page .settings-field:nth-child(1)::after,
    .preferences-settings-page .settings-field:nth-child(4)::after,
    .preferences-settings-page .settings-field:nth-child(6)::after {
        content: "";
        position: absolute;
        top: 14px;
        right: 0;
        bottom: 14px;
        width: 1px;
        background: var(--preferences-line);
    }
    .preferences-settings-page .settings-schedule-note,
    .preferences-settings-page .settings-field.full + .settings-field.full::before,
    .preferences-settings-page .settings-field:nth-child(4)::before,
    .preferences-settings-page .settings-field:nth-child(6)::before {
        border-top: 1px solid var(--preferences-line);
    }
    .preferences-settings-page .settings-field:nth-child(4)::before,
    .preferences-settings-page .settings-field:nth-child(6)::before {
        content: "";
        position: absolute;
        top: 0;
        left: 10px;
        right: calc(-100% + 10px);
    }
    .preferences-settings-page .settings-field.full + .settings-field.full::before {
        content: "";
        position: absolute;
        top: 0;
        left: 10px;
        right: 10px;
    }
    .preferences-settings-page .settings-schedule-note {
        display: flex;
        align-items: center;
        justify-content: space-between;
        border-right: 0;
        border-bottom: 0;
        border-left: 0;
        border-radius: 0;
        background: transparent;
        color: var(--preferences-muted);
    }
    .preferences-settings-page .settings-schedule-note strong { color: var(--preferences-maroon); }
    .preferences-settings-page .settings-schedule-note a {
        color: var(--preferences-maroon);
        font-size: 12px;
        font-weight: 900;
    }
    .preferences-settings-page .settings-field label {
        color: var(--preferences-text);
        font-size: 12px;
        font-weight: 900;
        letter-spacing: 0;
        text-transform: none;
    }
    .preferences-settings-page .settings-field input,
    .preferences-settings-page .settings-field select,
    .preferences-settings-page .settings-field textarea {
        width: 100%;
        min-height: 28px;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        color: var(--preferences-text);
        font-size: 14px;
        font-weight: 600;
        box-shadow: none !important;
    }
    .preferences-settings-page .settings-field textarea {
        min-height: 58px;
        resize: vertical;
    }
    .preferences-settings-page .settings-editable-form.is-editing .settings-field input,
    .preferences-settings-page .settings-editable-form.is-editing .settings-field select,
    .preferences-settings-page .settings-editable-form.is-editing .settings-field textarea {
        border-bottom: 1px solid rgba(127, 0, 16, .28) !important;
    }
    .preferences-settings-page .settings-editable-form.is-editing .settings-field input:focus,
    .preferences-settings-page .settings-editable-form.is-editing .settings-field select:focus,
    .preferences-settings-page .settings-editable-form.is-editing .settings-field textarea:focus {
        border-bottom-color: var(--preferences-maroon) !important;
        outline: none;
    }
    .preferences-settings-page .settings-action-row {
        margin: 0;
        padding: 10px 12px 12px;
        border-top: 1px solid var(--preferences-line);
    }
    .preferences-settings-page .settings-save-btn {
        background-color: var(--preferences-maroon) !important;
        color: #ffffff !important;
    }
    .preferences-settings-page .settings-save-btn:hover,
    .preferences-settings-page .settings-save-btn:focus-visible {
        background-color: #facc15 !important;
        color: var(--preferences-maroon) !important;
    }
    .preferences-settings-page .settings-cancel-btn:hover,
    .preferences-settings-page .settings-cancel-btn:focus-visible {
        background-color: #4b5563 !important;
        color: #ffffff !important;
    }
    html[data-theme="dark"] .preferences-settings-page .settings-section-title > span:not(.preferences-title-icon),
    html[data-theme="dark"] .preferences-settings-page .settings-panel-head h3,
    html[data-theme="dark"] .preferences-settings-page .settings-field label,
    html[data-theme="dark"] .preferences-settings-page .settings-field input,
    html[data-theme="dark"] .preferences-settings-page .settings-field select,
    html[data-theme="dark"] .preferences-settings-page .settings-field textarea { color: #f8fafc; }
    html[data-theme="dark"] .preferences-settings-page .preferences-title-icon,
    html[data-theme="dark"] .preferences-settings-page .settings-panel-head h3 svg {
        background: rgba(127, 0, 16, .35);
        color: #fecdd3;
    }
    html[data-theme="dark"] .preferences-settings-page .settings-section-hero p,
    html[data-theme="dark"] .preferences-settings-page .settings-schedule-note { color: #cbd5e1; }
    html[data-theme="dark"] .preferences-settings-page .settings-schedule-note strong,
    html[data-theme="dark"] .preferences-settings-page .settings-schedule-note a { color: #facc15; }
    html[data-theme="dark"] .preferences-settings-page .settings-panel {
        background: rgba(15, 23, 42, .94);
        border-color: rgba(148, 163, 184, .2);
        box-shadow: none;
    }
    html[data-theme="dark"] .preferences-settings-page .settings-edit-btn {
        background: rgba(15, 23, 42, .7) !important;
        color: #fecdd3 !important;
        border-color: rgba(250, 204, 21, .45);
    }
    html[data-theme="dark"] .preferences-settings-page .settings-field,
    html[data-theme="dark"] .preferences-settings-page .settings-form-grid,
    html[data-theme="dark"] .preferences-settings-page .settings-action-row { border-color: rgba(148, 163, 184, .16); }
    html[data-theme="dark"] .preferences-settings-page .settings-field-note { color: #cbd5e1; }
    @media (max-width: 640px) {
        .preferences-settings-page .settings-section-hero > div:first-child { grid-template-columns: 44px minmax(0, 1fr); }
        .preferences-settings-page .preferences-title-icon { width: 44px; height: 44px; }
        .preferences-settings-page .preferences-title-icon svg { width: 24px; height: 24px; }
        .preferences-settings-page .settings-section-title > span:not(.preferences-title-icon) { font-size: 22px; }
        .preferences-settings-page .settings-form-grid { grid-template-columns: 1fr; }
        .preferences-settings-page .settings-field::after { display: none; }
        .preferences-settings-page .settings-schedule-note { align-items: flex-start; flex-direction: column; }
    }

    .preferences-settings-page .preferences-workflow-content {
        display: grid;
        gap: 0;
        padding: 0 18px 18px;
    }
    .preferences-settings-page .preferences-category {
        padding: 16px 0 20px;
        border-bottom: 1px solid var(--preferences-line);
    }
    .preferences-settings-page .preferences-category:last-child {
        padding-bottom: 8px;
        border-bottom: 0;
    }
    .preferences-settings-page .preferences-subheading {
        display: flex;
        align-items: center;
        gap: 12px;
        min-height: 38px;
        margin: 0 0 12px;
        padding: 7px 12px;
        border-left: 3px solid rgba(127, 0, 16, .45);
        background: rgba(127, 0, 16, .045);
        color: var(--preferences-maroon);
        font-size: 14px;
        font-weight: 900;
    }
    html[data-theme="dark"] .preferences-settings-page .preferences-subheading {
        color: #ffffff;
        border-left-color: rgba(250, 204, 21, .55);
        background: rgba(250, 204, 21, .055);
    }
    .preferences-settings-page .preferences-general-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        padding: 0;
        border-bottom: 0;
    }
    .preferences-settings-page .preferences-admin-grid { border-bottom: 0; }
    .preferences-settings-page .preferences-admin-grid .settings-field::after { display: none !important; }
    .preferences-settings-page .academic-year-picker {
        position: relative;
        display: flex;
        align-items: center;
        min-width: 0;
        border-bottom: 1px solid rgba(127, 0, 16, .22);
    }
    .preferences-settings-page .academic-year-picker input {
        flex: 1 1 auto;
        cursor: pointer;
        padding-right: 6px !important;
    }
    .preferences-settings-page .academic-year-picker-open {
        display: grid;
        place-items: center;
        flex: 0 0 30px;
        width: 30px;
        height: 30px;
        border: 0;
        background: transparent;
        color: var(--preferences-muted);
        cursor: pointer;
    }
    .preferences-settings-page .academic-year-picker-open svg { width: 17px; height: 17px; }
    .preferences-settings-page .academic-year-picker-open:hover,
    .preferences-settings-page .academic-year-picker-open:focus-visible { color: var(--preferences-maroon); }
    .preferences-settings-page .preferences-general-grid .settings-field {
        min-height: 72px;
        padding: 9px 14px;
    }
    .preferences-settings-page .preferences-general-grid .settings-field:nth-child(1)::after,
    .preferences-settings-page .preferences-general-grid .settings-field:nth-child(2)::after,
    .preferences-settings-page .preferences-general-grid .settings-field:nth-child(3)::after {
        content: "";
        position: absolute;
        top: 14px;
        right: 0;
        bottom: 14px;
        width: 1px;
        background: var(--preferences-line);
    }
    .preferences-settings-page .preferences-switch-row {
        display: flex;
        align-items: center;
        gap: 8px;
        min-height: 28px;
    }
    .preferences-settings-page .settings-field-note {
        color: var(--preferences-muted);
        font-size: 11px;
        line-height: 1.45;
    }
    .preferences-settings-page .settings-field .preferences-switch-label {
        color: var(--preferences-text);
        font-size: 14px;
        font-weight: 600;
    }
    .preferences-settings-page .switch {
        --button-width: 3.5em;
        --button-height: 2em;
        --toggle-diameter: 1.5em;
        --button-toggle-offset: calc((var(--button-height) - var(--toggle-diameter)) / 2);
        --toggle-shadow-offset: 10px;
        --toggle-wider: 3em;
        --color-grey: #cccccc;
        --color-green: #4296f4;
        display: inline-flex;
        align-items: center;
        cursor: pointer;
    }
    .preferences-settings-page .switch .slider {
        display: inline-block;
        width: var(--button-width);
        height: var(--button-height);
        background-color: var(--color-grey);
        border-radius: calc(var(--button-height) / 2);
        position: relative;
        transition: .3s all ease-in-out;
    }
    .preferences-settings-page .switch .slider::after {
        content: "";
        display: inline-block;
        width: var(--toggle-diameter);
        height: var(--toggle-diameter);
        background-color: #fff;
        border-radius: calc(var(--toggle-diameter) / 2);
        position: absolute;
        top: var(--button-toggle-offset);
        transform: translateX(var(--button-toggle-offset));
        box-shadow: var(--toggle-shadow-offset) 0 calc(var(--toggle-shadow-offset) * 4) rgba(0, 0, 0, .1);
        transition: .3s all ease-in-out;
    }
    .preferences-settings-page .switch input[type="checkbox"] { display: none; }
    .preferences-settings-page .switch input[type="checkbox"]:checked + .slider { background-color: var(--color-green); }
    .preferences-settings-page .switch input[type="checkbox"]:checked + .slider::after {
        transform: translateX(calc(var(--button-width) - var(--toggle-diameter) - var(--button-toggle-offset)));
        box-shadow: calc(var(--toggle-shadow-offset) * -1) 0 calc(var(--toggle-shadow-offset) * 4) rgba(0, 0, 0, .1);
    }
    .preferences-settings-page .switch input[type="checkbox"]:active + .slider::after { width: var(--toggle-wider); }
    .preferences-settings-page .switch input[type="checkbox"]:checked:active + .slider::after {
        transform: translateX(calc(var(--button-width) - var(--toggle-wider) - var(--button-toggle-offset)));
    }
    .preferences-settings-page .switch input[type="checkbox"]:not(:checked) ~ .preferences-switch-label.is-on,
    .preferences-settings-page .switch input[type="checkbox"]:checked ~ .preferences-switch-label.is-off { display: none; }
    .preferences-settings-page .preferences-general-grid .settings-field select {
        display: block;
        min-height: 28px;
        padding: 0 22px 0 0 !important;
        border-bottom: 1px solid var(--preferences-line) !important;
        appearance: auto;
    }
    .preferences-settings-page .preferences-autosave-status {
        min-height: 18px;
        margin-left: auto;
        color: #64748b;
        font-size: 11px;
        font-weight: 700;
        transition: color .2s ease;
    }
    .preferences-settings-page .preferences-autosave-status.is-saving { color: #a16207; }
    .preferences-settings-page .preferences-autosave-status.is-saved { color: #15803d; }
    .preferences-settings-page .preferences-autosave-status.is-error { color: #b91c1c; }
    .preferences-settings-page .preferences-static-value {
        display: flex;
        align-items: center;
        min-height: 28px;
        gap: 8px;
        color: var(--preferences-text);
        font-size: 14px;
        font-weight: 600;
    }
    .preferences-settings-page .preferences-static-value::before {
        content: "";
        width: 22px;
        height: 13px;
        flex: 0 0 auto;
        border-radius: 999px;
        background: #d9dee7;
        box-shadow: inset 0 0 0 1px rgba(15, 23, 42, .08);
    }
    .preferences-settings-page .preferences-static-value.is-enabled::before {
        background: #62b36e;
        box-shadow: inset 0 0 0 1px rgba(22, 101, 52, .15);
    }
    .preferences-settings-page .preferences-static-value.is-enabled::after {
        content: "✓";
        width: 14px;
        height: 14px;
        margin-left: -25px;
        display: grid;
        place-items: center;
        border-radius: 50%;
        background: #ffffff;
        color: #3f9650;
        font-size: 10px;
        font-weight: 900;
    }
    .preferences-settings-page .preferences-static-value.is-disabled::after {
        content: "–";
        width: 14px;
        height: 14px;
        margin-left: -25px;
        display: grid;
        place-items: center;
        border-radius: 50%;
        background: #f1f4f8;
        color: #94a3b8;
        font-size: 12px;
        font-weight: 900;
    }
    .preferences-settings-page .preferences-edit-control { display: none; }
    .preferences-settings-page .settings-editable-form.is-editing .preferences-static-value { display: none; }
    .preferences-settings-page .settings-editable-form.is-editing .preferences-edit-control { display: block; }
    .preferences-settings-page .preferences-schedule-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        min-height: 66px;
        margin: 0 0 12px;
        padding: 9px 12px;
        border: 1px solid var(--preferences-line);
        border-radius: 10px;
        background: rgba(255, 250, 250, .55);
    }
    .preferences-settings-page .preferences-schedule-copy {
        display: grid;
        grid-template-columns: 38px minmax(0, 1fr);
        align-items: center;
        column-gap: 10px;
        color: var(--preferences-muted);
        font-size: 13px;
    }
    .preferences-settings-page .preferences-schedule-copy svg {
        grid-row: 1 / span 2;
        width: 38px;
        height: 38px;
        padding: 8px;
        border-radius: 50%;
        background: #fff1f2;
        color: var(--preferences-maroon);
    }
    .preferences-settings-page .preferences-schedule-copy strong {
        color: var(--preferences-text);
        font-size: 14px;
    }
    .preferences-settings-page .preferences-schedule-link,
    .preferences-settings-page .preferences-closure-open {
        min-height: 36px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 0 12px;
        border: 1px solid rgba(127, 0, 16, .2);
        border-radius: 8px;
        background: #ffffff;
        color: var(--preferences-maroon);
        font-size: 12px;
        font-weight: 900;
        text-decoration: none;
        cursor: pointer;
    }
    .preferences-settings-page .preferences-schedule-link svg,
    .preferences-settings-page .preferences-closure-open svg { width: 15px; height: 15px; }
    .preferences-settings-page .preferences-schedule-link:hover,
    .preferences-settings-page .preferences-closure-open:hover {
        border-color: #facc15;
        background: #facc15;
        color: var(--preferences-maroon);
    }
    .preferences-settings-page .preferences-closure-card { margin-top: 0; }
    .preferences-settings-page .preferences-closure-body {
        min-height: 155px;
        padding: 16px 18px;
    }
    .preferences-settings-page .preferences-closure-status {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        min-height: 25px;
        padding: 0 10px;
        border-radius: 999px;
        background: #e8f7eb;
        color: #3d9150;
        font-size: 12px;
        font-weight: 900;
    }
    .preferences-settings-page .preferences-closure-status::before {
        content: "";
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: currentColor;
    }
    .preferences-settings-page .preferences-closure-status.is-closed {
        background: #fff4d6;
        color: #a56a00;
    }
    .preferences-settings-page .preferences-closure-message {
        display: flex;
        gap: 10px;
        margin: 12px 0 16px;
        color: var(--preferences-text);
        font-size: 13px;
        line-height: 1.45;
    }
    .preferences-settings-page .preferences-closure-message svg {
        width: 18px;
        height: 18px;
        flex: 0 0 auto;
        color: #3d9150;
    }
    .preferences-settings-page .preferences-closure-message.is-closed svg { color: #a56a00; }
    .preferences-settings-page .preferences-closure-open { margin-top: 8px; }

    .preferences-modal[hidden] { display: none; }
    .preferences-modal {
        --preferences-maroon: #7f0010;
        --preferences-text: #172033;
        --preferences-line: rgba(148, 163, 184, .22);
        position: fixed;
        inset: 0;
        z-index: 2147483200;
        display: grid;
        place-items: center;
        padding: 20px;
        background: rgba(15, 23, 42, .58);
        backdrop-filter: blur(4px);
    }
    .preferences-modal .preferences-modal-dialog {
        width: min(620px, 100%);
        max-height: min(720px, calc(100dvh - 40px));
        display: flex;
        flex-direction: column;
        overflow: hidden;
        border: 1px solid rgba(250, 204, 21, .42);
        border-radius: 14px;
        background: #ffffff;
        box-shadow: 0 24px 70px rgba(15, 23, 42, .3);
    }
    .preferences-modal .preferences-modal-header {
        display: flex;
        align-items: center;
        flex: 0 0 auto;
        gap: 12px;
        padding: 14px 16px;
        background: linear-gradient(110deg, #8d091a, #b91c1c);
        color: #ffffff;
    }
    .preferences-modal .preferences-modal-header > svg {
        width: 42px;
        height: 42px;
        padding: 9px;
        border: 1px solid rgba(255, 255, 255, .28);
        border-radius: 10px;
    }
    .preferences-modal .preferences-modal-header h3 { margin: 0; color: #ffffff; font-size: 18px; font-weight: 900; }
    .preferences-modal .preferences-modal-header p { margin: 3px 0 0; color: #ffffff; font-size: 12px; opacity: .9; }
    .preferences-modal .preferences-modal-close {
        width: 34px;
        height: 34px;
        display: grid;
        place-items: center;
        margin-left: auto;
        border: 0;
        border-radius: 50%;
        background: rgba(127, 0, 16, .65);
        color: #ffffff;
        cursor: pointer;
        background-image: linear-gradient(105deg, transparent 0%, transparent 42%, rgba(255, 249, 210, .82) 50%, transparent 58%, transparent 100%);
        background-size: 240% 100%;
        background-position: 100% 0;
        transition: background-color .2s ease, background-position .42s ease, color .2s ease, transform .2s ease, box-shadow .2s ease;
    }
    .preferences-modal .preferences-modal-close:hover,
    .preferences-modal .preferences-modal-close:focus-visible {
        outline: none;
        background-color: #facc15;
        background-position: 0 0;
        color: var(--preferences-maroon);
        transform: translateY(-1px);
        box-shadow: 0 5px 13px rgba(66, 20, 10, .2);
    }
    .preferences-modal .preferences-modal-close svg { width: 18px; height: 18px; }
    .preferences-modal .preferences-modal-body { min-height: 0; overflow-y: auto; padding: 18px; }
    .preferences-modal .preferences-modal-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    .preferences-modal .preferences-modal-field { display: grid; gap: 6px; }
    .preferences-modal .preferences-modal-field.full { grid-column: 1 / -1; }
    .preferences-modal .preferences-modal-field label { color: var(--preferences-text); font-size: 12px; font-weight: 900; }
    .preferences-modal .preferences-modal-field input,
    .preferences-modal .preferences-modal-field select,
    .preferences-modal .preferences-modal-field textarea {
        width: 100%;
        min-height: 42px;
        padding: 9px 11px;
        border: 1px solid rgba(127, 0, 16, .18);
        border-radius: 8px;
        background: #ffffff;
        color: var(--preferences-text);
        font: inherit;
        font-size: 13px;
    }
    .preferences-modal .preferences-modal-field textarea { min-height: 88px; resize: vertical; }
    .preferences-modal .preferences-modal-footer {
        display: flex;
        justify-content: flex-end;
        flex: 0 0 auto;
        gap: 10px;
        padding: 12px 18px;
        border-top: 1px solid var(--preferences-line);
    }
    .preferences-modal .preferences-modal-footer button { min-width: 108px; }
    .preferences-modal .preferences-modal-footer .settings-save-btn {
        background-color: var(--preferences-maroon) !important;
        background-image: linear-gradient(105deg, transparent 0%, transparent 42%, rgba(255, 249, 210, .82) 50%, transparent 58%, transparent 100%) !important;
        background-size: 240% 100% !important;
        background-position: 100% 0 !important;
        color: #ffffff !important;
        box-shadow: 0 8px 18px rgba(127, 0, 16, .2);
        transition: background-color .2s ease, background-position .42s ease, color .2s ease, transform .2s ease, box-shadow .2s ease;
    }
    .preferences-modal .preferences-modal-footer .settings-save-btn:hover,
    .preferences-modal .preferences-modal-footer .settings-save-btn:focus-visible {
        outline: none;
        background-color: #facc15 !important;
        background-position: 0 0 !important;
        color: var(--preferences-maroon) !important;
        transform: translateY(-1px);
        box-shadow: 0 10px 20px rgba(127, 0, 16, .2);
    }
    html[data-theme="dark"] .preferences-settings-page .preferences-schedule-row,
    html[data-theme="dark"] .preferences-settings-page .preferences-closure-card,
    html[data-theme="dark"] .preferences-modal .preferences-modal-dialog { background: rgba(15, 23, 42, .96); }
    html[data-theme="dark"] .preferences-settings-page .preferences-schedule-copy,
    html[data-theme="dark"] .preferences-settings-page .preferences-closure-message,
    html[data-theme="dark"] .preferences-settings-page .preferences-static-value,
    html[data-theme="dark"] .preferences-modal .preferences-modal-field label { color: #f8fafc; }
    html[data-theme="dark"] .preferences-settings-page .preferences-schedule-copy svg { background: rgba(127, 0, 16, .35); color: #fecdd3; }
    html[data-theme="dark"] .preferences-settings-page .preferences-schedule-link,
    html[data-theme="dark"] .preferences-settings-page .preferences-closure-open,
    html[data-theme="dark"] .preferences-modal .preferences-modal-field input,
    html[data-theme="dark"] .preferences-modal .preferences-modal-field select,
    html[data-theme="dark"] .preferences-modal .preferences-modal-field textarea { background: rgba(30, 41, 59, .78); color: #f8fafc; border-color: rgba(148, 163, 184, .25); }
    @media (max-width: 1080px) and (min-width: 641px) {
        .preferences-settings-page .preferences-general-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .preferences-settings-page .preferences-general-grid .settings-field::after { display: none; }
        .preferences-settings-page .preferences-general-grid .settings-field:nth-child(odd)::after { display: block; }
        .preferences-settings-page .preferences-general-grid .settings-field:nth-child(n + 3)::before { content: ""; position: absolute; top: 0; left: 10px; right: 10px; border-top: 1px solid var(--preferences-line); }
    }
    @media (max-width: 640px) {
        .preferences-settings-page .preferences-content { padding: 0 10px; }
        .preferences-settings-page .preferences-general-grid { grid-template-columns: 1fr; }
        .preferences-settings-page .preferences-general-grid .settings-field::after { display: none; }
        .preferences-settings-page .preferences-general-grid .settings-field + .settings-field::before { content: ""; position: absolute; top: 0; left: 10px; right: 10px; border-top: 1px solid var(--preferences-line); }
        .preferences-settings-page .preferences-schedule-row { align-items: flex-start; flex-direction: column; }
        .preferences-settings-page .preferences-schedule-link { width: 100%; justify-content: center; }
        .preferences-modal { padding: 10px; }
        .preferences-modal .preferences-modal-grid { grid-template-columns: 1fr; }
        .preferences-modal .preferences-modal-field.full { grid-column: auto; }
        .preferences-modal .preferences-modal-footer { flex-direction: column-reverse; }
        .preferences-modal .preferences-modal-footer button { width: 100%; }
    }
    .preferences-settings-page .preferences-general-grid .settings-field:nth-child(n + 5) {
        border-top: 1px solid var(--preferences-line);
    }
    .preferences-settings-page .preferences-general-grid .settings-field:nth-child(4n)::after {
        display: none;
    }
    .preferences-settings-page .preferences-general-grid .settings-field:nth-child(5)::after,
    .preferences-settings-page .preferences-general-grid .settings-field:nth-child(6)::after,
    .preferences-settings-page .preferences-general-grid .settings-field:nth-child(7)::after {
        content: "";
        position: absolute;
        top: 14px;
        right: 0;
        bottom: 14px;
        width: 1px;
        background: var(--preferences-line);
    }
    .preferences-settings-page .preferences-autosave-meta {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin-left: auto;
        color: var(--preferences-muted);
        font-size: 11px;
        font-weight: 700;
    }
    .preferences-settings-page .preferences-autosave-status.is-saving { color: #a16207; }
    .preferences-settings-page .preferences-autosave-status.is-saved { color: #15803d; }
    .preferences-settings-page .preferences-autosave-status.is-error { color: #b91c1c; }
    .preferences-settings-page .preferences-hero-save-meta {
        width: 100%;
        margin: 3px 0 0;
    }
    .preferences-settings-page .preferences-hero-save-meta .preferences-autosave-status {
        margin-left: 0;
    }
    .preferences-settings-page .preferences-reminder-preview {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        padding: 12px 10px 15px;
        border-bottom: 1px solid var(--preferences-line);
    }
    .preferences-settings-page .preferences-preview-item {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        min-height: 64px;
        padding: 11px 12px;
        border: 1px solid rgba(127, 0, 16, .12);
        border-radius: 9px;
        background: rgba(255, 247, 237, .55);
    }
    .preferences-settings-page .preferences-preview-item svg {
        width: 18px;
        height: 18px;
        flex: 0 0 auto;
        color: var(--preferences-maroon);
    }
    .preferences-settings-page .preferences-preview-item strong,
    .preferences-settings-page .preferences-preview-item span { display: block; }
    .preferences-settings-page .preferences-preview-item strong { color: var(--preferences-text); font-size: 12px; }
    .preferences-settings-page .preferences-preview-item span { margin-top: 3px; color: var(--preferences-muted); font-size: 11px; line-height: 1.4; }
    .preferences-modal .preferences-preset-row {
        display: flex;
        flex-wrap: wrap;
        gap: 7px;
        margin-bottom: 14px;
        padding-bottom: 14px;
        border-bottom: 1px solid rgba(148, 163, 184, .2);
    }
    .preferences-modal .preferences-preset-row button {
        min-height: 32px;
        padding: 0 11px;
        border: 1px solid rgba(127, 0, 16, .2);
        border-radius: 7px;
        background: #fff;
        color: #7f0010;
        font-size: 11px;
        font-weight: 850;
        cursor: pointer;
    }
    .preferences-modal .preferences-preset-row button:hover { background: #fef3c7; }
    html[data-theme="dark"] .preferences-settings-page .preferences-preview-item,
    html[data-theme="dark"] .preferences-modal .preferences-preset-row button {
        background: rgba(30, 41, 59, .72);
        color: #f8fafc;
        border-color: rgba(250, 204, 21, .2);
    }
    html[data-theme="dark"] .preferences-settings-page .preferences-preview-item strong { color: #f8fafc; }
    html[data-theme="dark"] .preferences-settings-page .preferences-preview-item span { color: #cbd5e1; }
    @media (max-width: 1080px) {
        .preferences-settings-page .preferences-general-grid .settings-field:nth-child(n)::after { display: none; }
    }
    @media (max-width: 640px) {
        .preferences-settings-page .preferences-reminder-preview { grid-template-columns: 1fr; }
        .preferences-settings-page .preferences-autosave-meta { width: 100%; margin-left: 0; }
    }
    .preferences-settings-page .preferences-admin-grid {
        grid-template-columns: minmax(0, 1fr) !important;
    }
    .preferences-settings-page .preferences-school-year-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    }
    .preferences-settings-page .preferences-student-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
    }
    .preferences-settings-page .preferences-school-year-grid .settings-field::after { display: none !important; }
    .preferences-settings-page .school-year-config-card {
        padding: 16px 18px;
        border: 1px solid rgba(127, 0, 16, .18);
        border-radius: 16px;
        background: linear-gradient(145deg, #ffffff, #fffafa);
        box-shadow: 0 12px 28px rgba(15, 23, 42, .06);
    }
    .preferences-settings-page .school-year-config-header {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 0 0 14px;
        border-bottom: 1px solid var(--preferences-line);
    }
    .preferences-settings-page .school-year-config-icon {
        display: grid;
        place-items: center;
        width: 48px;
        height: 48px;
        flex: 0 0 48px;
        border-radius: 12px;
        background: #e0f2fe;
        color: #0369a1;
    }
    .preferences-settings-page .school-year-config-icon svg { width: 25px; height: 25px; }
    .preferences-settings-page .school-year-config-title { min-width: 0; }
    .preferences-settings-page .school-year-config-title {
        padding-left: 12px;
        border-left: 2px solid #eab308;
    }
    .preferences-settings-page .school-year-config-title h3 {
        margin: 0;
        color: var(--preferences-text);
        font-size: 19px;
        font-weight: 900;
        line-height: 1.2;
    }
    .preferences-settings-page .school-year-config-title p {
        margin: 4px 0 0;
        color: var(--preferences-muted);
        font-size: 12px;
        line-height: 1.4;
    }
    .preferences-settings-page .school-year-config-status {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        flex: 0 0 auto;
        margin-left: auto;
        padding: 5px 9px;
        border: 1px solid rgba(22, 163, 74, .28);
        border-radius: 999px;
        background: rgba(22, 163, 74, .08);
        color: #166534;
        font-size: 11px;
        font-weight: 850;
    }
    .preferences-settings-page .school-year-config-status::before {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #22c55e;
        content: "";
    }
    .preferences-settings-page .school-year-config-body { padding-top: 14px; }
    .preferences-settings-page .school-year-config-section-title {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0 0 9px;
        color: var(--preferences-text);
        font-size: 13px;
        font-weight: 900;
    }
    .preferences-settings-page .school-year-config-section-title::before {
        width: 4px;
        height: 16px;
        flex: 0 0 4px;
        border-radius: 999px;
        background: #eab308;
        content: "";
    }
    .preferences-settings-page .school-year-config-years {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
        margin: 0 0 14px;
    }
    .preferences-settings-page .school-year-config-years .settings-field {
        min-width: 0;
        min-height: 0;
        padding: 0;
        border: 0;
    }
    .preferences-settings-page .school-year-config-years .settings-field label {
        display: flex;
        align-items: center;
        gap: 7px;
        margin: 0 0 5px;
        color: var(--preferences-muted);
        font-size: 12px;
        font-weight: 800;
    }
    .preferences-settings-page .school-year-config-years .settings-field label svg,
    .preferences-settings-page .school-year-reminder-date-label svg { width: 15px; height: 15px; }
    .preferences-settings-page .school-year-config-years .academic-year-picker {
        min-height: 40px;
        border: 1px solid rgba(148, 163, 184, .38);
        border-radius: 9px;
        background: #f8fafc;
    }
    .preferences-settings-page .school-year-config-years .academic-year-picker input {
        min-width: 0;
        min-height: 38px;
        padding: 0 10px !important;
        color: var(--preferences-text);
        font-size: 14px;
        font-weight: 700;
    }
    .preferences-settings-page .school-year-config-years .academic-year-picker-open {
        flex-basis: 36px;
        width: 36px;
        height: 36px;
    }
    .preferences-settings-page .school-year-reminder-card {
        padding: 12px 13px 10px;
        border: 1px solid rgba(127, 0, 16, .42);
        border-radius: 12px;
        background: rgba(127, 0, 16, .035);
    }
    .preferences-settings-page .school-year-reminder-top {
        display: flex;
        align-items: center;
        gap: 10px;
        padding-bottom: 10px;
        border-bottom: 1px solid var(--preferences-line);
    }
    .preferences-settings-page .school-year-reminder-icon {
        display: grid;
        place-items: center;
        width: 34px;
        height: 34px;
        flex: 0 0 34px;
        color: #b77900;
    }
    .preferences-settings-page .school-year-reminder-icon svg { width: 23px; height: 23px; }
    .preferences-settings-page .school-year-reminder-divider {
        align-self: stretch;
        width: 1px;
        min-height: 30px;
        background: rgba(127, 0, 16, .25);
    }
    .preferences-settings-page .school-year-reminder-copy { min-width: 0; }
    .preferences-settings-page .school-year-reminder-copy strong,
    .preferences-settings-page .school-year-reminder-copy span { display: block; }
    .preferences-settings-page .school-year-reminder-copy strong { color: var(--preferences-text); font-size: 12px; font-weight: 900; }
    .preferences-settings-page .school-year-reminder-copy span { margin-top: 2px; color: var(--preferences-muted); font-size: 10px; line-height: 1.4; }
    .preferences-settings-page .school-year-reminder-toggle {
        margin-left: auto;
        padding: 4px 7px;
        border: 1px solid rgba(148, 163, 184, .2);
        border-radius: 999px;
        background: rgba(148, 163, 184, .12);
    }
    .preferences-settings-page .school-year-reminder-toggle .switch { gap: 7px; }
    .preferences-settings-page .school-year-reminder-toggle .switch .slider { --button-width: 2.8em; --button-height: 1.6em; --toggle-diameter: 1.2em; }
    .preferences-settings-page .school-year-reminder-toggle .preferences-switch-label { color: var(--preferences-muted) !important; font-size: 10px !important; font-weight: 800 !important; }
    .preferences-settings-page .school-year-reminder-date { padding-top: 9px; }
    .preferences-settings-page .school-year-reminder-date-label {
        display: flex;
        align-items: center;
        gap: 7px;
        margin-bottom: 5px;
        color: var(--preferences-text);
        font-size: 11px;
        font-weight: 850;
    }
    .preferences-settings-page .school-year-reminder-date input[type="date"] {
        box-sizing: border-box;
        width: 100%;
        min-height: 36px;
        padding: 6px 9px;
        border: 1px solid rgba(148, 163, 184, .34);
        border-radius: 8px;
        color: var(--preferences-text);
        background: #fff;
        font: inherit;
        font-size: 12px;
    }
    .preferences-settings-page .school-year-reminder-note {
        display: flex;
        align-items: flex-start;
        gap: 7px;
        margin: 7px 0 0;
        color: var(--preferences-muted);
        font-size: 10px;
        line-height: 1.4;
    }
    .preferences-settings-page .school-year-reminder-note svg { width: 14px; height: 14px; flex: 0 0 14px; margin-top: 1px; }
    html[data-theme="dark"] .preferences-settings-page .school-year-config-card {
        border-color: rgba(148, 163, 184, .28);
        background: linear-gradient(145deg, #111827, #0b1020);
        box-shadow: 0 12px 28px rgba(0, 0, 0, .18);
    }
    html[data-theme="dark"] .preferences-settings-page .school-year-config-title h3,
    html[data-theme="dark"] .preferences-settings-page .school-year-config-section-title,
    html[data-theme="dark"] .preferences-settings-page .school-year-reminder-copy strong,
    html[data-theme="dark"] .preferences-settings-page .school-year-reminder-date-label { color: #f8fafc; }
    html[data-theme="dark"] .preferences-settings-page .school-year-config-years .academic-year-picker {
        border-color: rgba(148, 163, 184, .28);
        background: #1b2235;
    }
    html[data-theme="dark"] .preferences-settings-page .school-year-config-years .academic-year-picker input { color: #f8fafc; }
    html[data-theme="dark"] .preferences-settings-page .school-year-reminder-card {
        border-color: rgba(190, 24, 55, .66);
        background: linear-gradient(120deg, rgba(127, 0, 16, .22), rgba(15, 23, 42, .7));
    }
    html[data-theme="dark"] .preferences-settings-page .school-year-reminder-divider { background: rgba(250, 204, 21, .35); }
    html[data-theme="dark"] .preferences-settings-page .school-year-reminder-toggle { background: rgba(148, 163, 184, .12); }
    html[data-theme="dark"] .preferences-settings-page .school-year-reminder-date input[type="date"] {
        border-color: rgba(148, 163, 184, .3);
        color: #f8fafc;
        background: #1b2235;
        color-scheme: dark;
    }
    .preferences-settings-page .preferences-student-grid .settings-field:nth-child(3n + 1)::after,
    .preferences-settings-page .preferences-student-grid .settings-field:nth-child(3n + 2)::after { display: block !important; }
    .preferences-settings-page .preferences-student-grid .settings-field:nth-child(n + 4) {
        border-top: 1px solid var(--preferences-line);
    }
    .preferences-settings-page .preferences-category > .settings-field-note {
        line-height: 1.55;
        margin-bottom: 8px !important;
    }
    .academic-year-picker-popover {
        position: fixed;
        z-index: 1800;
        width: 272px;
        padding: 12px;
        border: 1px solid rgba(127, 0, 16, .2);
        border-radius: 8px;
        background: #ffffff;
        color: #172033;
        box-shadow: 0 12px 30px rgba(15, 23, 42, .18);
    }
    .academic-year-picker-popover[hidden] { display: none !important; }
    .academic-year-picker-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 10px;
    }
    .academic-year-picker-head strong { font-size: 13px; }
    .academic-year-picker-nav {
        display: grid;
        place-items: center;
        width: 30px;
        height: 30px;
        border: 1px solid rgba(148, 163, 184, .35);
        border-radius: 5px;
        background: #ffffff;
        color: #7f0010;
        cursor: pointer;
    }
    .academic-year-picker-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 5px; }
    .academic-year-option {
        min-height: 34px;
        border: 1px solid rgba(148, 163, 184, .3);
        border-radius: 4px;
        background: #ffffff;
        color: #172033;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
    }
    .academic-year-option:hover,
    .academic-year-option[aria-pressed="true"] {
        border-color: #7f0010;
        background: #7f0010;
        color: #ffffff;
    }
    .academic-year-option:disabled { opacity: .35; cursor: not-allowed; }
    html[data-theme="dark"] .preferences-settings-page .academic-year-picker-open { color: #cbd5e1; }
    html[data-theme="dark"] .academic-year-picker-popover {
        border-color: rgba(250, 204, 21, .28);
        background: #111827;
        color: #f8fafc;
    }
    html[data-theme="dark"] .academic-year-picker-nav,
    html[data-theme="dark"] .academic-year-option {
        border-color: rgba(148, 163, 184, .3);
        background: #1f2937;
        color: #f8fafc;
    }
    html[data-theme="dark"] .academic-year-option:hover,
    html[data-theme="dark"] .academic-year-option[aria-pressed="true"] {
        border-color: #facc15;
        background: #7f0010;
        color: #facc15;
    }
    @media (max-width: 1080px) and (min-width: 641px) {
        .preferences-settings-page .preferences-student-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        }
        .preferences-settings-page .preferences-student-grid .settings-field:nth-child(odd)::after { display: block !important; }
        .preferences-settings-page .preferences-student-grid .settings-field:nth-child(even)::after { display: none !important; }
        .preferences-settings-page .preferences-student-grid .settings-field:nth-child(n + 3),
        .preferences-settings-page .preferences-school-year-grid .settings-field:nth-child(n + 3) {
            border-top: 1px solid var(--preferences-line);
        }
    }
    @media (max-width: 640px) {
        .preferences-settings-page .preferences-workflow-content { padding-right: 12px; padding-left: 12px; }
        .preferences-settings-page .preferences-category { padding: 12px 0 16px; }
        .preferences-settings-page .preferences-subheading { align-items: flex-start; }
        .preferences-settings-page .school-year-config-card { padding: 13px 12px; }
        .preferences-settings-page .school-year-config-header { flex-wrap: wrap; gap: 9px; }
        .preferences-settings-page .school-year-config-status { margin-left: auto; }
        .preferences-settings-page .school-year-config-years { grid-template-columns: 1fr; gap: 10px; }
        .preferences-settings-page .school-year-reminder-top { flex-wrap: wrap; }
        .preferences-settings-page .school-year-reminder-copy { flex: 1 1 180px; }
        .preferences-settings-page .school-year-reminder-toggle { margin-left: auto; }
        .preferences-settings-page .preferences-admin-grid,
        .preferences-settings-page .preferences-school-year-grid,
        .preferences-settings-page .preferences-student-grid { grid-template-columns: 1fr !important; }
        .preferences-settings-page .preferences-student-grid .settings-field::after { display: none !important; }
        .preferences-settings-page .preferences-student-grid .settings-field:nth-child(n),
        .preferences-settings-page .preferences-school-year-grid .settings-field:nth-child(n) { border-top: 0; }
    }
</style>
@include('admin.partials.preferences-card-styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .preferences-settings-page .preferences-settings-shell-card,
    .preferences-settings-page .preferences-category--alerts,
    .preferences-settings-page .preferences-category--student-reminders,
    .preferences-settings-page .preferences-action-grid > .settings-panel {
        border: 1px solid rgba(127, 0, 16, .18);
        border-radius: 16px;
        background: linear-gradient(145deg, #ffffff, #fffafa);
        box-shadow: 0 12px 28px rgba(15, 23, 42, .06);
    }
    .preferences-settings-page .preferences-workflow-content > .preferences-category--school-year {
        padding: 0;
        border: 0;
        border-radius: 0;
        background: transparent;
        box-shadow: none;
    }
    .preferences-settings-page .preferences-settings-shell-header {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 0 0 14px;
        border-bottom: 1px solid var(--preferences-line);
    }
    .preferences-settings-page .preferences-settings-shell-icon {
        display: grid;
        place-items: center;
        width: 48px;
        height: 48px;
        flex: 0 0 48px;
        border-radius: 12px;
        background: #fef3c7;
        color: #b45309;
    }
    .preferences-settings-page .preferences-settings-shell-icon svg { width: 25px; height: 25px; }
    .preferences-settings-page .preferences-category--school-year .preferences-settings-shell-icon {
        background: #e0f2fe;
        color: #0369a1;
    }
    .preferences-settings-page .preferences-category--student-reminders .preferences-settings-shell-icon {
        background: #dcfce7;
        color: #15803d;
    }
    .preferences-settings-page .preferences-closure-card .preferences-settings-shell-icon {
        background: #ffe4e6;
        color: #be123c;
    }
    .preferences-settings-page .preferences-settings-shell-title {
        min-width: 0;
        padding-left: 12px;
        border-left: 2px solid #eab308;
    }
    .preferences-settings-page .preferences-settings-shell-title h3 {
        margin: 0;
        color: var(--preferences-text);
        font-size: 19px;
        font-weight: 900;
        line-height: 1.2;
    }
    .preferences-settings-page .preferences-settings-shell-title p {
        margin: 4px 0 0;
        color: var(--preferences-muted);
        font-size: 12px;
        line-height: 1.4;
    }
    .preferences-settings-page .preferences-settings-shell-badge:not(.school-year-config-status):not(.preferences-closure-status):not(.preferences-card-status) {
        display: inline-flex;
        align-items: center;
        flex: 0 0 auto;
        margin-left: auto;
        padding: 5px 9px;
        border: 1px solid rgba(148, 163, 184, .32);
        border-radius: 999px;
        background: rgba(148, 163, 184, .1);
        color: var(--preferences-muted);
        font-size: 11px;
        font-weight: 850;
        white-space: nowrap;
    }
    .preferences-settings-page .preferences-settings-shell-body { padding-top: 14px; }
    .preferences-settings-page .preferences-admin-shell-body .settings-field {
        min-height: 0;
        padding: 0;
        border: 0;
    }
    .preferences-settings-page .preferences-admin-shell-body .preferences-switch-row { margin: 0; }
    .preferences-settings-page .preferences-category--student-reminders .preferences-general-grid { margin: 0; }
    .preferences-settings-page .preferences-action-grid .preferences-settings-shell-header {
        min-height: 0;
        padding: 16px 18px 14px;
    }
    .preferences-settings-page .preferences-action-grid .preferences-settings-shell-title h3 {
        display: block;
        margin: 0;
        color: var(--preferences-text);
        font-size: 19px;
        font-weight: 900;
    }
    .preferences-settings-page .preferences-action-grid .preferences-settings-shell-title p {
        display: block;
        margin: 4px 0 0;
        color: var(--preferences-muted);
        font-size: 12px;
        font-weight: 400;
        line-height: 1.4;
    }
    .preferences-settings-page .preferences-action-grid .preferences-settings-shell-body {
        padding: 14px 18px 18px;
    }
    .preferences-settings-page .preferences-action-grid .student-request-settings .preferences-settings-shell-badge.is-enabled {
        border-color: rgba(22, 163, 74, .28);
    }
    .preferences-settings-page .preferences-settings-shell-badge.preferences-card-status.is-enabled {
        border-color: rgba(22, 163, 74, .28);
        background: #dcfce7;
        color: #166534;
    }
    html[data-theme="dark"] .preferences-settings-page .preferences-settings-shell-card,
    html[data-theme="dark"] .preferences-settings-page .preferences-category--alerts,
    html[data-theme="dark"] .preferences-settings-page .preferences-category--student-reminders,
    html[data-theme="dark"] .preferences-settings-page .preferences-action-grid > .settings-panel {
        border-color: rgba(148, 163, 184, .28);
        background: linear-gradient(145deg, #111827, #0b1020);
        box-shadow: 0 12px 28px rgba(0, 0, 0, .18);
    }
    html[data-theme="dark"] .preferences-settings-page .preferences-workflow-content > .preferences-category--school-year {
        background: transparent;
        box-shadow: none;
    }
    html[data-theme="dark"] .preferences-settings-page .preferences-settings-shell-title h3,
    html[data-theme="dark"] .preferences-settings-page .preferences-action-grid .preferences-settings-shell-title h3 {
        color: #f8fafc;
    }
    html[data-theme="dark"] .preferences-settings-page .preferences-settings-shell-icon,
    html[data-theme="dark"] .preferences-settings-page .preferences-category--school-year .preferences-settings-shell-icon,
    html[data-theme="dark"] .preferences-settings-page .preferences-category--student-reminders .preferences-settings-shell-icon,
    html[data-theme="dark"] .preferences-settings-page .preferences-closure-card .preferences-settings-shell-icon {
        border: 1px solid rgba(250, 204, 21, .36);
        background: #1e293b;
        color: #facc15;
    }
    html[data-theme="dark"] .preferences-settings-page .preferences-settings-shell-badge:not(.school-year-config-status):not(.preferences-closure-status):not(.preferences-card-status) {
        border-color: rgba(148, 163, 184, .25);
        background: rgba(148, 163, 184, .12);
        color: #cbd5e1;
    }
    html[data-theme="dark"] .preferences-settings-page .preferences-settings-shell-badge.preferences-card-status.is-enabled {
        border-color: rgba(22, 163, 74, .34);
        background: #133c2c;
        color: #86efac;
    }
    @media (max-width: 640px) {
        .preferences-settings-page .preferences-settings-shell-header { flex-wrap: wrap; gap: 9px; }
        .preferences-settings-page .preferences-settings-shell-title { flex: 1 1 180px; }
        .preferences-settings-page .preferences-settings-shell-badge { margin-left: auto; }
        .preferences-settings-page .preferences-action-grid .preferences-settings-shell-header { padding: 13px 14px 12px; }
        .preferences-settings-page .preferences-action-grid .preferences-settings-shell-body { padding: 12px 14px 14px; }
    }
    .csp-settings-preferences-1.csp-settings-preferences-1.csp-settings-preferences-1 { margin:0; padding-left:18px; }
</style>
@endpush

@section('content')
@php
    $reminderOptions = [0 => 'Disabled', 1 => '1 hour before', 3 => '3 hours before', 24 => '1 day before', 48 => '2 days before'];
    $complianceReminderOptions = [0 => 'Disabled', 1 => 'Every day', 3 => 'Every 3 days', 7 => 'Every 7 days', 14 => 'Every 14 days', 30 => 'Every 30 days'];
    $currentReminderHours = (int) ($settings->appointment_reminder_hours ?? 24);
    $currentComplianceReminderDays = (int) ($settings->pending_compliance_reminder_days ?? 7);
    $currentComplianceReminderMax = (int) ($settings->pending_compliance_reminder_max_count ?? 3);
    $quietHoursEnabled = (bool) ($settings->notification_quiet_hours_enabled ?? false);
    $quietHoursStart = substr((string) ($settings->notification_quiet_hours_start ?: '20:00'), 0, 5);
    $quietHoursEnd = substr((string) ($settings->notification_quiet_hours_end ?: '07:00'), 0, 5);
    $adminAppointmentAlertsEnabled = (string) old('admin_appointment_email_alerts', auth()->user()->admin_appointment_email_alerts ? '1' : '0') === '1';
    $closureEnabled = (bool) $settings->clinic_closure_enabled;
    $closureStartsValue = optional($settings->clinic_closure_starts_at)->format('Y-m-d\\TH:i');
    $closureEndsValue = optional($settings->clinic_closure_ends_at)->format('Y-m-d\\TH:i');
@endphp
<div class="settings-section-page preferences-settings-page">
    @include('admin.partials.report-breadcrumb', ['items' => [
        ['label' => 'Settings', 'url' => route('admin.settings')],
        ['label' => 'System Preferences'],
    ]])
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">
            <ul class="csp-settings-preferences-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="settings-section-hero">
        <div>
            <h1 class="settings-section-title"><span class="preferences-title-icon"><x-outline-icon name="code-bracket-square" /></span><span>System Preferences</span></h1>
            <p>Manage alerts, reminders, Health Form requests, and clinic availability.</p>
            <span class="preferences-autosave-meta preferences-hero-save-meta">
                <span class="preferences-autosave-status" data-preferences-autosave-status aria-live="polite"></span>
                <span data-preferences-last-saved>
                    @if($settings->workflow_preferences_saved_at)
                        Last saved {{ $settings->workflow_preferences_saved_at->format('M d, Y g:i A') }} by {{ $settings->workflow_preferences_saved_by ?: 'Administrator' }}
                    @else
                        Not saved yet
                    @endif
                </span>
            </span>
        </div>
    </section>

    <section class="settings-panel preferences-workflow-panel">
        <div class="settings-panel-body">
            <form id="systemPreferencesForm" action="{{ route('admin.settings.update') }}" method="POST" class="settings-editable-form">
                @csrf
                @method('PUT')
                <input type="hidden" name="preferences_form" value="1">
                <input type="hidden" name="school_year_settings_form" value="1">
                <input type="hidden" name="clinic_closure_enabled" value="{{ $closureEnabled ? '1' : '0' }}">
                <input type="hidden" name="clinic_closure_starts_at" value="{{ $closureStartsValue }}">
                <input type="hidden" name="clinic_closure_ends_at" value="{{ $closureEndsValue }}">
                <input type="hidden" name="clinic_closure_reason" value="{{ $settings->clinic_closure_reason }}">
                <input type="hidden" name="clinic_closure_message" value="{{ $settings->clinic_closure_message }}">

                <div class="preferences-workflow-content">
                    <section class="preferences-category preferences-category--alerts" aria-labelledby="adminEmailAlertsHeading">
                        <div class="preferences-settings-shell-header">
                            <span class="preferences-settings-shell-icon" aria-hidden="true"><x-outline-icon name="bell" /></span>
                            <div class="preferences-settings-shell-title">
                                <h3 id="adminEmailAlertsHeading">Admin Email Alerts</h3>
                                <p>Email me when a new online appointment is submitted.</p>
                            </div>
                            <span class="preferences-settings-shell-badge">Account Only</span>
                        </div>
                        <div class="preferences-settings-shell-body preferences-admin-shell-body">
                            <div class="settings-field">
                                <input type="hidden" name="admin_appointment_email_alerts" value="0">
                                <label class="switch preferences-switch-row" for="admin_appointment_email_alerts">
                                    <input type="checkbox" id="admin_appointment_email_alerts" name="admin_appointment_email_alerts" aria-label="Receive email alerts for new online appointments" value="1" {{ $adminAppointmentAlertsEnabled ? 'checked' : '' }}>
                                    <span class="slider" aria-hidden="true"></span>
                                    <span class="preferences-switch-label is-on">Enabled</span>
                                    <span class="preferences-switch-label is-off">Disabled</span>
                                </label>
                            </div>
                        </div>
                    </section>
                    <section class="preferences-category preferences-category--school-year" aria-labelledby="currentSchoolYearHeading">
                        <div class="school-year-config-card preferences-settings-shell-card">
                            <div class="school-year-config-header preferences-settings-shell-header">
                                <span class="school-year-config-icon preferences-settings-shell-icon" aria-hidden="true"><x-outline-icon name="calendar-days" /></span>
                                <div class="school-year-config-title preferences-settings-shell-title">
                                    <h3 id="currentSchoolYearHeading">Current School Year</h3>
                                    <p>Manage academic year and health form reminders.</p>
                                </div>
                                <span class="school-year-config-status preferences-settings-shell-badge">Active</span>
                            </div>
                            <div class="school-year-config-body preferences-settings-shell-body">
                                <h4 class="school-year-config-section-title">Academic Year Configuration</h4>
                                <div class="school-year-config-years">
                                    <div class="settings-field">
                                        <label for="academic_year_from"><x-outline-icon name="calendar" /> From Year</label>
                                        <div class="academic-year-picker" data-year-picker>
                                            <input id="academic_year_from" name="academic_year_from" type="text" value="{{ old('academic_year_from', $academicYearFrom) }}" data-year-picker-input data-year-picker-role="from" readonly required autocomplete="off">
                                            <button type="button" class="academic-year-picker-open" data-year-picker-open aria-label="Choose starting year" aria-haspopup="dialog" aria-expanded="false"><x-outline-icon name="calendar" /></button>
                                            <div class="academic-year-picker-popover" data-year-picker-popover role="dialog" aria-label="Choose starting year" hidden>
                                                <div class="academic-year-picker-head"><button type="button" class="academic-year-picker-nav" data-year-picker-prev aria-label="Previous decade">&lt;</button><strong data-year-picker-period></strong><button type="button" class="academic-year-picker-nav" data-year-picker-next aria-label="Next decade">&gt;</button></div>
                                                <div class="academic-year-picker-grid" data-year-picker-grid></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="settings-field">
                                        <label for="academic_year_to"><x-outline-icon name="calendar" /> To Year</label>
                                        <div class="academic-year-picker" data-year-picker>
                                            <input id="academic_year_to" name="academic_year_to" type="text" value="{{ old('academic_year_to', $academicYearTo) }}" data-year-picker-input data-year-picker-role="to" readonly required autocomplete="off">
                                            <button type="button" class="academic-year-picker-open" data-year-picker-open aria-label="Choose ending year" aria-haspopup="dialog" aria-expanded="false"><x-outline-icon name="calendar" /></button>
                                            <div class="academic-year-picker-popover" data-year-picker-popover role="dialog" aria-label="Choose ending year" hidden>
                                                <div class="academic-year-picker-head"><button type="button" class="academic-year-picker-nav" data-year-picker-prev aria-label="Previous decade">&lt;</button><strong data-year-picker-period></strong><button type="button" class="academic-year-picker-nav" data-year-picker-next aria-label="Next decade">&gt;</button></div>
                                                <div class="academic-year-picker-grid" data-year-picker-grid></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="school-year-reminder-card">
                                    <div class="school-year-reminder-top">
                                        <span class="school-year-reminder-icon" aria-hidden="true"><x-outline-icon name="bell" /></span>
                                        <span class="school-year-reminder-divider" aria-hidden="true"></span>
                                        <div class="school-year-reminder-copy">
                                            <strong>Automatic Admin Reminder</strong>
                                            <span>Notify the admin when the reminder date arrives.</span>
                                        </div>
                                        <input type="hidden" name="school_year_reminder_enabled" value="0">
                                        <label class="switch preferences-switch-row school-year-reminder-toggle" for="school_year_reminder_enabled">
                                            <input type="checkbox" id="school_year_reminder_enabled" name="school_year_reminder_enabled" value="1" {{ (bool) old('school_year_reminder_enabled', $schoolYearReminderEnabled) ? 'checked' : '' }}>
                                            <span class="slider" aria-hidden="true"></span>
                                            <span class="preferences-switch-label is-on">Enabled</span>
                                            <span class="preferences-switch-label is-off">Disabled</span>
                                        </label>
                                    </div>
                                    <div class="school-year-reminder-date">
                                        <label class="school-year-reminder-date-label" for="school_year_reminder_date"><x-outline-icon name="calendar" /> Reminder Date</label>
                                        <input id="school_year_reminder_date" name="school_year_reminder_date" type="date" value="{{ old('school_year_reminder_date', $schoolYearReminderDate) }}" {{ $schoolYearReminderEnabled ? 'required' : 'disabled' }}>
                                    </div>
                                    <p class="school-year-reminder-note"><x-outline-icon name="information-circle" /> The next reminder is automatically scheduled 10 months after confirming or updating the current school year.</p>
                                </div>
                            </div>
                        </div>
                    </section>
                    <section class="preferences-category preferences-category--student-reminders" aria-labelledby="studentReminderHeading">
                        <div class="preferences-settings-shell-header">
                            <span class="preferences-settings-shell-icon" aria-hidden="true"><x-outline-icon name="clock" /></span>
                            <div class="preferences-settings-shell-title">
                                <h3 id="studentReminderHeading">Student Reminders</h3>
                                <p>Set clinic-wide reminder timing. Students manage their own email preferences.</p>
                            </div>
                            <span class="preferences-settings-shell-badge">Clinic-wide</span>
                        </div>
                        <div class="preferences-settings-shell-body">
                        <div class="settings-form-grid preferences-general-grid preferences-student-grid">
                        <div class="settings-field">
                            <label for="appointment_reminder_hours">Appointment Reminder</label>
                            <select id="appointment_reminder_hours" name="appointment_reminder_hours" required>
                                @foreach($reminderOptions as $hours => $label)
                                    <option value="{{ $hours }}" {{ (int) old('appointment_reminder_hours', $currentReminderHours) === $hours ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="settings-field">
                            <label for="pending_compliance_reminder_days">Pending Compliance Reminder</label>
                            <select id="pending_compliance_reminder_days" name="pending_compliance_reminder_days" required>
                                @foreach($complianceReminderOptions as $days => $label)
                                    <option value="{{ $days }}" {{ (int) old('pending_compliance_reminder_days', $currentComplianceReminderDays) === $days ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="settings-field">
                            <label for="pending_compliance_reminder_max_count">Maximum Compliance Reminders</label>
                            <select id="pending_compliance_reminder_max_count" name="pending_compliance_reminder_max_count" required>
                                @foreach([1, 2, 3, 5, 7, 10] as $count)
                                    <option value="{{ $count }}" {{ $currentComplianceReminderMax === $count ? 'selected' : '' }}>{{ $count }} reminder{{ $count === 1 ? '' : 's' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="settings-field">
                            <label for="notification_quiet_hours_enabled">Notification Quiet Hours</label>
                            <input type="hidden" name="notification_quiet_hours_enabled" value="0">
                            <label class="switch preferences-switch-row" for="notification_quiet_hours_enabled">
                                <input type="checkbox" id="notification_quiet_hours_enabled" name="notification_quiet_hours_enabled" value="1" {{ $quietHoursEnabled ? 'checked' : '' }}>
                                <span class="slider" aria-hidden="true"></span>
                                <span class="preferences-switch-label is-on">Enabled</span>
                                <span class="preferences-switch-label is-off">Disabled</span>
                            </label>
                        </div>
                        <div class="settings-field">
                            <label for="notification_quiet_hours_start">Quiet Hours Start</label>
                            <input id="notification_quiet_hours_start" name="notification_quiet_hours_start" type="time" value="{{ $quietHoursStart }}" required>
                        </div>
                        <div class="settings-field">
                            <label for="notification_quiet_hours_end">Quiet Hours End</label>
                            <input id="notification_quiet_hours_end" name="notification_quiet_hours_end" type="time" value="{{ $quietHoursEnd }}" required>
                        </div>
                        </div>
                        </div>
                    </section>

                </div>
            </form>
        </div>
    </section>

    <div class="preferences-action-grid">
    @include('admin.partials.student-health-request-settings')

    <section class="settings-panel preferences-closure-card">
        <div class="settings-panel-head preferences-settings-shell-header">
            <span class="preferences-settings-shell-icon" aria-hidden="true"><x-outline-icon name="calendar" /></span>
            <div class="preferences-settings-shell-title">
                <h3>Temporary Clinic Closure</h3>
                <p>Manage clinic availability during temporary closures.</p>
            </div>
            <span class="preferences-settings-shell-badge preferences-closure-status {{ $closureEnabled ? 'is-closed' : '' }}">{{ $closureEnabled ? 'Temporarily Closed' : 'Available' }}</span>
        </div>
        <div class="preferences-closure-body preferences-settings-shell-body">
            <div class="preferences-closure-message {{ $closureEnabled ? 'is-closed' : '' }}">
                <x-outline-icon name="check" />
                <span>{{ $closureEnabled ? ($settings->clinic_closure_message ?: 'A temporary clinic closure is scheduled.') : 'The clinic is currently operating normally. No temporary closure is scheduled.' }}</span>
            </div>
            <button type="button" class="preferences-closure-open" data-preferences-modal-open="#temporaryClosureModal">
                <x-outline-icon name="calendar" /> {{ $closureEnabled ? 'Edit Temporary Closure' : 'Set Temporary Closure' }}
            </button>
        </div>
    </section>

    </div>
    <div class="preferences-modal" id="temporaryClosureModal" hidden>
        <section class="preferences-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="temporaryClosureTitle">
            <div class="preferences-modal-header">
                <x-outline-icon name="calendar" />
                <div>
                    <h3 id="temporaryClosureTitle">Temporary Clinic Closure</h3>
                    <p>Set the clinic closure schedule and the message shown to users.</p>
                </div>
                <button type="button" class="preferences-modal-close" data-preferences-modal-close aria-label="Close temporary closure modal"><x-outline-icon name="x-mark" /></button>
            </div>
            <form id="temporaryClosureForm" action="{{ route('admin.settings.update') }}" method="POST">
                @csrf
                @method('PUT')
                <input type="hidden" name="preferences_form" value="1">
                <input type="hidden" name="closure_form" value="1">
                <input type="hidden" name="admin_appointment_email_alerts" value="{{ $adminAppointmentAlertsEnabled ? '1' : '0' }}">
                <input type="hidden" name="appointment_reminder_hours" value="{{ $currentReminderHours }}">
                <input type="hidden" name="pending_compliance_reminder_days" value="{{ $currentComplianceReminderDays }}">
                <input type="hidden" name="pending_compliance_reminder_max_count" value="{{ $currentComplianceReminderMax }}">
                <input type="hidden" name="notification_quiet_hours_enabled" value="{{ $quietHoursEnabled ? '1' : '0' }}">
                <input type="hidden" name="notification_quiet_hours_start" value="{{ $quietHoursStart }}">
                <input type="hidden" name="notification_quiet_hours_end" value="{{ $quietHoursEnd }}">
                <div class="preferences-modal-body">
                    <div class="preferences-preset-row" aria-label="Closure presets">
                        <button type="button" data-closure-preset="staff-meeting">Staff meeting - 2 hours</button>
                        <button type="button" data-closure-preset="early-closure">Early closure - today</button>
                        <button type="button" data-closure-preset="emergency">Emergency - 4 hours</button>
                        <button type="button" data-closure-preset="clear">Clear</button>
                    </div>
                    <div class="preferences-modal-grid">
                        <div class="preferences-modal-field full">
                            <label for="modal_clinic_closure_enabled">Closure Status</label>
                            <select id="modal_clinic_closure_enabled" name="clinic_closure_enabled" required>
                                <option value="0" {{ !$closureEnabled ? 'selected' : '' }}>Available</option>
                                <option value="1" {{ $closureEnabled ? 'selected' : '' }}>Temporarily Closed</option>
                            </select>
                        </div>
                        <div class="preferences-modal-field">
                            <label for="modal_clinic_closure_starts_at">Closure Starts</label>
                            <input id="modal_clinic_closure_starts_at" name="clinic_closure_starts_at" type="datetime-local" value="{{ $closureStartsValue }}">
                        </div>
                        <div class="preferences-modal-field">
                            <label for="modal_clinic_closure_ends_at">Closure Ends</label>
                            <input id="modal_clinic_closure_ends_at" name="clinic_closure_ends_at" type="datetime-local" value="{{ $closureEndsValue }}">
                        </div>
                        <div class="preferences-modal-field full">
                            <label for="modal_clinic_closure_reason">Closure Reason</label>
                            <select id="modal_clinic_closure_reason" name="clinic_closure_reason">
                                @foreach(['Regular Holiday', 'Staff Meeting', 'Official Clinic Activity', 'Emergency', 'Early Closure', 'Other'] as $reason)
                                    <option value="{{ $reason }}" {{ $settings->clinic_closure_reason === $reason ? 'selected' : '' }}>{{ $reason }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="preferences-modal-field full">
                            <label for="modal_clinic_closure_message">Closure Message</label>
                            <textarea id="modal_clinic_closure_message" name="clinic_closure_message" maxlength="500">{{ $settings->clinic_closure_message }}</textarea>
                        </div>
                    </div>
                </div>
                <div class="preferences-modal-footer">
                    <button type="button" class="settings-cancel-btn" data-preferences-modal-cancel>Cancel</button>
                    <button type="submit" class="settings-save-btn"><x-outline-icon name="check" /> Save Closure</button>
                </div>
            </form>
        </section>
    </div>
</div>
@include('admin.partials.settings-edit-script')
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded', function () {
    const generalPreferencesForm = document.querySelector('#systemPreferencesForm');
    const closurePreferencesForm = document.querySelector('#temporaryClosureForm');
    const schoolYearReminderEnabledInput = generalPreferencesForm?.querySelector('#school_year_reminder_enabled');
    const schoolYearReminderDateInput = generalPreferencesForm?.querySelector('#school_year_reminder_date');
    const autosaveStatus = document.querySelector('[data-preferences-autosave-status]');
    const lastSaved = document.querySelector('[data-preferences-last-saved]');
    const pendingStorageKey = 'pup-clinic-workflow-preferences-pending-{{ auth()->id() }}';
    let autosaveTimer = null;
    let autosaveRunning = false;
    let autosaveQueued = false;
    let autosaveStatusTimer = null;

    document.querySelectorAll('.preferences-modal').forEach(function (modal) {
        document.body.appendChild(modal);
    });

    function preferenceValue(name) {
        const field = generalPreferencesForm?.querySelector(`[name="${name}"]:not([type="hidden"])`);
        if (!field) return '';
        return field.type === 'checkbox' ? (field.checked ? '1' : '0') : field.value;
    }

    function syncClosurePreferences() {
        if (!closurePreferencesForm) return;
        [
            'admin_appointment_email_alerts',
            'appointment_reminder_hours',
            'pending_compliance_reminder_days', 'pending_compliance_reminder_max_count',
            'notification_quiet_hours_enabled', 'notification_quiet_hours_start',
            'notification_quiet_hours_end'
        ].forEach(function (name) {
            const preservedField = closurePreferencesForm.querySelector(`[name="${name}"]`);
            if (preservedField) preservedField.value = preferenceValue(name);
        });
    }

    function preferenceSnapshot() {
        const snapshot = {};
        if (!generalPreferencesForm) return snapshot;
        generalPreferencesForm.querySelectorAll('input[type="checkbox"], select, input[type="time"], input[type="date"], input[data-year-picker-input]').forEach(function (field) {
            snapshot[field.name] = field.type === 'checkbox' ? field.checked : field.value;
        });
        return snapshot;
    }

    function storePendingPreferences() {
        try {
            window.localStorage.setItem(pendingStorageKey, JSON.stringify(preferenceSnapshot()));
        } catch (error) {
            // Auto-save still works when local storage is unavailable.
        }
    }

    function restorePendingPreferences() {
        if (!generalPreferencesForm) return false;
        let snapshot = null;
        try {
            snapshot = JSON.parse(window.localStorage.getItem(pendingStorageKey) || 'null');
        } catch (error) {
            snapshot = null;
        }
        if (!snapshot || typeof snapshot !== 'object') return false;

        Object.entries(snapshot).forEach(function ([name, value]) {
            const field = generalPreferencesForm.querySelector(`[name="${name}"]:not([type="hidden"])`);
            if (!field) return;
            if (field.type === 'checkbox') field.checked = Boolean(value);
            else field.value = value;
        });
        return true;
    }

    function syncSchoolYearReminderControls() {
        if (!schoolYearReminderEnabledInput || !schoolYearReminderDateInput) return;
        schoolYearReminderDateInput.disabled = !schoolYearReminderEnabledInput.checked;
        schoolYearReminderDateInput.required = schoolYearReminderEnabledInput.checked;
    }

    syncSchoolYearReminderControls();


    const academicYearFromInput = generalPreferencesForm?.querySelector('[data-year-picker-role="from"]');
    const academicYearToInput = generalPreferencesForm?.querySelector('[data-year-picker-role="to"]');
    const academicYearPickers = [];

    function syncAcademicYearPair(changedInput) {
        if (!academicYearFromInput || !academicYearToInput || !changedInput) return;
        const selectedYear = Number(changedInput.value);
        if (!Number.isInteger(selectedYear)) return;

        if (changedInput === academicYearToInput) {
            academicYearFromInput.value = String(selectedYear - 1);
        } else {
            academicYearToInput.value = String(selectedYear + 1);
        }
    }

    function closeAcademicYearPickers() {
        academicYearPickers.forEach(function (picker) {
            picker.popover.hidden = true;
            picker.trigger.setAttribute('aria-expanded', 'false');
        });
    }

    function renderAcademicYearPicker(picker) {
        const selectedYear = Number(picker.input.value);
        const decadeStart = picker.decadeStart ?? Math.floor(selectedYear / 10) * 10;
        picker.decadeStart = decadeStart;
        picker.period.textContent = `${decadeStart}-${decadeStart + 9}`;
        picker.grid.replaceChildren();
        picker.prev.disabled = decadeStart <= 1950;
        picker.next.disabled = decadeStart >= 2090;

        for (let year = decadeStart; year < decadeStart + 10; year++) {
            const option = document.createElement('button');
            option.type = 'button';
            option.className = 'academic-year-option';
            option.textContent = String(year);
            option.setAttribute('aria-pressed', String(year === selectedYear));
            option.disabled = year < picker.minYear || year > picker.maxYear;
            option.addEventListener('click', function () {
                picker.input.value = String(year);
                picker.decadeStart = Math.floor(year / 10) * 10;
                syncAcademicYearPair(picker.input);
                academicYearPickers.forEach(function (yearPicker) {
                    yearPicker.decadeStart = Math.floor(Number(yearPicker.input.value) / 10) * 10;
                    renderAcademicYearPicker(yearPicker);
                });
                closeAcademicYearPickers();
                picker.input.dispatchEvent(new Event('change', { bubbles: true }));
                const pairedInput = picker.input === academicYearFromInput ? academicYearToInput : academicYearFromInput;
                pairedInput?.dispatchEvent(new Event('change', { bubbles: true }));
                picker.trigger.focus();
            });
            picker.grid.appendChild(option);
        }
    }

    function openAcademicYearPicker(picker) {
        closeAcademicYearPickers();
        picker.decadeStart = Math.floor(Number(picker.input.value) / 10) * 10;
        renderAcademicYearPicker(picker);
        picker.popover.hidden = false;
        picker.trigger.setAttribute('aria-expanded', 'true');
        const triggerRect = picker.trigger.getBoundingClientRect();
        const popoverRect = picker.popover.getBoundingClientRect();
        const left = Math.max(12, Math.min(triggerRect.left, window.innerWidth - popoverRect.width - 12));
        const belowTop = triggerRect.bottom + 6;
        const top = belowTop + popoverRect.height <= window.innerHeight - 12
            ? belowTop
            : Math.max(12, triggerRect.top - popoverRect.height - 6);
        picker.popover.style.left = `${left}px`;
        picker.popover.style.top = `${top}px`;
    }

    generalPreferencesForm?.querySelectorAll('[data-year-picker]').forEach(function (wrapper) {
        const input = wrapper.querySelector('[data-year-picker-input]');
        const trigger = wrapper.querySelector('[data-year-picker-open]');
        const popover = wrapper.querySelector('[data-year-picker-popover]');
        if (!input || !trigger || !popover) return;

        const picker = {
            wrapper,
            input,
            trigger,
            popover,
            period: popover.querySelector('[data-year-picker-period]'),
            grid: popover.querySelector('[data-year-picker-grid]'),
            prev: popover.querySelector('[data-year-picker-prev]'),
            next: popover.querySelector('[data-year-picker-next]'),
            minYear: input.dataset.yearPickerRole === 'to' ? 1951 : 1950,
            maxYear: input.dataset.yearPickerRole === 'to' ? 2100 : 2099,
        };

        document.body.appendChild(popover);
        picker.prev.addEventListener('click', function () {
            picker.decadeStart = Math.max(1950, picker.decadeStart - 10);
            renderAcademicYearPicker(picker);
        });
        picker.next.addEventListener('click', function () {
            picker.decadeStart = Math.min(2090, picker.decadeStart + 10);
            renderAcademicYearPicker(picker);
        });
        trigger.addEventListener('click', function () { openAcademicYearPicker(picker); });
        input.addEventListener('click', function () { openAcademicYearPicker(picker); });
        academicYearPickers.push(picker);
    });

    document.addEventListener('pointerdown', function (event) {
        const insidePicker = academicYearPickers.some(function (picker) {
            return picker.wrapper.contains(event.target) || picker.popover.contains(event.target);
        });
        if (!insidePicker) closeAcademicYearPickers();
    }, true);
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        const openPicker = academicYearPickers.find(picker => !picker.popover.hidden);
        if (!openPicker) return;
        closeAcademicYearPickers();
        openPicker.trigger.focus();
    });
    window.addEventListener('resize', closeAcademicYearPickers);
    window.addEventListener('scroll', closeAcademicYearPickers, true);

    function delay(milliseconds) {
        return new Promise(function (resolve) { window.setTimeout(resolve, milliseconds); });
    }

    async function postPreferencesWithRetry(formData) {
        let lastError = null;
        for (let attempt = 1; attempt <= 3; attempt++) {
            try {
                const response = await fetch(generalPreferencesForm.action, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                if (!response.ok) {
                    const validation = response.status >= 400 && response.status < 500;
                    throw Object.assign(new Error('Unable to save preferences.'), { retryable: !validation });
                }
                return await response.json();
            } catch (error) {
                lastError = error;
                if (error.retryable === false || attempt === 3) break;
                showAutosaveStatus(`Connection interrupted. Retrying ${attempt}/3...`, 'saving');
                await delay(500 * (2 ** (attempt - 1)));
            }
        }
        throw lastError || new Error('Unable to save preferences.');
    }

    async function saveAdminAppointmentAlert() {
        const alertField = generalPreferencesForm?.querySelector('#admin_appointment_email_alerts');
        const tokenField = generalPreferencesForm?.querySelector('[name="_token"]');
        if (!alertField || !tokenField) return;

        const formData = new FormData();
        formData.append('_token', tokenField.value);
        formData.append('_method', 'PUT');
        formData.append('admin_appointment_alert_only', '1');
        formData.append('admin_appointment_email_alerts', alertField.checked ? '1' : '0');
        showAutosaveStatus('Saving admin alert...', 'saving');

        try {
            const response = await fetch(generalPreferencesForm.action, {
                method: 'POST',
                body: formData,
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            if (!response.ok) throw new Error('Unable to save admin alert.');
            await response.json();
            showAutosaveStatus('Admin alert saved', 'saved');
        } catch (error) {
            showAutosaveStatus('Admin alert not saved', 'error');
        }
    }

    function showAutosaveStatus(message, state) {
        if (!autosaveStatus) return;
        window.clearTimeout(autosaveStatusTimer);
        autosaveStatus.textContent = message;
        autosaveStatus.className = `preferences-autosave-status ${state ? `is-${state}` : ''}`.trim();
        if (state === 'saved') {
            autosaveStatusTimer = window.setTimeout(function () {
                autosaveStatus.textContent = '';
                autosaveStatus.className = 'preferences-autosave-status';
            }, 1800);
        }
    }

    async function saveGeneralPreferences() {
        if (!generalPreferencesForm) return;
        if (autosaveRunning) {
            autosaveQueued = true;
            return;
        }

        autosaveRunning = true;
        showAutosaveStatus('Saving...', 'saving');

        do {
            autosaveQueued = false;
            syncClosurePreferences();

            try {
                const result = await postPreferencesWithRetry(new FormData(generalPreferencesForm));
                window.localStorage.removeItem(pendingStorageKey);
                if (lastSaved && result.saved_at_label) {
                    lastSaved.textContent = `Last saved ${result.saved_at_label} by ${result.saved_by || 'Administrator'}`;
                }
                if (schoolYearReminderDateInput && result.school_year_reminder_date) {
                    schoolYearReminderDateInput.value = result.school_year_reminder_date;
                }
                if (!autosaveQueued) showAutosaveStatus('Saved', 'saved');
            } catch (error) {
                autosaveQueued = false;
                showAutosaveStatus('Not saved - changes will retry after reconnection', 'error');
            }
        } while (autosaveQueued);

        autosaveRunning = false;
    }

    generalPreferencesForm?.addEventListener('change', function (event) {
        if (!event.target.matches('input[type="checkbox"], select, input[type="date"], input[data-year-picker-input]')) return;

        if (event.target === schoolYearReminderEnabledInput) syncSchoolYearReminderControls();

        if (event.target.id === 'admin_appointment_email_alerts') {
            window.clearTimeout(autosaveTimer);
            storePendingPreferences();
            saveAdminAppointmentAlert();
            return;
        }

        storePendingPreferences();
        syncClosurePreferences();
        window.clearTimeout(autosaveTimer);
        autosaveTimer = window.setTimeout(saveGeneralPreferences, 180);
    });

    generalPreferencesForm?.addEventListener('input', function (event) {
        if (!event.target.matches('input[type="time"]')) return;
        storePendingPreferences();
        syncClosurePreferences();
        window.clearTimeout(autosaveTimer);
        autosaveTimer = window.setTimeout(saveGeneralPreferences, 500);
    });

    window.addEventListener('online', function () {
        if (window.localStorage.getItem(pendingStorageKey)) saveGeneralPreferences();
    });

    if (restorePendingPreferences()) {
        syncAcademicYearPair(academicYearFromInput);
        syncSchoolYearReminderControls();
        syncClosurePreferences();
        window.setTimeout(saveGeneralPreferences, 250);
    }

    function toLocalDateTimeValue(date) {
        const pad = value => String(value).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
    }

    document.querySelectorAll('[data-closure-preset]').forEach(function (button) {
        button.addEventListener('click', function () {
            const preset = button.dataset.closurePreset;
            const status = document.querySelector('#modal_clinic_closure_enabled');
            const starts = document.querySelector('#modal_clinic_closure_starts_at');
            const ends = document.querySelector('#modal_clinic_closure_ends_at');
            const reason = document.querySelector('#modal_clinic_closure_reason');
            const message = document.querySelector('#modal_clinic_closure_message');
            if (!status || !starts || !ends || !reason || !message) return;

            if (preset === 'clear') {
                status.value = '0';
                starts.value = '';
                ends.value = '';
                message.value = '';
                return;
            }

            const start = new Date();
            start.setSeconds(0, 0);
            const end = new Date(start);
            status.value = '1';
            if (preset === 'staff-meeting') {
                end.setHours(end.getHours() + 2);
                reason.value = 'Staff Meeting';
                message.value = 'The clinic is temporarily closed for an official staff meeting. Services will resume after the scheduled closure.';
            } else if (preset === 'early-closure') {
                end.setHours(23, 59, 0, 0);
                reason.value = 'Early Closure';
                message.value = 'The clinic is closing early today. Please schedule your visit after the clinic reopens.';
            } else {
                end.setHours(end.getHours() + 4);
                reason.value = 'Emergency';
                message.value = 'The clinic is temporarily closed due to an emergency. Please check back after the scheduled reopening time.';
            }
            starts.value = toLocalDateTimeValue(start);
            ends.value = toLocalDateTimeValue(end);
        });
    });

    const quietHoursToggle = document.getElementById('notification_quiet_hours_enabled');
    function syncQuietHoursControls() {
        ['notification_quiet_hours_start', 'notification_quiet_hours_end'].forEach(function (id) {
            const input = document.getElementById(id);
            if (!input) return;
            input.readOnly = !quietHoursToggle.checked;
            input.setAttribute('aria-disabled', String(!quietHoursToggle.checked));
            input.closest('.settings-field')?.classList.toggle('is-quiet-inactive', !quietHoursToggle.checked);
        });
    }
    quietHoursToggle?.addEventListener('change', syncQuietHoursControls);
    if (quietHoursToggle) syncQuietHoursControls();
    generalPreferencesForm?.addEventListener('reset', function () { window.setTimeout(syncQuietHoursControls, 0); });

    document.querySelectorAll('[data-preferences-modal-open]').forEach(function (button) {
        button.addEventListener('click', function () {
            const modal = document.querySelector(button.dataset.preferencesModalOpen);
            if (!modal) return;
            modal.hidden = false;
            document.body.classList.add('modal-open');
            modal.querySelector('select, input, textarea')?.focus();
        });
    });

    document.querySelectorAll('.preferences-modal [data-preferences-modal-close], .preferences-modal [data-preferences-modal-cancel]').forEach(function (button) {
        button.addEventListener('click', function () {
            const modal = button.closest('.preferences-modal');
            if (!modal) return;
            if (button.hasAttribute('data-preferences-modal-cancel')) modal.querySelector('form')?.reset();
            modal.hidden = true;
            document.body.classList.remove('modal-open');
        });
    });

    document.querySelectorAll('.preferences-modal').forEach(function (modal) {
        modal.addEventListener('click', function (event) {
            if (event.target === modal) {
                modal.hidden = true;
                document.body.classList.remove('modal-open');
            }
        });
    });
});
</script>
@endsection
