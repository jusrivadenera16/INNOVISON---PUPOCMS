@php
    $certificatePreparationOnly = optional(auth()->user())->canAccessPermission('walkin.prepare_medical_certificate')
        && !optional(auth()->user())->canAccessPermission('walkin.final_review');
@endphp
@if($certificatePreparationOnly || optional(auth()->user())->canAccessPermission('health_records.update_assessment'))
<section class="review-medical-clearance" data-review-clearance data-prepare-only="{{ $certificatePreparationOnly ? '1' : '0' }}" data-options-base="{{ url($certificatePreparationOnly ? '/admin/walkin/medical-certificate-preparations' : '/admin/medical-clearances') }}" data-preferred-clearance="{{ json_encode(session('preferred_clearance')) }}" hidden>
    <div data-review-clearance-fields>
        <p class="medical-clearance-status" data-review-clearance-status role="status" hidden></p>
        <div class="review-clearance-full review-clearance-issue-choice" data-review-clearance-issue-choice role="group" aria-labelledby="reviewClearanceIssueLabel">
            <span class="review-clearance-field-label" id="reviewClearanceIssueLabel">Issue Medical Clearance? <span aria-hidden="true">*</span></span>
            <div class="review-clearance-choice-grid">
                <label class="review-clearance-choice"><input type="radio" name="issue_medical_clearance" value="1" data-review-clearance-issue-yes><span>Yes</span></label>
                <label class="review-clearance-choice"><input type="radio" name="issue_medical_clearance" value="0" data-review-clearance-issue-no><span>No</span></label>
            </div>
        </div>
        <div class="review-clearance-full" data-review-clearance-purpose-fields hidden>
            <div class="review-clearance-grid">
                <div class="review-clearance-full review-purpose-select">
                    <label id="reviewClearancePurposeLabel" for="reviewClearancePurpose">Request for / Purpose <span aria-hidden="true">*</span></label>
                    <select data-review-clearance-purpose required id="reviewClearancePurpose"><option value="">Select a purpose</option></select>
                    <button type="button" class="review-purpose-trigger" data-review-clearance-purpose-trigger aria-labelledby="reviewClearancePurposeLabel reviewClearancePurposeValue" aria-haspopup="listbox" aria-expanded="false" aria-controls="reviewClearancePurposeMenu" hidden><span id="reviewClearancePurposeValue">Select a purpose</span><svg aria-hidden="true" viewBox="0 0 20 20" fill="none"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                    <div id="reviewClearancePurposeMenu" class="review-purpose-menu" data-review-clearance-purpose-menu role="listbox" aria-labelledby="reviewClearancePurposeLabel" hidden></div>
                </div>
                <label class="review-clearance-full" data-review-clearance-other-label hidden>Other purpose <input type="text" data-review-clearance-other maxlength="180" placeholder="Enter the purpose"></label>
            </div>
        </div>
    </div>
    <a data-review-clearance-document target="_blank" rel="noopener" hidden>View / Reprint Medical Clearance</a>
</section>
@endif
@include('admin.partials.category-bubble-select-assets')
@once('medical-clearance-styles')
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/medical-clearance.css') }}?v={{ filemtime(public_path('css/medical-clearance.css')) }}">
    @endpush
@endonce
@push('scripts')
    <script src="{{ asset('js/review-medical-clearance.js') }}?v={{ filemtime(public_path('js/review-medical-clearance.js')) }}" defer></script>
@endpush
