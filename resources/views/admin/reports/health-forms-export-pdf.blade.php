@php
    $pupLogo = public_path('images/pup_logo_print.jpg');
    $governmentLogo = public_path('images/bagong_pilipinas_logo_print.jpg');
    $footerImage = public_path('images/footer_bg_print.jpg');
    $hasPupLogo = file_exists($pupLogo);
    $hasGovernmentLogo = file_exists($governmentLogo);
    $hasFooterImage = file_exists($footerImage);
    $resolveReportIdentity = static function ($staff, string $fallbackName = 'CLINIC STAFF', string $fallbackPosition = ''): array {
        $profile = data_get($staff, 'adminProfile') ?: $staff;
        $loggedInUser = auth('admin')->user() ?: auth()->user();
        $loggedInName = trim((string) data_get($loggedInUser, 'name'));
        $name = $loggedInName !== ''
            ? $loggedInName
            : trim((string) (data_get($profile, 'report_name') ?: data_get($staff, 'report_name') ?: data_get($staff, 'name')));
        $name = $name !== '' ? $name : $fallbackName;
        $position = trim((string) (data_get($profile, 'report_position') ?: data_get($staff, 'report_position')));
        $credentials = trim((string) (data_get($profile, 'report_credentials') ?: data_get($staff, 'report_credentials')));
        if ($credentials !== '' && stripos($name, $credentials) === false) {
            $name = trim($name . ', ' . $credentials, ', ');
        }

        return [
            'name' => $name,
            'position' => $position !== '' ? $position : $fallbackPosition,
        ];
    };
    $preparedByIdentity = $preparedByIdentityOverride ?? $resolveReportIdentity($preparedBy ?? null);
    $preparedByName = $preparedByIdentity['name'];
    $preparedByPosition = $preparedByIdentity['position'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Health Forms Export</title>
    <style nonce="{{ request()->attributes->get('csp_nonce') }}">
        @page {
            size: A4 portrait;
            margin: 150px 36px 88px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            color: #000;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12px;
            line-height: 1.28;
        }

        .official-header {
            position: fixed;
            top: -122px;
            right: 0;
            left: 0;
            height: 96px;
            padding: 4px 136px 6px;
            text-align: center;
        }

        .official-logo {
            position: absolute;
            top: 2px;
            left: 28px;
            width: 96px;
            height: 96px;
            object-fit: contain;
        }

        .government-logo {
            position: absolute;
            top: 2px;
            right: 28px;
            width: 96px;
            height: 96px;
            object-fit: contain;
        }

        .logo-fallback {
            display: inline-block;
            padding-top: 22px;
            border: 1px solid #800000;
            border-radius: 50%;
            color: #800000;
            font-size: 9px;
            font-weight: 700;
            text-align: center;
        }

        .official-university {
            width: auto;
            margin: 16px 0 0;
            font-family: "Times New Roman", Times, serif;
            font-size: 16px;
            font-weight: 400;
            line-height: 1.05;
            text-align: center;
        }

        .official-office {
            width: auto;
            margin: 0;
            font-family: "Times New Roman", Times, serif;
            font-size: 16px;
            font-weight: 700;
            font-style: italic;
            line-height: 1.05;
            text-align: center;
        }

        .official-campus {
            width: auto;
            margin: 0;
            font-size: 14px;
            font-weight: 400;
            line-height: 1.05;
            text-align: center;
        }

        .official-footer {
            position: fixed;
            right: 0;
            bottom: -74px;
            left: 0;
            font-family: Arial, Helvetica, sans-serif;
            color: #000;
        }

        .footer-layout {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .footer-layout td {
            border: 0;
            padding: 0;
            vertical-align: top;
        }

        .footer-copy-cell {
            width: 40%;
            padding-left: 24px !important;
        }

        .footer-image-cell {
            width: 60%;
            text-align: left;
        }

        .footer-contact {
            margin: 0;
            font-size: 10px;
            line-height: 1.28;
        }

        .footer-motto {
            margin: 4px 0 0;
            font-family: "Times New Roman", Times, serif;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.08;
            letter-spacing: .35px;
            text-transform: uppercase;
        }

        .footer-image {
            width: 410px;
            max-height: 60px;
            object-fit: contain;
        }

        .footer-note {
            margin: 3px 0 0;
            color: #7f1d1d;
            font-size: 7.5px;
            line-height: 1.15;
            text-align: center;
            white-space: nowrap;
        }

        .report-heading {
            margin: 0 0 10px;
            text-align: center;
        }

        .report-heading h1 {
            margin: 0;
            font-size: 14px;
            font-weight: 700;
            line-height: 1.15;
        }

        .report-heading .report-level {
            margin: 4px 0 0;
            font-size: 11px;
            font-weight: 700;
        }

        .health-export-meta {
            width: 100%;
            margin: 14px 0 10px;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .health-export-meta td {
            border: 0;
            padding: 4px;
            font-size: 11px;
            vertical-align: bottom;
        }

        .health-export-meta .meta-label {
            display: inline-block;
            min-width: 65px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .health-export-meta .meta-value {
            display: inline-block;
            min-width: 150px;
            border-bottom: 1px solid #000;
            padding: 0 4px 1px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .health-export-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .health-export-table thead {
            display: table-header-group;
        }

        .health-export-table th,
        .health-export-table td {
            border: 1px solid #000;
            padding: 5px 6px;
            font-size: 12px;
            line-height: 1.28;
            text-align: center;
            vertical-align: middle;
            overflow-wrap: anywhere;
            word-wrap: break-word;
        }

        .health-export-table th {
            height: 42px;
            font-size: 11px;
            font-weight: 700;
        }

        .health-export-table .is-left {
            text-align: left;
        }

        .health-export-table .dose-line {
            display: block;
            margin-top: 2px;
        }

        .health-export-table .empty-row td {
            padding: 18px 6px;
            color: #4b5563;
            font-style: italic;
            text-align: center;
        }

        .health-export-signatures {
            width: 100%;
            margin-top: 25px;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .health-export-signatures td {
            width: 50%;
            border: 0;
            padding: 0 28px;
            font-size: 9px;
            vertical-align: top;
        }

        .health-export-signature-space {
            height: 30px;
        }

        .health-export-signature-name {
            border-bottom: 1px solid #000;
            padding-bottom: 2px;
            font-size: 10px;
            font-weight: 700;
            text-align: center;
            text-transform: uppercase;
        }

        .health-export-signature-role {
            margin-top: 2px;
            text-align: center;
        }

    /* Dompdf fallback for the extracted declarations. */
    .health-export-column-16.health-export-column-16.health-export-column-16.health-export-column-16 { width: 16%; }
    .health-export-column-15.health-export-column-15.health-export-column-15.health-export-column-15 { width: 15%; }
    .health-export-column-10.health-export-column-10.health-export-column-10.health-export-column-10 { width: 10%; }
    .health-export-column-17.health-export-column-17.health-export-column-17.health-export-column-17 { width: 17%; }
    .health-export-column-14.health-export-column-14.health-export-column-14.health-export-column-14 { width: 14%; }
    .health-export-column-11.health-export-column-11.health-export-column-11.health-export-column-11 { width: 11%; }
    /* Outrank page ID rules without blocking inline CSSOM updates. */
    :is(#reports-csp-priority#reports-csp-priority, .health-export-column-16) { width: 16%; }
    :is(#reports-csp-priority#reports-csp-priority, .health-export-column-15) { width: 15%; }
    :is(#reports-csp-priority#reports-csp-priority, .health-export-column-10) { width: 10%; }
    :is(#reports-csp-priority#reports-csp-priority, .health-export-column-17) { width: 17%; }
    :is(#reports-csp-priority#reports-csp-priority, .health-export-column-14) { width: 14%; }
    :is(#reports-csp-priority#reports-csp-priority, .health-export-column-11) { width: 11%; }
</style>
</head>
<body>
    @if($showLetterhead ?? true)
    <header class="official-header">
        @if($hasPupLogo)
            <img class="official-logo" src="{{ $pupLogo }}" alt="PUP Logo">
        @else
            <span class="official-logo logo-fallback">PUP</span>
        @endif

        @if($hasGovernmentLogo)
            <img class="government-logo" src="{{ $governmentLogo }}" alt="Bagong Pilipinas Logo">
        @else
            <span class="government-logo logo-fallback">BP</span>
        @endif

        <p class="official-university">Polytechnic University of the Philippines</p>
        <p class="official-office">Medical Services Department</p>
        <p class="official-campus">Taguig Campus</p>
    </header>

    <footer class="official-footer">
        <table class="footer-layout">
            <tr>
                <td class="footer-copy-cell">
                    <p class="footer-contact">
                        Gen. Santos Avenue, Lower Bicutan, Taguig City 1632<br>
                        Direct Line: (02) 8837 5858 to 60 | Email: taguig@pup.edu.ph<br>
                        Website: www.pup.edu.ph | Inquiries: https://bit.ly/PUPSINTA
                    </p>
                    <p class="footer-motto">A Leading Comprehensive<br>Polytechnic University in Asia</p>
                </td>
                <td class="footer-image-cell">
                    @if($hasFooterImage)
                        <img class="footer-image" src="{{ $footerImage }}" alt="PUP accreditation marks">
                    @endif
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <p class="footer-note">
                        This is system-generated, signature is not required. This document contains personal-identifiable information that is subject to Data Privacy. Please keep this document protected and in a safe place.
                    </p>
                </td>
            </tr>
        </table>
    </footer>

    @endif

    @unless($letterheadOnly ?? false)
    <main>
        <div class="report-heading">
            <h1>{{ $reportCourse }}</h1>
            <p class="report-level">{{ $reportLevel !== '' ? $reportLevel . ' ' : '' }}SY {{ $schoolYear }}</p>
        </div>

        <table class="health-export-meta">
            <tr>
                <td>
                    <span class="meta-label">Name:</span>
                    <span class="meta-value">{{ $preparedByName }}</span>
                </td>
                <td>
                    <span class="meta-label">Date:</span>
                    <span class="meta-value">{{ ($submissionDate ?? $generatedAt)->format('M d, Y') }}</span>
                </td>
            </tr>
            <tr>
                <td>
                    <span class="meta-label">Position:</span>
                    <span class="meta-value">{{ $preparedByPosition }}</span>
                </td>
                <td>
                    <span class="meta-label">Unit:</span>
                    <span class="meta-value">Taguig Campus</span>
                </td>
            </tr>
        </table>

        <table class="health-export-table">
            <colgroup>
                <col class="health-export-column-16">
                <col class="health-export-column-15">
                <col class="health-export-column-10">
                <col class="health-export-column-17">
                <col class="health-export-column-17">
                <col class="health-export-column-14">
                <col class="health-export-column-11">
            </colgroup>
            <thead>
                <tr>
                    <th>SURNAME, FIRST NAME,<br>MIDDLE NAME</th>
                    <th>Present Address</th>
                    <th>Contact Number<br>(Student)</th>
                    <th>2 Names of Parents / Guardian with Contact Number (Required)</th>
                    <th>COVID Vaccination - Fully Vaccinated (First and Second Dose)</th>
                    <th>Medical Condition / Findings</th>
                    <th>Living with Parent - P<br>Guardian - G<br>Boarding House - BH</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td class="is-left">{{ $row['name'] }}</td>
                        <td>{{ $row['address'] }}</td>
                        <td>{{ $row['contact'] }}</td>
                        <td>{{ $row['guardian'] }}</td>
                        <td>
                            {{ $row['vaccination_status'] }}
                            @foreach($row['vaccination_doses'] as $dose)
                                <span class="dose-line">{{ $dose }}</span>
                            @endforeach
                        </td>
                        <td>{{ $row['illness'] }}</td>
                        <td>{{ $row['living_with'] }}</td>
                    </tr>
                @empty
                    <tr class="empty-row">
                        <td colspan="7">No health form records matched the selected filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if($showSignatures ?? true)
        <table class="health-export-signatures">
            <tr>
                <td>Prepared by:</td>
                <td>Noted by:</td>
            </tr>
            <tr>
                <td class="health-export-signature-space"></td>
                <td class="health-export-signature-space"></td>
            </tr>
            <tr>
                <td>
                    <div class="health-export-signature-name">{{ $preparedByName }}</div>
                    <div class="health-export-signature-role">{{ $preparedByPosition }}</div>
                </td>
                <td>
                    <div class="health-export-signature-name">Branch Director</div>
                </td>
            </tr>
        </table>
        @endif
    </main>
    @endunless
</body>
</html>
