@extends('layouts.admin')

@section('title', 'Emergency Accounts')
@section('disable_voice_inputs', 'true')

@section('content')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .ea { max-width: 1420px; margin: 0 auto; padding: 18px 20px 36px; color: #202332; }
    .ea *, .ea-modal * { box-sizing: border-box; }
    .ea [hidden], .ea-modal [hidden] { display: none !important; }
    .ea-hero, .ea-stat, .ea-panel { background: #fff; border: 1px solid #eee4e6; box-shadow: 0 10px 30px rgba(55,21,26,.06); }
    .ea-hero { display: flex; justify-content: space-between; align-items: center; gap: 20px; min-height: 90px; padding: 18px 20px; border-radius: 16px; }
    .ea-heading { display: flex; align-items: center; gap: 14px; }
    .ea-icon { display: grid; place-items: center; flex: none; width: 54px; height: 54px; border-radius: 14px; color: #8f1222; background: #fff0f2; }
    .ea-icon svg { width: 27px; height: 27px; }
    .ea h1 { margin: 0; color: #211b20; font-size: 26px; font-weight: 900; }
    .ea-hero p { margin: 5px 0 0; color: #727684; font-size: 13px; font-weight: 700; }
    .ea-back { display: inline-flex; align-items: center; height: 36px; padding: 0 12px; border: 1px solid #e8d8dc; border-radius: 7px; color: #8f1020; text-decoration: none; font-size: 12px; font-weight: 800; white-space: nowrap; }
    .ea-stats { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 12px; margin: 14px 0 18px; }
    .ea-stat { display: flex; align-items: center; min-height: 100px; padding: 14px; border-radius: 14px; gap: 14px; }
    .ea-stat .ea-icon { width: 44px; height: 44px; border-radius: 50%; }
    .ea-stat .ea-icon svg { width: 23px; height: 23px; }
    .ea-stat:nth-child(2) .ea-icon { color: #108247; background: #eaf8ef; }
    .ea-stat:nth-child(3) .ea-icon { color: #b55323; background: #fff1e8; }
    .ea-stat-label { display: block; color: #111827; font-size: 11px; font-weight: 900; letter-spacing: .04em; text-transform: uppercase; }
    .ea-stat-value { display: block; margin-top: 6px; color: #0f172a; font-size: 24px; font-weight: 900; line-height: 1; }
    .ea-stat-note { display: block; margin-top: 7px; color: #64748b; font-size: 12px; font-weight: 800; }
    .ea-stat--button { width: 100%; text-align: left; font: inherit; cursor: pointer; background: linear-gradient(110deg,#760e20,#9b182c); border-color: #760e20; box-shadow: 0 10px 24px rgba(112,19,27,.18); transition: border-color .18s ease, transform .18s ease, box-shadow .18s ease; }
    .ea .ea-stat.ea-stat--button .ea-stat-label, .ea .ea-stat.ea-stat--button .ea-stat-value, .ea .ea-stat.ea-stat--button .ea-stat-note { color: #fff !important; -webkit-text-fill-color: #fff !important; }
    .ea-stat.ea-stat--button .ea-icon { color: #fff; background: rgba(255,255,255,.16); }
    .ea-stat--button:hover, .ea-stat--button:focus-visible { background: #facc15; border-color: #facc15; transform: translateY(-2px); box-shadow: 0 15px 32px rgba(112,19,27,.28); outline: none; }
    .ea .ea-stat.ea-stat--button:hover .ea-stat-label, .ea .ea-stat.ea-stat--button:hover .ea-stat-value, .ea .ea-stat.ea-stat--button:hover .ea-stat-note, .ea .ea-stat.ea-stat--button:focus-visible .ea-stat-label, .ea .ea-stat.ea-stat--button:focus-visible .ea-stat-value, .ea .ea-stat.ea-stat--button:focus-visible .ea-stat-note { color: #70131b !important; -webkit-text-fill-color: #70131b !important; }
    .ea-stat.ea-stat--button:hover .ea-icon, .ea-stat.ea-stat--button:focus-visible .ea-icon, .ea-stat--button:hover .ea-stat-arrow, .ea-stat--button:focus-visible .ea-stat-arrow { color: #70131b !important; background: rgba(112,19,27,.12); }
    .ea-stat-arrow { margin-left: auto; color: #fff; font-size: 23px; font-weight: 700; }
    .ea-panel { overflow: hidden; border-radius: 11px; }
    .ea-toolbar { display: flex; align-items: center; gap: 10px; padding: 12px; border-bottom: 1px solid #f0e7e8; }
    .ea-search { flex: 1; min-width: 180px; }
    .ea-search input, .ea-select, .ea-field input { width: 100%; min-width: 0; height: 37px; padding: 0 11px; border: 1px solid #d8dfe8; border-radius: 7px; background: #fff; color: #273246; font: inherit; font-size: 13px; }
    .ea-search input { padding-left: 15px; }
    .ea-select { width: 145px; }
    .ea-search input:focus, .ea-select:focus, .ea-field input:focus { outline: 2px solid #f2ced4; border-color: #9e1d31; }
    .ea-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 36px; padding: 8px 15px; border: 1px solid transparent; border-radius: 7px; background: #8f1020; color: #fff; font: inherit; font-size: 12px; font-weight: 900; cursor: pointer; text-decoration: none; }
    .ea-btn:hover { background: #a8182d; }
    .ea-btn-ghost { background: #fff; color: #8f1020; border-color: #e7b0b8; }
    .ea-btn-ghost:hover { background: #fff4f5; }
    .ea-btn-danger { background: #a51d2b; }
    .ea-sweep { position: relative; overflow: hidden; transition: background .18s ease, color .18s ease, border-color .18s ease, transform .18s ease, box-shadow .18s ease; }
    .ea-sweep::after { content: ''; position: absolute; top: -40%; left: -90%; width: 48%; height: 180%; background: linear-gradient(115deg,transparent,rgba(255,249,198,.75),transparent); transform: skewX(-18deg); transition: left .48s ease; pointer-events: none; }
    .ea-sweep:hover::after, .ea-sweep:focus-visible::after { left: 145%; }
    .ea-sweep:hover, .ea-sweep:focus-visible { background: #facc15 !important; border-color: #facc15 !important; color: #70131b !important; -webkit-text-fill-color: #70131b !important; transform: translateY(-2px); box-shadow: 0 10px 22px rgba(112,19,27,.18); outline: none; }
    .ea-sweep:hover .ea-icon, .ea-sweep:focus-visible .ea-icon, .ea-sweep:hover .ea-stat-arrow, .ea-sweep:focus-visible .ea-stat-arrow { color: #70131b !important; }
    .ea-action-icons { display: flex; align-items: center; gap: 8px; }
    .ea-icon-action { display: inline-grid; place-items: center; width: 36px; height: 36px; padding: 0; border: 1px solid #e7b0b8; border-radius: 8px; background: #fff; color: #8f1020; cursor: pointer; }
    .ea-icon-action svg { width: 18px; height: 18px; }
    .ea-table-wrap { overflow-x: auto; }
    .ea-table { width: 100%; border-collapse: collapse; min-width: 700px; text-align: left; }
    .ea-table th { padding: 11px 16px; background: #fbf7f8; color: #697586; font-size: 11px; font-weight: 900; letter-spacing: .04em; text-transform: uppercase; }
    .ea-table td { padding: 13px 16px; border-top: 1px solid #f1e9eb; color: #233044; font-size: 13px; }
    .ea-table tbody tr:hover { background: #fff9fa; }
    .ea-person { display: flex; align-items: center; gap: 12px; min-width: 210px; }
    .ea-avatar { display: grid; place-items: center; flex: none; width: 42px; height: 42px; border: 1px solid #f1dce0; border-radius: 50%; background: #fff0f2; color: #8b1423; font-weight: 900; }
    .ea-person strong, .ea-person small { display: block; }
    .ea-person strong { font-size: 13px; overflow-wrap: anywhere; }
    .ea-person small, .ea-muted { margin-top: 4px; color: #718095; font-size: 11px; }
    .ea-badge { display: inline-flex; align-items: center; gap: 5px; padding: 6px 9px; border-radius: 7px; background: #eaf8ef; color: #176b39; font-size: 11px; font-weight: 900; }
    .ea-badge--primary { background: #fff1e8; color: #9a4e16; }
    .ea-badge--pending { background: #fff6d9; color: #8a5600; }
    .ea-footer { display: flex; justify-content: space-between; gap: 12px; padding: 12px 16px; border-top: 1px solid #f1e9eb; color: #7b8492; font-size: 11px; font-weight: 700; }
    .ea-subhead { display: flex; align-items: center; justify-content: space-between; margin: 20px 2px 10px; gap: 10px; }
    .ea-subhead h2 { margin: 0; font-size: 16px; }
    .ea-empty { padding: 35px 18px; text-align: center; color: #748198; font-size: 13px; }
    .ea-alert { margin: 14px 0; padding: 12px 15px; border-radius: 8px; background: #eaf8ef; color: #176b39; font-size: 13px; }
    .ea-alert--error { background: #fff0f2; color: #8f1020; }
    .ea-alert ul { margin: 0; padding-left: 18px; }
    .ea-modal { position: fixed; inset: 0; z-index: 1200; display: none; place-items: center; padding: 16px; background: rgba(13,19,32,.7); }
    .ea-modal.is-open { display: grid; }
    .ea-approval-modal { background: rgba(15,23,42,.38); backdrop-filter: blur(3px); -webkit-backdrop-filter: blur(3px); }
    .ea-approval-modal.is-open .admin-logout-confirm-dialog { transform: translateY(0) scale(1); animation: adminLogoutModalIn .24s cubic-bezier(.22,1,.36,1) both; }
    .ea-approval-modal .admin-logout-confirm-actions form { width: 100%; }
    html[data-theme="dark"] .ea-approval-modal { background: rgba(0,0,0,.56); }
    .ea-dialog { width: min(100%,1000px); max-height: min(94vh,850px); display: flex; flex-direction: column; overflow: hidden; border: 1px solid #a92535; border-radius: 12px; background: #f8fafc; box-shadow: 0 25px 70px rgba(0,0,0,.3); }
    .ea-dialog--small { width: min(100%,620px); }
    .ea-dialog--manage { width: min(100%,780px); }
    .ea-dialog--manage .ea-dialog-head { padding: 22px; }
    .ea-dialog--manage .ea-dialog-head h2 { font-size: 20px; text-transform: none; }
    .ea-dialog--manage .ea-dialog-head p { font-size: 12px; }
    .ea-dialog--requests { width: min(100%,700px); }
    .ea-dialog--requests .ea-table { min-width: 560px; }
    .ea-dialog--requests .ea-empty { padding: 22px 10px 12px; }
    .ea-action-legend { display: flex; justify-content: center; gap: 20px; flex-wrap: wrap; margin: 0 0 18px; color: #66768c; font-size: 12px; font-weight: 700; }
    .ea-action-legend > span { display: inline-flex; align-items: center; gap: 7px; }
    .ea-action-legend .ea-icon-action { width: 28px; height: 28px; cursor: default; }
    .ea-action-legend .ea-icon-action svg { width: 15px; height: 15px; }
    .ea-dialog-head { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 18px 20px; background: linear-gradient(100deg,#731021,#9e1426); color: #fff; }
    .ea-dialog-head h2 { margin: 0 0 4px; font-size: 16px; text-transform: uppercase; }
    .ea-dialog-head p { margin: 0; font-size: 12px; }
    .ea-modal .ea-dialog-head h2, .ea-modal .ea-dialog-head p { color: #fff !important; }
    .ea-close { display: inline-flex; align-items: center; justify-content: center; flex: none; width: 32px; height: 32px; padding: 0; border: 0; border-radius: 50%; background: #ffffff12; color: #fff; font-size: 25px; line-height: 1; cursor: pointer; }
    .ea-close svg { display: block; width: 17px; height: 17px; flex: none; }
    .ea-dialog-body { overflow-y: auto; min-height: 0; padding: 18px; }
    .ea-manage-body { padding: 20px 22px; background: #fff; }
    .ea-manage-profile { display: flex; align-items: center; gap: 14px; padding: 13px 16px; border: 1px solid #e5e7ee; border-radius: 13px; }
    .ea-manage-avatar, .ea-security-icon, .ea-manage-action-icon { display: grid; place-items: center; flex: none; color: #9b1029; background: #fce7ed; border-radius: 50%; }
    .ea-manage-avatar { width: 60px; height: 60px; }
    .ea-manage-avatar svg { width: 33px; height: 33px; }
    .ea-manage-profile h3 { margin: 0 0 3px; color: #1f2030; font-size: 19px; }
    .ea-manage-profile p { margin: 0; color: #657087; font-size: 12px; }
    .ea-manage-profile small { display: block; margin-top: 4px; color: #657087; font-size: 10px; }
    .ea-manage-profile .ea-badge { margin-left: auto; }
    .ea-manage-section { margin-top: 21px; }
    .ea-manage-section h3 { display: flex; align-items: center; gap: 8px; margin: 0 0 11px; color: #850c22; font-size: 16px; }
    .ea-manage-section h3 svg { width: 23px; height: 23px; }
    .ea-manage-count { margin-left: auto; padding: 4px 9px; border-radius: 99px; background: #fce7ed; color: #8f1020; font-size: 10px; }
    .ea-security-grid { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 12px; }
    .ea-security-card { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 5px; min-height: 183px; padding: 14px; border: 1px solid #e3e5ec; border-radius: 11px; background: #fff; text-align: center; font: inherit; transition: transform .2s ease, border-color .2s ease, box-shadow .2s ease; }
    .ea-security-card:hover, .ea-security-card:focus-within { transform: translateY(-4px) scale(1.01); border-color: #eab7c0; box-shadow: 0 14px 26px rgba(112, 19, 27, .13); }
    .ea-auth-name-link { padding: 2px 6px; border: 0; background: transparent; color: #8f1020; font: inherit; font-size: 10px; font-weight: 800; text-decoration: underline; cursor: pointer; }
    .ea-auth-name-link:hover, .ea-auth-name-link:focus-visible { color: #70131b; background: #fff2b2; outline: none; }
    .ea-security-icon { width: 66px; height: 66px; }
    .ea-security-icon svg { width: 32px; height: 32px; }
    .ea-security-card strong, .ea-security-card small { display: block; }
    .ea-security-card strong { color: #202332; font-size: 12px; }
    .ea-security-card small { margin-top: 3px; color: #667187; font-size: 10px; }
    .ea-security-card .ea-badge, .ea-manage-profile .ea-badge { font-size: 9px; }
    .ea-auth-empty { margin: 0; padding: 16px; border: 1px dashed #d9dfe8; border-radius: 11px; color: #667187; font-size: 10px; }
    .ea-security-card .ea-badge { margin-top: 5px; white-space: nowrap; }
    .ea-manage-action { display: flex; align-items: center; width: 100%; gap: 14px; padding: 12px 15px; border: 1px solid #dfe2eb; border-radius: 13px; background: #fff; text-align: left; cursor: pointer; }
    .ea-manage-action + .ea-manage-action { margin-top: 10px; }
    .ea-manage-action-icon { width: 46px; height: 46px; }
    .ea-manage-action-icon svg { width: 22px; height: 22px; }
    .ea-manage-action-copy { flex: 1; min-width: 0; }
    .ea-manage-action-copy strong, .ea-manage-action-copy small { display: block; }
    .ea-manage-action-copy strong { color: #202332; font-size: 13px; }
    .ea-manage-action-copy small { margin-top: 4px; color: #667187; font-size: 10px; }
    .ea-manage-action > svg { width: 20px; height: 20px; color: #8f1020; }
    .ea-manage-action:hover .ea-manage-action-copy strong, .ea-manage-action:hover .ea-manage-action-copy small, .ea-manage-action:hover > svg, .ea-manage-action:focus-visible .ea-manage-action-copy strong, .ea-manage-action:focus-visible .ea-manage-action-copy small, .ea-manage-action:focus-visible > svg { color: #70131b !important; }
    .ea-manage-note { display: flex; align-items: center; gap: 8px; margin-top: 20px; padding-top: 13px; border-top: 1px solid #e3e5ec; color: #667187; font-size: 10px; }
    .ea-manage-note svg { width: 19px; height: 19px; flex: none; }
    .ea-dialog--manage .ea-close { width: 30px; height: 30px; font-size: 23px; }
    .ea-dialog--reset { width: min(100%,650px); }
    .ea-dialog--reset .ea-dialog-head { justify-content: flex-start; gap: 12px; padding: 16px 18px; }
    .ea-dialog--reset .ea-dialog-head > div { flex: 1; }
    .ea-dialog--reset .ea-dialog-head h2 { font-size: 14px; text-transform: none; }
    .ea-dialog--reset .ea-dialog-head p { font-size: 10px; }
    .ea-reset-head-icon { display: grid; place-items: center; width: 27px; height: 27px; flex: none; }
    .ea-reset-head-icon svg { width: 21px; height: 21px; }
    .ea-reset-body { padding: 14px; background: #fff; }
    .ea-reset-identity { display: flex; align-items: center; gap: 10px; padding: 9px; border-radius: 10px; background: #fcf1f4; }
    .ea-reset-avatar { display: grid; place-items: center; width: 40px; height: 40px; flex: none; border-radius: 50%; background: #f6dce3; color: #95132a; }
    .ea-reset-avatar svg { width: 25px; height: 25px; }
    .ea-reset-identity > span:nth-child(2) { min-width: 0; flex: 1; }
    .ea-reset-identity strong, .ea-reset-identity small { display: block; overflow-wrap: anywhere; }
    .ea-reset-identity strong { color: #202332; font-size: 10px; }
    .ea-reset-identity small { margin-top: 3px; color: #657087; font-size: 9px; }
    .ea-reset-required { flex: none; padding: 4px 7px; border-radius: 99px; background: #f8dbe2; color: #9b1429; font-size: 8px; font-weight: 800; }
    .ea-reset-step { display: flex; align-items: flex-start; gap: 10px; margin: 18px 0 9px; }
    .ea-reset-number { display: grid; place-items: center; width: 21px; height: 21px; flex: none; border-radius: 50%; background: #8f1020; color: #fff; font-size: 10px; font-weight: 900; }
    .ea-reset-step h3 { margin: 1px 0 2px; color: #202332; font-size: 11px; }
    .ea-reset-step p { margin: 0; color: #657087; font-size: 9px; }
    .ea-reset-send { display: flex; align-items: center; gap: 11px; padding: 8px 10px; border: 1px solid #e0e3eb; border-radius: 10px; }
    .ea-reset-send > svg { width: 22px; height: 22px; flex: none; color: #941329; }
    .ea-reset-send > span { flex: 1; min-width: 0; padding-left: 10px; border-left: 1px solid #e0e3eb; }
    .ea-reset-send strong, .ea-reset-send small { display: block; }
    .ea-reset-send strong { color: #941329; font-size: 10px; }
    .ea-reset-send small { margin-top: 2px; color: #657087; font-size: 8px; }
    .ea-reset-input { display: flex; align-items: center; gap: 8px; min-height: 37px; padding: 0 8px; border: 1px solid #dce1e9; border-radius: 7px; background: #fff; }
    .ea-reset-input:focus-within { border-color: #9b1429; outline: 2px solid #f8dbe2; }
    .ea-reset-input svg { width: 15px; height: 15px; flex: none; color: #637089; }
    .ea-reset-input input { min-width: 0; width: 100%; padding: 7px 0; border: 0; outline: 0; background: transparent; color: #202332; font: inherit; font-size: 10px; }
    .ea-reset-passwords { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 10px; }
    .ea-reset-footer { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 20px; padding-top: 14px; border-top: 1px solid #e2e5eb; }
    .ea-reset-footer p { margin: 0; color: #657087; font-size: 9px; }
    .ea-reset-body .ea-btn { font-size: 10px; }
    .ea-visually-hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; }
    .ea-steps { display: flex; gap: 18px; padding: 14px 20px; background: #fff; border-bottom: 1px solid #e8e4e6; }
    .ea-step { flex: 1; display: flex; align-items: center; gap: 8px; color: #778293; font-size: 11px; font-weight: 800; }
    .ea-step b { display: grid; place-items: center; flex: none; width: 26px; height: 26px; border-radius: 50%; background: #eef0f3; }
    .ea-step.is-active { color: #7d1020; }
    .ea-step.is-active b { color: #fff; background: #8f1020; }
    .ea-add-grid { display: grid; grid-template-columns: minmax(240px, .9fr) minmax(0, 1.1fr); gap: 0; margin: -18px; min-height: 360px; }
    .ea-directory, .ea-selection { padding: 18px; }
    .ea-directory { border-right: 1px solid #e4e8ef; }
    .ea-directory-list { max-height: 315px; overflow-y: auto; margin-top: 12px; }
    .ea-candidate { display: flex; width: 100%; align-items: center; gap: 10px; padding: 10px; border: 1px solid #e3e8ef; border-radius: 8px; background: #fff; color: #263349; text-align: left; cursor: pointer; margin-bottom: 7px; }
    .ea-candidate:hover, .ea-candidate.is-selected { border-color: #9e1d31; background: #fff4f5; }
    .ea-candidate span:last-child { min-width: 0; overflow-wrap: anywhere; }
    .ea-candidate strong, .ea-candidate small { display: block; }
    .ea-candidate small { margin-top: 3px; color: #748198; }
    .ea-selection h3 { margin: 0 0 12px; font-size: 13px; }
    .ea-selection-empty { padding: 70px 10px; text-align: center; color: #9aa5b7; font-size: 13px; }
    .ea-selected-profile { padding: 13px; border: 1px solid #eadfe2; border-radius: 9px; background: #fff; margin-bottom: 14px; }
    .ea-selected-profile strong, .ea-selected-profile small { display: block; overflow-wrap: anywhere; }
    .ea-selected-profile small { margin-top: 4px; color: #748198; }
    .ea-field { display: grid; gap: 6px; margin-bottom: 12px; }
    #eaAddVerifyStep form + form { margin-top: 9px; }
    .ea-field label { color: #344257; font-size: 12px; font-weight: 800; }
    .ea-otp-digits { display: flex; gap: 8px; max-width: 326px; }
    .ea-field .ea-otp-digits input { width: min(48px, calc((100% - 40px) / 6)); flex: 0 1 48px; height: 52px; padding: 0; text-align: center; font-size: 21px; font-weight: 800; }
    .ea-otp-error { margin: 6px 0 0; color: #a51d2b; font-size: 11px; font-weight: 700; }
    .ea-otp-error:empty { display: none; }
    html[data-theme="dark"] .ea-otp-error { color: #fda4af; }
    .ea-temp-tools { display: flex; flex-wrap: wrap; gap: 7px; margin: 8px 0 0; }
    .ea-temp-tools .ea-btn { min-height: 31px; padding: 5px 10px; font-size: 11px; }
    .ea-temp-password-row { display: flex; align-items: center; gap: 8px; min-width: 0; }
    .ea-temp-password-wrap { position: relative; flex: 1; min-width: 0; }
    .ea-field .ea-temp-password-wrap input { padding-right: 46px; }
    .ea-temp-eye { position: absolute; top: 50%; right: 6px; display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; padding: 0; border: 0; border-radius: 6px; background: transparent; color: #9ca3af; transform: translateY(-50%); cursor: pointer; }
    .ea-temp-eye.is-active { color: #8f1020; }
    .ea-temp-copy { display: inline-flex; align-items: center; justify-content: center; flex: none; width: 37px; height: 37px; padding: 0; border: 1px solid #e7b0b8; border-radius: 7px; background: #fff; color: #8f1020; cursor: pointer; }
    .ea-temp-copy.is-copied { background: #facc15; border-color: #facc15; color: #70131b; }
    .ea-temp-eye svg, .ea-temp-copy svg { display: block; width: 18px; height: 18px; }
    .ea-temp-eye:focus-visible, .ea-temp-copy:focus-visible { outline: 2px solid #8f1020; outline-offset: 2px; }
    .ea-temp-status { min-height: 16px; margin: 7px 0 12px; }
    .ea-form-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
    .ea-note { margin: 8px 0 14px; color: #718095; font-size: 12px; line-height: 1.5; }
    .ea-divider { margin: 18px 0; border: 0; border-top: 1px solid #e5e8ee; }
    .ea-dialog-foot { display: flex; justify-content: flex-end; gap: 8px; padding: 12px 18px; background: #fff; border-top: 1px solid #e8e4e6; }
    html[data-theme="dark"] .ea { color: #f2f5fb; }
    html[data-theme="dark"] .ea-hero, html[data-theme="dark"] .ea-stat, html[data-theme="dark"] .ea-panel, html[data-theme="dark"] .ea-dialog, html[data-theme="dark"] .ea-dialog-foot, html[data-theme="dark"] .ea-steps { background: #111c2f; border-color: #364258; }
    html[data-theme="dark"] .ea-manage-body, html[data-theme="dark"] .ea-manage-action, html[data-theme="dark"] .ea-manage-profile, html[data-theme="dark"] .ea-security-card { background: #111c2f; border-color: #364258; }
    html[data-theme="dark"] .ea-security-card:hover, html[data-theme="dark"] .ea-security-card:focus-within { border-color: #8193ae; box-shadow: 0 16px 30px rgba(0, 0, 0, .3), 0 0 0 1px rgba(148, 163, 184, .12); }
    html[data-theme="dark"] .ea-manage-profile h3, html[data-theme="dark"] .ea-security-card strong, html[data-theme="dark"] .ea-manage-action-copy strong { color: #f4f6fb; }
    html[data-theme="dark"] .ea-manage-profile p, html[data-theme="dark"] .ea-security-card small, html[data-theme="dark"] .ea-manage-action-copy small, html[data-theme="dark"] .ea-manage-note { color: #bbc7d9; }
    html[data-theme="dark"] .ea-manage-section h3, html[data-theme="dark"] .ea-manage-action > svg { color: #facc15; }
    html[data-theme="dark"] .ea-manage-avatar, html[data-theme="dark"] .ea-security-icon, html[data-theme="dark"] .ea-manage-action-icon, html[data-theme="dark"] .ea-manage-count { background: #342433; color: #facc15; }
    html[data-theme="dark"] .ea-manage-note { border-color: #364258; }
    html[data-theme="dark"] .ea-auth-empty { border-color: #364258; color: #bbc7d9; }
    @media (prefers-reduced-motion: reduce) { .ea-security-card { transition: none; } .ea-security-card:hover, .ea-security-card:focus-within { transform: none; } }
    html[data-theme="dark"] .ea-reset-body, html[data-theme="dark"] .ea-reset-send, html[data-theme="dark"] .ea-reset-input { background: #111c2f; border-color: #364258; }
    html[data-theme="dark"] .ea-reset-identity { background: #2b2432; }
    html[data-theme="dark"] .ea-reset-identity strong, html[data-theme="dark"] .ea-reset-step h3, html[data-theme="dark"] .ea-reset-input input { color: #f4f6fb; }
    html[data-theme="dark"] .ea-reset-identity small, html[data-theme="dark"] .ea-reset-step p, html[data-theme="dark"] .ea-reset-send small, html[data-theme="dark"] .ea-reset-footer p { color: #bbc7d9; }
    html[data-theme="dark"] .ea-reset-footer { border-color: #364258; }
    html[data-theme="dark"] .ea-stat--button { background: linear-gradient(110deg,#760e20,#9b182c); border-color: #b54152; }
    html[data-theme="dark"] .ea-stat--button:hover, html[data-theme="dark"] .ea-stat--button:focus-visible { background: #facc15; border-color: #facc15; }
    html[data-theme="dark"] .ea-stat--button .ea-stat-arrow, html[data-theme="dark"] .ea-stat--button .ea-icon { color: #fff; }
    html[data-theme="dark"] .ea-stat.ea-stat--button .ea-icon { background: rgba(255,255,255,.16); }
    html[data-theme="dark"] .ea h1, html[data-theme="dark"] .ea-stat-label, html[data-theme="dark"] .ea-stat-value, html[data-theme="dark"] .ea-table td, html[data-theme="dark"] .ea-subhead h2, html[data-theme="dark"] .ea-selection h3, html[data-theme="dark"] .ea-field label { color: #f4f6fb; }
    html[data-theme="dark"] .ea-hero p, html[data-theme="dark"] .ea-stat-note, html[data-theme="dark"] .ea-person small, html[data-theme="dark"] .ea-muted, html[data-theme="dark"] .ea-footer, html[data-theme="dark"] .ea-note { color: #b8c5d8; }
    html[data-theme="dark"] .ea-table th { background: #19263c; color: #c3ccda; }
    html[data-theme="dark"] .ea-modal .ea-table th { background: #19263c; color: #c3ccda; }
    html[data-theme="dark"] .ea-modal .ea-table td { color: #f4f6fb; border-color: #364258; }
    html[data-theme="dark"] .ea-modal .ea-table tbody tr:hover { background: #1a2a40; }
    html[data-theme="dark"] .ea-modal .ea-empty { color: #c3ccda; }
    html[data-theme="dark"] .ea-action-legend { color: #c3ccda; }
    html[data-theme="dark"] .ea-table td, html[data-theme="dark"] .ea-toolbar, html[data-theme="dark"] .ea-footer, html[data-theme="dark"] .ea-directory { border-color: #364258; }
    html[data-theme="dark"] .ea-table tbody tr:hover { background: #1a2a40; }
    html[data-theme="dark"] .ea-search input, html[data-theme="dark"] .ea-select, html[data-theme="dark"] .ea-field input, html[data-theme="dark"] .ea-candidate, html[data-theme="dark"] .ea-selected-profile { background: #17243a; border-color: #45536b; color: #fff; }
    html[data-theme="dark"] .ea-temp-copy { background: #17243a; border-color: #45536b; color: #f8cbd2; }
    html[data-theme="dark"] .ea-temp-copy.is-copied { background: #facc15; border-color: #facc15; color: #70131b; }
    html[data-theme="dark"] .ea-candidate:hover, html[data-theme="dark"] .ea-candidate.is-selected { background: #3b2635; border-color: #facc15; }
    html[data-theme="dark"] .ea-icon, html[data-theme="dark"] .ea-avatar { color: #facc15; background: #2b1e2a; border-color: #4a3443; }
    html[data-theme="dark"] .ea-btn-ghost, html[data-theme="dark"] .ea-back { background: #17243a; color: #facc15; border-color: #8c6a27; }
    html[data-theme="dark"] .ea-icon-action { background: #17243a; color: #facc15; border-color: #8c6a27; }
    html[data-theme="dark"] .ea-badge { background: #123326; color: #93e8b5; }
    html[data-theme="dark"] .ea-badge--primary, html[data-theme="dark"] .ea-badge--pending { background: #3b2d15; color: #facc15; }
    @media (max-width: 750px) { .ea { padding: 12px; } .ea-hero { align-items: flex-start; flex-direction: column; } .ea-stats { grid-template-columns: 1fr; } .ea-toolbar { flex-wrap: wrap; } .ea-select { flex: 1; } .ea-add-grid { grid-template-columns: 1fr; } .ea-directory { border-right: 0; border-bottom: 1px solid #e4e8ef; } .ea-steps { gap: 6px; } .ea-security-grid { grid-template-columns: 1fr; } .ea-manage-body { padding: 16px; } .ea-manage-profile { flex-wrap: wrap; } .ea-manage-profile .ea-badge { margin-left: 0; } }
    @media (max-width: 480px) { .ea-security-grid { grid-template-columns: repeat(2,minmax(0,1fr)); } .ea-dialog--manage .ea-dialog-head { padding: 18px; } .ea-dialog--manage .ea-dialog-head h2 { font-size: 18px; } .ea-reset-passwords { grid-template-columns: 1fr; } .ea-reset-identity { flex-wrap: wrap; } .ea-reset-required { margin-left: 54px; } .ea-reset-footer { flex-direction: column; align-items: stretch; } }
</style>

<div class="ea">
    @include('admin.partials.report-breadcrumb', ['items' => [['label' => 'Developer Tools', 'url' => route('admin.api-testing')], ['label' => 'Emergency Accounts']]])
    <header class="ea-hero">
        <div class="ea-heading"><span class="ea-icon"><x-outline-icon name="shield-check" /></span><div><h1>Emergency Accounts</h1><p>Manage verified fallback access for Super Admin accounts when One Portal is unavailable.</p></div></div>
        <a class="ea-back" href="{{ route('admin.api-testing') }}">← API Dashboard</a>
    </header>
    @if(session('success'))<div class="ea-alert" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="ea-alert ea-alert--error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <section class="ea-stats" aria-label="Emergency account summary">
        <article class="ea-stat"><span class="ea-icon"><x-outline-icon name="users" /></span><div><span class="ea-stat-label">Emergency Accounts</span><strong class="ea-stat-value">{{ $accounts->count() + ($primaryEmail ? 1 : 0) }}</strong><small class="ea-stat-note">Primary and managed access</small></div></article>
        <article class="ea-stat"><span class="ea-icon"><x-outline-icon name="shield-check" /></span><div><span class="ea-stat-label">Managed Accounts</span><strong class="ea-stat-value">{{ $accounts->count() }}</strong><small class="ea-stat-note">Verified Super Admin accounts</small></div></article>
        <button class="ea-stat ea-stat--button ea-sweep" type="button" data-ea-open="passwordRequestsModal" aria-haspopup="dialog"><span class="ea-icon"><x-outline-icon name="clock" /></span><span><span class="ea-stat-label">Password Requests</span><strong class="ea-stat-value">{{ $requests->count() }}</strong><small class="ea-stat-note">Awaiting developer approval</small></span><span class="ea-stat-arrow" aria-hidden="true">›</span></button>
    </section>

    <section class="ea-panel" aria-label="Emergency account directory">
        <div class="ea-toolbar">
            <label class="ea-search"><input id="eaAccountSearch" type="search" placeholder="Search by name or email" aria-label="Search emergency accounts"></label>
            <select class="ea-select" id="eaAccountType" aria-label="Filter account type"><option value="">All Types</option><option value="primary">Primary</option><option value="managed">Managed</option></select>
            <button class="ea-btn ea-sweep" type="button" data-ea-open="addAccountModal">+ Add Account</button>
        </div>
        <div class="ea-table-wrap"><table class="ea-table"><thead><tr><th>Account</th><th>Access Type</th><th>Role</th><th>Status</th><th>Action</th></tr></thead><tbody>
            @if($primaryEmail)<tr data-ea-account-row data-type="primary" data-search="{{ strtolower(($accountNames->get($primaryEmail) ?? '') . ' ' . $primaryEmail) }}"><td><div class="ea-person"><span class="ea-avatar">P</span><span><strong>{{ $accountNames->get($primaryEmail) ?: 'Primary Emergency Account' }}</strong><small>{{ $primaryEmail }}</small></span></div></td><td>Environment fallback</td><td>{{ ucfirst($primaryRole) }}</td><td><span class="ea-badge ea-badge--primary">Configured</span></td><td><button class="ea-btn ea-btn-ghost ea-sweep" type="button" data-ea-open="primaryModal">Manage</button></td></tr>@endif
            @foreach($accounts as $account)
                @php $displayName = $accountNames->get(strtolower($account->email)) ?: 'Emergency Account'; @endphp
                <tr data-ea-account-row data-type="managed" data-search="{{ strtolower($displayName . ' ' . $account->email) }}"><td><div class="ea-person"><span class="ea-avatar">{{ strtoupper(substr($displayName, 0, 1)) }}</span><span><strong>{{ $displayName }}</strong><small>{{ $account->email }}</small></span></div></td><td>Managed account</td><td>{{ ucfirst(str_replace('_', ' ', $account->role)) }}</td><td><span class="ea-badge">Verified</span></td><td><button class="ea-btn ea-btn-ghost ea-sweep" type="button" data-ea-open="manageAccount{{ $account->id }}">Manage</button></td></tr>
            @endforeach
            @if(!$primaryEmail && $accounts->isEmpty())<tr><td colspan="5"><div class="ea-empty">No emergency accounts are configured yet.</div></td></tr>@endif
        </tbody></table></div>
        <footer class="ea-footer"><span id="eaAccountCount">Showing {{ $accounts->count() + ($primaryEmail ? 1 : 0) }} accounts</span><span>Developer approval required for changes</span></footer>
    </section>

</div>

<div class="ea-modal" id="passwordRequestsModal" aria-hidden="true"><section class="ea-dialog ea-dialog--requests" role="dialog" aria-modal="true" aria-labelledby="eaRequestsTitle">
    <header class="ea-dialog-head"><div><h2 id="eaRequestsTitle">Password-Change Requests</h2><p>Review emergency password requests awaiting developer approval.</p></div><button class="ea-close" type="button" data-ea-close aria-label="Close">×</button></header>
    <div class="ea-dialog-body">
        @if($requests->isEmpty())
            <div class="ea-empty">No pending password-change requests.</div>
            <div class="ea-action-legend" aria-label="Available actions when a request arrives"><span><span class="ea-icon-action"><x-outline-icon name="check" /></span> Approve</span><span><span class="ea-icon-action"><x-outline-icon name="x-mark" /></span> Reject</span></div>
        @else
            <div class="ea-table-wrap"><table class="ea-table"><thead><tr><th>Account</th><th>Requested</th><th>Status</th><th>Action</th></tr></thead><tbody>
                @foreach($requests as $changeRequest)<tr><td>{{ $changeRequest->account?->email ?? 'Account unavailable' }}</td><td>{{ $changeRequest->created_at?->format('M d, Y · g:i A') }}</td><td><span class="ea-badge ea-badge--pending">Pending</span></td><td><div class="ea-action-icons"><button class="ea-icon-action ea-sweep" type="button" data-ea-open="requestModal{{ $changeRequest->id }}" title="Approve request" aria-label="Approve password-change request for {{ $changeRequest->account?->email }}"><x-outline-icon name="check" /></button><form method="POST" action="{{ route('admin.emergency-accounts.requests.reject', $changeRequest) }}" data-ea-reject-form>@csrf @method('PUT')<button class="ea-icon-action ea-sweep" type="submit" title="Reject request" aria-label="Reject password-change request for {{ $changeRequest->account?->email }}"><x-outline-icon name="x-mark" /></button></form></div></td></tr>@endforeach
            </tbody></table></div>
        @endif
    </div>
</section></div>

<div class="ea-modal" id="addAccountModal" aria-hidden="true"><section class="ea-dialog" role="dialog" aria-modal="true" aria-labelledby="eaAddTitle">
    <header class="ea-dialog-head"><div><h2 id="eaAddTitle">Add Emergency Account</h2><p>Select a Super Admin, verify their email, and set a temporary emergency password.</p></div><button class="ea-close ea-sweep" type="button" data-ea-close aria-label="Close" title="Close"><x-outline-icon name="x-mark" /></button></header>
    <div class="ea-steps"><span class="ea-step" data-ea-add-step="send"><b>1</b> Select Super Admin</span><span class="ea-step" data-ea-add-step="otp"><b>2</b> Verify Email OTP</span><span class="ea-step" data-ea-add-step="password"><b>3</b> Temporary Password</span></div>
    <div class="ea-dialog-body"><div class="ea-add-grid"><div class="ea-directory"><label class="ea-field"><span class="ea-stat-label">Search Account</span><input id="eaCandidateSearch" type="search" placeholder="Search by name or email" aria-label="Search Super Admin accounts"></label><p class="ea-note">Active Super Admin accounts from the Users table.</p><div class="ea-directory-list" id="eaCandidateList">
        @forelse($candidates as $candidate)<button class="ea-candidate" type="button" data-ea-candidate data-email="{{ $candidate->email }}" data-name="{{ $candidate->name ?: trim($candidate->first_name . ' ' . $candidate->last_name) }}" data-search="{{ strtolower(($candidate->name ?? '') . ' ' . $candidate->email) }}"><span class="ea-avatar">{{ strtoupper(substr($candidate->name ?: $candidate->email, 0, 1)) }}</span><span><strong>{{ $candidate->name ?: trim($candidate->first_name . ' ' . $candidate->last_name) }}</strong><small>{{ $candidate->email }}</small></span></button>@empty<div class="ea-empty">No active Super Admin accounts found.</div>@endforelse
    </div></div><div class="ea-selection"><h3>Selected Profile</h3><div class="ea-selection-empty" id="eaSelectionEmpty">No user selected yet</div><div id="eaSelectionForm" hidden><div class="ea-selected-profile"><strong id="eaSelectedName"></strong><small id="eaSelectedEmail"></small><small>Super Admin · Active</small></div>
        <div id="eaAddSendStep"><form method="POST" action="{{ route('admin.emergency-accounts.otp') }}" id="eaAddOtpForm">@csrf<input type="hidden" name="action" value="add"><input type="hidden" name="target" id="eaAddOtpTarget"><button class="ea-btn ea-btn-ghost" type="submit">Send OTP to Selected Email</button></form><p class="ea-note">A six-digit code will be sent to this account's email.</p></div>
        <div id="eaAddVerifyStep" hidden><p class="ea-note">Enter the code sent to <strong id="eaVerifyEmailLabel"></strong>. The password fields unlock only after verification.</p><form method="POST" action="{{ route('admin.emergency-accounts.otp.verify') }}" id="eaAddVerifyForm" autocomplete="off">@csrf<input type="hidden" name="email" id="eaVerifyEmail"><input type="hidden" name="otp" id="eaAddOtp"><div class="ea-field"><label id="eaAddOtpLabel" for="eaAddOtpDigit1">Email OTP</label><div class="ea-otp-digits" role="group" aria-labelledby="eaAddOtpLabel">@for($digit = 1; $digit <= 6; $digit++)<input id="eaAddOtpDigit{{ $digit }}" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" autocomplete="{{ $digit === 1 ? 'one-time-code' : 'off' }}" aria-label="Digit {{ $digit }}" data-ea-otp-digit>@endfor</div><p class="ea-otp-error" id="eaAddOtpError" role="alert"></p></div><button class="ea-btn" type="submit">Confirm OTP</button></form><form method="POST" action="{{ route('admin.emergency-accounts.otp') }}">@csrf<input type="hidden" name="action" value="add"><input type="hidden" name="target" id="eaResendOtpTarget"><button class="ea-btn ea-btn-ghost" type="submit">Resend OTP</button></form></div>
        <div id="eaAddPasswordStep" hidden><p class="ea-note">A strong temporary password is generated automatically. You can edit it before adding the account. The owner must change it after their first MFA verification.</p><form method="POST" action="{{ route('admin.emergency-accounts.store') }}" autocomplete="off">@csrf<input type="hidden" name="email" id="eaAddEmail"><div class="ea-field"><label for="eaAddPassword">Temporary emergency password</label><div class="ea-temp-password-row"><div class="ea-temp-password-wrap"><input id="eaAddPassword" name="password" type="password" minlength="12" maxlength="255" required autocomplete="new-password" spellcheck="false"><button class="ea-temp-eye" type="button" id="eaShowTemporaryPassword" aria-label="Show temporary password" title="Show password" aria-pressed="false"><x-outline-icon name="eye" /></button></div><button class="ea-temp-copy ea-sweep" type="button" id="eaCopyTemporaryPassword" aria-label="Copy temporary password" title="Copy password"><x-outline-icon name="clipboard-document-list" /></button></div></div><div class="ea-temp-tools"><button class="ea-btn ea-btn-ghost" type="button" id="eaGenerateTemporaryPassword">Generate New</button></div><p class="ea-note ea-temp-status" id="eaTemporaryPasswordStatus" role="status" aria-live="polite"></p><button class="ea-btn" type="submit">Add Emergency Account</button></form></div>
    </div></div></div></div>
</section></div>

@if($primaryEmail)
    @include('admin.partials.emergency-account-manage-modal', [
        'modalId' => 'primaryModal', 'modalTitleId' => 'eaPrimaryTitle', 'email' => $primaryEmail,
        'accountTitle' => $accountNames->get($primaryEmail) ?: 'Primary Emergency Account',
        'accountSubtitle' => 'Environment Fallback', 'statusText' => 'Configured',
        'authenticator' => $primaryAuthenticator, 'authenticatorTarget' => 'primary',
        'removeModalId' => null, 'primary' => true,
    ])
@endif

@foreach($accounts as $account)
    @include('admin.partials.emergency-account-manage-modal', [
        'modalId' => 'manageAccount' . $account->id, 'modalTitleId' => 'eaManageTitle' . $account->id,
        'email' => $account->email, 'accountTitle' => $accountNames->get(strtolower($account->email)) ?: 'Emergency Account',
        'accountSubtitle' => 'Managed Emergency Access', 'statusText' => 'Active',
        'authenticator' => $accountAuthenticators->get($account->id), 'authenticatorTarget' => $account->id,
        'removeModalId' => 'manageRemoveModal' . $account->id, 'primary' => false,
    ])
    <div class="ea-modal" id="manageRemoveModal{{ $account->id }}" aria-hidden="true"><section class="ea-dialog ea-dialog--small" role="dialog" aria-modal="true" aria-labelledby="eaManageRemoveTitle{{ $account->id }}"><header class="ea-dialog-head"><div><h2 id="eaManageRemoveTitle{{ $account->id }}">Remove Emergency Access</h2><p>{{ $account->email }}</p></div><button class="ea-close ea-sweep" type="button" data-ea-close aria-label="Close">×</button></header><div class="ea-dialog-body"><p class="ea-note">Remove emergency access for <strong>{{ $accountNames->get(strtolower($account->email)) ?: $account->email }}</strong>? The regular CareSync account will remain active.</p><form method="POST" action="{{ route('admin.emergency-accounts.destroy', $account) }}">@csrf @method('DELETE')<div class="ea-form-actions"><button class="ea-btn ea-btn-ghost" type="button" data-ea-close>Cancel</button><button class="ea-btn ea-btn-danger ea-sweep" type="submit">Confirm Remove Access</button></div></form></div></section></div>
@endforeach

@foreach($requests as $changeRequest)
<div class="ea-modal ea-approval-modal" id="requestModal{{ $changeRequest->id }}" aria-hidden="true">
    <section class="admin-logout-confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="eaRequestTitle{{ $changeRequest->id }}" aria-describedby="eaRequestCopy{{ $changeRequest->id }}">
        <span class="admin-logout-confirm-icon" aria-hidden="true"><x-outline-icon name="shield-check" /></span>
        <h2 class="admin-logout-confirm-title" id="eaRequestTitle{{ $changeRequest->id }}">Approve Password Change?</h2>
        <p class="admin-logout-confirm-copy" id="eaRequestCopy{{ $changeRequest->id }}">
            <span class="admin-logout-confirm-copy-line">{{ $changeRequest->account?->email }}</span>
            <span class="admin-logout-confirm-copy-line is-supporting">The account owner will have 24 hours to verify their email and set a new emergency password.</span>
        </p>
        <div class="admin-logout-confirm-actions">
            <form method="POST" action="{{ route('admin.emergency-accounts.requests.approve', $changeRequest) }}">
                @csrf @method('PUT')
                <button class="admin-logout-confirm-btn is-primary" type="submit"><span>Approve Request</span></button>
            </form>
            <button class="admin-logout-confirm-btn is-secondary" type="button" data-ea-close><span>Cancel</span></button>
        </div>
    </section>
</div>
@endforeach

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.ea-modal .ea-btn').forEach(button => button.classList.add('ea-sweep'));
    document.querySelectorAll('[data-ea-reject-form]').forEach(form => form.addEventListener('submit', event => {
        if (!window.confirm('Reject this emergency password-change request?')) event.preventDefault();
    }));
    const modals = Array.from(document.querySelectorAll('.ea-modal'));
    const open = (id) => { const modal = document.getElementById(id); if (!modal) return; modals.forEach(item => { if (item !== modal) { item.classList.remove('is-open'); item.setAttribute('aria-hidden', 'true'); } }); modal.classList.add('is-open'); modal.setAttribute('aria-hidden', 'false'); document.body.style.overflow = 'hidden'; if (id === 'addAccountModal' && !document.getElementById('eaAddPasswordStep').hidden && !temporaryPassword.value) generateTemporaryPassword(); (id === 'addAccountModal' && !document.getElementById('eaAddVerifyStep').hidden ? otpDigits[0] : modal.querySelector('button, input'))?.focus(); };
    const close = (modal) => { if (modal.id === 'addAccountModal') { temporaryPassword.value = ''; temporaryPassword.type = 'password'; showTemporaryPassword.classList.remove('is-active'); showTemporaryPassword.setAttribute('aria-pressed', 'false'); showTemporaryPassword.setAttribute('aria-label', 'Show temporary password'); showTemporaryPassword.title = 'Show password'; resetCopyFeedback(); temporaryPasswordStatus.textContent = ''; clearOtp(); } modal.classList.remove('is-open'); modal.setAttribute('aria-hidden', 'true'); if (!modals.some(item => item.classList.contains('is-open'))) document.body.style.overflow = ''; };
    document.querySelectorAll('[data-ea-open]').forEach(button => button.addEventListener('click', () => open(button.dataset.eaOpen)));
    document.querySelectorAll('[data-ea-close]').forEach(button => button.addEventListener('click', () => close(button.closest('.ea-modal'))));
    modals.forEach(modal => modal.addEventListener('click', event => { if (event.target === modal) close(modal); }));
    document.addEventListener('keydown', event => { if (event.key === 'Escape') modals.filter(modal => modal.classList.contains('is-open')).forEach(close); });
    const accountSearch = document.getElementById('eaAccountSearch');
    const accountType = document.getElementById('eaAccountType');
    const filterAccounts = () => { let visible = 0; document.querySelectorAll('[data-ea-account-row]').forEach(row => { const match = row.dataset.search.includes(accountSearch.value.trim().toLowerCase()) && (!accountType.value || row.dataset.type === accountType.value); row.hidden = !match; if (match) visible++; }); document.getElementById('eaAccountCount').textContent = `Showing ${visible} account${visible === 1 ? '' : 's'}`; };
    accountSearch.addEventListener('input', filterAccounts); accountType.addEventListener('change', filterAccounts);
    const candidates = Array.from(document.querySelectorAll('[data-ea-candidate]'));
    document.getElementById('eaCandidateSearch').addEventListener('input', event => { const query = event.target.value.trim().toLowerCase(); candidates.forEach(candidate => { candidate.hidden = !candidate.dataset.search.includes(query); }); });
    const verifiedEmail = @json($verifiedAddEmail);
    const previousStage = @json(session('ea_add_stage', ''));
    const previousTarget = @json(old('target', old('email', '')));
    const otpDigits = Array.from(document.querySelectorAll('[data-ea-otp-digit]'));
    const otpValue = document.getElementById('eaAddOtp');
    const otpError = document.getElementById('eaAddOtpError');
    const syncOtp = () => {
        otpValue.value = otpDigits.map(input => input.value).join('');
        if (otpValue.value.length === 6) otpError.textContent = '';
    };
    const clearOtp = () => { otpDigits.forEach(input => { input.value = ''; }); otpValue.value = ''; otpError.textContent = ''; };
    const fillOtp = (start, text) => {
        const incoming = text.replace(/\D/g, '').slice(0, otpDigits.length - start);
        if (!incoming) { otpDigits[start].value = ''; syncOtp(); return; }
        [...incoming].forEach((digit, offset) => { otpDigits[start + offset].value = digit; });
        syncOtp();
        otpDigits[Math.min(start + incoming.length, otpDigits.length - 1)].focus();
    };
    otpDigits.forEach((input, index) => {
        input.addEventListener('input', () => {
            const value = input.value.replace(/\D/g, '');
            if (value.length > 1) { fillOtp(index, value); return; }
            input.value = value;
            syncOtp();
            if (value && index < otpDigits.length - 1) otpDigits[index + 1].focus();
        });
        input.addEventListener('paste', event => { event.preventDefault(); fillOtp(index, event.clipboardData?.getData('text') || ''); });
        input.addEventListener('keydown', event => {
            if (event.key === 'Backspace' && !input.value && index > 0) { event.preventDefault(); otpDigits[index - 1].value = ''; otpDigits[index - 1].focus(); syncOtp(); }
            if (event.key === 'ArrowLeft' && index > 0) { event.preventDefault(); otpDigits[index - 1].focus(); }
            if (event.key === 'ArrowRight' && index < otpDigits.length - 1) { event.preventDefault(); otpDigits[index + 1].focus(); }
        });
        input.addEventListener('focus', () => input.select());
    });
    document.getElementById('eaAddVerifyForm').addEventListener('submit', event => {
        syncOtp();
        if (otpValue.value.length === 6) return;
        event.preventDefault();
        otpError.textContent = 'Enter all six digits to continue.';
        (otpDigits.find(input => !input.value) || otpDigits[0]).focus();
    });
    const temporaryPassword = document.getElementById('eaAddPassword');
    const temporaryPasswordStatus = document.getElementById('eaTemporaryPasswordStatus');
    const showTemporaryPassword = document.getElementById('eaShowTemporaryPassword');
    const copyTemporaryPassword = document.getElementById('eaCopyTemporaryPassword');
    const resetCopyFeedback = () => { copyTemporaryPassword.classList.remove('is-copied'); copyTemporaryPassword.setAttribute('aria-label', 'Copy temporary password'); copyTemporaryPassword.title = 'Copy password'; };
    let selectedEmail = '';
    const generateTemporaryPassword = () => {
        if (!window.crypto?.getRandomValues) {
            temporaryPasswordStatus.textContent = 'Automatic generation is unavailable in this browser. Enter a strong password manually.';
            return;
        }
        const groups = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@#$%&*?'];
        const alphabet = groups.join('');
        const randomIndex = length => window.crypto.getRandomValues(new Uint32Array(1))[0] % length;
        const characters = groups.map(group => group[randomIndex(group.length)]);
        while (characters.length < 20) characters.push(alphabet[randomIndex(alphabet.length)]);
        for (let index = characters.length - 1; index > 0; index--) {
            const other = randomIndex(index + 1);
            [characters[index], characters[other]] = [characters[other], characters[index]];
        }
        temporaryPassword.value = characters.join('');
        resetCopyFeedback();
        temporaryPasswordStatus.textContent = 'Generated. Copy this password before adding the account.';
    };
    document.getElementById('eaGenerateTemporaryPassword').addEventListener('click', generateTemporaryPassword);
    temporaryPassword.addEventListener('input', resetCopyFeedback);
    showTemporaryPassword.addEventListener('click', () => {
        const visible = temporaryPassword.type === 'password';
        temporaryPassword.type = visible ? 'text' : 'password';
        showTemporaryPassword.classList.toggle('is-active', visible);
        showTemporaryPassword.setAttribute('aria-pressed', String(visible));
        showTemporaryPassword.setAttribute('aria-label', visible ? 'Hide temporary password' : 'Show temporary password');
        showTemporaryPassword.title = visible ? 'Hide password' : 'Show password';
    });
    copyTemporaryPassword.addEventListener('click', async () => {
        if (!temporaryPassword.value) return;
        try {
            await navigator.clipboard.writeText(temporaryPassword.value);
            copyTemporaryPassword.classList.add('is-copied');
            copyTemporaryPassword.setAttribute('aria-label', 'Temporary password copied');
            copyTemporaryPassword.title = 'Copied';
            temporaryPasswordStatus.textContent = 'Copied. Share it securely with the account owner.';
        } catch {
            temporaryPasswordStatus.textContent = 'Copy is unavailable. Use the eye icon to show and copy the password manually.';
        }
    });
    const showAddStage = stage => {
        document.getElementById('eaAddSendStep').hidden = stage !== 'send';
        document.getElementById('eaAddVerifyStep').hidden = stage !== 'otp';
        document.getElementById('eaAddPasswordStep').hidden = stage !== 'password';
        if (stage === 'password' && !temporaryPassword.value) generateTemporaryPassword();
        document.querySelectorAll('[data-ea-add-step]').forEach(step => step.classList.toggle('is-active', step.dataset.eaAddStep === stage));
    };
    const selectCandidate = candidate => {
        if (selectedEmail && selectedEmail !== candidate.dataset.email.toLowerCase()) { temporaryPassword.value = ''; clearOtp(); }
        selectedEmail = candidate.dataset.email.toLowerCase();
        candidates.forEach(item => item.classList.toggle('is-selected', item === candidate));
        document.getElementById('eaSelectedName').textContent = candidate.dataset.name;
        document.getElementById('eaSelectedEmail').textContent = candidate.dataset.email;
        document.getElementById('eaVerifyEmailLabel').textContent = candidate.dataset.email;
        document.getElementById('eaAddEmail').value = candidate.dataset.email;
        document.getElementById('eaVerifyEmail').value = candidate.dataset.email;
        document.getElementById('eaAddOtpTarget').value = candidate.dataset.email;
        document.getElementById('eaResendOtpTarget').value = candidate.dataset.email;
        document.getElementById('eaSelectionEmpty').hidden = true;
        document.getElementById('eaSelectionForm').hidden = false;
        const email = candidate.dataset.email.toLowerCase();
        showAddStage(verifiedEmail && verifiedEmail.toLowerCase() === email ? 'password' : previousStage === 'otp' && previousTarget.toLowerCase() === email ? 'otp' : 'send');
    };
    candidates.forEach(candidate => candidate.addEventListener('click', () => selectCandidate(candidate)));
    showAddStage('send');
    const restoredEmail = previousTarget || verifiedEmail;
    if (restoredEmail) { const selected = candidates.find(candidate => candidate.dataset.email.toLowerCase() === restoredEmail.toLowerCase()); if (selected) { selectCandidate(selected); open('addAccountModal'); } }
    const previousModal = @json(session('ea_modal', ''));
    if (previousModal) open(previousModal);
});
</script>
@endsection
