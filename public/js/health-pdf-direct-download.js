(() => {
    'use strict';
    const card = document.getElementById('healthFormsExportCard');
    const modal = document.getElementById('healthPdfDownloadModal');
    if (!card || !modal) return;
    const dialog = modal.querySelector('[role="dialog"]');
    const title = document.getElementById('healthPdfDownloadTitle');
    const message = document.getElementById('healthPdfDownloadMessage');
    const save = document.getElementById('healthPdfDirectSave');
    const progressSection = document.getElementById('healthPdfProgressSection');
    const progressLabel = document.getElementById('healthPdfProgressLabel');
    const progressStatus = document.getElementById('healthPdfProgressStatus');
    const progressTrack = document.getElementById('healthPdfProgressTrack');
    const hint = document.getElementById('healthPdfDownloadHint');
    const heading = document.getElementById('healthPdfDownloadHeading');
    const formatBadge = document.getElementById('healthExportFormatBadge');
    const summary = card.querySelector('summary');
    const copy = card.querySelector('.export-card-copy');
    let active = false, objectUrl = null, filename = '', readyUrl = '';
    const formats = {
        pdf: {label: 'PDF', badge: 'PDF', extension: 'pdf', mime: 'application/pdf'},
        xlsx: {label: 'Excel', badge: 'XLS', extension: 'xlsx', mime: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'},
    };
    const open = () => {
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        modal.querySelector('[data-close-health-download]').focus();
    };
    const close = () => {
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        // Hiding this dialog does not abort the ongoing HTTP request.
        summary.focus();
    };
    modal.addEventListener('click', event => {
        if (event.target === modal || event.target.closest('[data-close-health-download]')) close();
    });
    modal.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); close(); }
        if (event.key === 'Tab') {
            const choices = [...dialog.querySelectorAll('button, a[href]')].filter(el => el.getClientRects().length);
            const first = choices[0], last = choices[choices.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    summary.addEventListener('click', event => {
        if (active) { event.preventDefault(); open(); }
    });
    card.querySelectorAll('[data-health-export-download]').forEach(link => {
        link.addEventListener('click', async event => {
            event.preventDefault();
            card.open = false;
            if (active) { open(); return; }
            // Reopening the same completed export only shows its Download button.
            if (objectUrl && readyUrl === link.href) { open(); return; }
            if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
            readyUrl = '';
            const formatKey = link.dataset.healthExportDownload;
            const format = formats[formatKey];
            if (!format) return;
            active = true;
            card.classList.add('is-exporting');
            summary.setAttribute('aria-busy', 'true');
            if (copy) copy.textContent = 'Exporting…';
            dialog.classList.remove('is-settled');
            dialog.dataset.exportFormat = formatKey;
            heading.textContent = `${format.label} Export`;
            formatBadge.textContent = format.badge;
            title.textContent = `Preparing your ${format.label}${formatKey === 'xlsx' ? ' file' : ''}...`;
            message.textContent = 'Please wait while we prepare your document.';
            save.textContent = `Download ${format.label}`;
            progressTrack.setAttribute('aria-label', `${format.label} export progress`);
            progressSection.hidden = false;
            progressLabel.textContent = 'Generating document';
            progressStatus.textContent = 'Please wait';
            progressTrack.removeAttribute('aria-valuenow');
            progressTrack.setAttribute('aria-valuetext', 'Generating document');
            hint.textContent = 'A Download button will appear when your file is ready.';
            save.hidden = true;
            save.removeAttribute('href');
            open();
            try {
                const response = await fetch(link.href, {credentials: 'same-origin', headers: {'Accept': `application/json, ${format.mime}`, 'X-Requested-With': 'XMLHttpRequest'}, cache: 'no-store'});
                if (!response.ok) {
                    const error = await response.json().catch(() => ({}));
                    throw new Error(response.status === 401 || response.status === 419 ? 'Your session expired. Sign in again before retrying.'
                        : (response.status === 403 ? 'You do not have permission to export this report.' : error.message || 'The file could not be generated. Please try again.'));
                }
                if (!(response.headers.get('Content-Type') || '').toLowerCase().includes(format.mime)) {
                    throw new Error(`The server did not return an export file. Please check your session and try again.`);
                }
                const blob = await response.blob();
                const disposition = response.headers.get('Content-Disposition') || '';
                filename = disposition.match(/filename="([^"]+)"/i)?.[1]?.replace(/[\\/]/g, '_') || `health-forms.${format.extension}`;
                objectUrl = URL.createObjectURL(blob);
                readyUrl = link.href;
                save.href = objectUrl;
                save.download = filename;
                save.hidden = false;
                dialog.classList.add('is-settled');
                title.textContent = `${format.label} ready`;
                message.textContent = `Click Download ${format.label} below to save your document.`;
                progressLabel.textContent = 'Document ready';
                progressStatus.textContent = 'Complete';
                progressTrack.setAttribute('aria-valuenow', '100');
                progressTrack.setAttribute('aria-valuetext', `${format.label} ready`);
                hint.textContent = 'Your document is ready to save.';
                if (copy) copy.textContent = `${format.label} ready`;
                // No automatic download or new tab. Only the user's Download button click saves the file.
            } catch (error) {
                dialog.classList.add('is-settled');
                title.textContent = 'Export needs attention';
                message.textContent = error.message || 'The export could not be completed. Please try again.';
                progressSection.hidden = true;
                hint.textContent = `Close this dialog and select ${format.label} Export to try again.`;
                if (copy) copy.textContent = 'Export failed — retry';
                open();
            } finally {
                active = false;
                card.classList.remove('is-exporting');
                summary.removeAttribute('aria-busy');
            }
        });
    });
    window.addEventListener('beforeunload', event => {
        if (active) { event.preventDefault(); event.returnValue = ''; }
    });
    window.addEventListener('pagehide', () => { if (objectUrl) URL.revokeObjectURL(objectUrl); });
})();
