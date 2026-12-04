(() => {
    'use strict';
    const modal = document.getElementById('healthPdfDownloadModal');
    const links = [...document.querySelectorAll('[data-report-export], [data-health-export-download]')];
    if (!links.length || !modal) return;
    const get = id => document.getElementById(id);
    const dialog = modal.querySelector('[role="dialog"]');
    const title = get('healthPdfDownloadTitle'), message = get('healthPdfDownloadMessage'), save = get('healthPdfDirectSave');
    const section = get('healthPdfProgressSection'), label = get('healthPdfProgressLabel'), status = get('healthPdfProgressStatus');
    const track = get('healthPdfProgressTrack'), fill = get('healthPdfProgressFill'), percent = get('healthPdfProgressPercent');
    const hint = get('healthPdfDownloadHint'), heading = get('healthPdfDownloadHeading'), badge = get('healthExportFormatBadge');
    const originals = new WeakMap();
    let active = null, current = null, returnFocus = null;
    const formats = {
        pdf: {label: 'PDF', badge: 'PDF', extension: 'pdf', mime: 'application/pdf'},
        xlsx: {label: 'Excel', badge: 'XLS', extension: 'xlsx', mime: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'},
        csv: {label: 'CSV', badge: 'CSV', extension: 'csv', mime: 'text/csv'},
    };
    const ownerOf = link => link.closest('[data-report-export-card], #healthFormsExportCard') || link;
    const focusTarget = state => state?.card.querySelector('summary') || state?.trigger;
    const setCopy = (state, text) => {
        const copy = state.card.querySelector('.export-card-copy, [data-export-copy]');
        if (!copy) return;
        if (!originals.has(copy)) originals.set(copy, copy.textContent);
        copy.textContent = text === null ? originals.get(copy) : text;
    };
    const open = () => {
        modal.hidden = false; modal.setAttribute('aria-hidden', 'false');
        modal.querySelector('[data-close-health-download]').focus();
    };
    const close = () => {
        modal.hidden = true; modal.setAttribute('aria-hidden', 'true');
        // Closing the dialog does not cancel generation or transfer.
        (returnFocus || focusTarget(current))?.focus();
    };
    const update = (state, value, text) => {
        if (current !== state) return;
        state.percent = Math.max(state.percent, Math.min(100, Math.max(0, Math.floor(Number(value) || 0))));
        fill.value = state.percent; percent.textContent = state.percent + '%';
        track.setAttribute('aria-valuenow', String(state.percent));
        track.setAttribute('aria-valuetext', state.percent + '% - ' + text);
        track.classList.toggle('is-past-half', state.percent >= 55);
        label.textContent = text;
    };
    const token = () => {
        if (window.crypto?.randomUUID) return window.crypto.randomUUID();
        if (!window.crypto?.getRandomValues) return '';
        const bytes = window.crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
    };
    const poll = async state => {
        if (active !== state || !state.token) return;
        try {
            const url = new URL(state.url); url.searchParams.set('export_progress_status', state.token);
            const response = await fetch(url.href, {credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            if (!response.ok || response.redirected) return;
            const data = await response.json();
            if (active === state && !state.receiving) update(state, Math.min(85, Number(data.percent) || 0), data.label || 'Generating document');
        } catch (_) {
            // Optional progress metadata must not block the actual export.
        } finally {
            if (active === state) state.timer = window.setTimeout(() => poll(state), 1000);
        }
    };
    const receive = async (response, state) => {
        state.receiving = true; update(state, 85, 'Receiving file');
        const encoding = response.headers.get('Content-Encoding');
        const total = !encoding || encoding === 'identity' ? Number(response.headers.get('Content-Length')) || 0 : 0;
        if (!response.body?.getReader) return response.blob();
        const reader = response.body.getReader(), chunks = [];
        let received = 0;
        try {
            while (true) {
                const {done, value} = await reader.read();
                if (done) break;
                chunks.push(value); received += value.byteLength;
                if (total > 0) update(state, 85 + 14 * Math.min(1, received / total), 'Receiving file');
            }
        } finally { reader.releaseLock(); }
        return new Blob(chunks, {type: state.format.mime});
    };
    const filenameFor = (response, format) => {
        const disposition = response.headers.get('Content-Disposition') || '';
        let filename = disposition.match(/filename\*=UTF-8''([^;]+)/i)?.[1];
        try { if (filename) filename = decodeURIComponent(filename); } catch (_) { filename = ''; }
        filename ||= disposition.match(/filename="([^"]+)"/i)?.[1] || disposition.match(/filename=([^;]+)/i)?.[1];
        return (filename || 'report.' + format.extension).replace(/[\\/\r\n\0]/g, '_').trim();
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
    new Set(links.map(ownerOf)).forEach(card => card.querySelector('summary')?.addEventListener('click', event => {
        if (active) { event.preventDefault(); returnFocus = event.currentTarget; open(); }
    }));
    links.forEach(link => link.addEventListener('click', async event => {
        event.preventDefault();
        const card = ownerOf(link);
        if (card.tagName === 'DETAILS') card.open = false;
        returnFocus = focusTarget({card, trigger: link});
        if (active) { open(); return; }
        const key = link.dataset.reportExport || link.dataset.healthExportDownload, format = formats[key];
        if (!format) return;
        if (current?.objectUrl && current.url === link.href && current.format === format) { open(); return; }
        if (current) {
            if (current.objectUrl) URL.revokeObjectURL(current.objectUrl);
            setCopy(current, null);
        }
        const state = {card, trigger: link, url: link.href, format, token: token(), percent: 0};
        current = active = state;
        card.classList.add('is-exporting'); focusTarget(state).setAttribute('aria-busy', 'true');
        setCopy(state, 'Exporting...');
        dialog.classList.remove('is-settled'); dialog.dataset.exportFormat = key;
        heading.textContent = format.label + ' Export'; badge.textContent = format.badge;
        title.textContent = 'Preparing your ' + format.label + (key === 'pdf' ? '' : ' file') + '...';
        message.textContent = 'Please wait while we prepare your document.';
        save.textContent = 'Download ' + format.label; save.hidden = true;
        save.removeAttribute('href'); save.removeAttribute('download');
        section.hidden = false; status.textContent = 'Please wait';
        track.setAttribute('aria-label', format.label + ' export progress');
        update(state, 0, 'Generating document');
        hint.textContent = 'A Download button will appear when your file is ready.';
        open();
        if (state.token) state.timer = window.setTimeout(() => poll(state), 600);
        try {
            const headers = {Accept: 'application/json, ' + format.mime, 'X-Requested-With': 'XMLHttpRequest'};
            if (state.token) headers['X-Export-Progress-ID'] = state.token;
            const response = await fetch(state.url, {credentials: 'same-origin', headers, cache: 'no-store'});
            if (response.redirected || response.status === 401 || response.status === 419) throw new Error('Your session expired. Sign in again before retrying.');
            if (!response.ok) {
                const error = await response.json().catch(() => ({}));
                throw new Error(response.status === 403 ? 'You do not have permission to export this report.' : error.message || 'The file could not be generated. Please try again.');
            }
            if (!(response.headers.get('Content-Type') || '').toLowerCase().includes(format.mime)) throw new Error('The server did not return an export file. Please check your session and try again.');
            const blob = await receive(response, state);
            if (!blob.size) throw new Error('The server returned an empty file. Please try again.');
            state.objectUrl = URL.createObjectURL(blob);
            save.href = state.objectUrl; save.download = filenameFor(response, format); save.hidden = false;
            dialog.classList.add('is-settled'); title.textContent = format.label + ' ready';
            message.textContent = 'Click Download ' + format.label + ' below to save your document.';
            update(state, 100, 'Document ready'); status.textContent = 'Complete';
            hint.textContent = 'Your document is ready to save.'; setCopy(state, format.label + ' ready');
            // Only an explicit Download click saves the file; no automatic download or new tab.
        } catch (error) {
            dialog.classList.add('is-settled'); title.textContent = 'Export needs attention';
            message.textContent = error.message || 'The export could not be completed. Please try again.';
            section.hidden = true; hint.textContent = 'Close this dialog and select ' + format.label + ' Export to try again.';
            setCopy(state, 'Export failed - retry'); open();
        } finally {
            window.clearTimeout(state.timer); active = null;
            card.classList.remove('is-exporting'); focusTarget(state)?.removeAttribute('aria-busy');
        }
    }));
    window.addEventListener('beforeunload', event => {
        if (active) { event.preventDefault(); event.returnValue = ''; }
    });
    window.addEventListener('pagehide', event => {
        if (!event.persisted && current?.objectUrl) URL.revokeObjectURL(current.objectUrl);
    });
})();
