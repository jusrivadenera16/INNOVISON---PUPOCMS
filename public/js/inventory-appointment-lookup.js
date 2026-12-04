(() => {
    'use strict';
    const root = document.getElementById('issuePatientLookup');
    if (!root) return;
    const reason = document.getElementById('issueReason');
    const search = document.getElementById('issuePatientSearch');
    const selectedId = document.getElementById('issueAppointmentId');
    const results = document.getElementById('issuePatientResults');
    const status = document.getElementById('issuePatientStatus');
    const selection = document.getElementById('issuePatientSelection');
    const selectedName = document.getElementById('issuePatientSelectedName');
    const clear = document.getElementById('issuePatientClear');
    let timer, controller, sequence = 0, suppressFocus = false;
    const hideResults = () => {
        results.hidden = true;
        search.setAttribute('aria-expanded', 'false');
    };
    const stop = () => {
        clearTimeout(timer);
        controller?.abort();
        sequence++;
        search.removeAttribute('aria-busy');
    };
    const reset = () => {
        stop();
        selectedId.value = '';
        search.value = '';
        selection.hidden = true;
        selectedName.textContent = '';
        results.replaceChildren();
        status.textContent = '';
        hideResults();
    };
    const describe = appointment => [appointment.reference, appointment.date, appointment.time, appointment.service, appointment.status].filter(Boolean).join(' · ');
    const lookup = async () => {
        stop();
        if (root.hidden || selectedId.value) return;
        if (!search.value.trim()) {
            results.replaceChildren();
            status.textContent = '';
            hideResults();
            return;
        }
        const current = sequence;
        controller = new AbortController();
        search.setAttribute('aria-busy', 'true');
        status.textContent = 'Searching appointments…';
        hideResults();
        const url = new URL(root.dataset.url, window.location.href);
        url.searchParams.set('q', search.value.trim());
        try {
            const response = await fetch(url, {signal: controller.signal, credentials: 'same-origin', headers: {'Accept': 'application/json'}});
            const data = await response.json();
            if (current !== sequence) return;
            if (!response.ok) throw new Error(data.message || 'Unable to load appointments. Please try again.');
            results.replaceChildren();
            (data.appointments || []).forEach(appointment => {
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'issue-patient-option';
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                const title = document.createElement('strong');
                title.textContent = appointment.name;
                const detail = document.createElement('small');
                detail.textContent = describe(appointment);
                option.append(title, detail);
                option.addEventListener('click', () => {
                    stop();
                    selectedId.value = String(appointment.id);
                    search.value = appointment.name;
                    selectedName.textContent = appointment.name + ' — ' + describe(appointment);
                    selection.hidden = false;
                    status.textContent = 'This issuance will be saved to the selected appointment.';
                    hideResults();
                });
                option.addEventListener('keydown', event => {
                    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                        event.preventDefault();
                        (event.key === 'ArrowDown' ? option.nextElementSibling : option.previousElementSibling)?.focus();
                    }
                    if (event.key === 'Escape') {
                        event.preventDefault(); stop(); hideResults();
                        suppressFocus = true; search.focus(); suppressFocus = false;
                    }
                });
                results.appendChild(option);
            });
            results.hidden = results.childElementCount === 0;
            search.setAttribute('aria-expanded', String(!results.hidden));
            status.textContent = results.hidden
                ? 'No eligible appointments found. You may leave the patient blank.'
                : data.has_more ? 'Showing 20 appointments. Type a name or appointment number to narrow the list.' : 'Select the appointment for this issuance.';
        } catch (error) {
            if (current !== sequence || error.name === 'AbortError') return;
            hideResults();
            status.textContent = error instanceof SyntaxError ? 'Unable to load appointments. Refresh or try again.' : error.message;
        } finally {
            if (current === sequence) search.removeAttribute('aria-busy');
        }
    };
    search.addEventListener('input', () => {
        stop();
        selectedId.value = '';
        selection.hidden = true;
        results.replaceChildren();
        status.textContent = '';
        hideResults();
        if (search.value.trim()) timer = setTimeout(lookup, 220);
    });
    search.addEventListener('focus', () => { if (!selectedId.value && !suppressFocus && search.value.trim()) lookup(); });
    search.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown' && !results.hidden) { event.preventDefault(); results.firstElementChild?.focus(); }
        if (event.key === 'Enter') { event.preventDefault(); if (!selectedId.value) lookup(); }
        if (event.key === 'Escape') { stop(); hideResults(); }
    });
    clear.addEventListener('click', () => { reset(); search.focus(); });
    reason.addEventListener('change', () => { reset(); root.hidden = reason.value !== 'Dispensed to Patient'; });
    document.addEventListener('inventory:issue-open', () => { reset(); root.hidden = reason.value !== 'Dispensed to Patient'; });
    document.addEventListener('inventory:issue-close', () => { stop(); hideResults(); });
    document.addEventListener('click', event => { if (!root.contains(event.target)) { stop(); hideResults(); } });
    root.hidden = reason.value !== 'Dispensed to Patient';
})();
