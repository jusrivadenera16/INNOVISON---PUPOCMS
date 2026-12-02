@php
    $pwdDocumentSubmission = null;
    $pwdDocumentPath = $profile->pwd_id_proof;
    $pwdHasPendingWorkflow = !empty($pendingHealthFormRequest)
        || !empty($activeNewHealthFormRequest)
        || !empty($activeFileCorrectionRequest)
        || collect($healthFormSubmissions ?? [])->contains(fn ($submission) => in_array($submission->status, [
            \App\Models\HealthFormSubmission::STATUS_REQUESTED,
            \App\Models\HealthFormSubmission::STATUS_SUBMITTED,
            \App\Models\HealthFormSubmission::STATUS_NEEDS_CORRECTION,
            'under_review',
        ], true));
    if ($pwdHasPendingWorkflow && in_array($currentHealthFormSubmission?->status ?? null, [
        \App\Models\HealthFormSubmission::STATUS_APPROVED, 'Approved',
    ], true)) {
        // Pending uploads must not appear as documents of the approved version.
        $pwdDocumentSubmission = $currentHealthFormSubmission;
        $pwdDocumentPath = $pwdDocumentSubmission->snapshotProfile()['pwd_id_proof'] ?? null;
    }
@endphp
@if(filled($pwdDocumentPath))
    @php
        $pwdIdProofUrl = $pwdDocumentSubmission
            ? route('admin.health_form_submissions.document', ['submission' => $pwdDocumentSubmission, 'document' => 'pwd_id_proof'])
            : route($documentRouteName, ['healthProfile' => $profile->id, 'document' => 'pwd_id_proof']);
    @endphp
    <div class="doc-file">
        <h4>PWD ID Proof (PDF)</h4>
        <div class="doc-actions">
            <a class="doc-link" href="{{ $pwdIdProofUrl }}" target="_blank" rel="noopener">
                <x-outline-icon name="document-text" /> Open
            </a>
        </div>
        @include('admin.partials.private-document-thumbnail', ['documentLabel' => 'PWD ID Proof'])
    </div>
@endif
