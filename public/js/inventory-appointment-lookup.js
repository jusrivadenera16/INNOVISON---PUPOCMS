(() => {
    'use strict';
    const root = document.getElementById('issuePatientLookup');
    if (!root) return;

    const reason = document.getElementById('issueReason');
    const search = document.getElementById('issuePatientSearch');
    const patientType = document.getElementById('issuePatientType');
    const patientRecordId = document.getElementById('issuePatientRecordId');
    const appointmentId = document.getElementById('issueAppointmentId');
    const appointmentGroup = document.getElementById('issuePatientAppointmentGroup');
    const appointmentSelect = document.getElementById('issuePatientAppointment');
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

    const describeAppointment = appointment => [
        appointment.reference,
        appointment.date,
        appointment.time,
        appointment.service,
        appointment.status,
    ].filter(Boolean).join(' - ');

    const clearAppointmentChoices = () => {
        appointmentSelect.replaceChildren(new Option('No appointment linked', ''));
        appointmentId.value = '';
        appointmentGroup.hidden = true;
    };

    const reset = () => {
        stop();
        patientType.value = '';
        patientRecordId.value = '';
        appointmentId.value = '';
        search.value = '';
        selection.hidden = true;
        selectedName.textContent = '';
        clearAppointmentChoices();
        results.replaceChildren();
        status.textContent = '';
        hideResults();
    };

    const choosePatient = patient => {
        stop();
        patientType.value = String(patient.record_type || '');
        patientRecordId.value = String(patient.record_id || '');
        search.value = String(patient.name || '');
        selectedName.textContent = [
            patient.name,
            patient.type_label,
            patient.identifier_type && patient.identifier ? `${patient.identifier_type}: ${patient.identifier}` : '',
        ].filter(Boolean).join(' - ');
        selection.hidden = false;
        results.replaceChildren();
        hideResults();
        clearAppointmentChoices();

        const appointments = Array.isArray(patient.appointments) ? patient.appointments : [];
        if (appointments.length) {
            appointments.forEach(appointment => {
                const option = new Option(describeAppointment(appointment), String(appointment.id));
                appointmentSelect.appendChild(option);
            });
            appointmentGroup.hidden = false;

            if (patient.record_type === 'appointment' && appointments.length === 1) {
                appointmentSelect.value = String(appointments[0].id);
                appointmentId.value = String(appointments[0].id);
                status.textContent = 'Patient selected. The appointment can be unlinked below if needed.';
            } else {
                status.textContent = 'Patient selected. Linking an appointment is optional.';
            }
        } else {
            status.textContent = 'Patient selected. No eligible appointment was found; you can still issue stock to this patient.';
        }
    };

    const lookup = async () => {
        stop();
        if (root.hidden || patientRecordId.value) return;
        const query = search.value.trim();
        if (query.length < 2) {
            results.replaceChildren();
            status.textContent = query ? 'Type at least 2 characters to search.' : '';
            hideResults();
            return;
        }

        const current = sequence;
        controller = new AbortController();
        search.setAttribute('aria-busy', 'true');
        status.textContent = 'Searching clinic records...';
        hideResults();
        const url = new URL(root.dataset.url, window.location.href);
        url.searchParams.set('q', query);

        try {
            const response = await fetch(url, {
                signal: controller.signal,
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();
            if (current !== sequence) return;
            if (!response.ok) throw new Error(data.message || 'Unable to search clinic records. Please try again.');

            results.replaceChildren();
            (data.patients || []).forEach(patient => {
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'issue-patient-option';
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');

                const title = document.createElement('strong');
                title.textContent = String(patient.name || 'Clinic patient');
                const detail = document.createElement('small');
                detail.textContent = [
                    patient.type_label,
                    patient.identifier_type && patient.identifier ? `${patient.identifier_type}: ${patient.identifier}` : '',
                    (patient.appointments || []).length ? `${patient.appointments.length} eligible appointment${patient.appointments.length === 1 ? '' : 's'}` : '',
                ].filter(Boolean).join(' - ');
                option.append(title, detail);
                option.addEventListener('click', () => choosePatient(patient));
                option.addEventListener('keydown', event => {
                    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                        event.preventDefault();
                        (event.key === 'ArrowDown' ? option.nextElementSibling : option.previousElementSibling)?.focus();
                    }
                    if (event.key === 'Escape') {
                        event.preventDefault();
                        stop();
                        hideResults();
                        suppressFocus = true;
                        search.focus();
                        suppressFocus = false;
                    }
                });
                results.appendChild(option);
            });

            results.hidden = results.childElementCount === 0;
            search.setAttribute('aria-expanded', String(!results.hidden));
            status.textContent = results.hidden
                ? 'No matching clinic records found. You can leave the patient blank.'
                : data.has_more
                    ? 'Showing 20 matches. Add more characters to narrow the search.'
                    : 'Select a patient. An appointment link is optional.';
        } catch (error) {
            if (current !== sequence || error.name === 'AbortError') return;
            hideResults();
            status.textContent = error instanceof SyntaxError
                ? 'Unable to search clinic records. Refresh or try again.'
                : error.message;
        } finally {
            if (current === sequence) search.removeAttribute('aria-busy');
        }
    };

    search.addEventListener('input', () => {
        stop();
        patientType.value = '';
        patientRecordId.value = '';
        appointmentId.value = '';
        selection.hidden = true;
        selectedName.textContent = '';
        clearAppointmentChoices();
        results.replaceChildren();
        status.textContent = '';
        hideResults();
        if (search.value.trim().length >= 2) timer = setTimeout(lookup, 220);
        else if (search.value.trim()) status.textContent = 'Type at least 2 characters to search.';
    });

    search.addEventListener('focus', () => {
        if (!patientRecordId.value && !suppressFocus && search.value.trim().length >= 2) lookup();
    });
    search.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown' && !results.hidden) {
            event.preventDefault();
            results.firstElementChild?.focus();
        }
        if (event.key === 'Enter') {
            event.preventDefault();
            if (!patientRecordId.value) lookup();
        }
        if (event.key === 'Escape') {
            stop();
            hideResults();
        }
    });
    appointmentSelect.addEventListener('change', () => {
        appointmentId.value = appointmentSelect.value;
        status.textContent = appointmentId.value
            ? 'The selected appointment will also be updated with this dispensing record.'
            : 'Patient selected without linking an appointment.';
    });
    clear.addEventListener('click', () => {
        reset();
        search.focus();
    });
    reason.addEventListener('change', () => {
        reset();
        root.hidden = reason.value !== 'Dispensed to Patient';
    });
    document.addEventListener('inventory:issue-open', () => {
        reset();
        root.hidden = reason.value !== 'Dispensed to Patient';
    });
    document.addEventListener('inventory:issue-close', () => {
        stop();
        hideResults();
    });
    document.addEventListener('click', event => {
        if (!root.contains(event.target)) {
            stop();
            hideResults();
        }
    });
    root.hidden = reason.value !== 'Dispensed to Patient';
})();
