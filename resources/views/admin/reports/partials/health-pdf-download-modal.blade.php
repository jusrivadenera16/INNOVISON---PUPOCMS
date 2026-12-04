@push('styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .health-export-spinner { display: none; width: 22px; height: 22px; border: 3px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: healthExportSpin .9s linear infinite; }
    [data-report-export-card].is-exporting .export-card-icon > svg, #healthFormsExportCard.is-exporting .export-card-icon > svg { display: none; }
    [data-report-export-card].is-exporting .health-export-spinner, #healthFormsExportCard.is-exporting .health-export-spinner { display: inline-block; }
    #healthPdfDownloadModal[hidden] { display: none !important; }
    #healthPdfDownloadModal { position: fixed; inset: 0; z-index: 2147483000; display: grid; place-items: center; padding: 18px; background: rgba(15,23,42,.6); backdrop-filter: blur(5px); }
    .health-download-dialog { position: relative; width: min(420px, 100%); max-height: calc(100dvh - 36px); overflow-y: auto; padding: 12px 14px; border: 1px solid #e6e0e8; border-radius: 14px; background: #fff; color: #4b4c66; box-shadow: 0 24px 70px #0004; }
    .health-download-header { display: flex; align-items: center; gap: 12px; padding-right: 30px; }
    .health-download-pdf-icon { display: grid; place-items: center; flex: 0 0 42px; width: 42px; height: 42px; border-radius: 10px; background: #f0dce2; }
    .health-download-pdf-icon svg { width: 27px; height: 32px; }
    .health-download-dialog[data-export-format="xlsx"] .health-download-pdf-icon { background: #e2f1e7; }
    .health-download-dialog[data-export-format="xlsx"] .health-download-file-paper { fill: #166534; }
    .health-download-dialog[data-export-format="xlsx"] .health-download-file-fold { fill: #a4cbb2; }
    .health-download-header h2 { margin: 0; padding: 5px 0 5px 12px; border-left: 1px solid #ddd8e4; color: #800c16; font-size: 20px; line-height: 1.2; font-weight: 800; }
    .health-download-body { padding: 10px 2px 0; }
    .health-download-dialog .health-export-spinner { display: block; margin: 0 auto 8px; color: #860d19; width: 34px; height: 34px; border-width: 3px; border-color: #eed5dd; border-top-color: #860d19; border-left-color: #860d19; }
    .health-download-dialog.is-settled .health-export-spinner { display: none; }
    #healthPdfDownloadTitle { margin: 8px 0 5px; color: #800c16; text-align: center; font-size: 20px; font-weight: 800; line-height: 1.3; }
    #healthPdfDownloadMessage { margin: 0; color: #4b4c66; text-align: center; font-size: 13px; line-height: 1.5; }
    .health-download-progress-section { margin-top: 12px; }
    .health-download-progress-labels { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 6px; color: #800c16; font-size: 12px; line-height: 1.4; }
    .health-download-progress-labels strong { font-weight: 800; }
    .health-download-progress-labels > span { flex: 0 0 auto; white-space: nowrap; }
    .health-download-progress-track { position: relative; height: 18px; overflow: hidden; border-radius: 999px; background: #f0dce2; color: #70131b; }
    #healthPdfProgressFill { display: block; width: 100%; height: 100%; appearance: none; border: 0; border-radius: inherit; background: #f0dce2; color: #810b15; }
    #healthPdfProgressFill::-webkit-progress-bar { background: #f0dce2; border-radius: 999px; }
    #healthPdfProgressFill::-webkit-progress-value { background: #810b15; border-radius: 999px; }
    #healthPdfProgressFill::-moz-progress-bar { background: #810b15; border-radius: 999px; }
    #healthPdfProgressPercent { position: absolute; inset: 0; display: grid; place-items: center; color: inherit; font-size: 10px; font-weight: 800; line-height: 18px; pointer-events: none; }
    .health-download-progress-track.is-past-half { color: #fff; }
    #healthPdfDownloadHint { margin: 8px 0 12px; color: #4b4c66; font-size: 12px; line-height: 1.5; }
    .health-download-footer { display: flex; align-items: center; gap: 8px; margin: 0; padding: 10px 2px 0; border-top: 1px solid #ddd8e4; color: #5c5d77; font-size: 12px; line-height: 1.5; }
    .health-download-footer svg { width: 17px; height: 17px; flex: 0 0 17px; }
    .health-download-close { position: absolute; right: 10px; top: 10px; display: grid; place-items: center; width: 30px; height: 30px; border: 1px solid #ddd8e4; border-radius: 50%; background: transparent; color: #303146; cursor: pointer; }
    .health-download-close svg { width: 19px; height: 19px; stroke: currentColor; }
    .health-download-dialog a { display: flex; width: fit-content; margin: 10px auto 12px; padding: 9px 14px; border: 1px solid #70131b; border-radius: 8px; background: #70131b; color: white !important; text-decoration: none; font-size: 12px; font-weight: 800; }
    .health-download-dialog a[hidden] { display: none; }
    .health-download-close:hover, .health-download-close:focus-visible, .health-download-dialog a:hover, .health-download-dialog a:focus-visible { background: #facc15; color: #70131b !important; border-color: #facc15; outline: 2px solid #facc15; }
    html[data-theme="dark"] .health-download-dialog { background: #101a2d; color: #f8fafc; border-color: #4d3441; }
    html[data-theme="dark"] .health-download-header h2, html[data-theme="dark"] #healthPdfDownloadTitle, html[data-theme="dark"] .health-download-progress-labels { color: #facc15; }
    html[data-theme="dark"] .health-download-header h2, html[data-theme="dark"] .health-download-footer { border-color: #34445c; }
    html[data-theme="dark"] #healthPdfDownloadMessage, html[data-theme="dark"] #healthPdfDownloadHint, html[data-theme="dark"] .health-download-footer { color: #cbd5e1; }
    html[data-theme="dark"] .health-download-close { color: #f8fafc; border-color: #46546b; }
    html[data-theme="dark"] .health-download-pdf-icon { background: #46232d; }
    html[data-theme="dark"] .health-download-dialog[data-export-format="xlsx"] .health-download-pdf-icon { background: #19392d; }
    html[data-theme="dark"] .health-download-progress-track { background: #344258; color: #f8fafc; }
    html[data-theme="dark"] #healthPdfProgressFill { background: #344258; color: #facc15; }
    html[data-theme="dark"] #healthPdfProgressFill::-webkit-progress-bar { background: #344258; }
    html[data-theme="dark"] #healthPdfProgressFill::-webkit-progress-value { background: #facc15; }
    html[data-theme="dark"] #healthPdfProgressFill::-moz-progress-bar { background: #facc15; }
    html[data-theme="dark"] .health-download-progress-track.is-past-half { color: #70131b; }
    html[data-theme="dark"] .health-download-dialog .health-export-spinner { border-color: #344258; border-top-color: #facc15; border-left-color: #facc15; }
    @keyframes healthExportSpin { to { transform: rotate(360deg); } }
    @media (max-width: 420px) {
        .health-download-header { gap: 10px; }
        .health-download-header h2 { padding-left: 10px; font-size: 19px; }
        #healthPdfDownloadTitle { font-size: 19px; }
    }
    @media (prefers-reduced-motion: reduce) { .health-export-spinner, .health-download-progress-track::before { animation: none; } }
</style>
@endpush
<div id="healthPdfDownloadModal" hidden aria-hidden="true">
    <section class="health-download-dialog" role="dialog" aria-modal="true" aria-labelledby="healthPdfDownloadHeading" aria-describedby="healthPdfDownloadMessage healthPdfDownloadFooter" tabindex="-1">
        <button type="button" class="health-download-close" data-close-health-download aria-label="Close download progress"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button>
        <header class="health-download-header">
            <span class="health-download-pdf-icon" aria-hidden="true">
                <svg viewBox="0 0 36 42" xmlns="http://www.w3.org/2000/svg"><path class="health-download-file-paper" d="M5 1h17l10 10v27a3 3 0 0 1-3 3H5a3 3 0 0 1-3-3V4a3 3 0 0 1 3-3Z" fill="#800c16"/><path class="health-download-file-fold" d="M22 1v10h10" fill="#c9a1aa" stroke="white" stroke-width=".8"/><text id="healthExportFormatBadge" x="6" y="31" fill="white" font-family="Arial, sans-serif" font-size="12" font-weight="700">PDF</text></svg>
            </span>
            <h2 id="healthPdfDownloadHeading">PDF Export</h2>
        </header>
        <div class="health-download-body">
            <span class="health-export-spinner" aria-hidden="true"></span>
            <h3 id="healthPdfDownloadTitle">Preparing your PDF...</h3>
            <p id="healthPdfDownloadMessage" role="status" aria-live="polite">Please wait while we prepare your document.</p>
            <div class="health-download-progress-section" id="healthPdfProgressSection">
                <div class="health-download-progress-labels"><strong id="healthPdfProgressLabel">Generating document</strong><span id="healthPdfProgressStatus">Please wait</span></div>
                <div class="health-download-progress-track" id="healthPdfProgressTrack" role="progressbar" aria-label="PDF export progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-valuetext="Generating document">
                    <progress id="healthPdfProgressFill" max="100" value="0" aria-hidden="true"></progress>
                    <span id="healthPdfProgressPercent" aria-hidden="true">0%</span>
                </div>
            </div>
            <p id="healthPdfDownloadHint">A Download button will appear when your file is ready.</p>
            <a id="healthPdfDirectSave" hidden>Download PDF</a>
        </div>
        <p class="health-download-footer" id="healthPdfDownloadFooter"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 10v7m0-11v1"/></svg><span>You can safely close this dialog.</span></p>
    </section>
</div>
