@extends('layouts.admin')
@section('title', 'Patient Intake')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/private-document-thumbnail.css') }}">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .notification-toast {
        position: fixed; top: 25px; right: 25px;
        background: linear-gradient(135deg, #15803d, #166534); color: #ffffff; padding: 15px 20px;
        border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.15);
        z-index: 10000; display: flex; align-items: center;
        justify-content: space-between; min-width: 380px;
        gap: 16px;
        animation: slideInRight 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    }
    .toast-copy {
        display: flex;
        align-items: center;
        gap: 12px;
        color: #ffffff;
    }
    .toast-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 48px;
        height: 28px;
        padding: 0 10px;
        border-radius: 999px;
        background: rgba(255,255,255,0.18);
        border: 1px solid rgba(255,255,255,0.28);
        color: #ffffff;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        flex-shrink: 0;
    }
    .toast-title {
        display: block;
        font-size: 14px;
        font-weight: 800;
        color: #ffffff;
        line-height: 1.2;
    }
    .toast-subtitle {
        display: block;
        font-size: 11px;
        opacity: 0.95;
        color: rgba(255,255,255,0.92);
        margin-top: 2px;
    }
    .btn-toast-action {
        background: rgba(255,255,255,0.25); border: 1px solid rgba(255,255,255,0.4);
        color: #ffffff; padding: 6px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;
        flex-shrink: 0;
    }

    .mode-header {
        padding: 22px 24px; color: white; display: flex; align-items: center;
        justify-content: center; gap: 12px; border-radius: 12px 12px 0 0;
        margin: -25px -25px 25px -25px;
        transition: background 0.4s ease;
    }
    .bg-scan { background: linear-gradient(135deg, #7f1d1d, #991b1b 55%, #b91c1c); }
    .bg-register { background: linear-gradient(135deg, #1e293b, #334155 58%, #475569); }

    .mode-header-badge {
        width: 46px;
        height: 46px;
        border-radius: 14px;
        background: rgba(255,255,255,0.16);
        border: 1px solid rgba(255,255,255,0.2);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: 0.08em;
    }

    .mode-header-copy {
        text-align: left;
    }

    .mode-header-copy h3 {
        color: #ffffff;
    }

    .mode-header-copy p {
        margin: 4px 0 0;
        font-size: 12px;
        color: rgba(255, 255, 255, 0.96);
        opacity: 1;
        line-height: 1.45;
        letter-spacing: 0.01em;
    }

    #dynamicHeader #headerTitle,
    #dynamicHeader #headerSubtitle {
        color: #ffffff;
    }

    .scanner-box {
        width: 100% !important; max-width: 480px; aspect-ratio: 16 / 9;
        margin: 0 auto; background: radial-gradient(circle at top, #1f2937 0%, #0f172a 58%, #020617 100%);
        border: 2px solid #cbd5e1;
        border-radius: 16px; overflow: hidden; position: relative;
        box-shadow: inset 0 0 0 1px rgba(255,255,255,0.04), 0 20px 40px rgba(15, 23, 42, 0.18);
    }
    .scanner-box video { object-fit: cover !important; }
    .scanner-box::before {
        content: '';
        position: absolute;
        inset: 16px;
        border: 1px dashed rgba(255,255,255,0.18);
        border-radius: 12px;
        pointer-events: none;
        z-index: 2;
    }

    .scan-stage {
        transform-style: preserve-3d;
        transform-origin: center;
        transition: transform 0.55s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.25s ease;
    }

    .scan-stage.is-flipping {
        transform: rotateY(180deg) scale(0.98);
        opacity: 0.82;
    }

    .scan-line-overlay {
        position: absolute;
        left: 8%;
        width: 84%;
        height: 4px;
        border-radius: 999px;
        background: linear-gradient(90deg, rgba(16,185,129,0) 0%, rgba(52,211,153,0.95) 20%, rgba(167,243,208,1) 50%, rgba(52,211,153,0.95) 80%, rgba(16,185,129,0) 100%);
        z-index: 10;
        box-shadow: 0 0 14px rgba(110, 231, 183, 0.95), 0 0 28px rgba(16, 185, 129, 0.45);
        animation: scan-animation 2.1s cubic-bezier(0.4, 0, 0.2, 1) infinite;
    }
    .scan-line-overlay::after {
        content: '';
        position: absolute;
        left: 0;
        right: 0;
        top: -22px;
        height: 48px;
        background: linear-gradient(180deg, rgba(16,185,129,0) 0%, rgba(52,211,153,0.16) 45%, rgba(16,185,129,0) 100%);
        filter: blur(4px);
        pointer-events: none;
    }

    .form-control { display: block; width: 100%; padding: 12px; border: 1px solid #cbd5e1; border-radius: 8px; margin-bottom: 10px; }
    
    /* Password Toggle Styling Fix */
    .password-wrapper { position: relative; width: 100%; margin-bottom: 10px; }
    .password-wrapper .form-control { margin-bottom: 0; padding-right: 45px; }
    .password-toggle {
        position: absolute; right: 15px; top: 50%;
        transform: translateY(-50%);
        color: #64748b; cursor: pointer; z-index: 10;
        font-size: 1.1rem;
    }

    #scan-loading {
        display: none; position: absolute; inset: 0;
        background: rgba(255, 255, 255, 0.9); z-index: 20;
        flex-direction: column; justify-content: center; align-items: center;
        border-radius: 12px;
    }
    .spinner {
        width: 40px; height: 40px; border: 4px solid #f3f3f3;
        border-top: 4px solid #8B0000; border-radius: 50%;
        animation: spin 1s linear infinite;
    }

    .scan-method-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 18px;
        padding: 14px 16px;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        background: linear-gradient(135deg, #fffaf9, #f8fafc);
        box-shadow: 0 10px 24px rgba(15, 23, 42, 0.04);
    }

    .scan-method-title {
        margin: 0;
        font-size: 15px;
        font-weight: 800;
        color: #0f172a;
    }

    .scan-method-note {
        margin: 4px 0 0;
        font-size: 12px;
        color: #64748b;
        line-height: 1.5;
    }

    .btn-scan-switch {
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        border-radius: 999px;
        padding: 10px 14px;
        font-size: 12px;
        font-weight: 800;
        cursor: pointer;
        white-space: nowrap;
        box-shadow: 0 6px 14px rgba(15, 23, 42, 0.06);
    }

    .walkin-strip-card {
        position: relative;
        overflow: hidden;
    }

    .patient-intake-entry-shell {
        margin-top: 8px !important;
    }

    body:has(.patient-intake-entry-shell) .main {
        background:
            linear-gradient(180deg, rgba(255, 255, 255, 0.84), rgba(255, 255, 255, 0.84)),
            url('{{ asset("images/admin-bg-light.png") }}?v={{ is_file(public_path("images/admin-bg-light.png")) ? md5_file(public_path("images/admin-bg-light.png")) : "missing" }}') center center / 100% 100% no-repeat fixed !important;
    }

    html[data-theme="dark"] body:has(.patient-intake-entry-shell) .main {
        background:
            linear-gradient(180deg, rgba(42, 14, 22, 0.78), rgba(42, 14, 22, 0.78)),
            url('{{ asset("images/admin-bg-dark.png") }}?v={{ is_file(public_path("images/admin-bg-dark.png")) ? md5_file(public_path("images/admin-bg-dark.png")) : "missing" }}') center center / 100% 100% no-repeat fixed !important;
    }

    .walkin-strip-card::before {
        content: "";
        position: absolute;
        top: 0;
        left: 14px;
        right: 14px;
        height: 5px;
        background: #70131B;
        border-radius: 999px;
        pointer-events: none;
        z-index: 2;
    }

    .scan-method-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-top: 10px;
        padding: 6px 10px;
        border-radius: 999px;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        color: #9a3412;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }

    .intake-heading-kicker {
        margin: 0 0 8px;
        font-size: 16px;
        font-weight: 800;
        letter-spacing: 1px;
        color: #8b0000;
        text-transform: uppercase;
    }

    .intake-heading-title {
        margin: 0;
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
    }

    .intake-heading-copy {
        margin: 10px 0 0;
        color: #475569;
        max-width: 680px;
    }

    .intake-options-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 16px;
        margin-top: 24px;
    }

    .intake-option-link {
        text-decoration: none;
        color: inherit;
    }

    .intake-option-card {
        position: relative;
        height: 100%;
        min-height: 314px;
        padding: 20px;
        border-radius: 16px;
        border: 1px solid rgba(112, 19, 27, 0.46);
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
        box-shadow:
            inset 0 -3px 0 rgba(250, 204, 21, 0.72),
            0 10px 24px rgba(112, 19, 27, 0.18);
        overflow: hidden;
        transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease, color .2s ease;
    }

    .intake-option-card:hover {
        background: #facc15 !important;
        background-image: none !important;
        color: #111111 !important;
        transform: translateY(-8px);
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.12),
            0 20px 30px rgba(139, 0, 0, 0.22);
        border-color: #facc15;
    }

    .intake-option-card:hover .intake-option-chip svg,
    .intake-option-card:hover .intake-option-icon-wrap svg {
        stroke: #ffffff;
        color: #ffffff;
    }

    .intake-option-card::before {
        content: "";
        position: absolute;
        inset: 0;
        pointer-events: none;
        background: linear-gradient(180deg, rgba(255,255,255,0.08) 0%, rgba(255,255,255,0) 38%);
        z-index: 0;
    }

    .intake-option-card::after {
        content: "";
        position: absolute;
        top: -38%;
        bottom: -38%;
        left: -135%;
        width: 34%;
        opacity: 0;
        background: linear-gradient(105deg, rgba(255, 255, 255, 0) 0%, rgba(255, 246, 184, 0.18) 42%, rgba(255, 246, 184, 0.54) 50%, rgba(255, 246, 184, 0.18) 58%, rgba(255, 255, 255, 0) 100%);
        transform: translateX(0) skewX(-18deg);
        pointer-events: none;
        z-index: 0;
    }

    .intake-option-card:hover::after {
        animation: intakeSweep .92s ease both;
    }

    @keyframes intakeSweep {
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

    .intake-option-card:hover .intake-option-title,
    .intake-option-card:hover .intake-option-copy {
        color: #70131B !important;
    }

    .intake-option-card:hover .intake-option-chip,
    .intake-option-card:hover .intake-option-icon-wrap {
        background: #70131B;
        color: #ffffff;
        border-color: rgba(112, 19, 27, 0.62);
    }

    .intake-option-chip {
        position: absolute;
        top: 12px;
        right: 12px;
        width: 28px;
        height: 28px;
        border-radius: 999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        z-index: 2;
        border: 1px solid rgba(255, 248, 196, 0.72);
        box-shadow: 0 8px 14px rgba(15, 23, 42, 0.14);
        transition: background .2s ease, color .2s ease, border-color .2s ease;
    }

    .intake-option-chip svg {
        width: 14px;
        height: 14px;
        stroke: currentColor;
        stroke-width: 2.2;
        fill: none;
    }

    .intake-option-icon-wrap {
        width: 58px;
        height: 58px;
        border-radius: 16px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 14px;
        position: relative;
        z-index: 1;
        animation: intakeFloat 3.8s ease-in-out infinite;
        transition: background .2s ease, color .2s ease, border-color .2s ease;
        background: rgba(255, 248, 196, 0.12);
        color: #ffffff;
        border: 1px solid rgba(255, 248, 196, 0.16);
    }

    .intake-option-icon-wrap::after {
        content: "";
        position: absolute;
        left: 10%;
        right: 10%;
        bottom: -10px;
        height: 14px;
        border-radius: 999px;
        filter: blur(8px);
        opacity: .6;
        z-index: 0;
        background: radial-gradient(circle, rgba(0, 0, 0, 0.44) 0%, rgba(0, 0, 0, 0.22) 48%, transparent 86%);
    }

    .intake-option-icon-wrap svg {
        width: 24px;
        height: 24px;
        stroke: currentColor;
        stroke-width: 2.1;
        fill: none;
    }

    .intake-option-title {
        margin: 0 0 8px;
        font-size: 18px;
        font-weight: 800;
        color: #111827;
        position: relative;
        z-index: 1;
        transition: color .2s ease;
    }

    .intake-option-copy {
        margin: 0;
        color: #475569;
        line-height: 1.55;
        position: relative;
        z-index: 1;
        transition: color .2s ease;
    }

    .intake-option-card .intake-option-title,
    .intake-option-card .intake-option-copy {
        color: #ffffff !important;
    }

    .intake-option-registration {
        background: linear-gradient(135deg, #70131B, #8f2230);
    }

    .intake-option-registration.is-active {
        border: 2px solid #facc15;
    }

    .intake-option-registration .intake-option-icon-wrap {
        background: rgba(255, 248, 196, 0.12);
        color: #ffffff;
    }

    .intake-option-registration .intake-option-chip {
        background: rgba(255, 248, 196, 0.12);
        color: #ffffff;
    }

    .intake-option-scan {
        background: linear-gradient(135deg, #70131B, #8f2230);
    }

    .intake-option-scan.is-active {
        border: 2px solid #facc15;
    }

    .intake-option-scan .intake-option-icon-wrap {
        background: rgba(255, 248, 196, 0.12);
        color: #ffffff;
    }

    .intake-option-scan .intake-option-chip {
        background: rgba(255, 248, 196, 0.12);
        color: #ffffff;
    }

    .intake-option-assisted {
        background: linear-gradient(135deg, #70131B, #8f2230);
    }

    .intake-option-assisted.is-active {
        border: 2px solid #facc15;
    }

    .intake-option-assisted .intake-option-icon-wrap {
        background: rgba(255, 248, 196, 0.12);
        color: #ffffff;
    }

    .intake-option-assisted .intake-option-chip {
        background: rgba(255, 248, 196, 0.12);
        color: #ffffff;
    }

    .intake-option-applicant {
        background: linear-gradient(135deg, #70131B, #8f2230);
    }

    .intake-option-applicant.is-active {
        border: 2px solid #facc15;
    }

    .intake-option-applicant .intake-option-icon-wrap {
        background: rgba(255, 248, 196, 0.12);
        color: #ffffff;
    }

    .intake-option-applicant .intake-option-chip {
        background: rgba(255, 248, 196, 0.12);
        color: #ffffff;
    }

    html[data-theme="dark"] .intake-heading-title,
    html[data-theme="dark"] .intake-heading-copy {
        color: #ffffff;
    }

    html[data-theme="dark"] .intake-heading-kicker {
        color: #ffffff;
    }

    html[data-theme="dark"] .scan-method-title,
    html[data-theme="dark"] .scan-method-note {
        color: #ffffff;
    }

    html[data-theme="dark"] .intake-option-card {
        border-color: rgba(250, 204, 21, 0.62);
        box-shadow:
            inset 0 -3px 0 rgba(250, 204, 21, 0.92),
            0 14px 26px rgba(0, 0, 0, 0.22);
        background: #70131B;
    }

    html[data-theme="dark"] .intake-option-card::after {
        background: linear-gradient(105deg, rgba(255, 255, 255, 0) 0%, rgba(255, 248, 196, 0.52) 48%, rgba(255, 255, 255, 0) 100%);
    }

    html[data-theme="dark"] .intake-option-card::before {
        background: none;
    }

    html[data-theme="dark"] .intake-option-title,
    html[data-theme="dark"] .intake-option-copy {
        color: #ffffff !important;
    }

    html[data-theme="dark"] .intake-option-registration,
    html[data-theme="dark"] .intake-option-scan,
    html[data-theme="dark"] .intake-option-assisted,
    html[data-theme="dark"] .intake-option-applicant {
        background: #70131B;
    }

    html[data-theme="dark"] .intake-option-registration.is-active,
    html[data-theme="dark"] .intake-option-scan.is-active,
    html[data-theme="dark"] .intake-option-assisted.is-active,
    html[data-theme="dark"] .intake-option-applicant.is-active {
        background: #70131B;
    }

    html[data-theme="dark"] .intake-option-registration.is-active,
    html[data-theme="dark"] .intake-option-scan.is-active,
    html[data-theme="dark"] .intake-option-assisted.is-active,
    html[data-theme="dark"] .intake-option-applicant.is-active {
        border-color: #facc15;
    }

    html[data-theme="dark"] .intake-option-card:hover .intake-option-title,
    html[data-theme="dark"] .intake-option-card:hover .intake-option-copy {
        color: #70131B !important;
    }

    html[data-theme="dark"] .intake-option-card:hover {
        background: #facc15 !important;
        background-image: none !important;
        border-color: #facc15;
    }

    html[data-theme="dark"] .intake-option-card:hover .intake-option-chip,
    html[data-theme="dark"] .intake-option-card:hover .intake-option-icon-wrap {
        background: #70131B;
        color: #ffffff;
        border-color: rgba(112, 19, 27, 0.62);
    }

    .scan-surface {
        padding: 16px;
        border-radius: 16px;
        background: linear-gradient(180deg, #ffffff, #f8fafc);
        border: 1px solid #e2e8f0;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.9), 0 12px 30px rgba(15, 23, 42, 0.05);
    }

    .scan-inline-note {
        margin: 0 0 14px;
        padding: 10px 12px;
        border-radius: 10px;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        color: #9a3412;
        font-size: 12px;
        line-height: 1.5;
    }

    html[data-theme="dark"] .applicant-modal-shell .scan-surface {
        background: #111827 !important;
        border-color: rgba(250, 204, 21, 0.18) !important;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.04), 0 16px 34px rgba(0, 0, 0, 0.26) !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .applicant-modal-shell .scan-inline-note {
        background: rgba(112, 19, 27, 0.34) !important;
        border-color: rgba(250, 204, 21, 0.24) !important;
        color: #fde68a !important;
    }

    html[data-theme="dark"] .applicant-modal-shell .ocr-camera-shell,
    html[data-theme="dark"] .applicant-modal-shell .scanner-box {
        background: #0f172a !important;
        border-color: rgba(250, 204, 21, 0.14) !important;
    }

    html[data-theme="dark"] .applicant-modal-shell .ocr-camera-idle {
        background: #0f172a !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .applicant-modal-shell .ocr-result-panel,
    html[data-theme="dark"] .applicant-modal-shell .ocr-meta,
    html[data-theme="dark"] .applicant-modal-shell .ocr-lock-badge {
        background: #111827 !important;
        border-color: rgba(250, 204, 21, 0.18) !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .applicant-modal-shell .ocr-result-label,
    html[data-theme="dark"] .applicant-modal-shell .ocr-result-help {
        color: #cbd5e1 !important;
    }

    html[data-theme="dark"] .applicant-modal-shell .ocr-status.info {
        background: rgba(59, 130, 246, 0.16) !important;
        border-color: rgba(96, 165, 250, 0.28) !important;
        color: #bfdbfe !important;
    }

    html[data-theme="dark"] .applicant-modal-shell .ocr-status.success,
    html[data-theme="dark"] .applicant-modal-shell .ocr-status.approved {
        background: rgba(16, 185, 129, 0.14) !important;
        border-color: rgba(52, 211, 153, 0.30) !important;
        color: #bbf7d0 !important;
    }

    html[data-theme="dark"] .applicant-modal-shell .ocr-status.error {
        background: rgba(127, 29, 29, 0.34) !important;
        border-color: rgba(248, 113, 113, 0.34) !important;
        color: #fecaca !important;
    }

    .ocr-guide {
        position: absolute;
        inset: 14px;
        border: 2px solid rgba(255,255,255,0.7);
        border-radius: 18px;
        z-index: 12;
        pointer-events: none;
        box-shadow: inset 0 0 0 1px rgba(255,255,255,0.12);
    }

    .ocr-guide::before,
    .ocr-guide::after {
        content: '';
        position: absolute;
        width: 52px;
        height: 52px;
        border: 3px solid #f8fafc;
        border-radius: 12px;
    }

    .ocr-guide::before {
        top: -2px;
        left: -2px;
        border-right: 0;
        border-bottom: 0;
    }

    .ocr-guide::after {
        right: -2px;
        bottom: -2px;
        border-left: 0;
        border-top: 0;
    }

    .ocr-guide-label {
        position: absolute;
        left: 50%;
        top: 18px;
        transform: translateX(-50%);
        z-index: 13;
        padding: 6px 12px;
        border-radius: 999px;
        background: rgba(15, 23, 42, 0.72);
        color: #ffffff;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        white-space: nowrap;
        pointer-events: none;
    }

    .ocr-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 16px;
    }

    .btn-ocr {
        border: none;
        border-radius: 12px;
        padding: 12px 16px;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 0.03em;
        cursor: pointer;
        transition: transform 0.18s ease, box-shadow 0.18s ease, filter 0.18s ease;
    }

    .btn-ocr:hover,
    .btn-ocr:focus {
        transform: translateY(-1px);
        filter: brightness(1.02);
        outline: none;
    }

    .btn-ocr-primary {
        background: linear-gradient(135deg, #0f172a, #1e293b 58%, #334155);
        color: #ffffff;
        box-shadow: 0 12px 24px rgba(15, 23, 42, 0.16);
    }

    .btn-ocr-secondary {
        background: linear-gradient(135deg, #7f1d1d, #991b1b 55%, #b91c1c);
        color: #ffffff;
        box-shadow: 0 12px 24px rgba(127, 29, 29, 0.22);
    }

    .btn-ocr:disabled,
    .manual-find-btn:disabled {
        opacity: 0.65;
        cursor: not-allowed;
        transform: none;
        filter: none;
    }

    .ocr-camera-controls {
        display: flex;
        gap: 10px;
        margin: 14px 0;
    }

    .ocr-camera-controls .btn-ocr {
        flex: 1 1 180px;
    }

    .ocr-camera-idle {
        position: absolute;
        inset: 0;
        z-index: 5;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 24px;
        background: #0f172a;
        color: #e2e8f0;
        text-align: center;
        font-size: 13px;
        font-weight: 700;
        line-height: 1.6;
    }

    .ocr-camera-shell {
        position: relative;
        width: 100%;
        max-width: 480px;
        margin: 0 auto;
    }

    .ocr-camera-idle.is-hidden {
        display: none;
    }

    #applicantScanModal.is-camera-starting .ocr-camera-idle {
        flex-direction: column;
        gap: 12px;
    }
    #applicantScanModal.is-camera-starting .ocr-camera-idle::before {
        content: '';
        width: 26px;
        height: 26px;
        border: 3px solid rgba(255, 255, 255, .22);
        border-top-color: #facc15;
        border-radius: 50%;
        animation: walkinCameraOpeningSpin .8s linear infinite;
    }
    @keyframes walkinCameraOpeningSpin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) {
        #applicantScanModal.is-camera-starting .ocr-camera-idle::before { animation: none; }
    }

    .ocr-result-panel {
        margin-top: 18px;
        padding: 16px;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        background: linear-gradient(180deg, #ffffff, #f8fafc);
    }

    .ocr-result-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 12px;
    }

    .ocr-result-label {
        margin: 0 0 6px;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: #475569;
    }

    .ocr-result-help {
        margin: 0 0 12px;
        font-size: 12px;
        color: #64748b;
        line-height: 1.55;
    }

    .ocr-status {
        margin-top: 12px;
        padding: 12px 14px;
        border-radius: 12px;
        font-size: 12px;
        line-height: 1.55;
        display: none;
    }

    .ocr-status.info {
        display: block;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #1d4ed8;
    }

    .ocr-status.success {
        display: block;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #047857;
    }

    .ocr-status.error {
        display: block;
        background: #fff1f2;
        border: 1px solid #fecdd3;
        color: #be123c;
    }

    .manual-lookup-status {
        display: none;
        align-items: flex-start;
        gap: 10px;
        margin-top: 12px;
        padding: 12px 14px;
        border: 1px solid transparent;
        border-radius: 10px;
        font-size: 12px;
        font-weight: 800;
        line-height: 1.5;
    }
    .manual-lookup-status.is-visible { display: flex; }
    .manual-lookup-status.is-loading { background: #fffbeb; border-color: #fde68a; color: #92400e; }
    .manual-lookup-status.is-success { background: #ecfdf5; border-color: #a7f3d0; color: #047857; }
    .manual-lookup-status.is-error { background: #fff1f2; border-color: #fecdd3; color: #9f1239; }
    .manual-lookup-status .spinner {
        width: 18px;
        height: 18px;
        flex: 0 0 18px;
        border-width: 2px;
    }

    .ocr-status.approved {
        display: block;
        padding: 18px 20px;
        border: 1px solid rgba(16, 185, 129, 0.35);
        border-left: 5px solid #059669;
        border-radius: 10px;
        background: linear-gradient(135deg, #ecfdf5, #ffffff);
        color: #065f46;
        font-size: 15px;
        font-weight: 900;
        line-height: 1.5;
        box-shadow: 0 14px 32px rgba(5, 150, 105, 0.14);
    }

    html[data-theme="dark"] .walkin-strip-card::before {
        background: #facc15;
    }

    .ocr-meta {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-top: 8px;
        padding: 6px 10px;
        border-radius: 999px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #334155;
        font-size: 11px;
        font-weight: 700;
    }

    .ocr-lock-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-left: 8px;
        padding: 6px 10px;
        border-radius: 999px;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #047857;
        font-size: 11px;
        font-weight: 800;
    }

    .manual-find-btn {
        min-width: 180px;
        min-height: 48px;
        padding: 0 26px;
        border: none;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, #7f1d1d, #991b1b 55%, #b91c1c);
        color: #ffffff;
        font-weight: 800;
        font-size: 0.92rem;
        letter-spacing: 0.03em;
        box-shadow: 0 12px 24px rgba(127, 29, 29, 0.24);
        transition: transform 0.18s ease, box-shadow 0.18s ease, filter 0.18s ease;
    }

    .manual-find-btn:hover,
    .manual-find-btn:focus {
        transform: translateY(-1px);
        box-shadow: 0 16px 28px rgba(127, 29, 29, 0.3);
        filter: brightness(1.03);
        outline: none;
    }

    .manual-find-btn:active {
        transform: translateY(0);
        box-shadow: 0 8px 18px rgba(127, 29, 29, 0.22);
    }

    .applicant-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 1300;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 26px 18px;
        background: rgba(15, 23, 42, 0.52);
        backdrop-filter: blur(10px);
    }

    .applicant-modal-backdrop.show {
        display: flex;
    }

    .applicant-modal-shell {
        width: min(1180px, 100%);
        max-height: calc(100vh - 40px);
        overflow: hidden;
        border-radius: 24px;
        background: linear-gradient(180deg, rgba(255,255,255,0.96), rgba(248,250,252,0.98));
        box-shadow: 0 26px 60px rgba(15, 23, 42, 0.24);
        border: 1px solid rgba(255,255,255,0.62);
        border-bottom: 4px solid #70131B;
    }

    .applicant-modal-head {
        position: relative;
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        padding: 18px 20px 14px;
        background: linear-gradient(135deg, #7f1d1d, #991b1b 55%, #b91c1c);
        color: #ffffff;
    }

    .applicant-modal-head-main {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        min-width: 0;
    }

    .applicant-modal-head-actions {
        position: absolute;
        left: 50%;
        top: 50%;
        transform: translate(-50%, -50%);
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        min-width: max-content;
        z-index: 1;
    }

    .applicant-modal-head-badge {
        width: 46px;
        height: 46px;
        flex: 0 0 auto;
        border-radius: 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.16);
        border: 1px solid rgba(255, 255, 255, 0.24);
        color: #ffffff;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: 0.08em;
        box-shadow: 0 12px 24px rgba(15, 23, 42, 0.16);
    }

    .applicant-modal-head-copy {
        min-width: 0;
    }

    .applicant-modal-head h3 {
        margin: 0;
        font-size: 1rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #ffffff !important;
    }

    .applicant-modal-head p {
        margin: 6px 0 0;
        color: rgba(255, 255, 255, 0.92) !important;
        font-size: 12px;
        line-height: 1.55;
        max-width: 760px;
    }

    .applicant-modal-head-copy,
    .applicant-modal-head-copy h3,
    .applicant-modal-head-copy p {
        color: #ffffff !important;
    }

    .applicant-modal-head-copy .scan-method-badge {
        margin-top: 8px;
        margin-bottom: 0;
    }

    .applicant-modal-head-actions .btn-scan-switch {
        position: relative;
        overflow: hidden;
        background: rgba(255, 255, 255, 0.96);
        color: #70131B;
        border-color: rgba(255, 255, 255, 0.86);
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.12);
        min-height: 44px;
        padding: 11px 18px;
        font-size: 13px;
        gap: 8px;
        transition: color .08s linear, transform .18s ease, box-shadow .18s ease, border-color .18s ease, background .18s ease;
    }

    .applicant-modal-head-actions .btn-scan-switch svg {
        width: 15px;
        height: 15px;
        flex: 0 0 auto;
        stroke-width: 2.2;
    }

    .applicant-modal-head-actions .btn-scan-switch::after {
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
        transition: transform 1.2s ease;
        pointer-events: none;
    }

    .applicant-modal-head-actions .btn-scan-switch:hover,
    .applicant-modal-head-actions .btn-scan-switch:focus {
        transform: translateY(-1px);
        border-color: #facc15;
        background: #fff8e1;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(112, 19, 27, 0.16);
        outline: none;
    }

    .applicant-modal-head-actions .btn-scan-switch:hover::after,
    .applicant-modal-head-actions .btn-scan-switch:focus::after {
        transform: translateX(135%);
    }

    .applicant-modal-head-actions .scan-method-badge {
        margin-top: 0;
        background: rgba(255, 244, 214, 0.96);
        border-color: rgba(254, 215, 170, 0.94);
        color: #9a3412;
    }

    .applicant-modal-close {
        width: 40px;
        height: 40px;
        min-width: 40px;
        min-height: 40px;
        padding: 0;
        flex: 0 0 40px;
        border-radius: 999px;
        position: relative;
        overflow: hidden;
        border: 1px solid #8f2230;
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        box-shadow:
            0 0 0 3px rgba(112, 19, 27, 0.12),
            0 10px 22px rgba(112, 19, 27, 0.20);
        cursor: pointer;
        transition: color .08s linear, transform .18s ease, box-shadow .18s ease, border-color .18s ease;
        z-index: 0;
    }

    .applicant-modal-close::after {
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

    .applicant-modal-close svg {
        width: 18px;
        height: 18px;
        stroke-width: 2.2;
        flex: 0 0 auto;
    }

    .applicant-modal-close:hover,
    .applicant-modal-close:focus {
        transform: translateY(-1px);
        border-color: #facc15;
        background: #facc15;
        color: #70131B;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(112, 19, 27, 0.16);
        outline: none;
    }

    .applicant-modal-close:hover::after,
    .applicant-modal-close:focus::after {
        transform: translateX(135%);
    }

    .applicant-ref-head-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 18px;
        margin-left: auto;
        flex: 0 0 auto;
    }

    .applicant-final-review-total-badge {
        display: none;
        align-items: center;
        gap: 8px;
        min-height: 38px;
        padding: 8px 14px;
        border-radius: 999px;
        border: 1px solid rgba(250, 204, 21, 0.62);
        background: rgba(255, 247, 214, 0.16);
        color: #ffffff;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        white-space: nowrap;
        box-shadow: 0 10px 22px rgba(15, 23, 42, 0.14);
    }

    #applicantRefModal .applicant-modal-shell.is-final-review-workflow.is-applicant-lookup #applicantFinalReviewTotalBadge {
        display: inline-flex;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow {
        width: min(1120px, 100%);
    }

    #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-drafts-total-badge {
        display: inline-flex;
    }

    /* Keep employee/faculty draft totals inside the dedicated drafts workflow. */
    #applicantRefModal .applicant-modal-shell.is-final-review-workflow #employeeDraftTotalBadge {
        display: none;
    }

    .applicant-final-review-total-badge span {
        color: #ffffff !important;
    }

    .applicant-final-review-total-badge * {
        color: #ffffff !important;
    }

    .applicant-final-review-total-badge strong {
        color: #ffffff !important;
        font-size: 15px;
        line-height: 1;
    }

    .applicant-modal-body {
        padding: 18px;
        overflow-y: auto;
        overflow-x: hidden;
        max-height: calc(100vh - 140px);
        scroll-behavior: smooth;
    }

    .applicant-modal-body::-webkit-scrollbar {
        width: 6px;
    }

    .applicant-modal-body::-webkit-scrollbar-track {
        background: rgba(0, 0, 0, 0.06);
        border-radius: 3px;
    }

    .applicant-modal-body::-webkit-scrollbar-thumb {
        background: rgba(112, 19, 27, 0.4);
        border-radius: 3px;
    }

    .applicant-modal-body::-webkit-scrollbar-thumb:hover {
        background: rgba(112, 19, 27, 0.6);
    }

    html[data-theme="dark"] .applicant-modal-body::-webkit-scrollbar-track {
        background: rgba(255, 255, 255, 0.08);
    }

    html[data-theme="dark"] .applicant-modal-body::-webkit-scrollbar-thumb {
        background: rgba(250, 204, 21, 0.3);
    }

    html[data-theme="dark"] .applicant-modal-body::-webkit-scrollbar-thumb:hover {
        background: rgba(250, 204, 21, 0.5);
    }

    .applicant-modal-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.15fr) minmax(320px, 0.85fr);
        gap: 18px;
        align-items: start;
    }

    .applicant-modal-panel {
        border-radius: 18px;
        border: 1px solid rgba(148, 163, 184, 0.16);
        background: rgba(255,255,255,0.88);
        box-shadow: 0 14px 28px rgba(15, 23, 42, 0.06);
        padding: 16px;
    }

    .applicant-modal-panel .scan-method-bar {
        margin-bottom: 14px;
    }

    .applicant-modal-panel .scan-method-title,
    .applicant-modal-panel .scan-method-note {
        color: #000000 !important;
    }

    .applicant-modal-panel .ocr-actions {
        margin-top: 14px;
    }

    .applicant-modal-panel .ocr-result-panel {
        display: block;
        margin-top: 0;
        background: transparent;
        border: none;
        padding: 0;
        box-shadow: none;
    }

    .applicant-modal-panel .manual-input-stack {
        margin-top: 16px;
        padding: 18px;
        border: 1px solid rgba(112, 19, 27, 0.15);
        border-radius: 14px;
        background: linear-gradient(180deg, #ffffff, #fff8f6);
        box-shadow: 0 10px 24px rgba(15, 23, 42, 0.06);
    }

    .applicant-modal-panel .manual-input-stack .manual-find-btn {
        width: 100%;
    }

    .applicant-modal-panel .manual-toggle-label {
        margin: 0 0 5px;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.07em;
        text-transform: uppercase;
        color: #8b0000;
    }

    .manual-lookup-title {
        display: flex;
        align-items: center;
        gap: 9px;
        margin: 0;
        color: #111827;
        font-size: 18px;
        font-weight: 900;
    }
    .manual-lookup-title svg {
        width: 19px;
        height: 19px;
        flex: 0 0 auto;
        color: #8b0000;
    }

    .manual-lookup-copy {
        margin: 7px 0 14px;
        color: #64748b;
        font-size: 13px;
        line-height: 1.55;
    }

    .manual-lookup-form {
        display: grid;
        gap: 10px;
    }

    .manual-lookup-form .form-control {
        width: 100%;
        min-height: 50px;
        margin: 0 !important;
        padding: 13px 15px;
        border: 1px solid rgba(112, 19, 27, 0.22);
        border-radius: 10px;
        background: #ffffff;
        color: #111827;
        font-size: 14px;
        font-weight: 700;
    }

    .manual-lookup-form .manual-find-btn {
        display: inline-flex !important;
        min-height: 50px;
        border-radius: 10px;
        background: #800000;
    }

    .manual-lookup-form .manual-find-btn:hover {
        background: #facc15;
        color: #70131b;
    }

    html[data-theme="dark"] .applicant-modal-shell {
        background: linear-gradient(180deg, rgba(15, 23, 42, 0.98), rgba(17, 24, 39, 0.96));
        border-color: rgba(148, 163, 184, 0.16);
    }

    html[data-theme="dark"] .applicant-modal-panel {
        background: rgba(15, 23, 42, 0.88);
        border-color: rgba(148, 163, 184, 0.16);
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.24);
    }

    html[data-theme="dark"] .applicant-modal-panel .scan-method-bar,
    html[data-theme="dark"] .applicant-modal-panel .scan-surface {
        background: linear-gradient(180deg, rgba(17, 24, 39, 0.96), rgba(15, 23, 42, 0.94));
        border-color: rgba(148, 163, 184, 0.18);
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.04), 0 12px 30px rgba(0, 0, 0, 0.20);
    }

    html[data-theme="dark"] .applicant-modal-panel .scan-method-title,
    html[data-theme="dark"] .applicant-modal-panel .scan-method-note,
    html[data-theme="dark"] .applicant-modal-panel .scan-inline-note {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .applicant-modal-panel .scan-inline-note {
        background: rgba(112, 19, 27, 0.32);
        border-color: rgba(250, 204, 21, 0.22);
    }

    html[data-theme="dark"] .applicant-modal-panel .btn-scan-switch {
        background: rgba(15, 23, 42, 0.86);
        color: #f8fafc;
        border-color: rgba(250, 204, 21, 0.28);
        box-shadow: 0 8px 18px rgba(0, 0, 0, 0.22);
    }

    html[data-theme="dark"] .applicant-modal-panel .scan-method-badge {
        background: rgba(250, 204, 21, 0.16);
        border-color: rgba(250, 204, 21, 0.28);
        color: #fde68a;
    }

    html[data-theme="dark"] .applicant-modal-head-actions .btn-scan-switch {
        background: rgba(15, 23, 42, 0.86);
        color: #f8fafc;
        border-color: rgba(250, 204, 21, 0.28);
        box-shadow: 0 8px 18px rgba(0, 0, 0, 0.22);
    }

    html[data-theme="dark"] .applicant-modal-head-actions .btn-scan-switch:hover,
    html[data-theme="dark"] .applicant-modal-head-actions .btn-scan-switch:focus {
        background: rgba(112, 19, 27, 0.92);
        color: #fef3c7;
        border-color: #facc15;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.18),
            0 14px 24px rgba(0, 0, 0, 0.28);
    }

    html[data-theme="dark"] .applicant-modal-head-actions .scan-method-badge {
        background: rgba(250, 204, 21, 0.16);
        border-color: rgba(250, 204, 21, 0.28);
        color: #fde68a;
    }

    html[data-theme="dark"] .applicant-modal-panel .manual-input-stack {
        border-color: rgba(250, 204, 21, 0.16);
        background: #111827;
    }

    html[data-theme="dark"] .applicant-modal-panel .manual-toggle-label {
        color: #facc15;
    }

    html[data-theme="dark"] .manual-lookup-title,
    html[data-theme="dark"] .manual-lookup-copy {
        color: #f8fafc;
    }
    html[data-theme="dark"] .manual-lookup-title svg {
        color: #facc15;
    }

    .registration-hub {
        max-width: 980px;
    }

    .registration-head {
        margin-bottom: 10px;
    }

    .registration-head-main {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 14px;
        flex-wrap: wrap;
    }

    .registration-head-copy {
        flex: 1 1 420px;
        min-width: 280px;
    }

    .registration-kicker {
        margin: 0 0 8px;
        font-size: 12px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #8b0000;
    }

    .registration-head h3 {
        margin: 0;
        font-size: 1.75rem;
        font-weight: 900;
        color: #111827;
    }

    .registration-head p {
        margin: 8px 0 0;
        color: #475569;
    }

    .registration-mode-picker {
        display: flex;
        justify-content: center;
        gap: 18px;
        margin: 18px 0 20px;
        flex-wrap: wrap;
    }

    .registration-mode-btn {
        width: min(360px, 100%);
        min-height: 280px;
        border: 1px solid rgba(234, 179, 8, 0.42);
        border-radius: 28px;
        padding: 26px 24px 30px;
        background: linear-gradient(145deg, #ffffff 0%, #f8fafc 48%, #e5e7eb 100%);
        box-shadow:
            0 0 0 1px rgba(250, 204, 21, 0.12),
            0 22px 36px rgba(234, 179, 8, 0.18),
            0 48px 60px -36px rgba(202, 138, 4, 0.36);
        text-align: center;
        text-decoration: none;
        color: inherit;
        cursor: pointer;
        position: relative;
        overflow: hidden;
        transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease, color .22s ease;
    }

    .registration-mode-btn::before {
        content: "";
        position: absolute;
        inset: 0;
        background: linear-gradient(180deg, rgba(255,255,255,0.92), rgba(255,255,255,0.28) 42%, rgba(255,255,255,0.10));
        pointer-events: none;
        z-index: 0;
    }

    .registration-mode-btn::after {
        content: "";
        position: absolute;
        top: -42%;
        left: -130%;
        width: 120%;
        height: 185%;
        background: linear-gradient(115deg, rgba(250, 204, 21, 0) 0%, rgba(250, 204, 21, 0.5) 45%, rgba(250, 204, 21, 0) 100%);
        transform: skewX(-20deg);
        opacity: 0;
        pointer-events: none;
        transition: left .8s ease, opacity .18s ease;
        z-index: 0;
    }

    .registration-mode-btn:hover {
        transform: translateY(-4px);
        border-color: rgba(234, 179, 8, 0.62);
        box-shadow:
            0 0 0 1px rgba(250, 204, 21, 0.22),
            0 26px 42px rgba(234, 179, 8, 0.22),
            0 54px 76px -38px rgba(202, 138, 4, 0.42);
        text-decoration: none;
        color: inherit;
    }

    .registration-mode-btn:hover::after {
        opacity: 1;
        left: 125%;
    }

    .registration-mode-btn .um-mode-icon {
        width: 68px;
        height: 68px;
        margin: 12px auto 10px;
        border-radius: 22px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(145deg, rgba(254, 240, 138, 0.98), rgba(250, 204, 21, 0.9));
        border: 1px solid rgba(234, 179, 8, 0.34);
        color: #111827;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.96), 0 18px 28px rgba(234, 179, 8, 0.18);
        position: relative;
        z-index: 1;
        animation: umModeFloat 3.8s ease-in-out infinite;
        transition: background .22s ease, color .22s ease, border-color .22s ease, transform .22s ease;
    }

    .registration-mode-btn .um-mode-icon::after {
        content: "";
        position: absolute;
        left: 12%;
        right: 12%;
        bottom: -13px;
        height: 14px;
        border-radius: 999px;
        background: radial-gradient(circle, rgba(0, 0, 0, 0.42) 0%, rgba(0, 0, 0, 0.2) 48%, transparent 86%);
        filter: blur(7px);
        z-index: -1;
        pointer-events: none;
    }

    .registration-mode-btn .um-mode-icon svg {
        width: 30px;
        height: 30px;
        stroke: currentColor;
        stroke-width: 2;
        fill: none;
    }

    .registration-mode-btn .um-mode-icon img {
        width: 46px;
        height: 46px;
        object-fit: contain;
        display: block;
    }

    .registration-mode-btn h3 {
        margin: 14px 0 8px;
        font-size: 1.24rem;
        font-weight: 900;
        color: #0f172a;
        position: relative;
        z-index: 1;
        transition: color .22s ease;
    }

    .registration-mode-btn p {
        margin: 0;
        color: #64748b;
        line-height: 1.6;
        font-size: .95rem;
        position: relative;
        z-index: 1;
        transition: color .22s ease;
    }

    .registration-mode-btn:hover .um-mode-icon {
        background: linear-gradient(145deg, #facc15, #fde68a);
        color: #111827;
        border-color: rgba(250, 204, 21, 0.62);
        transform: translateY(-2px) scale(1.04);
    }

    .registration-actions {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
        justify-content: flex-end;
        margin-top: 8px;
    }

    .registration-actions .btn {
        min-width: 132px;
        width: auto !important;
        flex: 0 0 auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-align: center;
        position: relative;
        overflow: hidden;
        border-radius: 999px;
        border: 1px solid rgba(112, 19, 27, 0.3);
        background: rgba(255, 255, 255, 0.96);
        color: #70131B;
        font-weight: 800;
        padding: 10px 16px;
        white-space: nowrap;
        box-shadow: 0 0 0 2px rgba(112, 19, 27, 0.09), 0 10px 20px rgba(15, 23, 42, 0.08);
    }

    .registration-actions .btn::after {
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
    }

    .registration-actions .btn:hover::after {
        left: 125%;
    }

    .registration-actions .btn:hover,
    .registration-actions .btn:focus {
        color: #70131B;
        border-color: rgba(112, 19, 27, 0.48);
        background: #ffffff;
    }

    .assisted-intake-shell {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 22px;
        align-items: start;
    }

    .assisted-panel {
        position: relative;
        border-radius: 24px;
        border: 1px solid rgba(148, 163, 184, 0.22);
        background: linear-gradient(180deg, rgba(255,255,255,0.98), rgba(248,250,252,0.94));
        box-shadow: 0 20px 44px rgba(15, 23, 42, 0.08), inset 0 1px 0 rgba(255,255,255,0.9);
        overflow: hidden;
    }

    .assisted-panel::before {
        content: "";
        position: absolute;
        top: 0;
        left: 26px;
        right: 26px;
        height: 4px;
        border-radius: 999px;
        background: linear-gradient(90deg, #70131B 0%, #a11d33 54%, #facc15 100%);
    }

    .assisted-panel-body {
        padding: 22px;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }

    .assisted-hero {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        margin-bottom: 18px;
        grid-column: 1 / -1;
    }

    .assisted-hero-badge {
        width: 58px;
        height: 58px;
        border-radius: 18px;
        background: linear-gradient(145deg, #70131B, #8f2230);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 16px 30px rgba(112, 19, 27, 0.22);
        flex-shrink: 0;
    }

    .assisted-hero-badge svg {
        width: 28px;
        height: 28px;
        stroke: currentColor;
        stroke-width: 2;
        fill: none;
    }

    .assisted-hero-copy h3 {
        margin: 0;
        font-size: 1.45rem;
        font-weight: 900;
        color: #000000;
        letter-spacing: -0.02em;
    }

    .assisted-hero-copy p {
        margin: 8px 0 0;
        color: #000000;
        line-height: 1.6;
        font-size: .95rem;
    }

    .assisted-status-row {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-top: 14px;
    }

    .assisted-status-chip {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 8px 12px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .assisted-status-chip.pending {
        background: #fff7ed;
        border: 1px solid #fdba74;
        color: #000000;
    }

    .assisted-status-chip.ready {
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #000000;
    }

    .assisted-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }

    .assisted-section-divider {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 6px 0 12px;
    }

    .assisted-section-divider::before,
    .assisted-section-divider::after {
        content: "";
        flex: 1 1 auto;
        height: 1px;
        background: linear-gradient(90deg, rgba(148, 163, 184, 0), rgba(148, 163, 184, 0.42), rgba(148, 163, 184, 0));
    }

    .assisted-section-divider span {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 7px 12px;
        border-radius: 999px;
        border: 1px solid rgba(148, 163, 184, 0.18);
        background: rgba(255, 255, 255, 0.82);
        color: #000000;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.05);
        white-space: nowrap;
    }

    .assisted-section-divider svg {
        width: 14px;
        height: 14px;
        stroke: currentColor;
        fill: none;
        stroke-width: 1.9;
    }

    .assisted-panel-body > .mb-3,
    .assisted-panel-body > .mb-2,
    .assisted-panel-body > .assisted-pair-row,
    .assisted-panel-body > .assisted-field-card,
    .assisted-panel-body > input.form-control,
    .assisted-panel-body > .assisted-callout,
    .assisted-panel-body > div.assisted-registration-note {
        margin-bottom: 14px !important;
        padding: 14px;
        border-radius: 18px;
        border: 1px solid rgba(127, 29, 29, 0.16);
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.10), transparent 34%),
            linear-gradient(180deg, #fff7f7 0%, #fef2f2 100%);
        box-shadow:
            inset 0 1px 0 rgba(255,255,255,0.94),
            0 10px 20px rgba(127, 29, 29, 0.04);
    }

    .assisted-highlight-card {
        border: 1px solid rgba(127, 29, 29, 0.12) !important;
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.12), transparent 34%),
            linear-gradient(180deg, #fff4f4 0%, #fef2f2 100%) !important;
        box-shadow:
            inset 0 1px 0 rgba(255,255,255,0.94),
            0 10px 20px rgba(127, 29, 29, 0.05);
    }

    .assisted-highlight-card label {
        color: #000000 !important;
    }

    .assisted-panel-body > .mb-3,
    .assisted-panel-body > .assisted-pair-row:first-of-type {
        grid-column: 1 / -1;
    }

    .assisted-panel-body > .mb-3 label,
    .assisted-panel-body > .mb-2 label,
    .assisted-field-label {
        display: block;
        margin: 0 0 9px;
        font-size: 13px !important;
        font-weight: 700 !important;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #000000 !important;
    }

    .assisted-panel-body > .mb-3 .form-control,
    .assisted-panel-body > .mb-2 .form-control,
    .assisted-panel-body > .assisted-pair-row .form-control,
    .assisted-panel-body > .assisted-field-card .form-control,
    .assisted-panel-body > input.form-control {
        width: 100%;
        min-height: 56px;
        padding: 16px 18px;
        border: 1px solid rgba(127, 29, 29, 0.22);
        border-radius: 18px;
        font-size: 14px;
        color: #111111;
        font-weight: 700;
        margin-bottom: 0 !important;
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.10), transparent 36%),
            linear-gradient(180deg, #ffffff 0%, #fff8f6 100%);
        box-shadow:
            0 12px 22px rgba(15, 23, 42, 0.08),
            inset 0 1px 0 rgba(255,255,255,0.86);
        transition: all 0.2s ease;
    }

    .assisted-pair-row {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px !important;
        align-items: stretch;
    }

    .assisted-field-card {
        padding: 14px;
        border-radius: 18px;
        border: 1px solid rgba(127, 29, 29, 0.16);
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.10), transparent 34%),
            linear-gradient(180deg, #fff7f7 0%, #fef2f2 100%);
        box-shadow:
            inset 0 1px 0 rgba(255,255,255,0.94),
            0 10px 20px rgba(127, 29, 29, 0.04);
        min-width: 0;
    }

    .assisted-panel-body > input.form-control {
        width: 100%;
    }

    .assisted-panel-body .form-control::placeholder {
        color: #000000;
        font-weight: 600;
        opacity: 0.72;
    }

    .assisted-intake-shell .assisted-role-display,
    .assisted-intake-shell .assisted-gender-display,
    .assisted-intake-shell .assisted-role-option,
    .assisted-intake-shell .assisted-gender-option,
    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > div.assisted-registration-note strong,
    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > div.assisted-registration-note p,
    #registerForm .text-center.mt-3 a {
        color: #000000 !important;
    }

    .assisted-submit-btn {
        width: 100%;
        border: none;
        padding: 14px 28px;
        border-radius: 14px;
        font-weight: 700;
        font-size: 16px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        color: #ffffff;
        background: linear-gradient(135deg, #8B0000, #70131B);
        box-shadow:
            0 0 0 3px rgba(139, 0, 0, 0.10),
            0 16px 28px rgba(112, 19, 27, 0.20);
        transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease, color 0.2s ease;
    }

    .assisted-submit-btn:hover {
        background: #facc15;
        color: #8B0000;
        transform: translateY(-2px);
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.12),
            0 18px 30px rgba(139, 0, 0, 0.22);
    }

    .assisted-submit-btn:disabled {
        cursor: not-allowed;
        opacity: 0.85;
        transform: none;
    }

    html[data-theme="dark"] .assisted-panel {
        background: linear-gradient(180deg, rgba(18, 18, 18, 0.98), rgba(28, 18, 18, 0.98));
        border-color: rgba(250, 204, 21, 0.14);
        box-shadow:
            0 22px 46px rgba(0, 0, 0, 0.34),
            0 0 0 1px rgba(139, 0, 0, 0.18);
    }

    html[data-theme="dark"] .assisted-hero-copy h3,
    html[data-theme="dark"] .assisted-hero-copy p,
    html[data-theme="dark"] .assisted-panel-body > .mb-3 label,
    html[data-theme="dark"] .assisted-panel-body > .mb-2 label,
    html[data-theme="dark"] .assisted-field-label,
    html[data-theme="dark"] .assisted-section-divider span,
    html[data-theme="dark"] .assisted-intake-shell .assisted-role-display,
    html[data-theme="dark"] .assisted-intake-shell .assisted-gender-display,
    html[data-theme="dark"] .assisted-intake-shell .assisted-role-option,
    html[data-theme="dark"] .assisted-intake-shell .assisted-gender-option,
    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body > div.assisted-registration-note strong,
    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body > div.assisted-registration-note p,
    html[data-theme="dark"] #registerForm .text-center.mt-3 a {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .assisted-status-chip.pending,
    html[data-theme="dark"] .assisted-status-chip.ready {
        color: #f8fafc;
        border-color: rgba(250, 204, 21, 0.24);
        background: rgba(255, 255, 255, 0.08);
    }

    html[data-theme="dark"] .assisted-panel-body > .mb-3,
    html[data-theme="dark"] .assisted-panel-body > .mb-2,
    html[data-theme="dark"] .assisted-panel-body > .assisted-pair-row,
    html[data-theme="dark"] .assisted-panel-body > .assisted-field-card,
    html[data-theme="dark"] .assisted-panel-body > input.form-control,
    html[data-theme="dark"] .assisted-panel-body > .assisted-callout,
    html[data-theme="dark"] .assisted-panel-body > div.assisted-registration-note {
        border-color: rgba(250, 204, 21, 0.14);
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.08), transparent 34%),
            linear-gradient(180deg, rgba(47, 24, 24, 0.92) 0%, rgba(30, 18, 18, 0.98) 100%);
        box-shadow:
            inset 0 1px 0 rgba(255,255,255,0.04),
            0 12px 24px rgba(0, 0, 0, 0.18);
    }

    html[data-theme="dark"] .assisted-highlight-card {
        border-color: rgba(250, 204, 21, 0.18) !important;
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.14), transparent 34%),
            linear-gradient(180deg, rgba(74, 24, 31, 0.96) 0%, rgba(52, 18, 23, 0.98) 100%) !important;
        box-shadow:
            inset 0 1px 0 rgba(255,255,255,0.05),
            0 12px 24px rgba(0, 0, 0, 0.20);
    }

    html[data-theme="dark"] .assisted-panel-body > .mb-3 .form-control,
    html[data-theme="dark"] .assisted-panel-body > .mb-2 .form-control,
    html[data-theme="dark"] .assisted-panel-body > .assisted-pair-row .form-control,
    html[data-theme="dark"] .assisted-panel-body > .assisted-field-card .form-control,
    html[data-theme="dark"] .assisted-panel-body > input.form-control,
    html[data-theme="dark"] .assisted-intake-shell .assisted-role-display,
    html[data-theme="dark"] .assisted-intake-shell .assisted-gender-display {
        color: #f8fafc !important;
        border-color: rgba(250, 204, 21, 0.16);
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.08), transparent 36%),
            linear-gradient(180deg, rgba(40, 26, 26, 0.98) 0%, rgba(23, 23, 23, 0.98) 100%);
        box-shadow:
            0 12px 22px rgba(0, 0, 0, 0.22),
            inset 0 1px 0 rgba(255,255,255,0.05);
    }

    html[data-theme="dark"] .assisted-panel-body .form-control::placeholder {
        color: rgba(248, 250, 252, 0.62);
    }

    html[data-theme="dark"] .assisted-panel-body .form-control:focus,
    html[data-theme="dark"] .assisted-panel-body select.form-control:focus,
    html[data-theme="dark"] .assisted-intake-shell .assisted-role-display:focus,
    html[data-theme="dark"] .assisted-intake-shell .assisted-gender-display:focus,
    html[data-theme="dark"] .assisted-intake-shell .assisted-role-display.is-open,
    html[data-theme="dark"] .assisted-intake-shell .assisted-gender-display.is-open {
        border-color: #facc15;
        box-shadow:
            0 0 0 4px rgba(250, 204, 21, 0.14),
            0 14px 24px rgba(0, 0, 0, 0.26),
            inset 0 1px 0 rgba(255,255,255,0.06);
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.10), transparent 36%),
            linear-gradient(180deg, rgba(54, 34, 34, 0.98) 0%, rgba(28, 20, 20, 0.98) 100%);
    }

    html[data-theme="dark"] .assisted-role-wrap::after,
    html[data-theme="dark"] .assisted-gender-wrap::after {
        border-right-color: #facc15;
        border-bottom-color: #facc15;
    }

    html[data-theme="dark"] .assisted-role-wrap::before,
    html[data-theme="dark"] .assisted-gender-wrap::before {
        background: rgba(250, 204, 21, 0.18);
    }

    html[data-theme="dark"] .assisted-role-menu,
    html[data-theme="dark"] .assisted-gender-menu {
        background: rgba(18, 18, 18, 0.96);
        border-color: rgba(250, 204, 21, 0.14);
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.34);
    }

    html[data-theme="dark"] .assisted-role-option,
    html[data-theme="dark"] .assisted-gender-option {
        color: #f8fafc !important;
        border-color: rgba(250, 204, 21, 0.14);
        background: linear-gradient(180deg, rgba(40, 26, 26, 0.98) 0%, rgba(23, 23, 23, 0.98) 100%);
        box-shadow: 0 12px 22px rgba(0, 0, 0, 0.22), inset 0 1px 0 rgba(255,255,255,0.04);
    }

    html[data-theme="dark"] .assisted-role-option:hover,
    html[data-theme="dark"] .assisted-role-option.is-selected,
    html[data-theme="dark"] .assisted-gender-option:hover,
    html[data-theme="dark"] .assisted-gender-option.is-selected {
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #facc15 !important;
        border-color: rgba(250, 204, 21, 0.28);
    }

    html[data-theme="dark"] .assisted-submit-btn {
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #ffffff;
        box-shadow:
            0 0 0 3px rgba(139, 0, 0, 0.16),
            0 16px 28px rgba(0, 0, 0, 0.30);
    }

    html[data-theme="dark"] .assisted-submit-btn:hover {
        background: #facc15;
        color: #111111;
        box-shadow:
            0 0 0 3px rgba(250, 204, 21, 0.16),
            0 18px 30px rgba(0, 0, 0, 0.32);
    }

    .assisted-panel-body .form-control:hover {
        border-color: rgba(139, 0, 0, 0.34);
        box-shadow:
            0 14px 24px rgba(15, 23, 42, 0.10),
            0 8px 18px rgba(139, 0, 0, 0.05),
            inset 0 1px 0 rgba(255,255,255,0.90);
        transform: translateY(-1px);
    }

    .assisted-panel-body .form-control:focus,
    .assisted-panel-body select.form-control:focus {
        border-color: #8B0000;
        box-shadow:
            0 0 0 4px rgba(139, 0, 0, 0.06),
            0 14px 24px rgba(139, 0, 0, 0.10),
            inset 0 1px 0 rgba(255,255,255,0.88);
        background: #ffffff;
        outline: none;
        transform: translateY(-1px);
    }

    .assisted-panel-body select.form-control {
        appearance: none;
        -webkit-appearance: none;
        -moz-appearance: none;
        padding-right: 44px;
        background-image:
            linear-gradient(45deg, transparent 50%, #70131B 50%),
            linear-gradient(135deg, #70131B 50%, transparent 50%);
        background-position:
            calc(100% - 20px) calc(50% - 3px),
            calc(100% - 14px) calc(50% - 3px);
        background-size: 6px 6px, 6px 6px;
        background-repeat: no-repeat;
    }

    .assisted-panel-body input[type="date"].form-control {
        letter-spacing: 0.01em;
        color: #1e293b;
    }

    .assisted-panel-body input[type="date"].form-control::-webkit-calendar-picker-indicator {
        opacity: 0.7;
        cursor: pointer;
        filter: sepia(1) saturate(6) hue-rotate(330deg);
    }

    .assisted-field-card .assisted-gender-wrap {
        width: 100%;
    }

    .assisted-role-wrap {
        position: relative;
    }

    .assisted-role-select {
        position: absolute;
        opacity: 0;
        pointer-events: none;
        width: 0;
        height: 0;
        padding: 0;
        border: 0;
        margin: 0;
    }

    .assisted-role-display {
        width: 100%;
        min-height: 52px;
        padding: 14px 52px 14px 16px;
        border: 1px solid rgba(148, 163, 184, 0.20);
        border-radius: 18px;
        font-size: 14px;
        color: #111111;
        background: linear-gradient(180deg, #ffffff 0%, #fff8f6 100%);
        box-shadow: 0 12px 22px rgba(15, 23, 42, 0.08), inset 0 1px 0 rgba(255,255,255,0.86);
        cursor: pointer;
        font-weight: 600;
        text-align: left;
        transition: all 0.2s ease;
    }

    .assisted-role-display:hover {
        border-color: rgba(139, 0, 0, 0.28);
        box-shadow: 0 10px 18px rgba(139, 0, 0, 0.05), inset 0 1px 0 rgba(255,255,255,0.86);
    }

    .assisted-role-display.is-open,
    .assisted-role-display:focus {
        outline: none;
        border-color: #8B0000;
        box-shadow: 0 0 0 4px rgba(139, 0, 0, 0.06), 0 10px 18px rgba(139, 0, 0, 0.08);
    }

    .assisted-role-wrap::after {
        content: "";
        position: absolute;
        top: 50%;
        right: 18px;
        width: 10px;
        height: 10px;
        border-right: 2px solid #8B0000;
        border-bottom: 2px solid #8B0000;
        transform: translateY(-65%) rotate(45deg);
        pointer-events: none;
        transition: transform 0.18s ease;
    }

    .assisted-role-wrap::before {
        content: "";
        position: absolute;
        top: 50%;
        right: 42px;
        transform: translateY(-50%);
        width: 1px;
        height: 24px;
        background: rgba(148, 163, 184, 0.24);
        pointer-events: none;
    }

    .assisted-role-wrap.is-open::after {
        transform: translateY(-20%) rotate(225deg);
    }

    .assisted-role-menu {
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
    }

    .assisted-role-wrap.is-open .assisted-role-menu {
        display: grid;
    }

    .assisted-role-option {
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
        box-shadow: 0 12px 22px rgba(15, 23, 42, 0.08), 0 1px 0 rgba(255,255,255,0.82) inset;
    }

    .assisted-role-option:hover {
        transform: translateY(-1px);
        border-color: #8B0000;
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #facc15;
        box-shadow: 0 12px 20px rgba(139, 0, 0, 0.16);
    }

    .assisted-role-option.is-selected {
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #ffffff;
        border-color: #8B0000;
        box-shadow: 0 14px 24px rgba(139, 0, 0, 0.18);
    }

    .assisted-gender-wrap {
        position: relative;
    }

    .assisted-gender-select {
        position: absolute;
        opacity: 0;
        pointer-events: none;
        width: 0;
        height: 0;
        padding: 0;
        border: 0;
        margin: 0;
    }

    .assisted-gender-display {
        width: 100%;
        min-height: 52px;
        padding: 14px 52px 14px 16px;
        border: 1px solid rgba(148, 163, 184, 0.20);
        border-radius: 18px;
        font-size: 14px;
        color: #111111;
        background: linear-gradient(180deg, #ffffff 0%, #fff8f6 100%);
        box-shadow: 0 12px 22px rgba(15, 23, 42, 0.08), inset 0 1px 0 rgba(255,255,255,0.86);
        cursor: pointer;
        font-weight: 600;
        text-align: left;
        transition: all 0.2s ease;
    }

    .assisted-gender-display:hover {
        border-color: rgba(139, 0, 0, 0.28);
        box-shadow: 0 10px 18px rgba(139, 0, 0, 0.05), inset 0 1px 0 rgba(255,255,255,0.86);
    }

    .assisted-gender-display.is-open,
    .assisted-gender-display:focus {
        outline: none;
        border-color: #8B0000;
        box-shadow: 0 0 0 4px rgba(139, 0, 0, 0.06), 0 10px 18px rgba(139, 0, 0, 0.08);
    }

    .assisted-gender-wrap::after {
        content: "";
        position: absolute;
        top: 50%;
        right: 18px;
        width: 10px;
        height: 10px;
        border-right: 2px solid #8B0000;
        border-bottom: 2px solid #8B0000;
        transform: translateY(-65%) rotate(45deg);
        pointer-events: none;
        transition: transform 0.18s ease;
    }

    .assisted-gender-wrap::before {
        content: "";
        position: absolute;
        top: 50%;
        right: 42px;
        transform: translateY(-50%);
        width: 1px;
        height: 24px;
        background: rgba(148, 163, 184, 0.24);
        pointer-events: none;
    }

    .assisted-gender-wrap.is-open::after {
        transform: translateY(-20%) rotate(225deg);
    }

    @media (max-width: 767.98px) {
        .assisted-pair-row {
            grid-template-columns: 1fr;
        }
    }

    .assisted-gender-menu {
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
    }

    .assisted-gender-wrap.is-open .assisted-gender-menu {
        display: grid;
    }

    .assisted-gender-option {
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
        box-shadow: 0 12px 22px rgba(15, 23, 42, 0.08), 0 1px 0 rgba(255,255,255,0.82) inset;
    }

    .assisted-gender-option:hover {
        transform: translateY(-1px);
        border-color: #8B0000;
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #facc15;
        box-shadow: 0 12px 20px rgba(139, 0, 0, 0.16);
    }

    .assisted-gender-option.is-selected {
        background: linear-gradient(135deg, #8B0000, #70131B);
        color: #ffffff;
        border-color: #8B0000;
        box-shadow: 0 14px 24px rgba(139, 0, 0, 0.18);
    }

    .assisted-field,
    .assisted-field-full {
        padding: 14px;
        border-radius: 18px;
        border: 1px solid #e2e8f0;
        background: linear-gradient(180deg, #ffffff, #f8fafc);
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.92);
    }

    .assisted-field-full {
        grid-column: 1 / -1;
    }

    .assisted-field-label {
        display: block;
        margin: 0 0 9px;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.07em;
        color: #64748b;
    }

    .assisted-field .form-control,
    .assisted-field select,
    .assisted-field-full .form-control,
    .assisted-field-full select {
        margin-bottom: 0;
        border-radius: 14px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        min-height: 48px;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.95);
    }

    .assisted-inline-identity {
        display: grid;
        grid-template-columns: 1.2fr 0.8fr;
        gap: 14px;
    }

    .assisted-summary-card {
        display: grid;
        gap: 14px;
        max-width: 360px;
        width: 100%;
        justify-self: end;
    }

    .assisted-summary-card .assisted-panel-body {
        display: block;
    }

    .assisted-intake-shell > .assisted-panel > .assisted-panel-body {
        display: block;
        padding: 28px 30px;
        max-width: 880px;
        margin: 0 auto;
        width: 100%;
    }

    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .mb-3,
    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .mb-2,
    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .d-flex.gap-2,
    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > input.form-control,
    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > div.assisted-registration-note {
        margin-bottom: 16px !important;
    }

    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .mb-3,
    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .mb-2,
    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .d-flex.gap-2,
    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > input.form-control,
    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > div.assisted-registration-note {
        padding: 16px;
    }

    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .mb-3 label,
    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .mb-2 label {
        font-size: 12px !important;
    }

    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .mb-3,
    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .mb-2,
    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .assisted-pair-row,
    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .assisted-field-card,
    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body > input.form-control,
    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body > div.assisted-registration-note {
        border-color: rgba(250, 204, 21, 0.14) !important;
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.08), transparent 34%),
            linear-gradient(180deg, rgba(47, 24, 24, 0.92) 0%, rgba(30, 18, 18, 0.98) 100%) !important;
        box-shadow:
            inset 0 1px 0 rgba(255,255,255,0.04),
            0 12px 24px rgba(0, 0, 0, 0.18) !important;
    }

    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .mb-3.assisted-highlight-card {
        border-color: rgba(250, 204, 21, 0.18) !important;
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.14), transparent 34%),
            linear-gradient(180deg, rgba(74, 24, 31, 0.96) 0%, rgba(52, 18, 23, 0.98) 100%) !important;
    }

    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .assisted-pair-row .assisted-field-card,
    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body > .assisted-field-card {
        border-color: rgba(250, 204, 21, 0.14) !important;
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.08), transparent 34%),
            linear-gradient(180deg, rgba(47, 24, 24, 0.92) 0%, rgba(30, 18, 18, 0.98) 100%) !important;
    }

    html[data-theme="dark"] .assisted-intake-shell .assisted-section-divider span {
        background: rgba(20, 20, 20, 0.9) !important;
        border-color: rgba(250, 204, 21, 0.18) !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] .assisted-intake-shell > .assisted-panel > .assisted-panel-body .form-control,
    html[data-theme="dark"] .assisted-intake-shell .assisted-role-display,
    html[data-theme="dark"] .assisted-intake-shell .assisted-gender-display {
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.08), transparent 36%),
            linear-gradient(180deg, rgba(40, 26, 26, 0.98) 0%, rgba(23, 23, 23, 0.98) 100%) !important;
        color: #f8fafc !important;
        border-color: rgba(250, 204, 21, 0.16) !important;
    }

    .assisted-summary-block {
        padding: 18px;
        border-radius: 20px;
        border: 1px solid rgba(112, 19, 27, 0.10);
        background:
            radial-gradient(circle at top right, rgba(250, 204, 21, 0.16), transparent 34%),
            linear-gradient(180deg, #fffdf8 0%, #fff9fb 48%, #ffffff 100%);
        box-shadow: 0 18px 32px rgba(15, 23, 42, 0.06);
    }

    .assisted-summary-kicker {
        margin: 0 0 8px;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #8b0000;
    }

    .assisted-summary-title {
        margin: 0;
        font-size: 1.25rem;
        font-weight: 900;
        color: #111827;
    }

    .assisted-summary-copy {
        margin: 8px 0 0;
        color: #64748b;
        line-height: 1.6;
        font-size: .93rem;
    }

    .assisted-preview-list {
        display: grid;
        gap: 10px;
        margin-top: 14px;
    }

    .assisted-preview-item {
        display: grid;
        grid-template-columns: 110px minmax(0, 1fr);
        gap: 12px;
        align-items: center;
        padding: 11px 12px;
        border-radius: 14px;
        background: rgba(255,255,255,0.9);
        border: 1px solid rgba(203, 213, 225, 0.7);
    }

    .assisted-preview-item small {
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
    }

    .assisted-preview-item strong {
        color: #111827;
        font-size: 14px;
    }

    .assisted-callout {
        padding: 16px 18px;
        border-radius: 18px;
        background: linear-gradient(180deg, #fff7ed, #fffaf3);
        border: 1px dashed #fdba74;
    }

    .assisted-callout strong {
        display: block;
        margin-bottom: 6px;
        font-size: 12px;
        color: #9a3412;
    }

    .assisted-callout p {
        margin: 0;
        font-size: 12px;
        color: #7c2d12;
        line-height: 1.6;
    }

    .assisted-footer {
        margin-top: 16px;
        padding-top: 16px;
        border-top: 1px dashed #cbd5e1;
    }

    .assisted-save-btn {
        width: 100%;
        min-height: 56px;
        border: none;
        border-radius: 16px;
        background: linear-gradient(135deg, #15803d, #166534 54%, #14532d);
        color: #ffffff;
        font-weight: 900;
        letter-spacing: 0.04em;
        box-shadow: 0 18px 28px rgba(22, 101, 52, 0.24);
    }

    .assisted-footer-link {
        margin-top: 12px;
        text-align: center;
    }

    .assisted-footer-link a {
        font-size: 12px;
        color: #64748b;
        text-decoration: none;
    }

    @media (max-width: 900px) {
        .assisted-intake-shell,
        .assisted-inline-identity {
            grid-template-columns: 1fr;
        }

        .assisted-summary-card {
            max-width: none;
            justify-self: stretch;
        }
    }

    @media (max-width: 640px) {
        .assisted-grid {
            grid-template-columns: 1fr;
        }

        .assisted-preview-item {
            grid-template-columns: 1fr;
            gap: 6px;
        }
    }

    .status-chip {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 7px 12px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 800;
    }

    .status-chip.pending {
        background: #fff7ed;
        border: 1px solid #fdba74;
        color: #9a3412;
    }

    .status-note {
        color: #64748b;
        font-size: 13px;
    }

    html[data-theme="dark"] .registration-kicker {
        color: #fde68a;
    }

    html[data-theme="dark"] .registration-head h3,
    html[data-theme="dark"] .registration-head p,
    html[data-theme="dark"] .status-note {
        color: #ffffff;
    }

    html[data-theme="dark"] .registration-mode-btn {
        background: #70131B;
        border-color: rgba(255, 214, 102, 0.5);
        box-shadow: 0 0 0 1px rgba(255, 214, 102, 0.16), 0 24px 38px rgba(95, 0, 18, 0.34), 0 52px 72px -38px rgba(193, 138, 16, 0.56);
    }

    html[data-theme="dark"] .registration-mode-btn::before {
        background: none;
    }

    html[data-theme="dark"] .registration-mode-btn::after {
        background: linear-gradient(115deg, rgba(250, 204, 21, 0) 0%, rgba(250, 204, 21, 0.46) 45%, rgba(250, 204, 21, 0) 100%);
    }

    html[data-theme="dark"] .registration-mode-btn .eyebrow {
        background: rgba(193, 138, 16, 0.22);
        color: #ffd86b;
    }

    html[data-theme="dark"] .registration-mode-btn h3,
    html[data-theme="dark"] .registration-mode-btn p {
        color: #ffffff;
    }

    html[data-theme="dark"] .status-chip.pending {
        background: rgba(234, 179, 8, 0.16);
        border-color: rgba(250, 204, 21, 0.5);
        color: #fde68a;
    }

    html[data-theme="dark"] .registration-actions .btn {
        background: rgba(255, 255, 255, 0.96);
        color: #70131B;
        border-color: rgba(250, 204, 21, 0.42);
    }

    @media (max-width: 860px) {
        .registration-actions {
            justify-content: flex-start;
        }

        .registration-head-main {
            flex-direction: column;
        }
    }

    @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
    @keyframes umModeFloat {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-4px); }
    }
    @keyframes intakeFloat {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-5px); }
    }
    @keyframes fingerPulse {
        0%, 100% { transform: scale(1); opacity: 0.95; }
        50% { transform: scale(1.05); opacity: 1; }
    }
    @keyframes scan-animation {
        0% { top: 16%; opacity: 0.9; }
        50% { top: 78%; opacity: 1; }
        100% { top: 16%; opacity: 0.9; }
    }
    @keyframes slideInRight { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
    /* --- Applicant Reference Panel --- */
    #applicantRefModal .applicant-modal-shell {
        width: min(680px, 100%);
        transition: width 0.3s ease;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result {
        width: min(1040px, 100%);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow {
        width: min(1080px, 100%);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-modal-body {
        padding: 18px 18px 14px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-panel {
        max-width: 100%;
        gap: 10px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-medical-condition-section.show {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-medical-condition-section.show .applicant-screening-panel {
        width: 100%;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid {
        grid-template-columns: 1fr;
    }

    #applicantRefModal .applicant-modal-shell.is-final-review-workflow {
        width: min(1120px, 100%);
    }

    #applicantRefModal .applicant-modal-shell.is-final-review-workflow:not(.has-lookup-result) {
        width: min(1000px, calc(100vw - 40px));
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-modal-body {
        padding: 18px 18px 14px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-panel {
        max-width: 100%;
        gap: 10px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup {
        width: min(1040px, 100%);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-modal-body {
        padding: 18px 18px 14px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-ref-panel {
        max-width: 100%;
        gap: 12px;
    }

    .applicant-ref-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        align-items: stretch;
    }
    .applicant-ref-col {
        display: flex;
        flex-direction: column;
        gap: 14px;
        padding: 20px;
        border-radius: 16px;
        border: 1px solid rgba(112, 19, 27, 0.13);
        background: linear-gradient(180deg, #ffffff, #f8fafc);
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.9), 0 10px 24px rgba(15, 23, 42, 0.05);
    }
    .applicant-ref-kicker {
        margin: 0 0 3px;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #8b0000;
    }
    .applicant-ref-title {
        margin: 0;
        font-size: 16px;
        font-weight: 800;
        color: #0f172a;
    }
    .applicant-ref-copy {
        margin: 4px 0 0;
        font-size: 13px;
        color: #64748b;
        line-height: 1.5;
    }
    .applicant-ref-input {
        width: 100%;
        min-height: 52px;
        padding: 14px 16px;
        border: 1px solid rgba(112, 19, 27, 0.18);
        border-radius: 14px;
        font-size: 14px;
        font-weight: 700;
        color: #111827;
        background: linear-gradient(180deg, #ffffff, #fff8f6);
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06), inset 0 1px 0 rgba(255,255,255,0.9);
        transition: border-color .2s ease, box-shadow .2s ease;
        margin-bottom: 0;
        outline: none;
    }
    .applicant-ref-input:focus {
        border-color: rgba(112, 19, 27, 0.42);
        box-shadow: 0 0 0 3px rgba(112, 19, 27, 0.08), 0 8px 18px rgba(15, 23, 42, 0.08);
    }
    .applicant-ref-status {
        padding: 10px 12px;
        border-radius: 10px;
        font-size: 12px;
        font-weight: 700;
        line-height: 1.5;
        display: none;
    }
    .applicant-ref-status.info    { display:block; background:#eff6ff; border:1px solid #bfdbfe; color:#1d4ed8; }
    .applicant-ref-status.success { display:block; background:#ecfdf5; border:1px solid #a7f3d0; color:#047857; }
    .applicant-ref-status.error   { display:block; background:#fff1f2; border:1px solid #fecdd3; color:#be123c; }
    .applicant-ref-mode {
        width: 100%;
        display: flex;
        flex-direction: column;
        gap: 14px;
        align-items: center;
    }

    .applicant-workflow-grid {
        width: min(760px, 100%);
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 14px;
    }

    .employee-management-grid {
        width: min(760px, 100%);
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    #applicantRefDefault .applicant-ref-copy {
        width: 100%;
        text-align: center;
    }

    #applicantRefDefault .applicant-ref-copy h4 {
        margin: 0;
        color: #172033;
        font-size: 20px;
        line-height: 1.2;
    }

    #applicantRefDefault .applicant-ref-copy .applicant-ref-copy-subtitle {
        margin: 5px 0 0;
    }

    .applicant-workflow-card {
        position: relative;
        overflow: hidden;
        min-width: 0;
        min-height: 176px;
        border: 1px solid #e7a900;
        border-radius: 16px;
        background: linear-gradient(155deg, #ffffff 0%, #fffafa 100%);
        color: #172033 !important;
        text-align: left;
        padding: 15px 18px;
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        justify-content: flex-start;
        gap: 10px;
        box-shadow: 0 10px 24px rgba(112, 19, 27, 0.08);
        transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease, background .18s ease, color .18s ease;
    }

    .applicant-workflow-card::before {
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
        transition: transform 1.2s ease;
        z-index: 0;
        pointer-events: none;
    }

    .applicant-workflow-card:hover,
    .applicant-workflow-card:focus-visible {
        transform: translateY(-2px);
        border-color: #facc15;
        background: #facc15;
        color: #70131B !important;
        box-shadow: 0 16px 28px rgba(112, 19, 27, 0.18);
        outline: none;
    }

    .applicant-workflow-card:hover::before,
    .applicant-workflow-card:focus-visible::before {
        transform: translateX(135%);
    }

    .applicant-workflow-icon {
        width: 50px;
        height: 40px;
        flex: 0 0 40px;
        display: grid !important;
        place-items: center;
        border-radius: 9px;
        background: #8b0015;
        color: #ffffff !important;
        position: relative;
        z-index: 1;
    }

    .applicant-workflow-icon svg {
        width: 23px;
        height: 23px;
        stroke-width: 1.9;
        color: inherit !important;
        stroke: currentColor !important;
    }

    .applicant-workflow-copy {
        display: flex !important;
        flex-direction: column;
        align-items: flex-start;
        gap: 5px;
        width: 100%;
        padding: 0 24px 25px 0;
        position: relative;
        z-index: 1;
    }

    .applicant-workflow-copy strong {
        display: block;
        color: inherit !important;
        font-size: 14px;
        line-height: 1.25;
        font-weight: 900;
        margin: 0;
    }

    .applicant-workflow-copy small {
        display: block;
        color: #475569;
        font-size: 11px;
        font-weight: 500;
        line-height: 1.4;
    }

    .applicant-workflow-arrow {
        position: absolute;
        right: 15px;
        bottom: 14px;
        width: 32px;
        height: 32px;
        display: grid !important;
        place-items: center;
        border-radius: 50%;
        background: #8b0015;
        color: #ffffff !important;
        box-shadow: 0 5px 12px rgba(112, 19, 27, 0.2);
        z-index: 1;
    }

    .applicant-workflow-arrow svg {
        width: 17px;
        height: 17px;
        stroke-width: 2;
        color: inherit !important;
        stroke: currentColor !important;
    }

    .applicant-final-review-list {
        width: min(920px, 100%);
        display: none;
        flex-direction: column;
        gap: 16px;
        margin-top: -8px;
    }

    #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-modal-body {
        justify-content: flex-start !important;
        min-height: 0 !important;
        padding-top: 26px !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .applicant-modal-body {
        justify-content: flex-start !important;
        min-height: 0 !important;
        padding-top: 26px !important;
    }

    .applicant-final-review-list.is-visible {
        display: flex;
    }

    .employee-draft-list {
        width: min(920px, 100%);
    }

    .employee-draft-back-row {
        display: flex;
        width: 100%;
        margin-bottom: 2px;
    }

    .employee-draft-card {
        grid-template-columns: minmax(250px, 1fr) minmax(220px, .85fr) auto;
    }

    .employee-draft-card .employee-draft-date {
        display: block;
        margin-bottom: 4px;
        font-size: 12px;
    }

    .employee-draft-card .employee-draft-resume-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        white-space: nowrap;
    }

    .employee-draft-card .employee-draft-resume-btn svg {
        width: 17px;
        height: 17px;
    }

    .employee-draft-card .employee-draft-resume-btn:hover,
    .employee-draft-card .employee-draft-resume-btn:focus-visible,
    .employee-draft-card .employee-draft-resume-btn:hover span,
    .employee-draft-card .employee-draft-resume-btn:focus-visible span,
    .employee-draft-card .employee-draft-resume-btn:hover svg,
    .employee-draft-card .employee-draft-resume-btn:focus-visible svg {
        color: #70131b !important;
        stroke: currentColor;
    }

    .applicant-final-review-toolbar {
        display: flex;
        gap: 10px;
        align-items: center;
        width: 100%;
    }

    .applicant-final-review-search {
        width: 100%;
        min-height: 50px;
        border: 1px solid rgba(112, 19, 27, 0.18);
        border-radius: 14px;
        padding: 0 54px 0 60px;
        font-weight: 800;
        color: #1f2937;
        outline: none;
        background: linear-gradient(180deg, #ffffff, #fffefe);
        box-shadow: 0 12px 26px rgba(112, 19, 27, 0.05);
        box-sizing: border-box;
    }

    .applicant-final-review-search::placeholder {
        color: #94a3b8;
        opacity: 1;
    }

    .applicant-final-review-search:focus {
        border-color: rgba(112, 19, 27, 0.32);
        box-shadow: 0 0 0 3px rgba(112, 19, 27, 0.06), 0 12px 26px rgba(112, 19, 27, 0.07);
    }

    .applicant-final-review-search-wrap {
        position: relative;
        flex: 1 1 0;
        min-width: 0;
        display: block;
    }

    .applicant-final-review-search-wrap > svg {
        position: absolute;
        left: 18px;
        top: 50%;
        transform: translateY(-50%);
        width: 17px;
        height: 17px;
        color: #8b1722;
        pointer-events: none;
        z-index: 3;
    }

    .applicant-final-review-search-wrap::after {
        content: '';
        position: absolute;
        left: 46px;
        top: 50%;
        width: 1px;
        height: 24px;
        background: rgba(112, 19, 27, 0.18);
        transform: translateY(-50%);
        z-index: 3;
        pointer-events: none;
    }

    .applicant-final-review-search-wrap .voice-field-wrap {
        width: 100%;
        display: block;
        position: relative;
    }

    .applicant-final-review-search-wrap .voice-field-wrap .applicant-final-review-search {
        padding-left: 60px !important;
        padding-right: 58px !important;
    }

    .applicant-final-review-search-wrap .voice-field-inline-mic {
        right: 12px;
        top: 50%;
        width: 28px;
        height: 28px;
        min-width: 28px;
        min-height: 28px;
        transform: translateY(-50%);
        border: 1px solid rgba(112, 19, 27, 0.08);
        background: #e8bec1;
        color: #8b1722;
        box-shadow: none;
    }

    .applicant-final-review-search-wrap .voice-field-inline-mic:hover,
    .applicant-final-review-search-wrap .voice-field-inline-mic:focus-visible {
        background: #facc15;
        color: #70131B;
        border-color: #facc15;
    }

    .applicant-final-review-card {
        display: grid;
        grid-template-columns: minmax(250px, 1fr) minmax(210px, 0.8fr) auto;
        gap: 12px;
        align-items: center;
        padding: 18px;
        border: 1px solid rgba(112, 19, 27, 0.15);
        border-radius: 18px;
        background: rgba(255, 250, 250, 0.92);
        margin-bottom: 4px;
        transition: transform .18s ease, background .18s ease, border-color .18s ease, box-shadow .18s ease;
    }

    .applicant-final-review-card:hover,
    .applicant-final-review-card:focus-within {
        transform: translateY(-2px);
        border-color: rgba(112, 19, 27, 0.32);
        background: linear-gradient(180deg, #fff7ed 0%, #fff1f2 100%);
        box-shadow: 0 16px 28px rgba(112, 19, 27, 0.14);
    }

    .applicant-final-review-person {
        display: grid;
        grid-template-columns: 48px minmax(0, 1fr);
        gap: 12px;
        align-items: center;
    }

    .applicant-final-review-avatar {
        width: 48px;
        height: 48px;
        border-radius: 999px;
        display: grid;
        place-items: center;
        overflow: hidden;
        border: 2px solid rgba(250, 204, 21, .72);
        background: linear-gradient(135deg, #fff1f2, #fee2e2);
        color: #70131B;
        font-size: 15px;
        font-weight: 900;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .12);
    }

    .applicant-final-review-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .applicant-final-review-reference-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: fit-content;
        min-height: 34px;
        padding: 7px 12px;
        border-radius: 999px;
        border: 1px solid rgba(112, 19, 27, 0.16);
        background: #fff7ed;
        color: #70131b !important;
        font-size: 13px;
        font-weight: 900;
        letter-spacing: 0.01em;
    }

    .applicant-final-review-card small,
    .applicant-final-review-card span {
        display: block;
    }

    .employee-draft-card .applicant-final-review-avatar {
        display: grid;
        place-items: center;
        flex-shrink: 0;
    }

    .applicant-final-review-card small {
        color: #64748b;
        font-size: 10px;
        font-weight: 900;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    .applicant-final-review-card strong,
    .applicant-final-review-card span {
        color: #111827;
        font-weight: 900;
        font-size: 13px;
    }

    .applicant-final-review-btn,
    .applicant-final-review-back {
        position: relative;
        overflow: hidden;
        min-height: 42px;
        border-radius: 14px;
        border: 1px solid #70131B;
        background: #70131B;
        color: #facc15 !important;
        font-weight: 900;
        padding: 0 16px;
        transition: transform .18s ease, background .18s ease, color .18s ease, border-color .18s ease;
    }

    .applicant-final-review-btn::after {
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
        transition: transform 1.2s ease;
        pointer-events: none;
    }

    .applicant-final-review-btn > *,
    .applicant-final-review-btn {
        isolation: isolate;
    }

    .applicant-final-review-btn > * {
        position: relative;
        z-index: 1;
    }

    .applicant-final-review-btn span {
        color: inherit !important;
    }

    .applicant-final-review-toolbar .applicant-final-review-btn {
        flex: 0 0 210px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 50px;
        white-space: nowrap;
    }

    .applicant-final-review-toolbar .applicant-final-review-refresh-btn {
        flex: 0 0 56px;
        width: 56px;
        padding: 0;
    }

    .applicant-final-review-toolbar .applicant-final-review-refresh-btn svg {
        width: 18px;
        height: 18px;
        fill: none;
        stroke: currentColor;
    }

    .applicant-final-review-toolbar .applicant-final-review-btn span {
        display: inline;
        white-space: nowrap;
    }

    .applicant-final-review-toolbar .applicant-final-review-btn svg {
        width: 17px;
        height: 17px;
    }

    .applicant-final-review-btn:hover,
    .applicant-final-review-back:hover {
        transform: translateY(-1px);
        background: #facc15;
        color: #70131B !important;
        border-color: #facc15;
    }

    .applicant-final-review-btn:hover::after,
    .applicant-final-review-btn:focus-visible::after {
        transform: translateX(135%);
    }

    .applicant-final-review-back {
        display: none;
        align-self: flex-start;
        background: #ffffff;
        color: #70131b !important;
        border-color: rgba(112, 19, 27, 0.18);
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
    }

    .applicant-final-review-back.is-visible {
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .applicant-final-review-action-row {
        display: none;
        align-items: center;
        justify-content: flex-start;
        gap: 10px;
        width: 100%;
        margin: -4px 0 6px;
    }

    #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-action-row {
        position: sticky;
        top: -18px;
        z-index: 95;
        display: flex;
        flex-wrap: wrap;
        padding: 10px 0;
        background: rgba(248, 250, 252, 0.92);
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
    }

    .applicant-final-review-action-separator {
        display: none;
        width: 1px;
        height: 34px;
        background: rgba(112, 19, 27, 0.18);
    }

    #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-action-row:has(.applicant-documents-trigger.is-visible) .applicant-final-review-action-separator {
        display: inline-block;
    }

    #applicantFinalReviewRows {
        min-height: 96px;
    }

    .applicant-final-review-empty {
        display: none;
        min-height: 92px;
        align-items: center;
        justify-content: center;
        padding: 18px;
        border: 1px dashed rgba(112, 19, 27, 0.22);
        border-radius: 18px;
        background: rgba(255, 250, 250, 0.72);
        color: #64748b;
        font-size: 13px;
        font-weight: 800;
        text-align: center;
    }

    .applicant-final-review-empty.is-visible {
        display: flex;
    }

    .applicant-final-review-pagination {
        display: none;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-top: 12px;
        padding: 14px 18px;
        border: 1px solid #edf2f7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 10px 24px rgba(15, 23, 42, 0.04);
    }

    .applicant-final-review-pagination.is-visible {
        display: flex;
    }

    .applicant-final-review-page-btn {
        min-width: 38px;
        min-height: 38px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        font-size: 12px;
        font-weight: 900;
        padding: 0 12px;
        transition: transform .18s ease, background .18s ease, color .18s ease, border-color .18s ease, box-shadow .18s ease;
    }

    .applicant-final-review-page-btn:hover:not(:disabled) {
        transform: translateY(-1px);
        background: #fff7ed;
        border-color: #f8cfd4;
        color: #70131B;
        box-shadow: 0 10px 20px rgba(112, 19, 27, .10);
    }

    .applicant-final-review-page-btn:disabled {
        opacity: .45;
        cursor: not-allowed;
    }

    .applicant-final-review-page-label {
        min-width: 38px;
        min-height: 38px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0 12px;
        border-radius: 8px;
        background: #7f0010;
        color: #ffffff;
        font-size: 12px;
        font-weight: 900;
    }

    .applicant-final-review-pagination-summary,
    .applicant-final-review-per-page {
        color: #64748b;
        font-size: 12px;
        font-weight: 900;
        white-space: nowrap;
    }

    .applicant-final-review-per-page {
        min-height: 38px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        padding: 0 34px 0 12px;
        appearance: none;
        cursor: pointer;
        background-image:
            linear-gradient(45deg, transparent 50%, #70131B 50%),
            linear-gradient(135deg, #70131B 50%, transparent 50%);
        background-position:
            calc(100% - 17px) 50%,
            calc(100% - 11px) 50%;
        background-size: 6px 6px, 6px 6px;
        background-repeat: no-repeat;
        transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease;
    }

    .applicant-final-review-per-page:hover,
    .applicant-final-review-per-page:focus {
        outline: none;
        transform: translateY(-1px);
        border-color: rgba(112, 19, 27, .32);
        box-shadow: 0 10px 20px rgba(112, 19, 27, .10);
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
        min-width: 126px;
        z-index: 90;
    }
    .premium-select-button {
        position: relative;
        width: 100%;
        min-height: 38px;
        display: inline-flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 0 12px;
        border-radius: 6px;
        border: 1px solid rgba(148, 163, 184, .34);
        background: #ffffff;
        color: #70131b;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        box-shadow: 0 8px 18px rgba(15, 23, 42, .08);
        transition: background-color .18s ease, border-color .18s ease, box-shadow .18s ease, color .18s ease, transform .18s ease;
    }
    .premium-select-button::after {
        content: "";
        width: 8px;
        height: 8px;
        flex: 0 0 8px;
        border-right: 2px solid #70131b;
        border-bottom: 2px solid #70131b;
        transform: rotate(45deg) translateY(-2px);
        transition: transform .18s ease, border-color .18s ease;
    }
    .premium-select-shell.is-open .premium-select-button::after {
        transform: rotate(225deg) translateY(-2px);
    }
    .premium-select-button:hover,
    .premium-select-button:focus-visible,
    .premium-select-shell.is-open .premium-select-button {
        border-color: #facc15;
        background: #fff8e6;
        color: #70131b;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .12), 0 10px 20px rgba(112, 19, 27, .12);
        outline: none;
        transform: translateY(-1px);
    }
    .premium-select-button:hover::after,
    .premium-select-button:focus-visible::after,
    .premium-select-shell.is-open .premium-select-button::after {
        border-color: #70131b;
    }
    .premium-select-menu {
        position: absolute;
        z-index: 100;
        top: calc(100% + 8px);
        left: 0;
        right: 0;
        display: none;
        flex-direction: column;
        gap: 6px;
        max-height: 260px;
        padding: 8px;
        overflow-y: auto;
        border-radius: 8px;
        border: 1px solid rgba(112, 19, 27, .18);
        background: #ffffff;
        box-shadow: 0 18px 36px rgba(15, 23, 42, .16);
    }
    .premium-select-shell.is-open .premium-select-menu { display: flex; }
    .premium-select-option {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        width: 100%;
        min-height: 34px;
        border: 1px solid rgba(148, 163, 184, .42);
        border-radius: 6px;
        background: #ffffff;
        color: #70131b;
        font-size: 12px;
        font-weight: 900;
        text-align: left;
        padding: 0 12px;
        cursor: pointer;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease, box-shadow .18s ease, transform .18s ease;
    }
    .premium-select-option::after {
        content: "";
        position: absolute;
        z-index: -1;
        top: -40%;
        left: -135%;
        width: 48%;
        height: 180%;
        background: linear-gradient(105deg, rgba(255, 247, 181, 0) 0%, rgba(255, 247, 181, .72) 48%, rgba(255, 247, 181, 0) 100%);
        transform: skewX(-18deg);
        pointer-events: none;
    }
    .premium-select-option:hover,
    .premium-select-option:focus-visible {
        background: #facc15;
        color: #70131b;
        border-color: #facc15;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .18);
        outline: none;
        transform: translateY(-1px);
    }
    .premium-select-option:hover::after,
    .premium-select-option:focus-visible::after {
        animation: premiumSelectSweep .85s ease both;
    }
    .premium-select-option.is-selected {
        background: #70131b;
        color: #ffffff;
        border-color: #70131b;
        box-shadow: none;
        transform: none;
    }
    .premium-select-option.is-selected:hover,
    .premium-select-option.is-selected:focus-visible {
        background: #facc15;
        color: #70131b;
        border-color: #facc15;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .18);
        transform: translateY(-1px);
    }
    .premium-select-option:disabled {
        display: none;
    }
    @keyframes premiumSelectSweep {
        from { left: -135%; }
        to { left: 150%; }
    }

    .applicant-final-review-pagination-controls {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        color: #64748b;
        font-size: 12px;
        font-weight: 900;
    }

    .applicant-ref-status.encoded {
        display: block;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        color: #9a3412;
    }

    @media (max-width: 760px) {
        .applicant-workflow-grid {
            grid-template-columns: 1fr;
        }

        .applicant-final-review-toolbar {
            flex-direction: column;
            align-items: stretch;
        }

        .applicant-final-review-toolbar .applicant-final-review-btn {
            width: auto;
        }

        .applicant-final-review-toolbar > .applicant-final-review-btn {
            flex: 0 0 52px;
            min-height: 52px;
        }

        .applicant-final-review-toolbar {
            display: grid;
            grid-template-columns: 52px minmax(0, 1fr);
            gap: 10px;
        }

        .applicant-final-review-search-wrap {
            grid-column: 1 / -1;
        }

        .applicant-final-review-toolbar .applicant-final-review-refresh-btn {
            width: 52px;
            padding: 0;
        }

        .applicant-final-review-card {
            grid-template-columns: 1fr;
        }

        .applicant-final-review-card .applicant-final-review-btn,
        .applicant-final-review-back {
            width: 100%;
        }
    }

    .applicant-ref-copy {
        width: 100%;
        max-width: 460px;
        text-align: center;
    }

    .applicant-ref-copy .applicant-ref-kicker {
        margin: 0 0 6px;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #8b0000;
    }

    .applicant-ref-copy h4 {
        margin: 0 0 8px;
        font-size: 20px;
        font-weight: 900;
        color: #111827;
    }

    .applicant-ref-copy p {
        margin: 0;
        font-size: 13px;
        line-height: 1.55;
        color: #64748b;
    }

    .applicant-ref-lookup-row {
        display: flex;
        flex-direction: column;
        gap: 12px;
        width: 100%;
    }

    .applicant-ref-instruction {
        position: relative;
        display: flex;
        align-items: center;
        gap: 12px;
        min-height: 88px;
        padding: 14px 15px;
        border-radius: 16px;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        color: #9a3412;
        font-size: 0;
        line-height: 1.5;
        box-shadow: 0 8px 18px rgba(180, 83, 9, 0.10);
    }

    .applicant-ref-panel { position: relative; }

    .applicant-ref-instruction strong {
        display: block;
        margin-bottom: 4px;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.06em;
        text-transform: uppercase;
    }

    .applicant-ref-instruction > strong:not(.applicant-ref-help-title) {
        display: none;
    }

    .applicant-ref-help-title {
        display: block;
        margin-bottom: 5px;
        color: #9a3412;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.06em;
        text-transform: uppercase;
    }

    .applicant-ref-help-copy {
        display: block;
        flex: 1 1 auto;
        color: #9a3412;
        font-size: 12px;
        line-height: 1.5;
    }

    .applicant-ref-help-copy strong {
        display: inline;
        margin: 0;
        font-size: inherit;
        letter-spacing: 0;
        text-transform: none;
    }

    #applicantRefEntry.is-reference-lookup .applicant-ref-field {
        order: 1;
    }

    #applicantRefEntry.is-reference-lookup .applicant-ref-instruction {
        order: 2;
        min-height: 0;
        margin-top: -7px;
        padding: 0;
        border: 0;
        background: transparent;
        box-shadow: none;
    }

    #applicantRefEntry.is-reference-lookup .applicant-ref-help-copy {
        color: #64748b;
        font-size: 12px;
    }

    #applicantRefEntry.is-reference-verification > :not(#applicantReferenceVerification) {
        display: none !important;
    }

    .applicant-reference-verification {
        width: min(650px, 100%);
        margin: 0 auto;
        padding: 16px;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        background: #ffffff;
        box-shadow: 0 14px 32px rgba(15, 23, 42, 0.08);
    }

    .applicant-reference-verification[hidden] {
        display: none !important;
    }

    .certificate-request-grid[hidden],
    .certificate-request-identity[hidden],
    .applicant-reference-verification.is-certificate-request .applicant-reference-verification-person .applicant-reference-record-found,
    .applicant-reference-verification.is-certificate-request .applicant-reference-verification-person .applicant-reference-status-badge,
    .applicant-reference-verification.is-certificate-request .applicant-reference-verification-grid:not(.certificate-request-grid),
    .applicant-reference-verification.is-certificate-request .approved-clearance-review {
        display: none !important;
    }

    .certificate-request-identity,
    .certificate-request-date {
        color: #52647d;
        font-size: 12px;
        line-height: 1.5;
        overflow-wrap: anywhere;
    }

    html[data-theme="dark"] .certificate-request-identity,
    html[data-theme="dark"] .certificate-request-date {
        color: #cbd5e1;
    }

    .applicant-reference-verification-person {
        display: flex;
        align-items: center;
        gap: 14px;
        margin: 0 4px 16px;
    }

    .applicant-reference-verification-avatar {
        position: relative;
        overflow: hidden;
        width: 58px;
        height: 58px;
        flex: 0 0 58px;
        display: grid;
        place-items: center;
        border-radius: 50%;
        background: #fbe8eb;
        color: #821126;
        font-size: 20px;
        font-weight: 900;
    }

    .applicant-reference-verification-avatar img {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        border-radius: inherit;
        object-fit: cover;
    }

    .applicant-reference-verification-person-copy {
        min-width: 0;
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 7px;
    }

    .applicant-reference-verification-person-copy strong {
        color: #172033;
        font-size: 17px;
        line-height: 1.25;
        overflow-wrap: anywhere;
    }

    .applicant-reference-record-found {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 8px;
        border-radius: 6px;
        background: #dcfce7;
        color: #166534;
        font-size: 11px;
        font-weight: 800;
    }

    .applicant-reference-verification-badges {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
    }

    .applicant-reference-status-badge,
    .applicant-reference-type-badge {
        display: inline-flex;
        align-items: center;
        min-height: 22px;
        padding: 3px 8px;
        border: 1px solid #e2e8f0;
        border-radius: 999px;
        font-size: 10px;
        font-weight: 800;
        line-height: 1.2;
    }

    .applicant-reference-status-badge {
        border-color: #fde68a;
        background: #fffbeb;
        color: #92400e;
    }

    .applicant-reference-type-badge {
        border-color: #fecdd3;
        background: #fff1f2;
        color: #9f1239;
    }

    .applicant-reference-record-found svg {
        width: 14px;
        height: 14px;
        stroke-width: 2.5;
    }

    .applicant-reference-verification-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        padding: 12px;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #fbfcfe;
    }

    .applicant-reference-verification-item {
        min-width: 0;
        min-height: 66px;
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 9px 10px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
    }

    .applicant-reference-verification-item-icon {
        width: 40px;
        height: 40px;
        flex: 0 0 40px;
        display: grid;
        place-items: center;
        border-radius: 9px;
        background: #f9e9eb;
        color: #821126;
    }

    .applicant-reference-verification-item-icon svg {
        width: 20px;
        height: 20px;
    }

    .applicant-reference-verification-item-copy {
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .applicant-reference-verification-item-copy small {
        color: #64748b;
        font-size: 10px;
        font-weight: 800;
        line-height: 1.2;
        text-transform: uppercase;
    }

    .applicant-reference-verification-item-copy strong {
        color: #172033;
        font-size: 13px;
        font-weight: 700;
        line-height: 1.3;
        overflow-wrap: anywhere;
    }

    .applicant-reference-form-status.is-ready {
        color: #166534;
    }

    .applicant-reference-form-status.is-missing {
        color: #9a3412;
    }

    .applicant-reference-form-warning {
        margin: 12px 0 0;
        padding: 10px 12px;
        border: 1px solid #fed7aa;
        border-radius: 9px;
        background: #fff7ed;
        color: #9a3412;
        font-size: 12px;
        line-height: 1.45;
    }

    .applicant-reference-form-warning[hidden] {
        display: none !important;
    }

    .applicant-reference-verification-actions {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 16px;
    }

    .applicant-reference-verification-actions button {
        min-width: 120px;
        min-height: 42px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 0 16px;
        border: 1px solid #cbd5e1;
        border-radius: 9px;
        background: #ffffff;
        color: #334155;
        font-size: 13px;
        font-weight: 800;
        transition: background .18s ease, color .18s ease, border-color .18s ease, transform .18s ease;
    }

    .applicant-reference-verification-actions button:hover,
    .applicant-reference-verification-actions button:focus-visible {
        border-color: #8b0015;
        background: #fff7ed;
        color: #8b0015;
        outline: none;
    }

    .applicant-reference-verification-actions .applicant-reference-continue {
        border-color: #8b0015;
        background: #8b0015;
        color: #ffffff;
    }

    .applicant-reference-verification-actions .applicant-reference-continue:hover,
    .applicant-reference-verification-actions .applicant-reference-continue:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
    }

    .applicant-reference-verification-actions .applicant-reference-continue:disabled {
        border-color: #cbd5e1;
        background: #e2e8f0;
        color: #64748b;
        box-shadow: none;
        cursor: not-allowed;
    }

    .applicant-reference-verification-actions svg {
        width: 17px;
        height: 17px;
    }

    .applicant-reference-verification-actions button[hidden] {
        display: none !important;
    }

    @media (max-width: 600px) {
        .applicant-reference-verification {
            padding: 13px;
        }

        .applicant-reference-verification-grid {
            grid-template-columns: minmax(0, 1fr);
        }

        .applicant-reference-verification-actions button {
            min-width: 0;
            flex: 1 1 0;
        }
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-verification {
        border-color: rgba(250, 204, 21, .2);
        background: #111827;
        box-shadow: 0 14px 32px rgba(0, 0, 0, .28);
        color: #f8fafc;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-verification-person-copy strong,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-verification-item-copy strong {
        color: #f8fafc;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-verification-avatar {
        background: rgba(112, 19, 27, .55);
        color: #fda4af;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-record-found {
        border: 1px solid rgba(52, 211, 153, .28);
        background: rgba(6, 95, 70, .34);
        color: #bbf7d0;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-status-badge {
        border-color: rgba(250, 204, 21, .28);
        background: rgba(120, 82, 0, .22);
        color: #fde68a;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-type-badge {
        border-color: rgba(251, 113, 133, .28);
        background: rgba(136, 19, 55, .28);
        color: #fecdd3;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-verification-grid {
        border-color: rgba(148, 163, 184, .2);
        background: #0f172a;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-verification-item {
        border-color: rgba(148, 163, 184, .2);
        background: #1e293b;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-verification-item-icon {
        background: rgba(112, 19, 27, .5);
        color: #fda4af;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-verification-item-copy small {
        color: #94a3b8;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-form-status.is-ready {
        color: #86efac;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-form-status.is-missing {
        color: #fdba74;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-form-warning {
        border-color: rgba(248, 113, 113, .35);
        background: rgba(127, 29, 29, .28);
        color: #fecaca;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-verification-actions button:not(.applicant-reference-continue) {
        border-color: rgba(148, 163, 184, .3);
        background: #1e293b;
        color: #f8fafc;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-verification-actions button:not(.applicant-reference-continue):hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell .applicant-reference-verification-actions button:not(.applicant-reference-continue):focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
    }

    html[data-theme="dark"] #applicantRefModal #applicantRefStatus.ocr-status.is-visible[hidden] {
        display: none !important;
        height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
    }

    .applicant-ref-toggle-btn,
    .applicant-ref-action-btn {
        width: 100%;
        min-height: 58px;
        border-radius: 14px;
        border: 1px solid transparent;
        font-size: 14px;
        font-weight: 900;
        cursor: pointer;
        transition: transform .18s ease, box-shadow .18s ease, background .18s ease, color .18s ease, border-color .18s ease, filter .18s ease;
    }

    .applicant-ref-toggle-btn {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        padding: 0 20px;
        overflow: hidden;
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #facc15;
        border-color: rgba(112, 19, 27, 0.46);
        box-shadow: 0 12px 24px rgba(112, 19, 27, 0.22);
    }

    .applicant-ref-toggle-btn:hover,
    .applicant-ref-toggle-btn:focus {
        transform: translateY(-1px);
        background: linear-gradient(135deg, #facc15, #fde68a);
        color: #70131B;
        border-color: #facc15;
        box-shadow: 0 14px 24px rgba(112, 19, 27, 0.18);
        outline: none;
    }

    .applicant-ref-toggle-btn::after {
        content: "";
        position: absolute;
        inset: 0;
        background: linear-gradient(120deg, rgba(255, 255, 255, 0) 0%, rgba(255, 248, 196, 0.45) 50%, rgba(255, 255, 255, 0) 100%);
        transform: translateX(-140%);
        transition: transform .95s ease;
        pointer-events: none;
    }

    .applicant-ref-toggle-btn:hover::after,
    .applicant-ref-toggle-btn:focus::after {
        transform: translateX(140%);
    }

    .applicant-ref-toggle-btn svg,
    .applicant-ref-toggle-btn span {
        position: relative;
        z-index: 1;
    }

    .applicant-ref-toggle-btn svg {
        width: 18px;
        height: 18px;
        flex: 0 0 auto;
    }

    .applicant-ref-panel {
        width: 100%;
        display: none;
        flex-direction: column;
        gap: 12px;
        align-items: stretch;
        max-width: 760px;
    }

    .applicant-ref-panel.is-visible {
        display: flex;
    }

    #applicantRefModal .has-lookup-result .applicant-ref-panel {
        max-width: 960px;
    }

    .applicant-ref-field label {
        display: block;
        margin: 0 0 6px;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #64748b;
    }

    .applicant-ref-input {
        width: 100%;
        min-height: 48px;
        padding: 12px 14px;
        border: 1px solid rgba(112, 19, 27, 0.15);
        border-radius: 12px;
        background: linear-gradient(180deg, #ffffff, #fff8f6);
        color: #111827;
        font-size: 14px;
        font-weight: 700;
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06), inset 0 1px 0 rgba(255,255,255,0.9);
        transition: border-color .2s ease, box-shadow .2s ease;
        outline: none;
    }
    .applicant-ref-input:focus {
        border-color: rgba(112, 19, 27, 0.42);
        box-shadow: 0 0 0 3px rgba(112, 19, 27, 0.08), 0 8px 18px rgba(15, 23, 42, 0.08);
    }

    .applicant-ref-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .applicant-ref-actions.has-draft-action {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }

    .applicant-ref-cancel-btn {
        background: #f1f5f9;
        color: #334155;
        border-color: #cbd5e1;
    }

    .applicant-ref-cancel-btn:hover,
    .applicant-ref-cancel-btn:focus {
        background: #e2e8f0;
        border-color: #b8c2d3;
        outline: none;
    }

    .applicant-ref-find-btn {
        position: relative;
        overflow: hidden;
        background: #70131b;
        color: #facc15;
        border-color: #facc15;
        box-shadow: 0 12px 24px rgba(127, 29, 29, 0.24);
        isolation: isolate;
        transition: background .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }

    .applicant-ref-find-btn::after {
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
        transition: transform 1.2s ease;
        pointer-events: none;
    }

    .applicant-ref-find-btn:hover,
    .applicant-ref-find-btn:focus {
        background: #facc15;
        transform: translateY(-1px);
        box-shadow: 0 16px 28px rgba(127, 29, 29, 0.3);
        color: #70131b;
        outline: none;
    }

    .applicant-ref-find-btn:hover::after,
    .applicant-ref-find-btn:focus::after {
        transform: translateX(135%);
    }

    .applicant-ref-draft-btn {
        display: none;
        position: relative;
        overflow: hidden;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 0 16px;
        text-align: center;
        line-height: 1;
        background: linear-gradient(180deg, #fff7ed 0%, #ffffff 100%);
        color: #70131b;
        border-color: rgba(112, 19, 27, 0.36);
        box-shadow: 0 10px 22px rgba(112, 19, 27, 0.08);
        isolation: isolate;
    }

    .applicant-ref-draft-btn:hover,
    .applicant-ref-draft-btn:focus {
        background: #facc15;
        color: #70131b;
        border-color: #facc15;
        box-shadow: none;
        transform: none;
        outline: none;
    }

    .applicant-ref-draft-btn svg {
        display: block;
        width: 17px;
        height: 17px;
        flex: 0 0 auto;
        padding: 0;
        background: transparent;
    }

    .applicant-ref-draft-btn span {
        display: block;
        line-height: 1;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-actions {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        align-items: center;
        margin-top: 0;
        padding-top: 0;
        gap: 12px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-action-btn {
        width: 100%;
        min-width: 0;
        min-height: 46px;
        border-radius: 8px;
        font-size: 14px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-actions {
        display: grid;
        grid-template-columns: minmax(0, 1fr) repeat(3, minmax(118px, 170px)) !important;
        align-items: center;
        justify-content: end;
        gap: 10px !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-action-btn {
        width: 100%;
        min-width: 0;
        min-height: 48px;
        padding: 0 12px;
        border-radius: 10px;
        font-size: 13px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-cancel-btn {
        grid-column: 2;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-draft-btn {
        grid-column: 3;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-find-btn {
        grid-column: 4;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-cancel-btn {
        background: #ffffff;
        color: #334155;
        border-color: #dbe3ef;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-find-btn {
        background: #facc15;
        color: #70131b;
        border-color: #facc15;
        box-shadow: 0 10px 20px rgba(202, 138, 4, 0.18);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-find-btn:hover,
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-find-btn:focus {
        background: #70131b;
        color: #facc15;
        border-color: #facc15;
    }

    .applicant-approved-result {
        display: none;
        padding: 14px;
        border: 1px solid #86efac;
        border-radius: 8px;
        background:
            radial-gradient(circle at top right, rgba(34, 197, 94, .10), transparent 38%),
            linear-gradient(135deg, #f0fdf4 0%, #ecfeff 100%);
        color: #064e3b;
    }

    .applicant-approved-result.is-visible {
        display: grid;
        grid-template-columns: 58px minmax(0, 1fr);
        gap: 16px;
        align-items: start;
    }

    #clinicLookupApprovedSlot .applicant-approved-result.is-visible { display: block; margin-top: 12px; padding: 0; border: 0; background: none; box-shadow: none; font-size: 12px; }
    #clinicLookupApprovedSlot .applicant-approved-result-icon,
    #clinicLookupApprovedSlot .applicant-approved-result-copy > strong,
    #clinicLookupApprovedSlot #applicantAlreadyApprovedMessage,
    #clinicLookupApprovedSlot .applicant-approved-result-meta { display: none; }
    #applicantReferenceVerificationApprovedAt { display: block; margin-top: 4px; color: #52647d; font-size: 11px; line-height: 1.5; }
    html[data-theme="dark"] #applicantReferenceVerificationApprovedAt { color: #cbd5e1; }
    #applicantReferenceVerificationApprovedAt[hidden], .reference-form-icon[hidden] { display: none !important; }

    .applicant-approved-result-icon {
        display: grid;
        place-items: center;
        width: 50px;
        height: 50px;
        border-radius: 999px;
        background: #059669;
        color: #ffffff;
    }

    .applicant-approved-result-icon svg {
        width: 29px;
        height: 29px;
        stroke-width: 2.8;
    }

    .applicant-approved-result-copy {
        display: grid;
        gap: 10px;
        min-width: 0;
    }

    .applicant-approved-result-copy strong {
        color: #047857;
        font-size: 22px;
        font-weight: 900;
        line-height: 1.1;
    }

    .applicant-approved-result-copy p {
        margin: 0;
        color: #064e3b;
        font-size: 15px;
        line-height: 1.35;
    }

    .applicant-approved-result-meta {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        padding-top: 10px;
        border-top: 1px solid rgba(6, 78, 59, .14);
        color: #475569;
        font-size: 12px;
        font-weight: 700;
    }

    .applicant-approved-result-meta svg {
        width: 15px;
        height: 15px;
    }

    .applicant-approved-close-row {
        display: none;
        justify-content: flex-end;
        margin-top: 18px;
    }

    .applicant-approved-close-row.is-visible {
        display: flex;
    }

    .applicant-approved-close-btn {
        min-width: 140px;
        min-height: 44px;
        border: 1px solid #dbe3ef;
        border-radius: 8px;
        background: #ffffff;
        color: #172033;
        font-size: 13px;
        font-weight: 900;
        cursor: pointer;
        transition: background .18s ease, border-color .18s ease, color .18s ease;
    }

    .applicant-approved-close-btn:hover,
    .applicant-approved-close-btn:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        outline: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-approved-result-only {
        width: min(760px, 100%);
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-modal-body {
        padding: 16px 18px;
        min-height: auto;
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-ref-panel {
        gap: 0;
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-approved-result {
        padding: 12px 14px;
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-approved-result.is-visible {
        grid-template-columns: 44px minmax(0, 1fr);
        gap: 12px;
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-approved-result-icon {
        width: 38px;
        height: 38px;
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-approved-result-icon svg {
        width: 23px;
        height: 23px;
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-approved-result-copy {
        gap: 7px;
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-approved-result-copy strong {
        font-size: 18px;
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-approved-result-copy p {
        font-size: 13px;
        line-height: 1.35;
    }

    #applicantRefModal #applicantAlreadyApprovedMessage,
    #applicantRefModal #applicantAlreadyApprovedResult [data-approved-clearance-prompt] {
        font-size: 12px;
        line-height: 1.5;
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-approved-result-meta {
        padding-top: 8px;
        font-size: 11px;
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-final-review-action-row,
    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-ref-actions,
    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-approved-close-row,
    #applicantRefModal .applicant-modal-shell.is-approved-result-only #applicantRefStatus {
        display: none !important;
        height: 0 !important;
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        overflow: hidden !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-result {
        position: relative;
        min-height: 86px;
        padding: 48px 24px 6px 112px;
        border-radius: 10px 10px 0 0;
        border: 1px solid #e5e7eb;
        border-bottom: 0;
        background: #ffffff;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.05);
        color: #111827;
        align-items: flex-start;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-result::before {
        content: "Applicant Information";
        position: absolute;
        top: 18px;
        left: 52px;
        color: #111827;
        font-size: 17px;
        font-weight: 900;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-result::after {
        content: attr(data-initials);
        position: absolute;
        left: 26px;
        top: 66px;
        width: 58px;
        height: 58px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background:
            radial-gradient(circle at 50% 42%, transparent 0 8px, #fef2f2 9px 100%),
            linear-gradient(135deg, #fee2e2, #fff7ed);
        border: 1px solid #fecaca;
        color: #991b1b;
        font-size: 20px;
        font-weight: 900;
        letter-spacing: 0.03em;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-result strong {
        margin-top: 5px;
        color: #111827;
        font-size: 16px;
        letter-spacing: 0;
        text-transform: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-found-copy {
        color: transparent;
        line-height: 1.35;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-condition-badge {
        min-height: 26px;
        padding: 5px 9px;
        border-radius: 999px;
        font-size: 9px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-lookup-details {
        margin-top: -10px;
        padding: 0 24px 10px 112px;
        border-radius: 0;
        border-color: #e5e7eb;
        border-top: 0;
        border-bottom: 0;
        background: #ffffff;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-lookup-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-lookup-card {
        align-items: center;
        gap: 8px;
        padding: 9px 8px;
        border: 0;
        background: transparent;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-lookup-card:hover {
        background: transparent;
        border-color: transparent;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-lookup-icon {
        display: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-lookup-label {
        margin-bottom: 3px;
        color: #4b5563;
        font-size: 12px;
        letter-spacing: 0.02em;
        text-transform: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-lookup-value {
        color: #111827;
        font-size: 14px;
        font-weight: 800;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-file-actions {
        display: flex;
        justify-content: flex-start;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: -10px;
        padding: 8px 24px 16px;
        border: 1px solid #e5e7eb;
        border-top: 0;
        border-radius: 0 0 10px 10px;
        background: #ffffff;
        box-shadow: 0 10px 20px rgba(15, 23, 42, 0.05);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-file-action {
        width: auto;
        min-height: 34px;
        padding: 7px 12px;
        border-radius: 8px;
        background: #ffffff;
        border-color: rgba(112, 19, 27, 0.22);
        color: #70131b;
        box-shadow: none;
        font-size: 12px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-file-action svg {
        width: 15px;
        height: 15px;
        color: #70131b;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-ref-result {
        position: relative;
        min-height: 86px;
        padding: 48px 24px 6px 112px;
        border-radius: 10px 10px 0 0;
        border: 1px solid #e5e7eb;
        border-bottom: 0;
        background: #ffffff;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.05);
        color: #111827;
        align-items: flex-start;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-ref-result::before {
        content: "Employee Information";
        position: absolute;
        top: 18px;
        left: 52px;
        color: #111827;
        font-size: 17px;
        font-weight: 900;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-dependent-lookup .applicant-ref-result::before {
        content: "Dependent Information";
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-ref-result::after {
        content: attr(data-initials);
        position: absolute;
        left: 26px;
        top: 66px;
        width: 58px;
        height: 58px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background:
            radial-gradient(circle at 50% 42%, transparent 0 8px, #fef2f2 9px 100%),
            linear-gradient(135deg, #fee2e2, #fff7ed);
        border: 1px solid #fecaca;
        color: #991b1b;
        font-size: 20px;
        font-weight: 900;
        letter-spacing: 0.03em;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-ref-result strong {
        margin-top: 5px;
        color: #111827;
        font-size: 16px;
        letter-spacing: 0;
        text-transform: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-found-copy {
        color: transparent;
        line-height: 1.35;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-condition-badge {
        min-height: 26px;
        padding: 5px 9px;
        border-radius: 999px;
        font-size: 9px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-lookup-details {
        margin-top: -10px;
        padding: 0 24px 12px 112px;
        border-radius: 0 0 10px 10px;
        border-color: #e5e7eb;
        border-top: 0;
        background: #ffffff;
        box-shadow: 0 10px 20px rgba(15, 23, 42, 0.05);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-lookup-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-lookup-card {
        align-items: center;
        gap: 8px;
        padding: 9px 8px;
        border: 0;
        background: transparent;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-lookup-card:hover {
        background: transparent;
        border-color: transparent;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-lookup-icon {
        display: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-lookup-label {
        margin-bottom: 3px;
        color: #4b5563;
        font-size: 12px;
        letter-spacing: 0.02em;
        text-transform: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-lookup-value {
        color: #111827;
        font-size: 14px;
        font-weight: 800;
    }

    .applicant-ref-result {
        display: none;
        padding: 20px 18px;
        border-radius: 12px;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #047857;
        font-size: 14px;
        font-weight: 700;
        line-height: 1.6;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
    }

    .applicant-ref-result strong {
        display: block;
        margin-top: 8px;
        color: #064e3b;
        font-size: 18px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .applicant-found-copy {
        min-width: 0;
    }

    .applicant-condition-badge {
        flex: 0 0 auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 34px;
        padding: 8px 12px;
        border-radius: 999px;
        border: 1px solid #bfdbfe;
        background: #eff6ff;
        color: #1d4ed8;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: .03em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .applicant-condition-badge.has-condition {
        border-color: #fecaca;
        background: #fef2f2;
        color: #991b1b;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-result {
        position: relative;
        min-height: 94px;
        padding: 54px 28px 8px 128px;
        border-radius: 10px 10px 0 0;
        border: 1px solid #e5e7eb;
        border-bottom: 0;
        background: #ffffff;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.05);
        color: #111827;
        align-items: flex-start;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-result::before {
        content: "Applicant Information";
        position: absolute;
        top: 20px;
        left: 54px;
        color: #70131b;
        font-size: 18px;
        font-weight: 900;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-result::after {
        content: attr(data-initials);
        position: absolute;
        left: 28px;
        top: 72px;
        width: 70px;
        height: 70px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background:
            radial-gradient(circle at 50% 42%, transparent 0 8px, #fef2f2 9px 100%),
            linear-gradient(135deg, #fee2e2, #fff7ed);
        border: 1px solid #fecaca;
        color: #991b1b;
        font-size: 22px;
        font-weight: 900;
        letter-spacing: 0.03em;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-result strong {
        margin-top: 5px;
        color: #111827;
        font-size: 18px;
        letter-spacing: 0;
        text-transform: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-found-copy {
        color: transparent;
        line-height: 1.35;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-badge {
        min-height: 26px;
        padding: 5px 9px;
        border-radius: 999px;
        font-size: 9px;
    }

    .applicant-lookup-details {
        display: none;
        width: 100%;
        margin-top: 12px;
        padding: 14px;
        border-radius: 14px;
        border: 1px solid rgba(112, 19, 27, 0.14);
        background: linear-gradient(180deg, #ffffff, #fff8f6);
        box-shadow: 0 10px 22px rgba(15, 23, 42, 0.06);
    }

    .applicant-lookup-details.is-summary-visible {
        display: block;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-details {
        margin-top: -10px;
        padding: 0 28px 10px 128px;
        border-radius: 0;
        border-color: #e5e7eb;
        border-top: 0;
        border-bottom: 0;
        background: #ffffff;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 18px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-card {
        align-items: center;
        gap: 8px;
        padding: 10px 8px;
        border: 0;
        background: transparent;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-card:hover {
        background: transparent;
        border-color: transparent;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-icon {
        display: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-label {
        margin-bottom: 3px;
        color: #4b5563;
        font-size: 13px;
        text-transform: none;
        letter-spacing: 0.02em;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-value {
        color: #111827;
        font-size: 16px;
        font-weight: 800;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-reference-copy {
        width: 28px;
        height: 28px;
        flex-basis: 28px;
    }

    .applicant-information-details {
        display: none;
        width: 100%;
        margin-top: 12px;
        padding: 14px;
        border-radius: 14px;
        border: 1px solid rgba(112, 19, 27, 0.14);
        background: linear-gradient(180deg, #fffdf8, #ffffff);
        box-shadow: 0 10px 22px rgba(15, 23, 42, 0.05);
    }

    .applicant-information-details.is-visible {
        display: block;
    }

    .applicant-health-info-modal {
        width: min(1040px, calc(100vw - 48px));
        height: min(720px, calc(100dvh - 48px));
        display: flex;
        flex-direction: column;
    }

    .applicant-health-info-modal-body {
        padding: 18px;
        flex: 1;
        min-height: 0;
        overflow: hidden;
    }

    .applicant-health-info-modal > .applicant-modal-head {
        flex-shrink: 0;
    }

    .applicant-health-info-modal .applicant-information-details {
        height: 100%;
        min-height: 0;
        margin: 0;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: transparent;
        box-shadow: none;
    }

    .applicant-medical-condition-modal {
        width: min(760px, calc(100vw - 48px));
    }

    .applicant-medical-condition-modal-body {
        padding: 18px;
        max-height: calc(100vh - 140px);
    }

    .applicant-medical-condition-modal .applicant-medical-condition-details {
        margin: 0;
    }

    .applicant-medical-condition-details {
        display: none;
        width: 100%;
        margin-top: 12px;
        padding: 14px;
        border-radius: 14px;
        border: 1px solid rgba(112, 19, 27, 0.14);
        background: linear-gradient(180deg, #fffdf8, #ffffff);
        box-shadow: 0 10px 22px rgba(15, 23, 42, 0.05);
    }

    .applicant-medical-condition-details.is-visible {
        display: block;
    }

    .applicant-review-source-grid {
        margin: 12px 0 16px;
    }

    .applicant-lookup-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }

    .applicant-lookup-item {
        min-width: 0;
    }

    .applicant-lookup-card {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 16px;
        border-radius: 12px;
        background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
        border: 1px solid #e2e8f0;
        transition: all .2s ease;
    }

    .applicant-lookup-card:hover {
        border-color: #facc15;
        box-shadow: 0 4px 12px rgba(250, 204, 21, 0.12);
        background: linear-gradient(135deg, #fffbeb 0%, #fefce8 100%);
    }

    .applicant-lookup-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 40px;
        height: 40px;
        min-width: 40px;
        border-radius: 8px;
        background: linear-gradient(135deg, #facc15, #fde68a);
        color: #701315;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: 0;
    }

    .applicant-lookup-icon.is-maroon {
        background: linear-gradient(135deg, #7f1d1d, #a11d2a);
        color: #ffffff;
        box-shadow: 0 8px 16px rgba(127, 29, 29, 0.18);
    }

    .applicant-lookup-content {
        flex: 1;
        min-width: 0;
    }

    .applicant-lookup-label {
        margin: 0 0 6px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
    }

    .applicant-lookup-value {
        margin: 0;
        font-size: 14px;
        font-weight: 600;
        color: #1e293b;
        word-break: break-word;
        line-height: 1.4;
    }

    .applicant-reference-value-row {
        display: flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
    }

    .applicant-reference-value-row .applicant-lookup-value {
        flex: 1;
        min-width: 0;
    }

    .applicant-reference-copy {
        width: 34px;
        height: 34px;
        flex: 0 0 34px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #d6a900;
        border-radius: 8px;
        background: #facc15;
        color: #111827;
        cursor: pointer;
    }

    .applicant-reference-copy:hover,
    .applicant-reference-copy:focus-visible {
        background: #fde047;
        outline: 2px solid rgba(112, 19, 27, 0.2);
        outline-offset: 2px;
    }

    .applicant-reference-copy svg {
        width: 18px;
        height: 18px;
        stroke: currentColor;
        fill: none;
        stroke-width: 2;
    }

    .applicant-upload-wrap {
        display: none;
        width: 100%;
        gap: 12px;
        flex-direction: column;
    }

    .applicant-file-actions {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 12px;
        align-items: start;
        width: 100%;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-file-actions {
        position: sticky;
        top: -16px;
        z-index: 70;
        grid-template-columns: repeat(4, minmax(150px, 1fr));
        justify-content: start;
        margin: -12px 0 6px;
        padding: 8px;
        border: 1px solid rgba(255, 255, 255, 0.48);
        border-radius: 16px;
        background: rgba(255, 255, 255, 0.34);
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        box-shadow: 0 14px 32px rgba(15, 23, 42, 0.08);
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-file-actions .applicant-file-action {
        min-height: 42px;
        padding: 9px 12px;
        border-color: rgba(112, 19, 27, 0.28);
        background: rgba(112, 19, 27, 0.92);
        font-size: 12px;
        line-height: 1.2;
        box-shadow: 0 12px 24px rgba(112, 19, 27, 0.16);
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-file-actions .applicant-file-action svg {
        width: 15px;
        height: 15px;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-file-actions .applicant-documents-count {
        min-width: 18px;
        height: 18px;
        padding: 2px 6px;
        font-size: 10px;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnViewSavedAssessment {
        display: none !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-file-actions {
        position: sticky;
        top: -1px;
        z-index: 80;
        align-self: stretch;
        width: calc(100% - 32px);
        margin: -1px auto 10px !important;
        padding: 6px 10px !important;
        border: 1px solid rgba(127, 29, 45, 0.16);
        border-radius: 14px;
        background: rgba(255, 241, 242, .86) !important;
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        box-shadow: 0 10px 22px rgba(127, 29, 45, 0.10);
        transition: width .18s ease, margin .18s ease, border-radius .18s ease, padding .18s ease, box-shadow .18s ease;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow.is-final-review-toolbar-stuck .applicant-file-actions {
        top: -10px;
        width: calc(100% + 48px);
        margin: -30px -24px 8px !important;
        padding: 5px 24px 6px !important;
        border-top: 0;
        border-left: 0;
        border-right: 0;
        border-radius: 0 0 12px 12px;
        background: rgba(255, 241, 242, .76) !important;
        box-shadow: 0 14px 26px rgba(127, 29, 45, 0.14);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow.is-final-review-toolbar-stuck .applicant-file-actions::before {
        content: "";
        position: absolute;
        left: 0;
        right: 0;
        top: -34px;
        height: 34px;
        background: rgba(255, 241, 242, .72);
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        pointer-events: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-final-review-action-row .applicant-file-actions {
        position: static;
        top: auto;
        z-index: auto;
        display: flex;
        flex: 1 1 auto;
        align-items: center;
        justify-content: flex-start;
        flex-wrap: wrap;
        width: auto;
        margin: 0 !important;
        padding: 0 !important;
        gap: 8px;
        border: 0;
        border-radius: 0;
        background: transparent !important;
        box-shadow: none;
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-final-review-action-row .applicant-file-actions::before {
        display: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-final-review-action-row .applicant-file-action {
        width: auto;
        min-height: 42px;
        padding: 9px 12px;
        border-radius: 8px;
        border-color: #70131b;
        background: #70131b;
        color: #facc15 !important;
        box-shadow: 0 10px 20px rgba(112, 19, 27, 0.12);
        font-size: 12px;
        line-height: 1.2;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-final-review-action-row .applicant-file-action svg {
        width: 15px;
        height: 15px;
        color: currentColor;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-final-review-action-row .applicant-documents-count {
        min-width: 18px;
        height: 18px;
        padding: 2px 6px;
        font-size: 10px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-final-review-action-row .applicant-file-action:hover,
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-final-review-action-row .applicant-file-action:focus {
        background: #8a101d;
        color: #facc15;
        border-color: #facc15;
    }

    .applicant-pending-history-wrap {
        position: relative;
    }

    .applicant-pending-history-bubble {
        display: none;
        position: absolute;
        right: 0;
        top: calc(100% + 10px);
        z-index: 20;
        width: min(320px, 80vw);
        padding: 14px;
        border: 1px solid rgba(112, 19, 27, 0.18);
        border-radius: 14px;
        background: #fff7ed;
        color: #1f2937;
        box-shadow: 0 18px 36px rgba(15, 23, 42, 0.18);
    }

    .applicant-pending-history-wrap.is-open .applicant-pending-history-bubble {
        display: grid;
        gap: 10px;
    }

    .applicant-pending-history-bubble span {
        display: block;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: .04em;
        text-transform: uppercase;
        color: #7f1d2d;
    }

    .applicant-pending-history-bubble strong {
        display: block;
        margin-top: 3px;
        color: #111827;
        font-size: 13px;
        line-height: 1.4;
        word-break: break-word;
    }

    .health-info-editor {
        display: grid;
        height: 100%;
        min-height: 0;
        grid-template-columns: 220px minmax(0, 1fr);
        border: 1px solid rgba(148, 163, 184, 0.28);
        border-radius: 14px;
        overflow: hidden;
        background: #ffffff;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.06);
    }

    .health-info-tabs {
        display: flex;
        flex-direction: column;
        min-height: 0;
        overflow-y: auto;
        padding: 12px;
        gap: 6px;
        background: linear-gradient(180deg, #fffaf0 0%, #ffffff 72%);
        border-right: 1px solid rgba(148, 163, 184, 0.22);
    }

    .health-info-tab {
        display: flex;
        align-items: center;
        gap: 10px;
        width: 100%;
        min-height: 42px;
        padding: 10px 12px;
        border: 1px solid transparent;
        border-radius: 8px;
        background: transparent;
        color: #334155;
        font-size: 12px;
        font-weight: 850;
        text-align: left;
        cursor: pointer;
    }

    .health-info-tab.is-active {
        border-color: rgba(250, 204, 21, 0.85);
        background: #fffbeb;
        color: #70131b;
        box-shadow: inset 3px 0 0 #facc15;
    }

    .health-info-tab svg {
        width: 16px;
        height: 16px;
        color: currentColor;
    }

    .health-info-content {
        min-width: 0;
        min-height: 0;
        overflow-y: auto;
        overscroll-behavior: contain;
        padding: 18px;
    }

    .health-info-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        padding-bottom: 12px;
        border-bottom: 1px solid rgba(148, 163, 184, 0.22);
    }

    .health-info-kicker {
        margin: 0 0 3px;
        color: #64748b;
        font-size: 10px;
        font-weight: 900;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    .health-info-header h4 {
        margin: 0;
        color: #111827;
        font-size: 15px;
        font-weight: 900;
    }

    .health-info-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        justify-content: flex-end;
    }

    .health-info-edit-btn,
    .health-info-cancel-btn,
    .health-info-save-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        min-height: 34px;
        padding: 8px 13px;
        border-radius: 8px;
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
    }

    .health-info-edit-btn,
    .health-info-cancel-btn {
        border: 1px solid rgba(112, 19, 27, 0.18);
        background: #ffffff;
        color: #70131b;
    }

    .health-info-save-btn {
        border: 1px solid #facc15;
        background: #facc15;
        color: #70131b;
        box-shadow: 0 10px 18px rgba(202, 138, 4, .18);
    }

    .health-info-edit-btn svg {
        width: 15px;
        height: 15px;
    }

    .health-info-fields {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0 22px;
        padding-top: 8px;
    }

    .health-info-field {
        min-width: 0;
        padding: 12px 0;
        border-bottom: 1px solid rgba(148, 163, 184, 0.18);
    }

    .health-info-field label {
        display: block;
        margin-bottom: 5px;
        color: #64748b;
        font-size: 10px;
        font-weight: 900;
        letter-spacing: .04em;
        text-transform: uppercase;
    }

    .health-info-value {
        min-height: 28px;
        color: #111827;
        font-size: 13px;
        font-weight: 800;
        line-height: 1.45;
        word-break: break-word;
        white-space: pre-line;
    }

    .health-info-input {
        width: 100%;
        min-height: 38px;
        padding: 9px 11px;
        border: 1px solid rgba(148, 163, 184, 0.45);
        border-radius: 8px;
        background: #ffffff;
        color: #111827;
        font-size: 13px;
        font-weight: 700;
    }

    .health-info-select-wrap {
        position: relative;
        width: 100%;
    }

    .health-info-native-select {
        position: absolute;
        width: 1px;
        height: 1px;
        opacity: 0;
        pointer-events: none;
        overflow: hidden;
    }

    .health-info-select-trigger {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        width: 100%;
        min-height: 40px;
        padding: 9px 12px;
        border: 1px solid rgba(148, 163, 184, 0.45);
        border-radius: 9px;
        background: #ffffff;
        color: #111827;
        font: inherit;
        font-size: 13px;
        font-weight: 700;
        text-align: left;
        cursor: pointer;
        transition: border-color .16s ease, box-shadow .16s ease, background .16s ease;
    }

    .health-info-select-trigger:hover,
    .health-info-select-wrap.is-open .health-info-select-trigger,
    .health-info-select-trigger:focus-visible {
        outline: none;
        border-color: #801b2d;
        box-shadow: 0 0 0 3px rgba(128, 27, 45, .10);
    }

    .health-info-select-trigger:disabled {
        opacity: .6;
        cursor: wait;
    }

    .health-info-select-chevron {
        flex: 0 0 8px;
        width: 8px;
        height: 8px;
        margin-right: 3px;
        border-right: 2px solid #801b2d;
        border-bottom: 2px solid #801b2d;
        transform: translateY(-2px) rotate(45deg);
        transition: transform .16s ease;
    }

    .health-info-select-wrap.is-open .health-info-select-chevron {
        transform: translateY(2px) rotate(225deg);
    }

    .health-info-select-menu {
        position: absolute;
        z-index: 1200;
        top: calc(100% + 7px);
        left: 0;
        right: 0;
        display: none;
        gap: 7px;
        max-height: 230px;
        overflow-y: auto;
        padding: 9px;
        border: 1px solid rgba(128, 27, 45, .14);
        border-radius: 12px;
        background: rgba(255, 255, 255, .99);
        box-shadow: 0 16px 32px rgba(15, 23, 42, .18);
        scrollbar-width: thin;
    }

    .health-info-select-wrap.is-open .health-info-select-menu {
        display: grid;
    }

    .health-info-select-option {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        width: 100%;
        min-height: 36px;
        padding: 8px 11px;
        border: 1px solid rgba(148, 163, 184, .24);
        border-radius: 8px;
        background: #ffffff;
        color: #70131b;
        font: inherit;
        font-size: 12px;
        font-weight: 800;
        text-align: left;
        cursor: pointer;
        transition: background .18s ease, color .18s ease, border-color .18s ease, box-shadow .18s ease;
    }

    .health-info-select-option.is-selected {
        border-color: #801b2d;
        background: linear-gradient(135deg, #801b2d, #70131b);
        color: #ffffff;
    }

    .health-info-select-option::before {
        position: absolute;
        z-index: 0;
        inset: 0;
        content: '';
        pointer-events: none;
        background: linear-gradient(105deg, transparent 28%, rgba(255, 249, 190, .86) 50%, transparent 72%);
        transform: translateX(-110%);
    }

    .health-info-select-option > span {
        position: relative;
        z-index: 1;
    }

    .health-info-select-option:hover,
    .health-info-select-option:focus-visible {
        border-color: #eab308;
        background: #facc15;
        color: #70131b;
        box-shadow: 0 4px 12px rgba(234, 179, 8, .2);
        outline: none;
    }

    .health-info-select-option:hover::before,
    .health-info-select-option:focus-visible::before {
        animation: healthInfoDropdownSweep .65s ease-out;
    }

    @keyframes healthInfoDropdownSweep {
        from { transform: translateX(-110%); }
        to { transform: translateX(110%); }
    }

    @media (prefers-reduced-motion: reduce) {
        .health-info-select-option,
        .health-info-select-option::before {
            animation: none !important;
            transition: none !important;
        }
    }

    .health-info-option-checkbox {
        display: inline-flex;
        flex: 0 0 17px;
        align-items: center;
        justify-content: center;
        width: 17px;
        height: 17px;
        border: 1.5px solid #9ca3af;
        border-radius: 4px;
        background: #ffffff;
        color: transparent;
        font-size: 12px;
        font-weight: 900;
        line-height: 1;
    }

    .health-info-select-option.is-selected .health-info-option-checkbox {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
    }

    .health-info-select-option:hover .health-info-option-checkbox,
    .health-info-select-option:focus-visible .health-info-option-checkbox {
        border-color: #70131b;
        background: #fff9be;
        color: #70131b;
    }

    .health-info-select-option-label {
        flex: 1 1 auto;
    }

    .health-info-select-wrap:not(.is-multiple) .health-info-select-menu {
        max-height: 260px;
    }

    .health-info-select-search {
        position: sticky;
        top: 0;
        z-index: 2;
        width: 100%;
        min-height: 36px;
        padding: 7px 10px;
        border: 1px solid rgba(148, 163, 184, .35);
        border-radius: 8px;
        background: #ffffff;
        color: #111827;
        font: inherit;
        font-size: 12px;
        outline: none;
    }

    .health-info-select-empty {
        padding: 10px;
        color: #64748b;
        font-size: 12px;
        font-weight: 700;
    }

    .health-info-field.is-hidden {
        display: none;
    }

    .health-info-checkbox-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
    }

    .health-info-check-option {
        display: flex;
        align-items: center;
        gap: 8px;
        min-height: 36px;
        padding: 8px 10px;
        border: 1px solid rgba(148, 163, 184, 0.35);
        border-radius: 9px;
        background: #fff;
        color: #111827;
        font-size: 12px;
        font-weight: 800;
        line-height: 1.25;
    }

    .health-info-check-option input {
        width: 16px;
        height: 16px;
        accent-color: #70131b;
    }

    .health-info-vaccine-grid {
        grid-column: 1 / -1;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px 14px;
        padding: 12px;
        border: 1px solid rgba(148, 163, 184, 0.24);
        border-radius: 12px;
        background: #f8fafc;
    }

    .health-info-vaccine-dose {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 8px;
        min-width: 0;
    }

    .health-info-vaccine-dose .health-info-input {
        box-sizing: border-box;
        width: 100%;
        min-width: 0;
    }

    .health-info-vaccine-label {
        color: #64748b;
        font-size: 10px;
        font-weight: 800;
    }

    .health-info-vaccine-dose strong {
        grid-column: 1 / -1;
        color: #70131b;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
    }

    textarea.health-info-input {
        min-height: 78px;
        resize: vertical;
    }

    @media (max-width: 760px) {
        .health-info-editor {
            grid-template-columns: 1fr;
            grid-template-rows: auto minmax(0, 1fr);
        }

        .health-info-tabs {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            max-height: 150px;
            border-right: 0;
            border-bottom: 1px solid rgba(148, 163, 184, 0.22);
        }

        .health-info-fields {
            grid-template-columns: 1fr;
        }

        .health-info-checkbox-grid,
        .health-info-vaccine-grid,
        .health-info-vaccine-dose {
            grid-template-columns: 1fr;
        }
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-actions {
        display: flex;
        justify-content: flex-start;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: -10px;
        padding: 8px 28px 18px 28px;
        border: 1px solid #e5e7eb;
        border-top: 0;
        border-radius: 0 0 10px 10px;
        background: #ffffff;
        box-shadow: 0 10px 20px rgba(15, 23, 42, 0.05);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-action {
        width: auto;
        min-height: 34px;
        padding: 7px 12px;
        border-radius: 8px;
        background: #ffffff;
        border-color: rgba(112, 19, 27, 0.22);
        color: #70131b;
        box-shadow: none;
        font-size: 12px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-action:hover {
        background: #fff7ed;
        border-color: #facc15;
        color: #70131b;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-action svg {
        width: 15px;
        height: 15px;
        color: #70131b;
    }

    .saved-review-modal {
        width: min(94vw, 760px);
    }

    .saved-review-body {
        padding: 20px 24px 24px;
    }

    .saved-review-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .saved-review-card {
        min-width: 0;
        padding: 12px 14px;
        border: 1px solid rgba(112, 19, 27, 0.14);
        border-radius: 8px;
        background: #fffdfa;
    }

    .saved-review-card span {
        display: block;
        margin-bottom: 5px;
        color: #64748b;
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
    }

    .saved-review-card strong {
        display: block;
        color: #1f2937;
        font-size: 13px;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }

    html[data-theme="dark"] .saved-review-card {
        border-color: rgba(250, 204, 21, 0.16);
        background: rgba(15, 23, 42, 0.8);
    }

    html[data-theme="dark"] .saved-review-card strong {
        color: #f8fafc;
    }

    .applicant-file-actions .applicant-upload-wrap {
        min-width: 0;
    }

    .applicant-file-action {
        position: relative;
        z-index: 0;
        overflow: hidden;
        min-height: 50px;
        border: 1px solid #70131b !important;
        border-radius: 10px !important;
        background: #70131b !important;
        color: #facc15 !important;
        box-shadow: 0 8px 18px rgba(112, 19, 27, .16);
        isolation: isolate;
        transition: background .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease, border-color .18s ease !important;
    }

    .applicant-file-action::after {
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
        transition: transform 1.2s ease;
        pointer-events: none;
    }

    .applicant-file-action > * {
        position: relative;
        z-index: 1;
    }

    .applicant-file-action:hover,
    .applicant-file-action:focus {
        background: #facc15 !important;
        color: #70131b !important;
        border-color: #facc15 !important;
        transform: translateY(-1px);
        box-shadow: 0 12px 22px rgba(202, 138, 4, .24);
        outline: none;
    }

    .applicant-file-action:hover::after,
    .applicant-file-action:focus::after {
        transform: translateX(135%);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-action,
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-file-action {
        width: auto !important;
        min-height: 30px !important;
        padding: 6px 11px !important;
        border: 1px solid rgba(112, 19, 27, 0.18) !important;
        border-radius: 8px !important;
        background: rgba(255, 255, 255, 0.78) !important;
        color: #70131b !important;
        box-shadow: 0 8px 18px rgba(127, 29, 45, 0.05) !important;
        font-size: 11.5px !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-action svg,
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-file-action svg {
        width: 15px !important;
        height: 15px !important;
        color: #70131b !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-action:hover,
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-action:focus,
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-file-action:hover,
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-file-action:focus {
        background: #fff7ed !important;
        border-color: #facc15 !important;
        color: #70131b !important;
        box-shadow: 0 10px 20px rgba(127, 29, 45, 0.08) !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-final-review-action-row .applicant-file-action {
        min-height: 42px !important;
        padding: 9px 12px !important;
        border-color: #70131b !important;
        background: #70131b !important;
        color: #facc15 !important;
        font-size: 12px !important;
        line-height: 1.2 !important;
        box-shadow: 0 10px 20px rgba(112, 19, 27, 0.12) !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-final-review-action-row .applicant-file-action svg {
        width: 15px !important;
        height: 15px !important;
        color: currentColor !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-final-review-action-row .applicant-file-action:hover,
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-final-review-action-row .applicant-file-action:focus {
        background: #8a101d !important;
        color: #facc15 !important;
        border-color: #facc15 !important;
    }

    .applicant-upload-preview-area {
        width: 100%;
    }

    .applicant-upload-preview-container {
        position: relative;
        width: 100%;
        padding-top: 100%;
        border-radius: 14px;
        overflow: hidden;
        background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
        border: 2px solid #facc15;
        box-shadow: 0 8px 24px rgba(250, 204, 21, 0.16);
    }

    .applicant-upload-preview-image {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: center;
    }

    .applicant-upload-preview-overlay {
        position: absolute;
        inset: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 12px;
        background: rgba(0, 0, 0, 0.4);
        opacity: 0;
        transition: opacity 0.2s ease;
        backdrop-filter: blur(2px);
    }

    .applicant-upload-preview-container:hover .applicant-upload-preview-overlay {
        opacity: 1;
    }

    .applicant-preview-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 8px 16px;
        border-radius: 8px;
        border: none;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.18s ease;
    }

    .applicant-preview-replace-btn {
        background: #facc15;
        color: #701315;
    }

    .applicant-preview-replace-btn:hover {
        background: #fde68a;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(250, 204, 21, 0.3);
    }

    .applicant-preview-remove-btn {
        background: rgba(239, 68, 68, 0.8);
        color: #ffffff;
        border: 1px solid rgba(239, 68, 68, 0.6);
    }

    .applicant-preview-remove-btn:hover {
        background: rgba(220, 38, 38, 0.9);
        border-color: rgba(220, 38, 38, 0.8);
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
    }

    .applicant-preview-btn svg {
        width: 16px;
        height: 16px;
    }

    .applicant-upload-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        width: 100%;
        min-height: 46px;
        padding: 0 16px;
        border-radius: 14px;
        border: 1px solid rgba(112, 19, 27, 0.42);
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #facc15;
        font-size: 13px;
        font-weight: 900;
        cursor: pointer;
        transition: transform .18s ease, background .18s ease, color .18s ease, box-shadow .18s ease;
        box-shadow: 0 10px 22px rgba(112, 19, 27, 0.18);
    }

    .applicant-upload-btn:hover {
        background: linear-gradient(135deg, #facc15, #fde68a);
        color: #70131B;
        transform: translateY(-1px);
    }

    .applicant-upload-note {
        font-size: 11px;
        line-height: 1.45;
        color: #64748b;
    }

    html[data-theme="dark"] .applicant-lookup-details {
        background: rgba(15, 23, 42, 0.94);
        border-color: rgba(250, 204, 21, 0.14);
    }

    html[data-theme="dark"] .applicant-information-details {
        background: rgba(15, 23, 42, 0.94);
        border-color: rgba(250, 204, 21, 0.14);
    }

    html[data-theme="dark"] .applicant-lookup-card {
        background: linear-gradient(135deg, rgba(30, 41, 59, 0.8) 0%, rgba(15, 23, 42, 0.8) 100%);
        border-color: rgba(71, 85, 105, 0.4);
    }

    html[data-theme="dark"] .applicant-lookup-card:hover {
        border-color: rgba(250, 204, 21, 0.3);
        box-shadow: 0 4px 12px rgba(250, 204, 21, 0.08);
        background: linear-gradient(135deg, rgba(63, 57, 18, 0.8) 0%, rgba(41, 37, 12, 0.8) 100%);
    }

    html[data-theme="dark"] .applicant-lookup-label {
        color: #94a3b8;
    }

    html[data-theme="dark"] .applicant-lookup-value {
        color: #f1f5f9;
    }

    html[data-theme="dark"] .applicant-upload-note {
        color: #cbd5e1;
    }

    html[data-theme="dark"] .applicant-upload-preview-container {
        background: linear-gradient(135deg, rgba(30, 41, 59, 0.8) 0%, rgba(15, 23, 42, 0.8) 100%);
        border-color: rgba(250, 204, 21, 0.3);
        box-shadow: 0 8px 24px rgba(250, 204, 21, 0.08);
    }

    html[data-theme="dark"] .applicant-preview-replace-btn {
        background: #facc15;
        color: #701315;
    }

    html[data-theme="dark"] .applicant-preview-replace-btn:hover {
        background: #fde68a;
        box-shadow: 0 4px 12px rgba(250, 204, 21, 0.2);
    }

    html[data-theme="dark"] .applicant-preview-remove-btn {
        background: rgba(220, 38, 38, 0.7);
        border-color: rgba(220, 38, 38, 0.5);
        color: #f1f5f9;
    }

    html[data-theme="dark"] .applicant-preview-remove-btn:hover {
        background: rgba(220, 38, 38, 0.85);
        border-color: rgba(220, 38, 38, 0.7);
        box-shadow: 0 4px 12px rgba(220, 38, 38, 0.2);
    }

    @media (max-width: 640px) {
        .applicant-file-actions,
        .saved-review-grid {
            grid-template-columns: 1fr;
        }

        .applicant-ref-actions {
            grid-template-columns: 1fr;
        }
    }
    html[data-theme="dark"] .applicant-ref-col {
        background: linear-gradient(180deg, rgba(18,18,18,0.98), rgba(28,18,18,0.98));
        border-color: rgba(250, 204, 21, 0.14);
    }
    html[data-theme="dark"] .applicant-ref-title { color: #f8fafc; }
    html[data-theme="dark"] .applicant-ref-copy  { color: #94a3b8; }
    html[data-theme="dark"] .applicant-ref-input {
        background: rgba(30, 41, 59, 0.9);
        border-color: rgba(148, 163, 184, 0.24);
        color: #f1f5f9;
    }
    @media (max-width: 640px) {
        .applicant-ref-grid { grid-template-columns: 1fr; }
    }

    /* Medical Condition Section */
    .applicant-medical-condition-section {
        display: none;
        width: 100%;
        grid-template-columns: minmax(0, 1.35fr) minmax(280px, 0.65fr);
        gap: 14px;
    }

    .applicant-medical-condition-section.show {
        display: grid;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-medical-condition-section.show {
        grid-template-columns: minmax(0, 1.25fr) minmax(320px, 0.75fr);
        gap: 10px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow #applicantEncodeRemarksField {
        display: none !important;
    }

    .applicant-screening-panel {
        min-width: 0;
        padding: 18px 20px;
        background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
        border: 1px solid #0284c7;
        border-radius: 12px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-medical-condition-section.show {
        grid-template-columns: minmax(0, 1.05fr) minmax(360px, 0.95fr);
        gap: 14px;
        align-items: stretch;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-review-source-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
        margin: 12px 0 16px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-review-source-grid .applicant-lookup-card {
        min-height: 112px;
        align-items: flex-start;
        gap: 12px;
        padding: 18px;
        border: 0;
        border-radius: 10px;
        background: #ffffff;
        box-shadow: 0 10px 22px rgba(15, 23, 42, 0.05);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-review-source-grid .applicant-lookup-icon {
        display: inline-flex;
        width: 52px;
        height: 52px;
        min-width: 52px;
        border-radius: 8px;
        background: linear-gradient(135deg, #8b0000, #b91c1c);
        color: #ffffff;
        font-size: 18px;
        box-shadow: 0 10px 18px rgba(127, 29, 29, 0.18);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-review-source-grid .applicant-lookup-label {
        color: #111827;
        font-size: 12px;
        font-weight: 900;
        text-transform: none;
        letter-spacing: 0;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-review-source-grid .applicant-lookup-value {
        color: #111827;
        font-size: 14px;
        font-weight: 900;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .employee-physical-assessment-panel {
        align-self: stretch;
        height: auto;
        max-height: min(760px, calc(100vh - 190px));
        overflow-y: auto;
        padding: 0;
        border-color: rgba(112, 19, 27, 0.16);
        background:
            linear-gradient(180deg, rgba(255, 255, 255, 0.96), rgba(248, 250, 252, 0.92)),
            radial-gradient(circle at 12% 0%, rgba(250, 204, 21, 0.14), transparent 30%);
        box-shadow: 0 18px 40px rgba(15, 23, 42, 0.10);
        scrollbar-color: rgba(112, 19, 27, 0.36) rgba(226, 232, 240, 0.65);
        scrollbar-width: thin;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-physical-stack {
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 14px;
        align-self: stretch;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .employee-physical-assessment-panel .applicant-screening-panel-title {
        position: sticky;
        top: 0;
        z-index: 2;
        margin: 0;
        padding: 16px 20px 14px;
        border-bottom: 1px solid rgba(112, 19, 27, 0.12);
        background: rgba(255, 255, 255, 0.78);
        backdrop-filter: blur(14px);
        color: #70131b;
        font-size: 14px;
        letter-spacing: 0.02em;
    }

    .employee-physical-exam-template {
        display: none;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template {
        display: block;
        padding: 18px 20px 20px;
        color: #111827;
        font-size: 13px;
        font-weight: 650;
        line-height: 1.55;
    }

    #applicantRefModal .applicant-modal-shell.is-student-lookup .employee-physical-exam-template {
        display: none !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-dependent-lookup .employee-physical-exam-template {
        display: block !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-student-lookup .employee-physical-assessment-panel {
        padding: 0 18px 18px;
        border-color: rgba(112, 19, 27, .2);
        background: #fff8f8;
    }

    #applicantRefModal .applicant-modal-shell.is-student-lookup .applicant-vitals-grid label span.walkin-required-marker,
    #applicantRefModal .applicant-modal-shell.is-student-lookup .applicant-findings-label span.walkin-required-marker,
    #applicantRefModal .applicant-modal-shell.is-student-lookup .employee-physical-assessment-panel label > span.walkin-required-marker {
        display: none !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-student-lookup .employee-physical-assessment-panel .applicant-screening-panel-title {
        margin: 0 -18px 16px;
        padding: 15px 18px;
        border-bottom: 1px solid rgba(112, 19, 27, .16);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-student-lookup .employee-physical-assessment-panel .applicant-vitals-grid {
        gap: 16px 14px;
        padding: 0 2px 2px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-student-lookup .employee-physical-assessment-panel .applicant-condition-field {
        gap: 7px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-student-lookup .employee-physical-assessment-panel .vital-status {
        display: block !important;
        min-height: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        font-size: 11px;
        line-height: 1.25;
        box-shadow: none !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template h5 {
        display: inline-flex;
        align-items: center;
        min-height: 30px;
        margin: 0 0 16px;
        padding: 6px 11px;
        border: 1px solid rgba(112, 19, 27, 0.14);
        border-radius: 999px;
        background: rgba(112, 19, 27, 0.06);
        color: #70131b;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: 0.06em;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template p {
        margin: 0 0 10px;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-section {
        display: grid;
        gap: 8px;
        margin-bottom: 12px;
        padding: 12px;
        border: 1px solid rgba(226, 232, 240, 0.95);
        border-radius: 10px;
        background: rgba(255, 255, 255, 0.88);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-section > strong {
        color: #70131b;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: 0.03em;
        text-transform: uppercase;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px 16px;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options label,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-line {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        margin: 0;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options label {
        min-height: 34px;
        padding: 7px 11px;
        border: 1px solid rgba(203, 213, 225, 0.92);
        border-radius: 6px;
        background: #ffffff;
        color: #334155;
        font-size: 12px;
        font-weight: 800;
        cursor: pointer;
        transition: border-color 0.18s ease, background 0.18s ease, color 0.18s ease, box-shadow 0.18s ease;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options label:has(input[type="checkbox"]:checked) {
        border-color: rgba(112, 19, 27, 0.38);
        background: rgba(112, 19, 27, 0.08);
        color: #70131b;
        box-shadow: 0 6px 14px rgba(112, 19, 27, 0.08);
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options label:has(input[type="radio"]:checked) {
        border-color: rgba(112, 19, 27, 0.38);
        background: rgba(112, 19, 27, 0.08);
        color: #70131b;
        box-shadow: 0 6px 14px rgba(112, 19, 27, 0.08);
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options input[type="checkbox"],
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options input[type="radio"] {
        width: 16px;
        height: 16px;
        accent-color: #70131b;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template input[type="text"],
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template input[type="date"] {
        min-width: 110px;
        width: 150px;
        height: 32px;
        padding: 5px 9px;
        border: 1px solid rgba(148, 163, 184, 0.72);
        border-radius: 8px;
        background: #ffffff;
        color: #111827;
        font-size: 13px;
        font-weight: 700;
        outline: none;
        transition: border-color 0.18s ease, box-shadow 0.18s ease;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template input[type="text"]:focus,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template input[type="date"]:focus {
        border-color: rgba(112, 19, 27, 0.55);
        box-shadow: 0 0 0 3px rgba(112, 19, 27, 0.10);
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col {
        display: grid;
        grid-template-columns: 1fr;
        gap: 10px 12px;
        margin: 0 0 12px;
        padding: 12px;
        border: 1px solid rgba(226, 232, 240, 0.95);
        border-radius: 10px;
        background: rgba(255, 255, 255, 0.88);
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col label {
        display: grid;
        grid-template-columns: 70px minmax(0, 1fr) auto;
        align-items: center;
        gap: 7px;
        margin: 0;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col input[type="text"] {
        width: 100%;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-assessment-panel .applicant-screening-panel-copy,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-assessment-panel .applicant-vitals-grid {
        display: none !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .employee-physical-assessment-panel .applicant-vitals-grid {
        display: grid !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-dependent-lookup .employee-physical-assessment-panel .applicant-vitals-grid {
        display: none !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col {
        gap: 9px 10px;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col label {
        grid-template-columns: minmax(64px, auto) minmax(0, 128px) auto minmax(48px, auto);
        gap: 6px;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col input[type="text"],
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col input[type="date"],
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col select {
        width: 128px;
        min-width: 0;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col input[readonly] {
        background: #f1f5f9;
        color: #475569;
        cursor: not-allowed;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-validation,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-bmi-category {
        min-width: 48px;
        color: #64748b;
        font-size: 10px;
        font-weight: 850;
        white-space: nowrap;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-validation.is-valid,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-bmi-category.is-normal {
        color: #15803d;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-validation.is-invalid,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-bmi-category.is-underweight,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-bmi-category.is-overweight,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-bmi-category.is-obese {
        color: #b91c1c;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options > span {
        font-size: 12px;
        font-weight: 800;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options .employee-exam-option-heading {
        display: inline-flex;
        align-items: center;
        font-size: 11px !important;
        line-height: 1.2;
        font-weight: 800;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-skin-options {
        align-items: start;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-skin-scars-group {
        display: grid;
        gap: 6px;
        flex: 0 0 100%;
        min-width: 0;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-skin-scars-options {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-fit-select-shell {
        width: 180px;
        min-width: 180px;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options select,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-line select {
        width: 180px;
        min-width: 0;
        height: 32px;
        padding: 5px 9px;
        border: 1px solid rgba(148, 163, 184, 0.72);
        border-radius: 8px;
        background: #ffffff;
        color: #111827;
        font-size: 12px;
        font-weight: 700;
    }

    /* Keep the vital-sign rows on one shared alignment grid. */
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col label {
        grid-template-columns: 125px minmax(90px, 128px) auto 60px;
        font-size: 12px;
        line-height: 1.35;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col input[type="text"],
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col input[type="date"],
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col select {
        width: 100%;
        max-width: 100%;
        font-size: 12px;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-validation,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-bmi-category {
        min-width: 0;
        font-size: 12px !important;
        line-height: 1.2;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col label > span {
        font-size: 12px !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-assessment-panel {
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.12);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-bmi-assessment-section {
        padding: 16px 18px 18px;
        border-color: rgba(112, 19, 27, 0.18);
        background:
            linear-gradient(180deg, rgba(255, 255, 255, 0.98), rgba(255, 248, 248, 0.94)),
            radial-gradient(circle at 12% 0%, rgba(250, 204, 21, 0.12), transparent 28%);
        box-shadow: 0 14px 34px rgba(15, 23, 42, 0.08);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-bmi-assessment-section .applicant-screening-panel-title {
        margin: 0 0 12px;
        color: #70131b;
        font-size: 14px;
        letter-spacing: 0.02em;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-bmi-assessment-section .bmi-gauge-card {
        margin-top: 0;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-physical-stack .bmi-gauge-layout {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-physical-stack .bmi-gauge-meter {
        width: min(300px, 100%);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-physical-stack .bmi-gauge-summary {
        margin-bottom: 6px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-physical-stack .bmi-gauge-summary strong {
        font-size: 18px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-physical-stack .bmi-gauge-summary span,
    #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-physical-stack .bmi-gauge-details {
        font-size: 12px;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-section,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .bmi-gauge-card {
        box-shadow: 0 6px 16px rgba(15, 23, 42, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.72);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-screening-panel:not(.applicant-bmi-assessment-section) {
        padding: 0;
        border-radius: 10px;
        border-color: transparent;
        background: transparent;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-screening-panel:not(.applicant-bmi-assessment-section) {
        padding: 18px;
        border-radius: 10px;
        border-color: #e5e7eb;
        background: #ffffff;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.05);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-review-panel {
        background: linear-gradient(180deg, #f0f9ff, #ffffff);
        border-color: #bae6fd;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-review-source-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
        margin: 10px 0 16px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-review-source-grid .applicant-lookup-card {
        min-height: 112px;
        padding: 18px;
        align-items: flex-start;
        background: #ffffff;
        border-color: #dbe3ef;
        border-radius: 10px;
        box-shadow: 0 6px 16px rgba(15, 23, 42, 0.04);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-review-source-grid .applicant-lookup-icon {
        display: inline-flex;
        width: 52px;
        height: 52px;
        min-width: 52px;
        border-radius: 8px;
        background: linear-gradient(135deg, #8b0000, #b91c1c);
        color: #ffffff;
        font-size: 18px;
        box-shadow: 0 10px 18px rgba(127, 29, 29, 0.18);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-review-source-grid .applicant-lookup-label {
        color: #111827;
        font-size: 14px;
        font-weight: 900;
        text-transform: none;
        letter-spacing: 0;
    }

    .applicant-review-result-badge {
        display: inline-flex;
        align-items: center;
        min-height: 26px;
        margin: 5px 0 9px;
        padding: 4px 12px;
        border-radius: 9px;
        border: 1px solid #bbf7d0;
        background: #ecfdf3;
        color: #15803d;
        font-size: 12px;
        font-weight: 900;
    }

    .applicant-review-result-badge.needs-review {
        border-color: #fde68a;
        background: #fff7ed;
        color: #d97706;
    }

    .applicant-review-result-detail {
        display: block;
        color: #475569;
        font-size: 13px;
        font-weight: 700;
    }

    .applicant-screening-panel-title {
        margin: 0 0 13px;
        color: #0f172a;
        font-size: 15px;
        font-weight: 800;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-screening-panel-title {
        margin: 0;
        padding: 16px 18px 0;
        color: #70131b;
        font-size: 16px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-screening-panel-title {
        margin-bottom: 10px;
        color: #111827;
        font-size: 15px;
    }

    .applicant-screening-panel-copy {
        margin: -7px 0 15px;
        color: #64748b;
        font-size: 12px;
        line-height: 1.5;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-screening-panel-copy {
        margin: 0;
        padding: 4px 18px 0;
        font-size: 11px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-screening-panel-copy {
        margin: -6px 0 10px;
        font-size: 11px;
    }

    .applicant-review-panel {
        display: flex;
        flex-direction: column;
        gap: 14px;
    }

    .applicant-vitals-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid {
        grid-template-columns: 1fr;
        gap: 0;
        border: 1px solid #e5e7eb;
        border-radius: 10px;
        overflow: hidden;
        background: #ffffff;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field {
        display: grid;
        grid-template-columns: minmax(105px, 1fr) minmax(54px, 0.45fr) auto;
        align-items: center;
        gap: 10px;
        padding: 9px 12px;
        border-bottom: 1px solid #eef2f7;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field::after {
        content: "✓ Normal";
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 28px;
        padding: 4px 12px;
        border-radius: 999px;
        border: 1px solid #bbf7d0;
        background: #ecfdf3;
        color: #15803d;
        font-size: 12px;
        font-weight: 900;
        white-space: nowrap;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(7)::after {
        content: "✓ Negative";
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(8),
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(9) {
        display: none !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(7) {
        border-bottom: 0;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field label {
        color: #475569;
        font-size: 12px;
        font-weight: 800;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-input,
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-textarea {
        min-height: 30px;
        padding: 4px 0;
        border: 0;
        background: transparent;
        color: #111827;
        font-size: 13px;
        font-weight: 900;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-input:not([readonly]),
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-textarea:not([readonly]) {
        min-height: 40px;
        padding: 8px 10px;
        border: 1px solid #facc15;
        border-radius: 8px;
        background: #fffbea;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field::after {
        content: none !important;
        display: none !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field small {
        grid-column: 2 / -1;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .vital-status {
        align-self: center;
        justify-self: end;
        min-width: 76px;
        font-size: 11px;
        text-align: center;
        white-space: nowrap;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .voice-field-inline-mic {
        display: none !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-screening-panel:not(.is-readonly-review) .applicant-vitals-grid .voice-field-inline-mic {
        display: inline-flex !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-findings-options {
        display: flex;
        gap: 6px;
        justify-content: flex-end;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-findings-option span {
        min-height: 30px;
        padding: 4px 12px;
        border-radius: 999px;
        font-size: 11px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid {
        position: relative;
        grid-template-columns: repeat(2, minmax(0, 1fr)) 340px;
        align-items: start;
        gap: 14px 22px;
        padding-top: 14px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid::before {
        content: "";
        position: absolute;
        inset: 0 362px 0 0;
        border: 1px solid #e5e7eb;
        border-radius: 10px;
        background: #ffffff;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.05);
        z-index: 0;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field {
        gap: 5px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field {
        position: relative;
        z-index: 1;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(-n+6) {
        padding: 0 18px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(1) {
        grid-column: 1;
        grid-row: 1;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(2) {
        grid-column: 2;
        grid-row: 1;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(3) {
        grid-column: 1;
        grid-row: 2;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(4) {
        grid-column: 2;
        grid-row: 2;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(5) {
        grid-column: 1;
        grid-row: 3;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(6) {
        grid-column: 2;
        grid-row: 3;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(7) {
        grid-column: 3;
        grid-row: 1;
        padding: 16px 18px 10px;
        transform: translateY(-14px);
        border: 1px solid #e5e7eb;
        border-bottom: 0;
        border-radius: 10px 10px 0 0;
        background: #ffffff;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.05);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(8) {
        grid-column: 3;
        grid-row: 2;
        padding: 0 18px 10px;
        transform: translateY(-14px);
        border-inline: 1px solid #e5e7eb;
        background: #ffffff;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(9) {
        grid-column: 3;
        grid-row: 3 / span 3;
        padding: 8px 18px 16px;
        transform: translateY(-14px);
        border: 1px solid #e5e7eb;
        border-top: 0;
        border-radius: 0 0 10px 10px;
        background: #ffffff;
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.05);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field.is-full {
        grid-column: auto;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid:has(#applicantCovidDateField.walkin-initially-hidden) .applicant-condition-field:nth-child(9) {
        grid-row: 2 / span 4;
    }

    @media (max-width: 980px) {
        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-details {
            padding-left: 14px;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid::before {
            display: none;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(-n+6) {
            padding: 0;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(7),
        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(8),
        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(9) {
            grid-column: 1 / -1;
            grid-row: auto;
            transform: none;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-actions {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 640px) {
        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-result {
            padding-left: 78px;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-result::after {
            width: 42px;
            height: 42px;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-grid,
        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid,
        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-actions {
            grid-template-columns: 1fr;
        }
    }

    .applicant-vitals-grid .applicant-condition-field.is-full {
        grid-column: 1 / -1;
    }

    .applicant-condition-header {
        display: flex;
        align-items: center;
    }

    .applicant-findings-review {
        display: grid;
        gap: 8px;
        padding-bottom: 13px;
        border-bottom: 1px solid rgba(3, 105, 161, 0.18);
    }

    .applicant-findings-label {
        color: #334155;
        font-size: 13px;
        font-weight: 700;
    }

    .applicant-findings-options {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
    }

    .applicant-findings-option {
        position: relative;
        cursor: pointer;
    }

    .applicant-findings-option input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }

    .applicant-findings-option span {
        position: relative;
        overflow: hidden;
        min-height: 42px;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 9px 12px;
        border: 1px solid rgba(3, 105, 161, 0.28);
        border-radius: 8px;
        background: #ffffff;
        color: #334155;
        font-size: 13px;
        font-weight: 750;
        text-align: center;
        isolation: isolate;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
    }

    .applicant-findings-option span::after {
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
        transition: transform 1.2s ease;
        pointer-events: none;
    }

    .applicant-findings-option input:checked + span {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        box-shadow: 0 10px 18px rgba(202, 138, 4, .18);
    }

    .applicant-findings-option:hover span,
    .applicant-findings-option input:focus-visible + span,
    .applicant-findings-option:hover input:checked + span,
    .applicant-findings-option input:checked:focus-visible + span {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        transform: translateY(-1px);
        box-shadow: 0 10px 18px rgba(202, 138, 4, .18);
    }

    .applicant-findings-option:hover span::after,
    .applicant-findings-option input:focus-visible + span::after {
        transform: translateX(135%);
    }

    .applicant-condition-toggle {
        display: flex;
        align-items: center;
        gap: 10px;
        cursor: pointer;
        user-select: none;
    }

    .applicant-condition-checkbox {
        width: 18px;
        height: 18px;
        cursor: pointer;
        accent-color: #0369a1;
    }

    .applicant-condition-toggle-text {
        font-weight: 600;
        color: #0369a1;
        font-size: 14px;
    }

    .applicant-pending-reasons {
        display: grid;
        gap: 8px;
        padding: 2px 0 4px;
    }

    .applicant-pending-reason-option {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 12px;
        border: 1px solid rgba(3, 105, 161, 0.24);
        border-radius: 8px;
        background: #ffffff;
        color: #334155;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
    }

    .applicant-pending-reason-option input {
        width: 18px;
        height: 18px;
        margin: 0;
        accent-color: #70131b;
        cursor: pointer;
    }

    .applicant-pending-reason-option:has(input:checked) {
        border-color: rgba(112, 19, 27, 0.5);
        background: #fff7ed;
        color: #70131b;
    }

    .applicant-condition-fields {
        display: flex;
        flex-direction: column;
        gap: 12px;
        width: 100%;
    }

    .applicant-condition-field {
        display: flex;
        flex-direction: column;
        gap: 6px;
        width: 100%;
    }

    .applicant-condition-field label {
        font-size: 13px;
        font-weight: 600;
        color: #334155;
    }

    .applicant-condition-input,
    .applicant-condition-textarea {
        width: 100%;
        box-sizing: border-box;
        padding: 10px 12px;
        border: 1px solid #0284c7;
        border-radius: 8px;
        font-size: 14px;
        font-family: inherit;
        background: #ffffff;
        color: #1e293b;
        transition: all 0.2s ease;
    }

    .applicant-condition-input:focus,
    .applicant-condition-textarea:focus {
        outline: none;
        border-color: #0369a1;
        box-shadow: 0 0 0 3px rgba(3, 105, 161, 0.1);
    }

    .vital-status {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        align-self: flex-start;
        min-height: 28px;
        max-width: 100%;
        padding: 4px 10px;
        border-radius: 999px;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        color: #475569;
        font-size: 11px;
        font-weight: 800;
        line-height: 1.25;
        white-space: normal;
    }

    .vital-status.is-normal {
        border-color: #bbf7d0;
        background: #ecfdf3;
        color: #15803d;
    }

    .vital-status.is-warning {
        border-color: #fde68a;
        background: #fffbeb;
        color: #92400e;
    }

    .vital-status.is-danger {
        border-color: #fecaca;
        background: #fef2f2;
        color: #b91c1c;
    }

    .vital-status.is-muted {
        border-color: #e2e8f0;
        background: #f8fafc;
        color: #64748b;
    }

    .bmi-gauge-card {
        margin-top: 14px;
        padding: 16px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
        box-shadow: 0 14px 30px rgba(15, 23, 42, 0.08);
    }

    .bmi-gauge-summary {
        display: flex;
        align-items: baseline;
        justify-content: center;
        gap: 10px;
        margin-bottom: 10px;
        text-align: center;
        flex-wrap: wrap;
    }

    .bmi-gauge-summary strong {
        color: #020617;
        font-size: 20px;
        font-weight: 900;
    }

    .bmi-gauge-summary span {
        color: #64748b;
        font-size: 15px;
        font-weight: 800;
    }

    .bmi-gauge-card.is-underweight .bmi-gauge-summary span,
    .bmi-gauge-card.is-overweight .bmi-gauge-summary span {
        color: #ca8a04;
    }

    .bmi-gauge-card.is-normal .bmi-gauge-summary span {
        color: #15803d;
    }

    .bmi-gauge-card.is-obese .bmi-gauge-summary span {
        color: #b91c1c;
    }

    .bmi-gauge-layout {
        display: grid;
        grid-template-columns: minmax(240px, 360px) minmax(240px, 1fr);
        align-items: center;
        justify-content: center;
        gap: 20px;
        max-width: 820px;
        margin: 0 auto;
    }

    .bmi-gauge-meter {
        position: relative;
        width: min(360px, 100%);
        aspect-ratio: 420 / 245;
        margin: 0 auto;
        overflow: visible;
    }

    .bmi-gauge-svg {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        overflow: visible;
    }

    .bmi-gauge-segment {
        stroke: none;
    }

    .bmi-gauge-segment.is-low {
        fill: #dc2626;
    }

    .bmi-gauge-segment.is-under {
        fill: #facc15;
    }

    .bmi-gauge-segment.is-normal {
        fill: #059669;
    }

    .bmi-gauge-segment.is-over {
        fill: #fde047;
    }

    .bmi-gauge-segment.is-obese-start {
        fill: #d88487;
    }

    .bmi-gauge-segment.is-obese {
        fill: #b91c1c;
    }

    .bmi-gauge-needle {
        position: absolute;
        left: 50%;
        bottom: 16.3%;
        width: 4px;
        height: 43%;
        border-radius: 999px;
        background: #525252;
        transform: translateX(-50%) rotate(-90deg);
        transform-origin: 50% 100%;
        transition: transform 520ms cubic-bezier(.22, .9, .28, 1.12);
        z-index: 3;
    }

    .bmi-gauge-needle::before {
        content: "";
        position: absolute;
        top: -10px;
        left: 50%;
        width: 0;
        height: 0;
        border-left: 9px solid transparent;
        border-right: 9px solid transparent;
        border-bottom: 18px solid #111827;
        transform: translateX(-50%);
    }

    .bmi-gauge-pivot {
        position: absolute;
        left: 50%;
        bottom: calc(16.3% - 6.5px);
        width: 13px;
        height: 13px;
        border-radius: 999px;
        background: #737373;
        transform: translateX(-50%);
        z-index: 6;
    }

    .bmi-gauge-value {
        position: absolute;
        left: 50%;
        bottom: 25%;
        transform: translateX(-50%);
        color: #020617;
        font-size: clamp(22px, 6vw, 38px);
        font-weight: 900;
        line-height: 1;
        white-space: nowrap;
        z-index: 5;
    }

    .bmi-gauge-svg-label {
        color: #0f172a;
        fill: currentColor;
        font-size: 14px;
        font-weight: 800;
        pointer-events: none;
        text-anchor: middle;
    }

    .bmi-gauge-details {
        margin: 0;
        padding-left: 20px;
        color: #0f172a;
        font-size: 13px;
        line-height: 1.45;
    }

    .bmi-gauge-details li + li {
        margin-top: 4px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .bmi-gauge-layout {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .bmi-gauge-card {
        margin-top: 12px;
        padding: 14px;
        box-shadow: none;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .bmi-gauge-meter {
        width: min(300px, 100%);
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .bmi-gauge-summary {
        margin-bottom: 6px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .bmi-gauge-summary strong {
        font-size: 19px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .bmi-gauge-summary span {
        font-size: 13px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .bmi-gauge-svg-label {
        font-size: 13px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .bmi-gauge-value {
        font-size: clamp(22px, 5vw, 30px);
    }

    @media (max-width: 760px) {
        .bmi-gauge-layout {
            grid-template-columns: 1fr;
        }

        .bmi-gauge-card {
            padding: 12px;
        }

        .bmi-gauge-summary strong {
            font-size: 18px;
        }

        .bmi-gauge-details {
            font-size: 12px;
        }
    }

    .applicant-condition-textarea {
        resize: vertical;
        min-height: 120px;
    }

    .applicant-condition-textarea[readonly] {
        background: #f8fafc;
        color: #334155;
        cursor: default;
    }

    #applicantRefModal .has-lookup-result .applicant-condition-input {
        min-height: 48px;
        padding: 12px 14px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-field label {
        color: #111827;
        font-size: 12px;
        font-weight: 800;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-input,
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-textarea {
        min-height: 42px;
        padding: 9px 13px;
        border-color: #dbe3ef;
        border-radius: 8px;
        font-size: 14px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-textarea {
        min-height: 116px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-findings-options {
        gap: 8px;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-findings-option span {
        min-height: 42px;
        border-color: #dbe3ef;
        font-size: 13px;
    }

    .applicant-documents-trigger {
        display: none;
        width: 100%;
        min-height: 50px;
        align-items: center;
        justify-content: center;
        gap: 9px;
        padding: 12px 16px;
        border: 1px solid #70131b;
        border-radius: 10px;
        background: #70131b;
        color: #ffffff;
        font: inherit;
        font-size: 14px;
        font-weight: 800;
        cursor: pointer;
        transition: background-color 0.2s ease, color 0.2s ease, transform 0.2s ease;
    }

    .applicant-documents-trigger.is-visible {
        display: inline-flex;
    }

    .applicant-documents-trigger:hover {
        background: #facc15;
        color: #70131b;
        transform: translateY(-1px);
    }

    .applicant-documents-trigger svg {
        width: 20px;
        height: 20px;
    }

    .applicant-documents-count {
        min-width: 24px;
        padding: 3px 7px;
        border-radius: 999px;
        background: rgba(112, 19, 27, 0.12);
        color: inherit;
        font-size: 11px;
    }

    .applicant-documents-modal {
        width: min(1180px, 96vw);
    }

    .applicant-documents-workspace {
        display: grid;
        grid-template-columns: 250px minmax(0, 1fr);
        gap: 16px;
        height: min(74vh, 760px);
        min-height: 520px;
    }

    .applicant-documents-sidebar {
        min-width: 0;
        padding-right: 12px;
        border-right: 1px solid #e2e8f0;
        overflow-y: auto;
    }

    .applicant-documents-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 9px;
    }

    .applicant-document-card {
        display: grid;
        grid-template-columns: 36px minmax(0, 1fr);
        align-items: center;
        gap: 9px;
        min-width: 0;
        padding: 10px;
        border: 1px solid #e2e8f0;
        border-radius: 9px;
        background: #ffffff;
        transition: border-color .18s ease, background-color .18s ease, box-shadow .18s ease;
    }

    .applicant-document-card.is-active {
        border-color: #800000;
        background: #fff7ed;
        box-shadow: 0 0 0 2px rgba(128, 0, 0, 0.08);
    }

    .applicant-document-card.is-missing {
        border-color: #fecaca;
        background: #fff1f2;
    }

    .applicant-document-icon {
        width: 36px;
        height: 36px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        background: #fff7ed;
        color: #800000;
        font-size: 9px;
        font-weight: 900;
    }

    .applicant-document-icon svg {
        width: 18px;
        height: 18px;
    }

    .applicant-document-copy {
        min-width: 0;
        flex: 1;
    }

    .applicant-document-copy strong,
    .applicant-document-copy span {
        display: block;
    }

    .applicant-document-copy strong {
        color: #111827;
        font-size: 12px;
        line-height: 1.35;
    }

    .applicant-document-copy span {
        margin-top: 2px;
        color: #64748b;
        font-size: 10px;
    }

    .applicant-document-actions {
        display: flex;
        grid-column: 1 / -1;
        flex: 0 0 auto;
        align-items: center;
        gap: 7px;
    }

    .applicant-document-view {
        flex: 1;
        padding: 7px 8px;
        border: 1px solid #800000;
        border-radius: 7px;
        background: #ffffff;
        color: #800000;
        font-size: 10px;
        font-weight: 800;
        text-decoration: none;
        text-align: center;
        transition: background-color 0.2s ease, color 0.2s ease;
        cursor: pointer;
    }

    .applicant-document-view:hover {
        background: #800000;
        color: #facc15;
    }

    .applicant-document-view.is-disabled,
    .applicant-document-view.is-disabled:hover {
        border-color: #fecaca;
        background: #fee2e2;
        color: #991b1b;
        cursor: default;
    }

    .applicant-documents-empty {
        grid-column: 1 / -1;
        padding: 24px;
        border: 1px dashed #cbd5e1;
        border-radius: 12px;
        color: #64748b;
        text-align: center;
        font-size: 14px;
        font-weight: 700;
    }

    .applicant-document-preview-panel {
        display: flex;
        min-width: 0;
        min-height: 0;
        flex-direction: column;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        overflow: hidden;
        background: #f8fafc;
    }

    .applicant-document-preview-panel.is-visible {
        display: flex;
    }

    .applicant-document-preview-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 14px;
        border-bottom: 1px solid #e2e8f0;
        background: #ffffff;
    }

    .applicant-document-preview-head strong {
        color: #111827;
        font-size: 14px;
    }

    .applicant-document-preview-close {
        min-height: 34px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 7px 11px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
        color: #800000;
        font-size: 11px;
        font-weight: 800;
        text-decoration: none;
        cursor: pointer;
    }

    .applicant-document-preview-frame,
    .applicant-document-preview-image {
        width: 100%;
        height: 100%;
        min-height: 0;
        flex: 1;
        border: 0;
        background: #ffffff;
    }

    .applicant-document-preview-image {
        display: none;
        object-fit: contain;
        padding: 14px;
    }

    .applicant-document-preview-empty {
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 30px;
        color: #64748b;
        font-size: 13px;
        font-weight: 700;
        text-align: center;
    }

    html[data-theme="dark"] .applicant-document-card {
        background: #111827;
        border-color: rgba(250, 204, 21, 0.16);
    }

    html[data-theme="dark"] .applicant-document-copy strong {
        color: #f8fafc;
    }

    html[data-theme="dark"] .applicant-document-copy span,
    html[data-theme="dark"] .applicant-documents-empty {
        color: #cbd5e1;
    }

    html[data-theme="dark"] .applicant-document-icon,
    html[data-theme="dark"] .applicant-document-view {
        background: #1f2937;
        border-color: rgba(250, 204, 21, 0.24);
        color: #fde68a;
    }

    html[data-theme="dark"] .applicant-document-preview-panel,
    html[data-theme="dark"] .applicant-document-preview-head {
        background: #111827;
        border-color: rgba(250, 204, 21, 0.16);
    }

    html[data-theme="dark"] .applicant-document-preview-head strong {
        color: #f8fafc;
    }

    @media (max-width: 760px) {
        #applicantRefModal .applicant-modal-shell,
        #applicantRefModal .applicant-modal-shell.has-lookup-result {
            width: 100%;
        }

        .applicant-medical-condition-section.show {
            grid-template-columns: 1fr;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .employee-physical-assessment-panel {
            height: auto;
            max-height: min(70vh, 560px);
        }

        .applicant-file-actions {
            grid-template-columns: 1fr;
        }

        .applicant-documents-workspace {
            grid-template-columns: 1fr;
            height: auto;
            min-height: 0;
        }

        .applicant-documents-sidebar {
            max-height: 230px;
            padding-right: 0;
            padding-bottom: 12px;
            border-right: 0;
            border-bottom: 1px solid #e2e8f0;
        }

        .applicant-document-card {
            align-items: center;
        }

        .applicant-document-preview-panel {
            min-height: 520px;
        }
    }

    html[data-theme="dark"] .applicant-screening-panel {
        background: linear-gradient(135deg, rgba(3, 105, 161, 0.15) 0%, rgba(2, 132, 199, 0.15) 100%);
        border-color: rgba(3, 105, 161, 0.3);
    }

    html[data-theme="dark"] .applicant-screening-panel-title {
        color: #f8fafc;
    }

    html[data-theme="dark"] .applicant-screening-panel-copy {
        color: #cbd5e1;
    }

    html[data-theme="dark"] .bmi-gauge-card {
        border-color: rgba(148, 163, 184, 0.26);
        background: rgba(15, 23, 42, 0.82);
        box-shadow: none;
    }

    html[data-theme="dark"] .bmi-gauge-summary strong,
    html[data-theme="dark"] .bmi-gauge-value,
    html[data-theme="dark"] .bmi-gauge-svg-label,
    html[data-theme="dark"] .bmi-gauge-details {
        color: #f8fafc;
    }

    html[data-theme="dark"] .bmi-gauge-summary span {
        color: #cbd5e1;
    }

    html[data-theme="dark"] .applicant-documents-sidebar {
        border-color: rgba(250, 204, 21, 0.16);
    }

    html[data-theme="dark"] .applicant-document-card.is-active {
        border-color: #facc15;
        background: rgba(250, 204, 21, 0.1);
    }

    .clinic-success-overlay {
        position: fixed;
        z-index: 9999;
        inset: 0;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 20px;
        background: rgba(15, 23, 42, .58);
        backdrop-filter: blur(5px);
    }

    .clinic-success-overlay.is-open {
        display: flex;
    }

    .clinic-success-card {
        position: relative;
        width: min(420px, calc(100vw - 28px));
        padding: 38px 32px 28px;
        border: 1px solid rgba(112, 19, 27, .10);
        border-radius: 16px;
        background: #ffffff;
        box-shadow: 0 24px 54px rgba(15, 23, 42, .3);
        text-align: center;
        animation: clinicSuccessPop .38s cubic-bezier(.2, .9, .25, 1.2);
        overflow: hidden;
    }

    .clinic-success-check {
        position: relative;
        width: 88px;
        height: 88px;
        display: grid;
        place-items: center;
        margin: 6px auto 22px;
        border-radius: 999px;
        background: radial-gradient(circle at 35% 24%, #9f2435 0%, #70131b 62%, #4f1017 100%);
        color: #ffffff;
        box-shadow: 0 12px 26px rgba(112, 19, 27, .24);
        animation: clinicCheckPop .48s .12s cubic-bezier(.2, .9, .25, 1.25) both;
    }

    .clinic-success-ring,
    .clinic-success-check::before,
    .clinic-success-check::after {
        content: "";
        position: absolute;
        inset: -22px;
        border-radius: inherit;
        border: 2px solid rgba(148, 163, 184, .42);
        pointer-events: none;
        animation: clinicSuccessPulse 2.15s ease-out infinite;
    }

    .clinic-success-ring {
        inset: -38px;
        animation-delay: .34s;
        border-color: rgba(148, 163, 184, .32);
    }

    .clinic-success-check::after {
        inset: -54px;
        animation-delay: .68s;
        border-color: rgba(148, 163, 184, .22);
    }

    .clinic-success-check svg {
        width: 44px;
        height: 44px;
        stroke-width: 3.2;
        position: relative;
        z-index: 1;
        animation: clinicCheckIconIn .42s .25s cubic-bezier(.2, .9, .25, 1.35) both;
    }

    .clinic-success-card strong {
        display: block;
        color: #70131b;
        font-size: clamp(22px, 3vw, 30px);
        font-weight: 900;
        line-height: 1.15;
        margin-bottom: 10px;
    }

    .clinic-success-card p {
        margin: 0 auto 24px;
        max-width: 310px;
        color: #4b5563;
        font-size: 14px;
        font-weight: 700;
        line-height: 1.6;
    }

    .clinic-success-card hr {
        border: 0;
        border-top: 1px solid #f1e3e5;
        margin: 0 0 22px;
    }

    .clinic-success-close {
        position: absolute;
        top: 16px;
        right: 16px;
        width: 38px;
        height: 38px;
        border-radius: 999px;
        border: 0;
        background: #f2dfe3;
        color: #70131B;
        display: inline-grid;
        place-items: center;
        cursor: pointer;
    }

    .clinic-success-close svg {
        width: 19px;
        height: 19px;
        stroke-width: 2.4;
    }

    .clinic-success-continue {
        width: 100%;
        min-height: 50px;
        border: 0;
        border-radius: 9px;
        background: linear-gradient(135deg, #70131B, #9a1b2c);
        color: #ffffff;
        font-weight: 900;
        font-size: 15px;
        cursor: pointer;
        box-shadow: 0 16px 34px rgba(112, 19, 27, .20);
    }

    .clinic-success-continue[hidden],
    .approval-evaluation-actions[hidden] {
        display: none !important;
    }

    .approval-evaluation-actions {
        display: grid;
        grid-template-columns: minmax(100px, .78fr) minmax(150px, 1.22fr);
        gap: 10px;
    }

    .approval-evaluation-actions button {
        position: relative;
        display: inline-flex;
        min-width: 0;
        min-height: 46px;
        align-items: center;
        justify-content: center;
        gap: 8px;
        overflow: hidden;
        padding: 9px 12px;
        border: 1px solid #8d1020;
        border-radius: 8px;
        background: #8d1020;
        color: #ffffff;
        font: inherit;
        font-size: 13px;
        font-weight: 800;
        cursor: pointer;
        transition: background-color .22s ease, border-color .22s ease, color .22s ease, box-shadow .22s ease;
    }

    .approval-evaluation-actions button::before {
        position: absolute;
        top: -70%;
        left: -28%;
        width: 22%;
        height: 240%;
        content: '';
        background: rgba(255, 255, 255, .72);
        pointer-events: none;
        transform: translateX(-260%) rotate(18deg);
    }

    .approval-evaluation-actions button:hover:not(:disabled),
    .approval-evaluation-actions button:focus-visible:not(:disabled) {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        box-shadow: 0 8px 18px rgba(250, 204, 21, .24);
        outline: none;
    }

    .approval-evaluation-actions button:hover:not(:disabled)::before {
        animation: approvalEvaluationSweep .75s ease both;
    }

    .approval-evaluation-actions button:disabled {
        cursor: wait;
        opacity: .72;
    }

    .approval-evaluation-actions .approval-evaluation-skip {
        border-color: #cbd5e1;
        background: #ffffff;
        color: #334155;
    }

    .approval-evaluation-actions svg {
        position: relative;
        z-index: 1;
        width: 16px;
        height: 16px;
        flex: 0 0 auto;
    }

    .approval-evaluation-actions button span {
        position: relative;
        z-index: 1;
    }

    @keyframes approvalEvaluationSweep {
        from { transform: translateX(-260%) rotate(18deg); }
        to { transform: translateX(720%) rotate(18deg); }
    }

    @media (max-width: 420px) {
        .approval-evaluation-actions {
            grid-template-columns: 1fr;
        }
    }

    .clinic-success-confetti {
        display: none;
    }

    .clinic-error-card {
        padding-top: 34px;
    }

    .clinic-error-icon {
        width: 76px;
        height: 76px;
        display: grid;
        place-items: center;
        margin: 4px auto 20px;
        border-radius: 999px;
        background: #fff1f2;
        color: #9f1239;
        box-shadow: 0 12px 24px rgba(159, 18, 57, .14);
    }

    .clinic-error-icon svg {
        width: 36px;
        height: 36px;
        stroke-width: 2.7;
    }

    .clinic-error-card strong {
        color: #70131b;
    }

    .clinic-error-card p {
        max-width: 340px;
    }

    .clinic-error-continue {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        width: 100%;
        min-height: 50px;
        border: 1px solid transparent;
        border-radius: 9px;
        background: linear-gradient(135deg, #70131B, #9a1b2c);
        color: #ffffff;
        font-size: 15px;
        font-weight: 900;
        cursor: pointer;
        box-shadow: 0 16px 34px rgba(112, 19, 27, .20);
        transition: transform .18s ease, box-shadow .18s ease, filter .18s ease, background .18s ease, border-color .18s ease, color .18s ease;
    }

    .clinic-error-continue::after {
        content: "";
        position: absolute;
        z-index: 0;
        top: -40%;
        left: -130%;
        width: 48%;
        height: 180%;
        background: linear-gradient(105deg, rgba(255, 255, 255, 0) 0%, rgba(255, 248, 196, .72) 48%, rgba(255, 255, 255, 0) 100%);
        transform: skewX(-18deg);
        opacity: 0;
        pointer-events: none;
    }

    .clinic-error-continue > span {
        position: relative;
        z-index: 1;
    }

    .clinic-error-continue:hover,
    .clinic-error-continue:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        transform: translateY(-1px);
        filter: none;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .16), 0 14px 26px rgba(112, 19, 27, .16);
        outline: none;
    }

    .clinic-error-continue:hover::after,
    .clinic-error-continue:focus-visible::after {
        animation: clinicErrorSweep .85s ease both;
        opacity: 1;
    }

    @keyframes clinicErrorSweep {
        from { left: -130%; }
        to { left: 150%; }
    }

    #applicantFinalReviewConfirmOverlay,
    #medicalClearancePrintPrompt {
        padding: 18px;
        background: rgba(15, 23, 42, .66);
    }

    .clinic-confirm-card {
        width: min(430px, 100%);
        max-height: calc(100dvh - 36px);
        padding: 26px;
        border-color: rgba(112, 19, 27, .20);
        box-shadow: 0 24px 70px rgba(15, 23, 42, .32);
        overflow-y: auto;
    }

    .clinic-confirm-card > strong {
        margin: 0;
        color: #111827;
        font-size: 19px;
        font-weight: 800;
        line-height: 1.4;
    }

    .clinic-confirm-card > p {
        margin: 8px 0 22px;
        max-width: none;
        color: #475569;
        font-size: 14px;
        font-weight: 400;
        line-height: 1.5;
    }

    .clinic-confirm-icon {
        width: 64px;
        height: 64px;
        display: grid;
        place-items: center;
        margin: 0 auto 16px;
        border-radius: 999px;
        background: #fff7d6;
        color: #70131b;
    }

    .clinic-confirm-icon svg {
        width: 30px;
        height: 30px;
    }

    .clinic-confirm-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .clinic-confirm-cancel,
    .clinic-confirm-approve {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        min-height: 46px;
        border-radius: 9px;
        font-size: 14px;
        font-weight: 800;
        cursor: pointer;
        transition: transform .18s ease, box-shadow .18s ease, filter .18s ease, background .18s ease, color .18s ease;
    }

    .clinic-confirm-cancel::after,
    .clinic-confirm-approve::after {
        content: "";
        position: absolute;
        z-index: 0;
        top: -40%;
        left: -130%;
        width: 48%;
        height: 180%;
        background: linear-gradient(105deg, rgba(255, 255, 255, 0) 0%, rgba(255, 248, 196, .72) 48%, rgba(255, 255, 255, 0) 100%);
        transform: skewX(-18deg);
        opacity: 0;
        pointer-events: none;
    }

    .clinic-confirm-cancel > span,
    .clinic-confirm-approve > span {
        position: relative;
        z-index: 1;
    }

    .clinic-confirm-cancel {
        border: 1px solid rgba(112, 19, 27, .24);
        background: #ffffff;
        color: #70131b;
    }

    .clinic-confirm-approve {
        border: 1px solid #70131b;
        background: #70131b;
        color: #ffffff;
        box-shadow: none;
    }

    .clinic-confirm-cancel:hover,
    .clinic-confirm-cancel:focus-visible,
    .clinic-confirm-approve:hover,
    .clinic-confirm-approve:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        transform: translateY(-1px);
        outline: none;
        filter: none;
        box-shadow: none;
    }

    .clinic-confirm-cancel:hover::after,
    .clinic-confirm-cancel:focus-visible::after,
    .clinic-confirm-approve:hover::after,
    .clinic-confirm-approve:focus-visible::after {
        animation: clinicConfirmSweep .85s ease both;
        opacity: 1;
    }

    @keyframes clinicConfirmSweep {
        from { left: -130%; }
        to { left: 150%; }
    }

    .clinic-confirm-approve:disabled,
    .clinic-confirm-cancel:disabled {
        cursor: wait;
        opacity: .82;
        transform: none;
        filter: none;
    }

    html[data-theme="dark"] .clinic-success-overlay {
        background: rgba(2, 6, 23, .74);
    }

    html[data-theme="dark"] .clinic-success-card {
        border-color: rgba(250, 204, 21, .16);
        background: #111827;
        box-shadow: 0 24px 54px rgba(0, 0, 0, .48);
    }

    html[data-theme="dark"] .clinic-success-card strong {
        color: #fde68a;
    }

    html[data-theme="dark"] .clinic-success-card p {
        color: #cbd5e1;
    }

    html[data-theme="dark"] .clinic-success-card hr {
        border-top-color: rgba(250, 204, 21, .16);
    }

    html[data-theme="dark"] .clinic-success-close {
        background: #30151d;
        color: #fde68a;
    }

    html[data-theme="dark"] .clinic-success-check {
        background: radial-gradient(circle at 35% 24%, #facc15 0%, #d97706 62%, #92400e 100%);
        color: #451a03;
        box-shadow: 0 12px 26px rgba(250, 204, 21, .18);
    }

    html[data-theme="dark"] .clinic-error-icon {
        background: #30151d;
        color: #facc15;
        box-shadow: 0 12px 24px rgba(250, 204, 21, .12);
    }

    html[data-theme="dark"] .clinic-confirm-card {
        border-color: rgba(250, 204, 21, .24);
    }

    html[data-theme="dark"] .clinic-confirm-card > strong {
        color: #f8fafc;
    }

    html[data-theme="dark"] .clinic-confirm-cancel {
        border-color: #475569;
        background: #1e293b;
        color: #e2e8f0;
    }

    html[data-theme="dark"] .clinic-confirm-approve {
        border-color: #9f1239;
        background: #9f1239;
    }

    html[data-theme="dark"] .clinic-confirm-cancel:hover,
    html[data-theme="dark"] .clinic-confirm-cancel:focus-visible,
    html[data-theme="dark"] .clinic-confirm-approve:hover,
    html[data-theme="dark"] .clinic-confirm-approve:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
    }

    @keyframes clinicSuccessPop {
        from { opacity: 0; transform: scale(.72) translateY(18px); }
        to { opacity: 1; transform: scale(1) translateY(0); }
    }

    @keyframes clinicSuccessPulse {
        0% { opacity: .86; transform: scale(.78); }
        72% { opacity: .22; }
        100% { opacity: 0; transform: scale(1.18); }
    }

    @keyframes clinicCheckPop {
        from { opacity: 0; transform: scale(.72); }
        to { opacity: 1; transform: scale(1); }
    }

    @keyframes clinicCheckIconIn {
        from { opacity: 0; transform: scale(.5) rotate(-8deg); }
        to { opacity: 1; transform: scale(1) rotate(0); }
    }

    @keyframes clinicConfettiDrift {
        from { transform: translateY(0); opacity: .55; }
        to { transform: translateY(-8px); opacity: .95; }
    }

    html[data-theme="dark"] .applicant-condition-toggle-text {
        color: #38bdf8;
    }

    html[data-theme="dark"] .applicant-findings-label {
        color: #e2e8f0;
    }

    html[data-theme="dark"] .applicant-findings-option span {
        background: #1e293b;
        border-color: rgba(56, 189, 248, 0.3);
        color: #f1f5f9;
    }

    html[data-theme="dark"] .applicant-findings-option input:checked + span {
        background: #facc15;
        border-color: #facc15;
        color: #70131b;
    }

    html[data-theme="dark"] .applicant-condition-field label {
        color: #e2e8f0;
    }

    html[data-theme="dark"] .applicant-condition-input,
    html[data-theme="dark"] .applicant-condition-textarea {
        background: #1e293b;
        border-color: rgba(3, 105, 161, 0.4);
        color: #f1f5f9;
    }

    html[data-theme="dark"] .applicant-condition-input:focus,
    html[data-theme="dark"] .applicant-condition-textarea:focus {
        border-color: #0284c7;
        box-shadow: 0 0 0 3px rgba(3, 105, 161, 0.2);
    }

    /* === MOBILE RESPONSIVE FIXES FOR WALK-IN MODAL === */
    @media (max-width: 768px) {
        /* Modal container adjustments */
        .applicant-modal-backdrop {
            padding: 16px 12px;
        }

        .applicant-modal-shell {
            border-radius: 16px;
            max-height: calc(100vh - 32px);
        }

        /* Header layout for mobile */
        .applicant-modal-head {
            position: relative;
            padding: 14px 16px 12px;
            gap: 10px;
        }

        .applicant-modal-head-main {
            width: 100%;
            gap: 12px;
        }

        .applicant-final-review-total-badge {
            position: absolute;
            top: 15px;
            right: 64px;
            min-height: 34px;
            padding: 7px 10px;
            font-size: 10px;
            letter-spacing: 0.04em;
        }

        .applicant-final-review-total-badge strong {
            font-size: 13px;
        }

        .applicant-modal-close {
            position: absolute !important;
            top: 14px !important;
            right: 16px !important;
            width: 36px !important;
            height: 36px !important;
            min-width: 36px !important;
            min-height: 36px !important;
            flex: none !important;
        }

        .applicant-modal-head-badge {
            width: 40px;
            height: 40px;
            font-size: 11px;
        }

        .applicant-modal-head-copy {
            flex: 1;
            min-width: 0;
        }

        .applicant-modal-head h3 {
            font-size: 0.95rem;
        }

        .applicant-modal-head p {
            font-size: 11px;
            max-width: 100%;
        }

        .applicant-modal-close {
            width: 36px;
            height: 36px;
            min-width: 36px;
            min-height: 36px;
            flex: 0 0 36px;
        }

        /* Modal body padding adjustment */
        .applicant-modal-body {
            padding: 14px;
            max-height: calc(100vh - 110px);
        }

        /* Modal grid layout for mobile */
        .applicant-modal-grid {
            grid-template-columns: 1fr;
            gap: 12px;
        }

        /* Applicant lookup grid - single column */
        .applicant-lookup-grid {
            grid-template-columns: 1fr;
            gap: 12px;
        }

        .applicant-lookup-card {
            padding: 12px;
            gap: 10px;
        }

        .applicant-lookup-icon {
            width: 36px;
            height: 36px;
            min-width: 36px;
            font-size: 11px;
        }

        .applicant-lookup-label {
            font-size: 10px;
        }

        .applicant-lookup-value {
            font-size: 13px;
        }

        /* Medical condition section - single column */
        .applicant-medical-condition-section {
            grid-template-columns: 1fr;
            gap: 12px;
        }

        .applicant-screening-panel {
            padding: 14px 16px;
        }

        .applicant-screening-panel-title {
            font-size: 14px;
            margin-bottom: 11px;
        }

        .applicant-screening-panel-copy {
            font-size: 11px;
            margin-bottom: 13px;
        }

        /* Vitals grid responsive */
        .applicant-vitals-grid {
            grid-template-columns: 1fr;
            gap: 10px;
        }

        /* Findings options on mobile */
        .applicant-findings-options {
            grid-template-columns: 1fr;
        }

        .applicant-findings-option span {
            min-height: 38px;
            padding: 8px 10px;
            font-size: 12px;
        }

        /* Form field adjustments */
        .applicant-condition-field {
            gap: 5px;
        }

        .applicant-condition-field label {
            font-size: 12px;
        }

        .applicant-condition-input,
        .applicant-condition-textarea {
            padding: 9px 11px;
            font-size: 13px;
        }

        .applicant-condition-toggle-text {
            font-size: 13px;
        }

        /* File actions - single column */
        .applicant-file-actions {
            grid-template-columns: 1fr;
            gap: 10px;
        }

        /* Reference actions - stacked */
        .applicant-ref-actions {
            grid-template-columns: 1fr;
            gap: 9px;
        }

        .applicant-ref-action-btn {
            width: 100%;
            padding: 11px 14px;
            font-size: 13px;
            min-height: 42px;
        }

        /* Upload button full width */
        .applicant-upload-btn,
        .applicant-ref-toggle-btn,
        .applicant-documents-trigger {
            width: 100%;
        }

        .applicant-upload-btn {
            min-height: 44px;
            padding: 11px 14px;
            font-size: 13px;
        }

        .applicant-documents-trigger {
            min-height: 44px;
            font-size: 13px;
            padding: 11px 14px;
        }

        .applicant-upload-note {
            font-size: 11px;
        }

        /* Reference lookup section */
        .applicant-ref-mode {
            gap: 12px;
        }

        .applicant-ref-copy h4 {
            font-size: 14px;
        }

        .applicant-ref-copy p {
            font-size: 12px;
        }

        .applicant-ref-instruction {
            padding: 10px;
            font-size: 12px;
        }

        .applicant-ref-field label {
            font-size: 12px;
        }

        .applicant-ref-input {
            padding: 9px 11px;
            font-size: 13px;
        }

        /* OCR result panel adjustments */
        .applicant-ref-result {
            padding: 12px;
            font-size: 13px;
        }

        .applicant-ref-result strong {
            font-size: 14px;
        }

        /* Status message sizing */
        .ocr-status {
            padding: 10px 12px;
            font-size: 12px;
            border-radius: 8px;
        }

        /* Documents workspace for mobile */
        .applicant-documents-workspace {
            grid-template-columns: 1fr;
            height: auto;
            min-height: auto;
            gap: 12px;
        }

        .applicant-documents-sidebar {
            max-height: 300px;
            overflow-y: auto;
        }

        .applicant-documents-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .applicant-document-card {
            padding: 10px;
        }

        /* Upload preview adjustments */
        .applicant-upload-preview-container {
            max-height: 300px;
        }

        /* Preview buttons sizing */
        .applicant-preview-btn {
            padding: 7px 11px;
            font-size: 11px;
            gap: 5px;
        }

        .applicant-preview-btn svg {
            width: 14px;
            height: 14px;
        }
    }

    @media (max-width: 600px) {
        /* Extra tight mobile devices */
        .applicant-modal-backdrop {
            padding: 12px 10px;
        }

        .applicant-modal-shell {
            border-radius: 14px;
            max-height: calc(100vh - 24px);
        }

        .applicant-modal-head {
            position: relative;
            padding: 12px 14px 10px;
            padding-right: 50px;
        }

        .applicant-modal-head-badge {
            width: 38px;
            height: 38px;
        }

        .applicant-modal-close {
            position: absolute !important;
            top: 12px !important;
            right: 14px !important;
            width: 32px !important;
            height: 32px !important;
            min-width: 32px !important;
            min-height: 32px !important;
            flex: none !important;
        }

        .applicant-modal-body {
            padding: 12px;
            max-height: calc(100vh - 100px);
        }

        .applicant-lookup-card {
            padding: 10px;
        }

        .applicant-screening-panel {
            padding: 12px 14px;
        }

        .applicant-condition-input,
        .applicant-condition-textarea {
            padding: 8px 10px;
            font-size: 12px;
        }

        .applicant-ref-action-btn {
            padding: 10px 12px;
            font-size: 12px;
            min-height: 40px;
        }

        .applicant-upload-btn,
        .applicant-documents-trigger {
            min-height: 40px;
            padding: 10px 12px;
            font-size: 12px;
        }

        .applicant-documents-sidebar {
            max-height: 250px;
        }

        .applicant-documents-grid {
            grid-template-columns: 1fr;
            gap: 8px;
        }
    }

    /* Dark mode mobile adjustments */
    @media (max-width: 768px) {
        html[data-theme="dark"] .applicant-modal-shell {
            background: linear-gradient(180deg, rgba(17,24,39,0.98), rgba(20,23,30,0.98));
        }

        html[data-theme="dark"] .applicant-lookup-card {
            background: linear-gradient(135deg, rgba(30,41,59,0.8) 0%, rgba(15,23,42,0.8) 100%);
            border-color: rgba(148, 163, 184, 0.2);
        }

        html[data-theme="dark"] .applicant-lookup-card:hover {
            border-color: rgba(250, 204, 21, 0.3);
            background: linear-gradient(135deg, rgba(40,60,80,0.9) 0%, rgba(25,35,55,0.9) 100%);
        }

        html[data-theme="dark"] .applicant-condition-input,
        html[data-theme="dark"] .applicant-condition-textarea {
            background: rgba(30, 41, 59, 0.85);
            border-color: rgba(148, 163, 184, 0.2);
            color: #e2e8f0;
        }

        html[data-theme="dark"] .applicant-ref-input {
            background: rgba(30, 41, 59, 0.85);
            border-color: rgba(148, 163, 184, 0.2);
            color: #e2e8f0;
        }
    }
    .intake-option-card .intake-option-icon-wrap,
    .intake-option-card:hover .intake-option-icon-wrap,
    .intake-option-card:focus-within .intake-option-icon-wrap {
        color: #facc15 !important;
    }
    .intake-option-card .intake-option-icon-wrap svg,
    .intake-option-card:hover .intake-option-icon-wrap svg,
    .intake-option-card:focus-within .intake-option-icon-wrap svg {
        color: #facc15 !important;
        stroke: currentColor !important;
    }

    /* Employee lookup modal dark-theme surfaces */
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-modal-body,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-panel {
        background: #0f172a;
        color: #f8fafc;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-file-actions {
        background: rgba(30, 41, 59, .94);
        border-color: rgba(226, 232, 240, .24);
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-result,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-lookup-card {
        background: #111827;
        border-color: rgba(148, 163, 184, .25);
        color: #f8fafc;
        box-shadow: 0 12px 28px rgba(0, 0, 0, .22);
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-found-copy,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-found-copy strong,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-lookup-value,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-lookup-label {
        color: #f8fafc;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-lookup-label {
        color: #cbd5e1;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-lookup-card:hover {
        background: #1e293b;
        border-color: rgba(250, 204, 21, .36);
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-screening-panel {
        background: linear-gradient(135deg, #102a43, #0f2438);
        border-color: #0284c7;
        color: #f8fafc;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-screening-panel-title {
        color: #f8fafc;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-assessment-panel {
        background: linear-gradient(180deg, #111827, #0f172a);
        border-color: rgba(250, 204, 21, .28);
        scrollbar-color: rgba(250, 204, 21, .42) rgba(30, 41, 59, .8);
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-assessment-panel .applicant-screening-panel-title {
        background: rgba(17, 24, 39, .88);
        border-bottom-color: rgba(250, 204, 21, .22);
        color: #facc15;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template {
        color: #e2e8f0;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template h5 {
        background: rgba(250, 204, 21, .12);
        border-color: rgba(250, 204, 21, .34);
        color: #facc15;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-section,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col {
        background: rgba(30, 41, 59, .86);
        border-color: rgba(148, 163, 184, .25);
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .04);
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-assessment-panel {
        box-shadow: 0 12px 28px rgba(0, 0, 0, .28);
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-section,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .bmi-gauge-card {
        box-shadow: 0 6px 16px rgba(0, 0, 0, .24), inset 0 1px 0 rgba(255, 255, 255, .04);
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-section > strong {
        color: #facc15;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options label,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-line {
        color: #e2e8f0;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options label {
        background: #0f172a;
        border-color: rgba(148, 163, 184, .34);
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options label:has(input:checked) {
        background: rgba(250, 204, 21, .14);
        border-color: rgba(250, 204, 21, .55);
        color: #fde68a;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-fit-select-shell .premium-select-button,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-fit-select-shell .premium-select-menu,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-fit-select-shell .premium-select-option {
        border-color: rgba(148, 163, 184, .34);
        background: #0f172a;
        color: #e2e8f0;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-fit-select-shell .premium-select-button::after {
        border-color: #facc15;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-fit-select-shell .premium-select-option:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-fit-select-shell .premium-select-option:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-fit-select-shell .premium-select-option.is-selected {
        border-color: #70131b;
        background: #70131b;
        color: #facc15;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-fit-select-shell .premium-select-option.is-selected:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-fit-select-shell .premium-select-option.is-selected:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template input[type="text"],
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template input[type="date"] {
        background: #0f172a;
        border-color: rgba(148, 163, 184, .38);
        color: #f8fafc;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-physical-exam-template input::placeholder {
        color: #94a3b8;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-two-col input[readonly],
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-options select,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-line select {
        background: #1e293b;
        color: #f8fafc;
        border-color: rgba(148, 163, 184, .38);
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .employee-physical-assessment-panel {
        background: linear-gradient(180deg, #3a0712, #170713) !important;
        border-color: rgba(250, 204, 21, .32) !important;
        box-shadow: 0 12px 28px rgba(0, 0, 0, .32) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .employee-physical-assessment-panel .applicant-screening-panel-title {
        background: rgba(112, 19, 27, .92) !important;
        border-bottom-color: rgba(250, 204, 21, .24) !important;
        color: #facc15 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .applicant-ref-result,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .applicant-lookup-details {
        background: #111827 !important;
        border-color: rgba(250, 204, 21, .18) !important;
        color: #f8fafc !important;
        box-shadow: none !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .applicant-ref-result::before,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .applicant-found-copy,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .applicant-found-copy strong {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .applicant-vitals-grid {
        color: #f8fafc;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .applicant-vitals-grid .applicant-condition-field {
        background: transparent !important;
        border-color: transparent !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .applicant-condition-field label,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .applicant-findings-option span {
        color: #f8fafc;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .applicant-condition-input,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .applicant-condition-textarea {
        background: #111827 !important;
        border-color: rgba(250, 204, 21, .24) !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .employee-physical-assessment-panel .vital-status {
        background: transparent !important;
        border: 0 !important;
        color: #cbd5e1 !important;
        box-shadow: none !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .employee-physical-assessment-panel .vital-status.is-normal {
        color: #86efac !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .employee-physical-assessment-panel .vital-status.is-warning {
        color: #fde68a !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup.is-student-lookup .employee-physical-assessment-panel .vital-status.is-danger {
        color: #fca5a5 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-bmi-assessment-section {
        background: linear-gradient(180deg, #111827, #0f172a) !important;
        border-color: rgba(250, 204, 21, .28) !important;
        box-shadow: 0 12px 28px rgba(0, 0, 0, .28) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-bmi-assessment-section .applicant-screening-panel-title {
        color: #facc15 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result .applicant-bmi-assessment-section .bmi-gauge-card {
        background: rgba(15, 23, 42, 0.86) !important;
        border-color: rgba(148, 163, 184, .28) !important;
        box-shadow: none !important;
    }

    /* Do not reserve space for an empty lookup status under the employee ID field. */
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus:empty {
        display: none !important;
        min-height: 0;
        margin: 0;
        padding: 0;
        border: 0;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus[hidden] {
        display: none !important;
        min-height: 0 !important;
        height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        box-shadow: none !important;
        background: transparent !important;
        overflow: hidden !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-modal-body,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-panel {
        background: #0f172a !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-help,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-label,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-copy,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup label,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup p {
        color: #cbd5e1 !important;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup h3,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup h4,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup strong {
        color: #f8fafc !important;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-input,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup input[type="text"],
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup input[type="search"] {
        background: #111827 !important;
        border-color: rgba(250, 204, 21, .22) !important;
        color: #f8fafc !important;
        -webkit-text-fill-color: #f8fafc !important;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .04) !important;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-input::placeholder,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup input::placeholder {
        color: #94a3b8 !important;
        -webkit-text-fill-color: #94a3b8 !important;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-notice,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-result,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-lookup-card,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus:not(:empty) {
        background: #111827 !important;
        border-color: rgba(250, 204, 21, .18) !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-lookup-details,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-file-actions {
        background: #111827 !important;
        border-color: rgba(148, 163, 184, .22) !important;
        color: #f8fafc !important;
        box-shadow: none !important;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.is-error,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .manual-lookup-status.is-error {
        background: rgba(127, 29, 29, .34) !important;
        border-color: rgba(248, 113, 113, .34) !important;
        color: #fecaca !important;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.is-loading,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .manual-lookup-status.is-loading {
        background: rgba(250, 204, 21, .12) !important;
        border-color: rgba(250, 204, 21, .34) !important;
        color: #fde68a !important;
    }
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-cancel-btn {
        background: #e2e8f0 !important;
        color: #0f172a !important;
    }

    #applicantRefModal .applicant-ref-actions.has-draft-action {
        display: grid !important;
        grid-template-columns: minmax(0, 1fr) repeat(3, minmax(118px, 170px)) !important;
        align-items: center;
        justify-content: end;
        gap: 10px !important;
    }

    #applicantRefModal .applicant-ref-actions.has-draft-action .applicant-ref-cancel-btn {
        grid-column: 2;
    }

    #applicantRefModal .applicant-ref-actions.has-draft-action .applicant-ref-draft-btn {
        grid-column: 3;
    }

    #applicantRefModal .applicant-ref-actions.has-draft-action .applicant-ref-find-btn {
        grid-column: 4;
    }

    #applicantRefModal .applicant-ref-actions.has-draft-action .applicant-ref-action-btn {
        width: 100%;
        min-width: 0;
        min-height: 48px;
        padding: 0 12px;
        border-radius: 10px;
        font-size: 13px;
    }

    /* Applicant workflow and employee/student lookup dark-mode polish */
    html[data-theme="dark"] #applicantRefModal .applicant-ref-copy .applicant-ref-kicker,
    html[data-theme="dark"] #applicantRefModal .applicant-ref-copy h4 {
        color: #ffffff !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-workflow-card {
        background: transparent !important;
        background-image: none !important;
        border: 1px solid rgba(250, 204, 21, 0.76) !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.34), 0 4px 12px rgba(0, 0, 0, 0.22) !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-workflow-card:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-workflow-card:focus-visible {
        background: #facc15 !important;
        background-image: none !important;
        border-color: #facc15 !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, 0.12), 0 20px 30px rgba(139, 0, 0, 0.22) !important;
        color: #70131B !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-workflow-copy small {
        color: rgba(255, 255, 255, 0.76) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-workflow-card:hover .applicant-workflow-copy small,
    html[data-theme="dark"] #applicantRefModal .applicant-workflow-card:focus-visible .applicant-workflow-copy small {
        color: #70131B !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-instruction {
        background: #050505 !important;
        border: 1px solid rgba(250, 204, 21, 0.18) !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.34), 0 4px 12px rgba(0, 0, 0, 0.22) !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-help-copy,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-help-copy strong {
        color: #ffffff !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus:not(.info):not(.success):not(.error):not(.encoded) {
        display: none !important;
        min-height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        box-shadow: none !important;
        background: transparent !important;
    }

    #applicantRefModal #applicantRefStatus.ocr-status:not(.is-visible) {
        display: none !important;
        min-height: 0 !important;
        height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        box-shadow: none !important;
        background: transparent !important;
        overflow: hidden !important;
    }

    #applicantRefModal #applicantRefStatus.ocr-status.is-visible {
        display: block !important;
        height: auto !important;
        overflow: visible !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus:empty,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.info:empty,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.success:empty,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.error:empty,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.approved:empty,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.encoded:empty {
        display: none !important;
        min-height: 0 !important;
        height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        box-shadow: none !important;
        background: transparent !important;
        overflow: hidden !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-input {
        background: #111827 !important;
        background-image: none !important;
        border: 1px solid rgba(250, 204, 21, 0.18) !important;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04) !important;
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-input {
        box-shadow: none !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-input:focus {
        border-color: rgba(250, 204, 21, 0.46) !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, 0.10) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-cancel-btn,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-find-btn {
        border: 1px solid rgba(250, 204, 21, 0.18) !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.34), 0 4px 12px rgba(0, 0, 0, 0.22) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-cancel-btn {
        background: #111827 !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-find-btn {
        background: #70131B !important;
        color: #facc15 !important;
        border-color: #facc15 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-cancel-btn:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-cancel-btn:focus,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-find-btn:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-find-btn:focus {
        background: #facc15 !important;
        border-color: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, 0.12), 0 20px 30px rgba(139, 0, 0, 0.22) !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn {
        background: #70131B !important;
        background-image: none !important;
        border: 1px solid rgba(112, 19, 27, 0.42) !important;
        box-shadow: 0 18px 34px rgba(112, 19, 27, 0.20), 0 4px 12px rgba(112, 19, 27, 0.12) !important;
        color: #facc15 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn {
        background: #111827 !important;
        background-image: none !important;
        border-color: rgba(250, 204, 21, 0.18) !important;
        color: #ffffff !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.34), 0 4px 12px rgba(0, 0, 0, 0.22) !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn svg,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn span {
        color: #facc15 !important;
        stroke: currentColor !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn svg,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn span {
        color: #ffffff !important;
        stroke: currentColor !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn:hover,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn:focus {
        background: #facc15 !important;
        background-image: none !important;
        border-color: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, 0.12), 0 20px 30px rgba(139, 0, 0, 0.22) !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn:hover svg,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn:focus svg,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn:hover span,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-ref-toggle-btn:focus span {
        color: #70131B !important;
    }

    /* Final Walk-in intake surface pass: match Reports/Developer Tools */
    .patient-intake-entry-shell > .walkin-strip-card {
        padding: 16px 16px 18px !important;
        border-radius: 12px !important;
        border: 1px solid rgba(250, 204, 21, 0.20) !important;
        box-shadow: 0 18px 34px rgba(112, 19, 27, 0.08) !important;
    }

    .patient-intake-entry-shell > .walkin-strip-card::before {
        left: 12px !important;
        right: 12px !important;
        background: #70131B !important;
    }

    .patient-intake-entry-shell .intake-heading-kicker {
        font-size: 13px !important;
        margin-bottom: 8px !important;
    }

    .patient-intake-entry-shell .intake-heading-title {
        font-size: 20px !important;
        line-height: 1.2 !important;
    }

    .patient-intake-entry-shell .intake-option-card,
    .patient-intake-entry-shell .intake-option-registration,
    .patient-intake-entry-shell .intake-option-scan,
    .patient-intake-entry-shell .intake-option-assisted,
    .patient-intake-entry-shell .intake-option-applicant {
        background: #70131B !important;
        background-image: none !important;
        border: 1px solid rgba(250, 204, 21, 0.18) !important;
        box-shadow: 0 10px 24px rgba(112, 19, 27, 0.18) !important;
        color: #ffffff !important;
    }

    .patient-intake-entry-shell .intake-option-icon-wrap {
        width: 48px !important;
        height: 48px !important;
        border-radius: 13px !important;
        margin-bottom: 18px !important;
    }

    .patient-intake-entry-shell .intake-option-icon-wrap svg {
        width: 21px !important;
        height: 21px !important;
    }

    .patient-intake-entry-shell .intake-option-title {
        font-size: 18px !important;
        line-height: 1.25 !important;
        margin-bottom: 10px !important;
    }

    .patient-intake-entry-shell .intake-option-copy {
        font-size: 15px !important;
        line-height: 1.42 !important;
    }

    html[data-theme="dark"] .patient-intake-entry-shell > .walkin-strip-card {
        background: linear-gradient(180deg, #46131B 0%, #2E0D13 100%) !important;
        background-image: none !important;
        border-color: rgba(250, 204, 21, 0.20) !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.18) !important;
    }

    html[data-theme="dark"] .patient-intake-entry-shell > .walkin-strip-card::before {
        background: #facc15 !important;
    }

    html[data-theme="dark"] .patient-intake-entry-shell .intake-option-card,
    html[data-theme="dark"] .patient-intake-entry-shell .intake-option-registration,
    html[data-theme="dark"] .patient-intake-entry-shell .intake-option-scan,
    html[data-theme="dark"] .patient-intake-entry-shell .intake-option-assisted,
    html[data-theme="dark"] .patient-intake-entry-shell .intake-option-applicant {
        background: #2E0D13 !important;
        background-image: none !important;
        border: 1px solid rgba(250, 204, 21, 0.18) !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.34), 0 4px 12px rgba(0, 0, 0, 0.22) !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] .patient-intake-entry-shell .intake-option-card::before,
    html[data-theme="dark"] .patient-intake-entry-shell .intake-option-card::after {
        background: transparent !important;
    }

    .patient-intake-entry-shell .intake-option-card:hover,
    .patient-intake-entry-shell .intake-option-card:focus-within,
    html[data-theme="dark"] .patient-intake-entry-shell .intake-option-card:hover,
    html[data-theme="dark"] .patient-intake-entry-shell .intake-option-card:focus-within {
        background: #facc15 !important;
        background-image: none !important;
        border-color: #facc15 !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, 0.12), 0 20px 30px rgba(139, 0, 0, 0.22) !important;
        color: #70131B !important;
    }

    /* OCR modal control surfaces */
    html[data-theme="dark"] #applicantScanModal .btn-ocr,
    html[data-theme="dark"] #applicantScanModal .manual-find-btn {
        border: 1px solid rgba(250, 204, 21, 0.18) !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.34), 0 4px 12px rgba(0, 0, 0, 0.22) !important;
    }

    html[data-theme="dark"] #applicantScanModal .btn-ocr-primary {
        background: #111827 !important;
        background-image: none !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] #applicantScanModal .btn-ocr-secondary,
    html[data-theme="dark"] #applicantScanModal .manual-find-btn {
        background: #70131B !important;
        background-image: none !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] #applicantScanModal .btn-ocr:hover:not(:disabled),
    html[data-theme="dark"] #applicantScanModal .btn-ocr:focus:not(:disabled),
    html[data-theme="dark"] #applicantScanModal .manual-find-btn:hover:not(:disabled),
    html[data-theme="dark"] #applicantScanModal .manual-find-btn:focus:not(:disabled) {
        background: #facc15 !important;
        background-image: none !important;
        border-color: #facc15 !important;
        color: #70131B !important;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, 0.12), 0 20px 30px rgba(139, 0, 0, 0.22) !important;
    }

    /* Final light-mode surface pass */
    html:not([data-theme="dark"]) .patient-intake-entry-shell > .walkin-strip-card,
    html:not([data-theme="dark"]) .patient-intake-entry-shell .intake-option-card,
    html:not([data-theme="dark"]) .patient-intake-entry-shell .intake-option-scan,
    html:not([data-theme="dark"]) .patient-intake-entry-shell .intake-option-assisted,
    html:not([data-theme="dark"]) .patient-intake-entry-shell .intake-option-applicant {
        border: 1px solid rgba(250, 204, 21, 0.22) !important;
        box-shadow: 0 14px 28px rgba(112, 19, 27, 0.12), 0 4px 12px rgba(15, 23, 42, 0.06) !important;
    }

    /* Standard modal chrome: OCR/walk-in and applicant/employee workflows */
    #applicantScanModal .applicant-modal-shell,
    #applicantRefModal .applicant-modal-shell,
    html[data-theme="dark"] #applicantScanModal .applicant-modal-shell,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell {
        border: 1px solid rgba(250, 204, 21, .34) !important;
    }

    #applicantScanModal .applicant-modal-head,
    #applicantRefModal .applicant-modal-head {
        background: linear-gradient(135deg, #70131B, #8f2230) !important;
    }

    #applicantScanModal .applicant-modal-close,
    #applicantRefModal .applicant-modal-close {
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

    #applicantScanModal .applicant-modal-close::after,
    #applicantRefModal .applicant-modal-close::after {
        z-index: 0 !important;
        pointer-events: none;
    }

    #applicantScanModal .applicant-modal-close svg,
    #applicantRefModal .applicant-modal-close svg {
        position: relative;
        z-index: 1;
    }

    #applicantScanModal .applicant-modal-close:hover,
    #applicantScanModal .applicant-modal-close:focus-visible,
    #applicantRefModal .applicant-modal-close:hover,
    #applicantRefModal .applicant-modal-close:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-1px) !important;
        outline: none;
        box-shadow: 0 0 0 3px rgba(250, 204, 21, .18), 0 14px 24px rgba(112, 19, 27, .16) !important;
    }

    /* Final Review: complete dark-mode surface pass. */
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-modal-body,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-ref-panel {
        background: #0f172a !important;
        color: #f8fafc;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-search,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-ref-input {
        border-color: rgba(250, 204, 21, .24) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
        box-shadow: 0 12px 26px rgba(0, 0, 0, .22) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-search::placeholder,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-ref-input::placeholder {
        color: #94a3b8 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-ref-field label,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-card small,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-pagination-summary,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-pagination-controls {
        color: #94a3b8 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-card,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-pagination,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-empty {
        border-color: rgba(148, 163, 184, .22) !important;
        background: #182235 !important;
        box-shadow: 0 12px 26px rgba(0, 0, 0, .18) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-card:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-card:focus-within {
        border-color: rgba(250, 204, 21, .42) !important;
        background: #202c42 !important;
        box-shadow: 0 16px 30px rgba(0, 0, 0, .28) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-card strong,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-card span {
        color: #f8fafc;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .applicant-final-review-search {
        border-color: rgba(250, 204, 21, .24) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
        box-shadow: 0 12px 26px rgba(0, 0, 0, .22) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .applicant-final-review-search::placeholder,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .applicant-final-review-card small {
        color: #94a3b8 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-card {
        border-color: rgba(148, 163, 184, .22) !important;
        background: #182235 !important;
        box-shadow: 0 12px 26px rgba(0, 0, 0, .18) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-card:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-card:focus-within {
        border-color: rgba(250, 204, 21, .42) !important;
        background: #202c42 !important;
        box-shadow: 0 16px 30px rgba(0, 0, 0, .28) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-card strong,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-card span {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-card .employee-draft-resume-btn:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-card .employee-draft-resume-btn:focus-visible,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-card .employee-draft-resume-btn:hover span,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-card .employee-draft-resume-btn:focus-visible span,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-card .employee-draft-resume-btn:hover svg,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-card .employee-draft-resume-btn:focus-visible svg {
        color: #70131b !important;
        stroke: currentColor !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .applicant-final-review-reference-badge {
        border-color: rgba(250, 204, 21, .28) !important;
        background: #111827 !important;
        color: #fde68a !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .employee-draft-back-row .applicant-final-review-back {
        border-color: rgba(148, 163, 184, .28) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
        box-shadow: 0 10px 22px rgba(0, 0, 0, .2) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-reference-badge {
        border-color: rgba(250, 204, 21, .28) !important;
        background: #111827 !important;
        color: #fde68a !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-page-btn,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-per-page,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .premium-select-button,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .premium-select-menu,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .premium-select-option {
        border-color: rgba(148, 163, 184, .24) !important;
        background: #111827 !important;
        color: #e2e8f0 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .premium-select-option:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .premium-select-option.is-selected {
        border-color: #facc15 !important;
        background: #70131b !important;
        color: #facc15 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-action-row {
        background: rgba(15, 23, 42, .92) !important;
        border-color: rgba(148, 163, 184, .18) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-back,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-ref-cancel-btn,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-ref-draft-btn {
        border-color: rgba(148, 163, 184, .28) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
        box-shadow: 0 10px 22px rgba(0, 0, 0, .2) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-ref-instruction {
        border-color: rgba(251, 191, 36, .3) !important;
        background: rgba(120, 53, 15, .25) !important;
        color: #fde68a !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-ref-instruction * {
        color: inherit !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-encode-workflow .applicant-ref-instruction {
        border-color: rgba(251, 191, 36, .26) !important;
        background: #151e2d !important;
        color: #fde68a !important;
        box-shadow: 0 10px 22px rgba(0, 0, 0, .2) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-encode-workflow .applicant-ref-instruction * {
        color: inherit !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-encode-workflow .applicant-ref-cancel-btn {
        border-color: rgba(148, 163, 184, .28) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
        box-shadow: 0 10px 22px rgba(0, 0, 0, .2) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-encode-workflow .applicant-ref-cancel-btn:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-encode-workflow .applicant-ref-cancel-btn:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-approved-result {
        border-color: rgba(52, 211, 153, .55) !important;
        background:
            radial-gradient(circle at top right, rgba(16, 185, 129, .14), transparent 40%),
            linear-gradient(135deg, #10231f 0%, #111827 100%) !important;
        color: #d1fae5 !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, .28);
    }

    html[data-theme="dark"] #applicantRefModal #clinicLookupApprovedSlot .applicant-approved-result.is-visible {
        border: 0;
        background: none !important;
        box-shadow: none;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-approved-result-only,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-modal-body,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-ref-panel {
        background: #0f172a !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-approved-result-copy strong {
        color: #6ee7b7 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-approved-result-copy p,
    html[data-theme="dark"] #applicantRefModal .applicant-approved-result-meta {
        color: #d1fae5 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-approved-result-meta {
        border-top-color: rgba(110, 231, 183, .16) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-approved-close-btn {
        border-color: rgba(148, 163, 184, .28) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-approved-close-btn:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-approved-close-btn:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-ref-status.info,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-final-review-workflow .ocr-status.info {
        border-color: rgba(96, 165, 250, .35) !important;
        background: rgba(30, 64, 175, .24) !important;
        color: #bfdbfe !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-result,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-file-actions,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-lookup-details {
        border-color: rgba(148, 163, 184, .2) !important;
        background: #182235 !important;
        color: #f8fafc !important;
        box-shadow: 0 10px 24px rgba(0, 0, 0, .2) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-result::before,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-ref-result strong,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-lookup-value {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-lookup-label {
        color: #94a3b8 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-lookup-card,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-review-source-grid .applicant-lookup-card {
        border-color: rgba(148, 163, 184, .2) !important;
        background: #111827 !important;
        box-shadow: 0 8px 18px rgba(0, 0, 0, .18) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-screening-panel,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-review-panel {
        border-color: rgba(148, 163, 184, .22) !important;
        background: #182235 !important;
        box-shadow: 0 10px 24px rgba(0, 0, 0, .2) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-screening-panel-title,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-review-source-grid .applicant-lookup-label,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-findings-label,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-condition-field label {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-review-result-detail,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-screening-panel-copy {
        color: #cbd5e1 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-findings-option span,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-pending-reason-option,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-condition-input,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-condition-textarea {
        border-color: rgba(148, 163, 184, .24) !important;
        background: #111827 !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field {
        border-color: rgba(148, 163, 184, .16) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field label,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-input,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-textarea {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-condition-textarea[readonly] {
        background: #111827 !important;
        color: #cbd5e1 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-pending-history-bubble {
        border-color: rgba(250, 204, 21, .24) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-pending-history-bubble strong {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-findings-option:hover span,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-findings-option input:focus-visible + span,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-findings-option input:checked + span,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-findings-option:hover input:checked + span {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131b !important;
        box-shadow: 0 10px 18px rgba(250, 204, 21, .2) !important;
    }

    /* Nested Final Review information modals. */
    html[data-theme="dark"] #applicantHealthInfoModal .applicant-modal-body,
    html[data-theme="dark"] #applicantMedicalConditionModal .applicant-modal-body,
    html[data-theme="dark"] #applicantDocumentsModal .applicant-modal-body {
        background: #0f172a !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .applicant-information-details,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-editor,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-content {
        border-color: rgba(148, 163, 184, .22) !important;
        background: #111827 !important;
        color: #f8fafc !important;
        box-shadow: none !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-tabs {
        border-color: rgba(148, 163, 184, .18) !important;
        background: #182235 !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-tab {
        color: #cbd5e1 !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-tab:hover {
        background: #243149 !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-tab.is-active {
        border-color: rgba(250, 204, 21, .7) !important;
        background: rgba(112, 19, 27, .78) !important;
        color: #fde68a !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-header,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-field {
        border-color: rgba(148, 163, 184, .18) !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-kicker,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-field label {
        color: #94a3b8 !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-header h4,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-value {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-input,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-check-option,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-vaccine-grid,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-edit-btn,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-cancel-btn {
        border-color: rgba(148, 163, 184, .26) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-select-trigger,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-select-search {
        border-color: rgba(148, 163, 184, .26) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-select-menu {
        border-color: rgba(250, 204, 21, .16) !important;
        background: rgba(15, 23, 42, .99) !important;
        box-shadow: 0 20px 36px rgba(0, 0, 0, .42) !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-select-option {
        border-color: rgba(148, 163, 184, .2) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-select-option.is-selected {
        border-color: #801b2d !important;
        background: linear-gradient(135deg, #801b2d, #70131b) !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-select-option:hover,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-select-option:focus-visible {
        border-color: #eab308 !important;
        background: #facc15 !important;
        color: #70131b !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-option-checkbox {
        border-color: #94a3b8;
        background: #0f172a;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-select-option.is-selected .health-info-option-checkbox,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-select-option:hover .health-info-option-checkbox,
    html[data-theme="dark"] #applicantHealthInfoModal .health-info-select-option:focus-visible .health-info-option-checkbox {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-vaccine-dose strong {
        color: #fde68a !important;
    }

    html[data-theme="dark"] #applicantHealthInfoModal .health-info-vaccine-label {
        color: #94a3b8 !important;
    }

    html[data-theme="dark"] #applicantMedicalConditionModal .applicant-medical-condition-details {
        border-color: rgba(148, 163, 184, .22) !important;
        background: #182235 !important;
        box-shadow: 0 12px 26px rgba(0, 0, 0, .2) !important;
    }

    html[data-theme="dark"] #applicantMedicalConditionModal .applicant-lookup-card {
        border-color: rgba(148, 163, 184, .22) !important;
        background: #111827 !important;
    }

    html[data-theme="dark"] #applicantMedicalConditionModal .applicant-lookup-label {
        color: #94a3b8 !important;
    }

    html[data-theme="dark"] #applicantMedicalConditionModal .applicant-lookup-value {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantDocumentsModal .applicant-documents-workspace,
    html[data-theme="dark"] #applicantDocumentsModal .applicant-documents-sidebar,
    html[data-theme="dark"] #applicantDocumentsModal .applicant-document-preview-panel,
    html[data-theme="dark"] #applicantDocumentsModal .applicant-document-preview-head {
        border-color: rgba(148, 163, 184, .2) !important;
        background: #111827 !important;
    }

    html[data-theme="dark"] #applicantDocumentsModal .applicant-document-card {
        border-color: rgba(148, 163, 184, .22) !important;
        background: #182235 !important;
    }

    html[data-theme="dark"] #applicantDocumentsModal .applicant-document-card.is-active {
        border-color: #facc15 !important;
        background: rgba(112, 19, 27, .42) !important;
    }

    html[data-theme="dark"] #applicantDocumentsModal .applicant-document-preview-empty {
        background: #0b1220 !important;
        color: #94a3b8 !important;
    }

    html[data-theme="dark"] #applicantDocumentsModal .applicant-document-preview-frame,
    html[data-theme="dark"] #applicantDocumentsModal .applicant-document-preview-image {
        background: #e5e7eb !important;
    }

    html[data-theme="dark"] #applicantDocumentsModal .applicant-document-preview-close {
        border-color: rgba(250, 204, 21, .26) !important;
        background: #1e293b !important;
        color: #fde68a !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.ocr-status,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.ocr-status.info:not(.is-visible),
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.ocr-status.success:not(.is-visible),
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.ocr-status.error:not(.is-visible),
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.ocr-status.approved:not(.is-visible),
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.ocr-status.encoded:not(.is-visible),
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.ocr-status.is-visible:empty {
        display: none !important;
        min-height: 0 !important;
        height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        box-shadow: none !important;
        background: transparent !important;
        overflow: hidden !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefStatus.ocr-status.is-visible:not(:empty) {
        display: block !important;
        height: auto !important;
        margin-top: 12px !important;
        padding: 12px 14px !important;
        overflow: visible !important;
    }

    #applicantRefModal .applicant-modal-shell.is-approved-result-only #applicantRefStatus,
    #applicantRefModal .applicant-modal-shell.is-approved-result-only #applicantRefStatus.ocr-status,
    #applicantRefModal .applicant-modal-shell.is-approved-result-only #applicantRefStatus.ocr-status.is-visible,
    #applicantRefModal .applicant-modal-shell.is-approved-result-only #applicantRefStatus.ocr-status.is-visible:not(:empty),
    #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-ref-actions {
        display: none !important;
        min-height: 0 !important;
        height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        box-shadow: none !important;
        background: transparent !important;
        background-image: none !important;
        overflow: hidden !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-approved-result-only,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-modal-body,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-approved-result-only .applicant-ref-panel {
        background: #0f172a !important;
        background-image: none !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup:not(.has-lookup-result) .applicant-file-actions {
        display: none !important;
        min-height: 0 !important;
        height: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        box-shadow: none !important;
        background: transparent !important;
        overflow: hidden !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefInput.applicant-ref-input {
        background: #ffffff !important;
        background-image: none !important;
        border: 1px solid rgba(112, 19, 27, 0.24) !important;
        color: #111827 !important;
        -webkit-text-fill-color: #111827 !important;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95), 0 10px 20px rgba(112, 19, 27, 0.06) !important;
        filter: none !important;
        outline: none !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefInput.applicant-ref-input::placeholder {
        color: #94a3b8 !important;
        -webkit-text-fill-color: #94a3b8 !important;
        opacity: 1;
        font-weight: 500;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefInput.applicant-ref-input:hover,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefInput.applicant-ref-input:focus {
        background: #ffffff !important;
        background-image: none !important;
        border-color: rgba(112, 19, 27, 0.48) !important;
        box-shadow: 0 0 0 3px rgba(112, 19, 27, 0.08), 0 10px 20px rgba(112, 19, 27, 0.08) !important;
        filter: none !important;
        outline: none !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefInput.applicant-ref-input {
        background: #111827 !important;
        background-image: none !important;
        border: 1px solid rgba(250, 204, 21, 0.32) !important;
        color: #f8fafc !important;
        -webkit-text-fill-color: #f8fafc !important;
        box-shadow: none !important;
        filter: none !important;
        outline: none !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefInput.applicant-ref-input::placeholder {
        color: #94a3b8 !important;
        -webkit-text-fill-color: #94a3b8 !important;
        opacity: 1;
        font-weight: 500;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefInput.applicant-ref-input:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #applicantRefInput.applicant-ref-input:focus {
        background: #111827 !important;
        background-image: none !important;
        border-color: #facc15 !important;
        box-shadow: none !important;
        filter: none !important;
        outline: none !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn {
        background: #70131B !important;
        background-image: none !important;
        border: 1px solid rgba(112, 19, 27, 0.42) !important;
        box-shadow: 0 18px 34px rgba(112, 19, 27, 0.20), 0 4px 12px rgba(112, 19, 27, 0.12) !important;
        color: #facc15 !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn svg,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn span {
        color: #facc15 !important;
        stroke: currentColor !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn {
        background: #111827 !important;
        background-image: none !important;
        border: 1px solid rgba(250, 204, 21, 0.18) !important;
        box-shadow: 0 18px 34px rgba(0, 0, 0, 0.34), 0 4px 12px rgba(0, 0, 0, 0.22) !important;
        color: #ffffff !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn svg,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn span {
        color: #ffffff !important;
        stroke: currentColor !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:hover,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus-visible {
        background: #facc15 !important;
        background-image: none !important;
        border-color: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-2px);
        box-shadow: 0 22px 38px rgba(112, 19, 27, 0.28) !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:hover svg,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus svg,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus-visible svg,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:hover span,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus span,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus-visible span {
        color: #70131B !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus-visible {
        background: #facc15 !important;
        background-image: none !important;
        border-color: #facc15 !important;
        color: #70131B !important;
        transform: translateY(-2px);
        box-shadow: 0 22px 38px rgba(112, 19, 27, 0.28) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:hover svg,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus svg,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus-visible svg,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:hover span,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus span,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn:focus-visible span {
        color: #70131B !important;
    }

    #applicantRefModal .applicant-modal-shell.is-employee-lookup #btnShowApplicantRefInput.applicant-ref-toggle-btn::after {
        content: none !important;
        display: none !important;
    }

    .consultation-drafts-modal {
        position: fixed;
        z-index: 1500;
        inset: 0;
        display: grid;
        place-items: center;
        padding: 20px;
        background: rgba(15, 23, 42, .56);
        backdrop-filter: blur(6px);
        opacity: 0;
        pointer-events: none;
        transition: opacity .18s ease;
    }
    .consultation-drafts-modal.is-open {
        opacity: 1;
        pointer-events: auto;
    }
    .consultation-drafts-dialog {
        display: grid;
        width: min(760px, 100%);
        max-height: min(760px, calc(100vh - 40px));
        overflow: hidden;
        border: 1px solid #ead0d2;
        border-radius: 16px;
        background: #ffffff;
        box-shadow: 0 28px 70px rgba(15, 23, 42, .28), 0 0 0 3px rgba(250, 204, 21, .08);
        transform: translateY(10px) scale(.98);
        transition: transform .18s ease;
    }
    .consultation-drafts-modal.is-open .consultation-drafts-dialog {
        transform: translateY(0) scale(1);
    }
    .consultation-drafts-dialog-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 18px;
        padding: 18px 20px;
        border-bottom: 1px solid #f1dfe0;
        background: linear-gradient(135deg, #70131B, #8f2230);
        color: #ffffff;
    }
    .consultation-drafts-dialog-head,
    .consultation-drafts-dialog-head h2,
    .consultation-drafts-dialog-head p {
        color: #ffffff !important;
    }
    .consultation-drafts-dialog-heading {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        min-width: 0;
    }
    .consultation-drafts-dialog-heading-icon {
        display: inline-grid;
        width: 38px;
        height: 38px;
        flex: 0 0 38px;
        place-items: center;
        border: 1px solid rgba(255, 255, 255, .55);
        border-radius: 8px;
        color: #ffffff;
    }
    .consultation-drafts-dialog-heading-icon svg {
        width: 19px;
        height: 19px;
    }
    .consultation-drafts-dialog-kicker {
        margin: 0 0 5px;
        color: #facc15 !important;
        font-size: 10px;
        font-weight: 900;
        letter-spacing: .08em;
        text-transform: uppercase;
    }
    .consultation-drafts-dialog-head h2 {
        margin: 0;
        font-size: 20px;
        line-height: 1.15;
        color: #ffffff !important;
    }
    .consultation-drafts-dialog-heading > div > p:last-child {
        margin: 6px 0 0;
        color: rgba(255, 255, 255, .82) !important;
        font-size: 12px;
        line-height: 1.4;
    }
    .consultation-drafts-dialog-close,
    .consultation-drafts-refresh {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        border: 1px solid rgba(255, 255, 255, .45);
        border-radius: 8px;
        background: transparent;
        color: #ffffff;
        cursor: pointer;
        transition: background .18s ease, border-color .18s ease, color .18s ease;
        transform: none;
        animation: none;
    }
    .consultation-drafts-dialog-close {
        width: 36px;
        height: 36px;
        padding: 0;
        border-radius: 50%;
    }
    .consultation-drafts-dialog-close svg {
        width: 18px;
        height: 18px;
    }
    .consultation-drafts-dialog-close:hover,
    .consultation-drafts-dialog-close:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        outline: none;
        transform: none;
    }
    .consultation-drafts-dialog-toolbar {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 38px;
        gap: 8px;
        padding: 16px 20px 8px;
    }
    .consultation-drafts-search-wrap {
        display: flex;
        align-items: center;
        gap: 8px;
        min-height: 38px;
        padding: 0 11px;
        border: 1px solid #d9c5c7;
        border-radius: 8px;
        background: #ffffff;
        color: #8b0000;
    }
    .consultation-drafts-search-wrap:focus-within {
        border-color: #facc15;
        box-shadow: none;
    }
    .consultation-drafts-search-wrap svg {
        width: 17px;
        height: 17px;
        flex-shrink: 0;
    }
    .consultation-drafts-search-wrap input {
        width: 100%;
        min-width: 0;
        height: 36px;
        padding: 0;
        border: 0 !important;
        outline: 0 !important;
        background: transparent;
        color: #1e293b;
        font-size: 11px;
        box-shadow: none !important;
    }
    .consultation-drafts-refresh {
        width: 38px;
        height: 38px;
        border-color: #8b0000;
        background: #8b0000;
        color: #facc15;
    }
    .consultation-drafts-refresh svg {
        width: 17px;
        height: 17px;
    }
    .consultation-drafts-refresh:hover,
    .consultation-drafts-refresh:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        outline: none;
        transform: none;
    }
    .consultation-drafts-dialog-list {
        display: grid;
        gap: 8px;
        overflow-y: auto;
        padding: 6px 20px 20px;
    }
    .consultation-drafts-dialog-row {
        display: grid;
        grid-template-columns: 42px minmax(0, 1fr) auto auto;
        gap: 12px;
        align-items: center;
        padding: 10px;
        border: 1px solid #eadfe0;
        border-radius: 8px;
        background: #ffffff;
    }
    .consultation-drafts-dialog-avatar {
        display: inline-flex;
        width: 42px;
        height: 42px;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background: #efd4d7;
        color: #8b0000;
        font-size: 12px;
        font-weight: 900;
    }
    .consultation-drafts-dialog-person strong,
    .consultation-drafts-dialog-person span {
        display: block;
    }
    .consultation-drafts-dialog-person strong {
        color: #1e293b;
        font-size: 13px;
    }
    .consultation-drafts-dialog-person span,
    .consultation-drafts-dialog-time {
        margin-top: 3px;
        color: #64748b;
        font-size: 11px;
    }
    .consultation-drafts-dialog-time {
        white-space: nowrap;
    }
    .consultation-drafts-dialog-resume {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 32px;
        padding: 6px 10px;
        border: 1px solid #eadfe0;
        border-radius: 8px;
        background: #fffafa;
        color: #8b0000;
        font-size: 11px;
        font-weight: 800;
        text-decoration: none;
        white-space: nowrap;
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
    }
    .ocr-consultation-draft-resume::after,
    .consultation-drafts-dialog-resume::after {
        content: "->";
        font-size: 13px;
    }
    .consultation-drafts-dialog-resume:hover,
    .consultation-drafts-dialog-resume:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        box-shadow: 0 7px 14px rgba(112, 19, 27, .14);
        outline: none;
        transform: translateY(-1px);
    }
    .consultation-drafts-empty-state {
        padding: 34px 16px;
        color: #64748b;
        font-size: 12px;
        text-align: center;
    }
    html[data-theme="dark"] .consultation-drafts-dialog {
        border-color: #475569;
        background: #111827;
    }
    html[data-theme="dark"] .consultation-drafts-dialog-head {
        border-color: #334155;
    }
    html[data-theme="dark"] .consultation-drafts-dialog-toolbar,
    html[data-theme="dark"] .consultation-drafts-dialog-list {
        background: #111827;
    }
    html[data-theme="dark"] .consultation-drafts-search-wrap {
        border-color: #475569;
        background: #1e293b;
    }
    html[data-theme="dark"] .consultation-drafts-search-wrap input {
        color: #f8fafc;
    }
    html[data-theme="dark"] .consultation-drafts-dialog-row {
        border-color: #334155;
        background: #182235;
    }
    html[data-theme="dark"] .consultation-drafts-dialog-person strong {
        color: #f8fafc;
    }
    html[data-theme="dark"] .consultation-drafts-dialog-person span,
    html[data-theme="dark"] .consultation-drafts-dialog-time,
    html[data-theme="dark"] .consultation-drafts-empty-state {
        color: #94a3b8;
    }
    html[data-theme="dark"] .consultation-drafts-dialog-resume {
        border-color: #475569;
        background: #1e293b;
        color: #fca5a5;
    }

    /* Consultation drafts stay in their own shell below the alternative lookup. */
    #applicantScanModal .manual-lookup-form {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 42px;
        gap: 7px;
        align-items: center;
    }
    #applicantScanModal .manual-lookup-copy {
        margin: 5px 0 11px;
        font-size: 11px;
        line-height: 1.35;
    }
    #applicantScanModal .manual-lookup-form .form-control {
        height: 42px;
        min-height: 42px;
        max-height: 42px;
        padding: 10px 12px;
        font-size: 13px;
        font-weight: 800;
    }
    #applicantScanModal .manual-lookup-form .manual-find-btn {
        display: inline-flex;
        width: 42px;
        min-width: 42px;
        height: 42px;
        min-height: 42px;
        max-height: 42px;
        align-items: center;
        justify-content: center;
        padding: 0;
        border-radius: 8px;
    }
    #applicantScanModal .manual-lookup-form .manual-find-btn svg {
        width: 18px;
        height: 18px;
    }
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) .applicant-modal-shell { width: min(1100px, 100%); }
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) .applicant-modal-grid { grid-template-columns: minmax(0, 1fr); }
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) #scanForm,
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) #applicantOcrDetectedContent { display: none !important; }
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) .applicant-modal-panel { padding: 0; border: 0; background: transparent; box-shadow: none; }
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) #applicantOcrReviewPanel { display: grid !important; grid-template-columns: minmax(0, .9fr) minmax(0, 1fr); gap: 12px; align-items: stretch; }
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) .manual-input-stack,
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) .ocr-consultation-drafts-shell { min-width: 0; height: 385px; margin: 0; overflow-y: auto; }
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) .manual-input-stack { padding: 12px; }
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) .ocr-consultation-drafts-shell { grid-template-rows: auto minmax(0, 1fr) auto; }
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) .ocr-consultation-drafts-preview { min-height: 0; overflow-y: auto; }
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) .ocr-consultation-drafts-preview:not(:has(.ocr-consultation-drafts-empty)) { align-content: start; }
    #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) .ocr-consultation-drafts-empty { align-self: center; }
    #applicantScanModal.is-consultation-workspace .manual-lookup-form { grid-template-columns: minmax(0, 1fr); }
    #applicantScanModal.is-consultation-workspace .manual-lookup-form .manual-find-btn { width: 100%; max-width: none; min-height: 42px; gap: 7px; }
    #applicantScanModal.is-consultation-workspace .manual-lookup-form .manual-find-btn svg { width: 16px; height: 16px; }
    #applicantScanModal.is-consultation-workspace .walkin-lookup-search-label { display: inline; font-size: 12px; font-weight: 800; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .applicant-modal-grid { grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 16px; align-items: stretch; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode #scanForm { display: block !important; min-width: 0; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode #applicantOcrReviewPanel { display: block !important; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode #applicantOcrDetectedContent { display: block !important; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .manual-input-stack,
    #applicantScanModal.is-consultation-workspace.is-camera-mode .ocr-consultation-drafts-shell { display: none !important; }
    #applicantScanModal .walkin-scanner-heading { display: none; }
    #applicantScanModal #btnBackToConsultationLookup { display: none; }
    #applicantScanModal:not(.is-consultation-workspace) .walkin-scan-button-row { display: contents; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .walkin-scanner-heading { display: flex; align-items: center; gap: 9px; min-height: 43px; padding: 10px 14px; background: linear-gradient(110deg, #780b20, #a30e2b); color: #fff; font-size: 14px; font-weight: 800; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .walkin-scanner-heading svg { width: 19px; height: 19px; flex: none; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode #scanForm,
    #applicantScanModal.is-consultation-workspace.is-camera-mode .applicant-modal-panel { overflow: hidden; border: 1px solid #e2e8f0; border-radius: 13px; background: #fff; box-shadow: 0 10px 25px rgba(15, 23, 42, .06); }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .applicant-modal-panel { padding: 0; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .walkin-scan-surface { padding: 12px; border: 0; border-radius: 0; background: transparent; box-shadow: none; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .scan-inline-note,
    #applicantScanModal.is-consultation-workspace.is-camera-mode .ocr-camera-controls { display: none; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode.is-camera-unavailable .ocr-camera-controls { display: flex; margin: 10px 0 0; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode.is-camera-unavailable #btnCloseOcrCamera { display: none; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .scanner-box { border-radius: 10px; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode #ocrScanActions { display: grid !important; gap: 10px; margin-top: 10px; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode #btnRunAiOcr { display: none; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .walkin-scan-button-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode #btnBackToConsultationLookup { display: inline-flex; align-items: center; justify-content: center; gap: 7px; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .walkin-scan-button-row .btn-ocr { position: relative; width: 100%; min-height: 38px; overflow: hidden; padding: 8px 10px; border-radius: 8px; transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode #btnBackToConsultationLookup { background: #8b1423; color: #fff; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode #btnRetryOcr { display: inline-flex; align-items: center; justify-content: center; gap: 7px; border: 1px solid #e5cbd0; background: #fff; box-shadow: none; color: #8b1423; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .walkin-scan-button-row svg { width: 15px; height: 15px; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .walkin-scan-button-row .btn-ocr::after { content: ''; position: absolute; top: -40%; left: -80%; width: 42%; height: 180%; background: linear-gradient(110deg, transparent, rgba(255, 249, 198, .8), transparent); transform: skewX(-18deg); transition: left .45s ease; pointer-events: none; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode #btnBackToConsultationLookup:hover,
    #applicantScanModal.is-consultation-workspace.is-camera-mode #btnBackToConsultationLookup:focus-visible,
    #applicantScanModal.is-consultation-workspace.is-camera-mode #btnRetryOcr:hover,
    #applicantScanModal.is-consultation-workspace.is-camera-mode #btnRetryOcr:focus-visible { border-color: #facc15; background: #facc15; color: #70131b; box-shadow: 0 8px 18px rgba(112, 19, 27, .16); outline: none; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .walkin-scan-button-row .btn-ocr:hover::after,
    #applicantScanModal.is-consultation-workspace.is-camera-mode .walkin-scan-button-row .btn-ocr:focus-visible::after { left: 145%; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode #applicantOcrDetectedContent { padding: 0 12px 12px; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .ocr-detected-heading { margin: 0 -12px 12px; min-height: 43px; padding: 10px 14px; border: 0; background: linear-gradient(110deg, #780b20, #a30e2b); }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .ocr-detected-heading-icon { width: 19px; height: 19px; border-radius: 0; background: none; box-shadow: none; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .ocr-detected-data-kicker { color: #fff; font-size: 14px; letter-spacing: 0; text-transform: none; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .ocr-detected-description,
    #applicantScanModal.is-consultation-workspace.is-camera-mode .ocr-detected-result-badge { display: none; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .walkin-ocr-confirm-actions #btnConfirmOcr { width: 100%; background: #8b1423; color: #fff; }
    #applicantScanModal.is-consultation-workspace.is-camera-mode .walkin-consultation-switch { display: none; }
    html[data-theme="dark"] #applicantScanModal.is-consultation-workspace.is-camera-mode #scanForm,
    html[data-theme="dark"] #applicantScanModal.is-consultation-workspace.is-camera-mode .applicant-modal-panel { border-color: #334155; background: #111827; }
    html[data-theme="dark"] #applicantScanModal.is-consultation-workspace.is-camera-mode #btnRetryOcr { border-color: #475569; background: #1e293b; color: #fda4af; }
    html[data-theme="dark"] #applicantScanModal.is-consultation-workspace.is-camera-mode #btnBackToConsultationLookup:hover,
    html[data-theme="dark"] #applicantScanModal.is-consultation-workspace.is-camera-mode #btnBackToConsultationLookup:focus-visible,
    html[data-theme="dark"] #applicantScanModal.is-consultation-workspace.is-camera-mode #btnRetryOcr:hover,
    html[data-theme="dark"] #applicantScanModal.is-consultation-workspace.is-camera-mode #btnRetryOcr:focus-visible { border-color: #facc15; background: #facc15; color: #70131b; }
    .walkin-lookup-search-label { display: none; }
    #applicantScanModal .walkin-consultation-switch { margin-top: 12px; padding: 14px; border: 1px solid #e2e8f0; border-radius: 11px; background: #fff; }
    #applicantScanModal .walkin-consultation-switch[hidden] { display: none; }
    #applicantScanModal .walkin-consultation-switch h4 { margin: 0 0 5px; color: #111827; font-size: 14px; font-weight: 800; }
    #applicantScanModal .walkin-consultation-switch p { margin: 0 0 10px; color: #64748b; font-size: 11px; line-height: 1.4; }
    #applicantScanModal .walkin-consultation-switch button { position: relative; display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: min(100%, 230px); min-height: 42px; overflow: hidden; padding: 9px 14px; border: 1px solid #8b1423; border-radius: 8px; background: #8b1423; color: #fff; font: inherit; font-size: 12px; font-weight: 800; cursor: pointer; transition: background .18s ease, color .18s ease, transform .18s ease; }
    #applicantScanModal .walkin-consultation-switch button svg { width: 17px; height: 17px; }
    #applicantScanModal .walkin-consultation-switch button::after { content: ''; position: absolute; top: -40%; left: -80%; width: 42%; height: 180%; background: linear-gradient(110deg, transparent, rgba(255, 249, 198, .75), transparent); transform: skewX(-18deg); transition: left .45s ease; pointer-events: none; }
    #applicantScanModal .walkin-consultation-switch button:hover,
    #applicantScanModal .walkin-consultation-switch button:focus-visible { border-color: #facc15; background: #facc15; color: #70131b; transform: translateY(-1px); outline: none; }
    #applicantScanModal .walkin-consultation-switch button:hover::after,
    #applicantScanModal .walkin-consultation-switch button:focus-visible::after { left: 145%; }
    #applicantScanModal.is-camera-mode .walkin-consultation-switch h4,
    #applicantScanModal.is-camera-mode .walkin-consultation-switch p { display: none; }
    html[data-theme="dark"] #applicantScanModal .walkin-consultation-switch { border-color: #334155; background: #111827; }
    html[data-theme="dark"] #applicantScanModal .walkin-consultation-switch h4 { color: #f8fafc; }
    html[data-theme="dark"] #applicantScanModal .walkin-consultation-switch p { color: #94a3b8; }
    @media (max-width: 768px) {
        #applicantScanModal.is-consultation-workspace:not(.is-camera-mode) #applicantOcrReviewPanel,
        #applicantScanModal.is-consultation-workspace.is-camera-mode .applicant-modal-grid { grid-template-columns: minmax(0, 1fr); }
    }
    #applicantScanModal .manual-lookup-status.has-clinic-lookup-card {
        display: block;
        padding: 0;
        border: 1px solid #bfdbfe;
        border-radius: 11px;
        background: #f8fbff;
        color: #0f172a;
        box-shadow: 0 8px 24px rgba(15, 23, 42, .06);
    }
    .clinic-lookup-loader { padding: 14px 15px 13px; }
    .clinic-lookup-loader-head { display: flex; align-items: center; gap: 10px; }
    .clinic-lookup-loader-icon {
        display: grid;
        place-items: center;
        flex: none;
        width: 34px;
        height: 34px;
        border: 1px solid #bae6fd;
        border-radius: 9px;
        background: #e0f2fe;
        color: #0284c7;
        animation: clinicLookupPulse 2s ease-in-out infinite;
    }
    .clinic-lookup-loader-icon svg { width: 18px; height: 18px; stroke: currentColor; stroke-width: 1.8; }
    #applicantScanModal .clinic-lookup-loader h5 { margin: 0; color: #0f172a; font-size: 13px; font-weight: 800; line-height: 1.2; }
    .clinic-lookup-loader-badge {
        margin-left: auto;
        padding: 4px 7px;
        border: 1px solid #bae6fd;
        border-radius: 999px;
        background: #e0f2fe;
        color: #0369a1;
        font-size: 9px;
        font-weight: 900;
        letter-spacing: .07em;
        white-space: nowrap;
    }
    .clinic-lookup-loader-progress { height: 3px; overflow: hidden; margin: 12px 0 11px; border-radius: 999px; background: #dbeafe; }
    .clinic-lookup-loader-progress::after {
        content: '';
        display: block;
        width: 42%;
        height: 100%;
        border-radius: inherit;
        background: linear-gradient(90deg, transparent, #22d3ee, #67e8f9);
        animation: clinicLookupScan 1.8s ease-in-out infinite;
    }
    #applicantScanModal .manual-lookup-status.is-success .clinic-lookup-loader-progress::after { width: 100%; background: #34d399; animation: none; }
    #applicantScanModal .manual-lookup-status:is(.is-error, .is-invalid) .clinic-lookup-loader-progress::after { width: 42%; background: #fb7185; animation: none; }
    .clinic-lookup-loader-steps { display: grid; gap: 5px; margin: 0; padding: 0; list-style: none; }
    #applicantScanModal .clinic-lookup-loader-steps li { display: flex; align-items: center; gap: 8px; color: #64748b; font-size: 11px; font-weight: 600; }
    .clinic-lookup-loader-steps li span { display: inline-grid; place-items: center; flex: none; width: 15px; font-size: 13px; line-height: 1; }
    #applicantScanModal .clinic-lookup-loader-steps .is-complete { color: #047857; }
    #applicantScanModal .clinic-lookup-loader-steps .is-active { color: #0284c7; font-weight: 800; }
    #applicantScanModal .clinic-lookup-loader-steps .is-error { color: #be123c; font-weight: 800; }
    .clinic-lookup-loader-steps .is-active span { animation: clinicLookupPulse 1.5s ease-in-out infinite; }
    #applicantScanModal .clinic-lookup-loader-help { margin: 10px 0 0; color: #64748b; font-size: 10px; font-weight: 500; line-height: 1.35; }
    #applicantScanModal .manual-lookup-status.has-clinic-lookup-card.is-success { border-color: #a7f3d0; background: #f0fdf4; color: #065f46; }
    #applicantScanModal .manual-lookup-status.has-clinic-lookup-card:is(.is-error, .is-invalid) { border-color: #fecdd3; background: #fff7f8; color: #9f1239; }
    #applicantScanModal .manual-lookup-status.is-success .clinic-lookup-loader-icon { border-color: #a7f3d0; background: #dcfce7; color: #047857; animation: none; }
    #applicantScanModal .manual-lookup-status:is(.is-error, .is-invalid) .clinic-lookup-loader-icon { border-color: #fecdd3; background: #ffe4e6; color: #be123c; animation: none; }
    #applicantScanModal .manual-lookup-status.is-success .clinic-lookup-loader-badge { border-color: #a7f3d0; background: #dcfce7; color: #047857; }
    #applicantScanModal .manual-lookup-status:is(.is-error, .is-invalid) .clinic-lookup-loader-badge { border-color: #fecdd3; background: #ffe4e6; color: #be123c; }
    html[data-theme="dark"] #applicantScanModal .manual-lookup-status.has-clinic-lookup-card { border-color: #334155; background: #111827; color: #e5edf8; box-shadow: 0 8px 24px rgba(2, 8, 23, .16); }
    html[data-theme="dark"] #applicantScanModal .manual-lookup-status.has-clinic-lookup-card.is-success { border-color: #176c58; background: #102b29; color: #86efac; }
    html[data-theme="dark"] #applicantScanModal .manual-lookup-status.has-clinic-lookup-card:is(.is-error, .is-invalid) { border-color: #7f3646; background: #321c29; color: #fda4af; }
    html[data-theme="dark"] #applicantScanModal .clinic-lookup-loader-icon { border-color: rgba(56, 189, 248, .28); background: rgba(14, 165, 233, .1); color: #38bdf8; }
    html[data-theme="dark"] #applicantScanModal .manual-lookup-status.is-success .clinic-lookup-loader-icon { border-color: #176c58; background: #164039; color: #86efac; }
    html[data-theme="dark"] #applicantScanModal .manual-lookup-status.is-error .clinic-lookup-loader-icon { border-color: #7f3646; background: #4b2535; color: #fda4af; }
    html[data-theme="dark"] #applicantScanModal .clinic-lookup-loader h5 { color: #f8fafc; }
    html[data-theme="dark"] #applicantScanModal .clinic-lookup-loader-badge { border-color: rgba(56, 189, 248, .3); background: rgba(14, 165, 233, .11); color: #7dd3fc; }
    html[data-theme="dark"] #applicantScanModal .manual-lookup-status.is-success .clinic-lookup-loader-badge { border-color: #176c58; background: #164039; color: #86efac; }
    html[data-theme="dark"] #applicantScanModal .manual-lookup-status.is-error .clinic-lookup-loader-badge { border-color: #7f3646; background: #4b2535; color: #fda4af; }
    html[data-theme="dark"] #applicantScanModal .clinic-lookup-loader-progress { background: #243447; }
    html[data-theme="dark"] #applicantScanModal .clinic-lookup-loader-steps li { color: #94a3b8; }
    html[data-theme="dark"] #applicantScanModal .clinic-lookup-loader-steps .is-complete { color: #86efac; }
    html[data-theme="dark"] #applicantScanModal .clinic-lookup-loader-steps .is-active { color: #67e8f9; }
    html[data-theme="dark"] #applicantScanModal .clinic-lookup-loader-steps .is-error { color: #fda4af; }
    html[data-theme="dark"] #applicantScanModal .clinic-lookup-loader-help { color: #94a3b8; }
    @keyframes clinicLookupScan { from { transform: translateX(-110%); } to { transform: translateX(250%); } }
    @keyframes clinicLookupPulse { 50% { opacity: .55; } }
    @media (prefers-reduced-motion: reduce) {
        .clinic-lookup-loader-icon, .clinic-lookup-loader-steps .is-active span, .clinic-lookup-loader-progress::after { animation: none; }
        .clinic-lookup-loader-progress::after { width: 55%; background: #22d3ee; }
    }
    .ocr-consultation-drafts-shell {
        display: grid;
        gap: 12px;
        margin-top: 16px;
        padding: 12px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
        box-shadow: 0 7px 18px rgba(15, 23, 42, .06);
    }
    .ocr-consultation-drafts-heading {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 10px;
    }
    .ocr-consultation-drafts-kicker {
        display: flex;
        align-items: center;
        gap: 7px;
        margin: 0;
        color: #111827;
        font-size: 18px;
        font-weight: 900;
        letter-spacing: 0;
        text-transform: none;
    }
    .ocr-consultation-drafts-kicker svg {
        width: 19px;
        height: 19px;
        flex: 0 0 auto;
        color: #8b0000;
    }
    .ocr-consultation-drafts-copy {
        margin: 4px 0 0;
        color: #475569;
        font-size: 11px;
        line-height: 1.35;
    }
    .ocr-consultation-drafts-count {
        flex-shrink: 0;
        padding: 5px 9px;
        border: 1px solid #f3c86b;
        border-radius: 999px;
        background: #fff3d6;
        color: #a85d00;
        font-size: 10px;
        font-weight: 800;
        white-space: nowrap;
    }
    .ocr-consultation-drafts-preview {
        display: grid;
        gap: 6px;
    }
    .ocr-consultation-draft-row {
        display: grid;
        grid-template-columns: 32px minmax(0, 1fr) auto auto;
        gap: 8px;
        align-items: center;
        min-height: 48px;
        padding: 6px 7px;
        border: 1px solid #edf0f4;
        border-radius: 8px;
        background: #ffffff;
    }
    .ocr-consultation-draft-avatar {
        display: inline-flex;
        width: 32px;
        height: 32px;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        background: #efd4d7;
        color: #8b0000;
        font-size: 11px;
        font-weight: 900;
    }
    .ocr-consultation-draft-person,
    .ocr-consultation-draft-time {
        min-width: 0;
    }
    .ocr-consultation-draft-person strong,
    .ocr-consultation-draft-person span {
        display: block;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .ocr-consultation-draft-person strong {
        color: #1e293b;
        font-size: 11px;
        line-height: 1.25;
    }
    .ocr-consultation-draft-person span {
        margin-top: 2px;
        color: #334155;
        font-size: 10px;
        line-height: 1.25;
    }
    .ocr-consultation-draft-time {
        color: #334155;
        font-size: 10px;
        white-space: nowrap;
    }
    .ocr-consultation-draft-resume,
    .ocr-consultation-drafts-view-all {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        border: 1px solid #eadfe0;
        border-radius: 8px;
        background: #fffafa;
        color: #8b0000;
        font-size: 10px;
        font-weight: 800;
        cursor: pointer;
        transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease, box-shadow .18s ease;
    }
    .ocr-consultation-draft-resume {
        min-height: 30px;
        padding: 5px 8px;
        text-decoration: none;
        white-space: nowrap;
    }
    .ocr-consultation-draft-resume:hover,
    .ocr-consultation-draft-resume:focus-visible {
        border-color: #facc15;
        background: #facc15;
        color: #70131b;
        box-shadow: 0 7px 14px rgba(112, 19, 27, .14);
        outline: none;
        transform: translateY(-1px);
    }
    .ocr-consultation-drafts-view-all {
        width: auto;
        min-height: auto;
        justify-self: end;
        padding: 1px 0 0;
        font-size: 13px;
        border: 0;
        border-radius: 0;
        background: transparent;
        box-shadow: none;
        color: #8b0000;
        text-decoration: none;
    }
    .ocr-consultation-drafts-view-all:hover,
    .ocr-consultation-drafts-view-all:focus-visible {
        border-color: transparent;
        background: transparent;
        color: #70131b;
        box-shadow: none;
        outline: none;
        transform: none;
        text-decoration: underline;
    }
    .ocr-consultation-drafts-empty {
        padding: 12px 8px;
        color: #64748b;
        font-size: 11px;
        text-align: center;
    }
    #applicantScanModal .manual-input-stack.is-showing-patients { display: grid; grid-template-rows: auto minmax(0, 1fr); align-content: start; gap: 10px; overflow: hidden !important; }
    #applicantScanModal .manual-input-stack.is-showing-patients > .manual-lookup-title,
    #applicantScanModal .manual-input-stack.is-showing-patients > .manual-lookup-copy,
    #applicantScanModal .manual-input-stack.is-showing-patients > .manual-lookup-form,
    #applicantScanModal .manual-input-stack.is-showing-patients > .manual-lookup-status { display: none !important; }
    #applicantScanModal .consultation-patient-results-toolbar { display: none; align-items: center; justify-content: space-between; gap: 8px; }
    #applicantScanModal .manual-input-stack.is-showing-patients .consultation-patient-results-toolbar { display: flex; }
    #applicantScanModal .consultation-patient-results-toolbar strong { color: #111827; font-size: 14px; font-weight: 800; }
    #applicantScanModal .consultation-search-again { position: relative; overflow: hidden; min-height: 32px; padding: 5px 10px; border: 1px solid #8b001b; border-radius: 7px; background: #8b001b; color: #fff; font-size: 11px; font-weight: 800; cursor: pointer; transition: background .2s, color .2s, transform .2s; }
    #applicantScanModal .consultation-search-again::after { content: ''; position: absolute; inset: -30% auto -30% -60%; width: 40%; background: linear-gradient(110deg, transparent, rgba(255, 249, 198, .8), transparent); transform: skewX(-18deg); transition: left .45s; pointer-events: none; }
    #applicantScanModal .consultation-search-again:hover,
    #applicantScanModal .consultation-search-again:focus-visible { border-color: #facc15; background: #facc15; color: #70131b; outline: none; transform: translateY(-1px); }
    #applicantScanModal .consultation-search-again:hover::after,
    #applicantScanModal .consultation-search-again:focus-visible::after { left: 140%; }
    #applicantScanModal .consultation-patient-results { min-height: 0; overflow-y: auto; display: grid; align-content: start; gap: 10px; padding: 2px; }
    #applicantScanModal .consultation-patient-results[hidden] { display: none; }
    .consultation-patient-results-heading { color: #475569; font-size: 11px; font-weight: 800; }
    .consultation-patient-card { overflow: hidden; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; box-shadow: 0 5px 14px rgba(15, 23, 42, .1); }
    .consultation-patient-card-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 49px; padding: 9px 13px; background: linear-gradient(110deg, #760019, #9b0027); color: #fff; }
    #applicantScanModal .consultation-patient-card-title { display: inline-flex; align-items: center; gap: 9px; color: #fff !important; font-size: 15px; font-weight: 800; }
    .consultation-patient-check { display: grid; place-items: center; width: 24px; height: 24px; border-radius: 50%; background: #fff; color: #8b001b; font-size: 17px; line-height: 1; }
    .consultation-patient-verified { display: inline-flex; align-items: center; gap: 5px; padding: 4px 9px; border-radius: 999px; background: #dcfce7; color: #047857; font-size: 10px; font-weight: 800; white-space: nowrap; }
    .consultation-patient-verified span { display: grid; place-items: center; width: 15px; height: 15px; border-radius: 50%; background: #059669; color: #fff; font-size: 11px; }
    .consultation-patient-card-body { display: grid; grid-template-columns: 106px minmax(0, 1fr); gap: 14px; align-items: start; padding: 14px; }
    .consultation-patient-photo-wrap { display: grid; place-items: center; min-height: 126px; padding-right: 13px; border-right: 1px solid #e2e8f0; }
    .consultation-patient-photo { display: grid; place-items: center; width: 82px; height: 82px; border: 3px solid #fff; border-radius: 50%; object-fit: cover; background: #f6e3e5; color: #8b0000; box-shadow: 0 2px 9px rgba(15, 23, 42, .22); font-size: 20px; font-weight: 800; }
    .consultation-patient-information { min-width: 0; }
    .consultation-patient-name { color: #1b1520; font-size: 19px; font-weight: 900; line-height: 1.2; overflow-wrap: anywhere; }
    .consultation-patient-identifier { margin-top: 3px; color: #4b5563; font-size: 12px; font-weight: 700; overflow-wrap: anywhere; }
    .consultation-patient-divider { height: 1px; margin: 9px 0; background: #e5e7eb; }
    .consultation-patient-program-label { color: #6b7280; font-size: 10px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; }
    .consultation-patient-program { margin-top: 2px; color: #251923; font-size: 12px; font-weight: 800; line-height: 1.35; }
    .consultation-patient-type { margin-top: 3px; color: #64748b; font-size: 11px; }
    .consultation-patient-card-footer { display: flex; justify-content: flex-end; padding: 0 13px 13px; }
    #applicantScanModal .consultation-patient-consult { display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-height: 36px; padding: 7px 14px; border-radius: 8px; background: #8b001b; color: #fff !important; opacity: 1 !important; font-size: 12px; font-weight: 800; text-decoration: none; transition: background .2s, color .2s, transform .2s, box-shadow .2s; }
    #applicantScanModal .consultation-patient-consult span,
    #applicantScanModal .consultation-patient-consult svg { color: inherit !important; opacity: 1 !important; }
    .consultation-patient-consult svg { width: 16px; height: 16px; stroke: currentColor; stroke-width: 1.8; fill: none; }
    #applicantScanModal .consultation-patient-consult:hover,
    #applicantScanModal .consultation-patient-consult:focus-visible { background: #facc15; color: #70131b !important; transform: translateY(-2px); box-shadow: 0 6px 14px rgba(112, 19, 27, .2); }
    html[data-theme="dark"] #applicantScanModal .consultation-patient-card { border-color: #334155; background: #182235; }
    html[data-theme="dark"] #applicantScanModal .consultation-patient-photo-wrap { border-color: #334155; }
    html[data-theme="dark"] #applicantScanModal .consultation-patient-name,
    html[data-theme="dark"] #applicantScanModal .consultation-patient-program { color: #f8fafc; }
    html[data-theme="dark"] #applicantScanModal .consultation-patient-identifier,
    html[data-theme="dark"] #applicantScanModal .consultation-patient-program-label,
    html[data-theme="dark"] #applicantScanModal .consultation-patient-type,
    html[data-theme="dark"] #applicantScanModal .consultation-patient-results-heading { color: #cbd5e1; }
    html[data-theme="dark"] #applicantScanModal .consultation-patient-divider { background: #334155; }
    html[data-theme="dark"] #applicantScanModal .consultation-patient-results-toolbar strong { color: #f8fafc; }
    @media (max-width: 620px) {
        .consultation-patient-card-body { grid-template-columns: 80px minmax(0, 1fr); gap: 9px; padding: 11px; }
        .consultation-patient-photo-wrap { min-height: 108px; padding-right: 8px; }
        .consultation-patient-photo { width: 64px; height: 64px; }
        .consultation-patient-name { font-size: 15px; }
    }
    html[data-theme="dark"] #applicantScanModal .ocr-consultation-drafts-shell {
        border-color: #334155;
        background: #111827;
        box-shadow: 0 12px 24px rgba(0, 0, 0, .22);
    }
    html[data-theme="dark"] #applicantScanModal .ocr-consultation-drafts-kicker,
    html[data-theme="dark"] #applicantScanModal .ocr-consultation-drafts-kicker svg {
        color: #ffffff !important;
    }
    html[data-theme="dark"] #applicantScanModal .ocr-detected-data-kicker {
        color: #ffffff !important;
    }
    html[data-theme="dark"] #applicantScanModal .ocr-consultation-drafts-copy,
    html[data-theme="dark"] #applicantScanModal .ocr-consultation-draft-time,
    html[data-theme="dark"] #applicantScanModal .ocr-consultation-draft-person span {
        color: #94a3b8;
    }
    html[data-theme="dark"] #applicantScanModal .ocr-consultation-draft-row {
        border-color: #334155;
        background: #182235;
    }
    html[data-theme="dark"] #applicantScanModal .ocr-consultation-draft-person strong {
        color: #f8fafc;
    }
    html[data-theme="dark"] #applicantScanModal .ocr-consultation-draft-resume {
        border-color: #475569;
        background: #1e293b;
        color: #fca5a5;
    }
    html[data-theme="dark"] #applicantScanModal .ocr-consultation-drafts-view-all {
        border-color: transparent;
        background: transparent;
        color: #fca5a5;
    }
    html[data-theme="dark"] #applicantScanModal .ocr-consultation-drafts-empty {
        color: #94a3b8;
    }

    html[data-theme="dark"] #applicantScanModal .ocr-result-panel {
        background: #111827 !important;
        border-color: rgba(148, 163, 184, .28) !important;
        color: #f8fafc !important;
    }
    html[data-theme="dark"] #applicantScanModal .ocr-result-row {
        background: #1e293b !important;
        border-color: rgba(148, 163, 184, .30) !important;
    }
    html[data-theme="dark"] #applicantScanModal .ocr-result-label {
        color: #cbd5e1 !important;
    }
    html[data-theme="dark"] #applicantScanModal #ocr_student_name,
    html[data-theme="dark"] #applicantScanModal #ocr_student_number,
    html[data-theme="dark"] #applicantScanModal .ocr-result-panel .form-control {
        background: #0f172a !important;
        background-image: none !important;
        border-color: rgba(148, 163, 184, .38) !important;
        color: #f8fafc !important;
        -webkit-text-fill-color: #f8fafc !important;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .04) !important;
    }
    html[data-theme="dark"] #applicantScanModal #ocr_student_name::placeholder,
    html[data-theme="dark"] #applicantScanModal #ocr_student_number::placeholder,
    html[data-theme="dark"] #applicantScanModal .ocr-result-panel .form-control::placeholder {
        color: #94a3b8 !important;
        -webkit-text-fill-color: #94a3b8 !important;
    }

    /* Encode Assessment: keep the lookup and physical-assessment surfaces dark. */
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-modal-body,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-panel {
        background: #0f172a !important;
        background-image: none !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-result,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-details {
        border-color: rgba(148, 163, 184, .28) !important;
        background: #111827 !important;
        background-image: none !important;
        color: #f8fafc !important;
        box-shadow: 0 12px 26px rgba(0, 0, 0, .22) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-actions {
        border-color: rgba(148, 163, 184, .28) !important;
        background: #111827 !important;
        background-image: none !important;
        color: #f8fafc !important;
        box-shadow: 0 10px 22px rgba(0, 0, 0, .18) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-action {
        border-color: rgba(148, 163, 184, .34) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
        box-shadow: 0 8px 18px rgba(0, 0, 0, .18) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-action svg {
        color: currentColor !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-action:hover,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-file-action:focus-visible {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131b !important;
        box-shadow: 0 10px 20px rgba(250, 204, 21, .2) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-documents-count {
        background: rgba(250, 204, 21, .16) !important;
        color: #fde68a !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-badge {
        border-color: rgba(147, 197, 253, .42) !important;
        background: rgba(30, 64, 175, .28) !important;
        color: #bfdbfe !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-badge.has-condition {
        border-color: rgba(248, 113, 113, .42) !important;
        background: rgba(127, 29, 29, .34) !important;
        color: #fecaca !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-result::before {
        color: #facc15 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-result::after {
        background:
            radial-gradient(circle at 50% 42%, transparent 0 8px, rgba(127, 29, 29, .42) 9px 100%),
            linear-gradient(135deg, #3f1720, #27131b) !important;
        border-color: rgba(248, 113, 113, .42) !important;
        color: #fecaca !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-result strong,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-value {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-lookup-label {
        color: #94a3b8 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-screening-panel:not(.applicant-bmi-assessment-section),
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid::before,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(7),
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(8),
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-vitals-grid .applicant-condition-field:nth-child(9) {
        border-color: rgba(148, 163, 184, .28) !important;
        background: #111827 !important;
        background-image: none !important;
        color: #f8fafc !important;
        box-shadow: 0 12px 26px rgba(0, 0, 0, .22) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-screening-panel-title,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-field label,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-findings-label {
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-screening-panel-title {
        color: #facc15 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-input,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-textarea {
        border-color: rgba(148, 163, 184, .38) !important;
        background: #1e293b !important;
        background-image: none !important;
        color: #f8fafc !important;
        -webkit-text-fill-color: #f8fafc !important;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, .04) !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-input::placeholder,
    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-condition-textarea::placeholder {
        color: #94a3b8 !important;
        -webkit-text-fill-color: #94a3b8 !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-findings-option span {
        border-color: rgba(148, 163, 184, .38) !important;
        background: #1e293b !important;
        color: #f8fafc !important;
    }

    html[data-theme="dark"] #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .vital-status.is-muted {
        border-color: rgba(148, 163, 184, .30) !important;
        background: #1e293b !important;
        color: #cbd5e1 !important;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-actions {
        grid-template-columns: minmax(0, 1fr) repeat(2, minmax(150px, 252px));
        justify-content: end;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-cancel-btn {
        grid-column: 2;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-find-btn {
        grid-column: 3;
    }

    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-actions.has-draft-action {
        grid-template-columns: minmax(0, 1fr) repeat(3, minmax(118px, 170px)) !important;
    }

    @media (max-width: 768px) {
        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-actions,
        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-actions.has-draft-action {
            grid-template-columns: 1fr !important;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-cancel-btn,
        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-encode-workflow .applicant-ref-find-btn {
            grid-column: auto;
        }
    }

    @media (max-width: 560px) {
        .ocr-consultation-draft-row {
            grid-template-columns: 32px minmax(0, 1fr) auto;
        }
        .ocr-consultation-draft-time {
            display: none;
        }
    }

    /* Keep Walk-in dialogs readable on narrow screens and out of the floating menu's way. */
    @media (max-width: 760px) {
        .applicant-modal-backdrop {
            align-items: flex-start;
            overflow-y: auto;
            padding: 8px;
        }

        .applicant-modal-shell {
            width: 100% !important;
            max-width: 100%;
            max-height: calc(100dvh - 16px);
        }

        .applicant-modal-body {
            min-height: 0 !important;
            max-height: calc(100dvh - 96px);
            padding: 12px;
        }

        #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-modal-head,
        #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .applicant-modal-head {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: start;
            column-gap: 8px;
            row-gap: 6px;
        }

        #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-modal-head-main,
        #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .applicant-modal-head-main {
            grid-column: 1;
            grid-row: 1;
            width: auto;
            padding-right: 0;
        }

        #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-ref-head-actions,
        #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .applicant-ref-head-actions {
            display: contents;
        }

        #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-total-badge,
        #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .applicant-final-review-total-badge {
            position: static !important;
            grid-column: 1;
            grid-row: 2;
            justify-self: start;
            min-width: 0;
            min-height: 30px;
            max-width: 100%;
            padding: 6px 9px;
            font-size: 9px;
            letter-spacing: 0.04em;
            white-space: nowrap;
        }

        #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-final-review-total-badge strong,
        #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .applicant-final-review-total-badge strong {
            font-size: 12px;
        }

        #applicantRefModal .applicant-modal-shell.is-final-review-workflow .applicant-modal-close,
        #applicantRefModal .applicant-modal-shell.is-employee-drafts-workflow .applicant-modal-close {
            position: static !important;
            grid-column: 2;
            grid-row: 1;
            align-self: start;
            width: 34px !important;
            height: 34px !important;
            min-width: 34px !important;
            min-height: 34px !important;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-medical-condition-section.show {
            grid-template-columns: minmax(0, 1fr) !important;
            gap: 12px;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-review-source-grid {
            grid-template-columns: minmax(0, 1fr) !important;
            gap: 10px;
            min-width: 0;
            margin: 10px 0 12px;
        }

        #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-file-actions {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 8px;
            min-width: 0;
        }

        #applicantRefModal .applicant-modal-shell.is-employee-lookup .applicant-file-actions .applicant-file-action {
            min-width: 0;
            padding: 8px 6px;
            font-size: 11px;
            overflow-wrap: anywhere;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-lookup-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 10px;
            min-width: 0;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-lookup-value {
            min-width: 0;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-review-source-grid .applicant-lookup-card {
            min-width: 0;
            min-height: 0;
            padding: 12px;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .applicant-review-source-grid .applicant-lookup-card * {
            min-width: 0;
            overflow-wrap: anywhere;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .employee-physical-assessment-panel {
            width: 100%;
            min-width: 0;
            max-width: 100%;
            max-height: none;
            overflow: visible;
        }

        #applicantRefModal .applicant-modal-shell.has-lookup-result.is-employee-lookup .employee-physical-assessment-panel .applicant-screening-panel-title {
            position: static;
        }
    }

    .applicant-final-review-error-person {
        display: grid;
        gap: 4px;
        width: min(100%, 340px);
        margin: 14px auto 2px;
        padding: 12px 14px;
        border: 1px solid rgba(112, 19, 27, .18);
        border-radius: 10px;
        background: #fff8f8;
        text-align: left;
    }

    .applicant-final-review-error-person[hidden] {
        display: none;
    }

    .applicant-final-review-error-person > span {
        color: #64748b;
        font-size: 10px;
        font-weight: 900;
        letter-spacing: .06em;
        text-transform: uppercase;
    }

    .applicant-final-review-error-person > strong {
        margin: 0;
        color: #111827;
        font-size: 17px;
        line-height: 1.25;
        overflow-wrap: anywhere;
    }

    #applicantFinalReviewErrorOverlay.is-health-form-missing .clinic-error-card > p {
        margin-top: 10px;
        font-size: 12px;
        line-height: 1.5;
    }

    html[data-theme="dark"] .applicant-final-review-error-person {
        border-color: rgba(250, 204, 21, .28);
        background: #182334;
    }

    html[data-theme="dark"] .applicant-final-review-error-person > span {
        color: #cbd5e1;
    }

    html[data-theme="dark"] .applicant-final-review-error-person > strong {
        color: #f8fafc;
    }

    .patient-intake-entry-shell {
        max-width: 980px;
        margin: 20px auto;
    }

    .walkin-options-card {
        border-radius: 18px;
        border: none;
        margin-bottom: 20px;
    }

    .walkin-options-heading {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 18px;
        flex-wrap: wrap;
    }

    #applicantRefModal .applicant-modal-shell .applicant-modal-body.applicant-reference-body {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        min-height: 220px;
        gap: 18px;
    }

    .walkin-initially-hidden,
    #applicantRefModal .applicant-modal-shell.is-employee-lookup .employee-exam-line.walkin-initially-hidden,
    #applicantRefModal .applicant-modal-shell.has-lookup-result.is-final-review-workflow .applicant-vitals-grid .applicant-condition-field.walkin-initially-hidden {
        display: none;
    }

    .walkin-required-marker {
        color: #dc2626;
    }

    .walkin-optional-marker {
        color: #94a3b8;
    }

    .walkin-scan-contents {
        display: contents;
    }

    .walkin-scan-surface {
        position: relative;
    }

    .walkin-scan-verifying {
        margin-top: 10px;
        color: #8B0000;
        font-weight: bold;
        font-size: 12px;
    }

    #btnRunAiOcr.walkin-ocr-reading-button {
        background: linear-gradient(135deg, #1d4ed8, #2563eb 55%, #3b82f6);
        box-shadow: 0 12px 24px rgba(37,99,235,0.22);
    }

    .ocr-detected-heading {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 14px;
        margin-bottom: 16px;
        padding-bottom: 12px;
        border-bottom: 1px solid #e2e8f0;
    }

    .ocr-detected-heading-main {
        display: flex;
        align-items: flex-start;
        gap: 12px;
    }

    .ocr-detected-heading-icon {
        width: 42px;
        height: 42px;
        border-radius: 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg,#7f1d1d,#991b1b 58%,#b91c1c);
        color: #ffffff;
        box-shadow: 0 12px 24px rgba(127,29,29,0.18);
        flex-shrink: 0;
    }

    .ocr-detected-heading-glyph {
        width: 20px;
        height: 20px;
        stroke: currentColor;
        stroke-width: 1.9;
    }

    .ocr-detected-data-kicker {
        margin: 0;
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #8b0000;
    }

    .ocr-detected-description {
        margin: 4px 0 0;
        font-size: 12px;
        color: #64748b;
        line-height: 1.5;
    }

    .ocr-detected-result-badge {
        display: inline-flex;
        align-items: center;
        padding: 7px 10px;
        border-radius: 999px;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #047857;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .walkin-ocr-result-grid {
        display: grid;
        gap: 12px;
    }

    #applicantScanModal .ocr-result-row.ocr-detected-result-row {
        display: grid;
        grid-template-columns: 120px minmax(0,1fr);
        gap: 12px;
        align-items: center;
        padding: 12px 14px;
        border-radius: 14px;
        background: linear-gradient(180deg,#fdfefe,#f8fafc);
        border: 1px solid #e2e8f0;
    }

    #applicantScanModal .ocr-result-label.ocr-detected-result-label {
        margin: 0;
        color: #334155;
    }

    #applicantScanModal .form-control.ocr-detected-result-input {
        margin-bottom: 0;
        background: #ffffff;
        color: #0f172a;
        border: 1px solid #cbd5e1;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.95);
        font-weight: 700;
        cursor: default;
    }

    #ocrStatus.walkin-ocr-status-visible {
        display: block;
    }

    .walkin-ocr-meta-row {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .walkin-ocr-confirm-actions {
        margin-top: 14px;
    }

    .registration-hub.walkin-registration-card {
        border-radius: 16px;
        border: none;
        margin: 20px auto;
    }

    #dynamicHeader #headerTitle.walkin-mode-title {
        margin: 0;
        font-weight: 800;
        text-transform: uppercase;
        font-size: 1rem;
        letter-spacing: 1px;
    }

    .walkin-ocr-result-row {
        display: grid;
        grid-template-columns: 120px minmax(0, 1fr);
        gap: 12px;
        align-items: center;
    }

    .walkin-ocr-result-label {
        margin: 0;
    }

    .form-control.walkin-input-flush {
        margin-bottom: 0;
    }

    .walkin-manual-toggle {
        background: none;
        border: none;
        color: #8B0000;
        text-decoration: underline;
        cursor: pointer;
        font-weight: 600;
        font-size: 0.85rem;
    }

    .walkin-scan-navigation {
        border-top: 1px dashed #cbd5e1;
    }

    .walkin-scan-navigation-links {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
    }

    .walkin-back-intake-link {
        flex: 1 1 180px;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        color: #475569;
        font-weight: 700;
        font-size: 0.8rem;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        text-decoration: none;
    }

    .walkin-back-appointments-link {
        flex: 1 1 180px;
        background: #f8fafc;
        border: 1px solid #cbd5e1;
        color: #475569;
        font-weight: 600;
        font-size: 0.8rem;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        text-decoration: none;
    }

    .assisted-registration-status {
        margin-bottom: 10px;
    }

    .assisted-registration-id-label {
        font-size: 11px;
        font-weight: 700;
        color: #475569;
        text-transform: uppercase;
    }

    .assisted-registration-role-label {
        font-size: 11px;
        font-weight: 700;
        color: #475569;
    }

    .assisted-intake-shell > .assisted-panel > .assisted-panel-body > div.assisted-registration-note {
        background: #fff7ed;
        border: 1px dashed #fdba74;
        border-radius: 10px;
        padding: 12px 14px;
        margin-bottom: 10px;
    }

    .assisted-intake-shell .assisted-registration-note > strong.assisted-registration-note-title {
        display: block;
        font-size: 12px;
        color: #9a3412;
        margin-bottom: 4px;
    }

    .assisted-intake-shell .assisted-registration-note > p.assisted-registration-note-copy {
        margin: 0;
        font-size: 12px;
        color: #7c2d12;
        line-height: 1.5;
    }

    .walkin-notification {
        margin: 10px 0;
    }

    .assisted-registration-back-link {
        font-size: 12px;
        color: #64748b;
        text-decoration: none;
    }

    /* Match the compact, icon-led fields in Health Form Step 2. */
    #registerForm {
        --assisted-field-bg: linear-gradient(180deg, #fbfcfd 0%, #f4f6f8 100%);
        --assisted-field-border: rgba(148, 163, 184, 0.42);
        --assisted-field-text: #334155;
        --assisted-field-muted: #475569;
        --assisted-field-placeholder: #64748b;
        --assisted-field-focus: rgba(127, 29, 45, 0.68);
        --assisted-field-ring: rgba(127, 29, 45, 0.08);
        color-scheme: light;
    }

    html[data-theme="dark"] #registerForm {
        --assisted-field-bg: #1e293b;
        --assisted-field-border: rgba(148, 163, 184, 0.35);
        --assisted-field-text: #f8fafc;
        --assisted-field-muted: #cbd5e1;
        --assisted-field-placeholder: #94a3b8;
        --assisted-field-focus: #facc15;
        --assisted-field-ring: rgba(250, 204, 21, 0.12);
        color-scheme: dark;
    }

    #registerForm .assisted-field,
    #registerForm .assisted-pair-row {
        min-width: 0;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0;
        background: transparent !important;
        box-shadow: none !important;
    }

    #registerForm .assisted-pair-row {
        gap: 12px !important;
    }

    #registerForm .assisted-field > label {
        margin: 0 0 10px;
        color: var(--assisted-field-muted) !important;
        font-size: 0.72rem !important;
        font-weight: 700 !important;
        line-height: 1.4;
        letter-spacing: 0;
    }

    #registerForm .assisted-field-control,
    #registerForm .assisted-field :is(.assisted-role-display, .assisted-gender-display) {
        display: flex;
        align-items: stretch;
        width: 100%;
        height: 42px;
        min-height: 42px;
        border: 1px solid var(--assisted-field-border) !important;
        border-radius: 6px;
        background: var(--assisted-field-bg) !important;
        box-shadow: none;
        color: var(--assisted-field-text) !important;
        font-size: 0.84rem;
        font-weight: 750;
        transition: border-color .18s ease, box-shadow .18s ease;
    }

    #registerForm .assisted-field-control {
        overflow: hidden;
    }

    #registerForm .assisted-field-icon {
        display: grid;
        place-items: center;
        flex: 0 0 46px;
        width: 46px;
        margin-right: 12px;
        border-right: 1px solid var(--assisted-field-border);
        color: var(--assisted-field-muted);
        pointer-events: none;
    }

    #registerForm .assisted-field-icon svg {
        width: 18px;
        height: 18px;
    }

    #registerForm .assisted-field-control .assisted-field-input {
        flex: 1;
        min-width: 0;
        width: 100%;
        height: 40px;
        min-height: 40px;
        margin: 0;
        padding: 9px 12px;
        border: 0 !important;
        border-radius: 0 !important;
        outline: none;
        background: transparent !important;
        box-shadow: none !important;
        color: var(--assisted-field-text) !important;
        font-size: 0.84rem;
        font-weight: 750;
        transform: none;
    }

    #registerForm .assisted-field-input::placeholder {
        color: var(--assisted-field-placeholder) !important;
        font-weight: 500;
        opacity: 1;
    }

    #registerForm :is(.assisted-role-wrap, .assisted-gender-wrap) > .assisted-field-icon {
        position: absolute;
        inset: 1px auto 1px 1px;
        z-index: 1;
        margin-right: 0;
    }

    #registerForm .assisted-field :is(.assisted-role-display, .assisted-gender-display) {
        display: block;
        padding: 9px 46px 9px 70px;
        overflow: hidden;
        line-height: 22px;
        white-space: nowrap;
        text-overflow: ellipsis;
    }

    #registerForm :is(.assisted-role-wrap, .assisted-gender-wrap)::before {
        display: none;
    }

    #registerForm :is(.assisted-role-wrap, .assisted-gender-wrap)::after {
        width: 8px;
        height: 8px;
        border-color: var(--assisted-field-muted);
    }

    #registerForm .assisted-field-control:focus-within,
    #registerForm .assisted-field :is(.assisted-role-display, .assisted-gender-display):is(:focus-visible, .is-open) {
        border-color: var(--assisted-field-focus) !important;
        outline: none;
        box-shadow: 0 0 0 3px var(--assisted-field-ring);
    }

    #registerForm .assisted-intake-shell > .assisted-panel {
        background: #ffffff;
    }

    html[data-theme="dark"] #registerForm .assisted-intake-shell > .assisted-panel {
        background: #121212;
    }

    #registerForm :is(.assisted-role-menu, .assisted-gender-menu) {
        gap: 4px;
        padding: 6px;
        border-radius: 10px;
    }

    #registerForm :is(.assisted-role-option, .assisted-gender-option) {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        min-height: 38px;
        padding: 9px 12px;
        border-radius: 8px;
        box-shadow: none;
        transform: none;
        transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
    }

    #registerForm :is(.assisted-role-option, .assisted-gender-option)::after {
        content: "";
        position: absolute;
        z-index: -1;
        top: -40%;
        bottom: -40%;
        left: -135%;
        width: 34%;
        opacity: 0;
        background: linear-gradient(105deg, rgba(255, 255, 255, 0) 0%, rgba(255, 248, 196, 0.78) 48%, rgba(255, 255, 255, 0) 100%);
        transform: translateX(0) skewX(-18deg);
        pointer-events: none;
    }

    #registerForm :is(.assisted-role-option, .assisted-gender-option):is(:hover, :focus-visible, .is-selected) {
        border-color: #facc15 !important;
        background: #facc15 !important;
        color: #70131B !important;
        outline: none;
        box-shadow: 0 8px 18px rgba(250, 204, 21, 0.18);
        transform: none;
    }

    #registerForm :is(.assisted-role-option, .assisted-gender-option):is(:hover, :focus-visible)::after {
        animation: assistedDropdownSweep 0.85s ease both;
    }

    @keyframes assistedDropdownSweep {
        0% {
            opacity: 0;
            transform: translateX(0) skewX(-18deg);
        }
        18%,
        72% {
            opacity: 0.72;
        }
        100% {
            opacity: 0;
            transform: translateX(820%) skewX(-18deg);
        }
    }

    @media (prefers-reduced-motion: reduce) {
        #registerForm :is(.assisted-role-option, .assisted-gender-option)::after {
            animation: none !important;
        }
    }

    #registerForm .assisted-hero-copy p {
        font-size: 0.8125rem;
        line-height: 1.5;
    }

    .walkin-lookup-failure {
        color: #991b1b;
        font-size: 12px;
        font-weight: 700;
        background: #fff1f2;
        padding: 10px 12px;
        border-radius: 10px;
        border: 1px solid #fecdd3;
        margin-bottom: 12px;
    }

    .walkin-registration-failure {
        color: #991b1b;
        font-size: 12px;
        font-weight: bold;
        background: #fee2e2;
        padding: 10px;
        border-radius: 8px;
        border: 1px solid #fecaca;
    }

    .applicant-reference-toggle {
        max-width: 360px;
    }

    .walkin-field-error {
        color: #dc2626;
    }

    .walkin-assisted-container {
        max-width: 1180px;
        margin: 20px auto;
        padding: 0;
        background: transparent;
        box-shadow: none;
        border: none;
    }

    .walkin-scan-card {
        border-radius: 15px;
        border: none;
        max-width: 550px;
        margin: 20px auto;
    }

    /* Keep the lookup header fixed while the record content scrolls independently. */
    #applicantRefModal .applicant-modal-shell {
        display: flex;
        flex-direction: column;
        min-height: 0;
        max-height: calc(100dvh - 40px);
    }

    #applicantRefModal .applicant-modal-head {
        flex: 0 0 auto;
    }

    #applicantRefModal .applicant-modal-body.applicant-reference-body {
        flex: 1 1 auto;
        min-height: 0;
        max-height: none;
        overflow-y: auto;
        overscroll-behavior: contain;
        align-items: stretch;
        justify-content: flex-start;
        scroll-padding-top: 16px;
    }

    #applicantRefModal .applicant-modal-body.applicant-reference-body > * {
        flex: 0 0 auto;
    }

    #applicantRefModal .applicant-reference-verification {
        margin-top: 2px;
    }

    @media (max-width: 760px) {
        #applicantRefModal .applicant-modal-shell {
            max-height: calc(100dvh - 16px);
        }

        #applicantRefModal .applicant-modal-body.applicant-reference-body {
            padding: 12px;
        }
    }

</style>
@endpush

@section('content')
@php
    $role = \App\Models\User::normalizeRole(optional(auth()->user())->user_role ?? '');
    $isStudentAssistant = optional(auth()->user())->isStudentAssistant();
    $basePrefix = $role === \App\Models\User::ROLE_ADMIN ? '/assistant' : '/admin';
    $canViewWalkin = optional(auth()->user())->canAccessPermission('walkin.view') ?? false;
    $canScanId = optional(auth()->user())->canAccessPermission('walkin.scan_id') ?? false;
    $canRegisterPatient = optional(auth()->user())->canAccessPermission('walkin.register_patient') ?? false;
    $canEncodeAssessment = optional(auth()->user())->canAccessPermission('walkin.encode_assessment') ?? false;
    $canReviewFinalSubmission = optional(auth()->user())->canAccessPermission('walkin.review_submission') ?? false;
    $canReferenceLookup = optional(auth()->user())->canAccessPermission('walkin.reference_lookup') ?? false;
    $canEditInformation = optional(auth()->user())->canAccessPermission('walkin.edit_information') ?? false;
    $canViewEmployeeRecords = optional(auth()->user())->canAccessPermission('walkin.employee_view') ?? false;
    $canLookupEmployeeRecords = optional(auth()->user())->canAccessPermission('walkin.employee_lookup') ?? false;
    $canApproveFinalReview = optional(auth()->user())->canAccessPermission('walkin.final_review') ?? false;
    $canPrepareMedicalCertificate = optional(auth()->user())->canAccessPermission('walkin.prepare_medical_certificate') ?? false;
    $currentMode = in_array($mode ?? '', ['scan', 'assisted', 'registration', 'applicant'], true) ? $mode : '';
    $idpBaseUrl = rtrim((string) config('services.idp.base_url', ''), '/');
    $idpClientId = trim((string) config('services.idp.client_id', ''));
    $portalRegisterUrl = ($idpBaseUrl !== '' && $idpClientId !== '')
        ? $idpBaseUrl . '/login?' . http_build_query(['client_id' => $idpClientId])
        : route('login');
    $idpRegistrationLink = 'https://identity-provider.isaxbsit2027.com/register?client_id=7112646b-c785-4306-b00f-87d29ad54fb2';
@endphp

<div class="patient-intake-entry-shell">
    @if($currentMode === '')
    <div class="card p-4 shadow-sm walkin-strip-card walkin-options-card">
        <div class="walkin-options-heading">
            <div>
                <p class="intake-heading-kicker">Patient Intake</p>
                <h2 class="intake-heading-title">Choose how you want to begin the clinic intake flow</h2>
            </div>
        </div>

        <div class="intake-options-grid">
            @if($canScanId)
            <a href="#" class="intake-option-link" id="openScanLookupModal">
                <div class="intake-option-card intake-option-scan {{ $currentMode === 'scan' ? 'is-active' : '' }}">
                    <span class="intake-option-chip" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5V6A1.5 1.5 0 0 1 6 4.5h1.5m10.5 3V6A1.5 1.5 0 0 0 16.5 4.5H15m3 12V18a1.5 1.5 0 0 1-1.5 1.5H15m-9-3V18A1.5 1.5 0 0 0 7.5 19.5H9" />
                        </svg>
                    </span>
                    <span class="intake-option-icon-wrap" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 7.5A1.5 1.5 0 0 1 4.5 6h15A1.5 1.5 0 0 1 21 7.5v9A1.5 1.5 0 0 1 19.5 18h-15A1.5 1.5 0 0 1 3 16.5v-9Zm3 3h12m-12 3h7.5" />
                        </svg>
                    </span>
                    <h3 class="intake-option-title">Consultation</h3>
                    <p class="intake-option-copy">Scan or manually enter an ID to open an existing patient record for consultation.</p>
                </div>
            </a>
            @endif

            @if($canRegisterPatient)
            <a href="{{ url()->current() }}?mode=assisted" class="intake-option-link">
                <div class="intake-option-card intake-option-assisted {{ $currentMode === 'assisted' ? 'is-active' : '' }}">
                    <span class="intake-option-chip" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                        </svg>
                    </span>
                    <span class="intake-option-icon-wrap" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.983 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.072M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.552-.645-6.46-1.766l-.084-.049a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                        </svg>
                    </span>
                    <h3 class="intake-option-title">Assisted Intake</h3>
                    <p class="intake-option-copy">Let clinic staff capture the patient record on their behalf when illness or urgency makes self-registration impractical.</p>
                </div>
            </a>
            @endif

            @if($canEncodeAssessment || $canReviewFinalSubmission || $canReferenceLookup)
                {{-- Applicants card — opens the reference number modal --}}
                <a href="#" class="intake-option-link" id="openApplicantRefModal">
                    <div class="intake-option-card intake-option-applicant {{ $currentMode === 'applicant' ? 'is-active' : '' }}">
                        <span class="intake-option-chip" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m6-6H6" />
                            </svg>
                        </span>
                        <span class="intake-option-icon-wrap" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z" />
                            </svg>
                        </span>
                        <h3 class="intake-option-title">Applicants Assessment</h3>
                        <p class="intake-option-copy">Encode applicant assessments or review records for medical clearance.</p>
                    </div>
                </a>
            @endif

            @if($canViewEmployeeRecords && $canLookupEmployeeRecords)
            <a href="#" class="intake-option-link" id="openClinicRefModal">
                <div class="intake-option-card intake-option-applicant">
                    <span class="intake-option-chip" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m6-6H6" />
                        </svg>
                    </span>
                    <span class="intake-option-icon-wrap" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 6.75h15m-15 5.25h15m-15 5.25h9" />
                        </svg>
                    </span>
                    <h3 class="intake-option-title">Medical Certificate Issuance</h3>
                    <p class="intake-option-copy">Look up employee, student, or dependent records to prepare medical certificates.</p>
                </div>
            </a>
            @endif

        </div>
    </div>

    {{-- Applicants Modal: Reference Number Lookup --}}
    <div class="applicant-modal-backdrop" id="applicantRefModal">
        <div class="applicant-modal-shell">
            <div class="applicant-modal-head">
                <div class="applicant-modal-head-main">
                    <div class="applicant-modal-head-badge" id="lookupModalBadge">AP</div>
                    <div class="applicant-modal-head-copy">
                        <h3 id="lookupModalTitle">Applicant Assessment & Clearance</h3>
                        <p id="lookupModalSubtitle">Look up applicants by reference number to encode assessments or review records for medical clearance.</p>
                    </div>
                </div>
                <div class="applicant-ref-head-actions">
                    <div class="applicant-final-review-total-badge" id="applicantFinalReviewTotalBadge">
                        <span>Total Applicants</span>
                        <strong id="applicantFinalReviewTotalCount">{{ $finalReviewApplicants->count() }}</strong>
                    </div>
                    <div class="applicant-final-review-total-badge employee-drafts-total-badge" id="employeeDraftTotalBadge">
                        <span>Total Drafts</span>
                        <strong id="employeeDraftTotalCount">{{ $employeeDrafts->count() }}</strong>
                    </div>
                    <button type="button" class="applicant-modal-close" id="closeApplicantRefModal" aria-label="Close modal">
                        <x-outline-icon name="x-mark" />
                    </button>
                </div>
            </div>

            <div class="applicant-modal-body applicant-reference-body">
                <div class="applicant-ref-mode" id="applicantRefDefault">
                    <div class="applicant-ref-copy">
                        <p class="applicant-ref-kicker">Proceed</p>
                        <h4 id="lookupModalEntryTitle">Applicant Workflow</h4>
                        <p class="applicant-ref-copy-subtitle" id="lookupModalEntrySubtitle">Choose an action to process or manage an applicant's record.</p>
                    </div>

                    <div class="applicant-workflow-grid" id="applicantWorkflowChoices">
                        @if($canEncodeAssessment)
                        <button type="button" class="applicant-workflow-card" id="btnStartApplicantEncoding">
                            <span class="applicant-workflow-icon"><x-outline-icon name="pencil-square" /></span>
                            <span class="applicant-workflow-copy">
                                <strong>Encode Assessment</strong>
                                <small>Create or update the applicant's assessment information.</small>
                            </span>
                            <span class="applicant-workflow-arrow"><x-outline-icon name="arrow-long-right" /></span>
                        </button>
                        @endif
                        @if($canReviewFinalSubmission)
                        <button type="button" class="applicant-workflow-card" id="btnStartApplicantFinalReview">
                            <span class="applicant-workflow-icon"><x-outline-icon name="document-check" /></span>
                            <span class="applicant-workflow-copy">
                                <strong>Applicants Final Review</strong>
                                <small>Review completed assessments for approval and finalization.</small>
                            </span>
                            <span class="applicant-workflow-arrow"><x-outline-icon name="arrow-long-right" /></span>
                        </button>
                        @endif
                        @if($canReferenceLookup)
                        <button type="button" class="applicant-workflow-card" id="btnStartApplicantReferenceLookup">
                            <span class="applicant-workflow-icon"><x-outline-icon name="magnifying-glass" /></span>
                            <span class="applicant-workflow-copy">
                                <strong>Reference Lookup</strong>
                                <small>Find an applicant using their reference number.</small>
                            </span>
                            <span class="applicant-workflow-arrow"><x-outline-icon name="arrow-long-right" /></span>
                        </button>
                        @endif
                    </div>

                    <div class="applicant-workflow-grid employee-management-grid walkin-initially-hidden" id="employeeManagementChoices">
                        <button type="button" class="applicant-workflow-card" id="btnStartEmployeeIdLookup">
                            <span class="applicant-workflow-icon"><x-outline-icon name="magnifying-glass" /></span>
                            <span class="applicant-workflow-copy">
                                <strong>ID Lookup</strong>
                                <small>Find an existing record using an employee or student ID.</small>
                            </span>
                            <span class="applicant-workflow-arrow"><x-outline-icon name="arrow-long-right" /></span>
                        </button>
                        <button type="button" class="applicant-workflow-card" id="btnStartEmployeeDrafts">
                            <span class="applicant-workflow-icon"><x-outline-icon name="document-clock" /></span>
                            <span class="applicant-workflow-copy">
                                <strong>Saved Drafts</strong>
                                <small>View and resume unfinished employee, student, guest, or dependent forms.</small>
                            </span>
                            <span class="applicant-workflow-arrow"><x-outline-icon name="arrow-long-right" /></span>
                        </button>
                    </div>

                    <button type="button" id="btnShowApplicantRefInput" class="applicant-ref-toggle-btn applicant-reference-toggle walkin-initially-hidden">
                        <x-outline-icon name="magnifying-glass" />
                        <span id="lookupModalEntryButtonText">Input Reference Number</span>
                    </button>

                    <div class="applicant-final-review-list" id="applicantFinalReviewList">
                        <div class="applicant-final-review-toolbar">
                            <label class="applicant-final-review-search-wrap" for="applicantFinalReviewSearch">
                                <x-outline-icon name="magnifying-glass" />
                                <input type="search" class="applicant-final-review-search" id="applicantFinalReviewSearch" placeholder="Search by name, email, or reference number">
                            </label>
                            <button type="button" class="applicant-final-review-btn applicant-final-review-refresh-btn" id="btnRefreshFinalReviewList" aria-label="Refresh final review list" title="Refresh final review list">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
                                    <path d="M16 4C10.886719 4 6.617188 7.160156 4.875 11.625L6.71875 12.375C8.175781 8.640625 11.710938 6 16 6C19.242188 6 22.132813 7.589844 23.9375 10H20V12H27V5H25V8.09375C22.808594 5.582031 19.570313 4 16 4ZM25.28125 19.625C23.824219 23.359375 20.289063 26 16 26C12.722656 26 9.84375 24.386719 8.03125 22H12V20H5V27H7V23.90625C9.1875 26.386719 12.394531 28 16 28C21.113281 28 25.382813 24.839844 27.125 20.375Z"></path>
                                </svg>
                            </button>
                        </div>
                        <div id="applicantFinalReviewRows">
                            @forelse($finalReviewApplicants as $reviewApplicant)
                                @php
                                    $reviewUser = $reviewApplicant->user;
                                    $reviewName = $reviewUser?->name
                                        ?: trim(implode(' ', array_filter([
                                            $reviewUser?->first_name,
                                            $reviewUser?->middle_name,
                                            $reviewUser?->last_name,
                                        ])))
                                        ?: 'Applicant';
                                    $reviewRef = $reviewApplicant->reference_number ?: 'N/A';
                                    $reviewPhotoUrl = filled($reviewApplicant->student_photo)
                                        ? route('walkin.document', ['healthProfile' => $reviewApplicant->id, 'document' => 'student_photo'])
                                        : '';
                                    $reviewNameParts = collect(preg_split('/\s+/', trim($reviewName)) ?: [])->filter()->values();
                                    $reviewInitials = strtoupper(
                                        ($reviewNameParts->first() ? mb_substr($reviewNameParts->first(), 0, 1) : 'A')
                                        . ($reviewNameParts->count() > 1 ? mb_substr($reviewNameParts->last(), 0, 1) : 'P')
                                    );
                                @endphp
                                <article class="applicant-final-review-card" data-final-review-row data-search="{{ strtolower($reviewName . ' ' . ($reviewUser?->email ?? '') . ' ' . $reviewRef) }}">
                                    <div class="applicant-final-review-person">
                                        <span class="applicant-final-review-avatar">
                                            @if($reviewPhotoUrl)
                                                <img src="{{ $reviewPhotoUrl }}" alt="{{ $reviewName }} 2x2 photo">
                                            @else
                                                {{ $reviewInitials }}
                                            @endif
                                        </span>
                                        <div>
                                            <small>Applicant</small>
                                            <strong>{{ $reviewName }}</strong>
                                            <span>{{ $reviewUser?->email ?? 'N/A' }}</span>
                                        </div>
                                    </div>
                                    <div>
                                        <small>Reference Number</small>
                                        <strong class="applicant-final-review-reference-badge">{{ $reviewRef }}</strong>
                                    </div>
                                    <button type="button" class="applicant-final-review-btn" data-final-review-reference="{{ $reviewRef }}"><span>Review</span></button>
                                </article>
                            @empty
                                <div class="applicant-documents-empty">No encoded applicants are ready for final review.</div>
                            @endforelse
                        </div>
                        <div class="applicant-final-review-empty" id="applicantFinalReviewEmpty">No encoded applicant matches your search.</div>
                        <div class="applicant-final-review-pagination" id="applicantFinalReviewPagination">
                            <span class="applicant-final-review-pagination-summary">Encoded applicants</span>
                            <span class="applicant-final-review-pagination-controls">
                                <button type="button" class="applicant-final-review-page-btn" id="applicantFinalReviewPrev" aria-label="Previous page">&larr;</button>
                                <span class="applicant-final-review-page-label" id="applicantFinalReviewPageLabel">1</span>
                                <button type="button" class="applicant-final-review-page-btn" id="applicantFinalReviewNext" aria-label="Next page">&rarr;</button>
                            </span>
                            <select class="applicant-final-review-per-page" id="applicantFinalReviewPerPage" aria-label="Final review applicants per page">
                                <option value="5">5 per page</option>
                                <option value="10">10 per page</option>
                                <option value="15">15 per page</option>
                                <option value="20">20 per page</option>
                                <option value="all">Show all</option>
                            </select>
                        </div>
                    </div>

                    <div class="applicant-final-review-list employee-draft-list" id="employeeDraftList">
                        <div class="employee-draft-back-row">
                            <button type="button" class="applicant-final-review-back is-visible" id="btnBackToEmployeeManagement">&larr; Back to Record Management</button>
                        </div>
                        <div class="applicant-final-review-toolbar">
                            <label class="applicant-final-review-search-wrap" for="employeeDraftSearch">
                                <x-outline-icon name="magnifying-glass" />
                                <input type="search" class="applicant-final-review-search" id="employeeDraftSearch" placeholder="Search by name or employee number">
                            </label>
                            <button type="button" class="applicant-final-review-btn applicant-final-review-refresh-btn" id="btnRefreshEmployeeDrafts" aria-label="Refresh employee drafts" title="Refresh employee drafts">
                                <x-outline-icon name="arrow-path-refresh" />
                            </button>
                        </div>
                        <div id="employeeDraftRows">
                            @forelse($employeeDrafts as $employeeDraft)
                                @php
                                    $draftName = trim((string) ($employeeDraft->name ?: trim(implode(' ', array_filter([
                                        $employeeDraft->first_name,
                                        $employeeDraft->middle_name,
                                        $employeeDraft->last_name,
                                        $employeeDraft->suffix_name,
                                    ])))));
                                    $draftName = $draftName !== '' ? $draftName : ($employeeDraft->user?->name ?: 'Employee');
                                    $draftReference = trim((string) ($employeeDraft->employee_number ?: $employeeDraft->user?->employee_number ?: $employeeDraft->id));
                                    $draftSearch = strtolower(trim($draftName . ' ' . ($employeeDraft->user?->email ?? '') . ' ' . $draftReference));
                                    $draftPhotoUrl = $employeeDraft->draft_photo_url ?: '';
                                @endphp
                                <article class="applicant-final-review-card employee-draft-card" data-employee-draft-row data-search="{{ $draftSearch }}">
                                    <div class="applicant-final-review-person">
                                        <span class="applicant-final-review-avatar">
                                            @if($draftPhotoUrl)
                                                <img src="{{ $draftPhotoUrl }}" alt="{{ $draftName }} 2x2 photo">
                                            @else
                                                {{ strtoupper(mb_substr($draftName, 0, 1) . (str_contains($draftName, ' ') ? mb_substr(strrchr($draftName, ' '), 1, 1) : '')) }}
                                            @endif
                                        </span>
                                        <div>
                                            <small>{{ $employeeDraft->draft_record_type ?: 'Faculty' }}</small>
                                            <strong>{{ $draftName }}</strong>
                                            <span>{{ $employeeDraft->user?->email ?? 'Local employee record' }}</span>
                                        </div>
                                    </div>
                                    <div>
                                        <small>ID Number</small>
                                        <strong class="employee-draft-id">{{ $draftReference }}</strong>
                                        <span>{{ $employeeDraft->draft_display_category ?: 'Employee Health Form' }} - {{ optional($employeeDraft->updated_at)->format('M d, Y g:i A') }}</span>
                                    </div>
                                    <button type="button" class="applicant-final-review-btn employee-draft-resume-btn" data-employee-draft-reference="{{ $draftReference }}">
                                        <x-outline-icon name="pencil-square-resume" />
                                        <span>Resume</span>
                                    </button>
                                </article>
                            @empty
                                <div class="applicant-documents-empty" id="employeeDraftNoRecords">No employee drafts found.</div>
                            @endforelse
                        </div>
                        <div class="applicant-final-review-empty" id="employeeDraftEmpty">No employee draft matches your search.</div>
                    </div>
                </div>

                <div class="applicant-ref-panel" id="applicantRefEntry">
                    <div class="applicant-final-review-action-row" id="applicantFinalReviewActionRow">
                        <button type="button" class="applicant-final-review-back" id="btnBackToFinalReviewList">&larr; Back</button>
                        <span class="applicant-final-review-action-separator" aria-hidden="true"></span>
                    </div>
                    <div class="applicant-ref-lookup-row">
                    <div class="applicant-ref-instruction">
                        <span class="applicant-ref-help-copy" id="lookupModalHelpCopy">Find the reference number in the <strong>Admission System</strong> under the applicant's profile or registration form.</span>
                    </div>
                    <div class="applicant-ref-field">
                        <label for="applicantRefInput" id="lookupModalFieldLabel">Reference Number</label>
                        <input type="text" id="applicantRefInput" class="applicant-ref-input" placeholder="Enter reference number">
                    </div>
                    </div>

                    <section class="applicant-reference-verification" id="applicantReferenceVerification" aria-live="polite" hidden>
                        <div class="applicant-reference-verification-person">
                            <span class="applicant-reference-verification-avatar" id="applicantReferenceVerificationAvatar" aria-hidden="true">
                                <span id="applicantReferenceVerificationInitials">AP</span>
                                <img id="applicantReferenceVerificationPhoto" alt="" hidden>
                            </span>
                            <div class="applicant-reference-verification-person-copy">
                                <strong id="applicantReferenceVerificationName">Applicant Name</strong>
                                <span class="certificate-request-identity" id="certificateRequestIdentity" hidden></span>
                                <div class="applicant-reference-verification-badges">
                                    <span class="applicant-reference-record-found">
                                        <x-outline-icon name="check" />
                                        Record Found
                                    </span>
                                    <span class="applicant-reference-status-badge" id="applicantReferenceVerificationApplicantStatus" title="Applicant health record status">Awaiting Uploads</span>
                                    <span class="applicant-reference-type-badge" id="applicantReferenceVerificationApplicantType" title="Applicant type">Applicant</span>
                                </div>
                            </div>
                        </div>

                        <div class="applicant-reference-verification-grid">
                            <div class="applicant-reference-verification-item">
                                <span class="applicant-reference-verification-item-icon"><x-outline-icon name="document-text" /></span>
                                <span class="applicant-reference-verification-item-copy">
                                    <small>Reference Number</small>
                                    <strong id="applicantReferenceVerificationRef">-</strong>
                                </span>
                            </div>
                            <div class="applicant-reference-verification-item">
                                <span class="applicant-reference-verification-item-icon"><x-outline-icon name="academic-cap" /></span>
                                <span class="applicant-reference-verification-item-copy">
                                    <small id="applicantReferenceVerificationCourseLabel">Course</small>
                                    <strong id="applicantReferenceVerificationCourse">N/A</strong>
                                </span>
                            </div>
                            <div class="applicant-reference-verification-item">
                                <span class="applicant-reference-verification-item-icon"><x-outline-icon name="envelope" /></span>
                                <span class="applicant-reference-verification-item-copy">
                                    <small>Email Address</small>
                                    <strong id="applicantReferenceVerificationEmail">N/A</strong>
                                </span>
                            </div>
                            <div class="applicant-reference-verification-item applicant-reference-health-form-item">
                                <span class="applicant-reference-verification-item-icon reference-form-icon" id="referenceFormDocumentIcon"><x-outline-icon name="medical-clearance-issued" /></span>
                                <span class="applicant-reference-verification-item-icon reference-form-icon" id="referenceFormApprovedIcon" hidden><x-outline-icon name="check" /></span>
                                <span class="applicant-reference-verification-item-copy">
                                    <small>Health Information Form</small>
                                    <strong class="applicant-reference-form-status" id="applicantReferenceVerificationFormStatus">Not Yet Submitted</strong>
                                    <span id="applicantReferenceVerificationApprovedAt" hidden></span>
                                </span>
                            </div>
                        </div>

                        <div class="applicant-reference-verification-grid certificate-request-grid" id="certificateRequestSummary" hidden>
                            <div class="applicant-reference-verification-item">
                                <span class="applicant-reference-verification-item-icon"><x-outline-icon name="document-text" /></span>
                                <span class="applicant-reference-verification-item-copy">
                                    <small>Certificate Type</small>
                                    <strong id="certificateRequestType">-</strong>
                                </span>
                            </div>
                            <div class="applicant-reference-verification-item">
                                <span class="applicant-reference-verification-item-icon"><x-outline-icon name="academic-cap" /></span>
                                <span class="applicant-reference-verification-item-copy">
                                    <small>Health Form Category</small>
                                    <strong id="certificateRequestCategory">-</strong>
                                </span>
                            </div>
                            <div class="applicant-reference-verification-item">
                                <span class="applicant-reference-verification-item-icon"><x-outline-icon name="check" /></span>
                                <span class="applicant-reference-verification-item-copy">
                                    <small>Previous Record</small>
                                    <strong class="applicant-reference-form-status is-ready">Approved</strong>
                                    <span class="certificate-request-date" id="certificateRequestPreviousDate"></span>
                                </span>
                            </div>
                            <div class="applicant-reference-verification-item">
                                <span class="applicant-reference-verification-item-icon"><x-outline-icon name="medical-clearance-issued" /></span>
                                <span class="applicant-reference-verification-item-copy">
                                    <small>New Request</small>
                                    <strong>Pending Review</strong>
                                </span>
                            </div>
                        </div>

                        <p class="applicant-reference-form-warning" id="applicantReferenceVerificationWarning" role="status" hidden>
                            The Health Information Form has not been submitted yet. Lookup is available, but review and approval are unavailable until the form is submitted.
                        </p>

                        <div id="clinicLookupApprovedSlot"></div>
                        <div class="applicant-reference-verification-actions">
                            <button type="button" id="btnCancelApplicantVerification">Cancel</button>
                            <button type="button" class="applicant-reference-continue" id="btnContinueApplicantVerification">
                                Continue
                                <x-outline-icon name="arrow-long-right" />
                            </button>
                        </div>
                    </section>

                    <div class="applicant-approved-result" id="applicantAlreadyApprovedResult" aria-live="polite">
                        <span class="applicant-approved-result-icon" aria-hidden="true"><x-outline-icon name="check" /></span>
                        <div class="applicant-approved-result-copy">
                            <strong>Approved</strong>
                            <p id="applicantAlreadyApprovedMessage">This applicant's health profile has already been cleared by the clinic. No further assessment is required.</p>
                            <div class="applicant-approved-result-meta">
                                <x-outline-icon name="calendar-days" />
                                <span id="applicantAlreadyApprovedMeta">Approved at: -</span>
                            </div>
                            @include('admin.partials.medical-clearance-panel', ['clearanceDocumentsOnly' => true])
                            @include('admin.partials.approved-clearance-review')
                        </div>
                    </div>

                    <div class="applicant-approved-close-row" id="applicantAlreadyApprovedCloseRow">
                        <button type="button" class="applicant-approved-close-btn" id="closeApplicantAlreadyApprovedResult">Close</button>
                    </div>

                    <div class="applicant-file-actions" id="applicantFileActions">
                        @if($canEditInformation)
                            <button type="button" id="btnViewApplicantInformation" class="applicant-documents-trigger applicant-file-action">
                                <x-outline-icon name="user-circle" />
                                <span data-information-button-label>Personal Information</span>
                            </button>
                        @endif
                        <button type="button" id="btnViewMedicalCondition" class="applicant-documents-trigger applicant-file-action">
                            <x-outline-icon name="clipboard-document-list" />
                            <span data-condition-button-label>Medical Condition</span>
                        </button>
                        <button type="button" id="btnViewApplicantDocuments" class="applicant-documents-trigger applicant-file-action">
                            <x-outline-icon name="document-text" />
                            <span>Uploaded Documents</span>
                            <span class="applicant-documents-count" id="applicantDocumentsCount">0</span>
                        </button>
                        <div class="applicant-pending-history-wrap" id="applicantPendingHistoryWrap">
                            <button type="button" id="btnViewPendingHistory" class="applicant-documents-trigger applicant-file-action">
                                <x-outline-icon name="clipboard-document-list" />
                                <span>Pending History</span>
                            </button>
                            <div class="applicant-pending-history-bubble" id="applicantPendingHistoryBubble" role="status">
                                <div>
                                    <span>Pending Reason</span>
                                    <strong id="applicantPendingHistoryReason">-</strong>
                                </div>
                                <div>
                                    <span>Other Pending Reason</span>
                                    <strong id="applicantPendingHistoryOther">-</strong>
                                </div>
                            </div>
                        </div>
                        <button type="button" id="btnViewSavedAssessment" class="applicant-documents-trigger applicant-file-action">
                            <x-outline-icon name="clipboard-document-list" />
                            <span>View Saved Review</span>
                        </button>
                    </div>

                    <div id="applicantRefStatus" class="ocr-status" hidden></div>

                    <div id="applicantFoundCard" class="applicant-ref-result" data-initials="AP">
                        <div class="applicant-found-copy">
                            Full Name
                            <strong id="applicantFoundName"></strong>
                        </div>
                        <span id="applicantConditionBadge" class="applicant-condition-badge">Condition: No Medical Condition</span>
                    </div>

                    <div id="applicantLookupDetails" class="applicant-lookup-details">
                        <div class="applicant-lookup-grid">
                            <div class="applicant-lookup-item">
                                <div class="applicant-lookup-card">
                                    <div class="applicant-lookup-icon">
                                        RN
                                    </div>
                                    <div class="applicant-lookup-content">
                                        <p class="applicant-lookup-label">Reference Number</p>
                                        <div class="applicant-reference-value-row">
                                            <p class="applicant-lookup-value" id="applicantLookupRef">-</p>
                                            <button type="button" class="applicant-reference-copy" id="copyApplicantReference" aria-label="Copy reference number" title="Copy reference number">
                                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                                    <rect x="9" y="9" width="11" height="11" rx="2"></rect>
                                                    <path d="M15 9V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h3"></path>
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="applicant-lookup-item">
                                <div class="applicant-lookup-card">
                                    <div class="applicant-lookup-icon">
                                        ST
                                    </div>
                                    <div class="applicant-lookup-content">
                                        <p class="applicant-lookup-label">Status</p>
                                        <p class="applicant-lookup-value" id="applicantLookupStatus">-</p>
                                    </div>
                                </div>
                            </div>

                            <div class="applicant-lookup-item">
                                <div class="applicant-lookup-card">
                                    <div class="applicant-lookup-icon">
                                        DOB
                                    </div>
                                    <div class="applicant-lookup-content">
                                        <p class="applicant-lookup-label">Date of Birth</p>
                                        <p class="applicant-lookup-value" id="applicantLookupDob">-</p>
                                    </div>
                                </div>
                            </div>
                            <div class="applicant-lookup-item">
                                <div class="applicant-lookup-card">
                                    <div class="applicant-lookup-icon">
                                        E
                                    </div>
                                    <div class="applicant-lookup-content">
                                        <p class="applicant-lookup-label">Email</p>
                                        <p class="applicant-lookup-value" id="applicantLookupEmail">-</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Medical Condition Section --}}
                    <div class="applicant-medical-condition-section">
                        <section class="applicant-screening-panel applicant-review-panel" id="applicantNurseReviewPanel">
                            <h4 class="applicant-screening-panel-title" data-final-review-title>Final Review</h4>
                            <div class="applicant-lookup-grid applicant-review-source-grid">
                                <div class="applicant-lookup-item">
                                    <div class="applicant-lookup-card">
                                        <div class="applicant-lookup-icon is-maroon">MC</div>
                                        <div class="applicant-lookup-content">
                                            <p class="applicant-lookup-label">Medical Certificate Result</p>
                                            <p class="applicant-lookup-value" id="applicantLookupMedCertResult">N/A</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="applicant-lookup-item">
                                    <div class="applicant-lookup-card">
                                        <div class="applicant-lookup-icon is-maroon">FD</div>
                                        <div class="applicant-lookup-content">
                                            <p class="applicant-lookup-label">Student Declared Findings</p>
                                            <p class="applicant-lookup-value" id="applicantLookupMedCertDetails">N/A</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="applicant-lookup-item">
                                    <div class="applicant-lookup-card">
                                        <div class="applicant-lookup-icon is-maroon">XR</div>
                                        <div class="applicant-lookup-content">
                                            <p class="applicant-lookup-label">Chest X-ray Result</p>
                                            <p class="applicant-lookup-value" id="applicantLookupXrayResult">N/A</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="applicant-lookup-item">
                                    <div class="applicant-lookup-card">
                                        <div class="applicant-lookup-icon is-maroon">XF</div>
                                        <div class="applicant-lookup-content">
                                            <p class="applicant-lookup-label">Student Declared X-ray Findings</p>
                                            <p class="applicant-lookup-value" id="applicantLookupXrayDetails">N/A</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="applicant-findings-review">
                                <div class="applicant-findings-label">Review Result <span class="walkin-required-marker">*</span></div>
                                <div class="applicant-findings-options">
                                    <label class="applicant-findings-option">
                                        <input type="radio" name="applicant_findings_status" value="No Findings / Normal">
                                        <span>No Findings / Normal</span>
                                    </label>
                                    <label class="applicant-findings-option">
                                        <input type="radio" name="applicant_findings_status" value="With Findings">
                                        <span>With Findings</span>
                                    </label>
                                </div>
                            </div>
                            <div id="applicantClearanceDecisionFields" class="applicant-findings-review walkin-initially-hidden">
                                <div class="applicant-findings-label">Clearance Decision <span class="walkin-required-marker">*</span></div>
                                <div class="applicant-findings-options">
                                    <label class="applicant-findings-option">
                                        <input type="radio" name="applicant_clearance_decision" value="approve">
                                        <span>Approve / Issue</span>
                                    </label>
                                    <label class="applicant-findings-option">
                                        <input type="radio" name="applicant_clearance_decision" value="pending">
                                        <span>Pending</span>
                                    </label>
                                </div>
                            </div>
                            <div id="applicantNormalRemarksFields" class="applicant-condition-fields walkin-initially-hidden">
                                <div class="applicant-condition-field">
                                    <label for="applicantNormalRemarks">Remarks <span class="walkin-optional-marker">(Optional)</span></label>
                                    <textarea id="applicantNormalRemarks" name="normal_remarks" placeholder="Optional notes for a normal review..." class="applicant-condition-textarea" rows="3"></textarea>
                                </div>
                            </div>
                            <div id="applicantConditionFields" class="applicant-condition-fields walkin-initially-hidden">
                                <div class="applicant-condition-field">
                                    <label>Finding Details</label>
                                    <div class="applicant-pending-reasons">
                                        <label class="applicant-pending-reason-option">
                                            <input type="checkbox" id="applicantHasMedicalCondition" name="has_medical_condition" value="1">
                                            <span>With Medical Condition</span>
                                        </label>
                                        <label class="applicant-pending-reason-option" id="applicantReferralOption">
                                            <input type="checkbox" id="applicantReferralRequired" name="referral_required" value="1">
                                            <span>Refer for Follow-up</span>
                                        </label>
                                    </div>
                                </div>
                                <div id="applicantMedicalConditionField" class="applicant-condition-field walkin-initially-hidden">
                                    <label for="applicantMedicalCondition">Medical Condition <span class="walkin-required-marker">*</span></label>
                                    <input type="text" id="applicantMedicalCondition" name="medical_condition" placeholder="e.g., Asthma, Diabetes, Hypertension..." class="applicant-condition-input">
                                </div>
                                <div id="applicantReferralFields" class="applicant-condition-field walkin-initially-hidden">
                                    <label for="applicantReferralTo">Referral Destination <span class="walkin-required-marker">*</span></label>
                                    <input type="text" id="applicantReferralTo" name="referral_to" placeholder="e.g., Physician, specialist, or clinic" class="applicant-condition-input" maxlength="255">
                                    <label for="applicantReferralNotes">Referral Notes <span class="walkin-optional-marker">(Optional)</span></label>
                                    <textarea id="applicantReferralNotes" name="referral_notes" placeholder="Reason or follow-up instructions..." class="applicant-condition-textarea" rows="2" maxlength="2000"></textarea>
                                </div>
                                <div id="applicantFindingRemarksField" class="applicant-condition-field">
                                    <label for="applicantFindingRemarks">Remarks <span class="walkin-optional-marker">(Optional)</span></label>
                                    <textarea id="applicantFindingRemarks" name="med_assessment_remarks" placeholder="Additional notes about the findings..." class="applicant-condition-textarea" rows="3"></textarea>
                                </div>
                            </div>
                            <div id="applicantPendingDecisionFields" class="applicant-condition-fields walkin-initially-hidden">
                                <div class="applicant-condition-field">
                                    <label>Pending Reason <span class="walkin-required-marker">*</span></label>
                                    <div class="applicant-pending-reasons">
                                        <label class="applicant-pending-reason-option">
                                            <input type="checkbox" id="applicantIncompleteRequirements" name="incomplete_requirements" value="1">
                                            <span>Request Document Resubmission</span>
                                        </label>
                                        <label class="applicant-pending-reason-option">
                                            <input type="checkbox" id="applicantNeedsPhysicianEvaluation" name="needs_physician_evaluation" value="1">
                                            <span>For Physician Evaluation</span>
                                        </label>
                                        <label class="applicant-pending-reason-option">
                                            <input type="checkbox" id="applicantNeedsFurtherEvaluation" name="needs_further_evaluation" value="1">
                                            <span>For Further Evaluation</span>
                                        </label>
                                        <label class="applicant-pending-reason-option">
                                            <input type="checkbox" id="applicantNeedsHealthFormCorrection" name="needs_health_form_correction" value="1">
                                            <span>Health Form Correction</span>
                                        </label>
                                        <label class="applicant-pending-reason-option">
                                            <input type="checkbox" id="applicantOtherPendingReason" name="other_pending_reason_selected" value="1">
                                            <span>Others</span>
                                        </label>
                                    </div>
                                </div>
                                <div id="applicantOtherPendingReasonField" class="applicant-condition-field walkin-initially-hidden">
                                    <label for="applicantOtherPendingReasonText">Other Pending Reason <span class="walkin-required-marker">*</span></label>
                                    <input type="text" id="applicantOtherPendingReasonText" name="other_pending_reason" placeholder="Enter other pending reason..." class="applicant-condition-input">
                                </div>
                                <div class="applicant-condition-field">
                                    <label for="applicantConditionRemarks">Remarks <span class="walkin-optional-marker">(Optional)</span></label>
                                    <textarea id="applicantConditionRemarks" name="condition_remarks" placeholder="Additional notes about the pending decision..." class="applicant-condition-textarea" rows="3"></textarea>
                                </div>
                                <div id="applicantResubmissionDocsField" class="applicant-condition-field walkin-initially-hidden">
                                    <label>Documents to Resubmit <span class="walkin-required-marker">*</span></label>
                                    <div class="applicant-pending-reasons">
                                        <label class="applicant-pending-reason-option">
                                            <input type="checkbox" name="resubmission_required_documents[]" value="student_photo">
                                            <span>2x2 Photo</span>
                                        </label>
                                        <label class="applicant-pending-reason-option">
                                            <input type="checkbox" name="resubmission_required_documents[]" value="health_declaration">
                                            <span>Health Declaration</span>
                                        </label>
                                        <label class="applicant-pending-reason-option">
                                            <input type="checkbox" name="resubmission_required_documents[]" value="medical_certificate">
                                            <span>Medical Certificate</span>
                                        </label>
                                        <label class="applicant-pending-reason-option">
                                            <input type="checkbox" name="resubmission_required_documents[]" value="chest_xray_result">
                                            <span>Chest X-ray Result</span>
                                        </label>
                                        <label class="applicant-pending-reason-option">
                                            <input type="checkbox" name="resubmission_required_documents[]" value="pwd_id_proof">
                                            <span>PWD ID Proof</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            @include('admin.partials.review-medical-clearance')
                        </section>

                        <div class="applicant-physical-stack">
                            <section class="applicant-screening-panel employee-physical-assessment-panel">
                                <h4 class="applicant-screening-panel-title">PHYSICAL EXAMINATION</h4>
                                <div class="employee-physical-exam-template" aria-label="Physical examination">
                                <div class="employee-exam-section">
                                    <strong>Vital Signs:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="radio" name="employee_exam_distress" value="not_in_distress"> Not in Distress</label>
                                        <label><input type="radio" name="employee_exam_distress" value="in_distress"> In Distress</label>
                                    </div>
                                    <div class="employee-exam-two-col">
                                        <label><span>Height</span><input type="text" name="employee_exam_height" placeholder="e.g. 5'5" inputmode="numeric" maxlength="7" data-height-feet title="Feet and inches. The apostrophe is added automatically."><span>ft / in</span><span class="employee-exam-validation" id="employeeHeightValidation">Pending</span></label>
                                        <label><span>Weight</span><input type="text" name="employee_exam_weight" placeholder="e.g., 143"><span>lbs.</span><span class="employee-exam-validation" id="employeeWeightValidation">Pending</span></label>
                                        <label><span>BMI</span><input type="text" name="employee_exam_bmi" readonly aria-readonly="true"><span class="employee-bmi-category" id="employeeBmiCategory">Pending</span></label>
                                        <label><span>Blood Pressure</span><input type="text" name="employee_exam_bp" placeholder="e.g., 120/80"><span class="employee-exam-validation" id="employeeBpValidation">Pending</span></label>
                                        <label><span>Heart Rate</span><input type="text" name="employee_exam_hr" placeholder="e.g., 72"><span>/min</span><span class="employee-exam-validation" id="employeeHrValidation">Pending</span></label>
                                        <label><span>Respiratory Rate</span><input type="text" name="employee_exam_rr" placeholder="e.g., 18"><span>/min</span><span class="employee-exam-validation" id="employeeRrValidation">Pending</span></label>
                                        <label><span>Temperature</span><input type="text" name="employee_exam_temperature" placeholder="e.g., 36.5"><span>°C</span><span class="employee-exam-validation" id="employeeTemperatureValidation">Pending</span></label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Head:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="checkbox" name="employee_exam_head[]" value="wound"> Wound</label>
                                        <label><input type="checkbox" name="employee_exam_head[]" value="mass"> Mass</label>
                                        <label><input type="checkbox" name="employee_exam_head[]" value="alopecia"> Alopecia</label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Eyes:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="checkbox" name="employee_exam_eyes[]" value="without_glasses"> w/o Glasses</label>
                                        <label><input type="checkbox" name="employee_exam_eyes[]" value="with_glasses"> w/ Glasses</label>
                                        <label><input type="checkbox" name="employee_exam_eyes[]" value="anicteric_sclera"> Anicteric Sclera</label>
                                        <label><input type="checkbox" name="employee_exam_eyes[]" value="pink_palpebral_conjunctiva"> Pink Palpebral Conjunctiva</label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Ears:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="checkbox" name="employee_exam_ears[]" value="no_gross_deformity"> No Gross Deformity</label>
                                        <label><input type="checkbox" name="employee_exam_ears[]" value="no_discharge"> No Discharge</label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Throat:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="checkbox" name="employee_exam_throat[]" value="no_tpc"> No TPC</label>
                                        <label><input type="checkbox" name="employee_exam_throat[]" value="no_mass"> No Mass</label>
                                        <label><input type="checkbox" name="employee_exam_throat[]" value="no_lymphadenopathy"> No lymphadenopathy</label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Chest/Lungs:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="radio" name="employee_exam_chest_lungs" value="normal"> Normal</label>
                                        <label><input type="radio" name="employee_exam_chest_lungs" value="wheeze"> Wheeze</label>
                                        <label><input type="radio" name="employee_exam_chest_lungs" value="rales"> Rales</label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Chest X-Ray Result:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="radio" name="employee_exam_chest_xray" value="normal"> Normal</label>
                                        <label><input type="radio" name="employee_exam_chest_xray" value="with_findings"> With findings</label>
                                        <label><input type="radio" name="employee_exam_chest_xray" value="na"> N/A</label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Breast:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="checkbox" name="employee_exam_breast[]" value="normal"> Normal</label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Heart:</strong>
                                    <div class="employee-exam-options">
                                        <span class="employee-exam-option-heading">Murmur:</span>
                                        <label><input type="radio" name="employee_exam_heart_murmur" value="present"> Present</label>
                                        <label><input type="radio" name="employee_exam_heart_murmur" value="absent"> Absent</label>
                                        <label><input type="radio" name="employee_exam_heart_murmur" value="na"> N/A</label>
                                        <span class="employee-exam-option-heading">Rhythm:</span>
                                        <label><input type="radio" name="employee_exam_heart_rhythm" value="regular"> Regular</label>
                                        <label><input type="radio" name="employee_exam_heart_rhythm" value="irregular"> Irregular</label>
                                        <label><input type="radio" name="employee_exam_heart_rhythm" value="na"> N/A</label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Abdomen:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="checkbox" name="employee_exam_abdomen[]" value="normal"> Normal</label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Genito-Urinary:</strong>
                                    <label class="employee-exam-line">1st day of last Menstruation <input type="date" name="employee_exam_last_menstruation"></label>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Extremities:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="checkbox" name="employee_exam_extremities[]" value="no_deformities"> No Deformities</label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Vertebral Column:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="radio" name="employee_exam_vertebral_column" value="normal"> Normal</label>
                                        <label><input type="radio" name="employee_exam_vertebral_column" value="with_deformity"> With Deformity</label>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>Skin:</strong>
                                    <div class="employee-exam-options employee-skin-options">
                                        <label><input type="checkbox" name="employee_exam_skin[]" value="pallor"> Pallor</label>
                                        <label><input type="checkbox" name="employee_exam_skin[]" value="rashes"> Rashes</label>
                                        <label><input type="checkbox" name="employee_exam_skin[]" value="lesions"> Lesions</label>
                                        <div class="employee-skin-scars-group">
                                            <span class="employee-exam-option-heading">Scars:</span>
                                            <div class="employee-skin-scars-options">
                                                <label><input type="radio" name="employee_exam_scars" value="absent"> Absent</label>
                                                <label><input type="radio" name="employee_exam_scars" value="present"> Present</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="employee-exam-section">
                                    <strong>WORKING IMPRESSION:</strong>
                                    <label class="employee-exam-line"><strong>Working Impression:</strong> <input type="text" name="employee_exam_working_impression"></label>
                                    <label class="employee-exam-line"><strong>Fit:</strong>
                                        <select name="employee_exam_fit" id="employeeExamFit">
                                            <option value="">Select fit status</option>
                                            <option value="Fit for Work">Fit for Work</option>
                                            <option value="Fit for School">Fit for School</option>
                                            <option value="Fit for Duty">Fit for Duty</option>
                                            <option value="Fit for Internship">Fit for Internship</option>
                                            <option value="Fit for Clinic Duty">Fit for Clinic Duty</option>
                                            <option value="Others">Others</option>
                                        </select>
                                    </label>
                                    <label class="employee-exam-line walkin-initially-hidden" id="employeeExamFitOtherWrap">Other Fit Status: <input type="text" name="employee_exam_fit_other" id="employeeExamFitOther"></label>
                                    <label class="employee-exam-line"><strong>For Work-Up:</strong> <input type="text" name="employee_exam_for_work_up"></label>
                                    <strong>Referred to:</strong>
                                    <div class="employee-exam-options">
                                        <label><input type="checkbox" name="employee_exam_referred_to[]" value="cardio"> Cardio</label>
                                        <label><input type="checkbox" name="employee_exam_referred_to[]" value="derma"> Derma</label>
                                        <label><input type="checkbox" name="employee_exam_referred_to[]" value="ent"> ENT</label>
                                        <label><input type="checkbox" name="employee_exam_referred_to[]" value="optha"> Optha</label>
                                        <label><input type="checkbox" name="employee_exam_referred_to[]" value="pulmo"> Pulmo</label>
                                        <label class="employee-exam-line">Others: <input type="text" name="employee_exam_referred_to_others"></label>
                                    </div>
                                    <label class="employee-exam-line"><strong>Follow up on:</strong> <input type="date" name="employee_exam_follow_up_on"></label>
                                </div>
                                </div>
                                <div class="applicant-vitals-grid">
                                <div class="applicant-condition-field">
                                    <label for="applicantHeight">Height (ft / in) <span class="walkin-required-marker">*</span></label>
                                    <input type="text" id="applicantHeight" name="height" class="applicant-condition-input vital-input" placeholder="e.g. 5'5" inputmode="numeric" maxlength="7" data-height-feet title="Feet and inches. The apostrophe is added automatically." required>
                                    <span class="vital-status is-muted" id="heightStatus">Pending</span>
                                    <small id="heightError" class="walkin-field-error walkin-initially-hidden">Use feet and inches, e.g. 5'5. Inches must be 0-11. Valid range: 1'0-10'0.</small>
                                </div>
                                <div class="applicant-condition-field">
                                    <label for="applicantWeight">Weight (lbs) <span class="walkin-required-marker">*</span></label>
                                    <input type="number" id="applicantWeight" name="weight" class="applicant-condition-input vital-input" placeholder="e.g., 143" step="0.01" min="1" max="1100" required>
                                    <span class="vital-status is-muted" id="weightStatus">BMI pending</span>
                                    <small id="weightError" class="walkin-field-error walkin-initially-hidden">Weight is required. Valid range: 1-1100 lbs.</small>
                                </div>
                                <div class="applicant-condition-field">
                                    <label for="applicantBloodPressure">Blood Pressure <span class="walkin-required-marker">*</span></label>
                                    <input type="text" id="applicantBloodPressure" name="blood_pressure" class="applicant-condition-input vital-input" placeholder="e.g., 120/80" inputmode="text" autocomplete="off" required>
                                    <span class="vital-status is-muted" id="bpStatus">Pending</span>
                                    <small id="bpError" class="walkin-field-error walkin-initially-hidden">Blood pressure must be in format: ###/## (e.g., 120/80). Normal range: 90-120 systolic, 60-80 diastolic.</small>
                                </div>
                                <div class="applicant-condition-field">
                                    <label for="applicantPulseRate">Pulse Rate (bpm) <span class="walkin-required-marker">*</span></label>
                                    <input type="number" id="applicantPulseRate" name="pulse_rate" class="applicant-condition-input vital-input" placeholder="e.g., 72" min="1" max="300" required>
                                    <span class="vital-status is-muted" id="pulseStatus">Pending</span>
                                    <small id="prError" class="walkin-field-error walkin-initially-hidden">Pulse rate is required. Normal range: 60-100 bpm.</small>
                                </div>
                                <div class="applicant-condition-field">
                                    <label for="applicantRespiratoryRate">Respiratory Rate (cpm) <span class="walkin-required-marker">*</span></label>
                                    <input type="number" id="applicantRespiratoryRate" name="respiratory_rate" class="applicant-condition-input vital-input" placeholder="e.g., 18" min="1" max="120" required>
                                    <span class="vital-status is-muted" id="respiratoryStatus">Pending</span>
                                    <small id="rrError" class="walkin-field-error walkin-initially-hidden">Respiratory rate is required. Normal range: 12-20 cpm.</small>
                                </div>
                                <div class="applicant-condition-field">
                                    <label for="applicantTemperature">Temperature (&deg;C) <span class="walkin-required-marker">*</span></label>
                                    <input type="number" id="applicantTemperature" name="temperature" class="applicant-condition-input vital-input" placeholder="e.g., 36.5" min="30" max="45" step="0.1" required>
                                    <span class="vital-status is-muted" id="temperatureStatus">Pending</span>
                                    <small id="tempError" class="walkin-field-error walkin-initially-hidden">Temperature is required. Normal range: 36.5-37.5°C. High fever if > 38.5°C.</small>
                                </div>
                                <div class="applicant-condition-field">
                                    <label>COVID Positive? <span class="walkin-required-marker">*</span></label>
                                    <div class="applicant-findings-options">
                                        <label class="applicant-findings-option">
                                            <input type="radio" name="applicant_covid_positive" value="No" required>
                                            <span>No</span>
                                        </label>
                                        <label class="applicant-findings-option">
                                            <input type="radio" name="applicant_covid_positive" value="Yes" required>
                                            <span>Yes</span>
                                        </label>
                                    </div>
                                    <span class="vital-status is-muted" id="covidStatus">Pending</span>
                                </div>
                                <div class="applicant-condition-field walkin-initially-hidden" id="applicantCovidDateField">
                                    <label for="applicantCovidPositiveDate">COVID Positive Date <span class="walkin-required-marker">*</span></label>
                                    <input type="date" id="applicantCovidPositiveDate" name="covid_positive_date" class="applicant-condition-input">
                                    <small id="covidDateError" class="walkin-field-error walkin-initially-hidden">Date cannot be in the future. Please select today or an earlier date.</small>
                                </div>
                                <div class="applicant-condition-field is-full" id="applicantEncodeRemarksField">
                                    <label for="applicantEncodeRemarks">Assessment Remarks <span class="walkin-optional-marker">(Optional)</span></label>
                                    <textarea id="applicantEncodeRemarks" name="encode_remarks" placeholder="Optional assessment notes from the encoding station..." class="applicant-condition-textarea" rows="3"></textarea>
                                </div>
                                </div>
                            </section>

                            <section class="applicant-screening-panel applicant-bmi-assessment-section" aria-label="BMI assessment">
                                <h4 class="applicant-screening-panel-title">BMI ASSESSMENT</h4>
                                <div class="bmi-gauge-card" id="bmiGaugeCard" aria-live="polite">
                                <div class="bmi-gauge-summary">
                                    <strong id="bmiGaugeTitle">BMI pending</strong>
                                    <span id="bmiGaugeCategory">Enter height and weight</span>
                                </div>
                                <div class="bmi-gauge-layout">
                                    <div class="bmi-gauge-meter" aria-hidden="true">
                                        <svg class="bmi-gauge-svg" viewBox="0 0 420 245" role="img" aria-label="BMI category gauge">
                                            <path class="bmi-gauge-segment is-low" d="M 60 205 A 150 150 0 0 1 70.7 149.3 L 121.8 169.7 A 95 95 0 0 0 115 205 Z" />
                                            <path class="bmi-gauge-segment is-under" d="M 70.7 149.3 A 150 150 0 0 1 87.8 118 L 132.6 149.9 A 95 95 0 0 0 121.8 169.7 Z" />
                                            <path class="bmi-gauge-segment is-normal" d="M 87.8 118 A 150 150 0 0 1 160.9 63.2 L 178.9 115.2 A 95 95 0 0 0 132.6 149.9 Z" />
                                            <path class="bmi-gauge-segment is-over" d="M 160.9 63.2 A 150 150 0 0 1 231.3 56.5 L 223.5 111 A 95 95 0 0 0 178.9 115.2 Z" />
                                            <path class="bmi-gauge-segment is-obese-start" d="M 231.3 56.5 A 150 150 0 0 1 297 82.8 L 265.1 127.6 A 95 95 0 0 0 223.5 111 Z" />
                                            <path class="bmi-gauge-segment is-obese" d="M 297 82.8 A 150 150 0 0 1 360 205 L 305 205 A 95 95 0 0 0 265.1 127.6 Z" />
                                            <text class="bmi-gauge-svg-label" x="82" y="166" transform="rotate(-70 82 166)">Underweight</text>
                                            <text class="bmi-gauge-svg-label" x="129" y="118" transform="rotate(-48 129 118)">Normal</text>
                                            <text class="bmi-gauge-svg-label" x="210" y="76" transform="rotate(-8 210 76)">Overweight</text>
                                            <text class="bmi-gauge-svg-label" x="326" y="132" transform="rotate(48 326 132)">Obese</text>
                                        </svg>
                                        <div class="bmi-gauge-needle" id="bmiGaugeNeedle"></div>
                                        <div class="bmi-gauge-pivot"></div>
                                        <div class="bmi-gauge-value" id="bmiGaugeValue">BMI --</div>
                                    </div>
                                    <ul class="bmi-gauge-details">
                                        <li id="bmiHealthyRange">Healthy BMI range: 18.5 kg/m2 - 25 kg/m2</li>
                                        <li id="bmiHealthyWeight">Healthy weight for this height: --</li>
                                        <li id="bmiWeightGoal">Enter height and weight to calculate BMI.</li>
                                        <li id="bmiPrime">BMI Prime: --</li>
                                        <li id="bmiPonderal">Ponderal Index: --</li>
                                    </ul>
                                </div>
                                </div>
                            </section>
                        </div>
                    </div>

                    <div class="applicant-ref-actions">
                        <button type="button" id="btnCancelApplicantRef" class="applicant-ref-action-btn applicant-ref-cancel-btn">Cancel</button>
                        <button type="button" id="btnSaveReviewDraft" class="applicant-ref-action-btn applicant-ref-draft-btn" aria-label="Save review draft">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                            </svg>
                            <span>Draft</span>
                        </button>
                        <button type="button" id="btnFindApplicant" class="applicant-ref-action-btn applicant-ref-find-btn">Find</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="applicant-modal-backdrop" id="applicantHealthInfoModal" aria-hidden="true">
        <div class="applicant-modal-shell applicant-health-info-modal">
            <div class="applicant-modal-head">
                <div class="applicant-modal-head-main">
                    <div class="applicant-modal-head-badge">PI</div>
                    <div class="applicant-modal-head-copy">
                        <h3>Personal Information</h3>
                        <p>Review information for the selected record.</p>
                    </div>
                </div>
                <button type="button" class="applicant-modal-close" id="closeApplicantHealthInfoModal" aria-label="Close personal information">
                    <x-outline-icon name="x-mark" />
                </button>
            </div>
            <div class="applicant-modal-body applicant-health-info-modal-body">
                <div id="applicantInformationDetails" class="applicant-information-details is-visible" aria-hidden="false">
                    <div class="health-info-editor" id="healthInfoEditor">
                        <aside class="health-info-tabs" id="healthInfoTabs"></aside>
                        <section class="health-info-content">
                            <div class="health-info-header">
                                <div>
                                    <p class="health-info-kicker">Health Form</p>
                                    <h4 id="healthInfoSectionTitle">Personal Information</h4>
                                </div>
                                <div class="health-info-actions">
                                    @if($canEditInformation)
                                        <button type="button" id="healthInfoEditBtn" class="health-info-edit-btn">
                                            <x-outline-icon name="pencil-square" />
                                            <span>Edit</span>
                                        </button>
                                    @endif
                                    <button type="button" id="healthInfoCancelBtn" class="health-info-cancel-btn walkin-initially-hidden">Cancel</button>
                                    <button type="button" id="healthInfoSaveBtn" class="health-info-save-btn walkin-initially-hidden">Save</button>
                                </div>
                            </div>
                            <div class="health-info-fields" id="healthInfoFields"></div>
                        </section>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="applicant-modal-backdrop" id="applicantMedicalConditionModal" aria-hidden="true">
        <div class="applicant-modal-shell applicant-medical-condition-modal">
            <div class="applicant-modal-head">
                <div class="applicant-modal-head-main">
                    <div class="applicant-modal-head-badge">MC</div>
                    <div class="applicant-modal-head-copy">
                        <h3>Medical Condition</h3>
                        <p>Condition summary, pending reasons, and remarks for the selected record.</p>
                    </div>
                </div>
                <button type="button" class="applicant-modal-close" id="closeApplicantMedicalConditionModal" aria-label="Close medical condition">
                    <x-outline-icon name="x-mark" />
                </button>
            </div>
            <div class="applicant-modal-body applicant-medical-condition-modal-body">
                <div id="applicantMedicalConditionDetails" class="applicant-medical-condition-details is-visible" aria-hidden="false">
                    <div class="applicant-lookup-grid">
                        <div class="applicant-lookup-item">
                            <div class="applicant-lookup-card">
                                <div class="applicant-lookup-icon is-maroon">MC</div>
                                <div class="applicant-lookup-content">
                                    <p class="applicant-lookup-label">Condition</p>
                                    <p class="applicant-lookup-value" id="applicantViewConditionStatus">No Medical Condition</p>
                                </div>
                            </div>
                        </div>
                        <div class="applicant-lookup-item">
                            <div class="applicant-lookup-card">
                                <div class="applicant-lookup-icon is-maroon">DX</div>
                                <div class="applicant-lookup-content">
                                    <p class="applicant-lookup-label">Medical Condition</p>
                                    <p class="applicant-lookup-value" id="applicantViewMedicalCondition">N/A</p>
                                </div>
                            </div>
                        </div>
                        <div class="applicant-lookup-item">
                            <div class="applicant-lookup-card">
                                <div class="applicant-lookup-icon is-maroon">PR</div>
                                <div class="applicant-lookup-content">
                                    <p class="applicant-lookup-label">Pending Reasons</p>
                                    <p class="applicant-lookup-value" id="applicantViewConditionReasons">N/A</p>
                                </div>
                            </div>
                        </div>
                        <div class="applicant-lookup-item">
                            <div class="applicant-lookup-card">
                                <div class="applicant-lookup-icon is-maroon">RM</div>
                                <div class="applicant-lookup-content">
                                    <p class="applicant-lookup-label">Remarks</p>
                                    <p class="applicant-lookup-value" id="applicantViewConditionRemarks">N/A</p>
                                </div>
                            </div>
                        </div>
                        <div class="applicant-lookup-item">
                            <div class="applicant-lookup-card">
                                <div class="applicant-lookup-icon is-maroon">RF</div>
                                <div class="applicant-lookup-content">
                                    <p class="applicant-lookup-label">Referral</p>
                                    <p class="applicant-lookup-value" id="applicantViewReferral">N/A</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="applicant-modal-backdrop" id="savedAssessmentModal" aria-hidden="true">
        <div class="applicant-modal-shell saved-review-modal">
            <div class="applicant-modal-head">
                <div class="applicant-modal-head-main">
                    <div class="applicant-modal-head-badge">RV</div>
                    <div class="applicant-modal-head-copy">
                        <h3>Saved Final Review</h3>
                        <p>Previously recorded findings and physical assessment.</p>
                    </div>
                </div>
                <button type="button" class="applicant-modal-close" id="closeSavedAssessmentModal" aria-label="Close saved final review">
                    <x-outline-icon name="x-mark" />
                </button>
            </div>
            <div class="saved-review-body">
                <div class="saved-review-grid">
                    <div class="saved-review-card"><span>Review Result</span><strong id="savedReviewResult">-</strong></div>
                    <div class="saved-review-card"><span>Pending Reasons</span><strong id="savedReviewReasons">-</strong></div>
                    <div class="saved-review-card"><span>Medical Condition</span><strong id="savedReviewCondition">-</strong></div>
                    <div class="saved-review-card"><span>Referral</span><strong id="savedReviewReferral">-</strong></div>
                    <div class="saved-review-card"><span>Remarks</span><strong id="savedReviewRemarks">-</strong></div>
                    <div class="saved-review-card"><span>Height</span><strong id="savedReviewHeight">-</strong></div>
                    <div class="saved-review-card"><span>Weight</span><strong id="savedReviewWeight">-</strong></div>
                    <div class="saved-review-card"><span>Blood Pressure</span><strong id="savedReviewBloodPressure">-</strong></div>
                    <div class="saved-review-card"><span>Pulse Rate</span><strong id="savedReviewPulseRate">-</strong></div>
                    <div class="saved-review-card"><span>Respiratory Rate</span><strong id="savedReviewRespiratoryRate">-</strong></div>
                    <div class="saved-review-card"><span>Temperature</span><strong id="savedReviewTemperature">-</strong></div>
                    <div class="saved-review-card"><span>COVID Positive</span><strong id="savedReviewCovidPositive">-</strong></div>
                    <div class="saved-review-card"><span>COVID Positive Date</span><strong id="savedReviewCovidPositiveDate">-</strong></div>
                    <div class="saved-review-card"><span>Reference Number</span><strong id="savedReviewReference">-</strong></div>
                </div>
            </div>
        </div>
    </div>

    @include('admin.partials.medical-clearance-print-prompt')

    <div class="clinic-success-overlay" id="applicantApprovalOverlay" aria-live="assertive" aria-hidden="true">
        <div class="clinic-success-card">
            <button type="button" class="clinic-success-close" data-success-close aria-label="Close success message">
                <x-outline-icon name="x-mark" />
            </button>
            <span class="clinic-success-confetti" aria-hidden="true"></span>
            <div class="clinic-success-check" aria-hidden="true">
                <span class="clinic-success-ring"></span>
                <x-outline-icon name="check" />
            </div>
            <strong id="applicantApprovalOverlayTitle">Approved!</strong>
            <p id="applicantApprovalOverlayMessage">The applicant decision has been saved successfully.</p>
            <hr>
            <div class="approval-evaluation-actions" id="approvalEvaluationActions" hidden>
                <button type="button" class="approval-evaluation-skip" data-approval-evaluation="skip">Skip</button>
                <button type="button" data-approval-evaluation="send">
                    <x-outline-icon name="arrow-long-right" />
                    <span>Send Evaluation</span>
                </button>
            </div>
            <button type="button" class="clinic-success-continue" data-success-close id="applicantApprovalContinue">Continue</button>
        </div>
    </div>

    <div class="clinic-success-overlay" id="applicantEncodeOverlay" aria-live="assertive" aria-hidden="true">
        <div class="clinic-success-card">
            <button type="button" class="clinic-success-close" data-success-close aria-label="Close success message">
                <x-outline-icon name="x-mark" />
            </button>
            <span class="clinic-success-confetti" aria-hidden="true"></span>
            <div class="clinic-success-check" aria-hidden="true">
                <span class="clinic-success-ring"></span>
                <x-outline-icon name="check" />
            </div>
            <strong>Done Encoding</strong>
            <p>The data has been successfully encoded and saved in the system.</p>
            <hr>
            <button type="button" class="clinic-success-continue" data-success-close>OK, Continue</button>
        </div>
    </div>

    <div class="clinic-success-overlay" id="applicantFinalReviewErrorOverlay" role="alertdialog" aria-modal="true" aria-labelledby="applicantFinalReviewErrorTitle" aria-describedby="applicantFinalReviewErrorMessage" aria-hidden="true">
        <div class="clinic-success-card clinic-error-card">
            <strong id="applicantFinalReviewErrorTitle">Error</strong>
            <div class="applicant-final-review-error-person" id="applicantFinalReviewErrorPerson" hidden>
                <span>Applicant</span>
                <strong id="applicantFinalReviewErrorName"></strong>
            </div>
            <p id="applicantFinalReviewErrorMessage">Please review the required fields before continuing.</p>
            <hr>
            <button type="button" class="clinic-error-continue" data-final-review-error-close><span>Continue</span></button>
        </div>
    </div>

    <div class="clinic-success-overlay" id="applicantFinalReviewConfirmOverlay" role="dialog" aria-modal="true" aria-labelledby="applicantFinalReviewConfirmTitle" aria-describedby="applicantFinalReviewConfirmMessage" aria-hidden="true">
        <div class="clinic-success-card clinic-confirm-card">
            <div class="clinic-confirm-icon" aria-hidden="true">
                <x-outline-icon name="question-mark-circle" />
            </div>
            <strong id="applicantFinalReviewConfirmTitle">Confirm Decision</strong>
            <p id="applicantFinalReviewConfirmMessage">Are you sure you want to approve this decision?</p>
            <div class="clinic-confirm-actions">
                <button type="button" class="clinic-confirm-cancel" data-final-review-confirm-cancel><span>Cancel</span></button>
                <button type="button" class="clinic-confirm-approve" id="applicantFinalReviewConfirmApprove"><span>Approve</span></button>
            </div>
        </div>
    </div>

    <div class="applicant-modal-backdrop" id="applicantDocumentsModal">
        <div class="applicant-modal-shell applicant-documents-modal">
            <div class="applicant-modal-head">
                <div class="applicant-modal-head-main">
                    <div class="applicant-modal-head-badge">FILE</div>
                    <div class="applicant-modal-head-copy">
                        <h3>Uploaded Documents</h3>
                        <p id="applicantDocumentsModalSubtitle">View the applicant's submitted clinic requirements and Health Information Form.</p>
                    </div>
                </div>
                <button type="button" class="applicant-modal-close" id="closeApplicantDocumentsModal" aria-label="Close uploaded documents">
                    <x-outline-icon name="x-mark" />
                </button>
            </div>
            <div class="applicant-modal-body">
                <div class="applicant-documents-workspace is-private-document-grid">
                    <aside class="applicant-documents-sidebar" aria-label="Uploaded document list">
                        <div class="applicant-documents-grid" id="applicantDocumentsGrid">
                            <div class="applicant-documents-empty" id="applicantDocumentsInitialEmpty">No uploaded documents are available for this applicant.</div>
                        </div>
                    </aside>
                </div>
            </div>
        </div>
    </div>

    {{-- OCR / Manual ID shared modal (used by OCR/Manual ID card and legacy assessment flow) --}}
    <div class="applicant-modal-backdrop" id="applicantScanModal">
        <div class="applicant-modal-shell">
            <div class="applicant-modal-head">
                <div class="applicant-modal-head-main">
                    <div id="headerIcon" class="applicant-modal-head-badge">C</div>
                    <div class="applicant-modal-head-copy">
                        <h3 id="headerTitle">Consultation</h3>
                        <p id="headerSubtitle">Use OCR or manual Patient ID Number lookup to open a consultation record.</p>
                    </div>
                </div>
                <div class="applicant-modal-head-actions walkin-initially-hidden">
                    <button type="button" id="btnSwitchScanMode" class="btn-scan-switch">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                        </svg>
                        <span>OCR Scan Active</span>
                    </button>
                </div>
                <button type="button" class="applicant-modal-close" id="closeApplicantScanModal" aria-label="Close applicant scan modal">
                    <x-outline-icon name="x-mark" />
                </button>
            </div>
            <div class="applicant-modal-body">
                <div class="applicant-modal-grid">
                    {{-- Left Column: Scanner (No Frame) --}}
                    <div id="scanForm" class="walkin-scan-contents">
                        <div class="walkin-scanner-heading"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5h3l1.5-2.25h6l1.5 2.25h3A1.5 1.5 0 0 1 21 9v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18V9a1.5 1.5 0 0 1 1.5-1.5Z"/><circle cx="12" cy="13.5" r="3"/></svg> Patient ID Scanner</div>
                        <div id="scanStage" class="scan-stage">
                            <div id="scanner-container-scan" class="scan-surface walkin-scan-surface">
                                <p id="scanInlineNote" class="scan-inline-note">OCR mode is active. Align the physical ID inside the frame and continue once the Patient ID Number and name are matched locally.</p>
                                <div id="barcodeScanPanel">
                                    <div id="scan-loading">
                                        <div class="spinner"></div>
                                        <p class="walkin-scan-verifying">Verifying...</p>
                                    </div>
                                    <div class="ocr-camera-shell">
                                        <div id="readerScan" class="scanner-box">
                                            <div class="scan-line-overlay"></div>
                                            <div class="ocr-guide"></div>
                                            <div class="ocr-guide-label">Align Patient ID Number and Name</div>
                                        </div>
                                        <div id="ocrCameraIdle" class="ocr-camera-idle" role="status" aria-live="polite">Camera is Closed. Select Start Camera when you are ready to scan the physical ID.</div>
                                    </div>
                                    <div class="ocr-camera-controls">
                                        <button type="button" id="btnStartOcrCamera" class="btn-ocr btn-ocr-primary">Start Camera</button>
                                        <button type="button" id="btnCloseOcrCamera" class="btn-ocr btn-ocr-secondary" disabled>Close Camera</button>
                                    </div>
                                    <div class="ocr-actions walkin-initially-hidden" id="ocrScanActions">
                                        <button type="button" id="btnRunAiOcr" class="btn-ocr btn-ocr-primary walkin-ocr-reading-button">Reading Patient ID</button>
                                        <div class="walkin-scan-button-row">
                                            <button type="button" id="btnBackToConsultationLookup" class="btn-ocr btn-ocr-secondary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M5 5l14 14M19 5 5 19"/></svg>Close Camera</button>
                                            <button type="button" id="btnRetryOcr" class="btn-ocr btn-ocr-secondary"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V4h6v3m3 0-.8 13H6.8L6 7m4 4v5m4-5v5"/></svg>Clear OCR Result</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Right Column: Detected Data & Manual Entry --}}
                    <div class="applicant-modal-panel">
                        <div id="applicantOcrReviewPanel">
                            <div id="applicantOcrDetectedContent" class="walkin-initially-hidden">
                            <div class="ocr-detected-heading">
                                <div class="ocr-detected-heading-main">
                                    <span class="ocr-detected-heading-icon">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" class="ocr-detected-heading-glyph">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 7.5h16.5m-16.5 4.5h10.5m-10.5 4.5h7.5M17.25 5.25h2.25A1.5 1.5 0 0 1 21 6.75v10.5a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.25V6.75a1.5 1.5 0 0 1 1.5-1.5h2.25"/>
                                        </svg>
                                    </span>
                                    <div>
                                        <p class="ocr-detected-data-kicker">Detected Patient Information</p>
                                        <p class="ocr-detected-description">Captured from OCR scan and arranged for final review.</p>
                                    </div>
                                </div>
                                <span class="ocr-detected-result-badge">OCR Result</span>
                            </div>
                            <div class="walkin-ocr-result-grid">
                                <div class="ocr-result-row ocr-detected-result-row">
                                    <p class="ocr-result-label ocr-detected-result-label">Full Name</p>
                                    <input type="text" id="ocr_student_name" class="form-control ocr-detected-result-input" readonly>
                                </div>
                                <div class="ocr-result-row ocr-detected-result-row">
                                    <p class="ocr-result-label ocr-detected-result-label">Patient ID Number</p>
                                    <input type="text" id="ocr_student_number" class="form-control ocr-detected-result-input" readonly>
                                </div>
                            </div>
                            <div id="ocrStatus" class="ocr-status info walkin-ocr-status-visible">AI verification could not finish right now.</div>
                            <div class="walkin-ocr-meta-row">
                            <div id="ocrConfidenceText" class="ocr-meta">Patient ID confidence: 10%</div>
                                <div id="ocrLockBadge" class="ocr-lock-badge walkin-initially-hidden">Locked on ID</div>
                            </div>
                            <div class="ocr-actions walkin-ocr-confirm-actions">
                                <button type="button" id="btnConfirmOcr" class="btn-ocr btn-ocr-secondary" disabled>Confirm &amp; Continue</button>
                            </div>
                            </div>
                            <div class="manual-input-stack">
                                <h4 class="manual-lookup-title"><x-outline-icon name="magnifying-glass" /> Patient Lookup</h4>
                                <p class="manual-lookup-copy">Use the Patient ID Number saved in local clinic records when OCR cannot read the physical ID clearly.</p>
                                <form id="walkinFormManual" class="manual-lookup-form">
                                    <input type="text" id="student_id_manual" placeholder="Enter Patient ID Number" class="form-control" required>
                                    <button type="submit" id="manualFindBtn" class="manual-find-btn" disabled aria-label="Find record" title="Find record">
                                        <x-outline-icon name="magnifying-glass" /><span class="walkin-lookup-search-label">Search Patient</span>
                                    </button>
                                </form>
                                <div id="manualLookupStatus" class="manual-lookup-status" role="status" aria-live="polite"></div>
                                <div class="consultation-patient-results-toolbar" id="consultationPatientResultsToolbar">
                                    <strong>Patient Lookup</strong>
                                    <button type="button" class="consultation-search-again" id="consultationSearchAgain">Search Again</button>
                                </div>
                                <div class="consultation-patient-results" id="consultationPatientResults" aria-live="polite" hidden></div>
                            </div>
                            <section class="ocr-consultation-drafts-shell" aria-labelledby="ocrConsultationDraftsTitle">
                                    <div class="ocr-consultation-drafts-heading">
                                        <div>
                                            <p class="ocr-consultation-drafts-kicker" id="ocrConsultationDraftsTitle"><x-outline-icon name="document-text" /> Consultation Drafts</p>
                                            <p class="ocr-consultation-drafts-copy">Continue your unfinished consultation records.</p>
                                        </div>
                                        <span class="ocr-consultation-drafts-count" id="ocrConsultationDraftsCount">0 Total</span>
                                    </div>
                                    <div class="ocr-consultation-drafts-preview" id="ocrConsultationDraftsPreview">
                                        <div class="ocr-consultation-drafts-empty">No consultation drafts found.</div>
                                    </div>
                                    <button type="button" class="ocr-consultation-drafts-view-all" id="btnViewAllConsultationDrafts">
                                        <span>View all drafts</span>
                                        <span aria-hidden="true">&rarr;</span>
                                    </button>
                            </section>
                        </div>
                        <canvas id="ocrCanvas" class="walkin-initially-hidden"></canvas>
                    </div>
                </div>
                <div class="walkin-consultation-switch" id="walkinConsultationSwitch" hidden>
                    <h4>Need to scan a physical ID?</h4>
                    <p>Use the camera scanner to automatically read the Patient ID Number through OCR.</p>
                    <button type="button" id="walkinToggleCameraMode" aria-label="Open Camera Scanner" aria-expanded="false">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5h3l1.5-2.25h6l1.5 2.25h3A1.5 1.5 0 0 1 21 9v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18V9a1.5 1.5 0 0 1 1.5-1.5Z"/><circle cx="12" cy="13.5" r="3"/></svg><span id="walkinToggleCameraLabel">Open Camera Scanner</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="consultation-drafts-modal" id="consultationDraftsModal" aria-hidden="true" hidden>
        <div class="consultation-drafts-dialog" role="dialog" aria-modal="true" aria-labelledby="consultationDraftsTitle">
            <div class="consultation-drafts-dialog-head">
                <div class="consultation-drafts-dialog-heading">
                    <span class="consultation-drafts-dialog-heading-icon" aria-hidden="true">
                        <x-outline-icon name="document-text" />
                    </span>
                    <div>
                        <h2 id="consultationDraftsTitle">Consultation Drafts</h2>
                        <p>Resume unfinished consultation records saved from the clinic form.</p>
                    </div>
                </div>
                <button type="button" class="consultation-drafts-dialog-close" id="closeConsultationDraftsModal" aria-label="Close consultation drafts">
                    <x-outline-icon name="x-mark" />
                </button>
            </div>
            <div class="consultation-drafts-dialog-toolbar">
                <label class="consultation-drafts-search-wrap" for="consultationDraftSearch">
                    <x-outline-icon name="magnifying-glass" />
                    <input type="search" id="consultationDraftSearch" placeholder="Search patient or ID number">
                </label>
                <button type="button" class="consultation-drafts-refresh" id="refreshConsultationDrafts" aria-label="Refresh consultation drafts" title="Refresh consultation drafts">
                    <x-outline-icon name="arrow-path-refresh" />
                </button>
            </div>
            <div class="consultation-drafts-dialog-list" id="consultationDraftsDialogList">
                <div class="consultation-drafts-empty-state">No consultation drafts found.</div>
            </div>
        </div>
    </div>
    @endif

@if($currentMode === 'registration')
<div class="card p-4 shadow-sm walkin-strip-card registration-hub walkin-registration-card">
    <div class="registration-head">
        <div class="registration-head-main">
            <div class="registration-head-copy">
                <p class="registration-kicker">Patient Intake</p>
                <h3>Registration Options</h3>
                <p>Choose an onboarding path for applicant registration and identity setup.</p>
            </div>
            <div class="registration-actions">
                <a href="{{ url($basePrefix . '/walkin') }}" class="btn">Back to Intake Options</a>
                <a href="{{ url($basePrefix . '/appointments') }}" class="btn">Back to Appointments</a>
            </div>
        </div>
    </div>

    <div class="um-mode-picker registration-mode-picker">
        <a href="{{ $idpRegistrationLink }}" target="_blank" rel="noopener noreferrer" class="um-mode-btn registration-mode-btn">
            <span class="um-mode-icon" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 3h6m0 0v6m0-6-7.5 7.5M9 6H6.75A2.25 2.25 0 0 0 4.5 8.25v9A2.25 2.25 0 0 0 6.75 19.5h9A2.25 2.25 0 0 0 18 17.25V15" />
                </svg>
            </span>
            <h3>Register via IDP</h3>
            <p>Open the official Identity Provider registration form and complete applicant account enrollment.</p>
        </a>

        <a href="{{ url()->current() }}?mode=assisted" class="um-mode-btn registration-mode-btn">
            <span class="um-mode-icon" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6.75h3A2.25 2.25 0 0 1 21 9v7.5A2.25 2.25 0 0 1 18.75 18.75H5.25A2.25 2.25 0 0 1 3 16.5V9a2.25 2.25 0 0 1 2.25-2.25h3m1.5 0a2.25 2.25 0 0 1 4.5 0m-4.5 0h4.5m-6 5.25h6m-6 3h3.75" />
                </svg>
            </span>
            <h3>Manual Registration</h3>
            <p>Capture the patient record on their behalf when illness or urgency makes self-registration impractical.</p>
        </a>
    </div>
</div>
@endif



@if(in_array($currentMode, ['scan', 'assisted', 'applicant'], true))
<div class="{{ $currentMode === 'assisted' ? 'walkin-assisted-container' : 'card p-4 shadow-sm walkin-strip-card walkin-scan-card' }}">
    
    @if($currentMode !== 'assisted')
    <div id="dynamicHeader" class="mode-header bg-scan">
        <div id="headerIcon" class="mode-header-badge">{{ $currentMode === 'applicant' ? 'AP' : 'C' }}</div>
        <div class="mode-header-copy">
            <h3 id="headerTitle" class="walkin-mode-title">
                {{ $currentMode === 'applicant' ? 'Applicant Scan Ready' : 'Consultation' }}
            </h3>
            <p id="headerSubtitle">
                {{ $currentMode === 'applicant' ? 'Choose OCR scanning or manual ID entry to identify the applicant record.' : 'Use OCR or manual Patient ID Number lookup to open a consultation record.' }}
            </p>
        </div>
    </div>
    @endif

    <div id="scanForm" class="{{ $currentMode === 'assisted' ? 'walkin-initially-hidden' : '' }}">
        <div id="scanStage" class="scan-stage">
            <div class="scan-method-bar">
                <div>
                <p id="scanMethodTitle" class="scan-method-title">OCR Patient ID Scan</p>
                <p id="scanMethodNote" class="scan-method-note">Use the camera to extract the Patient ID Number from the physical ID card, or enter it manually.</p>
                </div>
                <button type="button" id="btnSwitchScanMode" class="btn-scan-switch walkin-initially-hidden">OCR Scan Active</button>
            </div>

            <div id="scanner-container-scan" class="scan-surface walkin-scan-surface">
                <p id="scanInlineNote" class="scan-inline-note">OCR mode is active. Align the physical ID inside the frame, or type the Patient ID Number manually.</p>
                <div id="barcodeScanPanel">
                    <div id="scan-loading">
                        <div class="spinner"></div>
                        <p class="walkin-scan-verifying">Verifying...</p>
                    </div>
                    <div id="readerScan" class="scanner-box">
                        <div class="scan-line-overlay"></div>
                        <div class="ocr-guide"></div>
                        <div class="ocr-guide-label">Align Patient ID Number and Name</div>
                    </div>

                    <div class="ocr-actions">
                        <button type="button" id="btnRunAiOcr" class="btn-ocr btn-ocr-primary walkin-ocr-reading-button">Reading Patient ID</button>
                        <button type="button" id="btnRetryOcr" class="btn-ocr btn-ocr-secondary">Clear OCR Result</button>
                    </div>

                    <div id="ocrResultPanel" class="ocr-result-panel walkin-initially-hidden">
                        <div class="walkin-ocr-result-grid">
                            <div class="ocr-result-row walkin-ocr-result-row">
                                <p class="ocr-result-label walkin-ocr-result-label">Full Name</p>
                                <input type="text" id="ocr_student_name" class="form-control walkin-input-flush" placeholder="Enter full name">
                            </div>
                            <div class="ocr-result-row walkin-ocr-result-row">
                                <p class="ocr-result-label walkin-ocr-result-label">Patient ID Number</p>
                                <input type="text" id="ocr_student_number" class="form-control walkin-input-flush" placeholder="Enter Patient ID Number">
                            </div>
                        </div>

                        <div id="ocrStatus" class="ocr-status info walkin-ocr-status-visible">Live OCR is ready. Hold the ID steady inside the frame so we can detect the Patient ID Number and fill the saved name from records.</div>
                        <div class="walkin-ocr-meta-row">
                            <div id="ocrConfidenceText" class="ocr-meta">OCR confidence will appear here after analysis.</div>
                            <div id="ocrLockBadge" class="ocr-lock-badge walkin-initially-hidden">Locked on ID</div>
                        </div>

                        <div class="ocr-actions walkin-ocr-confirm-actions">
                            <button type="button" id="btnConfirmOcr" class="btn-ocr btn-ocr-secondary" disabled>Confirm & Continue</button>
                        </div>
                    </div>

                    <canvas id="ocrCanvas" class="walkin-initially-hidden"></canvas>
                </div>

            </div>
        
            <div class="text-center mt-3">
                <button type="button" id="btnShowManual" class="walkin-manual-toggle">
                    Type Patient ID Number Manually
                </button>
            </div>

            <div id="manualInputArea" class="mt-3 walkin-initially-hidden">
                <form id="walkinFormManual" class="d-flex gap-2">
                    <input type="text" id="student_id_manual" placeholder="Enter Patient ID Number" class="form-control walkin-input-flush" required>
                    <button type="submit" id="manualFindBtn" class="manual-find-btn" disabled aria-label="Find record" title="Find record">
                        <x-outline-icon name="magnifying-glass" />
                    </button>
                </form>
                <div id="manualLookupStatus" class="manual-lookup-status" role="status" aria-live="polite"></div>
            </div>

            <div class="mt-4 pt-3 walkin-scan-navigation">
                <div class="walkin-scan-navigation-links">
                <a href="{{ url($basePrefix . '/walkin') }}" class="btn w-100 py-2 walkin-back-intake-link">
                     BACK TO INTAKE OPTIONS
                </a>
                <a href="{{ url($basePrefix . '/appointments') }}" class="btn w-100 py-2 walkin-back-appointments-link">
                 BACK TO APPOINTMENTS LIST
                </a>
                </div>
            </div>
        </div>
    </div>

    <div id="registerForm" class="{{ $currentMode === 'assisted' ? '' : 'walkin-initially-hidden' }}">
        <form id="formRegisterStudent">
            @csrf

            <div class="assisted-intake-shell">
                <section class="assisted-panel">
                    <div class="assisted-panel-body">
                        <div class="assisted-hero">
                            <div class="assisted-hero-badge" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6.75V4.875c0-1.036-.84-1.875-1.875-1.875h-3.75c-1.035 0-1.875.84-1.875 1.875V6.75m7.5 0h1.125c1.035 0 1.875.84 1.875 1.875v9.75c0 1.035-.84 1.875-1.875 1.875H7.125c-1.035 0-1.875-.84-1.875-1.875v-9.75c0-1.035.84-1.875 1.875-1.875H8.25m7.5 0h-7.5m3.75 3v3.75m-1.875-1.875h3.75" />
                                </svg>
                            </div>
                            <div class="assisted-hero-copy">
                                <h3>Clinic Patient Registration</h3>
                                <div class="assisted-status-row assisted-registration-status">
                                    <span class="assisted-status-chip pending">Temporary Record</span>
                                    <span class="assisted-status-chip ready">Ready for Consultation</span>
                                </div>
                                <p>Capture the patient identity details here, then continue to the consultation form for clinical notes and assessment.</p>
                            </div>
                        </div>

            <div class="mb-3 assisted-highlight-card assisted-field">
                <label class="assisted-registration-id-label" for="reg_student_id">Patient ID Number / Reference ID</label>
                <div class="assisted-field-control">
                    <span class="assisted-field-icon" aria-hidden="true"><x-outline-icon name="identification" /></span>
                    <input type="text" id="reg_student_id" class="form-control mb-0 assisted-field-input" placeholder="Enter Patient ID Number or reference ID" data-voice-skip required>
                </div>
                <input type="hidden" id="reg_barcode">
            </div>
            
            <div class="mb-2 assisted-field">
                <label class="assisted-registration-role-label" id="assistedRoleLabel" for="assistedRoleDisplay">PATIENT ROLE</label>
                <div class="assisted-role-wrap" id="assistedRoleWrap">
                    <span class="assisted-field-icon" aria-hidden="true"><x-outline-icon name="users" /></span>
                    <select id="reg_user_type" class="form-control assisted-role-select" required>
                        <option value="" disabled selected>-- Choose Patient Role --</option>
                        <option value="Guest">Guest</option>
                        <option value="Dependent">Dependent</option>
                        <option value="Student">Student</option>
                        <option value="Faculty">Faculty</option>
                        <option value="Admin">Admin</option>
                    </select>
                    <button type="button" class="assisted-role-display" id="assistedRoleDisplay" aria-labelledby="assistedRoleLabel assistedRoleDisplay" aria-haspopup="listbox" aria-expanded="false">
                        Select patient role
                    </button>
                    <div class="assisted-role-menu" id="assistedRoleMenu" role="listbox" aria-label="Patient Role options">
                        <button type="button" class="assisted-role-option" data-role-value="Guest">Guest</button>
                        <button type="button" class="assisted-role-option" data-role-value="Dependent">Dependent</button>
                        <button type="button" class="assisted-role-option" data-role-value="Student">Student</button>
                        <button type="button" class="assisted-role-option" data-role-value="Faculty">Faculty</button>
                        <button type="button" class="assisted-role-option" data-role-value="Admin">Admin</button>
                    </div>
                </div>
            </div>

            <div class="assisted-section-divider" aria-hidden="true">
                <span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.125A7.125 7.125 0 1 0 8.25 7.5a5.625 5.625 0 1 1 6.75 11.625Zm0 0h3.375m-3.375 0v-3.375" />
                    </svg>
                    Identity Details
                </span>
            </div>
            
            <div class="assisted-pair-row">
                <div class="assisted-field-card assisted-field">
                    <label class="assisted-field-label" for="reg_first_name">First Name</label>
                    <div class="assisted-field-control">
                        <span class="assisted-field-icon" aria-hidden="true"><x-outline-icon name="user-circle" /></span>
                        <input type="text" id="reg_first_name" placeholder="Enter first name" class="form-control assisted-field-input" data-voice-skip required>
                    </div>
                </div>
                <div class="assisted-field-card assisted-field">
                    <label class="assisted-field-label" for="reg_middle_name">Middle Name <span class="text-muted">(Optional)</span></label>
                    <div class="assisted-field-control">
                        <span class="assisted-field-icon" aria-hidden="true"><x-outline-icon name="user-circle" /></span>
                        <input type="text" id="reg_middle_name" maxlength="255" placeholder="Enter middle name" class="form-control assisted-field-input" data-voice-skip>
                    </div>
                </div>
            </div>

            <div class="assisted-pair-row">
                <div class="assisted-field-card assisted-field">
                    <label class="assisted-field-label" for="reg_last_name">Last Name</label>
                    <div class="assisted-field-control">
                        <span class="assisted-field-icon" aria-hidden="true"><x-outline-icon name="user-circle" /></span>
                        <input type="text" id="reg_last_name" placeholder="Enter last name" class="form-control assisted-field-input" data-voice-skip required>
                    </div>
                </div>
                <div class="assisted-field-card assisted-field">
                    <label class="assisted-field-label" for="reg_suffix_name">Suffix <span class="text-muted">(Optional)</span></label>
                    <div class="assisted-field-control">
                        <span class="assisted-field-icon" aria-hidden="true"><x-outline-icon name="user-circle" /></span>
                        <input type="text" id="reg_suffix_name" maxlength="50" placeholder="e.g. Jr., Sr., III" class="form-control assisted-field-input" data-voice-skip>
                    </div>
                </div>
            </div>

            <div class="assisted-pair-row">
                <div class="assisted-field-card assisted-field">
                    <label class="assisted-field-label" for="reg_dob">Birthday</label>
                    <div class="assisted-field-control">
                        <span class="assisted-field-icon" aria-hidden="true"><x-outline-icon name="calendar-days" /></span>
                        <input type="date" id="reg_dob" class="form-control assisted-field-input" aria-label="Birthday" data-voice-skip>
                    </div>
                </div>
                <div class="assisted-field-card assisted-field">
                    <label class="assisted-field-label" id="assistedGenderLabel" for="assistedGenderDisplay">Sex / Gender</label>
                    <div class="assisted-gender-wrap" id="assistedGenderWrap">
                    <span class="assisted-field-icon" aria-hidden="true"><x-outline-icon name="user-circle" /></span>
                    <select id="reg_gender" class="form-control assisted-gender-select">
                        <option value="">Sex / Gender</option>
                        <option value="Male">Male</option>
                        <option value="Female">Female</option>
                        <option value="Other">Other</option>
                    </select>
                    <button type="button" class="assisted-gender-display" id="assistedGenderDisplay" aria-labelledby="assistedGenderLabel assistedGenderDisplay" aria-haspopup="listbox" aria-expanded="false">
                        Select sex / gender
                    </button>
                    <div class="assisted-gender-menu" id="assistedGenderMenu" role="listbox" aria-label="Sex / Gender options">
                        <button type="button" class="assisted-gender-option" data-gender-value="Male">Male</button>
                        <button type="button" class="assisted-gender-option" data-gender-value="Female">Female</button>
                        <button type="button" class="assisted-gender-option" data-gender-value="Other">Other</button>
                    </div>
                </div>
                </div>
            </div>

            <div class="assisted-section-divider" aria-hidden="true">
                <span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 8.25v7.5a2.25 2.25 0 0 1-2.25 2.25H4.5a2.25 2.25 0 0 1-2.25-2.25v-7.5m19.5 0-8.69 5.216a2.25 2.25 0 0 1-2.122 0L2.25 8.25m19.5 0A2.25 2.25 0 0 0 19.5 6H4.5a2.25 2.25 0 0 0-2.25 2.25" />
                    </svg>
                    Contact Details
                </span>
            </div>

            <div class="assisted-field-card assisted-field">
                <label class="assisted-field-label" for="reg_contact_no">Contact Number</label>
                <div class="assisted-field-control">
                    <span class="assisted-field-icon" aria-hidden="true"><x-outline-icon name="phone" /></span>
                    <input type="text" id="reg_contact_no" placeholder="Enter contact number" class="form-control assisted-field-input" data-voice-skip>
                </div>
            </div>

            <div class="assisted-field-card assisted-field">
                <label class="assisted-field-label" for="reg_email">Email Address</label>
                <div class="assisted-field-control">
                    <span class="assisted-field-icon" aria-hidden="true"><x-outline-icon name="envelope" /></span>
                    <input type="email" id="reg_email" placeholder="Enter email address" class="form-control assisted-field-input" data-voice-skip required>
                </div>
            </div>

            <div class="assisted-registration-note">
                <strong class="assisted-registration-note-title">No password needed for assisted intake</strong>
                <p class="assisted-registration-note-copy">A valid email address is required for assisted intake before proceeding to consultation.</p>
            </div>
            
                    </div>
                </section>

            <div id="notification" class="walkin-notification"></div>
            
            <button type="button" id="confirmBtn" class="assisted-submit-btn mt-2">
                SAVE ASSISTED INTAKE
            </button>
            
            <div class="text-center mt-3">
                <a href="{{ url($basePrefix . '/walkin') }}" class="assisted-registration-back-link">Back to intake options</a>
            </div>
            </div>
        </form>
    </div>
</div>
@endif
</div>
@include('admin.partials.medical-clearance-modal')
@endsection

@push('scripts')
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js" type="text/javascript" nonce="{{ request()->attributes->get('csp_nonce') }}"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js" nonce="{{ request()->attributes->get('csp_nonce') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/tesseract.min.js" nonce="{{ request()->attributes->get('csp_nonce') }}"></script>
<script type="text/javascript" nonce="{{ request()->attributes->get('csp_nonce') }}">
    let mainScanner;
    let ocrWorkerPromise = null;
    let currentVideoTrack = null;
    let liveOcrInterval = null;
    let ocrInFlight = false;
    let lastOcrSignature = '';
    let ocrLockCount = 0;
    let lastStudentNumberCandidate = '';
    let studentNumberStableCount = 0;
    let lastStudentNameCandidate = '';
    let studentNameStableCount = 0;
    let manualStudentNumberEdited = false;
    let manualStudentNameEdited = false;
    let lastPreviewedStudentNumber = '';
    let lastPreviewedStudentName = '';
    let ocrNameLocked = false;
    let aiAssistCooldown = false;
    let autoProceedInFlight = false;
    let lastAutoProceedKey = '';
    const initialMode = @json($currentMode);
    let intakeTarget = 'consultation';
    let scanMethod = 'ocr';
    const liveOcrIntervalMs = 900;
    const ocrCanvasScale = 1;
    const supportedFormats = window.Html5QrcodeSupportedFormats ? [
        Html5QrcodeSupportedFormats.CODE_128,
        Html5QrcodeSupportedFormats.CODE_39,
        Html5QrcodeSupportedFormats.CODE_93,
        Html5QrcodeSupportedFormats.EAN_13,
        Html5QrcodeSupportedFormats.EAN_8,
        Html5QrcodeSupportedFormats.UPC_A,
        Html5QrcodeSupportedFormats.UPC_E,
        Html5QrcodeSupportedFormats.ITF,
        Html5QrcodeSupportedFormats.CODABAR,
        Html5QrcodeSupportedFormats.QR_CODE
    ] : [];
    const scannerConfig = {
        fps: 20,
        qrbox: { width: 400, height: 220 },
        aspectRatio: 1.777778
    };
    const ocrSkipWords = ['POLYTECHNIC', 'UNIVERSITY', 'OF', 'THE', 'PHILIPPINES', 'TAGUIG', 'CAMPUS', 'STUDENT', 'IDENTIFICATION', 'CARD', 'ID', 'NO', 'NUMBER'];

    if (supportedFormats.length) {
        scannerConfig.formatsToSupport = supportedFormats;
    }

    function createScanner(targetId) {
        if (supportedFormats.length) {
            return new Html5Qrcode(targetId, { formatsToSupport: supportedFormats });
        }

        return new Html5Qrcode(targetId);
    }

    $(document).ready(function() {
        const applicantScanModal = document.getElementById('applicantScanModal');
        const openScanLookupModalBtn = document.getElementById('openScanLookupModal');
        const openApplicantScanModalBtn = document.getElementById('openApplicantScanModal');
        const closeApplicantScanModalBtn = document.getElementById('closeApplicantScanModal');
        const consultationSwitch = document.getElementById('walkinConsultationSwitch');
        const toggleCameraModeBtn = document.getElementById('walkinToggleCameraMode');
        const toggleCameraModeLabel = document.getElementById('walkinToggleCameraLabel');
        const backToConsultationLookupBtn = document.getElementById('btnBackToConsultationLookup');
        const startOcrCameraBtn = document.getElementById('btnStartOcrCamera');
        const closeOcrCameraBtn = document.getElementById('btnCloseOcrCamera');
        const ocrCameraIdle = document.getElementById('ocrCameraIdle');
        const ocrScanActions = document.getElementById('ocrScanActions');
        const applicantOcrDetectedContent = document.getElementById('applicantOcrDetectedContent');
        const assistedRoleSelect = document.getElementById('reg_user_type');
        const assistedRoleDisplay = document.getElementById('assistedRoleDisplay');
        const assistedRoleMenu = document.getElementById('assistedRoleMenu');
        const assistedRoleOptions = Array.from(document.querySelectorAll('.assisted-role-option'));
        const assistedRoleWrap = assistedRoleDisplay ? assistedRoleDisplay.closest('.assisted-role-wrap') : null;
        const assistedGenderSelect = document.getElementById('reg_gender');
        const assistedGenderDisplay = document.getElementById('assistedGenderDisplay');
        const assistedGenderMenu = document.getElementById('assistedGenderMenu');
        const assistedGenderOptions = Array.from(document.querySelectorAll('.assisted-gender-option'));
        const assistedGenderWrap = assistedGenderDisplay ? assistedGenderDisplay.closest('.assisted-gender-wrap') : null;
        const consultationDraftsUrl = '{{ url($basePrefix . '/walkin/consultation-drafts') }}';
        const consultationDraftsCount = document.getElementById('ocrConsultationDraftsCount');
        const consultationDraftsPreview = document.getElementById('ocrConsultationDraftsPreview');
        const consultationDraftsShell = document.querySelector('.ocr-consultation-drafts-shell');
        const consultationPatientResults = document.getElementById('consultationPatientResults');
        const consultationPatientLookupShell = document.querySelector('#applicantScanModal .manual-input-stack');
        const consultationSearchAgain = document.getElementById('consultationSearchAgain');
        let manualLookupSequence = 0;
        const viewAllConsultationDraftsButton = document.getElementById('btnViewAllConsultationDrafts');
        const consultationDraftsModal = document.getElementById('consultationDraftsModal');
        const closeConsultationDraftsButton = document.getElementById('closeConsultationDraftsModal');
        const consultationDraftsDialogList = document.getElementById('consultationDraftsDialogList');
        const consultationDraftSearch = document.getElementById('consultationDraftSearch');
        const refreshConsultationDraftsButton = document.getElementById('refreshConsultationDrafts');

        updateScanModeUI();

        function consultationDraftInitials(name) {
            return String(name || 'Patient')
                .trim()
                .split(/\s+/)
                .filter(Boolean)
                .slice(0, 2)
                .map(function (part) { return part.charAt(0).toUpperCase(); })
                .join('') || 'PT';
        }

        function consultationDraftAge(savedAt) {
            if (!savedAt) return 'Recently saved';

            const savedDate = new Date(savedAt);
            if (Number.isNaN(savedDate.getTime())) return 'Recently saved';

            const minutes = Math.max(0, Math.floor((Date.now() - savedDate.getTime()) / 60000));
            if (minutes < 1) return 'Just now';
            if (minutes < 60) return `${minutes} min${minutes === 1 ? '' : 's'} ago`;

            const hours = Math.floor(minutes / 60);
            if (hours < 24) return `${hours} hour${hours === 1 ? '' : 's'} ago`;

            const days = Math.floor(hours / 24);
            return `${days} day${days === 1 ? '' : 's'} ago`;
        }

        function buildConsultationDraftRow(draft, isDialogRow = false) {
            const row = document.createElement('article');
            row.className = isDialogRow ? 'consultation-drafts-dialog-row' : 'ocr-consultation-draft-row';
            row.dataset.search = String(draft.search || `${draft.name || ''} ${draft.identifier || ''}`).toLowerCase();
            row.title = `${draft.name || 'Patient'}\n${draft.identifier || 'No ID number'}\nSaved ${consultationDraftAge(draft.saved_at)}`;

            const avatar = document.createElement('span');
            avatar.className = isDialogRow ? 'consultation-drafts-dialog-avatar' : 'ocr-consultation-draft-avatar';
            avatar.textContent = consultationDraftInitials(draft.name);

            const person = document.createElement('div');
            person.className = isDialogRow ? 'consultation-drafts-dialog-person' : 'ocr-consultation-draft-person';
            const name = document.createElement('strong');
            name.textContent = draft.name || 'Patient';
            const identifier = document.createElement('span');
            identifier.textContent = draft.identifier || 'No ID number';
            person.append(name, identifier);

            const savedAt = document.createElement('span');
            savedAt.className = isDialogRow ? 'consultation-drafts-dialog-time' : 'ocr-consultation-draft-time';
            savedAt.textContent = consultationDraftAge(draft.saved_at);

            const resume = document.createElement('a');
            resume.className = isDialogRow ? 'consultation-drafts-dialog-resume' : 'ocr-consultation-draft-resume';
            resume.href = draft.resume_url || '#';
            resume.textContent = 'Resume';
            resume.dataset.loaderScope = 'screen';
            resume.setAttribute('aria-label', `Resume consultation draft for ${draft.name || 'patient'}`);

            row.append(avatar, person, savedAt, resume);
            return row;
        }

        function renderConsultationDrafts(drafts) {
            const items = Array.isArray(drafts) ? drafts : [];
            if (consultationDraftsCount) consultationDraftsCount.textContent = `${items.length} Total`;

            if (consultationDraftsPreview) {
                consultationDraftsPreview.replaceChildren();
                if (!items.length) {
                    const empty = document.createElement('div');
                    empty.className = 'ocr-consultation-drafts-empty';
                    empty.textContent = 'No consultation drafts found.';
                    consultationDraftsPreview.appendChild(empty);
                } else {
                    items.slice(0, 5).forEach(function (draft) {
                        consultationDraftsPreview.appendChild(buildConsultationDraftRow(draft));
                    });
                }
            }

            if (consultationDraftsDialogList) {
                consultationDraftsDialogList.replaceChildren();
                if (!items.length) {
                    const empty = document.createElement('div');
                    empty.className = 'consultation-drafts-empty-state';
                    empty.textContent = 'No consultation drafts found.';
                    consultationDraftsDialogList.appendChild(empty);
                } else {
                    items.forEach(function (draft) {
                        consultationDraftsDialogList.appendChild(buildConsultationDraftRow(draft, true));
                    });
                }
                filterConsultationDrafts();
            }
        }

        function filterConsultationDrafts() {
            if (!consultationDraftsDialogList) return;

            const query = String(consultationDraftSearch?.value || '').trim().toLowerCase();
            const rows = Array.from(consultationDraftsDialogList.querySelectorAll('.consultation-drafts-dialog-row'));
            let visibleRows = 0;
            rows.forEach(function (row) {
                const matches = !query || (row.dataset.search || '').includes(query);
                row.hidden = !matches;
                if (matches) visibleRows += 1;
            });

            const empty = consultationDraftsDialogList.querySelector('.consultation-drafts-empty-state');
            if (empty && rows.length) {
                empty.textContent = visibleRows ? '' : 'No consultation drafts match your search.';
                empty.hidden = visibleRows > 0;
            }
        }

        function refreshConsultationDrafts() {
            if (!consultationDraftsUrl || !consultationDraftsPreview) return Promise.resolve();

            if (refreshConsultationDraftsButton) refreshConsultationDraftsButton.disabled = true;

            return fetch(consultationDraftsUrl, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            })
                .then(function (response) { return response.json(); })
                .then(function (payload) {
                    if (!payload.success) throw new Error(payload.message || 'Unable to load consultation drafts.');
                    renderConsultationDrafts(payload.drafts || []);
                })
                .catch(function (error) {
                    console.error(error);
                    renderConsultationDrafts([]);
                })
                .finally(function () {
                    if (refreshConsultationDraftsButton) refreshConsultationDraftsButton.disabled = false;
                });
        }

        function openConsultationDraftsModal() {
            if (!consultationDraftsModal) return;
            consultationDraftsModal.hidden = false;
            consultationDraftsModal.classList.add('is-open');
            consultationDraftsModal.setAttribute('aria-hidden', 'false');
            if (consultationDraftSearch) consultationDraftSearch.value = '';
            refreshConsultationDrafts().finally(function () {
                consultationDraftSearch?.focus();
            });
        }

        function closeConsultationDraftsModal() {
            if (!consultationDraftsModal) return;
            consultationDraftsModal.classList.remove('is-open');
            consultationDraftsModal.setAttribute('aria-hidden', 'true');
            window.setTimeout(function () {
                if (!consultationDraftsModal.classList.contains('is-open')) consultationDraftsModal.hidden = true;
            }, 180);
        }

        if (viewAllConsultationDraftsButton) viewAllConsultationDraftsButton.addEventListener('click', openConsultationDraftsModal);
        if (closeConsultationDraftsButton) closeConsultationDraftsButton.addEventListener('click', closeConsultationDraftsModal);
        if (refreshConsultationDraftsButton) refreshConsultationDraftsButton.addEventListener('click', refreshConsultationDrafts);
        if (consultationDraftSearch) consultationDraftSearch.addEventListener('input', filterConsultationDrafts);
        if (consultationDraftsModal) consultationDraftsModal.addEventListener('click', function (event) {
            if (event.target === consultationDraftsModal) closeConsultationDraftsModal();
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && consultationDraftsModal?.classList.contains('is-open')) {
                closeConsultationDraftsModal();
            }
        });
        refreshConsultationDrafts();

        function getDestinationLabel() {
            return intakeTarget === 'assessment' ? 'applicant record' : 'consultation form';
        }

        function syncAssistedRoleDisplay() {
            if (!assistedRoleSelect || !assistedRoleDisplay) return;

            const selectedValue = assistedRoleSelect.value || '';
            const selectedText = selectedValue
                ? (assistedRoleSelect.options[assistedRoleSelect.selectedIndex]?.text || selectedValue)
                : 'Select patient role';

            assistedRoleDisplay.textContent = selectedText;

            assistedRoleOptions.forEach(function (option) {
                option.classList.toggle('is-selected', option.dataset.roleValue === selectedValue);
            });
        }

        function setAssistedRoleOpenState(isOpen) {
            if (!assistedRoleWrap || !assistedRoleDisplay) return;

            assistedRoleWrap.classList.toggle('is-open', isOpen);
            assistedRoleDisplay.classList.toggle('is-open', isOpen);
            assistedRoleDisplay.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }

        function syncAssistedGenderDisplay() {
            if (!assistedGenderSelect || !assistedGenderDisplay) return;

            const selectedValue = assistedGenderSelect.value || '';
            const selectedText = selectedValue
                ? (assistedGenderSelect.options[assistedGenderSelect.selectedIndex]?.text || selectedValue)
                : 'Select sex / gender';

            assistedGenderDisplay.textContent = selectedText;

            assistedGenderOptions.forEach(function (option) {
                option.classList.toggle('is-selected', option.dataset.genderValue === selectedValue);
            });
        }

        function setAssistedGenderOpenState(isOpen) {
            if (!assistedGenderWrap || !assistedGenderDisplay) return;

            assistedGenderWrap.classList.toggle('is-open', isOpen);
            assistedGenderDisplay.classList.toggle('is-open', isOpen);
            assistedGenderDisplay.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }

        function getScannerVideoElement() {
            return document.querySelector('#readerScan video');
        }

        function isOcrMode() {
            return true;
        }

        function attachVideoTrack() {
            const video = getScannerVideoElement();
            if (!video || !video.srcObject) {
                return;
            }

            const tracks = video.srcObject.getVideoTracks ? video.srcObject.getVideoTracks() : [];
            currentVideoTrack = tracks.length ? tracks[0] : null;
        }

        function stopLiveOcr() {
            if (liveOcrInterval) {
                window.clearInterval(liveOcrInterval);
                liveOcrInterval = null;
            }
        }

        function startLiveOcr() {
            if (!isOcrMode() || liveOcrInterval) {
                return;
            }

            liveOcrInterval = window.setInterval(function () {
                const video = getScannerVideoElement();

                if (!isOcrMode() || ocrInFlight || !video || video.readyState < 2) {
                    return;
                }

                captureAndAnalyzeId(true);
            }, liveOcrIntervalMs);
        }

        function setOcrCameraState(isActive, isStarting = false) {
            if (applicantScanModal) {
                applicantScanModal.classList.toggle('is-camera-starting', isStarting);
                applicantScanModal.classList.toggle('is-camera-unavailable', !isActive && !isStarting && applicantScanModal.classList.contains('is-camera-mode'));
            }
            if (startOcrCameraBtn) {
                startOcrCameraBtn.disabled = isActive || isStarting;
                startOcrCameraBtn.textContent = isStarting ? 'Opening Camera...' : 'Start Camera';
            }
            if (closeOcrCameraBtn) closeOcrCameraBtn.disabled = !isActive;
            if (ocrCameraIdle) ocrCameraIdle.classList.toggle('is-hidden', isActive);
            if (ocrCameraIdle && isStarting) {
                ocrCameraIdle.textContent = 'Opening camera...';
            }
            if (ocrCameraIdle && !isActive && !isStarting) {
                ocrCameraIdle.textContent = 'Camera is Closed. Select Start Camera when you are ready to scan the physical ID.';
            }
            if (ocrScanActions) ocrScanActions.style.display = isActive ? 'flex' : 'none';
            if (applicantOcrDetectedContent) applicantOcrDetectedContent.style.display = isActive ? 'block' : 'none';
        }

        async function startMainScanner() {
            if (mainScanner) {
                return;
            }

            setOcrCameraState(false, true);
            mainScanner = createScanner("readerScan");
            const openingScanner = mainScanner;

            try {
                await openingScanner.start(
                    { facingMode: "environment" },
                    scannerConfig,
                    (decodedText) => {
                        if (isOcrMode()) {
                            return;
                        }

                        verifyUser(decodedText);
                    }
                );
                if (!applicantScanModal?.classList.contains('show') || (applicantScanModal.classList.contains('is-consultation-workspace') && !applicantScanModal.classList.contains('is-camera-mode'))) {
                    await openingScanner.stop().catch(() => {});
                    if (mainScanner === openingScanner) mainScanner = null;
                    currentVideoTrack = null;
                    setOcrCameraState(false);
                    return;
                }
                attachVideoTrack();
                setOcrCameraState(true);
                buildStatus('Live OCR is scanning. Hold the physical ID steady inside the frame.', 'info');
                $('#ocrConfidenceText').text('Patient ID confidence will appear after scanning.');
                startLiveOcr();
            } catch (error) {
                mainScanner = null;
                currentVideoTrack = null;
                setOcrCameraState(false);
                if (ocrCameraIdle) {
                    ocrCameraIdle.textContent = 'The camera could not be opened. Check browser camera permission, then try again.';
                }
                console.warn(error);
            }
        }

        function stopMainScanner() {
            stopLiveOcr();
            if (mainScanner) {
                if (startOcrCameraBtn) {
                    startOcrCameraBtn.disabled = true;
                    startOcrCameraBtn.textContent = 'Closing Camera...';
                }
                if (closeOcrCameraBtn) closeOcrCameraBtn.disabled = true;
                if (ocrScanActions) ocrScanActions.style.display = 'none';
                if (applicantOcrDetectedContent) applicantOcrDetectedContent.style.display = 'none';
                mainScanner.stop().catch(() => {}).finally(() => {
                    mainScanner = null;
                    currentVideoTrack = null;
                    setOcrCameraState(false);
                });
            } else {
                currentVideoTrack = null;
                setOcrCameraState(false);
            }
        }

        function buildStatus(message, type = 'info', extra = '') {
            const $status = $('#ocrStatus');
            $status.removeClass('info success error').addClass(type).html(`${message}${extra ? `<div class="ocr-meta">${extra}</div>` : ''}`);
            if (type === 'error') {
                showFinalReviewErrorModal(`${message}${extra ? ` ${extra}` : ''}`);
            }
        }

        function normalizeSpaces(value) {
            return (value || '').replace(/\s+/g, ' ').trim();
        }

        function cleanOcrLine(value) {
            return normalizeSpaces((value || '').replace(/[^\w\s-]/g, ' '));
        }

        function extractStudentNumber(text, focusedText = '') {
            const normalized = `${focusedText} ${text}`.replace(/\s+/g, ' ').toUpperCase();
            const patterns = [
                /\b20\d{2}\s*-\s*\d{5}\s*-\s*[A-Z]{2}\s*-\s*\d\b/,
                /\b20\d{2}-\d{3}-\d{3}\b/,
                /\b\d{4}-\d{3}-\d{3}\b/,
                /\b\d{4}\s*-\s*\d{3}\s*-\s*\d{3}\b/,
                /\b20\d{2}\d{6}\b/,
                /\b20\d{2}\d{5}[A-Z]{2}\d\b/
            ];

            for (const pattern of patterns) {
                const match = normalized.match(pattern);
                if (match) {
                    const compact = match[0].replace(/\s+/g, '').toUpperCase();

                    if (/^20\d{2}\d{5}[A-Z]{2}\d$/.test(compact)) {
                        return `${compact.slice(0, 4)}-${compact.slice(4, 9)}-${compact.slice(9, 11)}-${compact.slice(11, 12)}`;
                    }

                    if (/^20\d{10}$/.test(compact)) {
                        return `${compact.slice(0, 4)}-${compact.slice(4, 7)}-${compact.slice(7, 10)}`;
                    }

                    return compact;
                }
            }

            return '';
        }

        function isLikelyNameLine(line, allowSingleToken = false) {
            const cleaned = line.replace(/[^A-Za-z\s]/g, '').trim();
            const upper = cleaned.toUpperCase();
            const tokens = upper.split(' ').filter(Boolean);

            if (!tokens.length) {
                return false;
            }

            if (!allowSingleToken && tokens.length < 2) {
                return false;
            }

            if (tokens.length > 5) {
                return false;
            }

            if (tokens.some(token => ocrSkipWords.includes(token))) {
                return false;
            }

            if (tokens.some(token => token.length < 2 && !['R', 'J'].includes(token))) {
                return false;
            }

            if (!tokens.every(token => /^[A-Z]+$/.test(token))) {
                return false;
            }

            return true;
        }

        function extractStudentName(text, focusedText = '') {
            const lines = `${focusedText}\n${text}`
                .split(/\r?\n/)
                .map(line => cleanOcrLine(line))
                .filter(Boolean);
            const uniqueLines = [];

            lines.forEach((line) => {
                const upper = line.toUpperCase();
                if (!uniqueLines.includes(upper) && !/\d/.test(upper)) {
                    uniqueLines.push(upper);
                }
            });

            for (let i = 0; i < uniqueLines.length - 1; i += 1) {
                const topLine = uniqueLines[i];
                const nextLine = uniqueLines[i + 1];

                if (isLikelyNameLine(topLine, false) && isLikelyNameLine(nextLine, true)) {
                    return `${topLine} ${nextLine}`.replace(/\s+/g, ' ').trim();
                }
            }

            const singleLineCandidate = uniqueLines.find(line => isLikelyNameLine(line, false));
            if (singleLineCandidate) {
                return singleLineCandidate;
            }

            const twoSingleTokenLines = uniqueLines.filter(line => isLikelyNameLine(line, true)).slice(0, 2);
            if (twoSingleTokenLines.length === 2) {
                return twoSingleTokenLines.join(' ');
            }

            return '';
        }

        function updateDetectedFields(studentNumber, studentName, confidence, isLocked = false, allowNameAutofill = false) {
            if (studentNumber && (!manualStudentNumberEdited || $('#ocr_student_number').val().trim() === '')) {
                $('#ocr_student_number').val(studentNumber);
            }

            if (allowNameAutofill && studentName && !ocrNameLocked && (!manualStudentNameEdited || $('#ocr_student_name').val().trim() === '')) {
                $('#ocr_student_name').val(studentName);
                ocrNameLocked = true;
            }

            $('#ocrConfidenceText').text(confidence ? `Patient ID confidence: ${confidence}%` : 'Patient ID confidence will appear here after analysis.');
            $('#ocrResultPanel').show();
            $('#btnConfirmOcr').prop('disabled', !($('#ocr_student_number').val().trim() && $('#ocr_student_name').val().trim()));
            $('#ocrLockBadge').toggle(isLocked);
        }

        function requestMatchedNamePreview(studentNumber, extractedName = '', onApplied = null) {
            const normalizedStudentNumber = (studentNumber || '').trim();
            if (!normalizedStudentNumber || lastPreviewedStudentNumber === normalizedStudentNumber) {
                return;
            }

            lastPreviewedStudentNumber = normalizedStudentNumber;

            $.get("{{ url($basePrefix . '/walkin/get-student') }}", {
                student_id: normalizedStudentNumber,
                student_name: extractedName,
                preview_only: 1,
                intake_target: intakeTarget
            }, function(res) {
                if (res.status !== 'preview' || !res.student_name) {
                    return;
                }

                $('#ocr_student_name').val(res.student_name);
                $('#btnConfirmOcr').prop('disabled', !($('#ocr_student_number').val().trim() && $('#ocr_student_name').val().trim()));
                $('#ocrLockBadge').show().text('Matched in records');

                if (typeof onApplied === 'function') {
                    onApplied(res);
                }
            });
        }

        function attemptAutoProceed(studentNumber, studentName) {
            const normalizedStudentNumber = (studentNumber || '').trim();
            const normalizedStudentName = (studentName || '').trim();
            const autoProceedKey = `${normalizedStudentNumber}|${normalizedStudentName}`;

            if (!normalizedStudentNumber || !normalizedStudentName || autoProceedInFlight || lastAutoProceedKey === autoProceedKey) {
                return;
            }

            autoProceedInFlight = true;
            lastAutoProceedKey = autoProceedKey;
            buildStatus(`Patient ID Number and name matched. Opening the ${getDestinationLabel()} now.`, 'success', 'Auto proceed');
            verifyUser(normalizedStudentNumber, normalizedStudentName, true);
        }

        function requestStudentNumberPreviewByName(studentName, onApplied = null) {
            const normalizedStudentName = (studentName || '').trim();
            if (!normalizedStudentName || lastPreviewedStudentName === normalizedStudentName) {
                return;
            }

            lastPreviewedStudentName = normalizedStudentName;

            $.get("{{ url($basePrefix . '/walkin/get-student') }}", {
                student_id: '',
                student_name: normalizedStudentName,
                preview_only: 1,
                intake_target: intakeTarget
            }, function(res) {
                if (res.status !== 'preview' || !res.student_number) {
                    return;
                }

                $('#ocr_student_number').val(res.student_number);
                if (res.student_name && (!manualStudentNameEdited || $('#ocr_student_name').val().trim() === '')) {
                    $('#ocr_student_name').val(res.student_name);
                }
                $('#btnConfirmOcr').prop('disabled', !($('#ocr_student_number').val().trim() && $('#ocr_student_name').val().trim()));
                $('#ocrLockBadge').show().text('Matched by name');

                if (typeof onApplied === 'function') {
                    onApplied(res);
                }
            });
        }

        async function getOcrWorker() {
            if (!ocrWorkerPromise) {
                ocrWorkerPromise = (async () => {
                    const worker = await Tesseract.createWorker('eng', 1, {
                        workerPath: 'https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/worker.min.js',
                        corePath: 'https://cdn.jsdelivr.net/npm/tesseract.js-core@5.1.1',
                        langPath: 'https://cdn.jsdelivr.net/npm/@tesseract.js-data/eng/4.0.0_best_int',
                    });

                    if (typeof worker.setParameters === 'function') {
                        await worker.setParameters({
                            preserve_interword_spaces: '1',
                        });
                    }

                    return worker;
                })().catch((error) => {
                    ocrWorkerPromise = null;
                    throw error;
                });
            }

            return ocrWorkerPromise;
        }

        function capturePreparedIdCanvas(preprocess = true) {
            const video = getScannerVideoElement();
            if (!video || video.readyState < 2) {
                return null;
            }

            const canvas = document.getElementById('ocrCanvas');
            const context = canvas.getContext('2d', { willReadFrequently: true });
            const width = video.videoWidth || 1280;
            const height = video.videoHeight || 720;
            const outputWidth = Math.max(720, Math.floor(width * ocrCanvasScale));
            const outputHeight = Math.max(405, Math.floor(height * ocrCanvasScale));

            canvas.width = outputWidth;
            canvas.height = outputHeight;
            context.drawImage(video, 0, 0, width, height, 0, 0, outputWidth, outputHeight);

            if (!preprocess) {
                return canvas;
            }

            const imageData = context.getImageData(0, 0, outputWidth, outputHeight);
            const data = imageData.data;

            for (let i = 0; i < data.length; i += 4) {
                const grayscale = (data[i] * 0.299) + (data[i + 1] * 0.587) + (data[i + 2] * 0.114);
                const softened = Math.max(0, Math.min(255, ((grayscale - 128) * 1.28) + 128 + 10));
                data[i] = softened;
                data[i + 1] = softened;
                data[i + 2] = softened;
            }

            context.putImageData(imageData, 0, 0);

            return canvas;
        }

        function captureStudentNumberCanvas() {
            const sourceCanvas = capturePreparedIdCanvas(true);
            if (!sourceCanvas) {
                return null;
            }

            const width = sourceCanvas.width;
            const height = sourceCanvas.height;
            const numberZoneCanvas = document.createElement('canvas');
            const zoneWidth = Math.floor(width * 0.72);
            const zoneHeight = Math.floor(height * 0.18);
            const zoneX = Math.floor((width - zoneWidth) / 2);
            const zoneY = Math.floor(height * 0.48);

            numberZoneCanvas.width = zoneWidth;
            numberZoneCanvas.height = zoneHeight;
            numberZoneCanvas.getContext('2d', { willReadFrequently: true }).drawImage(
                sourceCanvas,
                zoneX,
                zoneY,
                zoneWidth,
                zoneHeight,
                0,
                0,
                zoneWidth,
                zoneHeight
            );

            return numberZoneCanvas;
        }

        async function captureAndAnalyzeId(isAutoPass = false) {
            const canvas = capturePreparedIdCanvas(true);
            const studentNumberCanvas = captureStudentNumberCanvas();
            if (!canvas || !studentNumberCanvas) {
                if (!isAutoPass) {
                    buildStatus('Camera preview is not ready yet. Please wait a moment, then try again.', 'error');
                }
                return;
            }
            ocrInFlight = true;
            $('#btnRunOcr').prop('disabled', true).text(isAutoPass ? 'Live OCR Running...' : 'Analyzing ID...');

            if (!isAutoPass) {
                buildStatus('Analyzing the camera image and extracting the student data now.', 'info');
            }

            try {
                const worker = await getOcrWorker();
                const [fullResult, numberResult] = await Promise.all([
                    worker.recognize(canvas),
                    worker.recognize(studentNumberCanvas),
                ]);
                const fullText = fullResult.data.text || '';
                const numberText = numberResult.data.text || '';
                const studentNumber = extractStudentNumber(`${numberText} ${fullText}`, numberText);
                const studentName = extractStudentName(fullText, fullText);
                const confidence = Math.round(((numberResult.data.confidence || 0) * 0.8) + ((fullResult.data.confidence || 0) * 0.2));
                const hasNumberCandidate = studentNumber !== '';
                const hasNameCandidate = studentName !== '';

                if (hasNumberCandidate && studentNumber === lastStudentNumberCandidate) {
                    studentNumberStableCount += 1;
                } else if (hasNumberCandidate) {
                    lastStudentNumberCandidate = studentNumber;
                    studentNumberStableCount = 1;
                } else {
                    lastStudentNumberCandidate = '';
                    studentNumberStableCount = 0;
                }

                if (hasNameCandidate && studentName === lastStudentNameCandidate) {
                    studentNameStableCount += 1;
                } else if (hasNameCandidate) {
                    lastStudentNameCandidate = studentName;
                    studentNameStableCount = 1;
                } else {
                    lastStudentNameCandidate = '';
                    studentNameStableCount = 0;
                }

                const allowNameAutofill = hasNameCandidate && studentNameStableCount >= 2;
                const stableStudentNumber = hasNumberCandidate && studentNumberStableCount >= 2 ? studentNumber : '';
                const stableStudentName = allowNameAutofill ? studentName : '';
                const signature = `${stableStudentNumber}|${stableStudentName}|${confidence}`;
                const isStableCandidate = stableStudentNumber !== '' || stableStudentName !== '';

                if (isStableCandidate && signature === lastOcrSignature) {
                    ocrLockCount += 1;
                } else if (isStableCandidate) {
                    ocrLockCount = 1;
                } else {
                    ocrLockCount = 0;
                }

                const isLocked = ocrLockCount >= 2 && isStableCandidate;

                updateDetectedFields(stableStudentNumber || studentNumber, stableStudentName, confidence, isLocked, allowNameAutofill);

                if (stableStudentNumber) {
                    requestMatchedNamePreview(stableStudentNumber, stableStudentName || studentName, function(preview) {
                        if (preview.name_matches === false) {
                            buildStatus('Patient ID Number matched an official record, but the scanned name still looks different. Please review the card before continuing.', 'info', 'Record name applied');
                        } else {
                            buildStatus('Patient ID Number matched an official record and the system applied the saved name automatically. Please review before continuing.', 'success', 'Record name applied');
                            attemptAutoProceed(
                                stableStudentNumber,
                                ($('#ocr_student_name').val() || preview.student_name || stableStudentName || studentName)
                            );
                        }
                    });

                    if (signature !== lastOcrSignature || !isAutoPass) {
                        buildStatus(
                            isLocked
                                ? 'Live OCR locked onto the card. Please review the extracted Patient ID Number and name before continuing.'
                                : allowNameAutofill
                                    ? 'Live OCR found a stable Patient ID Number and a usable name guess. Please review the extracted fields below.'
                                    : 'Live OCR found a stable Patient ID Number. The system is matching the saved name now.',
                            'success',
                            `Patient ID confidence ${confidence}%`
                        );
                        lastOcrSignature = signature;
                    }
                } else if (stableStudentName) {
                    if (signature !== lastOcrSignature) {
                        buildStatus(
                            'The name is stable now. Keep the ID steady and we will keep reading the Patient ID Number.',
                            'info',
                            `Patient ID confidence ${confidence}%`
                        );
                        lastOcrSignature = signature;
                    }
                } else if (isAutoPass && !aiAssistCooldown) {
                    aiAssistCooldown = true;
                    window.setTimeout(function() {
                        aiAssistCooldown = false;
                    }, 7000);
                    verifyWithAi(true);
                } else if (!isAutoPass) {
                    buildStatus('OCR could not confidently read the Patient ID Number yet. You can keep the card steady, use AI reading, or type it manually.', 'error', `Patient ID confidence ${confidence}%`);
                }
            } catch (error) {
                if (!isAutoPass) {
                    buildStatus('OCR analysis failed on this capture. Please try again or use manual entry.', 'error');
                }
            } finally {
                ocrInFlight = false;
                $('#btnRunOcr').prop('disabled', false).text('Capture & Analyze ID');
            }
        }

        function verifyWithAi(isAutoAssist = false) {
            const canvas = capturePreparedIdCanvas(false);
            if (!canvas) {
                buildStatus('Camera preview is not ready yet. Please wait a moment, then try AI Patient ID reading again.', 'error');
                return;
            }

            $('#btnRunAiOcr').prop('disabled', true).text('Reading Patient ID...');
            buildStatus(
                isAutoAssist
                    ? 'Live OCR needs help, so we are sending the current camera image to AI to extract the Patient ID Number.'
                    : 'Sending the current camera image to AI to extract the Patient ID Number.',
                'info'
            );

            $.ajax({
                url: "{{ url($basePrefix . '/walkin/verify-id-ai') }}",
                method: 'POST',
                data: {
                    _token: "{{ csrf_token() }}",
                    image_data: canvas.toDataURL('image/jpeg', 0.84),
                },
                success: function(res) {
                    const studentNumber = (res.student_number || '').trim();
                    const studentName = (res.student_name || '').trim();
                    const note = (res.confidence_note || 'AI Patient ID reading completed.').trim();

                    if (studentNumber) {
                        $('#ocr_student_number').val(studentNumber);
                    }

                    $('#ocrResultPanel').show();
                    $('#btnConfirmOcr').prop('disabled', !(studentNumber && $('#ocr_student_name').val().trim()));
                    $('#ocrLockBadge').show().text('AI Read');

                    if (studentNumber) {
                        requestMatchedNamePreview(studentNumber, '', function(preview) {
                            if (preview && preview.student_name) {
                                buildStatus('AI read the Patient ID Number and the system filled the saved name from records. Please review before continuing.', 'success', 'AI + records');
                                attemptAutoProceed(studentNumber, preview.student_name);
                                return;
                            }

                            if (studentName) {
                                $('#ocr_student_name').val(studentName);
                            }

                            $('#btnConfirmOcr').prop('disabled', !(studentNumber && $('#ocr_student_name').val().trim()));
                            buildStatus(note, 'success', 'AI assist');
                            attemptAutoProceed(studentNumber, $('#ocr_student_name').val().trim());
                        });
                    } else if (studentName) {
                        $('#ocr_student_name').val(studentName);
                        $('#btnConfirmOcr').prop('disabled', !(studentNumber && $('#ocr_student_name').val().trim()));
                        buildStatus(note, 'info', 'AI assist');
                    } else {
                        buildStatus(note, 'error', 'AI assist');
                    }
                },
                error: function(xhr) {
                    const response = xhr.responseJSON || {};
                    buildStatus(response.message || 'AI Patient ID reading could not complete right now. Please keep using OCR or manual review.', 'error');
                },
                complete: function() {
                    $('#btnRunAiOcr').prop('disabled', false).text('Reading Patient ID');
                }
            });
        }

        function setManualLookupStatus(type, message) {
            const status = document.getElementById('manualLookupStatus');
            if (!status) return;

            const isConsultationLookup = Boolean(status.closest('#applicantScanModal'));
            status.className = 'manual-lookup-status is-visible is-' + type + (isConsultationLookup ? ' has-clinic-lookup-card' : '');
            status.replaceChildren();

            if (isConsultationLookup) {
                status.innerHTML = `
                    <div class="clinic-lookup-loader">
                        <div class="clinic-lookup-loader-head">
                            <span class="clinic-lookup-loader-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="10.75" cy="10.75" r="6.75"/><path d="m16 16 4 4M8.5 10.75h4.5m-2.25-2.25V13" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                            <h5 class="clinic-lookup-loader-title"></h5>
                            <span class="clinic-lookup-loader-badge"></span>
                        </div>
                        <div class="clinic-lookup-loader-progress" aria-hidden="true"></div>
                        <ol class="clinic-lookup-loader-steps"></ol>
                        <p class="clinic-lookup-loader-help"></p>
                    </div>`;
                const title = status.querySelector('.clinic-lookup-loader-title');
                const badge = status.querySelector('.clinic-lookup-loader-badge');
                const steps = status.querySelector('.clinic-lookup-loader-steps');
                const help = status.querySelector('.clinic-lookup-loader-help');
                const addStep = (label, state, icon) => {
                    const item = document.createElement('li');
                    item.className = state;
                    const marker = document.createElement('span');
                    marker.setAttribute('aria-hidden', 'true');
                    marker.textContent = icon;
                    item.append(marker, document.createTextNode(label));
                    steps.appendChild(item);
                };
                if (type === 'validating') {
                    title.textContent = 'Searching Clinic Records';
                    badge.textContent = 'IN PROGRESS';
                    addStep('Validating Patient ID...', 'is-active', '◉');
                    help.textContent = 'Checking the Patient ID format.';
                } else if (type === 'matching' || type === 'loading') {
                    title.textContent = 'Searching Clinic Records';
                    badge.textContent = 'IN PROGRESS';
                    addStep('Patient ID validated', 'is-complete', '✓');
                    addStep('Matching patient records...', 'is-active', '◉');
                    help.textContent = 'Please wait while we search the local clinic database.';
                } else if (type === 'opening' || type === 'success') {
                    title.textContent = 'Patient Record Found';
                    badge.textContent = type === 'opening' ? 'OPENING' : 'FOUND';
                    addStep('Patient ID validated', 'is-complete', '✓');
                    addStep('Matching patient records complete', 'is-complete', '✓');
                    addStep(type === 'opening' ? 'Opening consultation record...' : 'Record found', type === 'opening' ? 'is-active' : 'is-complete', type === 'opening' ? '◉' : '✓');
                    help.textContent = message;
                } else if (type === 'invalid') {
                    title.textContent = 'Check Patient ID';
                    badge.textContent = 'REVIEW';
                    addStep('Validating Patient ID...', 'is-error', '⊖');
                    help.textContent = message;
                } else {
                    title.textContent = 'Clinic Record Lookup Failed';
                    badge.textContent = 'REVIEW';
                    addStep('Patient ID validated', 'is-complete', '✓');
                    addStep('Matching patient records...', 'is-error', '⊖');
                    help.textContent = message;
                }
                return;
            }

            if (type === 'loading') {
                const spinner = document.createElement('span');
                spinner.className = 'spinner';
                spinner.setAttribute('aria-hidden', 'true');
                status.appendChild(spinner);
            }

            const copy = document.createElement('span');
            copy.textContent = message;
            status.appendChild(copy);

            if (type === 'error') {
                showFinalReviewErrorModal(message);
            }
        }

        function isSupportedClinicIdNumber(value) {
            const normalized = String(value || '').trim().toUpperCase();
            if (!normalized) return false;

            const studentNumberPattern = /^\d{4}-\d{5}-[A-Z]{2}-\d+$/;
            const employeeNumberPattern = /^[A-Z0-9-]{1,120}$/;

            return studentNumberPattern.test(normalized) || employeeNumberPattern.test(normalized);
        }

        function clearConsultationPatientResults() {
            manualLookupSequence += 1;
            consultationPatientResults?.replaceChildren();
            consultationPatientResults?.setAttribute('hidden', '');
            consultationPatientLookupShell?.classList.remove('is-showing-patients');
        }

        function showConsultationPatientResults(candidates) {
            if (!consultationPatientResults || !consultationPatientLookupShell) return;
            consultationPatientResults.replaceChildren();
            if (candidates.length > 1) {
                const heading = document.createElement('div');
                heading.className = 'consultation-patient-results-heading';
                heading.textContent = `${candidates.length} matching patient records — review before consulting`;
                consultationPatientResults.appendChild(heading);
            }
            candidates.forEach((patient) => {
                const card = document.createElement('article');
                card.className = 'consultation-patient-card';
                const header = document.createElement('div');
                header.className = 'consultation-patient-card-head';
                const title = document.createElement('strong');
                title.className = 'consultation-patient-card-title';
                const check = document.createElement('span');
                check.className = 'consultation-patient-check';
                check.setAttribute('aria-hidden', 'true');
                check.textContent = '✓';
                title.append(check, document.createTextNode('Patient Found'));
                const verified = document.createElement('span');
                verified.className = 'consultation-patient-verified';
                verified.innerHTML = '<span aria-hidden="true">✓</span>Verified';
                header.append(title, verified);
                const body = document.createElement('div');
                body.className = 'consultation-patient-card-body';
                const photoWrap = document.createElement('div');
                photoWrap.className = 'consultation-patient-photo-wrap';
                const photo = patient.photo_url ? document.createElement('img') : document.createElement('span');
                photo.className = 'consultation-patient-photo';
                if (patient.photo_url) {
                    photo.src = patient.photo_url;
                    photo.alt = `${patient.name} profile photo`;
                    photo.addEventListener('error', () => { photo.replaceWith(Object.assign(document.createElement('span'), { className: 'consultation-patient-photo', textContent: consultationDraftInitials(patient.name) })); }, { once: true });
                } else {
                    photo.textContent = consultationDraftInitials(patient.name);
                }
                photoWrap.appendChild(photo);
                const information = document.createElement('div');
                information.className = 'consultation-patient-information';
                const addLine = (className, value) => {
                    const line = document.createElement('div');
                    line.className = className;
                    line.textContent = value || '';
                    information.appendChild(line);
                };
                addLine('consultation-patient-name', patient.name);
                const identifierLabel = String(patient.user_type || '').toLowerCase() === 'student' ? 'Student ID' : 'Patient ID';
                addLine('consultation-patient-identifier', `${identifierLabel}: ${patient.identifier || 'Not specified'}`);
                const divider = document.createElement('div');
                divider.className = 'consultation-patient-divider';
                information.appendChild(divider);
                addLine('consultation-patient-program-label', 'Program');
                addLine('consultation-patient-program', patient.course || 'Not specified');
                addLine('consultation-patient-type', patient.user_type || 'Patient');
                body.append(photoWrap, information);
                const footer = document.createElement('div');
                footer.className = 'consultation-patient-card-footer';
                const consult = document.createElement('a');
                consult.className = 'consultation-patient-consult';
                consult.href = patient.consult_url;
                consult.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v6a4 4 0 0 0 8 0V3M5 3h4m4 0h4M11 13v2a5 5 0 0 0 10 0v-2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="21" cy="11" r="2"/></svg><span>Consult Patient</span>';
                consult.addEventListener('click', () => setManualLookupStatus('opening', `Opening ${patient.name}'s consultation record...`));
                footer.appendChild(consult);
                card.append(header, body, footer);
                consultationPatientResults.appendChild(card);
            });
            consultationPatientResults.removeAttribute('hidden');
            consultationPatientLookupShell.classList.add('is-showing-patients');
        }

        consultationSearchAgain?.addEventListener('click', function () {
            clearConsultationPatientResults();
            const input = document.getElementById('student_id_manual');
            if (input) {
                input.value = '';
                input.focus();
            }
            $('#manualFindBtn').prop('disabled', true).attr('aria-label', 'Find record');
            const status = document.getElementById('manualLookupStatus');
            if (status) {
                status.className = 'manual-lookup-status';
                status.replaceChildren();
            }
        });

        function lookupConsultationCandidates(normalizedId) {
            clearConsultationPatientResults();
            const sequence = manualLookupSequence;
            setManualLookupStatus('validating', '');
            $('#manualFindBtn').prop('disabled', true).attr('aria-label', 'Finding record');
            window.setTimeout(() => {
                if (sequence !== manualLookupSequence) return;
                setManualLookupStatus('matching', '');
                $.get("{{ url($basePrefix . '/walkin/consultation-candidates') }}", { patient_id: normalizedId })
                    .done((response) => {
                        if (sequence !== manualLookupSequence) return;
                        const candidates = Array.isArray(response.candidates) ? response.candidates : [];
                        if (candidates.length) {
                            showConsultationPatientResults(candidates);
                            setManualLookupStatus('success', `${candidates.length} record${candidates.length === 1 ? '' : 's'} found. Review the profile and select Consult.`);
                        } else {
                            setManualLookupStatus('error', 'No local patient record matched that ID number. Check the number and try again.');
                        }
                    })
                    .fail(() => { if (sequence === manualLookupSequence) setManualLookupStatus('error', 'Unable to check local clinic records right now. Please try again.'); })
                    .always(() => { if (sequence === manualLookupSequence) $('#manualFindBtn').prop('disabled', false).attr('aria-label', 'Find record'); });
            }, 250);
        }

        function verifyUser(id, studentName = '', autoProceed = false, verificationSource = 'ocr') {
            const isManualLookup = verificationSource === 'manual';
            const normalizedId = String(id || '').trim();

            if (!isSupportedClinicIdNumber(normalizedId)) {
                const invalidMessage = 'Enter a valid Patient ID Number from local clinic records.';
                if (isManualLookup) {
                    setManualLookupStatus('invalid', invalidMessage);
                    $('#manualFindBtn').prop('disabled', false).attr('aria-label', 'Find record');
                } else {
                    buildStatus(invalidMessage, 'error');
                }
                return;
            }

            if (isManualLookup && intakeTarget === 'consultation') {
                lookupConsultationCandidates(normalizedId);
                return;
            }

            if (isManualLookup) {
                setManualLookupStatus('loading', 'Checking local clinic records...');
                $('#manualFindBtn').prop('disabled', true).attr('aria-label', 'Finding record');
            } else {
                $('#scan-loading').css('display', 'flex');
            }
            $('#notification').html('');
            $.get("{{ url($basePrefix . '/walkin/get-student') }}", {
                student_id: normalizedId,
                student_name: studentName,
                intake_target: intakeTarget,
                lookup_scope: 'clinic_local'
            }, function(res) {
                if (!isManualLookup) $('#scan-loading').hide();
                autoProceedInFlight = false;
                if (res.status === 'found') {
                    if (isManualLookup) setManualLookupStatus('success', 'Record found. Opening the local clinic record...');
                    window.location.href = res.redirect_url;
                } else if (res.status === 'name_mismatch') {
                    const candidateName = res.candidate && res.candidate.name ? res.candidate.name : 'Saved patient name';
                    const candidateNumber = res.candidate && res.candidate.student_number ? res.candidate.student_number : normalizedId;
                    if (isManualLookup) {
                        setManualLookupStatus('error', `Record ${candidateNumber} was found, but the supplied name does not match ${candidateName}.`);
                    } else {
                        buildStatus(`We found ${candidateNumber}, but the extracted name did not match the saved record (${candidateName}). Please review the OCR result before continuing.`, 'error');
                        $('#ocrResultPanel').show();
                    }
                } else {
                    const failureMessage = res.message
                        ? res.message
                        : `No local patient record found for Patient ID Number ${normalizedId}. Please check the number and try again.`;

                    if (isManualLookup) {
                        setManualLookupStatus('error', failureMessage);
                        return;
                    }

                    if (autoProceed) {
                        buildStatus(`Auto proceed stopped: ${failureMessage}`, 'info');
                        return;
                    }

                    $('#notification').html(`<p class="walkin-lookup-failure">${failureMessage}</p>`);

                    if(mainScanner) {
                        mainScanner.stop().then(() => {
                            mainScanner = null;
                            currentVideoTrack = null;
                            stopLiveOcr();
                            if (confirm(`${failureMessage}\n\nOpen Assisted Intake instead?`)) {
                                showRegisterUI(id);
                            } else { window.location.reload(); }
                        });
                    }
                }
            }).fail(() => {
                if (isManualLookup) {
                    setManualLookupStatus('error', 'Unable to check local clinic records right now. Please try again.');
                } else {
                    $('#scan-loading').hide();
                }
                autoProceedInFlight = false;
            }).always(() => {
                if (isManualLookup) {
                    $('#manualFindBtn').prop('disabled', normalizedId === '').attr('aria-label', 'Find record');
                }
            });
        }

        function showRegisterUI(scannedId = '') {
            $('#scanForm').hide();
            $('#registerForm').show();
            $('#headerTitle').text('Assisted Intake Ready');
            $('#headerIcon').text('ASSIST');
            if(scannedId) {
                $('#reg_barcode').val(scannedId);
                $('#reg_student_id').val(scannedId);
            }
        }

        function updateScanModeUI() {
            scanMethod = 'ocr';
            const isApplicantFlow = intakeTarget === 'assessment';
            if (consultationDraftsShell) consultationDraftsShell.hidden = isApplicantFlow;
            $('#scanMethodTitle').text('OCR Patient ID Scan');
            $('#scanMethodNote').text(
                isApplicantFlow
                        ? 'Use the live camera feed to extract the printed Patient ID Number from the physical ID card, then review the saved local record.'
                        : 'Use the live camera feed to extract the printed Patient ID Number from the physical ID card, then fill the saved name from records.'
            );
            $('#btnSwitchScanMode').hide();
            $('#btnSwitchScanMode span').text('OCR Scan Active');
            $('#headerTitle').text(isApplicantFlow ? 'Applicant Scan Ready' : 'Consultation');
            $('#headerSubtitle').text(
                isApplicantFlow
                        ? 'Choose OCR scanning or manual Patient ID Number entry to identify the saved local clinic record.'
                        : 'Use OCR or manual Patient ID Number lookup to open a consultation record.'
            );
            $('#headerIcon').text(isApplicantFlow ? 'AP' : 'C');
            $('#scanInlineNote').text(
                isApplicantFlow
                        ? 'OCR mode is active. Align the physical ID inside the frame and continue once the Patient ID Number and name are matched locally.'
                        : 'OCR mode is active. Align the physical ID inside the frame and the system will keep reading the Patient ID Number live, then match the saved name automatically.'
            );
            $('#barcodeScanPanel').show();
            $('#btnShowManual').show();
            $('#manualInputArea').toggle($('#manualInputArea').is(':visible'));
            $('#applicantOcrReviewPanel').show();
        }

        function setConsultationCameraMode(isOpen) {
            if (!applicantScanModal) return;
            applicantScanModal.classList.toggle('is-camera-mode', isOpen);
            if (consultationSwitch) consultationSwitch.hidden = intakeTarget !== 'consultation';
            if (toggleCameraModeBtn) {
                toggleCameraModeBtn.setAttribute('aria-expanded', String(isOpen));
                toggleCameraModeBtn.setAttribute('aria-label', isOpen ? 'Close Camera' : 'Open Camera Scanner');
            }
            if (toggleCameraModeLabel) toggleCameraModeLabel.textContent = isOpen ? 'Close Camera' : 'Open Camera Scanner';
        }

        function openIntakeScanModal(target = 'consultation') {
            intakeTarget = target;
            clearConsultationPatientResults();
            const manualStatus = document.getElementById('manualLookupStatus');
            if (manualStatus) {
                manualStatus.className = 'manual-lookup-status';
                manualStatus.replaceChildren();
            }
            if (applicantScanModal) applicantScanModal.classList.toggle('is-consultation-workspace', target === 'consultation');
            setConsultationCameraMode(false);
            scanMethod = 'ocr';
            manualStudentNumberEdited = false;
            manualStudentNameEdited = false;
            $('#student_id_manual').val('');
            $('#manualFindBtn').prop('disabled', true);
            $('#ocr_student_number').val('');
            $('#ocr_student_name').val('');
            $('#ocrLockBadge').hide();
            $('#btnConfirmOcr').prop('disabled', true);
            $('#manualInputArea').show();
            $('#ocrStatus').removeClass('success error').addClass('info').text('');
            $('#ocrConfidenceText').text('');
            setOcrCameraState(false);
            updateScanModeUI();
            syncAssistedRoleDisplay();
            syncAssistedGenderDisplay();
            if (applicantScanModal) {
                applicantScanModal.classList.add('show');
            }
        }

        function closeApplicantScanModal() {
            clearConsultationPatientResults();
            if (applicantScanModal) {
                applicantScanModal.classList.remove('show');
            }
            setConsultationCameraMode(false);
            stopMainScanner();
        }

        if (toggleCameraModeBtn) {
            toggleCameraModeBtn.addEventListener('click', async function () {
                if (applicantScanModal?.classList.contains('is-camera-mode')) {
                    setConsultationCameraMode(false);
                    stopMainScanner();
                    return;
                }
                clearConsultationPatientResults();
                setConsultationCameraMode(true);
                $('#ocrStatus').removeClass('success error').addClass('info').text('Camera is ready. Align the physical ID inside the frame.');
                toggleCameraModeBtn.disabled = true;
                try {
                    await startMainScanner();
                } finally {
                    toggleCameraModeBtn.disabled = false;
                    if (!applicantScanModal.classList.contains('show') || !applicantScanModal.classList.contains('is-camera-mode')) stopMainScanner();
                }
            });
        }

        if (backToConsultationLookupBtn) {
            backToConsultationLookupBtn.addEventListener('click', function () {
                setConsultationCameraMode(false);
                stopMainScanner();
            });
        }

        if (openScanLookupModalBtn) {
            openScanLookupModalBtn.addEventListener('click', function (event) {
                event.preventDefault();
                openIntakeScanModal('consultation');
            });
        }

        if (openApplicantScanModalBtn) {
            openApplicantScanModalBtn.addEventListener('click', function (event) {
                event.preventDefault();
                openIntakeScanModal('assessment');
            });
        }

        if (closeApplicantScanModalBtn) {
            closeApplicantScanModalBtn.addEventListener('click', closeApplicantScanModal);
        }

        if (startOcrCameraBtn) {
            startOcrCameraBtn.addEventListener('click', startMainScanner);
        }

        if (closeOcrCameraBtn) {
            closeOcrCameraBtn.addEventListener('click', stopMainScanner);
        }

        if (applicantScanModal) {
            applicantScanModal.addEventListener('click', function (event) {
                if (event.target === applicantScanModal) {
                    closeApplicantScanModal();
                }
            });
        }

        if (assistedRoleSelect && assistedRoleDisplay && assistedRoleWrap) {
            assistedRoleDisplay.addEventListener('click', function () {
                const shouldOpen = !assistedRoleWrap.classList.contains('is-open');
                setAssistedRoleOpenState(shouldOpen);
            });

            assistedRoleOptions.forEach(function (option) {
                option.addEventListener('click', function () {
                    const value = option.dataset.roleValue || '';
                    assistedRoleSelect.value = value;
                    syncAssistedRoleDisplay();
                    setAssistedRoleOpenState(false);
                });
            });

            document.addEventListener('click', function (event) {
                if (!assistedRoleWrap.contains(event.target)) {
                    setAssistedRoleOpenState(false);
                }
            });
        }

        if (assistedGenderSelect && assistedGenderDisplay && assistedGenderWrap) {
            assistedGenderDisplay.addEventListener('click', function () {
                const shouldOpen = !assistedGenderWrap.classList.contains('is-open');
                setAssistedGenderOpenState(shouldOpen);
            });

            assistedGenderOptions.forEach(function (option) {
                option.addEventListener('click', function () {
                    const value = option.dataset.genderValue || '';
                    assistedGenderSelect.value = value;
                    syncAssistedGenderDisplay();
                    setAssistedGenderOpenState(false);
                });
            });

            document.addEventListener('click', function (event) {
                if (!assistedGenderWrap.contains(event.target)) {
                    setAssistedGenderOpenState(false);
                }
            });
        }

        $('#btnShowManual').on('click', function() {
            $('#manualInputArea').toggle();
        });

        $('#student_id_manual').on('input', function() {
            clearConsultationPatientResults();
            const value = $(this).val().trim();
            $('#manualFindBtn').prop('disabled', value === '');
            const manualStatus = document.getElementById('manualLookupStatus');
            if (manualStatus) {
                manualStatus.className = 'manual-lookup-status';
                manualStatus.replaceChildren();
            }
        });

        $('#btnSwitchScanMode').on('click', function() {
            scanMethod = 'ocr';
            updateScanModeUI();
        });

        $('#btnRunAiOcr').on('click', function() {
            verifyWithAi();
        });

        $('#btnConfirmOcr').on('click', function() {
            const studentNumber = $('#ocr_student_number').val().trim();
            const studentName = $('#ocr_student_name').val().trim();

            if (!studentNumber || !studentName) {
                buildStatus('Please review both extracted fields first. We need both the Patient ID Number and the name for confirmation.', 'error');
                return;
            }

            verifyUser(studentNumber, studentName);
        });

        $('#btnRetryOcr').on('click', function() {
            $('#ocr_student_number').val('');
            $('#ocr_student_name').val('');
            $('#btnConfirmOcr').prop('disabled', true);
            $('#ocrConfidenceText').text('Patient ID confidence will appear here after analysis.');
            lastOcrSignature = '';
            ocrLockCount = 0;
            lastStudentNumberCandidate = '';
            studentNumberStableCount = 0;
            lastStudentNameCandidate = '';
            studentNameStableCount = 0;
            manualStudentNumberEdited = false;
            manualStudentNameEdited = false;
            lastPreviewedStudentNumber = '';
            lastPreviewedStudentName = '';
            ocrNameLocked = false;
            autoProceedInFlight = false;
            lastAutoProceedKey = '';
            $('#ocrLockBadge').hide();
            buildStatus('We cleared the last OCR result. Capture the ID again when you are ready.', 'info');
        });

        $('#ocr_student_number').on('input', function() {
            manualStudentNumberEdited = true;
            lastPreviewedStudentNumber = '';
            lastAutoProceedKey = '';
            const hasBoth = $('#ocr_student_number').val().trim() !== '' && $('#ocr_student_name').val().trim() !== '';
            $('#btnConfirmOcr').prop('disabled', !hasBoth);
        });

        $('#ocr_student_name').on('input', function() {
            manualStudentNameEdited = true;
            lastPreviewedStudentName = '';
            ocrNameLocked = true;
            lastAutoProceedKey = '';
            const hasBoth = $('#ocr_student_number').val().trim() !== '' && $('#ocr_student_name').val().trim() !== '';
            $('#btnConfirmOcr').prop('disabled', !hasBoth);
        });

        $('#walkinFormManual').on('submit', function(e) {
            e.preventDefault();
            verifyUser($('#student_id_manual').val(), '', false, 'manual');
        });

        $('#confirmBtn').on('click', function() {
            const form = document.getElementById('formRegisterStudent');
            const role = $('#reg_user_type').val();
            const email = $('#reg_email').val().trim();

            if (!role) {
                showFinalReviewErrorModal('Please select a User Role.');
                return;
            }

            if (!email) {
                $('#reg_email')[0].reportValidity();
                return;
            }

            if (form && !form.checkValidity()) {
                form.reportValidity();
                return;
            }

            $(this).prop('disabled', true).text('PROCESSING...');
            
            const formData = {
                _token: "{{ csrf_token() }}",
                role: role,
                user_role: role,
                user_type: role,
                student_number: $('#reg_student_id').val(),
                first_name: $('#reg_first_name').val(),
                middle_name: $('#reg_middle_name').val(),
                last_name: $('#reg_last_name').val(),
                suffix_name: $('#reg_suffix_name').val(),
                email: email,
                dob: $('#reg_dob').val(),
                gender: $('#reg_gender').val(),
                contact_no: $('#reg_contact_no').val(),
                barcode: $('#reg_barcode').val() || $('#reg_student_id').val()
            };

            $.ajax({
                url: "{{ url($basePrefix . '/walkin/register') }}",
                method: 'POST',
                data: formData,
                headers: {
                    Accept: 'application/json'
                }
            }).done(function(res) {
                if(res.redirect_url) window.location.href = res.redirect_url;
                else window.location.reload();
            }).fail(function(xhr) {
                $('#confirmBtn').prop('disabled', false).text('SAVE ASSISTED INTAKE');
                let errorMsg = "Assisted intake failed.";
                if(xhr.responseJSON && xhr.responseJSON.errors) {
                    errorMsg = Object.values(xhr.responseJSON.errors)[0][0];
                } else if (xhr.responseJSON && xhr.responseJSON.message) {
                    errorMsg = xhr.responseJSON.message;
                } else if (xhr.status === 419) {
                    errorMsg = "Your session expired. Please refresh the page and try again.";
                } else if (xhr.status === 409) {
                    errorMsg = "This account already exists.";
                }
                $('#notification').html(`<p class="walkin-registration-failure">${$('<div>').text(errorMsg).html()}</p>`);
            });
        });
    });

    // --- Applicants Modal: Reference Number Lookup ---
    (function () {
        const backdrop        = document.getElementById('applicantRefModal');
        const modalShell      = backdrop?.querySelector('.applicant-modal-shell');
        const applicantModalBody = backdrop?.querySelector('.applicant-modal-body');
        const applicantFileActions = document.getElementById('applicantFileActions');
        const openBtn         = document.getElementById('openApplicantRefModal');
        const openClinicBtn   = document.getElementById('openClinicRefModal');
        const closeBtn        = document.getElementById('closeApplicantRefModal');
        const defaultPane     = document.getElementById('applicantRefDefault');
        const entryPane       = document.getElementById('applicantRefEntry');
        const showEntryBtn    = document.getElementById('btnShowApplicantRefInput');
        const workflowChoices = document.getElementById('applicantWorkflowChoices');
        const employeeManagementChoices = document.getElementById('employeeManagementChoices');
        const startEmployeeIdLookupBtn = document.getElementById('btnStartEmployeeIdLookup');
        const startEmployeeDraftsBtn = document.getElementById('btnStartEmployeeDrafts');
        const backToEmployeeManagementBtn = document.getElementById('btnBackToEmployeeManagement');
        const startEncodingBtn = document.getElementById('btnStartApplicantEncoding');
        const startFinalReviewBtn = document.getElementById('btnStartApplicantFinalReview');
        const startReferenceLookupBtn = document.getElementById('btnStartApplicantReferenceLookup');
        const finalReviewList = document.getElementById('applicantFinalReviewList');
        const finalReviewRows = document.getElementById('applicantFinalReviewRows');
        const finalReviewSearch = document.getElementById('applicantFinalReviewSearch');
        const finalReviewRefresh = document.getElementById('btnRefreshFinalReviewList');
        const finalReviewPagination = document.getElementById('applicantFinalReviewPagination');
        const finalReviewPrev = document.getElementById('applicantFinalReviewPrev');
        const finalReviewNext = document.getElementById('applicantFinalReviewNext');
        const finalReviewPageLabel = document.getElementById('applicantFinalReviewPageLabel');
        const finalReviewPerPage = document.getElementById('applicantFinalReviewPerPage');
        const finalReviewEmpty = document.getElementById('applicantFinalReviewEmpty');
        const finalReviewTotalCount = document.getElementById('applicantFinalReviewTotalCount');
        const employeeDraftList = document.getElementById('employeeDraftList');
        const employeeDraftRows = document.getElementById('employeeDraftRows');
        const employeeDraftSearch = document.getElementById('employeeDraftSearch');
        const employeeDraftRefresh = document.getElementById('btnRefreshEmployeeDrafts');
        const employeeDraftEmpty = document.getElementById('employeeDraftEmpty');
        const employeeDraftTotalCount = document.getElementById('employeeDraftTotalCount');
        const finalReviewActionRow = document.getElementById('applicantFinalReviewActionRow');
        const backToFinalReviewList = document.getElementById('btnBackToFinalReviewList');
        const cancelEntryBtn  = document.getElementById('btnCancelApplicantRef');
        const refInput        = document.getElementById('applicantRefInput');
        const refStatus       = document.getElementById('applicantRefStatus');
        const findBtn         = document.getElementById('btnFindApplicant');
        const referenceVerification = document.getElementById('applicantReferenceVerification');
        const referenceVerificationInitials = document.getElementById('applicantReferenceVerificationInitials');
        const referenceVerificationPhoto = document.getElementById('applicantReferenceVerificationPhoto');
        const referenceVerificationName = document.getElementById('applicantReferenceVerificationName');
        const certificateRequestIdentity = document.getElementById('certificateRequestIdentity');
        const certificateRequestSummary = document.getElementById('certificateRequestSummary');
        const certificateRequestType = document.getElementById('certificateRequestType');
        const certificateRequestCategory = document.getElementById('certificateRequestCategory');
        const certificateRequestPreviousDate = document.getElementById('certificateRequestPreviousDate');
        const referenceVerificationApplicantStatus = document.getElementById('applicantReferenceVerificationApplicantStatus');
        const referenceVerificationApplicantType = document.getElementById('applicantReferenceVerificationApplicantType');
        const referenceVerificationRef = document.getElementById('applicantReferenceVerificationRef');
        const referenceVerificationCourse = document.getElementById('applicantReferenceVerificationCourse');
        const referenceVerificationCourseLabel = document.getElementById('applicantReferenceVerificationCourseLabel');
        const clinicLookupApprovedSlot = document.getElementById('clinicLookupApprovedSlot');
        let approvedResultHome = null, approvedResultNext = null;
        const referenceVerificationEmail = document.getElementById('applicantReferenceVerificationEmail');
        const referenceVerificationFormStatus = document.getElementById('applicantReferenceVerificationFormStatus');
        const referenceVerificationApprovedAt = document.getElementById('applicantReferenceVerificationApprovedAt');
        const referenceFormDocumentIcon = document.getElementById('referenceFormDocumentIcon');
        const referenceFormApprovedIcon = document.getElementById('referenceFormApprovedIcon');
        const referenceVerificationWarning = document.getElementById('applicantReferenceVerificationWarning');
        const referenceVerificationCancel = document.getElementById('btnCancelApplicantVerification');
        const referenceVerificationContinue = document.getElementById('btnContinueApplicantVerification');
        const reviewDraftBtn = document.getElementById('btnSaveReviewDraft');
        const applicantRefActions = reviewDraftBtn?.closest('.applicant-ref-actions');
        const foundCard       = document.getElementById('applicantFoundCard');
        const foundName       = document.getElementById('applicantFoundName');
        const lookupDetails   = document.getElementById('applicantLookupDetails');
        const lookupRef       = document.getElementById('applicantLookupRef');
        const lookupStatus    = document.getElementById('applicantLookupStatus');
        const lookupCourse    = document.getElementById('applicantLookupCourse');
        const lookupYearSec   = document.getElementById('applicantLookupYearSection');
        const lookupDob       = document.getElementById('applicantLookupDob');
        const lookupEmail     = document.getElementById('applicantLookupEmail');
        const healthInfoModal = document.getElementById('applicantHealthInfoModal');
        const closeHealthInfoModalButton = document.getElementById('closeApplicantHealthInfoModal');
        const informationDetails = document.getElementById('applicantInformationDetails');
        const lookupHeight    = document.getElementById('applicantLookupHeight');
        const lookupWeight    = document.getElementById('applicantLookupWeight');
        const lookupCivilStatus = document.getElementById('applicantLookupCivilStatus');
        const lookupAge       = document.getElementById('applicantLookupAge');
        const lookupGender    = document.getElementById('applicantLookupGender');
        const lookupContact   = document.getElementById('applicantLookupContact');
        const conditionBadge  = document.getElementById('applicantConditionBadge');
        const lookupMedCertResult = document.getElementById('applicantLookupMedCertResult');
        const lookupMedCertDetails = document.getElementById('applicantLookupMedCertDetails');
        const lookupXrayResult = document.getElementById('applicantLookupXrayResult');
        const lookupXrayDetails = document.getElementById('applicantLookupXrayDetails');
        const nurseReviewPanel = document.getElementById('applicantNurseReviewPanel');
        const informationButton = document.getElementById('btnViewApplicantInformation');
        const medicalConditionButton = document.getElementById('btnViewMedicalCondition');
        const medicalConditionModal = document.getElementById('applicantMedicalConditionModal');
        const closeMedicalConditionModalButton = document.getElementById('closeApplicantMedicalConditionModal');
        const medicalConditionDetails = document.getElementById('applicantMedicalConditionDetails');
        const medicalConditionSection = document.querySelector('#applicantRefModal .applicant-medical-condition-section');
        const viewConditionStatus = document.getElementById('applicantViewConditionStatus');
        const viewMedicalCondition = document.getElementById('applicantViewMedicalCondition');
        const viewConditionReasons = document.getElementById('applicantViewConditionReasons');
        const viewConditionRemarks = document.getElementById('applicantViewConditionRemarks');
        const viewReferral = document.getElementById('applicantViewReferral');
        const documentsButton = document.getElementById('btnViewApplicantDocuments');
        const pendingHistoryWrap = document.getElementById('applicantPendingHistoryWrap');
        const pendingHistoryButton = document.getElementById('btnViewPendingHistory');
        const pendingHistoryReason = document.getElementById('applicantPendingHistoryReason');
        const pendingHistoryOther = document.getElementById('applicantPendingHistoryOther');
        const savedAssessmentButton = document.getElementById('btnViewSavedAssessment');
        const copyReferenceButton = document.getElementById('copyApplicantReference');
        const documentsCount  = document.getElementById('applicantDocumentsCount');
        const documentsModal  = document.getElementById('applicantDocumentsModal');
        const documentsModalSubtitle = document.getElementById('applicantDocumentsModalSubtitle');
        const documentsInitialEmpty = document.getElementById('applicantDocumentsInitialEmpty');
        const documentsGrid   = document.getElementById('applicantDocumentsGrid');
        const closeDocuments  = document.getElementById('closeApplicantDocumentsModal');
        const savedAssessmentModal = document.getElementById('savedAssessmentModal');
        const closeSavedAssessment = document.getElementById('closeSavedAssessmentModal');
        const lookupModalBadge = document.getElementById('lookupModalBadge');
        const lookupModalTitle = document.getElementById('lookupModalTitle');
        const lookupModalSubtitle = document.getElementById('lookupModalSubtitle');
        const lookupModalEntryTitle = document.getElementById('lookupModalEntryTitle');
        const lookupModalEntrySubtitle = document.getElementById('lookupModalEntrySubtitle');
        const lookupModalEntryButtonText = document.getElementById('lookupModalEntryButtonText');
        const lookupModalHelpCopy = document.getElementById('lookupModalHelpCopy');
        const lookupModalFieldLabel = document.getElementById('lookupModalFieldLabel');
        const alreadyApprovedResult = document.getElementById('applicantAlreadyApprovedResult');
        const alreadyApprovedMessage = document.getElementById('applicantAlreadyApprovedMessage');
        const alreadyApprovedMeta = document.getElementById('applicantAlreadyApprovedMeta');
        const alreadyApprovedCloseRow = document.getElementById('applicantAlreadyApprovedCloseRow');
        const alreadyApprovedCloseButton = document.getElementById('closeApplicantAlreadyApprovedResult');
        const previewPanel    = document.getElementById('applicantDocumentPreviewPanel');
        const previewTitle    = document.getElementById('applicantDocumentPreviewTitle');
        const previewFrame    = document.getElementById('applicantDocumentPreviewFrame');
        const previewImage    = document.getElementById('applicantDocumentPreviewImage');
        const previewEmpty    = document.getElementById('applicantDocumentPreviewEmpty');

        const getApplicantInitials = (name) => {
            const parts = String(name || '').trim().split(/\s+/).filter(Boolean);

            if (parts.length === 0) {
                return 'AP';
            }

            const firstInitial = parts[0]?.charAt(0) || '';
            const lastInitial = parts.length > 1 ? (parts[parts.length - 1]?.charAt(0) || '') : '';

            return (firstInitial + lastInitial).toUpperCase() || 'AP';
        };
        const previewOpen     = document.getElementById('applicantDocumentPreviewOpen');
        const approvalOverlay = document.getElementById('applicantApprovalOverlay');
        const approvalOverlayTitle = document.getElementById('applicantApprovalOverlayTitle');
        const approvalOverlayMessage = document.getElementById('applicantApprovalOverlayMessage');
        const approvalEvaluationActions = document.getElementById('approvalEvaluationActions');
        const approvalContinueButton = document.getElementById('applicantApprovalContinue');
        const approvalEvaluationUrl = '{{ url($basePrefix . '/walkin/approval-evaluation') }}';
        const finalReviewErrorOverlay = document.getElementById('applicantFinalReviewErrorOverlay');
        const finalReviewErrorMessage = document.getElementById('applicantFinalReviewErrorMessage');
        const finalReviewErrorPerson = document.getElementById('applicantFinalReviewErrorPerson');
        const finalReviewErrorName = document.getElementById('applicantFinalReviewErrorName');
        const finalReviewConfirmOverlay = document.getElementById('applicantFinalReviewConfirmOverlay');
        const finalReviewConfirmMessage = document.getElementById('applicantFinalReviewConfirmMessage');
        const finalReviewConfirmApprove = document.getElementById('applicantFinalReviewConfirmApprove');

        function setReviewDraftButtonVisible(visible) {
            if (reviewDraftBtn) {
                reviewDraftBtn.style.display = visible ? 'inline-flex' : 'none';
            }

            applicantRefActions?.classList.toggle('has-draft-action', Boolean(visible));
        }
        const encodeOverlay   = document.getElementById('applicantEncodeOverlay');
        let activeSuccessAction = null;
        let activeSuccessTimer = null;
        let pendingApprovalEvaluation = null;
        let approvalEvaluationInProgress = false;
        let pendingFinalReviewApprovalData = null;
        let pendingFinalReviewIsPendingDecision = false;
        let finalReviewApprovalInProgress = false;
        let currentLookupRef  = '';
        let currentLookupName = '';
        let currentDocuments  = [];
        let currentLookupMode = 'applicant';
        let currentApplicantWorkflow = 'select';
        let pendingReferenceLookup = null;
        let referenceLookupRequestId = 0;
        let finalReviewPage = 1;
        let currentLookupRedirect = '';
        let currentAssessmentReview = {};
        let currentRecordType = 'applicant';
        let currentClinicLookupData = null;
        let repeatClearanceReview = null;
        let savedDraftResumeContext = null;
        const canReviewFinalSubmission = @json($canReviewFinalSubmission);
        const canEncodeApplicantAssessment = @json($canEncodeAssessment);
        const canLookupEmployeeRecords = @json($canLookupEmployeeRecords);
        const canApproveFinalReview = @json($canApproveFinalReview);
        const canPrepareMedicalCertificate = @json($canPrepareMedicalCertificate);
        const certificatePreparationOnly = canPrepareMedicalCertificate && !canApproveFinalReview;
        function isCertificatePreparationMode() {
            return certificatePreparationOnly && isClinicLookupMode()
                && Boolean(currentClinicLookupData?.health_form_preview?.certificate_preparation_available || window.ReviewMedicalClearance?.preparationContext());
        }
        window.onMedicalCertificatePreparationReady = function () {
            if (!isCertificatePreparationMode()) return;
            const context = window.ReviewMedicalClearance?.preparationContext();
            setReviewDraftButtonVisible(Boolean(context));
            if (context && findBtn) findBtn.style.display = 'none';
        };
        const initialWalkinReviewReference = @json($reviewReference ?? '');
        const initialWalkinReviewType = @json($reviewType ?? 'applicant');
        const initialWalkinReviewWorkflow = @json($reviewWorkflow ?? 'final_review');
        const getStudentUrl   = '{{ url($basePrefix . '/walkin/get-student') }}';
        const finalReviewApplicantsUrl = '{{ url($basePrefix . '/walkin/final-review-applicants') }}';
        const employeeDraftsUrl = '{{ url($basePrefix . '/walkin/employee-drafts') }}';
        const finalReviewTimeInUrl = '{{ url($basePrefix . '/walkin/final-review/time-in') }}';
        let finalReviewTimeInRequest = Promise.resolve({ok: true});
        const saveEncodingUrl = '{{ url($basePrefix . '/walkin/applicant-encoding') }}';
        const saveStudentAssessmentUrl = '{{ url($basePrefix . '/walkin/student-assessment') }}';
        const studentApprovalEvaluationUrl = '{{ url($basePrefix . '/walkin/student-approval-evaluation') }}';
        const applicantFinalReviewDraftUrl = '{{ url($basePrefix . '/walkin/applicant-final-review-draft') }}';
        const studentAssessmentDraftUrl = '{{ url($basePrefix . '/walkin/student-assessment-draft') }}';
        const healthInfoUpdateBaseUrl = '{{ url($basePrefix . '/walkin/health-profile-information') }}';
        const employeeHealthInfoUpdateBaseUrl = '{{ url($basePrefix . '/walkin/employee-health-profile-information') }}';
        const healthInfoTabs = document.getElementById('healthInfoTabs');
        const healthInfoFields = document.getElementById('healthInfoFields');
        const healthInfoSectionTitle = document.getElementById('healthInfoSectionTitle');
        const healthInfoEditBtn = document.getElementById('healthInfoEditBtn');
        const healthInfoCancelBtn = document.getElementById('healthInfoCancelBtn');
        const healthInfoSaveBtn = document.getElementById('healthInfoSaveBtn');
        let currentHealthInfoData = {};
        let currentHealthInfoSection = 'personal_information';
        let isHealthInfoEditing = false;

        function isClinicLookupMode() {
            return currentLookupMode === 'clinic';
        }

        function isStudentLookupResult() {
            return ['student', 'dependent', 'guest'].includes(currentRecordType);
        }

        function isEmployeeAssessmentRecord() {
            return isClinicLookupMode() && ['employee', 'dependent'].includes(currentRecordType);
        }

        function isEncodeWorkflow() {
            return currentApplicantWorkflow === 'encode' && !isClinicLookupMode();
        }

        function isFinalReviewWorkflow() {
            return currentApplicantWorkflow === 'final_review' && !isClinicLookupMode();
        }

        function positionApplicantFileActions() {
            if (!applicantFileActions || !entryPane) return;

            if (isClinicLookupMode()) {
                if (refStatus && applicantFileActions.nextElementSibling !== refStatus) {
                    entryPane.insertBefore(applicantFileActions, refStatus);
                }
                return;
            }

            if (isFinalReviewWorkflow() && finalReviewActionRow) {
                if (applicantFileActions.parentElement !== finalReviewActionRow) {
                    finalReviewActionRow.appendChild(applicantFileActions);
                }
                return;
            }

            if (medicalConditionSection && applicantFileActions.nextElementSibling !== medicalConditionSection) {
                entryPane.insertBefore(applicantFileActions, medicalConditionSection);
            }
        }

        function syncDocumentsModalCopy() {
            const emptyCopy = isClinicLookupMode()
                ? "No uploaded documents are available for this employee."
                : "No uploaded documents are available for this applicant.";

            if (documentsModalSubtitle) {
                documentsModalSubtitle.textContent = isClinicLookupMode()
                    ? "View the employee's submitted clinic requirements and Health Information Form."
                    : "View the applicant's submitted clinic requirements and Health Information Form.";
            }
            if (documentsInitialEmpty) {
                documentsInitialEmpty.textContent = emptyCopy;
            }
            return emptyCopy;
        }

        function closeHealthInfoModal() {
            if (!healthInfoModal) return;
            healthInfoModal.classList.remove('show');
            healthInfoModal.setAttribute('aria-hidden', 'true');
            if (informationButton) {
                informationButton.setAttribute('aria-expanded', 'false');
                const label = informationButton.querySelector('[data-information-button-label]');
                if (label) label.textContent = 'Personal Information';
            }
        }

        function closeMedicalConditionModal() {
            if (!medicalConditionModal) return;
            medicalConditionModal.classList.remove('show');
            medicalConditionModal.setAttribute('aria-hidden', 'true');
            if (medicalConditionButton) {
                medicalConditionButton.setAttribute('aria-expanded', 'false');
                const label = medicalConditionButton.querySelector('[data-condition-button-label]');
                if (label) label.textContent = 'Medical Condition';
            }
        }

        function closeClinicSuccessOverlay(overlay, shouldRunAction = true) {
            if (!overlay) return;
            overlay.classList.remove('is-open');
            overlay.setAttribute('aria-hidden', 'true');
            if (activeSuccessTimer) {
                clearTimeout(activeSuccessTimer);
                activeSuccessTimer = null;
            }
            const nextAction = activeSuccessAction;
            activeSuccessAction = null;
            if (shouldRunAction && typeof nextAction === 'function') {
                nextAction();
            }
        }

        function setApprovalEvaluationPromptVisible(visible) {
            if (approvalEvaluationActions) approvalEvaluationActions.hidden = !visible;
            if (approvalContinueButton) approvalContinueButton.hidden = visible;
        }

        function finishApprovalEvaluationChoice(success, data = {}) {
            if (!pendingApprovalEvaluation) return;

            const subject = pendingApprovalEvaluation.subject || 'Applicant';
            const doneAction = activeSuccessAction;
            if (success) {
                window.showAdminToast?.('success', data.message || `${subject} approval completed.`);
            } else {
                window.showAdminToast?.('success', `${subject} approval completed.`);
                window.showAdminToast?.('error', data.message || 'The evaluation email could not be sent.');
            }

            pendingApprovalEvaluation = null;
            approvalEvaluationInProgress = false;
            approvalEvaluationActions?.querySelectorAll('button').forEach((button) => { button.disabled = false; });
            setApprovalEvaluationPromptVisible(false);
            closeClinicSuccessOverlay(approvalOverlay, false);
            if (typeof doneAction === 'function') doneAction();
        }

        function submitApprovalEvaluationChoice(decision) {
            if (!pendingApprovalEvaluation || approvalEvaluationInProgress) return;

            approvalEvaluationInProgress = true;
            approvalEvaluationActions?.querySelectorAll('button').forEach((button) => { button.disabled = true; });

            fetch(pendingApprovalEvaluation.url || approvalEvaluationUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({
                    source_type: pendingApprovalEvaluation.sourceType,
                    source_id: pendingApprovalEvaluation.sourceId,
                    decision
                })
            })
                .then(async (response) => ({ response, data: await response.json() }))
                .then(({ response, data }) => finishApprovalEvaluationChoice(response.ok && data.success, data))
                .catch(() => finishApprovalEvaluationChoice(false, {
                    message: 'Approval is complete, but the evaluation choice could not be confirmed. Please check the record before retrying.'
                }));
        }

        function showClinicSuccessOverlay(overlay, options = {}) {
            if (options.medicalClearanceUrl && window.MedicalClearancePrintPrompt?.show(options.medicalClearanceUrl, () => {
                if (options.evaluationPrompt) showClinicSuccessOverlay(overlay, {...options, medicalClearanceUrl: null});
                else options.onDone?.();
            })) return;
            if (!overlay) return;
            if (approvalOverlayTitle && options.title && overlay === approvalOverlay) {
                approvalOverlayTitle.textContent = options.title;
            }
            if (approvalOverlayMessage && options.message && overlay === approvalOverlay) {
                approvalOverlayMessage.textContent = options.message;
            }
            if (overlay === approvalOverlay) {
                pendingApprovalEvaluation = options.evaluationPrompt || null;
                approvalEvaluationInProgress = false;
                approvalEvaluationActions?.querySelectorAll('button').forEach((button) => { button.disabled = false; });
                setApprovalEvaluationPromptVisible(Boolean(pendingApprovalEvaluation));
            }
            activeSuccessAction = typeof options.onDone === 'function' ? options.onDone : null;
            overlay.classList.add('is-open');
            overlay.setAttribute('aria-hidden', 'false');
            if (activeSuccessTimer) clearTimeout(activeSuccessTimer);
            activeSuccessTimer = options.persistent
                ? null
                : setTimeout(() => closeClinicSuccessOverlay(overlay, true), options.duration || 3000);
        }

        function closeFinalReviewErrorModal() {
            if (!finalReviewErrorOverlay) return;
            const returnToFinalReviewList = finalReviewErrorOverlay.dataset.returnToFinalReviewList === 'true';
            finalReviewErrorOverlay.classList.remove('is-open');
            finalReviewErrorOverlay.setAttribute('aria-hidden', 'true');
            finalReviewErrorOverlay.classList.remove('is-health-form-missing');
            delete finalReviewErrorOverlay.dataset.returnToFinalReviewList;

            if (returnToFinalReviewList) {
                resetLookupState();
                showFinalReviewList();
            }
        }

        function showFinalReviewErrorModal(message, options = {}) {
            if (!finalReviewErrorOverlay) return;
            const isHealthFormMissing = options.variant === 'health_form_missing';
            const title = options.title || 'Error';
            const applicantName = String(options.name || '').trim();
            if (finalReviewErrorMessage) {
                finalReviewErrorMessage.textContent = String(message || 'Please review the required fields before continuing.').trim();
            }
            const errorTitle = document.getElementById('applicantFinalReviewErrorTitle');
            if (errorTitle) {
                errorTitle.textContent = title;
            }
            if (finalReviewErrorPerson) {
                finalReviewErrorPerson.hidden = !isHealthFormMissing;
            }
            if (finalReviewErrorName) {
                finalReviewErrorName.textContent = applicantName;
            }
            finalReviewErrorOverlay.classList.toggle('is-health-form-missing', isHealthFormMissing);
            finalReviewErrorOverlay.dataset.returnToFinalReviewList = options.returnToFinalReviewList ? 'true' : 'false';
            finalReviewErrorOverlay.classList.add('is-open');
            finalReviewErrorOverlay.setAttribute('aria-hidden', 'false');
            finalReviewErrorOverlay.querySelector('[data-final-review-error-close]')?.focus({ preventScroll: true });
        }

        document.querySelectorAll('[data-success-close]').forEach(function (button) {
            button.addEventListener('click', function () {
                if (button.closest('.clinic-success-overlay') === approvalOverlay && pendingApprovalEvaluation) {
                    submitApprovalEvaluationChoice('skip');
                    return;
                }
                closeClinicSuccessOverlay(button.closest('.clinic-success-overlay'), true);
            });
        });

        approvalEvaluationActions?.querySelectorAll('[data-approval-evaluation]').forEach((button) => {
            button.addEventListener('click', () => submitApprovalEvaluationChoice(button.dataset.approvalEvaluation));
        });

        document.querySelectorAll('[data-final-review-error-close]').forEach(function (button) {
            button.addEventListener('click', closeFinalReviewErrorModal);
        });

        function setFinalReviewConfirmLoading(isLoading) {
            finalReviewApprovalInProgress = Boolean(isLoading);
            if (finalReviewConfirmApprove) {
                finalReviewConfirmApprove.disabled = finalReviewApprovalInProgress;
                const approveLabel = finalReviewApprovalInProgress
                    ? 'Approving...'
                    : (pendingFinalReviewIsPendingDecision ? 'Approve' : 'Approve');
                const approveText = finalReviewConfirmApprove.querySelector('span');
                if (approveText) {
                    approveText.textContent = approveLabel;
                } else {
                    finalReviewConfirmApprove.textContent = approveLabel;
                }
            }
            finalReviewConfirmOverlay
                ?.querySelectorAll('[data-final-review-confirm-cancel]')
                .forEach((button) => { button.disabled = finalReviewApprovalInProgress; });
        }

        function closeFinalReviewConfirmModal() {
            if (!finalReviewConfirmOverlay || finalReviewApprovalInProgress) return;
            finalReviewConfirmOverlay.classList.remove('is-open');
            finalReviewConfirmOverlay.setAttribute('aria-hidden', 'true');
            pendingFinalReviewApprovalData = null;
            pendingFinalReviewIsPendingDecision = false;
            setFinalReviewConfirmLoading(false);
        }

        function openFinalReviewConfirmModal(approvalData, isPendingDecision) {
            if (!finalReviewConfirmOverlay) {
                submitFinalReviewApproval(approvalData, isPendingDecision);
                return;
            }

            pendingFinalReviewApprovalData = approvalData;
            pendingFinalReviewIsPendingDecision = Boolean(isPendingDecision);
            const isFacultyApproval = ['employee_local', 'clinic_local'].includes(String(approvalData?.lookup_scope || '').toLowerCase());
            const subjectName = String(currentLookupName || '').trim();
            const subjectLabel = subjectName || (isFacultyApproval ? 'this faculty/employee record' : 'this applicant');
            if (finalReviewConfirmMessage) {
                finalReviewConfirmMessage.textContent = pendingFinalReviewIsPendingDecision
                    ? `Are you sure you want to mark ${subjectLabel} for pending compliance?`
                    : `Are you sure you want to approve ${subjectLabel} and issue this clearance?`;
            }
            setFinalReviewConfirmLoading(false);
            finalReviewConfirmOverlay.classList.add('is-open');
            finalReviewConfirmOverlay.setAttribute('aria-hidden', 'false');
            finalReviewConfirmApprove?.focus({ preventScroll: true });
        }

        document.querySelectorAll('[data-final-review-confirm-cancel]').forEach(function (button) {
            button.addEventListener('click', closeFinalReviewConfirmModal);
        });

        finalReviewConfirmApprove?.addEventListener('click', function () {
            if (!pendingFinalReviewApprovalData || finalReviewApprovalInProgress) return;
            submitFinalReviewApproval(pendingFinalReviewApprovalData, pendingFinalReviewIsPendingDecision);
        });

        function applyLookupMode(mode) {
            currentLookupMode = mode === 'clinic' ? 'clinic' : 'applicant';
            if (isClinicLookupMode()) {
                currentApplicantWorkflow = 'review';
            }

            if (modalShell) {
                modalShell.classList.remove('is-clinic-final-review');
                modalShell.classList.toggle('is-employee-lookup', isClinicLookupMode());
                modalShell.classList.toggle('is-applicant-lookup', !isClinicLookupMode());
                modalShell.classList.remove('is-student-lookup', 'is-dependent-lookup');
                if (isClinicLookupMode()) {
                    modalShell.classList.remove('is-encode-workflow', 'is-final-review-workflow', 'is-final-review-toolbar-stuck');
                }
            }
            positionApplicantFileActions();
            syncDocumentsModalCopy();

            if (lookupModalBadge) lookupModalBadge.textContent = isClinicLookupMode() ? 'ID' : 'AP';
            if (lookupModalTitle) lookupModalTitle.textContent = isClinicLookupMode() ? 'Record Management' : 'Applicants';
            if (lookupModalSubtitle) lookupModalSubtitle.textContent = isClinicLookupMode()
                ? 'Find records or resume saved drafts.'
                : "Enter the applicant's reference number to look up the record.";
            if (lookupModalEntryTitle) lookupModalEntryTitle.textContent = isClinicLookupMode() ? 'Medical Certificate Issuance' : 'Reference Lookup';
            if (lookupModalEntrySubtitle) lookupModalEntrySubtitle.textContent = isClinicLookupMode()
                ? 'Select an action to continue.'
                : 'Choose an action to process or manage an applicant record.';
            if (lookupModalEntryButtonText) lookupModalEntryButtonText.textContent = isClinicLookupMode() ? 'Input ID Number' : 'Input Reference Number';
            if (lookupModalHelpCopy) {
                lookupModalHelpCopy.innerHTML = isClinicLookupMode()
                    ? 'Enter the <strong>employee number</strong> or <strong>student number</strong> saved in the employee record.'
                    : "Find the reference number in the <strong>Admission System</strong> under the applicant's profile or registration form.";
            }
            if (lookupModalFieldLabel) lookupModalFieldLabel.textContent = isClinicLookupMode() ? 'ID Number' : 'Reference Number';
            if (refInput) refInput.placeholder = isClinicLookupMode() ? 'Enter employee number or student number' : 'Enter reference number';

            if (workflowChoices) workflowChoices.style.display = isClinicLookupMode() ? 'none' : 'grid';
            if (employeeManagementChoices) employeeManagementChoices.style.display = isClinicLookupMode() ? 'grid' : 'none';
            if (showEntryBtn) showEntryBtn.style.display = 'none';
            if (finalReviewList) finalReviewList.classList.remove('is-visible');
            if (employeeDraftList) employeeDraftList.classList.remove('is-visible');
            if (modalShell) modalShell.classList.remove('is-employee-drafts-workflow');
            const introCopy = defaultPane?.querySelector('.applicant-ref-copy');
            if (introCopy) introCopy.style.display = '';
            if (backToFinalReviewList) backToFinalReviewList.classList.remove('is-visible');
        }

        function setApplicantWorkflow(workflow) {
            currentApplicantWorkflow = workflow;
            const isEncode = workflow === 'encode';
            const isFinalReview = workflow === 'final_review';
            const isReferenceLookup = workflow === 'reference_lookup';

            if (entryPane) entryPane.classList.toggle('is-reference-lookup', isReferenceLookup);

            if (modalShell) {
                modalShell.classList.remove('is-clinic-final-review');
                modalShell.classList.toggle('is-encode-workflow', isEncode);
                modalShell.classList.toggle('is-final-review-workflow', isFinalReview);
            }
            if (lookupModalTitle) lookupModalTitle.textContent = isEncode
                ? 'Encode Assessment'
                : (isFinalReview ? 'Applicants Final Review' : (isReferenceLookup ? 'Reference Lookup' : 'Applicants'));
            if (lookupModalSubtitle) lookupModalSubtitle.textContent = isEncode
                ? "Record the applicant's vital signs for Applicants Final Review."
                : (isFinalReview
                    ? 'Review encoded applicants and approve or mark pending compliance.'
                    : (isReferenceLookup ? 'Look up an applicant by reference number.' : "Enter the applicant's reference number to look up the record."));
            if (lookupModalEntryTitle) lookupModalEntryTitle.textContent = isEncode
                ? 'Assessment Encoding'
                : (isFinalReview ? 'Encoded Applicants' : (isReferenceLookup ? 'Reference Lookup' : 'Applicant Workflow'));
            if (lookupModalEntrySubtitle) lookupModalEntrySubtitle.textContent = isEncode
                ? 'Use the applicant reference number to open the record for physical assessment.'
                : (isFinalReview
                    ? 'Select a ready applicant below to review and approve.'
                    : (isReferenceLookup ? 'Enter the reference number from the Admission System.' : "Choose an action to process or manage an applicant's record."));
            if (lookupModalEntryButtonText) lookupModalEntryButtonText.textContent = isEncode ? 'Input Reference Number' : 'Reference Lookup';
            if (lookupModalHelpCopy) lookupModalHelpCopy.innerHTML = isEncode
                ? 'Encode only the physical assessment here. Final approval and PUPTAS sync remain in <strong>Applicants Final Review</strong>.'
                : (isReferenceLookup
                    ? 'Enter the complete reference number (e.g., 2026-0123-4567).'
                    : "Find the reference number in the <strong>Admission System</strong> under the applicant's profile or registration form.");
            if (refInput) refInput.placeholder = isReferenceLookup ? 'e.g., 2026-0123-4567' : 'Enter reference number';
            if (findBtn && !modalShell?.classList.contains('has-lookup-result')) {
                findBtn.textContent = isReferenceLookup ? 'Search' : 'Find';
            }
            positionApplicantFileActions();
        }

        function resetLookupButtonToFind() {
            findBtn?.removeEventListener('click', submitRepeatMedicalClearance);
            if (!findBtn) return;

            setReviewDraftButtonVisible(false);
            hideAlreadyApprovedResult();

            findBtn.textContent = 'Find';
            findBtn.style.display = '';
            findBtn.disabled = false;
            findBtn.style.opacity = '';
            findBtn.style.cursor = 'pointer';
            findBtn.style.background = '';
            findBtn.style.color = '';
            findBtn.style.fontWeight = '';
            findBtn.style.fontSize = '';
            findBtn.style.letterSpacing = '';
            findBtn.style.boxShadow = '';
            findBtn.style.border = '';
            findBtn.onclick = null;
            findBtn.removeEventListener('click', doLookup);
            findBtn.removeEventListener('click', doApprove);
            findBtn.removeEventListener('click', saveApplicantEncoding);
            findBtn.removeEventListener('click', saveStudentAssessment);
            findBtn.removeEventListener('click', enterSavedReviewEditMode);
            findBtn.addEventListener('click', doLookup);
        }

        function hideAlreadyApprovedResult() {
            window.ApprovedClearanceReview?.configure(null);
            if (approvedResultHome && alreadyApprovedResult?.parentElement !== approvedResultHome) {
                approvedResultHome.insertBefore(alreadyApprovedResult, approvedResultNext?.parentElement === approvedResultHome ? approvedResultNext : null);
            }
            alreadyApprovedResult?.classList.remove('is-visible');
            alreadyApprovedCloseRow?.classList.remove('is-visible');
            modalShell?.classList.remove('is-approved-result-only');
        }

        function clinicClearanceRecord(data) {
            const type = data?.record_type === 'dependent' ? 'employee' : data?.record_type;
            // Dependents use their own employee-form record, never the student shadow record.
            const id = data?.record_type === 'dependent'
                ? data.review_timing_profile_id || data.employee_profile_id
                : data?.review_timing_profile_id || data?.health_form_information?.profile_id || data?.health_profile_id;
            return { type: ['student', 'employee'].includes(type) ? type : null, id };
        }

        function showAlreadyApprovedResult(data) {
            const record = clinicClearanceRecord(data);
            window.ApprovedClearanceReview?.configure(
                isClinicLookupMode() ? record.type : null,
                record.id
            );
            window.ClinicMedicalClearance?.loadRecord(
                document.querySelector('#applicantAlreadyApprovedResult [data-clearance-panel]'),
                isClinicLookupMode() ? record.type : null,
                record.id
            );
            const approvedDate = data.approved_at
                || data.verified_at
                || data.certified_at
                || data.updated_at
                || '';
            const isEmployee = isClinicLookupMode();
            const personType = isEmployee ? (data.record_type === 'student' ? 'student' : (data.record_type === 'dependent' ? 'dependent' : 'employee')) : 'applicant';
            if (lookupModalTitle) lookupModalTitle.textContent = isEmployee ? 'Health Form Status' : 'Encode Assessment';
            if (lookupModalSubtitle) lookupModalSubtitle.textContent = `Review the ${personType}'s clinic assessment status.`;
            if (alreadyApprovedMessage) {
                alreadyApprovedMessage.textContent = `This ${personType}'s health profile has already been cleared by the clinic. No further assessment is required.`;
            }
            if (alreadyApprovedMeta) {
                alreadyApprovedMeta.textContent = `Approved at: ${approvedDate || '-'}`;
            }
            modalShell?.classList.add('is-approved-result-only');
            alreadyApprovedResult?.classList.add('is-visible');
            alreadyApprovedCloseRow?.classList.add('is-visible');
            if (refStatus) {
                refStatus.className = 'ocr-status';
                refStatus.textContent = '';
                refStatus.hidden = true;
                refStatus.style.display = 'none';
            }
            if (defaultPane) defaultPane.style.display = 'none';
            document.querySelector('.applicant-ref-lookup-row')?.style.setProperty('display', 'none');
            if (foundCard) {
                foundCard.style.display = 'none';
                foundCard.dataset.initials = 'AP';
            }
            if (foundName) foundName.textContent = '';
            if (lookupDetails) lookupDetails.style.display = 'none';
            lookupDetails?.classList.remove('is-summary-visible');
            if (informationDetails) {
                informationDetails.classList.remove('is-visible');
                informationDetails.setAttribute('aria-hidden', 'true');
            }
            informationButton?.classList.remove('is-visible');
            informationButton?.setAttribute('aria-expanded', 'false');
            medicalConditionButton?.classList.remove('is-visible');
            medicalConditionButton?.setAttribute('aria-expanded', 'false');
            documentsButton?.classList.remove('is-visible');
            pendingHistoryButton?.classList.remove('is-visible');
            pendingHistoryButton?.setAttribute('aria-expanded', 'false');
            pendingHistoryWrap?.classList.remove('is-open');
            savedAssessmentButton?.classList.remove('is-visible');
            renderDocuments([]);

            if (findBtn) {
                findBtn.disabled = true;
                findBtn.textContent = 'Already Approved';
            }

            alreadyApprovedCloseButton?.focus({ preventScroll: true });
        }

        function closeDocumentPreview() {
            if (previewFrame) {
                previewFrame.removeAttribute('src');
                previewFrame.style.display = 'none';
            }
            if (previewImage) {
                previewImage.removeAttribute('src');
                previewImage.style.display = 'none';
            }
            if (previewTitle) previewTitle.textContent = 'Document Preview';
            if (previewEmpty) previewEmpty.style.display = 'flex';
            if (previewOpen) {
                previewOpen.removeAttribute('href');
                previewOpen.style.display = 'none';
            }
            if (documentsGrid) {
                documentsGrid.querySelectorAll('.applicant-document-card').forEach(function (card) {
                    card.classList.remove('is-active');
                });
            }
        }

        function closeDocumentsModal() {
            if (documentsModal) documentsModal.classList.remove('show');
            closeDocumentPreview();
        }

        function renderDocuments(documents) {
            currentDocuments = Array.isArray(documents) ? documents : [];

            if (documentsCount) documentsCount.textContent = String(currentDocuments.length);
            if (!documentsGrid) return;

            documentsGrid.replaceChildren();
            closeDocumentPreview();

            if (!currentDocuments.length) {
                const empty = document.createElement('div');
                empty.className = 'applicant-documents-empty';
                empty.textContent = syncDocumentsModalCopy();
                documentsGrid.appendChild(empty);
                return;
            }

            currentDocuments.forEach(function (documentItem) {
                const card = document.createElement('article');
                card.className = 'applicant-document-card';

                const icon = document.createElement('span');
                icon.className = 'applicant-document-icon';
                icon.textContent = documentItem.type === 'image' ? 'IMG' : (documentItem.type === 'form' ? 'FORM' : 'FILE');

                const copy = document.createElement('div');
                copy.className = 'applicant-document-copy';
                const title = document.createElement('strong');
                title.textContent = documentItem.label || 'Clinic Document';
                const type = document.createElement('span');
                type.textContent = documentItem.missing
                    ? 'Missing upload'
                    : (documentItem.type === 'form'
                    ? 'Official health form layout'
                    : (documentItem.type === 'image' ? 'Uploaded image' : 'Uploaded document'));
                copy.append(title, type);

                const actions = document.createElement('div');
                actions.className = 'applicant-document-actions';
                const thumbnail = document.createElement('div');
                thumbnail.className = 'private-document-thumbnail';
                thumbnail.setAttribute('aria-hidden', 'true');
                const thumbnailLabel = document.createElement('span');
                thumbnailLabel.textContent = documentItem.label || 'Clinic Document';
                thumbnail.append(thumbnailLabel);

                if (documentItem.missing || !documentItem.url) {
                    const missingBadge = document.createElement('span');
                    missingBadge.className = 'applicant-document-view is-disabled';
                    missingBadge.textContent = 'Missing';
                    actions.append(missingBadge);
                    card.classList.add('is-missing');
                } else {
                    const openLink = document.createElement('a');
                    openLink.className = 'applicant-document-view';
                    openLink.href = documentItem.url || '#';
                    openLink.target = '_blank';
                    openLink.rel = 'noopener noreferrer';
                    openLink.textContent = 'Open';

                    actions.append(openLink);
                }
                card.append(icon, copy, thumbnail, actions);
                documentsGrid.appendChild(card);
            });

        }

        function setEntryMode(isActive) {
            if (isClinicLookupMode() && lookupModalTitle) lookupModalTitle.textContent = isActive ? 'ID Lookup' : 'Medical Certificate Issuance';
            if (isClinicLookupMode() && lookupModalSubtitle) lookupModalSubtitle.textContent = isActive
                ? 'Look up a student, employee, or dependent by ID number.' : 'Look up employee, student, or dependent records, or resume saved forms.';
            if (defaultPane) defaultPane.style.display = isActive ? 'none' : 'flex';
            if (entryPane) entryPane.classList.toggle('is-visible', isActive);
            if (backToFinalReviewList) {
                backToFinalReviewList.classList.toggle('is-visible', isActive && currentApplicantWorkflow === 'final_review' && !isClinicLookupMode());
            }
            if (!isActive) resetLookupState();
            if (isActive && refStatus && !String(refStatus.textContent || '').trim()) {
                refStatus.hidden = true;
                refStatus.style.display = 'none';
            }
            if (isActive && refInput) {
                setTimeout(() => refInput.focus(), 0);
            }
        }

        function resetLookupState() {
            referenceLookupRequestId++;
            savedDraftResumeContext = null;
            if (repeatClearanceReview || isClinicLookupMode()) modalShell?.classList.remove('is-final-review-workflow', 'is-final-review-toolbar-stuck', 'is-clinic-final-review');
            repeatClearanceReview = null;
            currentClinicLookupData = null;
            finalReviewTimeInRequest = Promise.resolve({ok: true});
            findBtn?.removeEventListener('click', submitRepeatMedicalClearance);
            window.ReviewMedicalClearance?.reset();
            pendingReferenceLookup = null;
            if (entryPane) entryPane.classList.remove('is-reference-verification', 'is-reference-lookup');
            if (referenceVerification) referenceVerification.hidden = true;
            if (referenceVerificationWarning) referenceVerificationWarning.hidden = true;
            if (referenceVerificationFormStatus) {
                referenceVerificationFormStatus.className = 'applicant-reference-form-status';
                referenceVerificationFormStatus.textContent = 'Not yet filled';
            }
            if (referenceVerificationContinue) referenceVerificationContinue.disabled = true;
            hideAlreadyApprovedResult();
            if (modalShell) modalShell.classList.remove('has-lookup-result');
            if (modalShell && !isClinicLookupMode()) {
                modalShell.classList.remove('is-employee-lookup');
                modalShell.classList.add('is-applicant-lookup');
            }
            positionApplicantFileActions();
            renderDocuments([]);
            closeHealthInfoModal();
            closeMedicalConditionModal();
            closeDocumentsModal();
            if (refStatus) {
                refStatus.className = 'ocr-status';
                refStatus.textContent = '';
                refStatus.hidden = true;
                refStatus.style.display = 'none';
            }
            if (foundCard) {
                foundCard.style.display = 'none';
                foundCard.dataset.initials = 'AP';
            }
            if (foundName) foundName.textContent = '';
            if (lookupDetails) lookupDetails.style.display = 'none';
            lookupDetails?.classList.remove('is-summary-visible');
            if (informationDetails) {
                informationDetails.classList.remove('is-visible');
                informationDetails.setAttribute('aria-hidden', 'true');
            }
            if (medicalConditionDetails) {
                medicalConditionDetails.classList.remove('is-visible');
                medicalConditionDetails.setAttribute('aria-hidden', 'true');
            }
            if (informationButton) {
                informationButton.classList.remove('is-visible');
                const label = informationButton.querySelector('[data-information-button-label]');
                if (label) label.textContent = 'Personal Information';
                informationButton.setAttribute('aria-expanded', 'false');
            }
            if (medicalConditionButton) {
                medicalConditionButton.classList.remove('is-visible');
                const label = medicalConditionButton.querySelector('[data-condition-button-label]');
                if (label) label.textContent = 'Medical Condition';
                medicalConditionButton.setAttribute('aria-expanded', 'false');
            }
            if (conditionBadge) {
                conditionBadge.classList.remove('has-condition');
                conditionBadge.textContent = 'Condition: No Medical Condition';
            }
            if (documentsButton) documentsButton.classList.remove('is-visible');
            if (pendingHistoryWrap) pendingHistoryWrap.classList.remove('is-open');
            if (pendingHistoryButton) {
                pendingHistoryButton.classList.remove('is-visible');
                pendingHistoryButton.setAttribute('aria-expanded', 'false');
            }
            if (pendingHistoryReason) pendingHistoryReason.textContent = '-';
            if (pendingHistoryOther) pendingHistoryOther.textContent = '-';
            currentHealthInfoData = {};
            currentHealthInfoSection = 'personal_information';
            setHealthInfoEditing(false);
            if (savedAssessmentButton) savedAssessmentButton.classList.remove('is-visible');
            if (savedAssessmentModal) {
                savedAssessmentModal.classList.remove('show');
                savedAssessmentModal.setAttribute('aria-hidden', 'true');
            }
            currentLookupRef = '';
            currentLookupName = '';
            currentLookupRedirect = '';
            currentAssessmentReview = {};
            currentRecordType = isClinicLookupMode() ? 'employee' : 'applicant';
            if (!isClinicLookupMode()) currentApplicantWorkflow = 'select';
            if (defaultPane) defaultPane.style.display = 'flex';
            const introCopy = defaultPane?.querySelector('.applicant-ref-copy');
            if (introCopy) introCopy.style.display = '';
            if (entryPane) entryPane.classList.remove('is-visible');
            if (workflowChoices) workflowChoices.style.display = isClinicLookupMode() ? 'none' : 'grid';
            if (employeeManagementChoices) employeeManagementChoices.style.display = isClinicLookupMode() ? 'grid' : 'none';
            if (finalReviewList) finalReviewList.classList.remove('is-visible');
            if (employeeDraftList) employeeDraftList.classList.remove('is-visible');
            if (showEntryBtn) showEntryBtn.style.display = 'none';
            if (backToFinalReviewList) backToFinalReviewList.classList.remove('is-visible');
            if (medicalConditionSection) {
                medicalConditionSection.classList.remove('show');
                medicalConditionSection.style.removeProperty('display');
            }
            document.querySelectorAll('input[name="applicant_findings_status"]').forEach(function (input) {
                input.checked = false;
            });
            document.querySelectorAll('input[name="applicant_clearance_decision"]').forEach(function (input) {
                input.checked = false;
            });
            const conditionFields = document.getElementById('applicantConditionFields');
            const clearanceDecisionFields = document.getElementById('applicantClearanceDecisionFields');
            const pendingDecisionFields = document.getElementById('applicantPendingDecisionFields');
            const normalRemarksFields = document.getElementById('applicantNormalRemarksFields');
            const findingRemarksField = document.getElementById('applicantFindingRemarksField');
            if (conditionFields) conditionFields.style.display = 'none';
            if (clearanceDecisionFields) clearanceDecisionFields.style.display = 'none';
            if (pendingDecisionFields) pendingDecisionFields.style.display = 'none';
            if (normalRemarksFields) normalRemarksFields.style.display = 'none';
            if (findingRemarksField) findingRemarksField.style.display = 'none';
            ['applicantMedicalCondition', 'applicantFindingRemarks', 'applicantConditionRemarks', 'applicantNormalRemarks', 'applicantHeight', 'applicantWeight', 'applicantBloodPressure', 'applicantPulseRate', 'applicantRespiratoryRate', 'applicantTemperature', 'applicantCovidPositiveDate', 'applicantOtherPendingReasonText', 'applicantEncodeRemarks'].forEach(function (id) {
                const field = document.getElementById(id);
                if (field) field.value = '';
            });
            const encodeRemarksInput = document.getElementById('applicantEncodeRemarks');
            if (encodeRemarksInput) {
                encodeRemarksInput.readOnly = false;
                encodeRemarksInput.placeholder = 'Optional assessment notes from the encoding station...';
            }
            setFinalReviewPhysicalReadonly(false);
            document.querySelectorAll('input[name="applicant_covid_positive"]').forEach(function (input) {
                input.checked = false;
                input.disabled = false;
            });
            document.querySelectorAll('input[name="resubmission_required_documents[]"]').forEach(function (input) {
                input.checked = false;
            });
            ['applicantHasMedicalCondition', 'applicantIncompleteRequirements', 'applicantNeedsPhysicianEvaluation', 'applicantNeedsFurtherEvaluation', 'applicantNeedsHealthFormCorrection', 'applicantOtherPendingReason'].forEach(function (id) {
                const field = document.getElementById(id);
                if (field) field.checked = false;
            });
            if (typeof syncFindingsReviewFields === 'function') syncFindingsReviewFields();
            if (typeof syncCovidPositiveFields === 'function') syncCovidPositiveFields();

            // Show input form elements again
            const lookupRow = document.querySelector('.applicant-ref-lookup-row');
            if (lookupRow) lookupRow.style.display = 'flex';

            // Reset button text and events back to Find mode
            resetLookupButtonToFind();

            if (modalShell) {
                modalShell.classList.remove('is-final-review-toolbar-stuck', 'is-student-lookup', 'is-dependent-lookup');
            }
            if (applicantFileActions) {
                delete applicantFileActions.dataset.stickyOriginTop;
            }
            if (applicantModalBody) {
                applicantModalBody.style.alignItems = 'center';
                applicantModalBody.style.justifyContent = 'center';
                applicantModalBody.style.minHeight = '220px';
                applicantModalBody.scrollTop = 0;
            }
        }

        function syncFinalReviewToolbarState() {
            if (!modalShell || !applicantModalBody || !applicantFileActions) return;
            const canStick = modalShell.classList.contains('has-lookup-result')
                && modalShell.classList.contains('is-final-review-workflow');

            if (!canStick) {
                modalShell.classList.remove('is-final-review-toolbar-stuck');
                delete applicantFileActions.dataset.stickyOriginTop;
                return;
            }

            if (!applicantFileActions.dataset.stickyOriginTop || !modalShell.classList.contains('is-final-review-toolbar-stuck')) {
                applicantFileActions.dataset.stickyOriginTop = String(Math.max(0, applicantFileActions.offsetTop));
            }

            const stickyOriginTop = parseFloat(applicantFileActions.dataset.stickyOriginTop || '0');
            const shouldStick = applicantModalBody.scrollTop >= Math.max(1, stickyOriginTop - 2);
            modalShell.classList.toggle('is-final-review-toolbar-stuck', shouldStick);
        }

        function openApplicantsModal() {
            if (!backdrop) return;
            applyLookupMode('applicant');
            setApplicantWorkflow('select');
            backdrop.classList.add('show');
            setEntryMode(false);
            if (refInput) refInput.value = '';
        }

        function openClinicLookupModal() {
            if (!backdrop) return;
            applyLookupMode('clinic');
            currentApplicantWorkflow = 'review';
            backdrop.classList.add('show');
            setEntryMode(false);
            if (refInput) refInput.value = '';
        }

        function closeApplicantsModal() {
            if (backdrop) backdrop.classList.remove('show');
            closeHealthInfoModal();
            closeMedicalConditionModal();
            if (employeeDraftList) employeeDraftList.classList.remove('is-visible');
            if (modalShell) modalShell.classList.remove('is-employee-drafts-workflow');
            setEntryMode(false);
            if (refInput) refInput.value = '';
        }

        function setStatus(type, msg, options = {}) {
            const cleanMessage = String(msg || '').trim();
            const toastOnly = options.toastOnly === true;

            if (toastOnly && cleanMessage && typeof window.showAdminToast === 'function') {
                window.showAdminToast(type, cleanMessage);
                if (refStatus) {
                    refStatus.className = 'ocr-status';
                    refStatus.textContent = '';
                    refStatus.hidden = true;
                    refStatus.style.display = 'none';
                }
                return;
            }

            if (cleanMessage && isClinicLookupMode() && ['success', 'error'].includes(type)) {
                window.showAdminToast?.(type, cleanMessage);
            }
            if (!refStatus) return;
            if (cleanMessage === '') {
                refStatus.className = 'ocr-status';
                refStatus.textContent = '';
                refStatus.hidden = true;
                refStatus.style.display = 'none';
                return;
            }
            refStatus.hidden = false;
            refStatus.style.display = 'block';
            refStatus.className = 'ocr-status ' + type + ' is-visible';
            refStatus.textContent = cleanMessage;
            if (type === 'error' && !isClinicLookupMode()) {
                showFinalReviewErrorModal(cleanMessage);
            }
        }

        function setFinalReviewPhysicalReadonly(locked) {
            const physicalFieldIds = [
                'applicantHeight',
                'applicantWeight',
                'applicantBloodPressure',
                'applicantPulseRate',
                'applicantRespiratoryRate',
                'applicantTemperature',
                'applicantCovidPositiveDate'
            ];

            physicalFieldIds.forEach(function (id) {
                const field = document.getElementById(id);
                if (field) field.readOnly = Boolean(locked);
            });

            document.querySelectorAll('input[name="applicant_covid_positive"]').forEach(function (input) {
                input.disabled = Boolean(locked);
            });

            const physicalPanel = document.querySelector('#applicantRefModal .employee-physical-assessment-panel');
            if (physicalPanel) {
                physicalPanel.classList.toggle('is-readonly-review', Boolean(locked));
            }
        }

        function populateAssessmentReview(review) {
            const savedReview = review && typeof review === 'object' ? review : {};
            const isChecked = (value) => value === true || value === 1 || value === '1';

            document.querySelectorAll('input[name="applicant_findings_status"]').forEach(function (input) {
                input.checked = input.value === (savedReview.findings_status || '');
            });
            document.querySelectorAll('input[name="applicant_clearance_decision"]').forEach(function (input) {
                input.checked = input.value === (savedReview.clearance_decision || 'approve');
            });

            const fieldValues = {
                applicantMedicalCondition: savedReview.medical_condition || '',
                applicantReferralTo: savedReview.referral_to || '',
                applicantReferralNotes: savedReview.referral_notes || '',
                applicantFindingRemarks: savedReview.med_assessment_remarks || savedReview.approval_remarks || savedReview.condition_remarks || savedReview.pending_remarks || '',
                applicantConditionRemarks: savedReview.condition_remarks || savedReview.pending_remarks || savedReview.med_assessment_remarks || savedReview.normal_remarks || '',
                applicantNormalRemarks: savedReview.normal_remarks || savedReview.approval_remarks || savedReview.med_assessment_remarks || savedReview.condition_remarks || savedReview.pending_remarks || '',
                applicantHeight: savedReview.height !== null && savedReview.height !== undefined && savedReview.height !== '' ? formatHeightFeet(savedReview.height) : '',
                applicantWeight: savedReview.weight ?? '',
                applicantBloodPressure: savedReview.blood_pressure || '',
                applicantPulseRate: savedReview.pulse_rate ?? '',
                applicantRespiratoryRate: savedReview.respiratory_rate ?? '',
                applicantTemperature: savedReview.temperature ?? '',
                applicantCovidPositiveDate: savedReview.covid_positive_date || '',
                applicantOtherPendingReasonText: savedReview.other_pending_reason || '',
                applicantEncodeRemarks: savedReview.encode_remarks || ''
            };
            Object.entries(fieldValues).forEach(function ([id, value]) {
                const field = document.getElementById(id);
                if (field) field.value = value;
            });

            const checkboxValues = {
                applicantHasMedicalCondition: savedReview.has_medical_condition,
                applicantReferralRequired: savedReview.referral_required,
                applicantIncompleteRequirements: savedReview.incomplete_requirements,
                applicantNeedsPhysicianEvaluation: savedReview.needs_physician_evaluation,
                applicantNeedsFurtherEvaluation: savedReview.needs_further_evaluation,
                applicantNeedsHealthFormCorrection: savedReview.needs_health_form_correction,
                applicantOtherPendingReason: Boolean(savedReview.other_pending_reason)
            };
            Object.entries(checkboxValues).forEach(function ([id, value]) {
                const field = document.getElementById(id);
                if (field) field.checked = isChecked(value) || value === true;
            });
            const savedResubmissionDocuments = Array.isArray(savedReview.resubmission_required_documents)
                ? savedReview.resubmission_required_documents
                : [];
            document.querySelectorAll('input[name="resubmission_required_documents[]"]').forEach(function (input) {
                input.checked = savedResubmissionDocuments.includes(input.value);
            });

            document.querySelectorAll('input[name="applicant_covid_positive"]').forEach(function (input) {
                input.checked = input.value === (savedReview.covid_positive || '');
            });

            if (typeof syncFindingsReviewFields === 'function') {
                syncFindingsReviewFields();
            }
            if (typeof syncCovidPositiveFields === 'function') {
                syncCovidPositiveFields();
            }
            if (typeof validateVitals === 'function') {
                validateVitals();
            }
        }

        function employeeDraftStorageKey(reference) {
            return 'employee-health-draft:' + String(reference || '').trim().toUpperCase();
        }

        function readLocalEmployeeDraft(reference) {
            try {
                const saved = localStorage.getItem(employeeDraftStorageKey(reference));
                return saved ? JSON.parse(saved) : {};
            } catch (error) {
                return {};
            }
        }

        function applicantFinalReviewDraftStorageKey(reference) {
            return 'applicant-final-review-draft:' + String(reference || '').trim().toUpperCase();
        }

        function readLocalApplicantFinalReviewDraft(reference) {
            try {
                const saved = localStorage.getItem(applicantFinalReviewDraftStorageKey(reference));
                return saved ? JSON.parse(saved) : {};
            } catch (error) {
                return {};
            }
        }

        function clearLocalApplicantFinalReviewDraft(reference) {
            try {
                localStorage.removeItem(applicantFinalReviewDraftStorageKey(reference));
            } catch (error) {
                // The server draft is already cleared when the decision is finalized.
            }
        }

        function applyReviewDraftFields(savedDraft) {
            if (!Object.keys(savedDraft).length) return;

            document.querySelectorAll('#applicantRefModal [name]').forEach(function (field) {
                const baseName = field.name.endsWith('[]') ? field.name.slice(0, -2) : field.name;
                if (!Object.prototype.hasOwnProperty.call(savedDraft, baseName)) return;

                const savedValue = savedDraft[baseName];
                if (field.type === 'checkbox' || field.type === 'radio') {
                    const values = Array.isArray(savedValue) ? savedValue.map(String) : [String(savedValue ?? '')];
                    field.checked = values.includes(String(field.value));
                } else if (field.tagName === 'SELECT' || field.type !== 'file') {
                    field.value = Array.isArray(savedValue) ? (savedValue[0] ?? '') : (savedValue ?? '');
                    if (field.hasAttribute('data-height-feet')) field.value = window.ClinicHeight.format(field.value);
                }
            });

            syncFindingsReviewFields();
            syncCovidPositiveFields();
            validateVitals();
        }

        function normalizeDependentExamOption(value) {
            const token = String(value ?? '')
                .trim()
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '_')
                .replace(/^_+|_+$/g, '');
            return ({
                w_o_glasses: 'without_glasses',
                w_glasses: 'with_glasses',
                n_a: 'na'
            })[token] || token;
        }

        function populateDependentAssessment(data) {
            const saved = data && typeof data === 'object' ? data : {};
            const fitStatus = String(saved.employee_exam_fit || '').trim();
            const fitOtherMatch = fitStatus.match(/^Others:\s*(.*)$/i);
            const values = { ...saved };
            if (fitOtherMatch) {
                values.employee_exam_fit = 'Others';
                values.employee_exam_fit_other = fitOtherMatch[1];
            }

            Object.entries(values).forEach(([name, value]) => {
                const fields = Array.from(document.querySelectorAll(`[name="${name}"]`));
                if (!fields.length) return;

                const selectedValues = Array.isArray(value) ? value : [value];
                fields.forEach((field) => {
                    if (field.type === 'checkbox' || field.type === 'radio') {
                        field.checked = selectedValues.some((item) =>
                            normalizeDependentExamOption(item) === normalizeDependentExamOption(field.value)
                        );
                    } else if (field.tagName === 'SELECT') {
                        field.value = String(value ?? '');
                    } else {
                        field.value = value ? String(value).slice(0, 10) : '';
                        if (field.hasAttribute('data-height-feet')) field.value = window.ClinicHeight.format(field.value);
                    }
                });
            });

            document.getElementById('employeeExamFit')?.dispatchEvent(new Event('change', { bubbles: true }));
            updateEmployeeBmi();
            updateEmployeeExamValidation();
        }

        function populateEmployeeDraft(draft) {
            if (!isClinicLookupMode()) return;
            if (currentRecordType === 'student') {
                // Student drafts are restored separately from employee/local backups.
                return;
            }
            const serverDraft = draft && typeof draft === 'object' ? draft : {};
            const savedDraft = Object.keys(serverDraft).length ? serverDraft : readLocalEmployeeDraft(currentLookupRef);
            applyReviewDraftFields(savedDraft);

            document.getElementById('employeeExamFit')?.dispatchEvent(new Event('change', { bubbles: true }));
            updateEmployeeBmi();
            updateEmployeeExamValidation();
        }

        function populateStudentAssessmentDraft(draft) {
            if (currentRecordType !== 'student' || !isClinicLookupMode()) return;
            if (draft?.lookup_scope === 'student_local') applyReviewDraftFields(draft);
        }

        function populateApplicantFinalReviewDraft(draft) {
            if (currentRecordType === 'student') return;
            if (!isFinalReviewWorkflow()) return;
            const serverDraft = draft && typeof draft === 'object' ? draft : {};
            const savedDraft = Object.keys(serverDraft).length
                ? serverDraft
                : readLocalApplicantFinalReviewDraft(currentLookupRef);
            applyReviewDraftFields(savedDraft);
            setFinalReviewPhysicalReadonly(true);
        }

        function renderPendingHistory(review) {
            const savedReview = review && typeof review === 'object' ? review : {};
            const pendingReasons = [];

            if (savedReview.incomplete_requirements) pendingReasons.push('Document Resubmission');
            if (savedReview.needs_physician_evaluation) pendingReasons.push('For Physician Evaluation');
            if (savedReview.needs_further_evaluation) pendingReasons.push('For Further Evaluation');
            if (savedReview.needs_health_form_correction) pendingReasons.push('Health Form Correction');
            if (savedReview.other_pending_reason) pendingReasons.push('Others');

            const remarks = String(savedReview.condition_remarks || savedReview.pending_remarks || savedReview.med_assessment_remarks || savedReview.normal_remarks || '').trim();
            const otherReason = String(savedReview.other_pending_reason || '').trim();
            const hasHistory = pendingReasons.length > 0 || remarks !== '' || otherReason !== '';

            if (pendingHistoryReason) pendingHistoryReason.textContent = pendingReasons.length ? pendingReasons.join(', ') : '-';
            if (pendingHistoryOther) {
                const otherText = [otherReason, remarks].filter(Boolean).join(otherReason && remarks ? ' - ' : '');
                pendingHistoryOther.textContent = otherText || '-';
            }
            if (pendingHistoryWrap) pendingHistoryWrap.classList.remove('is-open');
            if (pendingHistoryButton) {
                pendingHistoryButton.classList.toggle('is-visible', hasHistory && (isFinalReviewWorkflow() || isClinicLookupMode()));
                pendingHistoryButton.setAttribute('aria-expanded', 'false');
            }
        }

        function hasSavedAssessmentReview(review) {
            if (!review || typeof review !== 'object') return false;
            const status = String(review.clearance_status || '').trim();
            return Boolean(review.referral_required) || Boolean(review.findings_status && [
                'Pending/Conditional',
                'Pending Resubmission'
            ].includes(status));
        }

        function isEncodedForFinalReview(review, data) {
            const status = String(review?.clearance_status || data?.clearance_status || data?.clinic_status || '').trim();
            const physicalStatus = String(review?.physical_assessment_status || data?.physical_assessment_status || '').trim();

            return status === 'For Final Review'
                || physicalStatus === 'Encoded / For Final Review';
        }

        function numericValue(value) {
            const parsed = parseFloat(String(value ?? '').replace(/[^0-9.]/g, ''));
            return Number.isFinite(parsed) ? parsed : null;
        }

        function parseHeightFeet(value) {
            const rawValue = String(value ?? '').trim();
            if (!rawValue) return null;

            const feetInchesMatch = rawValue.match(/^(\d+)\s*(?:'|ft|feet)\s*(\d{1,2})?\s*(?:"|in|inch|inches)?\s*$/i);
            if (feetInchesMatch) {
                const feetPart = Number(feetInchesMatch[1]);
                const inchesPart = feetInchesMatch[2] === undefined ? 0 : Number(feetInchesMatch[2]);
                if (!Number.isFinite(feetPart) || !Number.isFinite(inchesPart) || inchesPart < 0 || inchesPart > 11) {
                    return null;
                }
                return feetPart + (inchesPart / 12);
            }

            const decimalFeetMatch = rawValue.match(/^\d+(?:\.\d+)?(?:\s*ft)?$/i);
            if (decimalFeetMatch) {
                return numericValue(rawValue);
            }

            return null;
        }

        function formatHeightFeet(value) {
            const rawValue = String(value ?? '').trim();
            if (!rawValue) return 'N/A';
            const parsedFeet = parseHeightFeet(rawValue);
            if (parsedFeet !== null) {
                const totalInches = Math.round(parsedFeet * 12);
                const feetPart = Math.floor(totalInches / 12);
                const inchesPart = totalInches % 12;
                return feetPart + "'" + inchesPart;
            }
            if (/ft|in/i.test(rawValue)) return rawValue;
            let feet = numericValue(rawValue);
            if (/cm/i.test(rawValue) || feet > 10) {
                feet = feet / 30.48;
            }
            return feet ? Number(feet.toFixed(2)) + ' ft' : 'N/A';
        }

        function formatWeightPounds(value) {
            const rawValue = String(value ?? '').trim();
            if (!rawValue) return 'N/A';
            if (/lbs?|pounds?/i.test(rawValue)) return rawValue;
            let pounds = numericValue(rawValue);
            if (/kg/i.test(rawValue)) {
                pounds = pounds * 2.20462;
            }
            return pounds ? Number(pounds.toFixed(2)) + ' lbs' : 'N/A';
        }

        function setVitalStatus(id, text, tone = 'muted') {
            const status = document.getElementById(id);
            if (!status) return;
            status.textContent = text;
            status.className = 'vital-status is-' + tone;
        }

        function classifyBmi(heightFeet, weightPounds) {
            if (!heightFeet || !weightPounds || heightFeet <= 0 || weightPounds <= 0) {
                return null;
            }

            const heightInches = heightFeet * 12;
            const bmi = (weightPounds * 703) / (heightInches * heightInches);
            const rounded = Number(bmi.toFixed(1));

            if (rounded < 18.5) {
                return { text: 'Underweight', tone: 'warning', bmi: rounded, category: 'Underweight', categoryKey: 'underweight' };
            }
            if (rounded < 25) {
                return { text: 'Normal', tone: 'normal', bmi: rounded, category: 'Normal', categoryKey: 'normal' };
            }
            if (rounded < 30) {
                return { text: 'Overweight', tone: 'warning', bmi: rounded, category: 'Overweight', categoryKey: 'overweight' };
            }

            return { text: 'Obese', tone: 'danger', bmi: rounded, category: 'Obese', categoryKey: 'obese' };
        }

        function formatPounds(value) {
            return Number(value.toFixed(1)) + ' lbs';
        }

        function setBmiGaugeClass(card, categoryKey) {
            if (!card) return;
            card.classList.remove('is-underweight', 'is-normal', 'is-overweight', 'is-obese');
            if (categoryKey) {
                card.classList.add('is-' + categoryKey);
            }
        }

        function bmiNeedleDegrees(bmi) {
            const minBmi = 12;
            const maxBmi = 45;
            const clamped = Math.min(maxBmi, Math.max(minBmi, bmi));
            return -90 + ((clamped - minBmi) / (maxBmi - minBmi)) * 180;
        }

        function updateBmiGauge(heightFeet, weightPounds, bmiStatus) {
            const card = document.getElementById('bmiGaugeCard');
            const title = document.getElementById('bmiGaugeTitle');
            const category = document.getElementById('bmiGaugeCategory');
            const value = document.getElementById('bmiGaugeValue');
            const needle = document.getElementById('bmiGaugeNeedle');
            const healthyWeight = document.getElementById('bmiHealthyWeight');
            const weightGoal = document.getElementById('bmiWeightGoal');
            const bmiPrime = document.getElementById('bmiPrime');
            const ponderal = document.getElementById('bmiPonderal');

            if (!card || !title || !category || !value || !needle) return;

            if (!bmiStatus || !heightFeet || !weightPounds || heightFeet <= 0 || weightPounds <= 0) {
                setBmiGaugeClass(card, '');
                title.textContent = 'BMI pending';
                category.textContent = 'Enter height and weight';
                value.textContent = 'BMI --';
                needle.style.transform = 'translateX(-50%) rotate(-90deg)';
                if (healthyWeight) healthyWeight.textContent = 'Healthy weight for this height: --';
                if (weightGoal) weightGoal.textContent = 'Enter height and weight to calculate BMI.';
                if (bmiPrime) bmiPrime.textContent = 'BMI Prime: --';
                if (ponderal) ponderal.textContent = 'Ponderal Index: --';
                return;
            }

            const heightInches = heightFeet * 12;
            const healthyMin = (18.5 * heightInches * heightInches) / 703;
            const healthyMax = (25 * heightInches * heightInches) / 703;
            const heightMeters = heightFeet * 0.3048;
            const weightKg = weightPounds * 0.45359237;
            const ponderalIndex = weightKg / Math.pow(heightMeters, 3);
            const bmi = bmiStatus.bmi;

            setBmiGaugeClass(card, bmiStatus.categoryKey);
            title.textContent = 'BMI = ' + bmi + ' kg/m2';
            category.textContent = '(' + bmiStatus.category + ')';
            value.textContent = 'BMI = ' + bmi;
            needle.style.transform = 'translateX(-50%) rotate(' + bmiNeedleDegrees(bmi).toFixed(1) + 'deg)';
            if (healthyWeight) {
                healthyWeight.textContent = 'Healthy weight for this height: ' + formatPounds(healthyMin) + ' - ' + formatPounds(healthyMax);
            }
            if (weightGoal) {
                if (bmi < 18.5) {
                    weightGoal.textContent = 'Gain ' + formatPounds(healthyMin - weightPounds) + ' to reach a BMI of 18.5.';
                } else if (bmi >= 25) {
                    weightGoal.textContent = 'Lose ' + formatPounds(weightPounds - healthyMax) + ' to reach a BMI of 25.';
                } else {
                    weightGoal.textContent = 'Weight is within the healthy BMI range.';
                }
            }
            if (bmiPrime) bmiPrime.textContent = 'BMI Prime: ' + Number((bmi / 25).toFixed(2));
            if (ponderal) ponderal.textContent = 'Ponderal Index: ' + Number(ponderalIndex.toFixed(1)) + ' kg/m3';
        }

        function classifyBloodPressure(value) {
            const match = String(value ?? '').trim().match(/^(\d{2,3})\s*\/\s*(\d{2,3})$/);
            if (!match) return null;

            const systolic = Number(match[1]);
            const diastolic = Number(match[2]);
            if (!Number.isFinite(systolic) || !Number.isFinite(diastolic)) return null;
            if (systolic < 90 || diastolic < 60) return { text: 'Low', tone: 'warning' };
            if (systolic > 120 || diastolic > 80) return { text: 'High', tone: 'warning' };

            return { text: 'Normal', tone: 'normal' };
        }

        function formatBloodPressureInput(input) {
            if (!input || input.dataset.bpFormatting === 'true') return;

            const raw = String(input.value ?? '');
            let nextValue = raw;
            if (!raw.includes('/')) {
                const digits = raw.replace(/\D/g, '').slice(0, 6);
                nextValue = digits.length > 3
                    ? digits.slice(0, 3) + '/' + digits.slice(3)
                    : digits;
            } else {
                const parts = raw.split('/');
                const systolic = (parts.shift() || '').replace(/\D/g, '').slice(0, 3);
                const diastolic = parts.join('').replace(/\D/g, '').slice(0, 3);
                nextValue = systolic + '/' + diastolic;
            }
            if (nextValue !== raw) {
                input.dataset.bpFormatting = 'true';
                input.value = nextValue;
                input.dataset.bpFormatting = 'false';
            }
        }

        function classifyNumberRange(value, normalMin, normalMax, invalidMin, invalidMax, lowText = 'Low', highText = 'High') {
            const number = Number(value);
            if (!Number.isFinite(number)) return null;
            if (number < invalidMin || number > invalidMax) return { text: 'Invalid', tone: 'danger' };
            if (number < normalMin) return { text: lowText, tone: 'warning' };
            if (number > normalMax) return { text: highText, tone: 'warning' };

            return { text: 'Normal', tone: 'normal' };
        }

        function updateVitalIndicators() {
            const heightInput = document.getElementById('applicantHeight');
            const weightInput = document.getElementById('applicantWeight');
            const bpInput = document.getElementById('applicantBloodPressure');
            const prInput = document.getElementById('applicantPulseRate');
            const rrInput = document.getElementById('applicantRespiratoryRate');
            const tempInput = document.getElementById('applicantTemperature');
            const covidValue = document.querySelector('input[name="applicant_covid_positive"]:checked')?.value || '';

            const heightFeet = parseHeightFeet(heightInput?.value);
            if (heightInput) window.ClinicHeight.validate(heightInput);
            const weightPounds = Number(weightInput?.value);
            let bmiStatus = null;

            if (!heightInput?.value) {
                setVitalStatus('heightStatus', 'Pending');
            } else if (heightFeet === null || heightFeet < 1 || heightFeet > 10) {
                setVitalStatus('heightStatus', 'Invalid', 'danger');
            } else {
                setVitalStatus('heightStatus', 'Valid', 'normal');
            }

            if (!weightInput?.value) {
                setVitalStatus('weightStatus', 'BMI pending');
            } else if (!Number.isFinite(weightPounds) || weightPounds < 1 || weightPounds > 1100) {
                setVitalStatus('weightStatus', 'Invalid', 'danger');
            } else {
                bmiStatus = classifyBmi(heightFeet, weightPounds);
                if (bmiStatus) {
                    setVitalStatus('weightStatus', bmiStatus.text, bmiStatus.tone);
                } else {
                    setVitalStatus('weightStatus', 'BMI needs height', 'muted');
                }
            }

            updateBmiGauge(heightFeet, weightInput?.value ? weightPounds : null, bmiStatus);

            const bpStatus = bpInput?.value ? classifyBloodPressure(bpInput.value) : null;
            setVitalStatus('bpStatus', bpInput?.value ? (bpStatus?.text || 'Invalid') : 'Pending', bpStatus?.tone || (bpInput?.value ? 'danger' : 'muted'));

            const pulseStatus = prInput?.value ? classifyNumberRange(prInput.value, 60, 100, 1, 300) : null;
            setVitalStatus('pulseStatus', prInput?.value ? (pulseStatus?.text || 'Invalid') : 'Pending', pulseStatus?.tone || (prInput?.value ? 'danger' : 'muted'));

            const respiratoryStatus = rrInput?.value ? classifyNumberRange(rrInput.value, 12, 20, 1, 120) : null;
            setVitalStatus('respiratoryStatus', rrInput?.value ? (respiratoryStatus?.text || 'Invalid') : 'Pending', respiratoryStatus?.tone || (rrInput?.value ? 'danger' : 'muted'));

            const temperatureStatus = tempInput?.value ? classifyNumberRange(tempInput.value, 36.5, 37.5, 30, 45, 'Low', Number(tempInput?.value) > 38.5 ? 'High fever' : 'High') : null;
            setVitalStatus('temperatureStatus', tempInput?.value ? (temperatureStatus?.text || 'Invalid') : 'Pending', temperatureStatus?.tone || (tempInput?.value ? 'danger' : 'muted'));

            if (!covidValue) {
                setVitalStatus('covidStatus', 'Pending');
            } else if (covidValue === 'No') {
                setVitalStatus('covidStatus', 'Negative', 'normal');
            } else {
                setVitalStatus('covidStatus', 'Positive', 'danger');
            }
        }

        function updateEmployeeBmi() {
            const heightInput = document.querySelector('[name="employee_exam_height"]');
            const weightInput = document.querySelector('[name="employee_exam_weight"]');
            const bmiInput = document.querySelector('[name="employee_exam_bmi"]');
            if (!heightInput || !weightInput || !bmiInput) return;

            const heightFeet = parseHeightFeet(heightInput.value);
            const weightPounds = Number(weightInput.value);
            const bmiStatus = classifyBmi(heightFeet, weightPounds);

            bmiInput.value = bmiStatus ? bmiStatus.bmi : '';
            const bmiCategory = document.getElementById('employeeBmiCategory');
            if (bmiCategory) {
                bmiCategory.textContent = bmiStatus ? bmiStatus.category : 'Pending';
                bmiCategory.className = 'employee-bmi-category' + (bmiStatus ? ' is-' + bmiStatus.categoryKey : '');
            }
            updateBmiGauge(heightFeet, weightPounds, bmiStatus);
            updateEmployeeExamValidation();
        }

        function setEmployeeExamValidation(id, text, isValid) {
            const status = document.getElementById(id);
            if (!status) return;
            status.textContent = text;
            status.className = 'employee-exam-validation ' + (isValid === null ? '' : (isValid ? 'is-valid' : 'is-invalid'));
        }

        function updateEmployeeExamValidation() {
            const value = (name) => document.querySelector('[name="' + name + '"]')?.value?.trim() || '';
            const height = value('employee_exam_height');
            const heightField = document.querySelector('[name="employee_exam_height"]');
            if (heightField) window.ClinicHeight.validate(heightField);
            const heightFeet = parseHeightFeet(height);
            setEmployeeExamValidation('employeeHeightValidation', !height ? 'Pending' : (heightFeet !== null && heightFeet >= 1 && heightFeet <= 10 ? 'Valid' : 'Invalid'), !height ? null : (heightFeet !== null && heightFeet >= 1 && heightFeet <= 10));

            const weight = Number(value('employee_exam_weight'));
            setEmployeeExamValidation('employeeWeightValidation', !value('employee_exam_weight') ? 'Pending' : (Number.isFinite(weight) && weight > 0 && weight <= 1100 ? 'Valid' : 'Invalid'), !value('employee_exam_weight') ? null : (Number.isFinite(weight) && weight > 0 && weight <= 1100));

            const bp = value('employee_exam_bp');
            const bpStatus = bp ? classifyBloodPressure(bp) : null;
            setEmployeeExamValidation('employeeBpValidation', !bp ? 'Pending' : (bpStatus ? 'Valid' : 'Invalid'), !bp ? null : Boolean(bpStatus));

            const hr = Number(value('employee_exam_hr'));
            setEmployeeExamValidation('employeeHrValidation', !value('employee_exam_hr') ? 'Pending' : (Number.isFinite(hr) && hr >= 1 && hr <= 300 ? 'Valid' : 'Invalid'), !value('employee_exam_hr') ? null : (Number.isFinite(hr) && hr >= 1 && hr <= 300));

            const rr = Number(value('employee_exam_rr'));
            setEmployeeExamValidation('employeeRrValidation', !value('employee_exam_rr') ? 'Pending' : (Number.isFinite(rr) && rr >= 1 && rr <= 120 ? 'Valid' : 'Invalid'), !value('employee_exam_rr') ? null : (Number.isFinite(rr) && rr >= 1 && rr <= 120));

            const temperature = Number(value('employee_exam_temperature'));
            setEmployeeExamValidation('employeeTemperatureValidation', !value('employee_exam_temperature') ? 'Pending' : (Number.isFinite(temperature) && temperature >= 30 && temperature <= 45 ? 'Valid' : 'Invalid'), !value('employee_exam_temperature') ? null : (Number.isFinite(temperature) && temperature >= 30 && temperature <= 45));
        }

        function getConditionSummary(review, lookupData) {
            const savedReview = review && typeof review === 'object' ? review : {};
            const conditionItems = Array.isArray(lookupData?.medical_condition_summary)
                ? lookupData.medical_condition_summary.filter(function (item) {
                    return item && String(item.value || '').trim() !== '';
                })
                : [];
            const hasProfileCondition = lookupData?.has_medical_condition === true
                || lookupData?.has_medical_condition === 1
                || lookupData?.has_medical_condition === '1'
                || conditionItems.length > 0;
            const hasReviewCondition = savedReview.has_medical_condition === true
                || savedReview.has_medical_condition === 1
                || savedReview.has_medical_condition === '1'
                || String(savedReview.medical_condition || '').trim() !== '';
            const hasReferral = savedReview.referral_required === true
                || savedReview.referral_required === 1
                || savedReview.referral_required === '1'
                || String(savedReview.referral_to || '').trim() !== '';
            const hasCondition = hasProfileCondition || hasReviewCondition;
            const pendingReasons = [];
            if (savedReview.incomplete_requirements) pendingReasons.push('Document Resubmission');
            if (savedReview.needs_physician_evaluation) pendingReasons.push('For Physician Evaluation');
            if (savedReview.needs_further_evaluation) pendingReasons.push('For Further Evaluation');
            if (savedReview.needs_health_form_correction) pendingReasons.push('Health Form Correction');
            if (savedReview.other_pending_reason) pendingReasons.push('Others: ' + savedReview.other_pending_reason);
            const profileConditionText = conditionItems.map(function (item) {
                return (item.label ? item.label + ': ' : '') + item.value;
            }).join('; ');

            return {
                hasCondition,
                status: hasCondition ? 'With Medical Condition' : 'No Medical Condition',
                condition: savedReview.medical_condition || profileConditionText || 'N/A',
                hasReferral,
                referral: hasReferral
                    ? [savedReview.referral_to, savedReview.referral_notes].filter(Boolean).join(' - ')
                    : 'N/A',
                reasons: pendingReasons.join(', ') || 'N/A',
                remarks: savedReview.med_assessment_remarks || savedReview.condition_remarks || savedReview.normal_remarks || 'N/A'
            };
        }

        function renderMedicalConditionView(review, lookupData) {
            const summary = getConditionSummary(review, lookupData || {});

            if (conditionBadge) {
                conditionBadge.classList.toggle('has-condition', summary.hasCondition);
                conditionBadge.textContent = 'Condition: ' + summary.status;
            }
            if (viewConditionStatus) viewConditionStatus.textContent = summary.status;
            if (viewMedicalCondition) viewMedicalCondition.textContent = summary.condition;
            if (viewConditionReasons) viewConditionReasons.textContent = summary.reasons;
            if (viewConditionRemarks) viewConditionRemarks.textContent = summary.remarks;
            if (viewReferral) viewReferral.textContent = summary.referral;

            return summary;
        }

        function renderSavedAssessmentReview(review, referenceNumber) {
            const savedReview = review && typeof review === 'object' ? review : {};
            const pendingReasons = [];
            if (savedReview.incomplete_requirements) pendingReasons.push('Document Resubmission');
            if (savedReview.needs_physician_evaluation) pendingReasons.push('For Physician Evaluation');
            if (savedReview.needs_further_evaluation) pendingReasons.push('For Further Evaluation');
            if (savedReview.needs_health_form_correction) pendingReasons.push('Health Form Correction');
            if (savedReview.other_pending_reason) pendingReasons.push('Others: ' + savedReview.other_pending_reason);

            const values = {
                savedReviewResult: savedReview.findings_status || '-',
                savedReviewReasons: pendingReasons.join(', ') || '-',
                savedReviewCondition: savedReview.medical_condition || '-',
                savedReviewReferral: savedReview.referral_required
                    ? [savedReview.referral_to, savedReview.referral_notes].filter(Boolean).join(' - ')
                    : '-',
                savedReviewRemarks: savedReview.med_assessment_remarks || savedReview.condition_remarks || savedReview.normal_remarks || '-',
                savedReviewHeight: savedReview.height !== null && savedReview.height !== undefined && savedReview.height !== '' ? formatHeightFeet(savedReview.height) : '-',
                savedReviewWeight: savedReview.weight !== null && savedReview.weight !== undefined && savedReview.weight !== '' ? formatWeightPounds(savedReview.weight) : '-',
                savedReviewBloodPressure: savedReview.blood_pressure || '-',
                savedReviewPulseRate: savedReview.pulse_rate !== null && savedReview.pulse_rate !== undefined && savedReview.pulse_rate !== '' ? savedReview.pulse_rate + ' bpm' : '-',
                savedReviewRespiratoryRate: savedReview.respiratory_rate !== null && savedReview.respiratory_rate !== undefined && savedReview.respiratory_rate !== '' ? savedReview.respiratory_rate + ' cpm' : '-',
                savedReviewTemperature: savedReview.temperature !== null && savedReview.temperature !== undefined && savedReview.temperature !== '' ? savedReview.temperature + ' °C' : '-',
                savedReviewCovidPositive: savedReview.covid_positive || '-',
                savedReviewCovidPositiveDate: savedReview.covid_positive_date || '-',
                savedReviewReference: referenceNumber || '-'
            };

            Object.entries(values).forEach(function ([id, value]) {
                const field = document.getElementById(id);
                if (field) field.textContent = value;
            });
        }

        function enterSavedReviewEditMode() {
            const medicalConditionSection = document.querySelector('.applicant-medical-condition-section');
            if (medicalConditionSection) {
                medicalConditionSection.classList.add('show');
                medicalConditionSection.style.display = 'grid';
                medicalConditionSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            if (findBtn) {
                findBtn.removeEventListener('click', enterSavedReviewEditMode);
                findBtn.removeEventListener('click', doApprove);
                findBtn.addEventListener('click', doApprove);
            }
            syncFindingsReviewFields();
        }

        function escapeApplicantHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, function (character) {
                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                }[character];
            });
        }

        const healthInfoCourseOptions = [
            { code: 'BSBA-HRM', name: 'Bachelor of Science in Business Administration major in Human Resource Management' },
            { code: 'BSBA-MM', name: 'Bachelor of Science in Business Administration major in Marketing Management' },
            { code: 'BSECE', name: 'Bachelor of Science in Electronics Engineering' },
            { code: 'BSIT', name: 'Bachelor of Science in Information Technology' },
            { code: 'BSME', name: 'Bachelor of Science in Mechanical Engineering' },
            { code: 'BSOA', name: 'Bachelor of Science in Office Administration' },
            { code: 'BSPSY', name: 'Bachelor of Science in Psychology' },
            { code: 'BSED-ENGLISH', name: 'Bachelor of Secondary Education major in English' },
            { code: 'BSED-MATH', name: 'Bachelor of Secondary Education major in Mathematics' },
            { code: 'DIT', name: 'Diploma in Information Technology' },
            { code: 'DOMT', name: 'Diploma in Office Management Technology' },
        ];

        const healthInfoYesNoOptions = ['Yes', 'No'];
        const healthInfoIllnessOptions = [
            'Asthma',
            'Loss of Consciousness',
            'Eye Disease / Defect',
            'Accident Injuries',
            'Diabetes',
            'Heart Disease',
            'Kidney Disease',
            'Tuberculosis / Primary Complex',
            'Convulsion / Epilepsy',
            'Migraine',
            'Hyperventilation',
            'High Blood Pressure',
            'Hemophilia',
        ];
        const healthInfoVaccineDoses = [
            ['first_dose', '1st Dose'],
            ['second_dose', '2nd Dose'],
            ['booster_1', 'Booster 1'],
            ['booster_2', 'Booster 2'],
        ];

        const healthInfoSections = [
            {
                key: 'personal_information',
                title: 'Personal Information',
                icon: 'PI',
                fields: [
                    ['full_name', 'Full Name', 'readonly', 'root'],
                    ['birthday', 'Date of Birth', 'date'],
                    ['age', 'Age', 'number'],
                    ['sex', 'Gender', 'select', null, { options: ['Male', 'Female'] }],
                    ['civil_status', 'Civil Status', 'select', null, { options: ['Single', 'Married', 'Widowed', 'Separated'] }],
                    ['blood_type', 'Blood Type', 'select', null, { options: ['Unknown', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] }],
                    ['course_college', 'Course / Program', 'course'],
                    ['course_code', 'Course Code', 'readonly'],
                    ['school_year', 'School Year'],
                    ['year_level', 'Year Level', 'readonly'],
                    ['section', 'Section', 'readonly']
                ]
            },
            {
                key: 'contact_information',
                title: 'Contact Information',
                icon: 'CN',
                fields: [
                    ['contact_no', 'Contact Number'],
                    ['guardian_name', 'Emergency Contact Person'],
                    ['cellphone', 'Emergency Contact Person Number'],
                    ['landline', 'Landline']
                ]
            },
            {
                key: 'address_information',
                title: 'Address Information',
                icon: 'AD',
                fields: [
                    ['home_address', 'Home Address', 'textarea'],
                    ['zipcode', 'Zip Code']
                ]
            },
            {
                key: 'medical_history',
                title: 'Medical History',
                icon: 'MH',
                fields: [
                    ['has_illness', 'Known Medical Illness', 'select', null, { options: healthInfoYesNoOptions }],
                    ['medical_history', 'Medical History / Conditions', 'checkbox_group', null, { options: healthInfoIllnessOptions, dependsOn: ['has_illness', 'Yes'] }],
                    ['other_illness', 'Other Illness', 'textarea', null, { dependsOn: ['has_illness', 'Yes'] }],
                    ['has_disability', 'Has Disability', 'select', null, { options: healthInfoYesNoOptions }],
                    ['disability_type', 'Disability Type', null, null, { dependsOn: ['has_disability', 'Yes'] }],
                    ['no_allergies', 'No Known Allergies', 'checkbox'],
                    ['has_food_allergies', 'Has Food Allergy', 'virtual_select', null, { options: healthInfoYesNoOptions }],
                    ['food_allergies', 'Food Allergies', 'textarea', null, { dependsOn: ['has_food_allergies', 'Yes'] }],
                    ['has_medicine_allergies', 'Has Medicine Allergy', 'virtual_select', null, { options: healthInfoYesNoOptions }],
                    ['medicine_allergies', 'Medicine Allergies', 'textarea', null, { dependsOn: ['has_medicine_allergies', 'Yes'] }],
                    ['other_med_allergies', 'Other Medicine Allergies', 'textarea', null, { dependsOn: ['has_medicine_allergies', 'Yes'] }]
                ]
            },
            {
                key: 'personal_social_history',
                title: 'Personal Social History',
                icon: 'SH',
                fields: [
                    ['is_smoker', 'Cigarette Smoking', 'select', null, { options: healthInfoYesNoOptions }],
                    ['is_drinker', 'Alcohol Drinking', 'select', null, { options: healthInfoYesNoOptions }],
                    ['covid_vaccinated', 'COVID Vaccinated', 'select', null, { options: healthInfoYesNoOptions }],
                    ['vaccine_history', 'COVID Vaccination Details', 'vaccine_history', null, { dependsOn: ['covid_vaccinated', 'Yes'] }]
                ]
            },
            {
                key: 'clinic_requirements',
                title: 'Clinic Requirements',
                icon: 'CR',
                fields: [
                    ['med_cert_findings', 'Medical Certificate Result'],
                    ['med_cert_findings_details', 'Medical Certificate Findings', 'textarea'],
                    ['doctor_name', 'Doctor Name'],
                    ['med_cert_date', 'Medical Certificate Date', 'date'],
                    ['xray_findings', 'Chest X-ray Result'],
                    ['xray_findings_details', 'Chest X-ray Findings', 'textarea'],
                    ['xray_date', 'Chest X-ray Date', 'date']
                ]
            }
        ];

        const employeeHealthInfoSections = [
            {
                key: 'personal_information', title: 'Personal Information', icon: 'PI', fields: [
                    ['full_name', 'Full Name', 'readonly', 'root'],
                    ['birthday', 'Date of Birth', 'date'],
                    ['sex', 'Sex', 'select', null, { options: ['Male', 'Female'] }],
                    ['civil_status', 'Civil Status', 'select', null, { options: ['Single', 'Married', 'Widowed', 'Separated'] }],
                    ['contact_no', 'Contact Number'],
                    ['office', 'Office'],
                ]
            },
            {
                key: 'address_information', title: 'Address Information', icon: 'AD', fields: [
                    ['street', 'Street'],
                    ['province', 'Province', 'psgc_select', null, { placeholder: 'Select province' }],
                    ['municipality', 'City / Municipality', 'psgc_select', null, { placeholder: 'Select city or municipality' }],
                    ['barangay', 'Barangay', 'psgc_select', null, { placeholder: 'Select barangay' }],
                ]
            },
            {
                key: 'emergency_contact', title: 'Emergency Contact', icon: 'EC', fields: [
                    ['emergency_contact_person', 'Emergency Contact Person'],
                    ['emergency_contact_no', 'Emergency Contact Number'],
                ]
            },
            {
                key: 'medical_history', title: 'Medical & Family History', icon: 'MH', fields: [
                    ['past_medical_history', 'Past Medical History', 'multi_select', null, { options: ['Asthma', 'Heart Disease', 'Seizure Disorder', 'Others', 'Chicken Pox', 'Measles', 'Hypertension'], placeholder: 'Select applicable conditions' }],
                    ['past_medical_history_others', 'Other Medical History', 'textarea', null, { dependsOnMultiSelect: ['past_medical_history', 'Others'] }],
                    ['family_history', 'Family History', 'multi_select', null, { options: ['Diabetes', 'PTB', 'Hypertension', 'Cancer'], placeholder: 'Select family history' }],
                    ['family_history_others', 'Other Family History', 'textarea'],
                    ['has_disability', 'Has Disability', 'select', null, { options: healthInfoYesNoOptions }],
                    ['disability_type', 'Disability Type', 'textarea', null, { dependsOn: ['has_disability', 'Yes'] }],
                ]
            },
            {
                key: 'hospitalization_surgery', title: 'Hospitalization & Surgery', icon: 'HS', fields: [
                    ['previous_hospitalization', 'Previous Hospitalization', 'select', null, { options: healthInfoYesNoOptions }],
                    ['previous_hospitalization_details', 'Hospitalization Details', 'textarea', null, { dependsOn: ['previous_hospitalization', 'Yes'] }],
                    ['operation_surgery', 'Previous Operation / Surgery', 'select', null, { options: healthInfoYesNoOptions }],
                    ['operation_surgery_details', 'Operation / Surgery Details', 'textarea', null, { dependsOn: ['operation_surgery', 'Yes'] }],
                ]
            },
            {
                key: 'medications_lifestyle', title: 'Medications, Allergies & Lifestyle', icon: 'ML', fields: [
                    ['current_medications', 'Current Medications', 'textarea'],
                    ['allergies', 'Allergies', 'textarea'],
                    ['cigarette_smoking', 'Cigarette Smoking', 'select', null, { options: healthInfoYesNoOptions }],
                    ['alcohol_drinking', 'Alcohol Drinking', 'select', null, { options: healthInfoYesNoOptions }],
                    ['traveled_abroad', 'Traveled Abroad', 'select', null, { options: healthInfoYesNoOptions }],
                ]
            },
        ];

        function activeHealthInfoSections() {
            return currentRecordType === 'employee' ? employeeHealthInfoSections : healthInfoSections;
        }

        function getHealthInfoFieldValue(sectionKey, fieldKey, sourceType) {
            if (sourceType === 'root') {
                return currentHealthInfoData?.[fieldKey] ?? '';
            }

            if (sectionKey === 'medical_history' && fieldKey === 'has_food_allergies') {
                return normalizeHealthInfoValue(currentHealthInfoData?.medical_history?.no_allergies) === 'Yes'
                    ? 'No'
                    : (normalizeHealthInfoValue(currentHealthInfoData?.medical_history?.food_allergies) !== '' ? 'Yes' : 'No');
            }

            if (sectionKey === 'medical_history' && fieldKey === 'has_medicine_allergies') {
                return normalizeHealthInfoValue(currentHealthInfoData?.medical_history?.no_allergies) === 'Yes'
                    ? 'No'
                    : (
                        normalizeHealthInfoValue(currentHealthInfoData?.medical_history?.medicine_allergies) !== '' ||
                        normalizeHealthInfoValue(currentHealthInfoData?.medical_history?.other_med_allergies) !== ''
                            ? 'Yes'
                            : 'No'
                    );
            }

            const value = currentHealthInfoData?.[sectionKey]?.[fieldKey] ?? '';
            if (Array.isArray(value)) return value.join(', ');
            return value;
        }

        function normalizeHealthInfoValue(value) {
            if (value === true) return 'Yes';
            if (value === false) return 'No';
            return String(value ?? '').trim();
        }

        function healthInfoFieldId(fieldKey) {
            return 'healthInfo_' + String(fieldKey).replace(/[^A-Za-z0-9_-]/g, '_');
        }

        function getHealthInfoCurrentValue(sectionKey, fieldKey, sourceType) {
            const field = healthInfoFields?.querySelector(`[data-health-field="${fieldKey}"]`);
            if (field) {
                if (field.type === 'checkbox') {
                    return field.checked ? 'Yes' : 'No';
                }
                return field.value;
            }

            if (fieldKey === 'medical_history') {
                const checkedValues = Array.from(healthInfoFields?.querySelectorAll('[data-health-checkbox-group="medical_history"]:checked') || [])
                    .map(item => item.value);
                if (checkedValues.length) return checkedValues.join(', ');
            }

            return getHealthInfoFieldValue(sectionKey, fieldKey, sourceType);
        }

        function isHealthInfoFieldVisible(section, fieldConfig) {
            const [fieldKey, , , sourceType, config = {}] = fieldConfig;

            if (config.dependsOn) {
                const [dependencyKey, expectedValue] = config.dependsOn;
                const actual = normalizeHealthInfoValue(getHealthInfoCurrentValue(section.key, dependencyKey, sourceType));
                if (actual !== expectedValue) return false;
            }

            if (config.dependsOnAnyChecked) {
                const [groupKey] = config.dependsOnAnyChecked;
                const checkedValues = Array.from(healthInfoFields?.querySelectorAll(`[data-health-checkbox-group="${groupKey}"]:checked`) || []);
                if (!checkedValues.length) return false;
            }

            if (config.dependsOnCheckedValue) {
                const [groupKey, expectedValue] = config.dependsOnCheckedValue;
                const checkedValues = Array.from(healthInfoFields?.querySelectorAll(`[data-health-checkbox-group="${groupKey}"]:checked`) || [])
                    .map(item => item.value);
                if (!checkedValues.includes(expectedValue)) return false;
            }

            if (config.dependsOnMultiSelect) {
                const [multiSelectKey, expectedValue] = config.dependsOnMultiSelect;
                const selectedValues = Array.from(healthInfoFields?.querySelector(`[data-health-field="${multiSelectKey}"]`)?.selectedOptions || [])
                    .map(option => option.value);
                if (!selectedValues.includes(expectedValue)) return false;
            }

            if (['has_food_allergies', 'food_allergies', 'has_medicine_allergies', 'medicine_allergies', 'other_med_allergies'].includes(fieldKey)) {
                const noAllergies = healthInfoFields?.querySelector('[data-health-field="no_allergies"]');
                if (noAllergies?.checked) return false;
            }

            return true;
        }

        function healthInfoOptionsMarkup(options, selectedValue, placeholder) {
            const normalizedSelected = normalizeHealthInfoValue(selectedValue);
            return [
                `<option value="">${escapeApplicantHtml(placeholder || 'Select')}</option>`,
                ...options.map(function (option) {
                    const value = typeof option === 'string' ? option : option.value;
                    const label = typeof option === 'string' ? option : option.label;
                    return `<option value="${escapeApplicantHtml(value)}" ${normalizeHealthInfoValue(value) === normalizedSelected ? 'selected' : ''}>${escapeApplicantHtml(label)}</option>`;
                })
            ].join('');
        }

        function renderHealthInfoDropdown(fieldKey, label, options, selectedValue, placeholder, isPsgc = false) {
            let optionMarkup = options.map(function (option) {
                const value = typeof option === 'string' ? option : option.value;
                const text = typeof option === 'string' ? option : option.label;
                return `<option value="${escapeApplicantHtml(value)}" ${normalizeHealthInfoValue(value) === normalizeHealthInfoValue(selectedValue) ? 'selected' : ''}>${escapeApplicantHtml(text)}</option>`;
            }).join('');
            if (isPsgc && selectedValue && !options.some(option => normalizeHealthInfoValue(typeof option === 'string' ? option : option.value) === normalizeHealthInfoValue(selectedValue))) {
                optionMarkup += `<option value="${escapeApplicantHtml(selectedValue)}" selected>${escapeApplicantHtml(selectedValue)} (existing value)</option>`;
            }
            const selectedLabel = options.map(option => typeof option === 'string' ? option : option.label)
                .find((text, index) => normalizeHealthInfoValue(typeof options[index] === 'string' ? options[index] : options[index].value) === normalizeHealthInfoValue(selectedValue))
                || selectedValue
                || placeholder;
            const psgcAttr = isPsgc ? ` data-health-address-level="${escapeApplicantHtml(fieldKey)}"` : '';

            return `
                <div class="health-info-select-wrap" data-health-select-wrap="${escapeApplicantHtml(fieldKey)}">
                    <select class="health-info-native-select" data-health-field="${escapeApplicantHtml(fieldKey)}" data-health-select-placeholder="${escapeApplicantHtml(placeholder)}"${psgcAttr} aria-hidden="true" tabindex="-1">
                        <option value="">${escapeApplicantHtml(placeholder)}</option>${optionMarkup}
                    </select>
                    <button type="button" class="health-info-select-trigger" data-health-select-trigger aria-haspopup="listbox" aria-expanded="false">
                        <span data-health-select-label>${escapeApplicantHtml(selectedLabel)}</span><span class="health-info-select-chevron" aria-hidden="true"></span>
                    </button>
                    <div class="health-info-select-menu" role="listbox" aria-label="${escapeApplicantHtml(label)} options"></div>
                </div>
            `;
        }

        function renderHealthInfoMultiDropdown(fieldKey, label, options, selectedValues, placeholder) {
            const selected = new Set((selectedValues || []).map(String));
            const optionMarkup = options.map(option => {
                const value = typeof option === 'string' ? option : option.value;
                const text = typeof option === 'string' ? option : option.label;
                return `<option value="${escapeApplicantHtml(value)}" ${selected.has(String(value)) ? 'selected' : ''}>${escapeApplicantHtml(text)}</option>`;
            }).join('');
            return `
                <div class="health-info-select-wrap is-multiple" data-health-select-wrap="${escapeApplicantHtml(fieldKey)}">
                    <select class="health-info-native-select" data-health-field="${escapeApplicantHtml(fieldKey)}" data-health-select-placeholder="${escapeApplicantHtml(placeholder)}" multiple aria-hidden="true" tabindex="-1">
                        ${optionMarkup}
                    </select>
                    <button type="button" class="health-info-select-trigger" data-health-select-trigger aria-haspopup="listbox" aria-expanded="false">
                        <span data-health-select-label>${selected.size ? `${selected.size} selected` : escapeApplicantHtml(placeholder)}</span><span class="health-info-select-chevron" aria-hidden="true"></span>
                    </button>
                    <div class="health-info-select-menu" role="listbox" aria-label="${escapeApplicantHtml(label)} options" aria-multiselectable="true"></div>
                </div>
            `;
        }

        function syncHealthInfoDropdown(select) {
            const wrap = select?.closest('.health-info-select-wrap');
            if (!wrap) return;
            const label = wrap.querySelector('[data-health-select-label]');
            const menu = wrap.querySelector('.health-info-select-menu');
            const trigger = wrap.querySelector('[data-health-select-trigger]');
            const isMultiple = select.multiple;
            const selectedOptions = Array.from(select.selectedOptions || []).filter(option => option.value !== '');
            if (label) {
                label.textContent = isMultiple
                    ? (selectedOptions.length ? `${selectedOptions.length} selected` : (select.dataset.placeholder || 'Select options'))
                    : (select.selectedOptions[0]?.textContent || select.options[0]?.textContent || 'Select');
            }
            if (trigger) trigger.disabled = Boolean(select.disabled);
            if (!menu) return;
            menu.innerHTML = Array.from(select.options)
                .filter(option => option.value !== '')
                .map(option => {
                    const selected = option.selected;
                    const checkbox = isMultiple
                        ? `<span class="health-info-option-checkbox" aria-hidden="true">${selected ? '&#10003;' : ''}</span>`
                        : '';
                    const selectedMark = !isMultiple && selected
                        ? '<span class="health-info-select-check" aria-hidden="true">&#10003;</span>'
                        : '';
                    return `<button type="button" class="health-info-select-option${isMultiple ? ' is-multiple-option' : ''}${selected ? ' is-selected' : ''}" role="option" aria-selected="${selected ? 'true' : 'false'}" data-health-option-value="${escapeApplicantHtml(option.value)}">${checkbox}<span class="health-info-select-option-label">${escapeApplicantHtml(option.textContent)}</span>${selectedMark}</button>`;
                }).join('') || `<div class="health-info-select-empty">No options available.</div>`;
            if (select.hasAttribute('data-health-address-level')) {
                const search = document.createElement('input');
                search.type = 'search';
                search.className = 'health-info-select-search';
                search.placeholder = `Search ${select.dataset.healthAddressLevel}...`;
                search.setAttribute('aria-label', `Search ${select.dataset.healthAddressLevel} options`);
                search.addEventListener('input', function () {
                    const query = search.value.trim().toLocaleLowerCase();
                    menu.querySelectorAll('[data-health-option-value]').forEach(option => {
                        option.hidden = !option.textContent.trim().toLocaleLowerCase().includes(query);
                    });
                });
                menu.prepend(search);
            }
        }

        function initializeHealthInfoDropdowns() {
            if (!healthInfoFields) return;
            healthInfoFields.querySelectorAll('.health-info-select-wrap').forEach(function (wrap) {
                const select = wrap.querySelector('.health-info-native-select');
                const trigger = wrap.querySelector('[data-health-select-trigger]');
                const menu = wrap.querySelector('.health-info-select-menu');
                if (!select || !trigger || !menu) return;
                select.dataset.placeholder = select.dataset.healthSelectPlaceholder || trigger.querySelector('[data-health-select-label]')?.textContent || 'Select';
                syncHealthInfoDropdown(select);
                trigger.addEventListener('click', function () {
                    const opening = !wrap.classList.contains('is-open');
                    healthInfoFields.querySelectorAll('.health-info-select-wrap.is-open').forEach(item => {
                        item.classList.remove('is-open');
                        item.querySelector('[data-health-select-trigger]')?.setAttribute('aria-expanded', 'false');
                    });
                    wrap.classList.toggle('is-open', opening);
                    trigger.setAttribute('aria-expanded', opening ? 'true' : 'false');
                });
                menu.addEventListener('click', function (event) {
                    const optionButton = event.target.closest('[data-health-option-value]');
                    if (!optionButton) return;
                    const option = Array.from(select.options).find(item => item.value === optionButton.dataset.healthOptionValue);
                    if (!option || select.disabled) return;
                    if (select.multiple) {
                        option.selected = !option.selected;
                    } else {
                        select.value = option.value;
                        wrap.classList.remove('is-open');
                        trigger.setAttribute('aria-expanded', 'false');
                    }
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    syncHealthInfoDropdown(select);
                });
            });

            if (!window.__walkinHealthInfoDropdownOutsideClick) {
                window.__walkinHealthInfoDropdownOutsideClick = true;
                document.addEventListener('click', function (event) {
                    if (event.target.closest('.health-info-select-wrap')) return;
                    healthInfoFields?.querySelectorAll('.health-info-select-wrap.is-open').forEach(item => {
                        item.classList.remove('is-open');
                        item.querySelector('[data-health-select-trigger]')?.setAttribute('aria-expanded', 'false');
                    });
                });
            }
        }

        const healthInfoPsgcApiBase = 'https://psgc.gitlab.io/api';
        const healthInfoAddressPlaceholder = {
            province: 'Select province',
            municipality: 'Select city or municipality',
            barangay: 'Select barangay',
        };

        function normalizeHealthInfoAddressName(value) {
            return String(value || '').trim().toLowerCase()
                .replace(/^(city|municipality)\s+of\s+/, '')
                .replace(/^(city|municipality)\s+/, '')
                .replace(/\s+(city|municipality)$/, '')
                .replace(/^(brgy\.?|barangay)\s+/, '')
                .replace(/[^a-z0-9]+/g, ' ').trim();
        }

        function formatHealthInfoAddressName(value, level) {
            const label = String(value || '').trim();
            if (level !== 'municipality') return label;
            const city = label.match(/^City of\s+(.+)$/i);
            if (city) return `${city[1].trim()} City`;
            const municipality = label.match(/^Municipality of\s+(.+)$/i);
            return municipality ? `${municipality[1].trim()} Municipality` : label;
        }

        async function fetchHealthInfoPsgcCollection(path) {
            const controller = new AbortController();
            const timeout = window.setTimeout(() => controller.abort(), 10000);
            try {
                const response = await fetch(`${healthInfoPsgcApiBase}${path}`, {
                    headers: { Accept: 'application/json' },
                    credentials: 'omit',
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error(`Location lookup failed (${response.status}).`);
                const payload = await response.json();
                return Array.isArray(payload) ? payload : (Array.isArray(payload.value) ? payload.value : []);
            } finally {
                window.clearTimeout(timeout);
            }
        }

        function setHealthInfoPsgcOptions(level, items, selectedValue = '') {
            const select = healthInfoFields?.querySelector(`[data-health-address-level="${level}"]`);
            if (!select) return null;
            const selected = String(selectedValue || '').trim();
            const formatLevel = level === 'municipality' ? 'municipality' : level;
            const sorted = [...items].sort((left, right) => formatHealthInfoAddressName(left.name, formatLevel).localeCompare(
                formatHealthInfoAddressName(right.name, formatLevel), undefined, { sensitivity: 'base' }
            ));
            const match = sorted.find(item => normalizeHealthInfoAddressName(item.name) === normalizeHealthInfoAddressName(selected));
            select.replaceChildren(new Option(healthInfoAddressPlaceholder[level], ''));
            sorted.forEach(item => {
                const name = formatHealthInfoAddressName(item.name, formatLevel);
                if (!name) return;
                const option = new Option(name, name);
                if (item.code) option.dataset.locationCode = item.code;
                select.add(option);
            });
            const resolved = match ? formatHealthInfoAddressName(match.name, formatLevel) : selected;
            if (resolved && !Array.from(select.options).some(option => option.value === resolved)) {
                select.add(new Option(`${resolved} (existing value)`, resolved));
            }
            select.value = resolved;
            syncHealthInfoDropdown(select);
            return match;
        }

        function setHealthInfoAddressBusy(level, busy) {
            const select = healthInfoFields?.querySelector(`[data-health-address-level="${level}"]`);
            if (!select) return;
            select.disabled = busy;
            const trigger = select.closest('.health-info-select-wrap')?.querySelector('[data-health-select-trigger]');
            if (trigger) trigger.disabled = busy;
            syncHealthInfoDropdown(select);
        }

        async function loadHealthInfoAddressBarangays(cityCode, selectedBarangay = '') {
            setHealthInfoAddressBusy('barangay', true);
            setHealthInfoPsgcOptions('barangay', [], selectedBarangay);
            if (!cityCode) {
                setHealthInfoAddressBusy('barangay', false);
                return;
            }
            const barangays = await fetchHealthInfoPsgcCollection(`/cities-municipalities/${encodeURIComponent(cityCode)}/barangays/`);
            setHealthInfoPsgcOptions('barangay', barangays, selectedBarangay);
            setHealthInfoAddressBusy('barangay', false);
        }

        async function loadHealthInfoAddressCities(provinceCode, selectedMunicipality = '', selectedBarangay = '') {
            setHealthInfoAddressBusy('municipality', true);
            setHealthInfoAddressBusy('barangay', true);
            setHealthInfoPsgcOptions('municipality', [], selectedMunicipality);
            setHealthInfoPsgcOptions('barangay', [], selectedBarangay);
            if (!provinceCode) {
                setHealthInfoAddressBusy('municipality', false);
                setHealthInfoAddressBusy('barangay', false);
                return;
            }
            const endpoint = provinceCode === '130000000'
                ? '/regions/130000000/cities-municipalities/'
                : `/provinces/${encodeURIComponent(provinceCode)}/cities-municipalities/`;
            const cities = await fetchHealthInfoPsgcCollection(endpoint);
            const selectedMatch = setHealthInfoPsgcOptions('municipality', cities, selectedMunicipality);
            setHealthInfoAddressBusy('municipality', false);
            await loadHealthInfoAddressBarangays(selectedMatch?.code || healthInfoFields?.querySelector('[data-health-address-level="municipality"]')?.selectedOptions[0]?.dataset.locationCode || '', selectedBarangay);
        }

        async function initializeEmployeeAddressDropdowns() {
            const addressData = currentHealthInfoData?.address_information || {};
            const provinceSelect = healthInfoFields?.querySelector('[data-health-address-level="province"]');
            const municipalitySelect = healthInfoFields?.querySelector('[data-health-address-level="municipality"]');
            const barangaySelect = healthInfoFields?.querySelector('[data-health-address-level="barangay"]');
            if (!provinceSelect || !municipalitySelect || !barangaySelect || provinceSelect.dataset.psgcReady === 'true') return;
            provinceSelect.dataset.psgcReady = 'true';

            provinceSelect.addEventListener('change', async function () {
                municipalitySelect.value = '';
                barangaySelect.value = '';
                setHealthInfoAddressBusy('municipality', true);
                setHealthInfoAddressBusy('barangay', true);
                try {
                    await loadHealthInfoAddressCities(provinceSelect.selectedOptions[0]?.dataset.locationCode || '');
                } catch (error) {
                    setHealthInfoAddressBusy('municipality', false);
                    setHealthInfoAddressBusy('barangay', false);
                    setStatus('error', 'City and barangay options could not be loaded. Please try again.');
                }
            });
            municipalitySelect.addEventListener('change', async function () {
                try {
                    await loadHealthInfoAddressBarangays(municipalitySelect.selectedOptions[0]?.dataset.locationCode || '');
                } catch (error) {
                    setHealthInfoAddressBusy('barangay', false);
                    setStatus('error', 'Barangay options could not be loaded. Please try again.');
                }
            });

            try {
                setHealthInfoAddressBusy('province', true);
                const provinces = [{ code: '130000000', name: 'Metro Manila' }, ...(await fetchHealthInfoPsgcCollection('/provinces/'))];
                const provinceMatch = setHealthInfoPsgcOptions('province', provinces, addressData.province || '');
                setHealthInfoAddressBusy('province', false);
                await loadHealthInfoAddressCities(
                    provinceMatch?.code || provinceSelect.selectedOptions[0]?.dataset.locationCode || '',
                    addressData.municipality || '',
                    addressData.barangay || ''
                );
            } catch (error) {
                ['province', 'municipality', 'barangay'].forEach(level => setHealthInfoAddressBusy(level, false));
                setStatus('error', 'Address options are unavailable. Existing saved values are preserved.');
            }
        }

        function renderHealthInfoInput(section, fieldKey, label, type, sourceType, config = {}) {
            const rawValue = getHealthInfoFieldValue(section.key, fieldKey, sourceType);
            const value = rawValue === true ? 'Yes' : (rawValue === false ? 'No' : String(rawValue ?? ''));
            const escapedValue = escapeApplicantHtml(value);
            const fieldId = healthInfoFieldId(fieldKey);
            const hiddenClass = isHealthInfoFieldVisible(section, [fieldKey, label, type, sourceType, config]) ? '' : ' is-hidden';
            const wrapperStart = `<div class="health-info-field${hiddenClass}" data-health-field-wrap="${escapeApplicantHtml(fieldKey)}">`;

            if (type === 'textarea' || type === 'json_list_textarea') {
                return `
                    ${wrapperStart}
                        <label for="${fieldId}">${escapeApplicantHtml(label)}</label>
                        <textarea class="health-info-input" id="${fieldId}" data-health-field="${escapeApplicantHtml(fieldKey)}">${escapedValue}</textarea>
                    </div>
                `;
            }

            if (type === 'checkbox') {
                return `
                    ${wrapperStart}
                        <label>${escapeApplicantHtml(label)}</label>
                        <label class="health-info-check-option">
                            <input class="health-info-input" type="checkbox" data-health-field="${escapeApplicantHtml(fieldKey)}" ${rawValue ? 'checked' : ''}>
                            <span>${escapeApplicantHtml(label)}</span>
                        </label>
                    </div>
                `;
            }

            if (type === 'select' || type === 'virtual_select') {
                if (currentRecordType === 'employee') {
                    return `
                        ${wrapperStart}
                            <label>${escapeApplicantHtml(label)}</label>
                            ${renderHealthInfoDropdown(fieldKey, label, config.options || [], value, config.placeholder || ('Select ' + label.toLowerCase()))}
                        </div>
                    `;
                }
                return `
                    ${wrapperStart}
                        <label for="${fieldId}">${escapeApplicantHtml(label)}</label>
                        <select class="health-info-input" id="${fieldId}" data-health-field="${escapeApplicantHtml(fieldKey)}">
                            ${healthInfoOptionsMarkup(config.options || [], value, 'Select ' + label.toLowerCase())}
                        </select>
                    </div>
                `;
            }

            if (type === 'multi_select') {
                const selectedItems = Array.isArray(currentHealthInfoData?.[section.key]?.[fieldKey])
                    ? currentHealthInfoData[section.key][fieldKey].map(String)
                    : String(rawValue || '').split(',').map(item => item.trim()).filter(Boolean);
                return `
                    ${wrapperStart}
                        <label>${escapeApplicantHtml(label)}</label>
                        ${renderHealthInfoMultiDropdown(fieldKey, label, config.options || [], selectedItems, config.placeholder || ('Select ' + label.toLowerCase()))}
                    </div>
                `;
            }

            if (type === 'psgc_select') {
                const placeholder = config.placeholder || ('Select ' + label.toLowerCase());
                return `
                    ${wrapperStart}
                        <label>${escapeApplicantHtml(label)}</label>
                        ${renderHealthInfoDropdown(fieldKey, label, [], value, placeholder, true)}
                    </div>
                `;
            }

            if (type === 'course') {
                const selectedCode = normalizeHealthInfoValue(getHealthInfoFieldValue(section.key, 'course_code'));
                const selectedCourse = healthInfoCourseOptions.find(course => course.code === selectedCode)
                    || healthInfoCourseOptions.find(course => course.name === value);
                return `
                    ${wrapperStart}
                        <label for="${fieldId}">${escapeApplicantHtml(label)}</label>
                        <select class="health-info-input" id="${fieldId}" data-health-field="course_code" data-health-course-select>
                            ${healthInfoOptionsMarkup(healthInfoCourseOptions.map(course => ({
                                value: course.code,
                                label: course.code + ' - ' + course.name
                            })), selectedCourse?.code || selectedCode, 'Select course')}
                        </select>
                    </div>
                `;
            }

            if (type === 'checkbox_group') {
                const selectedItems = Array.isArray(rawValue)
                    ? rawValue.map(item => String(item))
                    : String(rawValue || '').split(',').map(item => item.trim()).filter(Boolean);
                return `
                    ${wrapperStart}
                        <label>${escapeApplicantHtml(label)}</label>
                        <div class="health-info-checkbox-grid">
                            ${(config.options || []).map(function (option) {
                                const checked = selectedItems.includes(option);
                                return `
                                    <label class="health-info-check-option">
                                        <input type="checkbox" data-health-checkbox-group="${escapeApplicantHtml(fieldKey)}" value="${escapeApplicantHtml(option)}" ${checked ? 'checked' : ''}>
                                        <span>${escapeApplicantHtml(option)}</span>
                                    </label>
                                `;
                            }).join('')}
                        </div>
                    </div>
                `;
            }

            if (type === 'vaccine_history') {
                const history = rawValue && typeof rawValue === 'object' ? rawValue : {};
                return `
                    ${wrapperStart}
                        <label>${escapeApplicantHtml(label)}</label>
                        <div class="health-info-vaccine-grid">
                            ${healthInfoVaccineDoses.map(function ([doseKey, doseLabel]) {
                                const dose = history[doseKey] || {};
                                return `
                                    <div class="health-info-vaccine-dose">
                                        <strong>${escapeApplicantHtml(doseLabel)}</strong>
                                        <span class="health-info-vaccine-label">Date</span>
                                        <input class="health-info-input" type="date" data-health-vaccine-dose="${escapeApplicantHtml(doseKey)}" data-health-vaccine-field="date" value="${escapeApplicantHtml(dose.date || '')}">
                                        <span class="health-info-vaccine-label">Vaccine Brand</span>
                                        <input class="health-info-input" type="text" data-health-vaccine-dose="${escapeApplicantHtml(doseKey)}" data-health-vaccine-field="brand" value="${escapeApplicantHtml(dose.brand || '')}" maxlength="100" placeholder="Enter vaccine brand" aria-label="${escapeApplicantHtml(doseLabel)} vaccine brand">
                                    </div>
                                `;
                            }).join('')}
                        </div>
                    </div>
                `;
            }

            return `
                ${wrapperStart}
                    <label for="${fieldId}">${escapeApplicantHtml(label)}</label>
                    <input class="health-info-input" id="${fieldId}" type="${type === 'date' ? 'date' : (type === 'number' ? 'number' : 'text')}" data-health-field="${escapeApplicantHtml(fieldKey)}" value="${escapedValue}">
                </div>
            `;
        }

        function refreshHealthInfoConditionalVisibility() {
            if (!healthInfoFields) return;
            const sections = activeHealthInfoSections();
            const section = sections.find(item => item.key === currentHealthInfoSection) || sections[0];
            section.fields.forEach(function (fieldConfig) {
                const [fieldKey] = fieldConfig;
                const wrapper = healthInfoFields.querySelector(`[data-health-field-wrap="${fieldKey}"]`);
                if (!wrapper) return;
                wrapper.classList.toggle('is-hidden', !isHealthInfoFieldVisible(section, fieldConfig));
            });
        }

        function renderHealthInfoTabs() {
            if (!healthInfoTabs) return;
            const sections = activeHealthInfoSections();

            healthInfoTabs.style.display = '';

            healthInfoTabs.innerHTML = sections.map(function (section) {
                const activeClass = section.key === currentHealthInfoSection ? ' is-active' : '';
                return `
                    <button type="button" class="health-info-tab${activeClass}" data-health-info-section="${escapeApplicantHtml(section.key)}">
                        <span>${escapeApplicantHtml(section.icon)}</span>
                        <strong>${escapeApplicantHtml(section.title)}</strong>
                    </button>
                `;
            }).join('');
        }

        function renderHealthInfoFields() {
            if (!healthInfoFields) return;

            const sections = activeHealthInfoSections();
            const section = sections.find(item => item.key === currentHealthInfoSection) || sections[0];
            if (healthInfoSectionTitle) healthInfoSectionTitle.textContent = section.title;

            healthInfoFields.innerHTML = section.fields.map(function ([fieldKey, label, type, sourceType, config]) {
                const rawValue = getHealthInfoFieldValue(section.key, fieldKey, sourceType);
                let value = rawValue === true ? 'Yes' : (rawValue === false ? 'No' : String(rawValue ?? ''));
                if (type === 'vaccine_history' && rawValue && typeof rawValue === 'object') {
                    value = healthInfoVaccineDoses
                        .map(function ([doseKey, doseLabel]) {
                            const dose = rawValue[doseKey] || {};
                            const parts = [dose.date || '', dose.brand || ''].filter(Boolean);
                            return parts.length ? `${doseLabel}: ${parts.join(' - ')}` : '';
                        })
                        .filter(Boolean)
                        .join('\n');
                }
                const escapedValue = escapeApplicantHtml(value);
                const isReadonly = type === 'readonly';

                if (isHealthInfoEditing && !isReadonly) {
                    return renderHealthInfoInput(section, fieldKey, label, type, sourceType, config || {});
                }

                return `
                    <div class="health-info-field">
                        <label>${escapeApplicantHtml(label)}</label>
                        <div class="health-info-value">${escapedValue || 'N/A'}</div>
                    </div>
                `;
            }).join('');

            initializeHealthInfoDropdowns();
            if (isHealthInfoEditing && currentRecordType === 'employee' && section.key === 'address_information') {
                initializeEmployeeAddressDropdowns();
            }

            refreshHealthInfoConditionalVisibility();
            syncHealthInfoCourseFields();
        }

        function syncHealthInfoCourseFields() {
            if (!healthInfoFields) return;

            const courseSelect = healthInfoFields.querySelector('[data-health-course-select]');
            if (!courseSelect) return;

            const selectedCourse = healthInfoCourseOptions.find(course => course.code === courseSelect.value);
            const courseCodeValue = healthInfoFields.querySelector('[data-health-field-wrap="course_code"] .health-info-value');

            if (courseCodeValue) {
                courseCodeValue.textContent = selectedCourse?.code || 'N/A';
            }
        }

        function renderHealthInfoEditor(data) {
            currentHealthInfoData = data && typeof data === 'object' ? data : {};
            const sections = activeHealthInfoSections();
            if (!sections.some(section => section.key === currentHealthInfoSection)) {
                currentHealthInfoSection = 'personal_information';
            }
            renderHealthInfoTabs();
            renderHealthInfoFields();
            syncHealthInfoActions();
        }

        function syncHealthInfoActions() {
            const hideActions = false;
            if (healthInfoEditBtn) healthInfoEditBtn.style.display = hideActions || isHealthInfoEditing ? 'none' : 'inline-flex';
            if (healthInfoCancelBtn) healthInfoCancelBtn.style.display = !hideActions && isHealthInfoEditing ? 'inline-flex' : 'none';
            if (healthInfoSaveBtn) healthInfoSaveBtn.style.display = !hideActions && isHealthInfoEditing ? 'inline-flex' : 'none';
        }

        function setHealthInfoEditing(editing) {
            isHealthInfoEditing = Boolean(editing);
            syncHealthInfoActions();
            renderHealthInfoFields();
        }

        function collectHealthInfoFields() {
            const payload = {};

            activeHealthInfoSections().forEach(function (section) {
                section.fields.forEach(function ([fieldKey, , type, sourceType]) {
                    if (type === 'readonly' || sourceType === 'root') return;

                    if (type === 'virtual_select') {
                        return;
                    }

                    if (type === 'course') {
                        const field = healthInfoFields?.querySelector('[data-health-course-select]');
                        if (!field) {
                            payload.course_code = currentHealthInfoData?.personal_information?.course_code || '';
                            payload.course_college = currentHealthInfoData?.personal_information?.course_college || '';
                            return;
                        }
                        const selectedCode = field ? field.value : '';
                        const selectedCourse = healthInfoCourseOptions.find(course => course.code === selectedCode);
                        payload.course_code = selectedCode;
                        payload.course_college = selectedCourse?.name || '';
                        return;
                    }

                    if (type === 'checkbox_group') {
                        const groupInputs = Array.from(healthInfoFields?.querySelectorAll(`[data-health-checkbox-group="${fieldKey}"]`) || []);
                        if (!groupInputs.length) {
                            payload[fieldKey] = currentHealthInfoData?.[section.key]?.[fieldKey] || '';
                            return;
                        }
                        const checkedValues = Array.from(healthInfoFields?.querySelectorAll(`[data-health-checkbox-group="${fieldKey}"]:checked`) || [])
                            .map(item => item.value);
                        payload[fieldKey] = checkedValues.join(', ');
                        return;
                    }

                    if (type === 'multi_select') {
                        const field = healthInfoFields?.querySelector(`[data-health-field="${fieldKey}"]`);
                        const values = field
                            ? Array.from(field.selectedOptions).map(option => option.value)
                            : (currentHealthInfoData?.[section.key]?.[fieldKey] || []);
                        payload[fieldKey] = JSON.stringify(Array.isArray(values) ? values : []);
                        return;
                    }

                    if (type === 'vaccine_history') {
                        const doseInputs = Array.from(healthInfoFields?.querySelectorAll('[data-health-vaccine-dose]') || []);
                        if (!doseInputs.length) {
                            payload.vaccine_history = currentHealthInfoData?.personal_social_history?.vaccine_history || {};
                            return;
                        }
                        const vaccineHistory = {};
                        healthInfoVaccineDoses.forEach(function ([doseKey]) {
                            const date = healthInfoFields?.querySelector(`[data-health-vaccine-dose="${doseKey}"][data-health-vaccine-field="date"]`)?.value || '';
                            const brand = healthInfoFields?.querySelector(`[data-health-vaccine-dose="${doseKey}"][data-health-vaccine-field="brand"]`)?.value || '';
                            if (date || brand) {
                                vaccineHistory[doseKey] = { date, brand };
                            }
                        });
                        payload.vaccine_history = vaccineHistory;
                        return;
                    }

                    if (type === 'json_list_textarea') {
                        const field = healthInfoFields?.querySelector(`[data-health-field="${fieldKey}"]`);
                        const value = field ? field.value : currentHealthInfoData?.[section.key]?.[fieldKey];
                        const values = Array.isArray(value)
                            ? value
                            : String(value || '').split(/[\n,]+/).map(item => item.trim()).filter(Boolean);
                        payload[fieldKey] = JSON.stringify(values);
                        return;
                    }

                    const field = healthInfoFields?.querySelector(`[data-health-field="${fieldKey}"]`);
                    if (!field) {
                        const existing = currentHealthInfoData?.[section.key]?.[fieldKey];
                        payload[fieldKey] = existing === undefined ? '' : existing;
                        return;
                    }
                    payload[fieldKey] = field.type === 'checkbox' ? field.checked : field.value;
                });
            });

            if (payload.has_illness !== 'Yes') {
                payload.medical_history = '';
                payload.other_illness = '';
            }
            if (payload.has_disability !== 'Yes') {
                payload.disability_type = '';
            }
            if (payload.no_allergies) {
                payload.food_allergies = '';
                payload.medicine_allergies = '';
                payload.other_med_allergies = '';
            } else {
                const hasFoodAllergies = healthInfoFields?.querySelector('[data-health-field="has_food_allergies"]')?.value;
                const hasMedicineAllergies = healthInfoFields?.querySelector('[data-health-field="has_medicine_allergies"]')?.value;

                if (hasFoodAllergies === 'No') {
                    payload.food_allergies = '';
                }
                if (hasMedicineAllergies === 'No') {
                    payload.medicine_allergies = '';
                    payload.other_med_allergies = '';
                }
            }
            if (payload.covid_vaccinated !== 'Yes') {
                payload.vaccine_history = {};
            }

            return payload;
        }

        function saveHealthInfoEditor() {
            const profileId = currentHealthInfoData?.profile_id;
            if (!profileId) {
                setStatus('error', 'No health profile is loaded for editing.');
                return;
            }

            if (healthInfoSaveBtn) healthInfoSaveBtn.disabled = true;
            setStatus('info', 'Saving health form information...');

            const isEmployeeRecord = currentRecordType === 'employee';
            const updates = collectHealthInfoFields();

            fetch(`${isEmployeeRecord ? employeeHealthInfoUpdateBaseUrl : healthInfoUpdateBaseUrl}/${profileId}`, {
                method: isEmployeeRecord ? 'PUT' : 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify(isEmployeeRecord ? { medical_information: updates } : updates)
            })
            .then(response => response.json())
            .then(data => {
                if (!data.success) {
                    throw new Error(data.message || 'Unable to update health form information.');
                }
                currentHealthInfoData = data.health_form_information || currentHealthInfoData;
                if (isEmployeeRecord && !data.health_form_information) {
                    activeHealthInfoSections().forEach(function (section) {
                        section.fields.forEach(function ([fieldKey]) {
                            if (Object.prototype.hasOwnProperty.call(updates, fieldKey)) {
                                currentHealthInfoData[section.key] = currentHealthInfoData[section.key] || {};
                                const value = updates[fieldKey];
                                currentHealthInfoData[section.key][fieldKey] = ['past_medical_history', 'family_history'].includes(fieldKey)
                                    ? JSON.parse(value || '[]')
                                    : value;
                            }
                        });
                    });
                }
                setHealthInfoEditing(false);
                setStatus(data.pdf_refresh_warning ? 'error' : 'success', data.message || 'Health form information updated.');
            })
            .catch(error => {
                setStatus('error', error.message || 'Unable to update health form information.');
            })
            .finally(() => {
                if (healthInfoSaveBtn) healthInfoSaveBtn.disabled = false;
            });
        }

        function openExistingFinalReview(context) {
            const data = currentClinicLookupData;
            const record = clinicClearanceRecord(data);
            const profileId = Number(record.id);
            if (!isClinicLookupMode() || !data || context.type !== record.type || Number(context.id) !== profileId
                || !['student', 'employee'].includes(context.type) || !context.options?.can_issue || !window.ReviewMedicalClearance) return false;
            const savedDraft = context.type === 'student' ? data.student_assessment_draft_data : data.employee_draft_data;
            if (!context.draft && savedDraft?.medical_clearance_review?.category === context.category
                && Number(savedDraft.medical_clearance_review.submission_id) === Number(context.options.submission_id)) {
                context = {...context, draft: savedDraft};
            }
            resetLookupButtonToFind();
            applyLookupMode('clinic');
            showLookupDetails(data, currentLookupRef);
            repeatClearanceReview = {...context, busy: false, issued: false};
            isApprovalMode = true;
            modalShell?.classList.remove('is-final-review-workflow', 'is-final-review-toolbar-stuck');
            modalShell?.classList.add('is-clinic-final-review');
            if (lookupModalTitle) lookupModalTitle.textContent = 'Final Review';
            window.ReviewMedicalClearance.configureApproved(context.options, context.category, context.draft?.medical_clearance);
            if (foundName) foundName.textContent = currentLookupName || data.student_name || '';
            if (foundCard) foundCard.style.display = 'flex';
            if (defaultPane) defaultPane.style.display = 'none';
            document.querySelector('.applicant-ref-lookup-row')?.style.setProperty('display', 'none');
            if (medicalConditionSection) { medicalConditionSection.classList.add('show'); medicalConditionSection.style.display = 'grid'; }
            setFinalReviewPhysicalReadonly(true);
            document.querySelectorAll('input[name="applicant_clearance_decision"]').forEach(input => { input.checked = false; });
            if (context.draft) applyReviewDraftFields(context.draft);
            setReviewDraftButtonVisible(canApproveFinalReview);
            syncFindingsReviewFields();
            if (findBtn) {
                findBtn.removeEventListener('click', doLookup);
                findBtn.removeEventListener('click', doApprove);
                findBtn.removeEventListener('click', saveStudentAssessment);
                findBtn.textContent = 'Approve'; findBtn.disabled = false;
                findBtn.style.opacity = ''; findBtn.style.cursor = '';
                findBtn.addEventListener('click', doApprove);
            }
            if (lookupModalSubtitle) lookupModalSubtitle.textContent = 'Review the assessment and approve or save a draft.';
            setStatus('info', context.draft ? 'Final Review draft restored.' : 'Review the assessment and select the certificate purpose.');
            return true;
        }

        async function resumeSavedClearanceReview(draft, data) {
            const type = data.record_type;
            const id = Number(data.health_form_information?.profile_id || data.health_profile_id);
            const base = document.querySelector('[data-approved-clearance]')?.dataset.base;
            if (!base) return;
            const url = `${base}/${type}/${id}`;
            const response = await fetch(url, {credentials: 'same-origin', headers: {Accept: 'application/json'}});
            const options = await response.json();
            if (currentClinicLookupData !== data) return;
            if (!response.ok || !options.can_issue || Number(options.submission_id) !== Number(draft.medical_clearance_review.submission_id)
                || !options.health_form_categories.includes(draft.medical_clearance_review.category)) {
                setStatus('error', 'This draft no longer matches the current approved Health Form. Look up the record again.'); return;
            }
            openExistingFinalReview({type, id, url, options, category: draft.medical_clearance_review.category, draft});
        }

        async function submitRepeatMedicalClearance(confirmed = false) {
            const active = repeatClearanceReview;
            if (!active || active.busy || active.issued) return;
            const decision = document.querySelector('input[name="applicant_clearance_decision"]:checked')?.value;
            const findings = document.querySelector('input[name="applicant_findings_status"]:checked')?.value;
            if (!['approve', 'pending'].includes(decision) || !findings) { setStatus('error', 'Select the review result and clearance decision.'); return; }
            if (decision === 'pending') {
                if (!confirmed) { openFinalReviewConfirmModal({repeat_clearance_review: true}, true); return; }
                return active.type === 'student' ? saveStudentAssessmentDraft() : saveEmployeeDraft();
            }
            let clearance;
            try {
                clearance = window.ReviewMedicalClearance.collect(true).medical_clearance;
                if (!clearance) throw new Error('Select the required Request for / Purpose.');
            } catch (error) { setStatus('error', error.message); return; }
            const assessment = {};
            for (const [key, id, employeeName] of [['height','applicantHeight','employee_exam_height'], ['weight','applicantWeight','employee_exam_weight'],
                ['blood_pressure','applicantBloodPressure','employee_exam_bp'], ['pulse_rate','applicantPulseRate','employee_exam_hr'],
                ['respiratory_rate','applicantRespiratoryRate','employee_exam_rr'], ['temperature','applicantTemperature','employee_exam_temperature']]) {
                const field = active.type === 'employee' ? document.querySelector(`[name="${employeeName}"]`) : document.getElementById(id);
                if (field?.reportValidity && !field.reportValidity()) { setStatus('error', 'Complete the required assessment fields.'); return; }
                assessment[key] = String(field?.value || '').trim();
            }
            const remarks = document.getElementById(findings === 'With Findings' ? 'applicantFindingRemarks' : 'applicantNormalRemarks')?.value || '';
            if (!confirmed) { openFinalReviewConfirmModal({repeat_clearance_review: true}, false); return; }
            active.busy = true; if (findBtn) findBtn.disabled = true;
            setFinalReviewConfirmLoading(true);
            if (reviewDraftBtn) reviewDraftBtn.disabled = true;
            setStatus('info', 'Approving Final Review...');
            try {
                const response = await fetch(active.url, {method:'POST', credentials:'same-origin', headers:{Accept:'application/json', 'Content-Type':'application/json',
                    'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content || ''}, body:JSON.stringify({...clearance,
                    submission_id:active.options.submission_id, doctor_review:{category:active.category, findings, decision:'issue', remarks, assessment}})});
                const data = await response.json();
                if (repeatClearanceReview !== active) return;
                if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'Unable to issue Medical Clearance.');
                active.issued = true;
                try { localStorage.removeItem(employeeDraftStorageKey(currentLookupRef)); } catch (error) { /* Saved server draft is cleared transactionally. */ }
                const link = document.querySelector('[data-review-clearance-document]');
                if (link) { link.href = data.document.url; link.hidden = false; }
                if (findBtn) findBtn.textContent = 'Approved';
                setFinalReviewConfirmLoading(false);
                closeFinalReviewConfirmModal();
                setReviewDraftButtonVisible(false);
                setStatus('success', 'Medical Clearance issued and saved to Documents. The existing Health Form approval was not changed.');
                window.MedicalClearancePrintPrompt?.show(data.document.url);
            } catch (error) { if (repeatClearanceReview === active) setStatus('error', error.message); }
            finally { if (repeatClearanceReview === active) { active.busy = false; if (findBtn) findBtn.disabled = active.issued;
                if (reviewDraftBtn) reviewDraftBtn.disabled = false; setFinalReviewConfirmLoading(false); } }
        }
        window.ClinicExistingFinalReview = {open: openExistingFinalReview};

        function renderApplicantReviewSource(element, value, fallbackText) {
            if (!element) return;

            const normalizedValue = String(value || '').trim();
            element.textContent = normalizedValue && normalizedValue !== '-'
                ? normalizedValue
                : (fallbackText || 'N/A');
        }

        function showLookupDetails(data, fallbackRef) {
            if (applicantModalBody) applicantModalBody.scrollTop = 0;
            currentClinicLookupData = isClinicLookupMode() ? data : null;
            const reviewTitle = document.querySelector('[data-final-review-title]');
            if (reviewTitle) reviewTitle.textContent = isCertificatePreparationMode() ? 'Medical Certificate Preparation' : (isClinicLookupMode() ? 'Final Review' : 'Applicants Final Review');
            console.log('showLookupDetails called with data:', data);

            if (!lookupDetails) {
                console.log('ERROR: lookupDetails element not found!');
                return false;
            }

            const referenceNumber = data.reference_number || fallbackRef || '-';
            const studentNumber = data.student_number || '';
            const yearSection = [data.year || '', data.section || ''].filter(Boolean).join(' / ') || 'N/A';
            currentRecordType = data.record_type || (isClinicLookupMode() ? 'employee' : 'applicant');
            if (isFinalReviewWorkflow() || (isClinicLookupMode() && [true, 1, '1'].includes(data.has_reviewable_health_form))) {
                finalReviewTimeInRequest = markFinalReviewTimeIn(referenceNumber, data);
            }
            const clearanceRecord = clinicClearanceRecord(data);
            window.ReviewMedicalClearance?.configure(isClinicLookupMode() ? clearanceRecord.type : null,
                clearanceRecord.id,
                data.has_reviewable_health_form === true || data.has_reviewable_health_form === 1 || data.has_reviewable_health_form === '1',
                (currentRecordType === 'student' ? data.student_assessment_draft_data : data.employee_draft_data)?.medical_clearance,
                data.health_form_preview?.certificate_preparation_available === true);
            const isStudentRecord = isStudentLookupResult();

            console.log('Setting lookup values:', {
                lookupRef: referenceNumber,
                lookupStatus: data.clinic_status,
                lookupDob: data.dob,
                lookupEmail: data.email
            });

            if (lookupRef) lookupRef.textContent = referenceNumber;
            if (lookupStatus) lookupStatus.textContent = data.clinic_status || 'Awaiting Uploads';
            if (lookupCourse) lookupCourse.textContent = data.course || 'N/A';
            if (lookupYearSec) lookupYearSec.textContent = yearSection;
            if (lookupDob) lookupDob.textContent = data.dob || 'N/A';
            if (lookupEmail) lookupEmail.textContent = data.email || 'N/A';
            if (lookupCivilStatus) lookupCivilStatus.textContent = data.civil_status || 'N/A';
            if (lookupAge) lookupAge.textContent = data.age !== null && data.age !== undefined && data.age !== '' ? String(data.age) : 'N/A';
            if (lookupGender) lookupGender.textContent = data.sex || 'N/A';
            if (lookupContact) lookupContact.textContent = data.contact_number || 'N/A';
            renderApplicantReviewSource(
                lookupMedCertResult,
                data.medical_certificate_result || 'N/A',
                'For Clinic Review'
            );
            renderApplicantReviewSource(
                lookupMedCertDetails,
                data.medical_certificate_findings_details || '',
                'No findings declared'
            );
            renderApplicantReviewSource(
                lookupXrayResult,
                data.xray_result || 'N/A',
                'For Clinic Review'
            );
            renderApplicantReviewSource(
                lookupXrayDetails,
                data.xray_findings_details || '',
                'No findings declared'
            );

            console.log('Setting display styles...');
            lookupDetails.style.display = 'block';
            lookupDetails.classList.add('is-summary-visible');
            if (informationDetails) {
                informationDetails.classList.remove('is-visible');
                informationDetails.setAttribute('aria-hidden', 'true');
            }
            if (modalShell) {
                modalShell.classList.add('has-lookup-result');
                modalShell.classList.toggle('is-student-lookup', isStudentRecord);
                modalShell.classList.toggle('is-dependent-lookup', currentRecordType === 'dependent');
            }
            if (currentRecordType === 'dependent') {
                populateDependentAssessment(data.dependent_assessment_data || {});
            }
            renderDocuments(data.documents);
            if (informationButton) {
                informationButton.classList.add('is-visible');
                informationButton.setAttribute('aria-expanded', 'false');
                const label = informationButton.querySelector('[data-information-button-label]');
                if (label) label.textContent = 'Personal Information';
            }
            renderHealthInfoEditor(data.health_form_information || {});
            if (medicalConditionButton) {
                medicalConditionButton.classList.remove('is-visible');
                medicalConditionButton.setAttribute('aria-expanded', 'false');
                const label = medicalConditionButton.querySelector('[data-condition-button-label]');
                if (label) label.textContent = 'Medical Condition';
            }
            if (documentsButton) documentsButton.classList.add('is-visible');
            if (foundCard) foundCard.style.display = 'flex';

            if (applicantModalBody) {
                console.log('Updating modal body layout...');
                applicantModalBody.style.alignItems = 'stretch';
                applicantModalBody.style.justifyContent = 'flex-start';
                applicantModalBody.style.minHeight = 'auto';
                applicantModalBody.scrollTop = 0;
            }
            if (applicantFileActions) {
                delete applicantFileActions.dataset.stickyOriginTop;
            }
            syncFinalReviewToolbarState();

            currentAssessmentReview = data.assessment_review && typeof data.assessment_review === 'object'
                ? data.assessment_review
                : {};
            const preferredHeight = currentAssessmentReview.height || data.height || '';
            const preferredWeight = currentAssessmentReview.weight || data.weight || '';
            if (lookupHeight) lookupHeight.textContent = formatHeightFeet(preferredHeight);
            if (lookupWeight) lookupWeight.textContent = formatWeightPounds(preferredWeight);
            const hasSavedReview = hasSavedAssessmentReview(currentAssessmentReview);
            renderSavedAssessmentReview(currentAssessmentReview, referenceNumber);
            const conditionSummary = renderMedicalConditionView(currentAssessmentReview, data);
            if (medicalConditionButton) {
                medicalConditionButton.classList.toggle('is-visible', Boolean(conditionSummary?.hasCondition || conditionSummary?.hasReferral));
                const label = medicalConditionButton.querySelector('[data-condition-button-label]');
                if (label) {
                    label.textContent = conditionSummary?.hasReferral && !conditionSummary?.hasCondition
                        ? 'Referral Details'
                        : 'Medical Condition';
                }
            }
            if (savedAssessmentButton) {
                savedAssessmentButton.classList.toggle('is-visible', hasSavedReview);
            }
            renderPendingHistory(currentAssessmentReview);

            if (medicalConditionSection) {
                const shouldShowAssessment = isStudentRecord || isEncodeWorkflow() || isFinalReviewWorkflow() || !hasSavedReview;
                medicalConditionSection.classList.toggle('show', shouldShowAssessment);
                medicalConditionSection.style.display = shouldShowAssessment ? 'grid' : 'none';
            }

            if (nurseReviewPanel) {
                nurseReviewPanel.style.display = isEncodeWorkflow() ? 'none' : '';
            }
            const physicalExamTitle = document.querySelector('#applicantRefModal .employee-physical-assessment-panel .applicant-screening-panel-title');
            if (physicalExamTitle) {
                physicalExamTitle.textContent = currentRecordType === 'dependent'
                    ? 'Dependent Assessment'
                    : (currentRecordType === 'guest'
                    ? 'Guest Assessment'
                    : (isStudentRecord ? 'Student/OJT Assessment' : 'PHYSICAL EXAMINATION'));
            }

            populateAssessmentReview(currentAssessmentReview);
            const encodeRemarksField = document.getElementById('applicantEncodeRemarksField');
            if (encodeRemarksField) encodeRemarksField.hidden = isClinicLookupMode() || isStudentRecord;
            const encodeRemarksInput = document.getElementById('applicantEncodeRemarks');
            if (encodeRemarksInput) {
                encodeRemarksInput.disabled = isClinicLookupMode() || isStudentRecord;
                encodeRemarksInput.readOnly = isFinalReviewWorkflow();
                encodeRemarksInput.placeholder = isFinalReviewWorkflow()
                    ? 'No encode remarks recorded.'
                    : 'Optional notes from the encoding station...';
            }
            setFinalReviewPhysicalReadonly(isFinalReviewWorkflow() && !isCertificatePreparationMode());
            document.querySelectorAll('#applicantRefModal .applicant-vitals-grid input').forEach(function (input) {
                input.required = !isStudentRecord;
            });
            document.querySelectorAll('input[name="applicant_findings_status"], input[name="applicant_clearance_decision"], input[name="applicant_covid_positive"]').forEach(function (input) {
                input.required = !isStudentRecord;
            });

            console.log('showLookupDetails completed');
            return hasSavedReview;
        }

        let isApprovalMode = false;

        function formatApplicantReferenceInput(value) {
            const compact = String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');

            if (isClinicLookupMode()) {
                return compact.slice(0, 20);
            }

            const admissionReference = compact.replace(/\D/g, '').slice(0, 12);
            if (admissionReference.length <= 4) {
                return admissionReference;
            }
            if (admissionReference.length <= 8) {
                return admissionReference.slice(0, 4) + '-' + admissionReference.slice(4);
            }

            return admissionReference.slice(0, 4) + '-' + admissionReference.slice(4, 8) + '-' + admissionReference.slice(8);
        }

        function showApplicantReferenceVerification(data, reference, applicantName, hasCompletedHealthForm) {
            if (applicantModalBody) applicantModalBody.scrollTop = 0;
            const fullName = String(applicantName || reference || (isClinicLookupMode() ? 'Patient' : 'Applicant')).trim();
            const formComplete = Boolean(hasCompletedHealthForm);
            const clinic = isClinicLookupMode();
            const preview = data.health_form_preview;
            const reviewable = [true, 1, '1'].includes(data.has_reviewable_health_form);
            const cleared = [true, 1].includes(data.approved)
                || ['fully cleared', 'issued', 'approved', 'cleared'].includes(String(data.clinic_status || data.clearance_status || '').toLowerCase());
            const approved = clinic && formComplete && !reviewable && cleared && (!preview || preview.status === 'approved');
            const canContinue = clinic ? formComplete && reviewable : formComplete;
            const certificateRequest = clinic && canContinue ? preview?.certificate_request : null;
            hideAlreadyApprovedResult();
            referenceVerification?.classList.toggle('is-certificate-request', Boolean(certificateRequest));
            if (certificateRequestSummary) certificateRequestSummary.hidden = !certificateRequest;
            if (certificateRequestIdentity) {
                certificateRequestIdentity.hidden = !certificateRequest;
                certificateRequestIdentity.textContent = certificateRequest ? reference || '-' : '';
            }
            if (certificateRequestType) certificateRequestType.textContent = certificateRequest?.type || '';
            if (certificateRequestCategory) certificateRequestCategory.textContent = certificateRequest ? preview.category : '';
            if (certificateRequestPreviousDate) certificateRequestPreviousDate.textContent = certificateRequest?.previous_approved_at || '';
            if (clinic && lookupModalTitle) lookupModalTitle.textContent = certificateRequest ? 'New Medical Certificate Request' : 'ID Lookup';
            if (clinic && lookupModalSubtitle) lookupModalSubtitle.textContent = certificateRequest
                ? 'Review the certificate request for this existing patient record.'
                : 'Check the record and Health Form category before continuing.';

            pendingReferenceLookup = {
                data,
                referenceNumber: isClinicLookupMode() ? reference : (data.reference_number || reference),
                applicantName: fullName,
                hasCompletedHealthForm: canContinue
            };

            if (referenceVerificationInitials) referenceVerificationInitials.textContent = getApplicantInitials(fullName);
            if (referenceVerificationPhoto) {
                referenceVerificationPhoto.hidden = true;
                referenceVerificationPhoto.removeAttribute('src');
                referenceVerificationPhoto.onerror = null;

                try {
                    const photo = data.applicant_photo_url || (clinic && (data.photo_url || data.employee_photo_url || data.student_photo_url));
                    const photoUrl = photo ? new URL(photo, window.location.href) : null;
                    if (photoUrl && photoUrl.origin === window.location.origin) {
                        referenceVerificationPhoto.onerror = () => {
                            referenceVerificationPhoto.hidden = true;
                            referenceVerificationPhoto.removeAttribute('src');
                        };
                        referenceVerificationPhoto.src = photoUrl.href;
                        referenceVerificationPhoto.hidden = false;
                    }
                } catch (error) {
                    referenceVerificationPhoto.hidden = true;
                }
            }
            if (referenceVerificationName) referenceVerificationName.textContent = fullName;
            const applicantStatus = approved ? 'Approved' : clinic && reviewable ? 'Pending Approval'
                : clinic && (!formComplete || preview?.status === 'requested') ? 'Not Yet Submitted'
                : String(data.applicant_status || data.clinic_status || data.clearance_status || 'Awaiting Uploads').trim();
            const applicantType = String(data.applicant_type || '').trim().toLowerCase();
            if (referenceVerificationApplicantStatus) {
                referenceVerificationApplicantStatus.textContent = applicantStatus || 'Awaiting Uploads';
                referenceVerificationApplicantStatus.setAttribute('aria-label', `Record status: ${applicantStatus || 'Awaiting Uploads'}`);
            }
            if (referenceVerificationApplicantType) {
                referenceVerificationApplicantType.textContent = isClinicLookupMode()
                    ? ({ student: 'Student', employee: 'Employee', dependent: 'Dependent', guest: 'Guest' }[data.record_type] || 'Patient')
                    : (applicantType === 'transferee' ? 'Transferee' : 'Applicant');
                referenceVerificationApplicantType.setAttribute('aria-label', `Applicant type: ${referenceVerificationApplicantType.textContent}`);
            }
            if (referenceVerificationRef) referenceVerificationRef.textContent = (isClinicLookupMode() ? reference : data.reference_number || reference) || 'N/A';
            if (referenceVerificationCourseLabel) referenceVerificationCourseLabel.textContent = clinic ? 'Health Form Category' : 'Course';
            if (referenceVerificationCourse) referenceVerificationCourse.textContent = clinic
                ? (preview?.submitted || approved ? preview?.category || 'Not specified' : 'No submitted request')
                : data.course || data.course_name || 'N/A';
            if (referenceVerificationEmail) referenceVerificationEmail.textContent = data.email || data.email_address || 'N/A';
            if (referenceVerificationFormStatus) {
                referenceVerificationFormStatus.textContent = approved ? 'Approved' : clinic && preview && !preview.submitted ? 'Not Yet Submitted' : formComplete ? 'Submitted' : 'Not Yet Submitted';
                const submitted = clinic && preview ? preview.submitted : formComplete;
                referenceVerificationFormStatus.classList.toggle('is-ready', approved || submitted);
                referenceVerificationFormStatus.classList.toggle('is-missing', !approved && !submitted);
            }
            if (referenceVerificationApprovedAt) {
                referenceVerificationApprovedAt.hidden = !approved;
                referenceVerificationApprovedAt.textContent = approved ? `Approved at: ${preview?.approved_at || data.approved_at || data.verified_at || '-'}` : '';
            }
            if (referenceFormDocumentIcon) referenceFormDocumentIcon.hidden = approved;
            if (referenceFormApprovedIcon) referenceFormApprovedIcon.hidden = !approved;
            if (referenceVerificationWarning) {
                referenceVerificationWarning.hidden = approved || canContinue;
                referenceVerificationWarning.textContent = formComplete && clinic
                    ? 'There is no submitted request awaiting approval. Review is unavailable until a request is submitted.'
                    : 'The Health Information Form has not been submitted yet. Lookup is available, but review and approval are unavailable until the form is submitted.';
            }
            if (referenceVerificationContinue) { referenceVerificationContinue.disabled = !canContinue; referenceVerificationContinue.hidden = approved; }
            if ((approved || certificateRequest) && alreadyApprovedResult && clinicLookupApprovedSlot) {
                if (!approvedResultHome) { approvedResultHome = alreadyApprovedResult.parentElement; approvedResultNext = alreadyApprovedResult.nextSibling; }
                clinicLookupApprovedSlot.append(alreadyApprovedResult);
                alreadyApprovedResult.classList.add('is-visible');
                if (alreadyApprovedMessage) alreadyApprovedMessage.textContent = 'This Health Form has already been approved.';
                if (alreadyApprovedMeta) alreadyApprovedMeta.textContent = `Approved at: ${preview?.approved_at || data.approved_at || data.verified_at || '-'}`;
                const record = clinicClearanceRecord(data);
                window.ApprovedClearanceReview?.configure(approved ? record.type : null, record.id);
                const history = alreadyApprovedResult.querySelector('[data-clearance-panel]');
                if (history) history.dataset.clearanceKeepHistory = String(Boolean(certificateRequest));
                window.ClinicMedicalClearance?.loadRecord(history, record.type, record.id);
            }
            setStatus('', '');
            if (referenceVerification) referenceVerification.hidden = false;
            entryPane?.classList.add('is-reference-verification');
            if (currentApplicantWorkflow === 'reference_lookup') {
                window.showAdminToast?.(
                    'success',
                    formComplete
                        ? `${fullName} found. Health Information Form submitted.`
                        : `${fullName} found. Health Information Form not yet submitted.`
                );
            }

            setTimeout(() => {
                const focusTarget = canContinue ? referenceVerificationContinue : referenceVerificationCancel;
                focusTarget?.focus({ preventScroll: true });
            }, 0);
        }

        function returnToApplicantReferenceSearch() {
            referenceLookupRequestId++;
            hideAlreadyApprovedResult();
            if (referenceVerification) referenceVerification.hidden = true;
            if (entryPane) entryPane.classList.remove('is-reference-verification');
            const lookupRow = entryPane?.querySelector('.applicant-ref-lookup-row');
            if (lookupRow) lookupRow.style.display = 'flex';
            if (refStatus) {
                refStatus.textContent = '';
                refStatus.hidden = true;
                refStatus.style.display = 'none';
            }
            if (findBtn) {
                findBtn.textContent = 'Search';
                findBtn.disabled = false;
                findBtn.style.opacity = '';
                findBtn.style.cursor = '';
            }
            pendingReferenceLookup = null;
            setTimeout(() => refInput?.focus(), 0);
        }

        function setReferenceLookupMessage(type, message) {
            if (currentApplicantWorkflow === 'reference_lookup') {
                setStatus('', '');
                window.showAdminToast?.(type, message);
                return;
            }

            setStatus(type, message);
        }

        function doLookup(cachedLookupData = null, openSubmittedReview = false) {
            const requestId = ++referenceLookupRequestId;
            // Click handlers pass an Event, not a cached API response.
            if (!['preview', 'found'].includes(cachedLookupData?.status)) {
                cachedLookupData = null;
            }

            const inputValue = (refInput ? refInput.value : '').trim();
            const ref = isClinicLookupMode() ? inputValue : formatApplicantReferenceInput(inputValue);
            if (refInput && !isClinicLookupMode()) refInput.value = ref;
            if (!ref) {
                setReferenceLookupMessage('error', isClinicLookupMode() ? 'Please enter an ID number first.' : 'Please enter a reference number first.');
                return;
            }

            if (inputValue.toUpperCase().startsWith('CLN')) {
                setReferenceLookupMessage('error', 'Use the official employee/student number or applicant reference assigned to the account.');
                return;
            }

            setStatus('info', 'Looking up record...');
            if (foundCard) foundCard.style.display = 'none';
            if (documentsButton) documentsButton.classList.remove('is-visible');
            if (savedAssessmentButton) savedAssessmentButton.classList.remove('is-visible');

            const lookupUrl = new URL(getStudentUrl, window.location.origin);
            lookupUrl.searchParams.set('student_id', ref);
            lookupUrl.searchParams.set('preview_only', 'true');
            if (isClinicLookupMode()) {
                lookupUrl.searchParams.set('lookup_scope', 'employee_local');
            }

            const lookupRequest = cachedLookupData
                ? Promise.resolve(cachedLookupData)
                : fetch(lookupUrl.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                }).then(r => r.json());

            lookupRequest
            .then(data => {
                if (requestId !== referenceLookupRequestId) return;
                if (data.status === 'preview' || data.status === 'found') {
                    // Try multiple field name variations for applicant name
                    let applicantName = data.student_name || data.name || data.full_name || '';
                    if (!applicantName && data.first_name) {
                        const lastName = data.last_name ? ' ' + data.last_name : '';
                        applicantName = data.first_name + lastName;
                    }

                    currentLookupRef = data.reference_number || ref;
                    currentLookupName = applicantName.trim();
                    currentLookupRedirect = data.redirect_url || '';

                    // Check if applicant is already approved
                    const isAlreadyApproved = data.is_health_profile_completed === true
                        || data.is_health_profile_completed === 1
                        || data.medical_status === 'cleared'
                        || data.clinic_status === 'Fully Cleared'
                        || data.clearance_status === 'Fully Cleared'
                        || data.clearance_status === 'Issued'
                        || data.approved === true
                        || data.approved === 1;

                    const isDependentRecord = data.record_type === 'dependent';
                    const isGuestRecord = data.record_type === 'guest';
                    const isStudentRecord = data.record_type === 'student' || isDependentRecord || isGuestRecord;
                    const isLocalHealthProfile = data.lookup_source === 'local_health_profile';
                    const isLocalSisReference = data.lookup_source === 'local_sis_reference';
                    const isLocalEmployeeReference = ['local_employee_reference', 'local_clinic_reference'].includes(data.lookup_source);
                    const isLocalEmployeeId = ['local_employee_id', 'local_clinic_id'].includes(data.lookup_source);
                    const isLocalDependentId = data.lookup_source === 'local_dependent_id';
                    const isLocalOnlyLookup = isStudentRecord || isLocalHealthProfile || isLocalSisReference || isLocalEmployeeReference || isLocalEmployeeId || isLocalDependentId;
                    const hasCompletedHealthForm = data.has_completed_health_form === true
                        || data.has_completed_health_form === 1
                        || data.has_completed_health_form === '1';

                    const draftResumeContext = savedDraftResumeContext;
                    if (draftResumeContext?.draftKind === 'certificate_preparation') {
                        const expectedSubmissionId = Number(draftResumeContext.submissionId || 0);
                        const matchingDraft = [data.employee_draft_data, data.student_assessment_draft_data].some(draft =>
                            Number(draft?.certificate_preparation_submission_id
                                || draft?.medical_clearance?.certificate_preparation_submission_id || 0) === expectedSubmissionId);
                        const preview = data.health_form_preview || {};
                        const pendingStatus = ['submitted', 'under_review'].includes(String(preview.status || '').toLowerCase());
                        const isActivePreparation = expectedSubmissionId > 0
                            && matchingDraft
                            && Number(preview.submission_id || 0) === expectedSubmissionId
                            && preview.certificate_preparation_available === true
                            && pendingStatus
                            && hasCompletedHealthForm
                            && [true, 1, '1'].includes(data.has_reviewable_health_form);

                        savedDraftResumeContext = null;
                        if (!isActivePreparation) {
                            setReferenceLookupMessage('error', 'This saved draft is no longer linked to an active pending medical certificate request. Refresh Saved Drafts before continuing.');
                            return;
                        }

                        cachedLookupData = data;
                        enterClinicFinalReview(certificatePreparationOnly);
                    } else {
                        savedDraftResumeContext = null;
                    }

                    // Resume and explicit review links already identify a submitted record.
                    // Reuse the normal Final Review, but do not stop at the ID Lookup preview.
                    if (isClinicLookupMode() && openSubmittedReview === true && hasCompletedHealthForm
                        && [true, 1, '1'].includes(data.has_reviewable_health_form) && !isAlreadyApproved
                        && !data.health_form_preview?.certificate_request) {
                        cachedLookupData = data;
                        enterClinicFinalReview();
                    }

                    if (isClinicLookupMode() && (!cachedLookupData || !hasCompletedHealthForm)) {
                        isApprovalMode = false;
                        setReviewDraftButtonVisible(false);
                        showApplicantReferenceVerification(data, ref, applicantName, hasCompletedHealthForm);
                        return;
                    }

                    if (currentApplicantWorkflow === 'reference_lookup') {
                        if (!cachedLookupData || !hasCompletedHealthForm) {
                            showApplicantReferenceVerification(data, ref, applicantName, hasCompletedHealthForm);
                            return;
                        }
                        pendingReferenceLookup = null;
                        entryPane?.classList.remove('is-reference-verification', 'is-reference-lookup');
                        if (referenceVerification) referenceVerification.hidden = true;
                    }

                    if (isFinalReviewWorkflow() && !isStudentRecord && !isAlreadyApproved && !hasCompletedHealthForm) {
                        showFinalReviewErrorModal(
                            'This applicant has not completed the Health Form yet. Please ask the applicant to submit the form before proceeding to Final Review.',
                            {
                                title: 'Result Found',
                                name: applicantName || ref,
                                variant: 'health_form_missing',
                                returnToFinalReviewList: true
                            }
                        );
                        return;
                    }

                    const lookupFoundMessage = isGuestRecord
                        ? (applicantName ? 'Guest patient record found: ' + applicantName + '.' : 'Guest patient record found.')
                        : (isLocalHealthProfile
                        ? (data.sync_warning || 'Local health profile found. PUPTAS sync will still depend on a valid Admission reference.')
                        : (isStudentRecord
                            ? (applicantName ? 'Student/OJT health profile found: ' + applicantName + '.' : 'Student/OJT health profile found.')
                            : (isClinicLookupMode()
                                ? (applicantName ? "Employee's record found: " + applicantName + '.' : "Employee's record found.")
                                : (applicantName ? 'Applicant found: ' + applicantName + '.' : 'Applicant found.'))));

                    const hasReviewableHealthForm = data.has_reviewable_health_form === true
                        || data.has_reviewable_health_form === 1
                        || data.has_reviewable_health_form === '1';
                    if (isAlreadyApproved && (!isStudentRecord || isClinicLookupMode())
                        && (!isClinicLookupMode() || !hasReviewableHealthForm)) {
                        showLookupDetails(data, ref);
                        showAlreadyApprovedResult(data);
                        populateEmployeeDraft(data.employee_draft_data || {});
                        populateStudentAssessmentDraft(data.student_assessment_draft_data || {});
                        populateApplicantFinalReviewDraft(data.applicant_final_review_draft_data || {});
                        const approvedMedicalConditionSection = document.querySelector('.applicant-medical-condition-section');
                        if (approvedMedicalConditionSection) {
                            approvedMedicalConditionSection.classList.remove('show');
                            approvedMedicalConditionSection.style.removeProperty('display');
                        }

                        isApprovalMode = false;
                        setReviewDraftButtonVisible(false);
                        const reviewDraft = data.record_type === 'student' ? data.student_assessment_draft_data : data.employee_draft_data;
                        if (isClinicLookupMode() && reviewDraft?.medical_clearance_review) {
                            resumeSavedClearanceReview(reviewDraft, data).catch(() => setStatus('error', 'Unable to restore this Final Review draft. Please try again.'));
                        }
                    } else {
                        setStatus(isLocalOnlyLookup ? 'info' : 'success', lookupFoundMessage);
                        if (foundCard && foundName) {
                            foundName.textContent = applicantName || ref;
                            foundCard.dataset.initials = getApplicantInitials(applicantName || ref);
                            foundCard.style.display = 'flex';
                        }
                        const hasSavedReview = showLookupDetails(data, ref);
                        populateEmployeeDraft(data.employee_draft_data || {});
                        populateStudentAssessmentDraft(data.student_assessment_draft_data || {});
                        populateApplicantFinalReviewDraft(data.applicant_final_review_draft_data || {});
                        const alreadyEncodedForReview = isEncodeWorkflow() && isEncodedForFinalReview(currentAssessmentReview, data);
                        if (alreadyEncodedForReview) {
                            setStatus('encoded', 'This applicant is already encoded and is ready for Final Review / Approval.');
                        }
                        // Hide input sections and show only results
                        if (defaultPane) defaultPane.style.display = 'none';

                        // Hide only the input form row, keep action buttons visible
                        const lookupRow = document.querySelector('.applicant-ref-lookup-row');
                        if (lookupRow) lookupRow.style.display = 'none';

                        // Final approval is reserved for Super Admin, even when staff can review the record.
                        const requiresFinalApproval = isCertificatePreparationMode() || isFinalReviewWorkflow() || (isClinicLookupMode() && !isStudentRecord);
                        const canSubmitDecision = !requiresFinalApproval || canApproveFinalReview;
                        isApprovalMode = !isEncodeWorkflow() && canSubmitDecision;
                        if (findBtn) {
                            findBtn.textContent = isStudentRecord
                                ? (currentRecordType === 'dependent' ? 'Save Dependent Assessment' : 'Save Student Assessment')
                                : (alreadyEncodedForReview
                                ? 'Already Encoded'
                                : (isEncodeWorkflow()
                                ? 'Save Assessment'
                                : (!canSubmitDecision ? 'View Only' : (isFinalReviewWorkflow() ? 'Approve' : (hasSavedReview ? 'Edit Review' : 'Approve')))));
                            findBtn.disabled = alreadyEncodedForReview || !canSubmitDecision;
                            findBtn.style.opacity = (alreadyEncodedForReview || !canSubmitDecision) ? '0.72' : '1';
                            findBtn.style.cursor = (alreadyEncodedForReview || !canSubmitDecision) ? 'not-allowed' : 'pointer';
                            findBtn.removeEventListener('click', doLookup);
                            findBtn.removeEventListener('click', doApprove);
                            findBtn.removeEventListener('click', saveApplicantEncoding);
                            findBtn.removeEventListener('click', saveStudentAssessment);
                            findBtn.removeEventListener('click', enterSavedReviewEditMode);
                            findBtn.onclick = null;
                            if (isStudentRecord) {
                                findBtn.addEventListener('click', saveStudentAssessment);
                            } else if (alreadyEncodedForReview) {
                                // Encoded applicants must proceed through Final Review so the webhook approval flow stays separate.
                            } else if (isEncodeWorkflow()) {
                                findBtn.addEventListener('click', saveApplicantEncoding);
                            } else if (isFinalReviewWorkflow() && canSubmitDecision) {
                                findBtn.addEventListener('click', doApprove);
                            } else if (!isFinalReviewWorkflow() && !isClinicLookupMode()) {
                                findBtn.addEventListener('click', hasSavedReview ? enterSavedReviewEditMode : doApprove);
                            } else if (isClinicLookupMode() && canSubmitDecision) {
                                findBtn.addEventListener('click', doApprove);
                            }
                        }
                        setReviewDraftButtonVisible(isCertificatePreparationMode()
                            ? Boolean(window.ReviewMedicalClearance?.preparationContext())
                            : currentRecordType === 'student'
                            ? isClinicLookupMode() && canLookupEmployeeRecords
                            : !isStudentRecord && canApproveFinalReview && (isClinicLookupMode() || isFinalReviewWorkflow()));
                        if (!hasSavedReview) syncFindingsReviewFields();
                        window.onMedicalCertificatePreparationReady?.();
                    }
                } else {
                    savedDraftResumeContext = null;
                    setReferenceLookupMessage('error', data.message || (isClinicLookupMode()
                        ? "No employee's record found with that ID number."
                        : 'No applicant found with that reference number.'));
                }
            })
            .catch(() => {
                if (requestId !== referenceLookupRequestId) return;
                savedDraftResumeContext = null;
                setReferenceLookupMessage('error', 'Unable to look up right now. Please try again.');
            });
        }

        function enterClinicFinalReview(preparationOnly = false) {
            pendingReferenceLookup = null;
            if (referenceVerification) referenceVerification.hidden = true;
            entryPane?.classList.remove('is-reference-verification', 'is-reference-lookup');
            hideAlreadyApprovedResult();
            if (lookupModalTitle) lookupModalTitle.textContent = preparationOnly ? 'Medical Certificate Preparation' : 'Final Review';
            if (lookupModalSubtitle) lookupModalSubtitle.textContent = preparationOnly
                ? 'Resume the assessment for this pending request. Approval and issuance remain separate.'
                : 'Review the assessment and approve or save a draft.';
            modalShell?.classList.remove('is-final-review-workflow', 'is-final-review-toolbar-stuck');
            modalShell?.classList.add('is-clinic-final-review');
        }

        referenceVerificationCancel?.addEventListener('click', returnToApplicantReferenceSearch);
        referenceVerificationContinue?.addEventListener('click', () => {
            const pendingLookup = pendingReferenceLookup;
            if (!pendingLookup || pendingLookup.hasCompletedHealthForm !== true) {
                if (referenceVerificationContinue) referenceVerificationContinue.disabled = true;
                return;
            }

            if (refInput) refInput.value = pendingLookup.referenceNumber || refInput.value;
            if (referenceVerification) referenceVerification.hidden = true;
            entryPane?.classList.remove('is-reference-verification', 'is-reference-lookup');
            if (isClinicLookupMode()) {
                enterClinicFinalReview();
            } else {
                setApplicantWorkflow('final_review');
                backToFinalReviewList?.classList.add('is-visible');
            }
            doLookup(pendingLookup.data);
        });

        refInput?.addEventListener('input', () => {
            if (!isClinicLookupMode()) {
                refInput.value = formatApplicantReferenceInput(refInput.value);
            }
        });

        refInput?.addEventListener('blur', () => {
            if (!isClinicLookupMode()) {
                refInput.value = formatApplicantReferenceInput(refInput.value);
            }
        });

        function saveApplicantEncoding() {
            if (!currentLookupRef) {
                setStatus('error', 'No applicant to encode.');
                return;
            }

            const heightInput = document.getElementById('applicantHeight');
            const weightInput = document.getElementById('applicantWeight');
            const bloodPressureInput = document.getElementById('applicantBloodPressure');
            const pulseRateInput = document.getElementById('applicantPulseRate');
            const respiratoryRateInput = document.getElementById('applicantRespiratoryRate');
            const temperatureInput = document.getElementById('applicantTemperature');
            const covidPositiveInput = document.querySelector('input[name="applicant_covid_positive"]:checked');
            const covidPositiveDateInput = document.getElementById('applicantCovidPositiveDate');
            const encodeRemarksInput = document.getElementById('applicantEncodeRemarks');

            if (!heightInput?.value || !weightInput?.value || !bloodPressureInput?.value.trim() || !pulseRateInput?.value || !respiratoryRateInput?.value || !temperatureInput?.value) {
                setStatus('error', 'Please complete the height, weight, blood pressure, pulse rate, respiratory rate, and temperature fields.', { toastOnly: true });
                return;
            }

            const heightValue = parseHeightFeet(heightInput.value);
            if (heightValue === null || heightValue < 1 || heightValue > 10) {
                setStatus('error', 'Height must use feet and inches, e.g., 5\'6".');
                return;
            }

            if (!covidPositiveInput) {
                setStatus('error', 'Please select if the student is COVID Positive.');
                return;
            }

            if (covidPositiveInput.value === 'Yes' && !covidPositiveDateInput?.value) {
                setStatus('error', 'Please enter the COVID Positive date.');
                return;
            }

            setStatus('info', 'Saving assessment for final review...');

            fetch(saveEncodingUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({
                    reference_number: currentLookupRef,
                    height: heightInput.value,
                    weight: weightInput.value,
                    blood_pressure: bloodPressureInput.value.trim(),
                    pulse_rate: pulseRateInput.value,
                    respiratory_rate: respiratoryRateInput.value,
                    temperature: temperatureInput.value,
                    covid_positive: covidPositiveInput.value,
                    covid_positive_date: covidPositiveInput.value === 'Yes' ? covidPositiveDateInput.value : '',
                    encode_remarks: encodeRemarksInput?.value.trim() || ''
                })
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    setStatus('success', data.message || 'Assessment saved for final review.');
                    showClinicSuccessOverlay(encodeOverlay, {
                        duration: 3000,
                        onDone: () => {
                            refreshFinalReviewApplicants()
                                .finally(showFinalReviewList);
                        }
                    });
                } else {
                    setStatus('error', data.message || 'Failed to save assessment.');
                }
            })
            .catch(() => setStatus('error', 'Unable to save assessment right now. Please try again.'));
        }

        async function saveStudentAssessment() {
            const openingRequest = finalReviewTimeInRequest, openingReference = currentLookupRef;
            const timeInResult = await openingRequest;
            if (openingRequest !== finalReviewTimeInRequest || openingReference !== currentLookupRef) return;
            if (!timeInResult?.ok) {
                setStatus('error', timeInResult?.message || 'Final Review Time In was not saved. Reopen Final Review before approving.');
                return;
            }
            if (repeatClearanceReview) return submitRepeatMedicalClearance();
            if (!currentLookupRef || !isStudentLookupResult()) {
                setStatus('error', currentRecordType === 'dependent'
                    ? 'No dependent record is open.'
                    : 'No student/OJT record is open.');
                return;
            }

            const isDependentRecord = currentRecordType === 'dependent';
            const medicalConditionInput = document.getElementById('applicantMedicalCondition');
            const findingRemarksInput = document.getElementById('applicantFindingRemarks');
            const conditionRemarksInput = document.getElementById('applicantConditionRemarks');
            const normalRemarksInput = document.getElementById('applicantNormalRemarks');
            const findingsStatusInput = document.querySelector('input[name="applicant_findings_status"]:checked');
            const clearanceDecisionInput = document.querySelector('input[name="applicant_clearance_decision"]:checked');
            const medicalConditionCheckbox = document.getElementById('applicantHasMedicalCondition');
            const referralRequiredCheckbox = document.getElementById('applicantReferralRequired');
            const referralToInput = document.getElementById('applicantReferralTo');
            const referralNotesInput = document.getElementById('applicantReferralNotes');
            const heightInput = document.querySelector(isDependentRecord ? '[name="employee_exam_height"]' : '#applicantHeight');
            const weightInput = document.querySelector(isDependentRecord ? '[name="employee_exam_weight"]' : '#applicantWeight');
            const bloodPressureInput = document.querySelector(isDependentRecord ? '[name="employee_exam_bp"]' : '#applicantBloodPressure');
            const pulseRateInput = document.querySelector(isDependentRecord ? '[name="employee_exam_hr"]' : '#applicantPulseRate');
            const respiratoryRateInput = document.querySelector(isDependentRecord ? '[name="employee_exam_rr"]' : '#applicantRespiratoryRate');
            const temperatureInput = document.querySelector(isDependentRecord ? '[name="employee_exam_temperature"]' : '#applicantTemperature');
            const covidPositiveInput = document.querySelector('input[name="applicant_covid_positive"]:checked');
            const covidPositiveDateInput = document.getElementById('applicantCovidPositiveDate');

            const heightValue = heightInput?.value ? parseHeightFeet(heightInput.value) : null;
            if (heightInput?.value && (heightValue === null || heightValue < 1 || heightValue > 10)) {
                setStatus('error', 'Height must use feet and inches, e.g., 5\'6".');
                return;
            }

            if (isDependentRecord && [heightInput, weightInput, bloodPressureInput, pulseRateInput, respiratoryRateInput, temperatureInput]
                .some((input) => !String(input?.value || '').trim())) {
                setStatus('error', 'Please complete all required dependent assessment vital signs.');
                return;
            }

            if (findingsStatusInput?.value === 'With Findings' && referralRequiredCheckbox?.checked && !referralToInput?.value.trim()) {
                setStatus('error', 'Please enter the referral destination.', { toastOnly: true });
                referralToInput?.focus();
                return;
            }

            setStatus('info', isDependentRecord ? 'Saving dependent assessment...' : 'Saving student/OJT assessment...');

            const assessmentPayload = {
                reference_number: currentLookupRef,
                findings_status: findingsStatusInput?.value || '',
                clearance_decision: clearanceDecisionInput?.value || '',
                height: heightInput?.value || '',
                weight: weightInput?.value || '',
                blood_pressure: bloodPressureInput?.value.trim() || '',
                pulse_rate: pulseRateInput?.value || '',
                respiratory_rate: respiratoryRateInput?.value || '',
                temperature: temperatureInput?.value || '',
                covid_positive: isDependentRecord ? '' : (covidPositiveInput?.value || ''),
                covid_positive_date: !isDependentRecord && covidPositiveInput?.value === 'Yes' ? (covidPositiveDateInput?.value || '') : '',
                has_medical_condition: Boolean(medicalConditionCheckbox?.checked),
                medical_condition: medicalConditionCheckbox?.checked ? (medicalConditionInput?.value.trim() || '') : '',
                referral_required: Boolean(referralRequiredCheckbox?.checked),
                referral_to: referralToInput?.value.trim() || '',
                referral_notes: referralNotesInput?.value.trim() || '',
                condition_remarks: conditionRemarksInput?.value.trim() || '',
                med_assessment_remarks: findingsStatusInput?.value === 'With Findings'
                    ? (findingRemarksInput?.value.trim() || '')
                    : (normalRemarksInput?.value.trim() || '')
            };

            if (isDependentRecord) {
                const checkedValues = (name) => Array.from(document.querySelectorAll(`input[name="${name}"]:checked`))
                    .map((input) => input.value);
                const checkedValue = (name) => document.querySelector(`input[name="${name}"]:checked`)?.value || '';
                const fieldValue = (name) => document.querySelector(`[name="${name}"]`)?.value?.trim() || '';
                Object.assign(assessmentPayload, {
                    employee_exam_distress: checkedValue('employee_exam_distress'),
                    employee_exam_height: fieldValue('employee_exam_height'),
                    employee_exam_weight: fieldValue('employee_exam_weight'),
                    employee_exam_bmi: fieldValue('employee_exam_bmi'),
                    employee_exam_bp: fieldValue('employee_exam_bp'),
                    employee_exam_hr: fieldValue('employee_exam_hr'),
                    employee_exam_rr: fieldValue('employee_exam_rr'),
                    employee_exam_temperature: fieldValue('employee_exam_temperature'),
                    employee_exam_head: checkedValues('employee_exam_head[]'),
                    employee_exam_eyes: checkedValues('employee_exam_eyes[]'),
                    employee_exam_ears: checkedValues('employee_exam_ears[]'),
                    employee_exam_throat: checkedValues('employee_exam_throat[]'),
                    employee_exam_chest_lungs: checkedValue('employee_exam_chest_lungs'),
                    employee_exam_chest_xray: checkedValue('employee_exam_chest_xray'),
                    employee_exam_breast: checkedValues('employee_exam_breast[]'),
                    employee_exam_heart_murmur: checkedValue('employee_exam_heart_murmur'),
                    employee_exam_heart_rhythm: checkedValue('employee_exam_heart_rhythm'),
                    employee_exam_abdomen: checkedValues('employee_exam_abdomen[]'),
                    employee_exam_last_menstruation: fieldValue('employee_exam_last_menstruation'),
                    employee_exam_extremities: checkedValues('employee_exam_extremities[]'),
                    employee_exam_vertebral_column: checkedValue('employee_exam_vertebral_column'),
                    employee_exam_skin: checkedValues('employee_exam_skin[]'),
                    employee_exam_scars: checkedValue('employee_exam_scars'),
                    employee_exam_working_impression: fieldValue('employee_exam_working_impression'),
                    employee_exam_fit: fieldValue('employee_exam_fit'),
                    employee_exam_fit_other: fieldValue('employee_exam_fit_other'),
                    employee_exam_for_work_up: fieldValue('employee_exam_for_work_up'),
                    employee_exam_referred_to: checkedValues('employee_exam_referred_to[]'),
                    employee_exam_referred_to_others: fieldValue('employee_exam_referred_to_others'),
                    employee_exam_follow_up_on: fieldValue('employee_exam_follow_up_on')
                });
            }

            try { Object.assign(assessmentPayload, window.ReviewMedicalClearance?.collect(clearanceDecisionInput?.value === 'approve') || {}); }
            catch (error) { setStatus('error', error.message); return; }
            fetch(saveStudentAssessmentUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify(assessmentPayload)
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const isApprovedDecision = clearanceDecisionInput?.value === 'approve';
                    setStatus('success', data.message || (isApprovedDecision
                        ? 'Medical clearance issued.'
                        : (isDependentRecord ? 'Dependent assessment saved.' : 'Student/OJT assessment saved.')));
                    currentAssessmentReview = data.assessment_review && typeof data.assessment_review === 'object'
                        ? data.assessment_review
                        : currentAssessmentReview;
                    renderSavedAssessmentReview(currentAssessmentReview, currentLookupRef);
                    if (savedAssessmentButton) {
                        savedAssessmentButton.classList.toggle('is-visible', hasSavedAssessmentReview(currentAssessmentReview));
                    }
                    if (isApprovedDecision && findBtn) {
                        findBtn.textContent = '✓ Already Approved';
                        findBtn.disabled = true;
                        findBtn.style.background = 'linear-gradient(135deg, #10b981, #059669)';
                        findBtn.style.color = '#000000';
                        findBtn.style.opacity = '1';
                        findBtn.style.cursor = 'not-allowed';
                    }
                    const evaluationPrompt = isApprovedDecision && data.evaluation_source_type === 'student_approval' && data.evaluation_source_id
                        ? {
                            sourceType: data.evaluation_source_type,
                            sourceId: data.evaluation_source_id,
                            subject: 'Student',
                            url: studentApprovalEvaluationUrl
                        }
                        : null;
                    showClinicSuccessOverlay(approvalOverlay, {
                        title: isApprovedDecision ? (data.medical_clearance_url ? 'Medical Clearance Issued' : 'Approved!') : (isDependentRecord ? 'Dependent Assessment Saved' : 'Assessment Saved'),
                        medicalClearanceUrl: data.medical_clearance_url,
                        message: evaluationPrompt
                            ? 'The student has been approved. Would you like to send a service evaluation form?'
                            : isApprovedDecision
                            ? (isDependentRecord ? 'The dependent has been approved successfully.' : 'The student/OJT has been approved successfully.')
                            : (isDependentRecord
                                ? 'The dependent assessment has been saved to the health record.'
                                : 'The student/OJT assessment has been saved to the health profile.'),
                        evaluationPrompt,
                        persistent: Boolean(evaluationPrompt || data.medical_clearance_url),
                        duration: 2500,
                        onDone: () => {
                            if (isApprovedDecision) {
                                closeApplicantsModal();
                                isApprovalMode = false;
                                resetLookupButtonToFind();
                                resetLookupState();
                                if (refInput) refInput.value = '';
                            }
                        }
                    });
                } else {
                    setStatus('error', data.message || (isDependentRecord
                        ? 'Failed to save the dependent assessment.'
                        : 'Failed to save student/OJT assessment.'));
                }
            })
            .catch(() => setStatus('error', isDependentRecord
                ? 'Unable to save the dependent assessment right now. Please try again.'
                : 'Unable to save the student/OJT assessment right now. Please try again.'));
        }

        async function doApprove() {
            const openingRequest = finalReviewTimeInRequest, openingReference = currentLookupRef;
            const timeInResult = await openingRequest;
            if (openingRequest !== finalReviewTimeInRequest || openingReference !== currentLookupRef) return;
            if (!timeInResult?.ok) {
                setStatus('error', timeInResult?.message || 'Final Review Time In was not saved. Reopen Final Review before approving.');
                return;
            }
            if (!currentLookupRef) {
                setStatus('error', 'No applicant to approve.');
                return;
            }

            const medicalConditionInput = document.getElementById('applicantMedicalCondition');
            const findingRemarksInput = document.getElementById('applicantFindingRemarks');
            const conditionRemarksInput = document.getElementById('applicantConditionRemarks');
            const normalRemarksInput = document.getElementById('applicantNormalRemarks');
            const findingsStatusInput = document.querySelector('input[name="applicant_findings_status"]:checked');
            const clearanceDecisionInput = document.querySelector('input[name="applicant_clearance_decision"]:checked');
            const medicalConditionCheckbox = document.getElementById('applicantHasMedicalCondition');
            const referralRequiredCheckbox = document.getElementById('applicantReferralRequired');
            const referralToInput = document.getElementById('applicantReferralTo');
            const referralNotesInput = document.getElementById('applicantReferralNotes');
            const incompleteRequirementsCheckbox = document.getElementById('applicantIncompleteRequirements');
            const physicianEvaluationCheckbox = document.getElementById('applicantNeedsPhysicianEvaluation');
            const furtherEvaluationCheckbox = document.getElementById('applicantNeedsFurtherEvaluation');
            const healthFormCorrectionCheckbox = document.getElementById('applicantNeedsHealthFormCorrection');
            const otherPendingReasonCheckbox = document.getElementById('applicantOtherPendingReason');
            const otherPendingReasonInput = document.getElementById('applicantOtherPendingReasonText');
            const heightInput = document.getElementById('applicantHeight');
            const weightInput = document.getElementById('applicantWeight');
            const bloodPressureInput = document.getElementById('applicantBloodPressure');
            const pulseRateInput = document.getElementById('applicantPulseRate');
            const respiratoryRateInput = document.getElementById('applicantRespiratoryRate');
            const temperatureInput = document.getElementById('applicantTemperature');
            const covidPositiveInput = document.querySelector('input[name="applicant_covid_positive"]:checked');
            const covidPositiveDateInput = document.getElementById('applicantCovidPositiveDate');
            const isFacultyRecord = isEmployeeAssessmentRecord();
            const facultyHeightInput = document.querySelector('[name="employee_exam_height"]');
            const facultyWeightInput = document.querySelector('[name="employee_exam_weight"]');
            const facultyBloodPressureInput = document.querySelector('[name="employee_exam_bp"]');
            const facultyPulseRateInput = document.querySelector('[name="employee_exam_hr"]');
            const facultyRespiratoryRateInput = document.querySelector('[name="employee_exam_rr"]');
            const facultyTemperatureInput = document.querySelector('[name="employee_exam_temperature"]');
            const vitalHeightInput = isFacultyRecord ? facultyHeightInput : heightInput;
            const vitalWeightInput = isFacultyRecord ? facultyWeightInput : weightInput;
            const vitalBloodPressureInput = isFacultyRecord ? facultyBloodPressureInput : bloodPressureInput;
            const vitalPulseRateInput = isFacultyRecord ? facultyPulseRateInput : pulseRateInput;
            const vitalRespiratoryRateInput = isFacultyRecord ? facultyRespiratoryRateInput : respiratoryRateInput;
            const vitalTemperatureInput = isFacultyRecord ? facultyTemperatureInput : temperatureInput;
            const vitalValue = (input) => String(input?.value ?? '').trim();

            if (!findingsStatusInput) {
                setStatus('error', 'Please select the final review result.', { toastOnly: true });
                return;
            }
            if (!clearanceDecisionInput) {
                setStatus('error', 'Please select the clearance decision.');
                return;
            }

            const hasFindings = findingsStatusInput.value === 'With Findings';
            const isPendingDecision = clearanceDecisionInput.value === 'pending';
            const hasMedicalCondition = Boolean(medicalConditionCheckbox?.checked);
            const referralRequired = hasFindings && !isFacultyRecord && Boolean(referralRequiredCheckbox?.checked);
            const hasIncompleteRequirements = Boolean(incompleteRequirementsCheckbox?.checked);
            const needsPhysicianEvaluation = Boolean(physicianEvaluationCheckbox?.checked);
            const needsFurtherEvaluation = Boolean(furtherEvaluationCheckbox?.checked);
            const needsHealthFormCorrection = Boolean(healthFormCorrectionCheckbox?.checked);
            const hasOtherPendingReason = Boolean(otherPendingReasonCheckbox?.checked);
            const selectedResubmissionDocs = Array.from(document.querySelectorAll('input[name="resubmission_required_documents[]"]:checked'))
                .map(function (input) { return input.value; });

            if (isPendingDecision && !hasIncompleteRequirements && !needsPhysicianEvaluation && !needsFurtherEvaluation && !needsHealthFormCorrection && !hasOtherPendingReason) {
                setStatus('error', 'Please select at least one pending reason.');
                return;
            }

            if (hasFindings && hasMedicalCondition && (!medicalConditionInput?.value.trim())) {
                setStatus('error', 'Please enter the medical condition.');
                return;
            }

            if (referralRequired && !referralToInput?.value.trim()) {
                setStatus('error', 'Please enter the referral destination.', { toastOnly: true });
                referralToInput?.focus();
                return;
            }

            if (isPendingDecision && hasIncompleteRequirements && selectedResubmissionDocs.length === 0) {
                setStatus('error', 'Please select at least one document for resubmission.');
                return;
            }

            if (isPendingDecision && hasOtherPendingReason && (!otherPendingReasonInput?.value.trim())) {
                setStatus('error', 'Please enter the other pending reason.');
                return;
            }

            if ([vitalHeightInput, vitalWeightInput, vitalBloodPressureInput, vitalPulseRateInput, vitalRespiratoryRateInput, vitalTemperatureInput].some((input) => !vitalValue(input))) {
                setStatus('error', isFacultyRecord
                    ? 'Please complete the faculty physical examination vital signs.'
                    : 'Please complete the height, weight, blood pressure, pulse rate, respiratory rate, and temperature fields.',
                    { toastOnly: true });
                return;
            }

            const heightValue = parseHeightFeet(vitalHeightInput.value);
            if (heightValue === null || heightValue < 1 || heightValue > 10) {
                setStatus('error', 'Height must use feet and inches, e.g., 5\'6".');
                return;
            }

            if (!isFacultyRecord && !covidPositiveInput) {
                setStatus('error', 'Please select if the student is COVID Positive.');
                return;
            }

            if (!isFacultyRecord && covidPositiveInput.value === 'Yes' && !covidPositiveDateInput?.value) {
                setStatus('error', 'Please enter the COVID Positive date.');
                return;
            }

            const approvalData = {
                reference_number: currentLookupRef,
                lookup_scope: isClinicLookupMode() ? 'employee_local' : 'default',
                findings_status: findingsStatusInput.value,
                clearance_decision: clearanceDecisionInput.value,
                height: vitalValue(vitalHeightInput),
                weight: vitalValue(vitalWeightInput),
                blood_pressure: vitalValue(vitalBloodPressureInput),
                pulse_rate: vitalValue(vitalPulseRateInput),
                respiratory_rate: vitalValue(vitalRespiratoryRateInput),
                temperature: vitalValue(vitalTemperatureInput),
                covid_positive: isFacultyRecord ? '' : covidPositiveInput.value,
                covid_positive_date: !isFacultyRecord && covidPositiveInput.value === 'Yes' ? covidPositiveDateInput.value : '',
                referral_required: referralRequired,
                referral_to: referralRequired ? referralToInput.value.trim() : '',
                referral_notes: referralRequired ? (referralNotesInput?.value.trim() || '') : '',
                med_assessment_remarks: hasFindings
                    ? (findingRemarksInput?.value.trim() || '')
                    : (normalRemarksInput?.value.trim() || '')
            };

            try { Object.assign(approvalData, window.ReviewMedicalClearance?.collect(clearanceDecisionInput.value === 'approve') || {}); }
            catch (error) { setStatus('error', error.message); return; }

            if (isClinicLookupMode()) {
                const checkedValues = (name) => Array.from(document.querySelectorAll(`input[name="${name}"]:checked`))
                    .map(input => input.value);
                const checkedValue = (name) => document.querySelector(`input[name="${name}"]:checked`)?.value || '';
                const fieldValue = (name) => document.querySelector(`[name="${name}"]`)?.value?.trim() || '';

                Object.assign(approvalData, {
                    employee_exam_distress: checkedValue('employee_exam_distress'),
                    employee_exam_height: fieldValue('employee_exam_height') || vitalValue(vitalHeightInput),
                    employee_exam_weight: fieldValue('employee_exam_weight') || vitalValue(vitalWeightInput),
                    employee_exam_bmi: fieldValue('employee_exam_bmi'),
                    employee_exam_bp: fieldValue('employee_exam_bp') || vitalValue(vitalBloodPressureInput),
                    employee_exam_hr: fieldValue('employee_exam_hr') || vitalValue(vitalPulseRateInput),
                    employee_exam_rr: fieldValue('employee_exam_rr') || vitalValue(vitalRespiratoryRateInput),
                    employee_exam_temperature: fieldValue('employee_exam_temperature') || vitalValue(vitalTemperatureInput),
                    employee_exam_head: checkedValues('employee_exam_head[]'),
                    employee_exam_eyes: checkedValues('employee_exam_eyes[]'),
                    employee_exam_ears: checkedValues('employee_exam_ears[]'),
                    employee_exam_throat: checkedValues('employee_exam_throat[]'),
                    employee_exam_chest_lungs: checkedValue('employee_exam_chest_lungs'),
                    employee_exam_chest_xray: checkedValue('employee_exam_chest_xray'),
                    employee_exam_breast: checkedValues('employee_exam_breast[]'),
                    employee_exam_heart_murmur: checkedValue('employee_exam_heart_murmur'),
                    employee_exam_heart_rhythm: checkedValue('employee_exam_heart_rhythm'),
                    employee_exam_abdomen: checkedValues('employee_exam_abdomen[]'),
                    employee_exam_last_menstruation: fieldValue('employee_exam_last_menstruation'),
                    employee_exam_extremities: checkedValues('employee_exam_extremities[]'),
                    employee_exam_vertebral_column: checkedValue('employee_exam_vertebral_column'),
                    employee_exam_skin: checkedValues('employee_exam_skin[]'),
                    employee_exam_scars: checkedValue('employee_exam_scars'),
                    employee_exam_working_impression: fieldValue('employee_exam_working_impression'),
                    employee_exam_fit: fieldValue('employee_exam_fit'),
                    employee_exam_fit_other: fieldValue('employee_exam_fit_other'),
                    employee_exam_for_work_up: fieldValue('employee_exam_for_work_up'),
                    employee_exam_referred_to: checkedValues('employee_exam_referred_to[]'),
                    employee_exam_referred_to_others: fieldValue('employee_exam_referred_to_others'),
                    employee_exam_follow_up_on: fieldValue('employee_exam_follow_up_on')
                });
            }

            if (hasFindings || isPendingDecision) {
                approvalData.has_medical_condition = hasMedicalCondition;
                approvalData.incomplete_requirements = isPendingDecision && hasIncompleteRequirements;
                approvalData.resubmission_required_documents = isPendingDecision && hasIncompleteRequirements ? selectedResubmissionDocs : [];
                approvalData.needs_physician_evaluation = isPendingDecision && needsPhysicianEvaluation;
                approvalData.needs_further_evaluation = isPendingDecision && needsFurtherEvaluation;
                approvalData.needs_health_form_correction = isPendingDecision && needsHealthFormCorrection;
                approvalData.other_pending_reason = isPendingDecision && hasOtherPendingReason ? otherPendingReasonInput.value.trim() : '';
                approvalData.medical_condition = hasMedicalCondition ? medicalConditionInput.value.trim() : '';
                approvalData.condition_remarks = isPendingDecision ? (conditionRemarksInput?.value.trim() || '') : '';
            } else {
                approvalData.condition_remarks = '';
            }

            if (repeatClearanceReview) approvalData.repeat_clearance_review = true;
            openFinalReviewConfirmModal(approvalData, isPendingDecision);
        }

        function submitFinalReviewApproval(approvalData, isPendingDecision) {
            if (repeatClearanceReview && approvalData.repeat_clearance_review) return submitRepeatMedicalClearance(true);
            setFinalReviewConfirmLoading(true);
            const isFacultyApproval = ['employee_local', 'clinic_local'].includes(String(approvalData?.lookup_scope || '').toLowerCase());
            setStatus('info', isPendingDecision
                ? 'Saving pending compliance...'
                : (isFacultyApproval ? 'Approving faculty/employee record...' : 'Approving applicant...'));

            fetch("{{ route('admin.walkin.approve_applicant') }}", {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify(approvalData)
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    finalReviewConfirmOverlay?.classList.remove('is-open');
                    finalReviewConfirmOverlay?.setAttribute('aria-hidden', 'true');
                    pendingFinalReviewApprovalData = null;
                    setFinalReviewConfirmLoading(false);
                    setStatus('', '');
                    if (isFinalReviewWorkflow()) {
                        clearLocalApplicantFinalReviewDraft(currentLookupRef);
                    }
                    const evaluationPrompt = !isPendingDecision
                        && data.evaluation_source_type
                        && data.evaluation_source_id
                        ? {
                            sourceType: data.evaluation_source_type,
                            sourceId: data.evaluation_source_id,
                            subject: isFacultyApproval ? 'Employee' : 'Applicant'
                        }
                        : null;

                    if (!evaluationPrompt || isFacultyApproval) {
                        window.showAdminToast?.('success', data.message || (isFacultyApproval
                            ? 'Employee record approved successfully.'
                            : 'Applicant decision saved successfully.'));
                    }

                    showClinicSuccessOverlay(approvalOverlay, {
                        title: isPendingDecision ? 'Marked Pending' : (data.medical_clearance_url ? 'Medical Clearance Issued' : 'Approved!'),
                        medicalClearanceUrl: data.medical_clearance_url,
                        message: isPendingDecision
                            ? (isFacultyApproval
                                ? 'The faculty/employee record has been moved to pending compliance for follow-up.'
                                : 'The applicant has been moved to pending compliance for follow-up.')
                            : (evaluationPrompt
                                ? `The ${isFacultyApproval ? 'employee' : 'applicant'} was approved. Would you like to send a service evaluation form?`
                                : (isFacultyApproval
                                    ? 'The faculty/employee record has been approved successfully.'
                                    : 'The applicant has been approved successfully.')),
                        evaluationPrompt,
                        persistent: Boolean(evaluationPrompt || data.medical_clearance_url),
                        duration: 3000,
                        onDone: () => {
                            if (isFinalReviewWorkflow()) {
                                refreshFinalReviewApplicants()
                                    .finally(showFinalReviewList);
                                return;
                            }
                            if (data.redirect_url) {
                                window.setTimeout(() => {
                                    window.location.href = data.redirect_url;
                                }, evaluationPrompt ? 5100 : 2000);
                                return;
                            }
                            closeApplicantsModal();
                            isApprovalMode = false;
                            resetLookupButtonToFind();
                            resetLookupState();
                            if (refInput) refInput.value = '';
                        }
                    });
                } else {
                    finalReviewConfirmOverlay?.classList.remove('is-open');
                    finalReviewConfirmOverlay?.setAttribute('aria-hidden', 'true');
                    pendingFinalReviewApprovalData = null;
                    setFinalReviewConfirmLoading(false);
                    if (data.code === 'health_form_not_completed') {
                        showFinalReviewErrorModal(data.message, {
                            title: 'Result Found',
                            name: currentLookupName || currentLookupRef,
                            variant: 'health_form_missing',
                            returnToFinalReviewList: true
                        });
                    } else {
                        setStatus('error', data.message || 'Failed to save applicant decision.');
                    }
                }
            })
            .catch(() => {
                finalReviewConfirmOverlay?.classList.remove('is-open');
                finalReviewConfirmOverlay?.setAttribute('aria-hidden', 'true');
                pendingFinalReviewApprovalData = null;
                setFinalReviewConfirmLoading(false);
                setStatus('error', isFacultyApproval
                    ? 'Unable to save the faculty/employee decision right now. Please try again.'
                    : 'Unable to save the applicant decision right now. Please try again.');
            });
        }

        function collectReviewDraftData(lookupScope) {
            const draft = {
                reference_number: currentLookupRef,
                lookup_scope: lookupScope
            };
            const clearanceDraft = window.ReviewMedicalClearance?.exportDraft();
            if (clearanceDraft) draft.medical_clearance = clearanceDraft;
            if (repeatClearanceReview) draft.medical_clearance_review = {
                submission_id: repeatClearanceReview.options.submission_id,
                category: repeatClearanceReview.category
            };

            document.querySelectorAll('#applicantRefModal [name]').forEach(function (field) {
                if (field.type === 'file') return;
                const name = field.name;
                const key = name.endsWith('[]') ? name.slice(0, -2) : name;
                if (field.type === 'checkbox' || field.type === 'radio') {
                    if (name.endsWith('[]')) {
                        if (!Array.isArray(draft[key])) draft[key] = [];
                        if (field.checked) draft[key].push(field.value);
                    } else if (field.type === 'checkbox') {
                        if (!Object.prototype.hasOwnProperty.call(draft, key)) draft[key] = false;
                        if (field.checked) draft[key] = field.value;
                    } else {
                        if (!Object.prototype.hasOwnProperty.call(draft, key)) draft[key] = '';
                        if (field.checked) draft[key] = field.value;
                    }
                    return;
                }
                draft[key] = field.value;
            });

            return draft;
        }

        function collectEmployeeDraftData() {
            return collectReviewDraftData('employee_local');
        }

        function collectApplicantFinalReviewDraftData() {
            return collectReviewDraftData('final_review');
        }

        function cacheCurrentEmployeeDraft() {
            if (!isClinicLookupMode() || !currentLookupRef) return;
            if (currentRecordType === 'student') return;
            try {
                localStorage.setItem(employeeDraftStorageKey(currentLookupRef), JSON.stringify(collectEmployeeDraftData()));
            } catch (error) {
                // Local backup is best effort; the server Draft action remains available.
            }
        }

        function cacheCurrentApplicantFinalReviewDraft() {
            if (!isFinalReviewWorkflow() || !currentLookupRef) return;
            if (currentRecordType === 'student') return;
            try {
                localStorage.setItem(
                    applicantFinalReviewDraftStorageKey(currentLookupRef),
                    JSON.stringify(collectApplicantFinalReviewDraftData())
                );
            } catch (error) {
                // Local backup is best effort; the server Draft action remains available.
            }
        }

        function saveStudentAssessmentDraft() {
            if (!currentLookupRef || !isClinicLookupMode() || currentRecordType !== 'student') return;
            setStatus('info', 'Saving student assessment draft...');
            if (reviewDraftBtn) reviewDraftBtn.disabled = true;
            if (repeatClearanceReview) setFinalReviewConfirmLoading(true);

            fetch(studentAssessmentDraftUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify(collectReviewDraftData('student_local'))
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    setFinalReviewConfirmLoading(false);
                    closeFinalReviewConfirmModal();
                    setStatus('success', data.message || 'Student assessment draft saved successfully.');
                    closeApplicantsModal();
                    return;
                }
                setStatus('error', data.message || 'Unable to save student assessment draft.');
            })
            .catch(() => setStatus('error', 'Unable to save student assessment draft right now.'))
            .finally(() => { if (reviewDraftBtn) reviewDraftBtn.disabled = false; setFinalReviewConfirmLoading(false); });
        }

        function saveEmployeeDraft() {
            if (!currentLookupRef || !isClinicLookupMode()) {
                setStatus('error', 'Open an employee record before saving a draft.');
                return;
            }

            setStatus('info', 'Saving employee draft...');
            if (reviewDraftBtn) reviewDraftBtn.disabled = true;
            if (repeatClearanceReview) setFinalReviewConfirmLoading(true);
            cacheCurrentEmployeeDraft();

            fetch("{{ route('admin.walkin.employee_draft') }}", {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify(collectEmployeeDraftData())
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    setFinalReviewConfirmLoading(false);
                    closeFinalReviewConfirmModal();
                    setStatus('success', data.message || 'Employee draft saved successfully.');
                    closeApplicantsModal();
                    return;
                }

                setStatus('error', data.message || 'Unable to save employee draft.');
            })
            .catch(() => setStatus('error', 'Unable to save employee draft right now.'))
            .finally(() => { if (reviewDraftBtn) reviewDraftBtn.disabled = false; setFinalReviewConfirmLoading(false); });
        }

        function saveApplicantFinalReviewDraft() {
            if (!currentLookupRef || !isFinalReviewWorkflow()) {
                setStatus('error', 'Open an applicant in Final Review before saving a draft.');
                return;
            }

            setStatus('info', 'Saving applicant final review draft...');
            if (reviewDraftBtn) reviewDraftBtn.disabled = true;
            cacheCurrentApplicantFinalReviewDraft();

            fetch(applicantFinalReviewDraftUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify(collectApplicantFinalReviewDraftData())
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    setStatus('success', data.message || 'Applicant final review draft saved successfully.');
                    closeApplicantsModal();
                    return;
                }

                setStatus('error', data.message || 'Unable to save applicant final review draft.');
            })
            .catch(() => setStatus('error', 'Unable to save applicant final review draft right now.'))
            .finally(() => { if (reviewDraftBtn) reviewDraftBtn.disabled = false; });
        }

        reviewDraftBtn?.addEventListener('click', function () {
            if (isCertificatePreparationMode()) {
                const context = window.ReviewMedicalClearance?.preparationContext();
                if (!context) { setStatus('error', 'Open a pending medical certificate request before saving a draft.'); return; }
                reviewDraftBtn.disabled = true;
                setStatus('info', 'Saving medical certificate assessment draft...');
                const draft = collectReviewDraftData(currentRecordType === 'student' ? 'student_local' : 'employee_local');
                draft.certificate_preparation_submission_id = context.submission_id;
                fetch(context.draft_url, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify(draft)
                }).then(async response => {
                    const result = await response.json();
                    if (!response.ok || !result.success) throw new Error(result.message || 'Unable to save assessment draft.');
                    closeApplicantsModal();
                    setStatus('success', result.message);
                }).catch(error => setStatus('error', error.message))
                    .finally(() => { reviewDraftBtn.disabled = false; });
                return;
            }
            if (isClinicLookupMode() && currentRecordType === 'student') {
                saveStudentAssessmentDraft();
                return;
            }
            if (isFinalReviewWorkflow()) {
                saveApplicantFinalReviewDraft();
                return;
            }

            saveEmployeeDraft();
        });

        document.querySelectorAll('#applicantRefModal [name]').forEach(function (field) {
            field.addEventListener('input', function () {
                cacheCurrentEmployeeDraft();
                cacheCurrentApplicantFinalReviewDraft();
            });
            field.addEventListener('change', function () {
                cacheCurrentEmployeeDraft();
                cacheCurrentApplicantFinalReviewDraft();
            });
        });

        const findingsInputs = document.querySelectorAll('input[name="applicant_findings_status"]');
        const clearanceDecisionInputs = document.querySelectorAll('input[name="applicant_clearance_decision"]');
        const pendingReasonInputs = document.querySelectorAll('#applicantHasMedicalCondition, #applicantReferralRequired, #applicantIncompleteRequirements, #applicantNeedsPhysicianEvaluation, #applicantNeedsFurtherEvaluation, #applicantNeedsHealthFormCorrection, #applicantOtherPendingReason');
        const medicalConditionFields = document.getElementById('applicantConditionFields');
            const clearanceDecisionFields = document.getElementById('applicantClearanceDecisionFields');
            const pendingDecisionFields = document.getElementById('applicantPendingDecisionFields');
            const normalRemarksFields = document.getElementById('applicantNormalRemarksFields');
            const findingRemarksField = document.getElementById('applicantFindingRemarksField');
            const medicalConditionField = document.getElementById('applicantMedicalConditionField');
            const referralOption = document.getElementById('applicantReferralOption');
            const referralFields = document.getElementById('applicantReferralFields');
            const otherPendingReasonField = document.getElementById('applicantOtherPendingReasonField');
            const resubmissionDocsField = document.getElementById('applicantResubmissionDocsField');
            const covidPositiveInputs = document.querySelectorAll('input[name="applicant_covid_positive"]');
        const covidPositiveDateField = document.getElementById('applicantCovidDateField');
        const covidPositiveDateInput = document.getElementById('applicantCovidPositiveDate');

        function syncCovidPositiveFields() {
            const selectedCovidValue = document.querySelector('input[name="applicant_covid_positive"]:checked')?.value || '';
            const isPositive = selectedCovidValue === 'Yes';
            const shouldRequireCovidDate = isPositive && !isStudentLookupResult();

            if (covidPositiveDateField) {
                covidPositiveDateField.classList.toggle('walkin-initially-hidden', !isPositive);
                covidPositiveDateField.style.display = isPositive ? 'flex' : 'none';
            }
            if (covidPositiveDateInput) {
                covidPositiveDateInput.required = shouldRequireCovidDate;
                covidPositiveDateInput.disabled = !isPositive;
                if (!isPositive) {
                    covidPositiveDateInput.value = '';
                }
            }

            // Sync COVID positive selection to consultation form
            if (selectedCovidValue) {
                const consultationCovidField = document.querySelector('input[name="covid_status"][value="' + selectedCovidValue + '"]');
                if (consultationCovidField) {
                    consultationCovidField.checked = true;
                    consultationCovidField.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }

            validateCovidDate();
            updateVitalIndicators();
        }

        function validateVitals() {
            const heightInput = document.getElementById('applicantHeight');
            const weightInput = document.getElementById('applicantWeight');
            const bpInput = document.getElementById('applicantBloodPressure');
            const prInput = document.getElementById('applicantPulseRate');
            const rrInput = document.getElementById('applicantRespiratoryRate');
            const tempInput = document.getElementById('applicantTemperature');
            const heightError = document.getElementById('heightError');
            const weightError = document.getElementById('weightError');
            const bpError = document.getElementById('bpError');
            const prError = document.getElementById('prError');
            const rrError = document.getElementById('rrError');
            const tempError = document.getElementById('tempError');

            // Validate Height
            if (heightInput) {
                const heightValue = parseHeightFeet(heightInput.value);
                if (heightInput.value && (heightValue === null || heightValue < 1 || heightValue > 10)) {
                    if (heightError) heightError.style.display = 'block';
                } else {
                    if (heightError) heightError.style.display = 'none';
                }
            }

            // Validate Weight
            if (weightInput) {
                const weightValue = parseFloat(weightInput.value);
                if (weightInput.value && (weightValue < 1 || weightValue > 1100)) {
                    if (weightError) weightError.style.display = 'block';
                } else {
                    if (weightError) weightError.style.display = 'none';
                }
            }

            // Validate Blood Pressure
            if (bpInput) {
                const bpValue = bpInput.value.trim();
                const bpRegex = /^\d{2,3}\s*\/\s*\d{2,3}$/;
                if (bpValue && !bpRegex.test(bpValue)) {
                    if (bpError) bpError.style.display = 'block';
                } else {
                    if (bpError) bpError.style.display = 'none';
                }
            }

            // Validate Pulse Rate
            if (prInput) {
                const prValue = prInput.value;
                if (prValue && (prValue < 1 || prValue > 300)) {
                    if (prError) prError.style.display = 'block';
                } else {
                    if (prError) prError.style.display = 'none';
                }
            }

            // Validate Respiratory Rate
            if (rrInput) {
                const rrValue = rrInput.value;
                if (rrValue && (rrValue < 1 || rrValue > 120)) {
                    if (rrError) rrError.style.display = 'block';
                } else {
                    if (rrError) rrError.style.display = 'none';
                }
            }

            // Validate Temperature
            if (tempInput) {
                const tempValue = tempInput.value;
                if (tempValue && (tempValue < 30 || tempValue > 45)) {
                    if (tempError) tempError.style.display = 'block';
                } else {
                    if (tempError) tempError.style.display = 'none';
                }
            }

            updateVitalIndicators();
        }

        function validateCovidDate() {
            const covidDateInput = document.getElementById('applicantCovidPositiveDate');
            const covidDateError = document.getElementById('covidDateError');

            if (covidDateInput && covidDateInput.value) {
                const selectedDate = new Date(covidDateInput.value);
                const today = new Date();
                today.setHours(0, 0, 0, 0);

                if (selectedDate > today) {
                    if (covidDateError) covidDateError.style.display = 'block';
                    covidDateInput.value = '';
                } else {
                    if (covidDateError) covidDateError.style.display = 'none';
                }
            }
        }

        function restrictCovidDateInput() {
            const covidDateInput = document.getElementById('applicantCovidPositiveDate');
            if (covidDateInput) {
                const today = new Date().toISOString().split('T')[0];
                covidDateInput.max = today;
            }
        }

        function mirrorAssessmentRemarks(sourceId) {
            const source = document.getElementById(sourceId);
            if (!source) return;

            const value = String(source.value || '');

            ['applicantNormalRemarks', 'applicantFindingRemarks', 'applicantConditionRemarks'].forEach(function (id) {
                const field = document.getElementById(id);
                if (!field || field === source) return;
                field.value = value;
            });
        }

        function carryAssessmentRemarksForCurrentChoice() {
            const selectedFinding = document.querySelector('input[name="applicant_findings_status"]:checked')?.value || '';
            const selectedDecision = document.querySelector('input[name="applicant_clearance_decision"]:checked')?.value || '';
            const normalRemarks = document.getElementById('applicantNormalRemarks');
            const findingRemarks = document.getElementById('applicantFindingRemarks');
            const pendingRemarks = document.getElementById('applicantConditionRemarks');

            if (selectedFinding === 'With Findings' && findingRemarks && String(findingRemarks.value || '').trim() === '') {
                findingRemarks.value = normalRemarks?.value || pendingRemarks?.value || '';
            }
            if (selectedFinding === 'No Findings / Normal' && normalRemarks && String(normalRemarks.value || '').trim() === '') {
                normalRemarks.value = findingRemarks?.value || pendingRemarks?.value || '';
            }
            if (selectedDecision === 'pending' && pendingRemarks && String(pendingRemarks.value || '').trim() === '') {
                pendingRemarks.value = findingRemarks?.value || normalRemarks?.value || '';
            }
        }

        function syncFindingsReviewFields() {
            const selectedFinding = document.querySelector('input[name="applicant_findings_status"]:checked')?.value || '';
            let selectedDecision = document.querySelector('input[name="applicant_clearance_decision"]:checked')?.value || '';
            const hasFindings = selectedFinding === 'With Findings';
            const hasNormalResult = selectedFinding === 'No Findings / Normal';
            const hasReviewResult = hasFindings || hasNormalResult;
            const isFacultyRecord = isEmployeeAssessmentRecord();
            if (hasReviewResult && !selectedDecision && !isCertificatePreparationMode()) {
                const approveDecision = document.querySelector('input[name="applicant_clearance_decision"][value="approve"]');
                if (approveDecision) {
                    approveDecision.checked = true;
                    selectedDecision = 'approve';
                }
            }
            const isPendingDecision = selectedDecision === 'pending';
            const hasMedicalCondition = Boolean(document.getElementById('applicantHasMedicalCondition')?.checked);
            const referralToggle = document.getElementById('applicantReferralRequired');
            const referralRequired = !isFacultyRecord && Boolean(referralToggle?.checked);
            const hasIncompleteRequirements = Boolean(document.getElementById('applicantIncompleteRequirements')?.checked);
            const hasOtherPendingReason = Boolean(document.getElementById('applicantOtherPendingReason')?.checked);
            carryAssessmentRemarksForCurrentChoice();

            if (clearanceDecisionFields) {
                clearanceDecisionFields.style.display = hasReviewResult && !isCertificatePreparationMode() ? 'block' : 'none';
            }
            if (medicalConditionFields) {
                medicalConditionFields.style.display = hasFindings ? 'flex' : 'none';
            }
            if (pendingDecisionFields) {
                pendingDecisionFields.style.display = isPendingDecision ? 'flex' : 'none';
            }
            if (normalRemarksFields) {
                normalRemarksFields.style.display = hasNormalResult && !isPendingDecision ? 'flex' : 'none';
            }
            if (findingRemarksField) {
                findingRemarksField.style.display = hasFindings && !isPendingDecision ? 'flex' : 'none';
            }
            if (medicalConditionField) {
                medicalConditionField.style.display = hasFindings && hasMedicalCondition ? 'flex' : 'none';
            }
            if (referralOption) {
                referralOption.style.display = isFacultyRecord ? 'none' : '';
            }
            if (referralFields) {
                referralFields.style.display = !isFacultyRecord && hasFindings && referralRequired ? 'flex' : 'none';
            }
            const referralToInput = document.getElementById('applicantReferralTo');
            if (referralToInput) {
                referralToInput.required = !isFacultyRecord && hasFindings && referralRequired;
                if (isFacultyRecord || !hasFindings || !referralRequired) referralToInput.value = '';
            }
            const referralNotesInput = document.getElementById('applicantReferralNotes');
            if (referralNotesInput && (isFacultyRecord || !hasFindings || !referralRequired)) {
                referralNotesInput.value = '';
            }
            if (otherPendingReasonField) {
                otherPendingReasonField.style.display = isPendingDecision && hasOtherPendingReason ? 'flex' : 'none';
            }
            if (resubmissionDocsField) {
                resubmissionDocsField.style.display = isPendingDecision && hasIncompleteRequirements ? 'flex' : 'none';
            }

            if (isFacultyRecord && referralToggle) referralToggle.checked = false;
            if (!hasFindings) {
                const conditionInput = document.getElementById('applicantMedicalCondition');
                if (conditionInput) conditionInput.value = '';
                const conditionToggle = document.getElementById('applicantHasMedicalCondition');
                if (conditionToggle) conditionToggle.checked = false;
                if (referralToggle) referralToggle.checked = false;
            } else {
                if (!hasMedicalCondition) {
                    const conditionInput = document.getElementById('applicantMedicalCondition');
                    if (conditionInput) conditionInput.value = '';
                }
            }
            if (!isPendingDecision) {
                ['applicantIncompleteRequirements', 'applicantNeedsPhysicianEvaluation', 'applicantNeedsFurtherEvaluation', 'applicantNeedsHealthFormCorrection', 'applicantOtherPendingReason'].forEach(function (id) {
                    const input = document.getElementById(id);
                    if (input) input.checked = false;
                });
                const otherPendingReason = document.getElementById('applicantOtherPendingReasonText');
                if (otherPendingReason) otherPendingReason.value = '';
                document.querySelectorAll('input[name="resubmission_required_documents[]"]').forEach(function (input) {
                    input.checked = false;
                });
            } else {
                if (!hasOtherPendingReason) {
                    const otherPendingReason = document.getElementById('applicantOtherPendingReasonText');
                    if (otherPendingReason) otherPendingReason.value = '';
                }
                if (!hasIncompleteRequirements) {
                    document.querySelectorAll('input[name="resubmission_required_documents[]"]').forEach(function (input) {
                        input.checked = false;
                    });
                }
            }

            if (findBtn && isApprovalMode) {
                findBtn.textContent = isPendingDecision ? 'Pending' : 'Approve';
            }
        }

        findingsInputs.forEach(function (input) {
            input.addEventListener('change', syncFindingsReviewFields);
        });
        clearanceDecisionInputs.forEach(function (input) {
            input.addEventListener('change', syncFindingsReviewFields);
        });
        pendingReasonInputs.forEach(function (input) {
            input.addEventListener('change', syncFindingsReviewFields);
        });
        ['applicantNormalRemarks', 'applicantFindingRemarks', 'applicantConditionRemarks'].forEach(function (id) {
            const field = document.getElementById(id);
            if (field) {
                field.addEventListener('input', function () {
                    mirrorAssessmentRemarks(id);
                });
            }
        });
        covidPositiveInputs.forEach(function (input) {
            input.addEventListener('change', syncCovidPositiveFields);
        });

        const finalReviewPhysicalPanel = document.querySelector('#applicantRefModal .employee-physical-assessment-panel');
        if (finalReviewPhysicalPanel) {
            finalReviewPhysicalPanel.addEventListener('dblclick', function () {
                if ((!isFinalReviewWorkflow() && !repeatClearanceReview) || !canApproveFinalReview) return;
                setFinalReviewPhysicalReadonly(false);
                setStatus('info', 'Physical assessment fields are now editable.');
            });
        }

        // Add event listeners for vital signs validation
        const vitalInputs = document.querySelectorAll('.vital-input');
        vitalInputs.forEach(function (input) {
            if (input.id === 'applicantBloodPressure') {
                input.addEventListener('input', function () {
                    formatBloodPressureInput(input);
                    validateVitals();
                });
            }
            input.addEventListener('input', validateVitals);
            input.addEventListener('blur', validateVitals);
        });

        document.querySelectorAll('[name="employee_exam_height"], [name="employee_exam_weight"]').forEach(function (input) {
            input.addEventListener('input', updateEmployeeBmi);
            input.addEventListener('blur', updateEmployeeBmi);
        });

        document.querySelectorAll('[name="employee_exam_bp"], [name="employee_exam_hr"], [name="employee_exam_rr"], [name="employee_exam_temperature"]').forEach(function (input) {
            input.addEventListener('input', updateEmployeeExamValidation);
            input.addEventListener('blur', updateEmployeeExamValidation);
        });

        const employeeExamFit = document.getElementById('employeeExamFit');
        const employeeExamFitOtherWrap = document.getElementById('employeeExamFitOtherWrap');
        const syncEmployeeExamFitOther = function () {
            const showOther = employeeExamFit?.value === 'Others';
            if (employeeExamFitOtherWrap) employeeExamFitOtherWrap.style.display = showOther ? 'inline-flex' : 'none';
        };
        employeeExamFit?.addEventListener('change', syncEmployeeExamFitOther);
        syncEmployeeExamFitOther();

        // Add event listener for COVID positive date validation
        const covidDateInput = document.getElementById('applicantCovidPositiveDate');
        if (covidDateInput) {
            covidDateInput.addEventListener('change', validateCovidDate);
            covidDateInput.addEventListener('blur', validateCovidDate);
        }

        syncCovidPositiveFields();
        updateEmployeeBmi();
        restrictCovidDateInput();
        if (applicantModalBody) {
            applicantModalBody.addEventListener('scroll', syncFinalReviewToolbarState, { passive: true });
        }

        function showApplicantReferenceEntry(workflow) {
            applyLookupMode('applicant');
            resetLookupState();
            setApplicantWorkflow(workflow);
            if (workflowChoices) workflowChoices.style.display = 'none';
            if (finalReviewList) finalReviewList.classList.remove('is-visible');
            if (employeeDraftList) employeeDraftList.classList.remove('is-visible');
            if (modalShell) modalShell.classList.remove('is-employee-drafts-workflow');
            if (showEntryBtn) showEntryBtn.style.display = 'none';
            if (refInput) refInput.value = '';
            setEntryMode(true);
        }

        function formatEmployeeDraftDate(value) {
            if (!value) return 'Not available';

            try {
                return new Intl.DateTimeFormat(undefined, {
                    month: 'short',
                    day: '2-digit',
                    year: 'numeric',
                    hour: 'numeric',
                    minute: '2-digit'
                }).format(new Date(value));
            } catch (error) {
                return 'Not available';
            }
        }

        function buildEmployeeDraftCard(draft) {
            const article = document.createElement('article');
            article.className = 'applicant-final-review-card employee-draft-card';
            article.setAttribute('data-employee-draft-row', '');
            article.setAttribute('data-search', draft.search || '');

            const personBlock = document.createElement('div');
            personBlock.className = 'applicant-final-review-person';

            const avatar = document.createElement('span');
            avatar.className = 'applicant-final-review-avatar';
            const initials = getApplicantInitials(draft.name || 'Employee');
            if (draft.photo_url) {
                const photo = document.createElement('img');
                photo.src = draft.photo_url;
                photo.alt = `${draft.name || 'Employee'} 2x2 photo`;
                photo.addEventListener('error', function () {
                    avatar.textContent = initials;
                }, { once: true });
                avatar.appendChild(photo);
            } else {
                avatar.textContent = initials;
            }

            const personText = document.createElement('div');
            const personLabel = document.createElement('small');
            personLabel.textContent = draft.record_type || 'Faculty';
            const personName = document.createElement('strong');
            personName.textContent = draft.name || 'Employee';
            const personEmail = document.createElement('span');
            personEmail.textContent = draft.email || 'Local employee record';
            personText.append(personLabel, personName, personEmail);
            personBlock.append(avatar, personText);

            const detailsBlock = document.createElement('div');
            const detailsLabel = document.createElement('small');
            detailsLabel.textContent = 'ID Number';
            const detailsValue = document.createElement('strong');
            detailsValue.className = 'employee-draft-id';
            detailsValue.textContent = draft.employee_number || 'N/A';
            const detailsMeta = document.createElement('span');
            const draftDescription = draft.draft_kind === 'certificate_preparation'
                ? 'Medical Certificate Request'
                : (draft.health_form_category || 'Employee Health Form');
            detailsMeta.textContent = `${draftDescription} - ${formatEmployeeDraftDate(draft.saved_at)}`;
            detailsBlock.append(detailsLabel, detailsValue, detailsMeta);

            const resumeButton = document.createElement('button');
            resumeButton.type = 'button';
            resumeButton.className = 'applicant-final-review-btn employee-draft-resume-btn';
            resumeButton.dataset.employeeDraftReference = draft.employee_number || '';
            resumeButton.dataset.employeeDraftKind = draft.draft_kind || 'health_form_assessment';
            resumeButton.dataset.certificatePreparationSubmissionId = draft.certificate_preparation_submission_id || '';
            const resumeIcon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            resumeIcon.setAttribute('viewBox', '0 0 24 24');
            resumeIcon.setAttribute('aria-hidden', 'true');
            resumeIcon.innerHTML = '<path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />';
            const resumeLabel = document.createElement('span');
            resumeLabel.textContent = 'Resume';
            resumeButton.append(resumeIcon, resumeLabel);

            article.append(personBlock, detailsBlock, resumeButton);
            return article;
        }

        function filterEmployeeDraftRows() {
            if (!employeeDraftRows) return;

            const query = employeeDraftSearch ? employeeDraftSearch.value.trim().toLowerCase() : '';
            const rows = Array.from(employeeDraftRows.querySelectorAll('[data-employee-draft-row]'));
            let matches = 0;

            rows.forEach(function (row) {
                const haystack = row.getAttribute('data-search') || '';
                const isMatch = !query || haystack.includes(query);
                row.style.display = isMatch ? '' : 'none';
                if (isMatch) matches += 1;
            });

            if (employeeDraftEmpty) {
                employeeDraftEmpty.textContent = rows.length && query
                    ? 'No employee draft matches your search.'
                    : 'No employee drafts found.';
                employeeDraftEmpty.classList.toggle('is-visible', rows.length > 0 && matches === 0);
            }
        }

        function renderEmployeeDrafts(drafts) {
            if (!employeeDraftRows) return;

            employeeDraftRows.replaceChildren();
            const items = Array.isArray(drafts) ? drafts : [];
            if (employeeDraftTotalCount) employeeDraftTotalCount.textContent = String(items.length);

            if (!items.length) {
                const emptyState = document.createElement('div');
                emptyState.className = 'applicant-documents-empty';
                emptyState.textContent = 'No employee drafts found.';
                employeeDraftRows.appendChild(emptyState);
                if (employeeDraftEmpty) employeeDraftEmpty.classList.remove('is-visible');
                return;
            }

            items.forEach(function (draft) {
                employeeDraftRows.appendChild(buildEmployeeDraftCard(draft));
            });
            filterEmployeeDraftRows();
        }

        function refreshEmployeeDrafts() {
            if (!employeeDraftsUrl) return Promise.resolve();

            if (employeeDraftRefresh) {
                employeeDraftRefresh.disabled = true;
                employeeDraftRefresh.style.opacity = '0.72';
            }

            return fetch(employeeDraftsUrl, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(response => response.json())
                .then(data => {
                    if (!data.success) {
                        throw new Error(data.message || 'Unable to refresh employee drafts.');
                    }
                    renderEmployeeDrafts(data.drafts || []);
                })
                .catch(error => {
                    console.error(error);
                    window.showAdminToast?.('error', 'Unable to refresh the drafts list. Please try again.');
                    if (employeeDraftEmpty) {
                        employeeDraftEmpty.textContent = 'Unable to refresh the drafts list. Please try again.';
                        employeeDraftEmpty.classList.add('is-visible');
                    }
                })
                .finally(() => {
                    if (employeeDraftRefresh) {
                        employeeDraftRefresh.disabled = false;
                        employeeDraftRefresh.style.opacity = '';
                    }
                });
        }

        function showEmployeeDraftList() {
            if (!isClinicLookupMode()) return;

            resetLookupState();
            applyLookupMode('clinic');
            currentApplicantWorkflow = 'review';
            if (modalShell) modalShell.classList.add('is-employee-drafts-workflow');
            if (defaultPane) defaultPane.style.display = 'flex';
            if (entryPane) entryPane.classList.remove('is-visible');
            if (workflowChoices) workflowChoices.style.display = 'none';
            if (employeeManagementChoices) employeeManagementChoices.style.display = 'none';
            if (showEntryBtn) showEntryBtn.style.display = 'none';
            if (defaultPane?.querySelector('.applicant-ref-copy')) {
                defaultPane.querySelector('.applicant-ref-copy').style.display = 'none';
            }
            if (finalReviewList) finalReviewList.classList.remove('is-visible');
            if (employeeDraftList) employeeDraftList.classList.add('is-visible');
            if (lookupModalTitle) lookupModalTitle.textContent = 'Saved Drafts';
            if (lookupModalSubtitle) lookupModalSubtitle.textContent = 'Resume saved employee, student and dependents health form drafts.';
            if (applicantModalBody) applicantModalBody.scrollTop = 0;
            if (employeeDraftSearch) employeeDraftSearch.value = '';
            refreshEmployeeDrafts().finally(() => employeeDraftSearch?.focus());
        }

        function showEmployeeManagement() {
            if (!isClinicLookupMode()) return;

            resetLookupState();
            applyLookupMode('clinic');
            if (modalShell) modalShell.classList.remove('is-employee-drafts-workflow');
            if (employeeDraftList) employeeDraftList.classList.remove('is-visible');
            if (employeeManagementChoices) employeeManagementChoices.style.display = 'grid';
            if (defaultPane) defaultPane.style.display = 'flex';
            if (applicantModalBody) applicantModalBody.scrollTop = 0;
        }

        function openEmployeeDraftReference(referenceNumber, draftContext = {}) {
            const reference = String(referenceNumber || '').trim();
            if (!reference) return;

            currentLookupMode = 'clinic';
            currentApplicantWorkflow = 'review';
            resetLookupState();
            applyLookupMode('clinic');
            if (refInput) refInput.value = reference;
            setEntryMode(true);
            savedDraftResumeContext = {
                draftKind: draftContext.draftKind || 'health_form_assessment',
                submissionId: draftContext.submissionId || null,
            };
            doLookup(null, true);
        }

        function showFinalReviewList() {
            setApplicantWorkflow('final_review');
            if (modalShell) modalShell.classList.remove('is-final-review-toolbar-stuck');
            if (applicantFileActions) delete applicantFileActions.dataset.stickyOriginTop;
            if (applicantModalBody) applicantModalBody.scrollTop = 0;
            if (defaultPane) defaultPane.style.display = 'flex';
            if (entryPane) entryPane.classList.remove('is-visible');
            if (workflowChoices) workflowChoices.style.display = 'none';
            if (showEntryBtn) showEntryBtn.style.display = 'none';
            const introCopy = defaultPane?.querySelector('.applicant-ref-copy');
            if (introCopy) introCopy.style.display = 'none';
            if (finalReviewList) finalReviewList.classList.add('is-visible');
            if (backToFinalReviewList) backToFinalReviewList.classList.remove('is-visible');
            updateFinalReviewPagination(1);
            if (finalReviewSearch) finalReviewSearch.focus();
        }

        function openFinalReviewReference(referenceNumber) {
            showApplicantReferenceEntry('final_review');
            if (refInput) {
                refInput.value = referenceNumber || '';
            }
            doLookup();
        }

        function markFinalReviewTimeIn(referenceNumber, data = null) {
            if ((!canApproveFinalReview && !canLookupEmployeeRecords && !canReviewFinalSubmission) || !referenceNumber || !finalReviewTimeInUrl) {
                const message = !referenceNumber
                    ? 'The record has no reference number, so its review time cannot be recorded.'
                    : ((!canApproveFinalReview && !canLookupEmployeeRecords && !canReviewFinalSubmission)
                        ? 'You do not have permission to record Final Review Time In.'
                        : 'The Final Review Time In endpoint is unavailable. Refresh the page and try again.');
                setStatus('error', message);
                return Promise.resolve({ok: false, message});
            }

            const employee = data?.review_timing_record_type === 'employee' || data?.health_form_information?.record_type === 'employee' || ['employee', 'dependent'].includes(data?.record_type);
            const profileId = data?.review_timing_profile_id || (employee ? (data?.employee_profile_id || data?.health_form_information?.profile_id) : (data?.health_form_information?.profile_id || data?.health_profile_id));
            const input = {reference_number: referenceNumber};
            if (profileId) { input.profile_id = Number(profileId); input.record_type = employee ? 'employee' : 'student'; }

            return fetch(finalReviewTimeInUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify(input)
            }).then(async function (response) {
                const payload = await response.json().catch(() => null);
                if (response.ok && payload?.success === true) return {ok: true};

                const validationMessage = Object.values(payload?.errors || {}).flat().find((message) => typeof message === 'string' && message.trim());
                let message = '';
                if (response.status === 403) {
                    message = 'You do not have permission to record Final Review Time In.';
                } else if (response.status === 419 || response.redirected) {
                    message = 'Your session may have expired. Refresh the page, reopen Final Review, and try again.';
                } else if (response.status === 404) {
                    message = 'The Health Form record for this reference could not be found. Refresh the record and try again.';
                } else if (response.status === 422) {
                    message = payload?.message || validationMessage || 'This Health Form is not currently eligible for Final Review.';
                } else if (response.status >= 500) {
                    message = 'The server could not save Final Review Time In. Please try again; if it continues, the clinic administrator should check the server log.';
                } else {
                    message = payload?.message || 'The server did not confirm that Final Review Time In was saved.';
                }

                throw new Error(message);
            }).catch(function (error) {
                const message = error instanceof TypeError
                    ? 'Could not reach the server to save Final Review Time In. Check the connection, refresh the page, and reopen the record.'
                    : (error.message || 'Final Review Time In could not be saved.');
                console.warn('Unable to mark final review time-in.', error);
                setStatus('error', message);
                return {ok: false, message};
            });
        }

        function buildFinalReviewCard(applicant) {
            const article = document.createElement('article');
            article.className = 'applicant-final-review-card';
            article.setAttribute('data-final-review-row', '');
            article.setAttribute('data-search', applicant.search || '');

            const applicantBlock = document.createElement('div');
            applicantBlock.className = 'applicant-final-review-person';
            const avatar = document.createElement('span');
            avatar.className = 'applicant-final-review-avatar';
            if (applicant.photo_url) {
                const avatarImg = document.createElement('img');
                avatarImg.src = applicant.photo_url;
                avatarImg.alt = `${applicant.name || 'Applicant'} 2x2 photo`;
                avatarImg.addEventListener('error', function () {
                    avatar.textContent = getApplicantInitials(applicant.name || 'Applicant');
                }, { once: true });
                avatar.appendChild(avatarImg);
            } else {
                avatar.textContent = getApplicantInitials(applicant.name || 'Applicant');
            }
            const applicantText = document.createElement('div');
            const applicantLabel = document.createElement('small');
            applicantLabel.textContent = 'Applicant';
            const applicantName = document.createElement('strong');
            applicantName.textContent = applicant.name || 'Applicant';
            const applicantEmail = document.createElement('span');
            applicantEmail.textContent = applicant.email || 'N/A';
            applicantText.append(applicantLabel, applicantName, applicantEmail);
            applicantBlock.append(avatar, applicantText);

            const referenceBlock = document.createElement('div');
            const referenceLabel = document.createElement('small');
            referenceLabel.textContent = 'Reference Number';
            const referenceValue = document.createElement('strong');
            referenceValue.className = 'applicant-final-review-reference-badge';
            referenceValue.textContent = applicant.reference_number || 'N/A';
            referenceBlock.append(referenceLabel, referenceValue);

            const reviewButton = document.createElement('button');
            reviewButton.type = 'button';
            reviewButton.className = 'applicant-final-review-btn';
            reviewButton.dataset.finalReviewReference = applicant.reference_number || '';
            const reviewButtonLabel = document.createElement('span');
            reviewButtonLabel.textContent = 'Review';
            reviewButton.appendChild(reviewButtonLabel);

            article.append(applicantBlock, referenceBlock, reviewButton);

            return article;
        }

        function renderFinalReviewApplicants(applicants) {
            if (!finalReviewRows) return;

            finalReviewRows.replaceChildren();

            if (!Array.isArray(applicants) || applicants.length === 0) {
                const emptyState = document.createElement('div');
                emptyState.className = 'applicant-documents-empty';
                emptyState.textContent = 'No encoded applicants are ready for final review.';
                finalReviewRows.appendChild(emptyState);
                if (finalReviewEmpty) finalReviewEmpty.classList.remove('is-visible');
                updateFinalReviewPagination(1);
                return;
            }

            applicants.forEach(function (applicant) {
                finalReviewRows.appendChild(buildFinalReviewCard(applicant));
            });

            if (finalReviewEmpty) finalReviewEmpty.textContent = 'No encoded applicant matches your search.';
            updateFinalReviewPagination(1);
        }

        function refreshFinalReviewApplicants() {
            if (!finalReviewRefresh) return Promise.resolve();

            const label = finalReviewRefresh.querySelector('span');
            const originalLabel = label ? label.textContent : '';
            finalReviewRefresh.disabled = true;
            finalReviewRefresh.style.opacity = '0.72';
            if (label) label.textContent = 'Refreshing';

            return fetch(finalReviewApplicantsUrl, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(response => response.json())
                .then(data => {
                    if (!data.success) {
                        throw new Error(data.message || 'Unable to refresh the final review list.');
                    }

                    renderFinalReviewApplicants(data.applicants || []);
                })
                .catch(error => {
                    console.error(error);
                    if (finalReviewEmpty) {
                        finalReviewEmpty.textContent = 'Unable to refresh the list. Please try again.';
                        finalReviewEmpty.classList.add('is-visible');
                    }
                })
                .finally(() => {
                    finalReviewRefresh.disabled = false;
                    finalReviewRefresh.style.opacity = '';
                    if (label) label.textContent = originalLabel || 'Refresh';
                });
        }

        function updateFinalReviewPagination(targetPage) {
            const allRows = Array.from((finalReviewRows || document).querySelectorAll('[data-final-review-row]'));
            const query = finalReviewSearch ? finalReviewSearch.value.trim().toLowerCase() : '';
            const matchingRows = allRows.filter(function (row) {
                const haystack = row.getAttribute('data-search') || '';
                return !query || haystack.includes(query);
            });
            if (finalReviewTotalCount) finalReviewTotalCount.textContent = allRows.length.toString();
            const rawPageSize = finalReviewPerPage ? finalReviewPerPage.value : '5';
            const pageSize = rawPageSize === 'all'
                ? Math.max(1, matchingRows.length)
                : Math.max(1, parseInt(rawPageSize, 10) || 5);
            const totalPages = Math.max(1, Math.ceil(matchingRows.length / pageSize));
            finalReviewPage = Math.min(Math.max(targetPage || finalReviewPage || 1, 1), totalPages);
            const start = (finalReviewPage - 1) * pageSize;
            const end = start + pageSize;

            allRows.forEach(function (row) {
                row.style.display = 'none';
            });
            matchingRows.slice(start, end).forEach(function (row) {
                row.style.display = '';
            });

            if (finalReviewEmpty) {
                finalReviewEmpty.classList.toggle('is-visible', allRows.length > 0 && matchingRows.length === 0);
            }
            if (finalReviewPagination) {
                finalReviewPagination.classList.toggle('is-visible', matchingRows.length > 0);
            }
            if (finalReviewPrev) finalReviewPrev.disabled = finalReviewPage <= 1;
            if (finalReviewNext) finalReviewNext.disabled = finalReviewPage >= totalPages;
            if (finalReviewPageLabel) finalReviewPageLabel.textContent = String(finalReviewPage);
        }

        if (startEncodingBtn) {
            startEncodingBtn.addEventListener('click', function () {
                showApplicantReferenceEntry('encode');
            });
        }

        if (startFinalReviewBtn) {
            startFinalReviewBtn.addEventListener('click', showFinalReviewList);
        }

        if (startReferenceLookupBtn) {
            startReferenceLookupBtn.addEventListener('click', function () {
                showApplicantReferenceEntry('reference_lookup');
            });
        }

        if (backToFinalReviewList) {
            backToFinalReviewList.addEventListener('click', function () {
                resetLookupState();
                showFinalReviewList();
            });
        }

        if (finalReviewRows) {
            finalReviewRows.addEventListener('click', function (event) {
                const button = event.target.closest('[data-final-review-reference]');
                if (!button) return;

                const referenceNumber = button.getAttribute('data-final-review-reference') || '';
                openFinalReviewReference(referenceNumber);
            });
        }

        if (finalReviewRefresh) {
            finalReviewRefresh.addEventListener('click', refreshFinalReviewApplicants);
        }

        if (finalReviewSearch) {
            finalReviewSearch.addEventListener('input', function () {
                updateFinalReviewPagination(1);
            });
        }

        if (startEmployeeIdLookupBtn) {
            startEmployeeIdLookupBtn.addEventListener('click', function () {
                if (!isClinicLookupMode()) return;
                if (refInput) refInput.value = '';
                setEntryMode(true);
            });
        }

        if (startEmployeeDraftsBtn) {
            startEmployeeDraftsBtn.addEventListener('click', showEmployeeDraftList);
        }

        if (backToEmployeeManagementBtn) {
            backToEmployeeManagementBtn.addEventListener('click', showEmployeeManagement);
        }

        if (employeeDraftRefresh) {
            employeeDraftRefresh.addEventListener('click', refreshEmployeeDrafts);
        }

        if (employeeDraftSearch) {
            employeeDraftSearch.addEventListener('input', filterEmployeeDraftRows);
        }

        if (employeeDraftRows) {
            employeeDraftRows.addEventListener('click', function (event) {
                const button = event.target.closest('[data-employee-draft-reference]');
                if (!button) return;

                openEmployeeDraftReference(button.getAttribute('data-employee-draft-reference') || '', {
                    draftKind: button.dataset.employeeDraftKind,
                    submissionId: button.dataset.certificatePreparationSubmissionId,
                });
            });
        }

        if (finalReviewPrev) {
            finalReviewPrev.addEventListener('click', function () {
                updateFinalReviewPagination(finalReviewPage - 1);
            });
        }

        if (finalReviewNext) {
            finalReviewNext.addEventListener('click', function () {
                updateFinalReviewPagination(finalReviewPage + 1);
            });
        }

        if (finalReviewPerPage) {
            finalReviewPerPage.addEventListener('change', function () {
                updateFinalReviewPagination(1);
            });
        }

        if (openBtn) openBtn.addEventListener('click', function (e) { e.preventDefault(); openApplicantsModal(); });
        if (openClinicBtn) openClinicBtn.addEventListener('click', function (e) { e.preventDefault(); openClinicLookupModal(); });
        if (closeBtn) closeBtn.addEventListener('click', closeApplicantsModal);
        if (alreadyApprovedCloseButton) {
            alreadyApprovedCloseButton.addEventListener('click', function () {
                hideAlreadyApprovedResult();
                if (isFinalReviewWorkflow()) {
                    showFinalReviewList();
                    return;
                }
                closeApplicantsModal();
            });
        }
        if (backdrop) backdrop.addEventListener('click', function (e) { if (e.target === backdrop) closeApplicantsModal(); });
        if (closeHealthInfoModalButton) closeHealthInfoModalButton.addEventListener('click', closeHealthInfoModal);
        if (healthInfoModal) healthInfoModal.addEventListener('click', function (event) {
            if (event.target === healthInfoModal) closeHealthInfoModal();
        });
        if (closeMedicalConditionModalButton) closeMedicalConditionModalButton.addEventListener('click', closeMedicalConditionModal);
        if (medicalConditionModal) medicalConditionModal.addEventListener('click', function (event) {
            if (event.target === medicalConditionModal) closeMedicalConditionModal();
        });
        if (informationButton) informationButton.addEventListener('click', function () {
            if (!healthInfoModal || !informationDetails) return;

            informationDetails.classList.add('is-visible');
            informationDetails.setAttribute('aria-hidden', 'false');
            renderHealthInfoEditor(currentHealthInfoData);
            healthInfoModal.classList.add('show');
            healthInfoModal.setAttribute('aria-hidden', 'false');
            informationButton.setAttribute('aria-expanded', 'true');
        });
        if (medicalConditionButton) medicalConditionButton.addEventListener('click', function () {
            if (!medicalConditionModal || !medicalConditionDetails) return;

            medicalConditionDetails.classList.add('is-visible');
            medicalConditionDetails.setAttribute('aria-hidden', 'false');
            medicalConditionModal.classList.add('show');
            medicalConditionModal.setAttribute('aria-hidden', 'false');
            medicalConditionButton.setAttribute('aria-expanded', 'true');
        });
        if (documentsButton) documentsButton.addEventListener('click', function () {
            if (documentsModal) documentsModal.classList.add('show');
        });
        if (healthInfoTabs) {
            healthInfoTabs.addEventListener('click', function (event) {
                const tab = event.target.closest('[data-health-info-section]');
                if (!tab) return;
                currentHealthInfoSection = tab.dataset.healthInfoSection || 'personal_information';
                renderHealthInfoTabs();
                renderHealthInfoFields();
            });
        }
        if (healthInfoEditBtn) {
            healthInfoEditBtn.addEventListener('click', function () {
                setHealthInfoEditing(true);
            });
        }
        if (healthInfoCancelBtn) {
            healthInfoCancelBtn.addEventListener('click', function () {
                setHealthInfoEditing(false);
            });
        }
        if (healthInfoSaveBtn) {
            healthInfoSaveBtn.addEventListener('click', saveHealthInfoEditor);
        }
        if (healthInfoFields) {
            healthInfoFields.addEventListener('change', function (event) {
                if (event.target.matches('[data-health-course-select]')) {
                    syncHealthInfoCourseFields();
                }

                if (
                    event.target.matches('[data-health-field]') ||
                    event.target.matches('[data-health-checkbox-group]') ||
                    event.target.matches('[data-health-vaccine-dose]')
                ) {
                    refreshHealthInfoConditionalVisibility();
                }
            });
        }
        if (pendingHistoryButton && pendingHistoryWrap) {
            pendingHistoryButton.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                const willShow = !pendingHistoryWrap.classList.contains('is-open');
                pendingHistoryWrap.classList.toggle('is-open', willShow);
                pendingHistoryButton.setAttribute('aria-expanded', willShow ? 'true' : 'false');
            });
            document.addEventListener('click', function (event) {
                if (!pendingHistoryWrap.classList.contains('is-open')) return;
                if (pendingHistoryWrap.contains(event.target)) return;
                pendingHistoryWrap.classList.remove('is-open');
                pendingHistoryButton.setAttribute('aria-expanded', 'false');
            });
        }
        if (savedAssessmentButton) savedAssessmentButton.addEventListener('click', function () {
            if (!hasSavedAssessmentReview(currentAssessmentReview) || !savedAssessmentModal) return;
            savedAssessmentModal.classList.add('show');
            savedAssessmentModal.setAttribute('aria-hidden', 'false');
        });
        if (closeSavedAssessment) closeSavedAssessment.addEventListener('click', function () {
            if (!savedAssessmentModal) return;
            savedAssessmentModal.classList.remove('show');
            savedAssessmentModal.setAttribute('aria-hidden', 'true');
        });
        if (savedAssessmentModal) savedAssessmentModal.addEventListener('click', function (event) {
            if (event.target !== savedAssessmentModal) return;
            savedAssessmentModal.classList.remove('show');
            savedAssessmentModal.setAttribute('aria-hidden', 'true');
        });
        if (copyReferenceButton) copyReferenceButton.addEventListener('click', async function () {
            const referenceNumber = (lookupRef?.textContent || currentLookupRef || '').trim();
            if (referenceNumber === '' || referenceNumber === '-') return;

            try {
                await navigator.clipboard.writeText(referenceNumber);
            } catch (error) {
                const temporaryInput = document.createElement('textarea');
                temporaryInput.value = referenceNumber;
                temporaryInput.style.position = 'fixed';
                temporaryInput.style.opacity = '0';
                document.body.appendChild(temporaryInput);
                temporaryInput.select();
                document.execCommand('copy');
                temporaryInput.remove();
            }

            setStatus('success', 'Reference number copied.');
        });
        if (closeDocuments) closeDocuments.addEventListener('click', closeDocumentsModal);
        if (documentsModal) documentsModal.addEventListener('click', function (event) {
            if (event.target === documentsModal) closeDocumentsModal();
        });
        if (showEntryBtn) showEntryBtn.addEventListener('click', function () { setEntryMode(true); });
        if (cancelEntryBtn) cancelEntryBtn.addEventListener('click', function () {
            if (refInput) refInput.value = '';
            setEntryMode(false);
        });
        if (findBtn) findBtn.addEventListener('click', doLookup);
        if (refInput) {
            refInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    if (findBtn && !findBtn.disabled) findBtn.click();
                }
            });
        }

        if (initialWalkinReviewReference && backdrop) {
            if (initialWalkinReviewType === 'employee' && canLookupEmployeeRecords) {
                backdrop.classList.add('show');
                currentLookupMode = 'clinic';
                currentApplicantWorkflow = 'review';
                resetLookupState();
                applyLookupMode('clinic');
                if (refInput) refInput.value = initialWalkinReviewReference;
                setEntryMode(true);
                doLookup(null, true);
            } else if (initialWalkinReviewWorkflow === 'encode' && canEncodeApplicantAssessment) {
                backdrop.classList.add('show');
                applyLookupMode('applicant');
                showApplicantReferenceEntry('encode');
                if (refInput) refInput.value = initialWalkinReviewReference;
                doLookup();
            } else if (canReviewFinalSubmission) {
                backdrop.classList.add('show');
                openFinalReviewReference(initialWalkinReviewReference);
            }
        }

    })();

    (function initApplicantPremiumSelects() {
        let selectId = 0;

        function closePremiumSelects(exceptShell) {
            document.querySelectorAll('.premium-select-shell.is-open').forEach(function (shell) {
                if (shell === exceptShell) return;
                shell.classList.remove('is-open');
                const display = shell.querySelector('.premium-select-button');
                if (display) display.setAttribute('aria-expanded', 'false');
            });
        }

        function enhance(select) {
            if (!select || select.dataset.premiumEnhanced === 'true') return;
            select.dataset.premiumEnhanced = 'true';
            select.classList.add('premium-select-native');
            const shell = document.createElement('div');
            shell.className = 'premium-select-shell';
            if (select.id === 'employeeExamFit') {
                shell.classList.add('employee-fit-select-shell');
            }
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'premium-select-button';
            button.setAttribute('aria-haspopup', 'listbox');
            button.setAttribute('aria-expanded', 'false');
            const menu = document.createElement('div');
            menu.className = 'premium-select-menu';
            menu.id = 'premiumSelectMenu' + (++selectId);
            menu.setAttribute('role', 'listbox');
            button.setAttribute('aria-controls', menu.id);
            function rebuild() {
                const selected = select.options[select.selectedIndex];
                button.textContent = selected ? selected.textContent.trim() : 'Select';
                menu.innerHTML = '';
                Array.from(select.options).forEach(function(option) {
                    const item = document.createElement('button');
                    item.type = 'button';
                    item.className = 'premium-select-option';
                    item.setAttribute('role', 'option');
                    item.textContent = option.textContent.trim();
                    item.classList.toggle('is-selected', option.selected);
                    item.setAttribute('aria-selected', option.selected ? 'true' : 'false');
                    item.disabled = option.disabled;
                    item.addEventListener('click', function() {
                        select.value = option.value;
                        closePremiumSelects();
                        rebuild();
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                    menu.appendChild(item);
                });
            }
            select.parentNode.insertBefore(shell, select.nextSibling);
            shell.appendChild(select);
            shell.appendChild(button);
            shell.appendChild(menu);
            select.addEventListener('change', rebuild);
            button.addEventListener('click', function(event) {
                event.stopPropagation();
                const opening = !shell.classList.contains('is-open');
                closePremiumSelects(shell);
                shell.classList.toggle('is-open', opening);
                button.setAttribute('aria-expanded', opening ? 'true' : 'false');
            });
            rebuild();
        }
        document.querySelectorAll('.applicant-final-review-per-page, #employeeExamFit').forEach(enhance);
        document.addEventListener('click', function(event) {
            if (!event.target.closest('.premium-select-shell')) closePremiumSelects();
        });
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') closePremiumSelects();
        });
    })();

</script>
@endpush
