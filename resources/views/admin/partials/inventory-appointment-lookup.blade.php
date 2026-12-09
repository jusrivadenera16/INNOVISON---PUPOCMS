<div class="form-group issue-patient-lookup" id="issuePatientLookup" data-url="{{ route('admin.inventory.issuance-appointments') }}" hidden>
    <label for="issuePatientSearch">Patient <span class="issue-patient-optional">Optional</span></label>
    <input type="hidden" name="issue_patient_type" id="issuePatientType" value="">
    <input type="hidden" name="issue_patient_record_id" id="issuePatientRecordId" value="">
    <input type="hidden" name="issue_appointment_id" id="issueAppointmentId" value="">
    <x-inventory-field icon="magnifying-glass">
        <input type="search" name="issue_patient_query" id="issuePatientSearch" class="form-control" placeholder="Search patient name, student/employee number, reference or ID" autocomplete="off" maxlength="100" role="combobox" aria-autocomplete="list" aria-controls="issuePatientResults" aria-expanded="false" aria-describedby="issuePatientHelp">
    </x-inventory-field>
    <p class="issue-patient-help" id="issuePatientHelp">Search by name or an existing identifier. You may leave this blank or link an appointment separately.</p>
    <div id="issuePatientSelection" class="issue-patient-selection" hidden>
        <span id="issuePatientSelectedName"></span>
        <button type="button" id="issuePatientClear" aria-label="Clear selected patient">Clear</button>
    </div>
    <div class="issue-patient-appointment" id="issuePatientAppointmentGroup" hidden>
        <label for="issuePatientAppointment">Appointment <span class="issue-patient-optional">Optional</span></label>
        <x-inventory-field icon="clipboard-document-list">
            <select id="issuePatientAppointment" class="form-control" aria-describedby="issuePatientAppointmentHelp">
                <option value="">No appointment linked</option>
            </select>
        </x-inventory-field>
        <p class="issue-patient-help" id="issuePatientAppointmentHelp">Only Approved or Completed appointments for the selected patient can be linked.</p>
    </div>
    <p id="issuePatientStatus" class="issue-patient-help" role="status" aria-live="polite"></p>
    <div id="issuePatientResults" class="issue-patient-results" role="listbox" aria-label="Matching clinic patients" hidden></div>
</div>
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    #issuePatientLookup[hidden], #issuePatientLookup [hidden] { display: none !important; }
    #issuePatientLookup .issue-patient-optional { font-size: 10px; font-weight: 600; text-transform: none; color: #64748b; margin-left: 5px; }
    #issuePatientLookup .issue-patient-help { margin: 7px 0 0; font-size: 12px; line-height: 1.5; color: #64748b; }
    #issuePatientLookup .issue-patient-appointment { margin-top: 12px; }
    #issuePatientLookup .issue-patient-appointment > label { display: block; margin-bottom: 7px; }
    #issuePatientLookup .issue-patient-results { max-height: 205px; overflow-y: auto; border: 1px solid #eccdd1; border-radius: 10px; margin-top: 8px; padding: 5px; background: #fff; }
    #issuePatientLookup .issue-patient-option { display: block; width: 100%; text-align: left; border: 0; border-radius: 7px; padding: 10px; background: transparent; color: #70131b; cursor: pointer; }
    #issuePatientLookup .issue-patient-option strong, #issuePatientLookup .issue-patient-option small { display: block; overflow-wrap: anywhere; }
    #issuePatientLookup .issue-patient-option small { margin-top: 4px; font-size: 11px; line-height: 1.5; color: #64748b; }
    #issuePatientLookup .issue-patient-option:is(:hover, :focus-visible) { background: #fff3b0; outline: 2px solid #facc15; outline-offset: -2px; color: #70131b; }
    #issuePatientLookup .issue-patient-option:is(:hover, :focus-visible) small { color: #70131b; }
    #issuePatientLookup .issue-patient-selection { display: flex; align-items: center; gap: 10px; justify-content: space-between; margin-top: 8px; padding: 10px; border: 1px solid #bbdcca; border-radius: 10px; background: #effbf4; color: #166534; font-size: 12px; line-height: 1.5; }
    #issuePatientLookup .issue-patient-selection span { overflow-wrap: anywhere; min-width: 0; }
    #issuePatientLookup .issue-patient-selection button { border: 1px solid currentColor; border-radius: 7px; padding: 5px 8px; color: inherit; background: transparent; cursor: pointer; }
    html[data-theme="dark"] #issuePatientLookup .issue-patient-results { background: #172235; border-color: #475569; }
    html[data-theme="dark"] #issuePatientLookup .issue-patient-option { color: #f8fafc; }
    html[data-theme="dark"] #issuePatientLookup :is(.issue-patient-help, .issue-patient-optional, .issue-patient-option small) { color: #bac7d9; }
    html[data-theme="dark"] #issuePatientLookup .issue-patient-option:is(:hover, :focus-visible), html[data-theme="dark"] #issuePatientLookup .issue-patient-option:is(:hover, :focus-visible) small { background: #fff3b0; color: #70131b; }
    html[data-theme="dark"] #issuePatientLookup .issue-patient-selection { background: #12362e; border-color: #347967; color: #baf5d4; }
</style>
