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

    @if($emergencyAccount)
        <section class="personal-info-section">
            <div class="personal-section-heading"><x-outline-icon name="shield-check" /><span>Emergency Account Password</span></div>
            <p>Request developer approval before changing the password for {{ $emergencyAccount->email }}.</p>
            @if($emergencyPasswordRequest?->status === 'pending')
                <p>Your password-change request is pending developer approval.</p>
            @elseif($emergencyPasswordRequest?->status === 'approved' && $emergencyPasswordRequest->expires_at?->isFuture())
                <p>Approved until {{ $emergencyPasswordRequest->expires_at->format('M d, Y g:i A') }}. Verify your emergency email to set a new password.</p>
                <form method="POST" action="{{ route('admin.emergency-password.otp') }}">
                    @csrf
                    <button type="submit" class="settings-save-btn">Send Email OTP</button>
                </form>
                <form method="POST" action="{{ route('admin.emergency-password.update') }}" class="personal-fields-grid basic" autocomplete="off">
                    @csrf
                    @method('PUT')
                    <div class="personal-field"><label for="emergency_current_password">Current password</label><input id="emergency_current_password" name="current_password" type="password" required></div>
                    <div class="personal-field"><label for="emergency_new_password">New password</label><input id="emergency_new_password" name="password" type="password" minlength="12" required></div>
                    <div class="personal-field"><label for="emergency_confirm_password">Confirm new password</label><input id="emergency_confirm_password" name="password_confirmation" type="password" minlength="12" required></div>
                    <div class="personal-field"><label for="emergency_change_otp">Email OTP</label><input id="emergency_change_otp" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></div>
                    <div><button type="submit" class="settings-save-btn">Change Emergency Password</button></div>
                </form>
            @else
                <form method="POST" action="{{ route('admin.emergency-password.request') }}">
                    @csrf
                    <button type="submit" class="settings-save-btn">Request Password Change</button>
                </form>
            @endif
        </section>
    @endif

    <div class="personal-note"><x-outline-icon name="information-circle" /> <span>Keep your personal information up to date to ensure accurate and secure communication within the clinic management system.</span></div>
</div>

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
