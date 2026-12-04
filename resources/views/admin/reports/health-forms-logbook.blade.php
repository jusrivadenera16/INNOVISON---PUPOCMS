@extends('layouts.admin')

@section('title', 'Health Form Logbook')

@push('styles')
<style nonce="{{ request()->attributes->get('csp_nonce') }}">
    .logbook-shell {
        max-width: 1480px;
        margin: 0 auto;
        padding: 22px;
    }
    .logbook-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 18px;
        margin-bottom: 24px;
    }
    .logbook-title {
        margin: 0;
        font-size: 30px;
        font-weight: 900;
        color: #ffffff;
        letter-spacing: -0.03em;
    }
    .logbook-copy {
        margin: 8px 0 0;
        color: rgba(255,255,255,0.78);
        font-size: 14px;
        line-height: 1.6;
    }
    .logbook-back {
        min-width: 132px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 10px 16px;
        border: 1px solid rgba(112, 19, 27, 0.3);
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.96);
        color: #70131B;
        font-size: 13px;
        font-weight: 800;
        text-decoration: none;
        transition: all .18s ease;
    }
    .logbook-back:hover {
        background: #ffffff;
        border-color: rgba(112, 19, 27, 0.48);
    }
    .logbook-toolbar {
        display: flex;
        gap: 12px;
        align-items: center;
        margin-bottom: 24px;
    }
    .logbook-search-wrap {
        position: relative;
        flex: 1;
        min-width: 260px;
    }
    .logbook-search-wrap .voice-field-wrap {
        width: 100%;
    }
    .logbook-search-input {
        width: 100%;
        height: 44px;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        padding: 0 46px 0 14px;
        font-size: 14px;
        color: #111827;
        background: #ffffff;
        transition: border-color .18s ease, box-shadow .18s ease;
    }
    .logbook-search-input:focus {
        outline: none;
        border-color: #7f1d2d;
        box-shadow: 0 0 0 3px rgba(127, 29, 45, 0.1);
    }
    .logbook-search-wrap .voice-field-inline-mic {
        right: 10px;
    }
    .logbook-toolbar-actions {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        flex: 0 0 auto;
    }
    .logbook-total-card {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 44px;
        padding: 0 18px;
        border: 1px solid rgba(127, 29, 45, 0.18);
        border-radius: 12px;
        background: #ffffff;
        color: #111827;
        font-size: 13px;
        font-weight: 900;
        white-space: nowrap;
        box-shadow: 0 12px 24px rgba(15, 23, 42, 0.06);
    }
    .logbook-total-card span {
        color: #7f1d2d;
        margin-left: 6px;
    }
    .logbook-export-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 44px;
        padding: 0 20px;
        border: 1px solid rgba(250, 204, 21, 0.95);
        border-radius: 12px;
        background: #facc15;
        color: #111827;
        font-size: 13px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        text-decoration: none;
        box-shadow: 0 14px 28px rgba(250, 204, 21, 0.22);
        transition: all .18s ease;
        white-space: nowrap;
    }
    .logbook-export-btn:hover {
        background: #eab308;
        border-color: #eab308;
        color: #111827;
        transform: translateY(-1px);
        box-shadow: 0 16px 30px rgba(234, 179, 8, 0.28);
    }
    .filter-btn-open {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 12px 20px;
        border: none;
        border-radius: 12px;
        background: #7f1d2d;
        color: #ffffff;
        font-size: 13px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        cursor: pointer;
        transition: all .18s ease;
        white-space: nowrap;
    }
    .filter-btn-open:hover {
        background: #5f1520;
    }
    .modal-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(15, 23, 42, 0.6);
        z-index: 999;
    }
    .modal-overlay.active {
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .modal-content {
        background: #ffffff;
        border-radius: 20px;
        padding: 32px;
        max-width: 600px;
        width: 90%;
        max-height: 90vh;
        overflow-y: auto;
        box-shadow: 0 20px 60px rgba(15, 23, 42, 0.2);
        animation: slideUp 0.3s ease;
    }
    @keyframes slideUp {
        from {
            transform: translateY(20px);
            opacity: 0;
        }
        to {
            transform: translateY(0);
            opacity: 1;
        }
    }
    .modal-header {
        margin-bottom: 24px;
    }
    .modal-header h2 {
        margin: 0;
        font-size: 24px;
        font-weight: 900;
        color: #111827;
    }
    .modal-close {
        position: absolute;
        top: 20px;
        right: 20px;
        background: none;
        border: none;
        font-size: 28px;
        color: #64748b;
        cursor: pointer;
        transition: color .18s ease;
    }
    .modal-close:hover {
        color: #111827;
    }
    .filters-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 16px;
        margin-bottom: 24px;
    }
    .filter-group label {
        display: block;
        margin-bottom: 8px;
        font-size: 12px;
        font-weight: 800;
        text-transform: uppercase;
        color: #475569;
        letter-spacing: 0.04em;
    }
    .filter-group input,
    .filter-group select {
        width: 100%;
        height: 44px;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        padding: 0 14px;
        font-size: 14px;
        color: #111827;
    }
    .filter-group input:focus,
    .filter-group select:focus {
        outline: none;
        border-color: #7f1d2d;
        box-shadow: 0 0 0 3px rgba(127, 29, 45, 0.1);
    }
    .filter-actions {
        display: flex;
        gap: 10px;
    }
    .filter-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 44px;
        padding: 0 18px;
        border-radius: 12px;
        font-weight: 800;
        cursor: pointer;
        border: none;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        transition: all .18s ease;
        flex: 1;
    }
    .filter-btn.primary {
        background: #7f1d2d;
        color: #ffffff;
    }
    .filter-btn.primary:hover {
        background: #5f1520;
    }
    .filter-btn.secondary {
        background: #eef2f7;
        color: #334155;
    }
    .filter-btn.secondary:hover {
        background: #e2e8f0;
    }
    .logbook-table-wrap {
        background: #ffffff;
        border-radius: 20px;
        padding: 12px;
        box-shadow: 0 14px 30px rgba(15, 23, 42, 0.12);
        overflow-x: auto;
    }
    .logbook-table {
        width: 100%;
        border-collapse: collapse;
    }
    .logbook-table th,
    .logbook-table td {
        padding: 14px 12px;
        border-bottom: 1px solid #e2e8f0;
        font-size: 13px;
        text-align: left;
        color: #111827;
        vertical-align: middle;
    }
    .logbook-table th {
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        background: #f8fafc;
    }
    .status-badge {
        display: inline-flex;
        align-items: center;
        padding: 6px 12px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
    }
    .status-approved {
        background: #dcfce7;
        color: #166534;
    }
    .status-pending {
        background: #fef3c7;
        color: #92400e;
    }
    .condition-yes {
        background: #fef2f2;
        color: #991b1b;
    }
    .condition-no {
        background: #eff6ff;
        color: #1d4ed8;
    }
    .condition-tooltip-wrap {
        position: relative;
        display: inline-flex;
        align-items: center;
    }
    .condition-tooltip-wrap .condition-yes {
        cursor: help;
        box-shadow: 0 8px 18px rgba(153, 27, 27, 0.08);
    }
    .condition-tooltip-bubble {
        position: absolute;
        right: 0;
        bottom: calc(100% + 10px);
        z-index: 30;
        width: min(320px, 78vw);
        padding: 14px 15px;
        border: 1px solid rgba(112, 19, 27, 0.16);
        border-radius: 14px;
        background: #ffffff;
        color: #111827;
        box-shadow: 0 20px 40px rgba(15, 23, 42, 0.18);
        opacity: 0;
        visibility: hidden;
        transform: translateY(6px);
        pointer-events: none;
        transition: opacity .18s ease, visibility .18s ease, transform .18s ease;
    }
    .condition-tooltip-bubble::after {
        content: '';
        position: absolute;
        right: 22px;
        bottom: -7px;
        width: 12px;
        height: 12px;
        background: #ffffff;
        border-right: 1px solid rgba(112, 19, 27, 0.16);
        border-bottom: 1px solid rgba(112, 19, 27, 0.16);
        transform: rotate(45deg);
    }
    .condition-tooltip-wrap:hover .condition-tooltip-bubble,
    .condition-tooltip-wrap:focus-within .condition-tooltip-bubble {
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
    }
    .condition-tooltip-title {
        margin: 0 0 8px;
        color: #70131B;
        font-size: 12px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    .condition-tooltip-list {
        display: grid;
        gap: 7px;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .condition-tooltip-list li {
        color: #334155;
        font-size: 12px;
        font-weight: 700;
        line-height: 1.45;
    }
    .condition-tooltip-list strong {
        color: #111827;
        font-weight: 900;
    }
    .logbook-empty {
        padding: 44px 24px;
        text-align: center;
        color: #64748b;
        font-weight: 700;
    }
    .logbook-pagination {
        margin-top: 20px;
        padding: 14px 18px;
        border: 1px solid #edf2f7;
        border-radius: 12px;
        background: #ffffff;
        box-shadow: 0 10px 24px rgba(15, 23, 42, 0.04);
    }
    .logbook-pagination {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
    }
    .logbook-pagination-pages {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        flex-wrap: wrap;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .logbook-page-link,
    .logbook-page-ellipsis {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 38px;
        height: 38px;
        padding: 0 14px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        font-size: 12px;
        font-weight: 900;
        line-height: 1;
        text-decoration: none;
        box-shadow: none;
        transition: transform .18s ease, border-color .18s ease, background-color .18s ease, color .18s ease, box-shadow .18s ease;
    }
    .logbook-page-link:hover {
        background: #fff7ed;
        border-color: #f8cfd4;
        color: #70131B;
        transform: translateY(-1px);
        box-shadow: 0 10px 20px rgba(112, 19, 27, .10);
    }
    .logbook-page-link.is-active {
        background: #7f0010;
        border-color: #7f0010;
        color: #ffffff !important;
        box-shadow: 0 12px 24px rgba(127, 29, 45, 0.22);
    }
    .logbook-page-link.is-disabled,
    .logbook-page-ellipsis {
        background: #f8fafc;
        color: #94a3b8;
        border-color: #e2e8f0;
        box-shadow: none;
        cursor: not-allowed;
    }
    .logbook-page-link.is-disabled {
        pointer-events: none;
    }
    .logbook-pagination-meta {
        color: #64748b;
        font-size: 12px;
        font-weight: 900;
        white-space: nowrap;
    }
    @media (max-width: 720px) {
        .logbook-head,
        .logbook-toolbar {
            flex-direction: column;
            align-items: stretch;
        }
        .logbook-toolbar-actions,
        .logbook-back,
        .filter-btn-open,
        .logbook-total-card,
        .logbook-export-btn {
            width: 100%;
        }
    }

    /* Outrank page ID rules without blocking inline CSSOM updates. */
    :is(#reports-csp-priority#reports-csp-priority, .health-logbook-toolbar-actions) { display: flex; gap: 10px; }
    :is(#reports-csp-priority#reports-csp-priority, .health-logbook-missing-value) { color: #94a3b8; }
    :is(#reports-csp-priority#reports-csp-priority, .health-logbook-muted-value) { color: #64748b; }
    :is(#reports-csp-priority#reports-csp-priority, .health-logbook-empty-hidden) { display: none; }
</style>
@endpush

@section('content')
@php
    $role = \App\Models\User::normalizeRole(optional(auth()->user())->user_role ?? '');
    $isSuperAdmin = $role === \App\Models\User::ROLE_SUPERADMIN;
    $reportsUrl = $role === \App\Models\User::ROLE_ADMIN ? url('/assistant/reports/digital-logbook') : url('/admin/reports/digital-logbook');
    $logbookRouteName = request()->routeIs('assistant.*') ? 'assistant.reports.health-forms-logbook' : 'reports.health-forms-logbook';
    $logbookExportRouteName = request()->routeIs('assistant.*') ? 'assistant.reports.health-forms-logbook.export' : 'reports.health-forms-logbook.export';
@endphp

<div class="logbook-shell">
    <div class="logbook-head">
        <div>
            <h1 class="logbook-title">Health Form Record Logs</h1>
            <p class="logbook-copy">Track applicant health form visits from Final Review time-in to approval time-out.</p>
        </div>
        <div class="health-logbook-toolbar-actions">
            <button class="filter-btn-open" data-open-logbook-filter>🔍 Filter</button>
            <a href="{{ $reportsUrl }}" class="logbook-back">&larr; Back</a>
        </div>
    </div>

    <div class="logbook-toolbar">
        <div class="logbook-search-wrap">
            <input type="text" id="searchInput" class="logbook-search-input" placeholder="Search by applicant or student name..." value="{{ $search }}">
        </div>
        <div class="logbook-toolbar-actions">
            <div class="logbook-total-card">Total:<span>{{ number_format($logbookRecords->total()) }}</span></div>
            @if($isSuperAdmin)
                <a href="{{ route($logbookExportRouteName, request()->query()) }}" class="logbook-export-btn" data-report-export="csv" data-report-export-card data-loader-scope="none"><span class="health-export-spinner" aria-hidden="true"></span><span data-export-copy>Export</span></a>
            @endif
        </div>
    </div>

    <div class="modal-overlay" id="filterModal" data-logbook-filter-backdrop>
        <div class="modal-content" data-logbook-filter-content>
            <button class="modal-close" data-close-logbook-filter>×</button>
            <div class="modal-header">
                <h2>Filter Records</h2>
            </div>
            <form method="GET" class="filters-form" id="filterForm">
                <div class="filters-grid">
                    <div class="filter-group">
                        <label>Course</label>
                        <select name="course">
                            <option value="">All Courses</option>
                            @foreach($courses as $course)
                                <option value="{{ $course }}" {{ $courseFilter === $course ? 'selected' : '' }}>
                                    {{ $course }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>User Type</label>
                        <select name="type">
                            <option value="">All Types</option>
                            <option value="Applicant" {{ $userTypeFilter === 'Applicant' ? 'selected' : '' }}>Applicant</option>
                            <option value="Student" {{ $userTypeFilter === 'Student' ? 'selected' : '' }}>Student</option>
                            <option value="Faculty" {{ $userTypeFilter === 'Faculty' ? 'selected' : '' }}>Faculty</option>
                            <option value="Admin" {{ $userTypeFilter === 'Admin' ? 'selected' : '' }}>Admin</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Gender</label>
                        <select name="gender">
                            <option value="">All Genders</option>
                            <option value="Male" {{ $genderFilter === 'Male' ? 'selected' : '' }}>Male</option>
                            <option value="Female" {{ $genderFilter === 'Female' ? 'selected' : '' }}>Female</option>
                            <option value="Non-binary" {{ $genderFilter === 'Non-binary' ? 'selected' : '' }}>Non-binary</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Condition</label>
                        <select name="condition">
                            <option value="">All Records</option>
                            <option value="yes" {{ $conditionFilter === 'yes' ? 'selected' : '' }}>With Condition</option>
                            <option value="no" {{ $conditionFilter === 'no' ? 'selected' : '' }}>No Condition</option>
                        </select>
                    </div>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="filter-btn primary">Apply Filters</button>
                    <a href="{{ route($logbookRouteName) }}" class="filter-btn secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="logbook-table-wrap">
        <table class="logbook-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Gender</th>
                    <th>Course</th>
                    <th>Type</th>
                    <th>Submitted</th>
                    <th>Reviewed By</th>
                    <th>Approved By</th>
                    <th>Status</th>
                    <th>Condition</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logbookRecords as $record)
                    @php
                        $user = $record->user;
                        $approver = $record->approvedBy;
                        $reviewer = $record->reviewStartedBy;
                        $isApproved = in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true);
                        $hasCondition = $record->hasMedicalCondition();
                        $conditionDetails = collect();
                        $formatList = static function ($value): string {
                            if (is_array($value)) {
                                return collect($value)
                                    ->filter(fn ($item) => trim((string) $item) !== '')
                                    ->implode(', ');
                            }

                            return trim((string) $value);
                        };

                        if ($record->has_disability === 'Yes') {
                            $conditionDetails->push([
                                'label' => 'Disability',
                                'value' => trim((string) $record->disability_type) !== '' ? $record->disability_type : 'Yes',
                            ]);
                        }

                        if ($record->has_illness === 'Yes' || $formatList($record->medical_history) !== '') {
                            $conditionDetails->push([
                                'label' => 'Medical History',
                                'value' => $formatList($record->medical_history) !== '' ? $formatList($record->medical_history) : 'Yes',
                            ]);
                        }

                        foreach ([
                            'Other Illness' => $record->other_illness,
                            'Food Allergies' => $record->food_allergies,
                            'Medicine Allergies' => $record->medicine_allergies,
                            'Other Medicine Allergies' => $record->other_med_allergies,
                            'Nurse Remarks' => $record->medical_condition_remarks,
                        ] as $label => $value) {
                            $formattedValue = $formatList($value);
                            if ($formattedValue !== '' && $formattedValue !== '[]') {
                                $conditionDetails->push([
                                    'label' => $label,
                                    'value' => $formattedValue,
                                ]);
                            }
                        }
                    @endphp
                    <tr data-logbook-row data-search="{{ strtolower(($user->name ?? 'N/A') . ' ' . ($user->email ?? '') . ' ' . ($record->sex ?: ($user->gender ?? 'N/A')) . ' ' . ($record->course_college ?? $user->course ?? 'N/A') . ' ' . ($user->user_type ?? 'N/A') . ' ' . $statusLabel . ' ' . ($hasCondition ? 'yes with condition medical condition' : 'no condition')) }}">
                        <td>
                            <strong>{{ $user->name ?? 'N/A' }}</strong>
                        </td>
                        <td>{{ $user->gender ?? 'N/A' }}</td>
                        <td>{{ $record->course_college ?? $user->course ?? 'N/A' }}</td>
                        <td>{{ $user->user_type ?? 'N/A' }}</td>
                        <td>{{ \Carbon\Carbon::parse($record->created_at)->format('M d, Y g:i A') }}</td>
                        <td>
                            @if($reviewer)
                                <strong>{{ $reviewer->name }}</strong>
                            @else
                                <span class="health-logbook-missing-value">&mdash;</span>
                            @endif
                        </td>
                        <td>
                            @if($isApproved && $approver)
                                <strong>{{ $approver->name }}</strong>
                            @elseif($isApproved)
                                <span class="health-logbook-muted-value">Not recorded</span>
                            @else
                                <span class="health-logbook-missing-value">&mdash;</span>
                            @endif
                        </td>
                        <td>
                            <span class="status-badge {{ $isApproved ? 'status-approved' : 'status-pending' }}">
                                {{ $isApproved ? 'Approved' : 'Pending' }}
                            </span>
                        </td>
                        <td>
                            @if($hasCondition)
                                <span class="condition-tooltip-wrap">
                                    <span class="status-badge condition-yes" tabindex="0">Yes</span>
                                    <span class="condition-tooltip-bubble" role="tooltip">
                                        <span class="condition-tooltip-title">Medical Condition Details</span>
                                        <ul class="condition-tooltip-list">
                                            @forelse($conditionDetails as $detail)
                                                <li><strong>{{ $detail['label'] }}:</strong> {{ $detail['value'] }}</li>
                                            @empty
                                                <li>Medical condition was flagged, but no specific details were provided.</li>
                                            @endforelse
                                        </ul>
                                    </span>
                                </span>
                            @else
                                <span class="status-badge condition-no">No</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr data-logbook-empty-row>
                        <td colspan="9" class="logbook-empty">No health form records found matching your filters.</td>
                    </tr>
                @endforelse
                @if($logbookRecords->count() > 0)
                    <tr class="health-logbook-empty-hidden" data-logbook-empty-row>
                        <td colspan="9" class="logbook-empty">No health form records found matching your search.</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>

    @if($logbookRecords->total() > 0)
        @php
            $currentPage = $logbookRecords->currentPage();
            $lastPage = $logbookRecords->lastPage();
            $visiblePages = collect(range(1, $lastPage))
                ->filter(fn ($page) => $page === 1 || $page === $lastPage || abs($page - $currentPage) <= 1)
                ->values();
            $previousVisiblePage = null;
        @endphp
        <div class="logbook-pagination">
            <span class="logbook-pagination-meta">
                Showing {{ $logbookRecords->firstItem() }} to {{ $logbookRecords->lastItem() }} of {{ $logbookRecords->total() }} records
            </span>
            <nav class="logbook-pagination-pages" aria-label="Health form logbook pagination">
                @if($logbookRecords->onFirstPage())
                    <span class="logbook-page-link is-disabled" aria-disabled="true">&larr;</span>
                @else
                    <a class="logbook-page-link" href="{{ $logbookRecords->previousPageUrl() }}" rel="prev">&larr;</a>
                @endif

                @foreach($visiblePages as $page)
                    @if($previousVisiblePage !== null && $page > $previousVisiblePage + 1)
                        <span class="logbook-page-ellipsis">...</span>
                    @endif

                    @if($page === $currentPage)
                        <span class="logbook-page-link is-active" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="logbook-page-link" href="{{ $logbookRecords->url($page) }}">{{ $page }}</a>
                    @endif

                    @php($previousVisiblePage = $page)
                @endforeach

                @if($logbookRecords->hasMorePages())
                    <a class="logbook-page-link" href="{{ $logbookRecords->nextPageUrl() }}" rel="next">&rarr;</a>
                @else
                    <span class="logbook-page-link is-disabled" aria-disabled="true">&rarr;</span>
                @endif
            </nav>
        </div>
    @endif
</div>

@include('admin.reports.partials.health-pdf-download-modal')
@push('scripts')
<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('js/health-pdf-direct-download.js') }}?v={{ filemtime(public_path('js/health-pdf-direct-download.js')) }}" defer></script>
@endpush
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.querySelector('[data-open-logbook-filter]')?.addEventListener('click', openFilterModal);
document.querySelector('[data-close-logbook-filter]')?.addEventListener('click', function() { closeFilterModal(); });
document.querySelector('[data-logbook-filter-backdrop]')?.addEventListener('click', closeFilterModal);
document.querySelector('[data-logbook-filter-content]')?.addEventListener('click', function(event) { event.stopPropagation(); });

function openFilterModal() {
    document.getElementById('filterModal').classList.add('active');
}

function closeFilterModal(event) {
    if (event && event.target.id !== 'filterModal') return;
    document.getElementById('filterModal').classList.remove('active');
}

const logbookSearchInput = document.getElementById('searchInput');
const logbookRows = Array.from(document.querySelectorAll('[data-logbook-row]'));
const logbookEmptyRow = document.querySelector('[data-logbook-empty-row]');
const logbookTotalCardValue = document.querySelector('.logbook-total-card span');

function filterVisibleLogbookRows() {
    const query = (logbookSearchInput?.value || '').trim().toLowerCase();
    let visibleCount = 0;

    logbookRows.forEach(function (row) {
        const haystack = row.getAttribute('data-search') || row.textContent.toLowerCase();
        const isVisible = !query || haystack.includes(query);
        row.style.display = isVisible ? '' : 'none';
        if (isVisible) visibleCount += 1;
    });

    if (logbookEmptyRow) {
        logbookEmptyRow.classList.toggle('health-logbook-empty-hidden', visibleCount !== 0);
    }

    if (logbookTotalCardValue) {
        logbookTotalCardValue.textContent = visibleCount.toString();
    }
}

logbookSearchInput?.addEventListener('input', function(event) {
    event.stopPropagation();
    filterVisibleLogbookRows();
});

logbookSearchInput?.addEventListener('keydown', function (event) {
    event.stopPropagation();
    if (event.key === 'Enter') {
        event.preventDefault();
        filterVisibleLogbookRows();
    }
});

document.getElementById('filterForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const searchValue = document.getElementById('searchInput').value;

    let params = new URLSearchParams();
    params.append('q', searchValue);
    params.append('course', this.querySelector('[name="course"]').value);
    params.append('type', this.querySelector('[name="type"]').value);
    params.append('gender', this.querySelector('[name="gender"]').value);
    params.append('condition', this.querySelector('[name="condition"]').value);
    params.append('status', this.querySelector('[name="status"]').value);

    window.location.href = '{{ route($logbookRouteName) }}?' + params.toString();
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeFilterModal();
    }
});
</script>

@endsection
