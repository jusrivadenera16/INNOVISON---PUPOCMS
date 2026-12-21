<?php

namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\MedicalConditions;
use App\Models\Category;
use App\Models\Consultation;
use App\Models\ConsultationEvaluation;
use App\Models\Appointment;
use App\Models\ActivityLog;
use App\Models\ClinicServiceOption;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\HealthProfile;
use App\Models\HealthFormSubmission;
use App\Models\EmployeeHealthProfile;
use App\Models\DependentsProfile;
use App\Models\MarClearanceType;
use App\Models\User;
use App\Services\MarClearanceIssuanceService;
use App\Services\HealthRecordHistoryService;
use App\Services\HealthRecordSchemaCache;
use App\Services\HealthFormsPdfExport;
use App\Services\EmployeeHealthFormHistoryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ReportsController extends Controller
{
    public function pulledOutRecords(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $userType = strtolower(trim((string) $request->query('user_type', '')));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        $query = HealthProfile::query()
            ->pulledOut()
            ->with(['user', 'pulloutCompletedBy'])
            ->orderByDesc('pullout_completed_at')
            ->orderByDesc('id');

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $like = '%' . $search . '%';
                $builder->where('reference_number', 'like', $like)
                    ->orWhere('student_number', 'like', $like)
                    ->orWhere('pullout_reason', 'like', $like)
                    ->orWhereHas('user', function ($userQuery) use ($like) {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('student_number', 'like', $like)
                            ->orWhere('employee_number', 'like', $like);
                    });
            });
        }

        if ($userType !== '') {
            $query->whereHas('user', function ($userQuery) use ($userType) {
                $userQuery->where(function ($builder) use ($userType) {
                    $like = '%' . $userType . '%';
                    $builder->whereRaw("LOWER(COALESCE(user_type, '')) LIKE ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(idp_role, '')) LIKE ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(user_role, '')) LIKE ?", [$like]);
                });
            });
        }

        if ($dateFrom !== '') {
            $query->whereDate('pullout_completed_at', '>=', $dateFrom);
        }
        if ($dateTo !== '') {
            $query->whereDate('pullout_completed_at', '<=', $dateTo);
        }

        $records = $query->paginate(20)->withQueryString();
        $totalPulledOut = HealthProfile::query()->pulledOut()->count();
        $pulledOutThisMonth = HealthProfile::query()
            ->pulledOut()
            ->whereBetween('pullout_completed_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->count();

        return view('admin.reports.pulled-out-records', compact(
            'records',
            'search',
            'userType',
            'dateFrom',
            'dateTo',
            'totalPulledOut',
            'pulledOutThisMonth'
        ));
    }

    public function showPulledOutRecord(HealthProfile $healthProfile)
    {
        abort_unless($healthProfile->pullout_status === HealthProfile::PULLOUT_COMPLETED, 404);

        $healthProfile->load([
            'user',
            'pulloutRequestedBy',
            'pulloutCompletedBy',
            'healthFormSubmissions',
        ]);

        return view('admin.reports.pulled-out-record', [
            'profile' => $healthProfile,
            'healthRecordHistory' => app(HealthRecordHistoryService::class)->forStudentProfile($healthProfile),
        ]);
    }

    private function formatInventoryQuantity(float $value): string
    {
        if (abs($value - round($value)) < 0.00001) {
            return (string) (int) round($value);
        }

        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    private function inventoryReportCategoryLabel(Item $item): string
    {
        if ($item->category === 'Medicine') {
            if (!empty($item->medicine_type)) {
                return 'Medicine (' . $item->medicine_type . ')';
            }
        }

        return (string) $item->category;
    }

    private function consumedStockQuantityForItem(Item $item, float $consumedTotal): float
    {
        return $item->convertDispensingQuantityToStockQuantity($consumedTotal);
    }

    private function parseReportDate(string $value, Carbon $fallback): Carbon
    {
        $value = trim($value);

        foreach (['d/m/Y', 'Y-m-d'] as $format) {
            try {
                $date = Carbon::createFromFormat('!' . $format, $value);
                if ($date && $date->format($format) === $value) {
                    return $date;
                }
            } catch (\Throwable $exception) {
                // Try the next supported input format.
            }
        }

        return $fallback->copy();
    }

    private function applyHealthApprovalDateRange($query, Carbon $dateFrom, Carbon $dateTo)
    {
        return $query->where(function ($builder) use ($dateFrom, $dateTo) {
            $builder->whereBetween('verified_at', [$dateFrom, $dateTo])
                ->orWhere(function ($fallback) use ($dateFrom, $dateTo) {
                    $fallback->whereNull('verified_at')
                        ->whereBetween('created_at', [$dateFrom, $dateTo]);
                });
        });
    }

    private function healthApprovalDate(?HealthProfile $profile): ?Carbon
    {
        if (!$profile) {
            return null;
        }

        return $profile->verified_at ?? $profile->created_at;
    }

    private function healthApprovalDateSql(): string
    {
        return 'COALESCE(verified_at, created_at)';
    }

    private function normalizeHealthProfileNumber($value): ?float
    {
        $normalized = preg_replace('/[^0-9.]/', '', (string) $value);

        if ($normalized === '') {
            return null;
        }

        return (float) $normalized;
    }

    private function healthProfileBmi(HealthProfile $profile): ?float
    {
        $height = $this->normalizeHealthProfileNumber($profile->height ?: optional($profile->user)->height);
        $weight = $this->normalizeHealthProfileNumber($profile->weight ?: optional($profile->user)->weight);

        if (!$height || !$weight) {
            return null;
        }

        $heightMeters = $height > 3 ? $height / 100 : $height;

        if ($heightMeters <= 0) {
            return null;
        }

        return round($weight / ($heightMeters * $heightMeters), 1);
    }

    private function healthProfileBmiCategory(?float $bmi): string
    {
        if ($bmi === null) {
            return 'no_bmi';
        }

        return match (true) {
            $bmi < 18.5 => 'underweight',
            $bmi < 25 => 'normal',
            $bmi < 30 => 'overweight',
            default => 'obese',
        };
    }

    private function healthProfileBmiCategoryLabel(?float $bmi): string
    {
        return match ($this->healthProfileBmiCategory($bmi)) {
            'underweight' => 'Underweight',
            'normal' => 'Normal',
            'overweight' => 'Overweight',
            'obese' => 'Obese',
            default => 'No BMI recorded',
        };
    }

    private function healthProfileTextValue($value): string
    {
        if (is_array($value)) {
            return collect($value)
                ->filter(fn ($item) => trim((string) $item) !== '')
                ->implode(', ');
        }

        return trim((string) $value);
    }

    private function healthProfileConditionText(HealthProfile $profile, string $source = 'all'): string
    {
        $source = in_array($source, ['all', 'health_form', 'final_review', 'remarks'], true) ? $source : 'all';

        $healthFormParts = [
            $profile->has_disability === 'Yes' ? 'Disability: ' . ($this->healthProfileTextValue($profile->disability_type) ?: 'Yes') : '',
            $profile->has_illness === 'Yes' ? 'Illness: Yes' : '',
            $this->healthProfileTextValue($profile->medical_history),
            $this->healthProfileTextValue($profile->other_illness),
            $this->healthProfileTextValue($profile->food_allergies),
            $this->healthProfileTextValue($profile->medicine_allergies),
            $this->healthProfileTextValue($profile->other_med_allergies),
        ];

        $finalReviewParts = [
            $this->healthProfileTextValue($profile->physical_assessment_status),
            $this->healthProfileTextValue($profile->medical_condition_remarks),
            $this->healthProfileTextValue($profile->med_assessment_remarks),
        ];

        $remarksParts = [
            $this->healthProfileTextValue($profile->assessment_remarks),
            $this->healthProfileTextValue($profile->med_assessment_remarks),
            $this->healthProfileTextValue($profile->medical_condition_remarks),
            $this->healthProfileTextValue($profile->pending_reason),
            $this->healthProfileTextValue($profile->encode_remarks),
        ];

        $parts = match ($source) {
            'health_form' => $healthFormParts,
            'final_review' => $finalReviewParts,
            'remarks' => $remarksParts,
            default => array_merge($healthFormParts, $finalReviewParts, $remarksParts),
        };

        return collect($parts)
            ->map(fn ($part) => trim((string) $part))
            ->filter(fn ($part) => $part !== '' && $part !== '[]')
            ->unique()
            ->implode(' | ');
    }

    private function healthConditionKeywordSuggestions(int $limit = 18): Collection
    {
        return HealthProfile::query()
            ->latest('updated_at')
            ->limit(250)
            ->get([
                'medical_history',
                'other_illness',
                'food_allergies',
                'medicine_allergies',
                'other_med_allergies',
                'medical_condition_remarks',
                'assessment_remarks',
                'med_assessment_remarks',
                'pending_reason',
                'encode_remarks',
            ])
            ->flatMap(function (HealthProfile $profile) {
                return [
                    $this->healthProfileTextValue($profile->medical_history),
                    $this->healthProfileTextValue($profile->other_illness),
                    $this->healthProfileTextValue($profile->food_allergies),
                    $this->healthProfileTextValue($profile->medicine_allergies),
                    $this->healthProfileTextValue($profile->other_med_allergies),
                    $this->healthProfileTextValue($profile->medical_condition_remarks),
                    $this->healthProfileTextValue($profile->assessment_remarks),
                    $this->healthProfileTextValue($profile->med_assessment_remarks),
                    $this->healthProfileTextValue($profile->pending_reason),
                    $this->healthProfileTextValue($profile->encode_remarks),
                ];
            })
            ->flatMap(function ($value) {
                return preg_split('/[|;,\\r\\n]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            })
            ->map(function ($value) {
                $value = trim(preg_replace('/\s+/', ' ', (string) $value));
                $value = preg_replace('/^(?:Medical Condition|Condition|Remarks?|Reason|Pending Reason|Nurse Remarks|Assessment Remarks|Medical Assessment Remarks|Final Review Remarks)\s*:\s*/i', '', $value) ?? $value;

                return trim(Str::limit(trim($value, " \t\n\r\0\x0B-:"), 44, ''));
            })
            ->filter(fn ($value) => $value !== '' && $value !== '[]' && mb_strlen($value) >= 3)
            ->reject(function ($value) {
                $normalized = mb_strtolower(trim((string) $value));
                $plain = preg_replace('/[^a-z0-9]+/', '', $normalized) ?? $normalized;

                if (in_array($normalized, ['yes', 'none', 'n/a', 'na', 'normal', 'no findings', 'no restriction'], true)) {
                    return true;
                }

                if (preg_match('/^\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}$/', (string) $value)
                    || preg_match('/^\d{4}[\/\-]\d{1,2}[\/\-]\d{1,2}$/', (string) $value)) {
                    return true;
                }

                if (preg_match('/\bdr\.?\b|\bdoctor\b/i', (string) $value)
                    || preg_match('/\bOD\s*:\s*\d+.*\bOS\s*:\s*\d+/i', (string) $value)) {
                    return true;
                }

                if (in_array($plain, ['normalpe', 'normalpefindings', 'normalpr', 'normalfindings', 'nofindings', 'norestriction'], true)) {
                    return true;
                }

                return str_contains($normalized, 'normal')
                    && preg_match('/\b(p\.?e\.?|pr|findings?)\b/i', (string) $value);
            })
            ->unique(fn ($value) => mb_strtolower($value))
            ->take($limit)
            ->values();
    }

    public function digitalLogbook(Request $request)
    {
        return view('admin.reports.digital-logbook');
    }

    public function dailyTreatmentRecord(Request $request)
    {
        $dateFrom = $this->parseReportDate(
            (string) $request->query('date_from', ''),
            now()->startOfMonth()
        )->startOfDay();
        $dateTo = $this->parseReportDate(
            (string) $request->query('date_to', ''),
            now()
        )->endOfDay();

        if ($dateFrom->gt($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo->copy()->startOfDay(), $dateFrom->copy()->endOfDay()];
        }

        $consultations = Consultation::query()
            ->with([
                'user.healthProfile',
                'medicalCondition.category',
                'medicineItem',
                'medicines.item',
                'attendingStaff.adminProfile',
            ])
            ->whereBetween('consultation_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->orderBy('consultation_date')
            ->orderBy('time_in')
            ->orderBy('created_at')
            ->get();

        return view('admin.reports.daily-treatment-record', compact(
            'dateFrom',
            'dateTo',
            'consultations',
        ));
    }

    public function appointmentStatistics(Request $request)
    {
        $legacyMonth = trim((string) $request->query('month', ''));
        $monthFrom = trim((string) $request->query('month_from', $legacyMonth ?: now()->format('Y-m')));
        $monthTo = trim((string) $request->query('month_to', $legacyMonth ?: $monthFrom));

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthFrom)) {
            $monthFrom = now()->format('Y-m');
        }

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthTo)) {
            $monthTo = $monthFrom;
        }

        $monthStart = Carbon::createFromFormat('Y-m-d', $monthFrom . '-01')->startOfMonth();
        $monthEnd = Carbon::createFromFormat('Y-m-d', $monthTo . '-01')->endOfMonth();

        if ($monthStart->gt($monthEnd)) {
            [$monthStart, $monthEnd] = [
                Carbon::createFromFormat('Y-m-d', $monthTo . '-01')->startOfMonth(),
                Carbon::createFromFormat('Y-m-d', $monthFrom . '-01')->endOfMonth(),
            ];
            [$monthFrom, $monthTo] = [$monthTo, $monthFrom];
        }

        $filters = [
            'month_from' => $monthFrom,
            'month_to' => $monthTo,
            'patient_type' => $this->normalizeAppointmentStatsFilter((string) $request->query('patient_type', ''), ['student', 'faculty', 'admin', 'dependent']),
            'status' => $this->normalizeAppointmentStatsFilter((string) $request->query('status', ''), ['pending', 'approved', 'completed', 'cancelled', 'rejected', 'expired', 'missed']),
            'service' => $this->normalizeAppointmentStatsFilter((string) $request->query('service', ''), ['general_consultation', 'blood_pressure_monitoring']),
            'source' => $this->normalizeAppointmentStatsFilter((string) $request->query('source', ''), ['online', 'walk-in']),
        ];

        $appointmentRows = Appointment::query()
            ->with('user')
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->get()
            ->map(function (Appointment $appointment) {
                $source = $this->appointmentStatsSource($appointment->type ?? null, 'online');

                return [
                    'date' => Carbon::parse($appointment->date),
                    'time' => $appointment->time ? Carbon::parse($appointment->time) : null,
                    'patient_type' => $this->appointmentStatsPatientType($appointment->user_type ?: optional($appointment->user)->user_type ?: optional($appointment->user)->user_role),
                    'status' => $this->appointmentStatsStatus($appointment->status),
                    'service' => $this->appointmentStatsService($appointment->service ?: null),
                    'source' => $source,
                    'reason' => trim((string) ($appointment->reason ?: '')),
                ];
            });

        $allRows = $appointmentRows
            ->sortBy(fn ($row) => $row['date']->timestamp)
            ->values();
        $rows = $allRows
            ->when($filters['patient_type'] !== '', fn ($collection) => $collection->where('patient_type', $filters['patient_type']))
            ->when($filters['status'] !== '', fn ($collection) => $collection->where('status', $filters['status']))
            ->when($filters['service'] !== '', fn ($collection) => $collection->where('service', $filters['service']))
            ->when($filters['source'] !== '', fn ($collection) => $collection->where('source', $filters['source']))
            ->values();

        $totalAppointments = $rows->count();
        $uniqueDayCount = max(1, $monthStart->diffInDays($monthEnd) + 1);
        $averagePerDay = $totalAppointments / $uniqueDayCount;

        $summaryCards = [
            ['label' => 'Total Records', 'value' => $totalAppointments, 'hint' => 'Filtered activity'],
            ['label' => 'Online', 'value' => $rows->where('source', 'online')->count(), 'hint' => 'Online appointment requests'],
            ['label' => 'Walk-in', 'value' => $rows->where('source', 'walk-in')->count(), 'hint' => 'Same-day clinic visits'],
            ['label' => 'Average Appointments / Day', 'value' => number_format($averagePerDay, 1), 'hint' => 'Across selected range'],
        ];

        $statusBreakdown = $this->appointmentStatsBreakdown($rows, 'status', [
            'pending', 'approved', 'completed', 'cancelled', 'rejected', 'expired', 'missed',
        ]);
        $patientTypeBreakdown = $this->appointmentStatsBreakdown($rows, 'patient_type', [
            'student', 'faculty', 'admin', 'dependent',
        ]);
        $sourceBreakdown = $this->appointmentStatsBreakdown($rows, 'source', ['online', 'walk-in']);
        $topReasons = $this->appointmentStatsBreakdown($rows, 'reason')->take(5)->values();
        $serviceBreakdown = $this->appointmentStatsBreakdown($rows, 'service')->take(5)->values();

        $peakHours = $rows
            ->filter(fn ($row) => $row['time'] instanceof Carbon)
            ->groupBy(fn ($row) => $row['time']->format('g A'))
            ->map(fn ($items, $hour) => ['label' => $hour, 'value' => $items->count()])
            ->sortByDesc('value')
            ->take(5)
            ->values();

        $groupByMonth = $monthStart->diffInDays($monthEnd) > 62;
        $today = now()->startOfDay();

        if ($groupByMonth) {
            $trendRows = $rows
                ->groupBy(fn ($row) => $row['date']->format('M Y'))
                ->map(fn ($items, $label) => ['label' => $label, 'value' => $items->count()])
                ->values();

            if ($trendRows->isEmpty()) {
                $trendRows = collect([['label' => $monthStart->format('M Y'), 'value' => 0]]);
            }
        } else {
            $anchorDate = $today->betweenIncluded($monthStart->copy()->startOfDay(), $monthEnd->copy()->startOfDay())
                ? $today
                : $monthEnd->copy()->startOfDay();

            $trendRows = collect([2, 1, 0])
                ->map(function (int $daysAgo) use ($rows, $anchorDate) {
                    $date = $anchorDate->copy()->subDays($daysAgo);

                    return [
                        'label' => $date->format('M d'),
                        'value' => $rows->filter(fn ($row) => $row['date']->isSameDay($date))->count(),
                        'row_class' => $daysAgo === 0 ? 'is-current' : 'is-muted',
                    ];
                })
                ->values();
        }

        $trendTotal = $trendRows->sum('value');

        return view('admin.reports.appointment-statistics', compact(
            'filters',
            'monthStart',
            'monthEnd',
            'summaryCards',
            'statusBreakdown',
            'patientTypeBreakdown',
            'sourceBreakdown',
            'topReasons',
            'serviceBreakdown',
            'peakHours',
            'trendRows',
            'trendTotal',
            'totalAppointments',
            'averagePerDay'
        ));
    }

    private function normalizeAppointmentStatsFilter(string $value, array $allowed): string
    {
        $value = strtolower(trim($value));

        return in_array($value, $allowed, true) ? $value : '';
    }

    private function appointmentStatsPatientType(?string $value): string
    {
        return match (strtolower(trim((string) $value))) {
            'faculty' => 'faculty',
            'admin', 'staff', 'regular' => 'admin',
            'guest', 'dependent', 'dependents' => 'dependent',
            default => 'student',
        };
    }

    private function appointmentStatsService(?string $value): string
    {
        $service = strtolower(trim((string) $value));

        if (str_contains($service, 'blood') || str_contains($service, 'bp')) {
            return 'blood_pressure_monitoring';
        }

        return 'general_consultation';
    }

    private function appointmentStatsSource(?string $value, string $default = 'online'): string
    {
        $source = strtolower(trim((string) $value));

        if ($source === '') {
            return $default;
        }

        return in_array($source, ['walkin', 'walk-in', 'walk in'], true) ? 'walk-in' : 'online';
    }

    private function appointmentStatsStatus(?string $value): string
    {
        $status = strtolower(trim((string) $value));

        return match ($status) {
            'approved' => 'approved',
            'completed', 'complete' => 'completed',
            'cancelled', 'canceled' => 'cancelled',
            'rejected' => 'rejected',
            'expired' => 'expired',
            'missed' => 'missed',
            default => 'pending',
        };
    }

    private function appointmentStatsBreakdown(Collection $rows, string $key, array $preferredOrder = []): Collection
    {
        $items = $rows
            ->map(fn ($row) => trim((string) ($row[$key] ?? '')))
            ->filter()
            ->countBy()
            ->map(fn ($count, $label) => [
                'label' => $this->appointmentStatsLabel($label),
                'raw_label' => $label,
                'value' => $count,
            ]);

        if ($preferredOrder !== []) {
            return collect($preferredOrder)
                ->map(fn ($label) => $items->get($label, [
                    'label' => $this->appointmentStatsLabel($label),
                    'raw_label' => $label,
                    'value' => 0,
                ]))
                ->values();
        }

        return $items->sortByDesc('value')->values();
    }

    private function appointmentStatsLabel(string $value): string
    {
        return (string) Str::of($value)
            ->replace(['-', '_'], ' ')
            ->title();
    }

    private function normalizeReportPatientType(?string $value): ?string
    {
        return app(\App\Services\MarPatientTypeNormalizer::class)->normalize($value);
    }

    private function firstReportPatientType(...$values): ?string
    {
        foreach ($values as $value) {
            $patientType = $this->normalizeReportPatientType($value);

            if ($patientType !== null) {
                return $patientType;
            }
        }

        return null;
    }

    private function normalizeReportGender(?string $value): ?string
    {
        $gender = strtolower(trim((string) $value));

        return match ($gender) {
            'male' => 'male',
            'female' => 'female',
            default => null,
        };
    }

    private function emptyGadTable(): array
    {
        $row = ['student' => 0, 'faculty' => 0, 'admin' => 0, 'dependent' => 0, 'total' => 0];

        return [
            'female' => $row,
            'male' => $row,
            'pwd_male' => $row,
            'pwd_female' => $row,
            'senior_male' => $row,
            'senior_female' => $row,
            'total' => $row,
        ];
    }

    private function incrementGadRow(array &$table, string $rowKey, string $patientType): void
    {
        $table[$rowKey][$patientType]++;
        $table[$rowKey]['total']++;
    }

    private function reportUserProfileRelations(): array
    {
        $relations = ['healthProfile'];

        if (\Schema::hasTable('health_profile_emp')) {
            $relations[] = 'employeeHealthProfile';
        }

        if (\Schema::hasTable('dependents_profiles')) {
            $relations[] = 'dependentProfile';
        }

        return $relations;
    }

    private function buildMarServiceSummary(
        Carbon $dateFrom,
        Carbon $dateTo,
        ?Collection $consultations = null
    ): array
    {
        $patientTypes = ['student', 'faculty', 'admin', 'dependent'];
        if ($consultations === null) {
            $profileRelations = collect($this->reportUserProfileRelations())
                ->map(fn (string $relation) => 'user.' . $relation)
                ->all();
            $consultations = Consultation::query()
                ->with(array_merge(['user'], $profileRelations))
                ->whereBetween('consultation_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
                ->get();
        }

        $countsFor = function (Collection $records) use ($patientTypes): array {
            $counts = array_fill_keys($patientTypes, 0);

            foreach ($records as $record) {
                $patientType = $this->firstReportPatientType(
                    optional($record->user)->user_type,
                    optional($record->user)->idp_role,
                    $record->user_type,
                    $record->user_role,
                    optional($record->user)->user_role
                );

                if ($patientType !== null && array_key_exists($patientType, $counts)) {
                    $counts[$patientType]++;
                }
            }

            return $counts;
        };

        $referralOptions = ClinicServiceOption::query()
            ->forGroup(ClinicServiceOption::GROUP_REFERRAL)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        if ($referralOptions->isEmpty()) {
            $referralOptions = collect([
                (object) ['code' => 'hospital_without_nurse', 'name' => 'Refer to Hospital (Without Nurse)'],
                (object) ['code' => 'hospital_with_nurse', 'name' => 'Refer to Hospital (With Nurse)'],
                (object) ['code' => 'general', 'name' => 'Referral (General)'],
            ]);
        }

        $referrals = $referralOptions->map(function ($option) use ($consultations, $countsFor): array {
            $label = preg_replace('/^Refer to\s+/i', 'Ref. to ', (string) $option->name);

            return [
                'label' => $label ?: (string) $option->name,
                'counts' => $countsFor($consultations->filter(
                    fn ($consultation) => trim((string) $consultation->referral_type) === (string) $option->code
                )),
            ];
        })->values()->all();

        $otherOptions = ClinicServiceOption::query()
            ->forGroup(ClinicServiceOption::GROUP_OTHER_SERVICE)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $clinicDocumentServices = $countsFor($consultations->filter(
            fn ($consultation) => strcasecmp(trim((string) $consultation->service), 'Clinic Document Services') === 0
        ));
        $otherServiceNames = $otherOptions
            ->map(fn (ClinicServiceOption $option) => $option->serviceLabel())
            ->reject(fn ($name) => strcasecmp(trim((string) $name), 'Clinic Document Services') === 0)
            ->toBase()
            ->unique()
            ->values();
        $otherServices = $countsFor($consultations->filter(function ($consultation) use ($otherServiceNames): bool {
            return $otherServiceNames->contains(trim((string) $consultation->service));
        }));
        $laboratoryImagingRecords = $consultations->filter(fn ($consultation) =>
            $consultation->laboratory_imaging_type === 'laboratories_imaging'
            && trim((string) $consultation->laboratory_imaging_request) !== ''
        );
        $laboratoryImagingDetails = $laboratoryImagingRecords
            ->groupBy(fn ($consultation) => strtolower(trim((string) $consultation->laboratory_imaging_request)))
            ->map(function (Collection $records) use ($countsFor): array {
                $first = $records->first();

                return [
                    'name' => trim((string) $first->laboratory_imaging_request),
                    'counts' => $countsFor($records),
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();
        $otherRecommendationRecords = $consultations->filter(fn ($consultation) =>
            $consultation->laboratory_imaging_type === 'others'
            && trim((string) $consultation->laboratory_imaging_request) !== ''
        );
        $otherRecommendationDetails = $otherRecommendationRecords
            ->groupBy(fn ($consultation) => strtolower(trim((string) $consultation->laboratory_imaging_request)))
            ->map(function (Collection $records) use ($countsFor): array {
                $first = $records->first();

                return [
                    'name' => trim((string) $first->laboratory_imaging_request),
                    'counts' => $countsFor($records),
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();

        $onlineConsultations = $consultations->filter(
            fn ($consultation) => strtolower(trim((string) $consultation->consultation_source)) === 'online'
        );
        $onlineProviders = ClinicServiceOption::query()
            ->forGroup(ClinicServiceOption::GROUP_ONLINE_CONSULTATION)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $onlineRows = $onlineProviders->map(function (ClinicServiceOption $option) use ($onlineConsultations, $countsFor): array {
            $serviceLabel = $option->serviceLabel();

            return [
                'label' => $serviceLabel,
                'counts' => $countsFor($onlineConsultations->filter(
                    fn ($consultation) => trim((string) $consultation->service) === $serviceLabel
                )),
            ];
        })->values()->all();

        $configuredProviderLabels = $onlineProviders
            ->map(fn (ClinicServiceOption $option) => $option->serviceLabel())
            ->values();
        $unassignedOnline = $onlineConsultations->filter(function ($consultation) use ($configuredProviderLabels): bool {
            $service = trim((string) $consultation->service);

            return !$configuredProviderLabels->contains($service);
        });
        if ($unassignedOnline->isNotEmpty() || $onlineRows === []) {
            array_unshift($onlineRows, [
                'label' => 'Consultation',
                'counts' => $countsFor($unassignedOnline),
            ]);
        }

        return [
            'referrals' => $referrals,
            'clinic_document_services' => $clinicDocumentServices,
            'other_services' => $otherServices,
            'laboratory_imaging' => [
                'counts' => $countsFor($laboratoryImagingRecords),
                'details' => $laboratoryImagingDetails,
            ],
            'other_recommendations' => [
                'counts' => $countsFor($otherRecommendationRecords),
                'details' => $otherRecommendationDetails,
            ],
            'online_consultations' => $onlineRows,
        ];
    }

    private function addGadEntry(array &$table, string $patientType, ?string $gender, bool $isPwd, bool $isSenior): void
    {
        $this->incrementGadRow($table, 'total', $patientType);

        if ($gender === 'female') {
            $this->incrementGadRow($table, 'female', $patientType);
        } elseif ($gender === 'male') {
            $this->incrementGadRow($table, 'male', $patientType);
        }

        if ($isPwd && $gender === 'male') {
            $this->incrementGadRow($table, 'pwd_male', $patientType);
        }

        if ($isPwd && $gender === 'female') {
            $this->incrementGadRow($table, 'pwd_female', $patientType);
        }

        if ($isSenior && $gender === 'male') {
            $this->incrementGadRow($table, 'senior_male', $patientType);
        }

        if ($isSenior && $gender === 'female') {
            $this->incrementGadRow($table, 'senior_female', $patientType);
        }
    }

    private function combineGadTables(array ...$tables): array
    {
        $combined = $this->emptyGadTable();

        foreach ($tables as $table) {
            foreach ($combined as $rowKey => $row) {
                foreach (array_keys($row) as $columnKey) {
                    $combined[$rowKey][$columnKey] += (int) ($table[$rowKey][$columnKey] ?? 0);
                }
            }
        }

        return $combined;
    }

    private function resolveConsultationUser(?Consultation $consultation): ?User
    {
        static $cache = [];

        if (!$consultation) {
            return null;
        }

        if ($consultation->relationLoaded('user')) {
            return $consultation->getRelation('user');
        }

        $userId = $consultation->user_id ?? null;
        if ($userId) {
            $cacheKey = 'id:' . $userId;
            if (!array_key_exists($cacheKey, $cache)) {
                $cache[$cacheKey] = User::with($this->reportUserProfileRelations())->find($userId);
            }

            return $cache[$cacheKey];
        }

        $name = trim((string) $consultation->name);
        $role = $this->firstReportPatientType($consultation->user_type, $consultation->user_role);
        $cacheKey = 'name:' . strtolower($name) . '|' . $role;

        if (!array_key_exists($cacheKey, $cache)) {
            $matches = User::with($this->reportUserProfileRelations())
                ->where('name', $name)
                ->get();

            if ($matches->count() > 1 && $role !== null) {
                $filtered = $matches->filter(function (User $user) use ($role) {
                    return $this->firstReportPatientType(
                        $user->user_type,
                        $user->idp_role,
                        $user->user_role
                    ) === $role;
                })->values();

                $cache[$cacheKey] = $filtered->count() === 1 ? $filtered->first() : $matches->first();
            } else {
                $cache[$cacheKey] = $matches->first();
            }
        }

        return $cache[$cacheKey];
    }

    private function extractUserDemographics(?User $user): array
    {
        $profileRelations = $this->reportUserProfileRelations();

        if ($user) {
            $user->loadMissing($profileRelations);
        }

        $profiles = collect($profileRelations)
            ->map(fn (string $relation) => $user?->{$relation})
            ->filter();

        $profileGender = $profiles
            ->map(fn ($profile) => $profile->sex ?? null)
            ->first(fn ($value) => trim((string) $value) !== '');

        $gender = $this->normalizeReportGender(
            $user?->gender ?: $profileGender
        );

        $birthday = $user?->DOB ?: $profiles
            ->map(fn ($profile) => $profile->birthday ?? null)
            ->first(fn ($value) => trim((string) $value) !== '');
        $birthday = trim((string) $birthday);

        $isSenior = false;
        if ($birthday !== '') {
            try {
                $isSenior = Carbon::parse($birthday)->age >= 60;
            } catch (\Throwable $e) {
                $isSenior = false;
            }
        }

        if (!$isSenior) {
            $age = $user?->age ?: $profiles
                ->map(fn ($profile) => $profile->age ?? null)
                ->first(fn ($value) => is_numeric($value));
            $isSenior = is_numeric($age) && (float) $age >= 60;
        }

        $isPwd = $profiles->contains(function ($profile): bool {
            $value = $profile->has_disability ?? null;

            if (is_bool($value)) {
                return $value;
            }

            return in_array(strtolower(trim((string) $value)), ['yes', 'true', '1', 'y'], true);
        });

        return compact('gender', 'isSenior', 'isPwd');
    }

    private function extractHealthProfileDemographics(HealthProfile $profile): array
    {
        $user = $profile->user;

        $gender = $this->normalizeReportGender(
            $profile->sex
            ?: optional($user)->gender
        );

        $birthday = trim((string) (
            $profile->birthday
            ?: optional($user)->DOB
        ));

        $isSenior = false;
        if ($birthday !== '') {
            try {
                $isSenior = Carbon::parse($birthday)->age >= 60;
            } catch (\Throwable $e) {
                $isSenior = false;
            }
        }

        $isPwd = trim((string) $profile->has_disability) === 'Yes';

        return compact('gender', 'isSenior', 'isPwd');
    }

    private function buildConsultationGadTable(Collection $consultations): array
    {
        $table = $this->emptyGadTable();

        foreach ($consultations as $consultation) {
            $user = $this->resolveConsultationUser($consultation);
            $patientType = $this->firstReportPatientType(
                $user?->user_type,
                $user?->idp_role,
                $consultation->user_type,
                $consultation->user_role,
                $user?->user_role
            );
            if ($patientType === null) {
                continue;
            }

            $demographics = $this->extractUserDemographics($user);

            $this->addGadEntry(
                $table,
                $patientType,
                $demographics['gender'],
                $demographics['isPwd'],
                $demographics['isSenior']
            );
        }

        return $table;
    }

    private function buildClearanceGadTable(Collection $issuances): array
    {
        $table = $this->emptyGadTable();
        $profileRelations = $this->reportUserProfileRelations();
        $userIds = $issuances
            ->pluck('user_id')
            ->filter()
            ->unique()
            ->values();
        $usersById = $userIds->isEmpty()
            ? collect()
            : User::with($profileRelations)
                ->whereIn('id', $userIds->all())
                ->get()
                ->keyBy('id');

        foreach ($issuances as $issuance) {
            $clearanceType = $issuance->clearanceType
                ?: optional($issuance->subcategory)->clearanceType;
            $clearanceMarkers = strtolower(trim(implode(' ', array_filter([
                $clearanceType?->code,
                $clearanceType?->name,
                $issuance->clearance_name_snapshot,
            ]))));

            // Freshmen has its own GAD table and must not be counted twice.
            if (str_contains($clearanceMarkers, 'freshm')) {
                continue;
            }

            $user = $issuance->relationLoaded('user')
                ? $issuance->user
                : $usersById->get($issuance->user_id);
            if (!$issuance->relationLoaded('user')) {
                $issuance->setRelation('user', $user);
            }

            $patientType = $this->firstReportPatientType(
                $user?->user_type,
                $user?->idp_role,
                $issuance->user_type,
                $user?->user_role
            );
            if ($patientType === null) {
                continue;
            }

            $demographics = $this->extractUserDemographics($user);
            $this->addGadEntry(
                $table,
                $patientType,
                $demographics['gender'],
                $demographics['isPwd'],
                $demographics['isSenior']
            );
        }

        return $table;
    }

    private function buildAppointmentGadTable(Collection $appointments): array
    {
        $table = $this->emptyGadTable();

        foreach ($appointments as $appointment) {
            $user = $appointment->user;
            $patientType = $this->firstReportPatientType(
                $user?->user_type,
                $user?->idp_role,
                $appointment->user_type,
                $user?->user_role
            );
            if ($patientType === null) {
                continue;
            }

            if ($user) {
                $user->loadMissing($this->reportUserProfileRelations());
            }

            $demographics = $this->extractUserDemographics($user);

            $this->addGadEntry(
                $table,
                $patientType,
                $demographics['gender'],
                $demographics['isPwd'],
                $demographics['isSenior']
            );
        }

        return $table;
    }

    private function buildFreshmenClearanceGadTable(Carbon $dateFrom, Carbon $dateTo): array
    {
        $table = $this->emptyGadTable();

        $profiles = HealthProfile::with('user')
            ->whereIn('clearance_status', ['Issued', 'Fully Cleared'])
            ->where(function ($query) use ($dateFrom, $dateTo) {
                $query->whereBetween('verified_at', [$dateFrom, $dateTo])
                    ->orWhere(function ($fallback) use ($dateFrom, $dateTo) {
                        $fallback->whereNull('verified_at')
                            ->whereBetween('created_at', [$dateFrom, $dateTo]);
                    });
            })
            ->get()
            ->filter(fn (HealthProfile $profile) => $this->healthFormsCourseSheetIsApplicant($profile))
            ->values();

        foreach ($profiles as $profile) {
            $demographics = $this->extractHealthProfileDemographics($profile);

            $this->addGadEntry(
                $table,
                'student',
                $demographics['gender'],
                $demographics['isPwd'],
                $demographics['isSenior']
            );
        }

        return $table;
    }

    private function buildMarGadTables(
        Collection $categories,
        Carbon $dateFrom,
        Carbon $dateTo,
        ?Collection $clearanceIssuances = null,
        ?Collection $consultations = null
    ): array
    {
        $consultationUserRelations = array_map(
            fn (string $relation) => 'user.' . $relation,
            $this->reportUserProfileRelations()
        );
        if ($consultations === null) {
            $consultations = Consultation::with($consultationUserRelations)
                ->whereBetween('consultation_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
                ->get();
        }

        $clearanceIssuances ??= app(MarClearanceIssuanceService::class)
            ->issuancesForReportPeriod($dateFrom, $dateTo);

        $onlineAppointments = Appointment::with($consultationUserRelations)
            ->whereBetween('date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->where('type', 'online')
            ->where('status', '!=', 'Cancelled')
            ->get();

        $consultationTable = $this->buildConsultationGadTable($consultations);
        $certificateTable = $this->buildClearanceGadTable($clearanceIssuances);
        $triageOnlineTable = $this->buildAppointmentGadTable($onlineAppointments);
        $freshmenClearanceTable = $this->buildFreshmenClearanceGadTable($dateFrom, $dateTo);

        return [
            'consultation' => $consultationTable,
            'certificate' => $certificateTable,
            'triage_online' => $triageOnlineTable,
            'combined' => $this->combineGadTables($consultationTable, $certificateTable, $triageOnlineTable),
            'freshmen_clearance' => $freshmenClearanceTable,
        ];
    }

    public function appointmentHistory(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $users = collect();
        $consultations = collect();
        $selectedUser = null;
        $summary = [
            'total' => 0,
            'last_visit' => null,
            'common_complaint' => null,
            'has_condition' => false,
            'condition_details' => [],
        ];

        if ($search !== '') {
            $users = User::where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('student_number', 'like', "%{$search}%")
                        ->orWhere('student_id', 'like', "%{$search}%");
                })
                ->select('id', 'first_name', 'middle_name', 'last_name', 'name', 'email', 'course', 'year', 'section', 'student_number', 'student_id', 'user_type', 'user_role')
                ->limit(20)
                ->get();

            $userId = $request->query('user_id');
            if ($userId) {
                $selectedUser = User::find($userId);
                $appointments = Appointment::where('user_id', $userId)
                    ->with(['user'])
                    ->orderByDesc('date')
                    ->orderByDesc('time')
                    ->get();

                $consultationRecords = Consultation::where('user_id', $userId)
                    ->with(['user', 'attendingStaff', 'medicineItem', 'medicines.item'])
                    ->orderByDesc('consultation_date')
                    ->orderByDesc('time_in')
                    ->get();

                $usedConsultationIds = [];
                $appointmentRows = $appointments->map(function ($appointment) use ($consultationRecords, &$usedConsultationIds) {
                    $matches = $consultationRecords->filter(function ($c) use ($appointment, $usedConsultationIds) {
                        if (in_array($c->id, $usedConsultationIds, true)) {
                            return false;
                        }
                        if (!$appointment->date || !$c->consultation_date) {
                            return false;
                        }
                        $appointmentDate = \Carbon\Carbon::parse($appointment->date)->format('Y-m-d');
                        $consultationDate = \Carbon\Carbon::parse($c->consultation_date)->format('Y-m-d');
                        return $appointmentDate === $consultationDate;
                    });
                    $consultation = $matches->sortBy(function ($c) use ($appointment) {
                        if (!$appointment->time || !$c->time_in) {
                            return PHP_INT_MAX;
                        }
                        try {
                            $appointmentTime = \Carbon\Carbon::parse($appointment->time);
                            $consultationTime = \Carbon\Carbon::parse($c->time_in);
                            return abs($consultationTime->diffInSeconds($appointmentTime, false));
                        } catch (\Throwable $e) {
                            return PHP_INT_MAX;
                        }
                    })->first();

                    if ($consultation) {
                        $usedConsultationIds[] = $consultation->id;
                    }

                    return (object) [
                        'appointment' => $appointment,
                        'consultation' => $consultation,
                        'sort_date' => $appointment->date,
                        'sort_time' => $consultation->time_in ?? $appointment->time,
                    ];
                });

                $consultationRows = $consultationRecords
                    ->reject(fn ($consultation) => in_array($consultation->id, $usedConsultationIds, true))
                    ->map(function ($consultation) {
                        return (object) [
                            'appointment' => null,
                            'consultation' => $consultation,
                            'sort_date' => optional($consultation->consultation_date)->format('Y-m-d'),
                            'sort_time' => $consultation->time_in,
                        ];
                    });

                $consultations = $appointmentRows
                    ->merge($consultationRows)
                    ->sortByDesc(fn ($record) => trim((string) $record->sort_date) . ' ' . trim((string) $record->sort_time))
                    ->values();

                $summaryConsultations = $consultations->filter(fn ($record) => $record->consultation);
                $healthProfile = HealthProfile::query()
                    ->where('user_id', $userId)
                    ->latest()
                    ->first();
                $conditionDetails = collect([
                        'Disability' => $healthProfile?->has_disability === 'Yes'
                            ? ($healthProfile->disability_type ?: 'Yes')
                            : null,
                        'Illness' => $healthProfile?->has_illness === 'Yes'
                            ? (is_array($healthProfile->medical_history) ? implode(', ', array_filter($healthProfile->medical_history)) : $healthProfile?->medical_history)
                            : null,
                        'Other Illness' => $healthProfile?->other_illness,
                        'Food Allergies' => $healthProfile?->food_allergies,
                        'Medicine Allergies' => is_array($healthProfile?->medicine_allergies)
                            ? implode(', ', array_filter($healthProfile->medicine_allergies))
                            : $healthProfile?->medicine_allergies,
                        'Other Medicine Allergies' => $healthProfile?->other_med_allergies,
                        'Nurse Remarks' => $healthProfile?->medical_condition_remarks,
                    ])
                    ->filter(fn ($value) => trim((string) $value) !== '' && trim((string) $value) !== '[]')
                    ->all();
                $summary = [
                    'total' => $summaryConsultations->count(),
                    'last_visit' => optional($summaryConsultations->first()?->consultation?->consultation_date)->format('M d, Y'),
                    'common_complaint' => $summaryConsultations
                        ->map(fn ($record) => trim((string) ($record->consultation->reason_for_visit ?? $record->consultation->comments ?? '')))
                        ->filter()
                        ->countBy()
                        ->sortDesc()
                        ->keys()
                        ->first(),
                    'has_condition' => $healthProfile?->hasMedicalCondition() ?? false,
                    'condition_details' => $conditionDetails,
                ];
            }
        }

        return view('admin.reports.appointment-history', compact(
            'search',
            'users',
            'consultations',
            'selectedUser',
            'summary'
        ));
    }

    public function printAppointmentHistory(Request $request)
    {
        $userId = $request->query('user_id');

        if (!$userId) {
            abort(404, 'User ID not provided');
        }

        $user = User::findOrFail($userId);

        $appointments = Appointment::where('user_id', $userId)
            ->with(['user'])
            ->orderByDesc('date')
            ->get();

        $consultationRecords = Consultation::where('user_id', $userId)
            ->with(['user', 'attendingStaff', 'medicineItem', 'medicines.item'])
            ->orderByDesc('consultation_date')
            ->orderByDesc('time_in')
            ->get();

        $usedConsultationIds = [];
        $appointmentRows = $appointments->map(function ($appointment) use ($consultationRecords, &$usedConsultationIds) {
            $matches = $consultationRecords->filter(function ($c) use ($appointment, $usedConsultationIds) {
                if (in_array($c->id, $usedConsultationIds, true)) {
                    return false;
                }
                if (!$appointment->date || !$c->consultation_date) {
                    return false;
                }
                $appointmentDate = \Carbon\Carbon::parse($appointment->date)->format('Y-m-d');
                $consultationDate = \Carbon\Carbon::parse($c->consultation_date)->format('Y-m-d');
                return $appointmentDate === $consultationDate;
            });
            $consultation = $matches->sortBy(function ($c) use ($appointment) {
                if (!$appointment->time || !$c->time_in) {
                    return PHP_INT_MAX;
                }
                try {
                    $appointmentTime = \Carbon\Carbon::parse($appointment->time);
                    $consultationTime = \Carbon\Carbon::parse($c->time_in);
                    return abs($consultationTime->diffInSeconds($appointmentTime, false));
                } catch (\Throwable $e) {
                    return PHP_INT_MAX;
                }
            })->first();

            if ($consultation) {
                $usedConsultationIds[] = $consultation->id;
            }

            return (object) [
                'appointment' => $appointment,
                'consultation' => $consultation,
                'sort_date' => $appointment->date,
                'sort_time' => $consultation->time_in ?? $appointment->time,
            ];
        });

        $consultationRows = $consultationRecords
            ->reject(fn ($consultation) => in_array($consultation->id, $usedConsultationIds, true))
            ->map(function ($consultation) {
                return (object) [
                    'appointment' => null,
                    'consultation' => $consultation,
                    'sort_date' => optional($consultation->consultation_date)->format('Y-m-d'),
                    'sort_time' => $consultation->time_in,
                ];
            });

        $consultations = $appointmentRows
            ->merge($consultationRows)
            ->sortByDesc(fn ($record) => trim((string) $record->sort_date) . ' ' . trim((string) $record->sort_time))
            ->values();

        $output = $request->query('output', 'pdf');

        if ($output === 'pdf' && class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.reports.print-appointment-history', [
                'user' => $user,
                'consultations' => $consultations,
                'isPdf' => true,
            ])->setPaper('a4', 'landscape');

            return $pdf->stream(
                'appointment-history-' . $user->name . '-' . now()->format('YmdHis') . '.pdf',
                ['Attachment' => false]
            );
        }

        return view('admin.reports.print-appointment-history', [
            'user' => $user,
            'consultations' => $consultations,
            'isPdf' => false,
        ]);
    }

    public function healthFormsReport(Request $request)
    {
        $request->attributes->set(HealthRecordSchemaCache::REQUEST_ATTRIBUTE, new HealthRecordSchemaCache());
        $dateFrom = $this->parseReportDate((string) $request->query('date_from', ''), now()->startOfMonth())->startOfDay();
        $dateTo = $this->parseReportDate((string) $request->query('date_to', ''), now())->endOfDay();

        if ($dateFrom->gt($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo->copy()->startOfDay(), $dateFrom->copy()->endOfDay()];
        }

        $userTypeLabels = [
            'Applicant' => 'Applicants',
            'Student' => 'Students',
            'Faculty' => 'Faculty',
            'Admin' => 'Admins',
            'Dependent' => 'Dependents',
        ];
        [$countsByType, $totalList, $totalIssued, $totalPending, $withConditions] = $this->healthFormsReportCounts($dateFrom, $dateTo);
        $userTypeRows = collect($userTypeLabels)->map(fn (string $label, string $type) => (object) [
            'user_type' => $type,
            'user_type_label' => $label,
            'total_count' => $countsByType[$type]['total'] ?? 0,
            'issued_count' => $countsByType[$type]['issued'] ?? 0,
            'pending_count' => $countsByType[$type]['pending'] ?? 0,
        ])->values();

        return view('admin.reports.health-forms', compact(
            'userTypeRows',
            'totalList',
            'totalIssued',
            'totalPending',
            'withConditions',
            'dateFrom',
            'dateTo'
        ));
    }

    private function healthFormsReportCounts(Carbon $dateFrom, Carbon $dateTo): array
    {
        $countsByType = [];
        $totalList = 0;
        $totalPending = 0;
        $withConditions = 0;
        $approvedQueries = [];

        $hasSubmissionHistory = Schema::hasTable('health_form_submissions');
        foreach ([
            ['model' => HealthProfile::class, 'table' => 'health_profiles', 'source' => 'health', 'key_offset' => 1],
            ['model' => EmployeeHealthProfile::class, 'table' => 'health_profile_emp', 'source' => 'employee', 'key_offset' => 2],
            ['model' => DependentsProfile::class, 'table' => 'dependents_profiles', 'source' => 'dependent', 'key_offset' => 3],
        ] as $source) {
            ['model' => $model, 'table' => $table, 'source' => $sourceName, 'key_offset' => $keyOffset] = $source;
            if (!Schema::hasTable($table)) {
                continue;
            }

            $typeSql = $this->healthFormsReportTypeSql($sourceName);
            $approvedSql = '0 = 1';
            $submittedSql = $sourceName === 'dependent' && Schema::hasColumn($table, 'submitted_at')
                ? "COALESCE({$table}.submitted_at, {$table}.created_at)"
                : "{$table}.created_at";
            $approvedAtSql = 'NULL';

            if ($sourceName !== 'dependent') {
                $foreignKey = $sourceName === 'health' ? 'health_profile_id' : 'employee_health_profile_id';
                if ($hasSubmissionHistory) {
                    $historySql = "SELECT MAX(submissions.approved_at) FROM health_form_submissions submissions WHERE submissions.{$foreignKey} = {$table}.id AND submissions.status IN ('approved', 'Approved') AND submissions.approved_at IS NOT NULL";
                    $approvedAtSql = "({$historySql})";
                    $historyApprovedSql = "EXISTS (SELECT 1 FROM health_form_submissions submissions WHERE submissions.{$foreignKey} = {$table}.id AND submissions.status IN ('approved', 'Approved') AND submissions.approved_at IS NOT NULL)";
                } else {
                    $historyApprovedSql = '0 = 1';
                }
                $approvedSql = "({$table}.clearance_status IN ('Issued', 'Fully Cleared') OR {$historyApprovedSql})";
                if ($sourceName === 'health') {
                    $approvedSql = "({$table}.clearance_revoked_at IS NULL AND ({$table}.pullout_status IS NULL OR {$table}.pullout_status NOT IN ('pending', 'pulled_out')) AND LOWER(COALESCE({$table}.clearance_status, '')) <> 'withdrawn' AND {$approvedSql})";
                }
            }

            $recordDateSql = $sourceName === 'dependent'
                ? $submittedSql
                : "CASE WHEN {$approvedSql} THEN COALESCE({$table}.verified_at, {$approvedAtSql}, {$submittedSql}) ELSE {$submittedSql} END";
            $base = $model::query()
                ->leftJoin('users as report_users', 'report_users.id', '=', "{$table}.user_id")
                ->whereRaw("{$recordDateSql} BETWEEN ? AND ?", [$dateFrom->toDateTimeString(), $dateTo->toDateTimeString()]);

            $pendingSql = $sourceName === 'dependent'
                ? 'COUNT(*)'
                : "SUM(CASE WHEN NOT {$approvedSql} AND LOWER(COALESCE({$table}.clearance_status, '')) <> 'rejected' THEN 1 ELSE 0 END)";
            $rows = (clone $base)
                ->selectRaw("{$typeSql} AS report_type, COUNT(*) AS total_count, {$pendingSql} AS pending_count")
                ->groupBy('report_users.user_type', 'report_users.idp_role', 'report_users.user_role')
                ->get();
            foreach ($rows as $row) {
                $type = $row->report_type;
                $countsByType[$type]['total'] = ($countsByType[$type]['total'] ?? 0) + (int) $row->total_count;
                $countsByType[$type]['pending'] = ($countsByType[$type]['pending'] ?? 0) + (int) $row->pending_count;
                $totalList += (int) $row->total_count;
                $totalPending += (int) $row->pending_count;
            }

            if ($sourceName !== 'dependent') {
                $approvedQueries[] = (clone $base)
                    ->whereRaw($approvedSql)
                    ->selectRaw("{$typeSql} AS report_type, COALESCE({$table}.user_id, -({$table}.id * 3 + {$keyOffset})) AS user_key");

                // Medical fields can be encrypted; read only the fields needed for this exact count.
                $conditionFields = $sourceName === 'health'
                    ? ['has_disability', 'has_illness', 'medical_history', 'other_illness', 'food_allergies', 'medicine_allergies', 'other_med_allergies', 'medical_condition_remarks']
                    : ['past_medical_history', 'family_history', 'previous_hospitalization', 'operation_surgery', 'cigarette_smoking', 'alcohol_drinking', 'traveled_abroad', 'has_disability', 'past_medical_history_others', 'family_history_others', 'current_medications', 'allergies', 'disability_type'];
                $encryptedFields = (array) config("health_data_encryption.fields.{$table}", []);
                $availableColumns = Schema::getColumnListing($table);
                $selectedColumns = array_values(array_intersect(array_unique(array_merge(
                    ['id'],
                    $conditionFields,
                    array_filter(array_map(fn (string $field) => $encryptedFields[$field] ?? null, $conditionFields))
                )), $availableColumns));
                foreach ((clone $base)->select(array_map(fn (string $column) => "{$table}.{$column}", $selectedColumns))->cursor() as $record) {
                    if ($record->hasMedicalCondition()) {
                        $withConditions++;
                    }
                }
            }
        }

        $totalIssued = 0;
        if ($approvedQueries !== []) {
            $union = array_shift($approvedQueries);
            foreach ($approvedQueries as $query) {
                $union->unionAll($query);
            }
            $issuedRows = DB::query()->fromSub($union, 'approved_records')
                ->selectRaw('report_type, COUNT(DISTINCT user_key) AS issued_count')
                ->groupBy('report_type')
                ->get();
            foreach ($issuedRows as $row) {
                $countsByType[$row->report_type]['issued'] = (int) $row->issued_count;
            }
            $totalIssued = (int) DB::query()->fromSub($union, 'approved_records')->distinct()->count('user_key');
        }

        return [$countsByType, $totalList, $totalIssued, $totalPending, $withConditions];
    }

    private function healthFormsReportTypeSql(string $source): string
    {
        $fallback = match ($source) {
            'employee' => 'Employee',
            'dependent' => 'Dependent',
            default => 'Student',
        };
        $defaultType = "LOWER(TRIM(COALESCE(report_users.user_type, ''))) IN ('', 'regular', 'user')";
        $matches = static fn (string $value): string => "(({$defaultType} AND (LOWER(COALESCE(report_users.idp_role, '')) LIKE '%{$value}%' OR LOWER(COALESCE(report_users.user_role, '')) LIKE '%{$value}%')) OR (NOT ({$defaultType}) AND LOWER(COALESCE(report_users.user_type, '')) LIKE '%{$value}%'))";

        return "CASE WHEN {$matches('applicant')} THEN 'Applicant' "
            . "WHEN {$matches('student')} OR {$matches('ojt')} THEN 'Student' "
            . "WHEN {$matches('faculty')} THEN 'Faculty' "
            . "WHEN {$matches('admin')} OR {$matches('staff')} OR {$matches('employee')} THEN 'Admin' "
            . "WHEN {$matches('dependent')} OR {$matches('guest')} THEN 'Dependent' "
            . "ELSE '{$fallback}' END";
    }

    private function healthFormsCourseSummaryRows(Collection $issuedRecords, Collection $pendingRecords): Collection
    {
        $issuedByCourse = $issuedRecords->groupBy(fn (HealthProfile $form) => $this->healthFormsCourseLabel($form));
        $pendingByCourse = $pendingRecords
            ->groupBy(fn (HealthProfile $form) => $this->healthFormsCourseLabel($form))
            ->map(fn (Collection $forms) => $forms->count());

        return $issuedByCourse
            ->keys()
            ->merge($pendingByCourse->keys())
            ->unique()
            ->map(function (string $course) use ($issuedByCourse, $pendingByCourse) {
                $forms = $issuedByCourse->get($course, collect());
                $sortedForms = $forms
                    ->sortByDesc(fn (HealthProfile $form) => $this->healthApprovalDate($form))
                    ->values();
                $withConditionCount = $forms
                    ->filter(fn (HealthProfile $form) => $form->hasMedicalCondition())
                    ->count();
                $issuedCount = $forms->count();

                return (object) [
                    'course' => $course,
                    'issued_count' => $issuedCount,
                    'with_condition_count' => $withConditionCount,
                    'no_condition_count' => $issuedCount - $withConditionCount,
                    'for_approval_count' => (int) ($pendingByCourse->get($course) ?? 0),
                    'last_issued_at' => $this->healthApprovalDate($sortedForms->first()),
                ];
            })
            ->sort(function ($first, $second) {
                return [$second->issued_count, $second->for_approval_count, $first->course]
                    <=> [$first->issued_count, $first->for_approval_count, $second->course];
            })
            ->values();
    }

    private function healthFormsCourseLabel(HealthProfile $form): string
    {
        $course = trim((string) ($form->course_college ?: optional($form->user)->course ?: ''));

        return $course !== '' ? $course : 'Unspecified Course';
    }

    private function healthFormsApplicantsListRecords(): Collection
    {
        $records = HealthProfile::query()
            ->with([
                'user',
                'approvedBy',
                'reviewStartedBy',
                'latestApprovedHealthFormSubmission' => fn ($query) => $query->select(
                    'health_form_submissions.id',
                    'health_form_submissions.health_profile_id',
                    'health_form_submissions.approved_at'
                ),
            ])
            ->get()
            ->map(fn (HealthProfile $record) => $this->decorateHealthFormsApplicantsListRecord($record, 'health'));

        if (\Schema::hasTable('health_profile_emp')) {
            $employeeProfiles = EmployeeHealthProfile::query()
                ->with(['user', 'approvedBy'])
                ->get();
            app(EmployeeHealthFormHistoryService::class)->preloadLatestApproved(
                $employeeProfiles->reject(fn (EmployeeHealthProfile $record) => in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true))
            );
            $records = $records->merge($employeeProfiles
                ->map(fn (EmployeeHealthProfile $record) => $this->decorateHealthFormsApplicantsListRecord($record, 'employee')));
        }

        if (\Schema::hasTable('dependents_profiles')) {
            $records = $records->merge(
                DependentsProfile::query()
                    ->with('user')
                    ->get()
                    ->map(fn (DependentsProfile $record) => $this->decorateHealthFormsApplicantsListRecord($record, 'dependent'))
            );
        }

        return $records->values();
    }

    private function healthFormsApplicantsListQuery(Request $request): array
    {
        $search = trim((string) $request->query('q', ''));
        $courseFilter = trim((string) $request->query('course', ''));
        $userTypeFilter = trim((string) $request->query('type', ''));
        $genderFilter = trim((string) $request->query('gender', ''));
        $conditionFilter = trim((string) $request->query('condition', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $records = $this->healthFormsApplicantsListRecords();

        $normalizedSearch = strtolower($search);
        $normalizedType = strtolower($userTypeFilter);
        $normalizedGender = strtolower($genderFilter);

        $records = $records->filter(function ($record) use (
            $normalizedSearch,
            $courseFilter,
            $normalizedType,
            $normalizedGender,
            $conditionFilter,
            $statusFilter
        ): bool {
            if ($normalizedSearch !== '' && !str_contains($record->report_search, $normalizedSearch)) {
                return false;
            }

            $course = strtolower($record->report_course);
            if ($courseFilter === 'Unspecified Course') {
                if ($course !== '' && $course !== 'n/a' && $course !== 'unspecified course') {
                    return false;
                }
            } elseif ($courseFilter !== '' && !str_contains($course, strtolower($courseFilter))) {
                return false;
            }

            if ($normalizedType !== '' && strtolower($record->report_type) !== $normalizedType) {
                return false;
            }

            if ($normalizedGender !== '' && strtolower($record->report_gender) !== $normalizedGender) {
                return false;
            }

            if ($conditionFilter === 'yes' && !$record->report_has_condition) {
                return false;
            }
            if ($conditionFilter === 'no' && $record->report_has_condition) {
                return false;
            }

            if ($statusFilter === 'approved' && !$record->report_is_approved) {
                return false;
            }
            if ($statusFilter === 'pending' && $record->report_status !== 'Pending') {
                return false;
            }
            if ($statusFilter === 'rejected' && $record->report_status !== 'Rejected') {
                return false;
            }

            return true;
        })->values();

        return [$records, $search, $courseFilter, $userTypeFilter, $genderFilter, $conditionFilter, $statusFilter];
    }

    private function decorateHealthFormsApplicantsListRecord($record, string $source): object
    {
        $user = $record->user;
        $patientName = $this->healthFormsApplicantsListPatientName($record, $source);
        $reportType = $this->healthFormsApplicantsListUserType($user, $source);
        $reportGender = trim((string) ($record->sex ?: ($user?->gender ?? ''))) ?: 'N/A';
        $reportCourse = match ($source) {
            'employee' => trim((string) ($record->course_college ?: ($record->office ?: ($user?->course ?? '')))),
            'health' => trim((string) ($record->course_college ?: ($user?->course ?? ''))),
            default => '',
        };
        $reportCourse = $reportCourse !== '' ? $reportCourse : 'N/A';
        $reportEmail = trim((string) ($user?->email ?: ($record->email ?? ''))) ?: 'N/A';
        $submittedAt = match ($source) {
            'dependent' => $record->submitted_at ?: $record->created_at,
            'employee' => $record->created_at ?: $record->form_date,
            default => $record->created_at,
        };
        $clearanceStatus = trim((string) ($record->clearance_status ?? ''));
        $approvedSubmission = match ($source) {
            'health' => $record->latestApprovedHealthFormSubmission,
            'employee' => in_array($clearanceStatus, ['Issued', 'Fully Cleared'], true)
                ? null
                : app(EmployeeHealthFormHistoryService::class)->latestApproved($record),
            default => null,
        };
        $isApproved = $this->healthFormsRecordHasIssuedClearance($record, $source, $clearanceStatus, $approvedSubmission);
        $isRejected = strcasecmp($clearanceStatus, 'Rejected') === 0;
        $statusLabel = $isApproved ? 'Approved' : ($isRejected ? 'Rejected' : 'Pending');
        $hasCondition = method_exists($record, 'hasMedicalCondition') && $record->hasMedicalCondition();
        $approver = method_exists($record, 'approvedBy') ? $record->approvedBy : null;
        $reviewer = method_exists($record, 'reviewStartedBy') ? $record->reviewStartedBy : null;
        $conditionDetails = $this->healthFormsApplicantsListConditionDetails($record, $source);

        $record->setAttribute('report_source', $source);
        $record->setAttribute('report_patient_name', $patientName);
        $record->setAttribute('report_type', $reportType);
        $record->setAttribute('report_gender', $reportGender);
        $record->setAttribute('report_course', $reportCourse);
        $record->setAttribute('report_email', $reportEmail);
        $record->setAttribute('report_reference', trim((string) ($record->reference_number ?: ($record->student_number ?: ($record->employee_number ?: ($record->id_number ?: ($user?->student_number ?? '')))))));
        $record->setAttribute('report_submitted_at', $submittedAt);
        $record->setAttribute('report_approver', $approver);
        $record->setAttribute('report_reviewer', $reviewer);
        $record->setAttribute('report_is_approved', $isApproved);
        $record->setAttribute('report_status', $statusLabel);
        $record->setAttribute('report_has_condition', $hasCondition);
        $record->setAttribute('report_condition_details', $conditionDetails);
        $record->setAttribute('report_reviewed_at', $record->review_started_at ?? null);
        $record->setAttribute('report_approved_at', $isApproved
            ? ($record->verified_at ?? $approvedSubmission?->approved_at ?? null)
            : null);
        $record->setAttribute('report_search', strtolower(implode(' ', array_filter([
            $patientName,
            $reportEmail,
            $reportGender,
            $reportCourse,
            $reportType,
            $record->report_reference,
            $user?->name,
            $user?->student_number,
            $statusLabel,
            $hasCondition ? 'yes with condition medical condition' : 'no condition',
        ]))));

        return $record;
    }

    private function healthFormsRecordHasIssuedClearance($record, string $source, string $clearanceStatus, $approvedSubmission): bool
    {
        if ($source === 'health') {
            if (filled($record->clearance_revoked_at ?? null)
                || in_array($record->pullout_status ?? null, [HealthProfile::PULLOUT_PENDING, HealthProfile::PULLOUT_COMPLETED], true)
                || strcasecmp($clearanceStatus, 'Withdrawn') === 0) {
                return false;
            }

            return in_array($clearanceStatus, ['Issued', 'Fully Cleared'], true)
                || filled($approvedSubmission?->approved_at);
        }

        if ($source === 'employee') {
            return in_array($clearanceStatus, ['Issued', 'Fully Cleared'], true)
                || ($approvedSubmission !== null && $approvedSubmission->snapshotProfile() !== []);
        }

        return false;
    }

    private function healthFormsUniqueApprovedUserCount(Collection $records): int
    {
        return $records->where('report_is_approved', true)
            ->unique(function ($record): string {
                $userId = trim((string) ($record->user_id ?? ''));
                if ($userId !== '') {
                    return 'user:' . $userId;
                }

                return 'record:' . ($record->report_source ?? 'health') . ':' . ($record->id ?? spl_object_id($record));
            })
            ->count();
    }

    private function healthFormsApplicantsListPatientName($record, string $source): string
    {
        $name = $this->formatHealthFormsPatientReportName($record->user);
        if ($name !== 'N/A') {
            return $name;
        }

        $firstName = trim((string) ($record->first_name ?? ''));
        $middleName = trim((string) ($record->middle_name ?? ''));
        $lastName = trim((string) ($record->last_name ?? ''));
        $givenNames = trim(implode(' ', array_filter([$firstName, $middleName])));

        if ($firstName !== '' || $middleName !== '' || $lastName !== '') {
            return trim(strtoupper($lastName) . ($lastName !== '' && $givenNames !== '' ? ', ' : '') . $givenNames);
        }

        return trim((string) ($record->name ?? '')) ?: ($source === 'dependent' ? 'Dependent' : 'N/A');
    }

    private function healthFormsApplicantsListUserType(?User $user, string $source): string
    {
        $userType = strtolower(trim((string) ($user?->user_type ?? '')));
        $markers = in_array($userType, ['', 'regular', 'user'], true)
            ? collect([$user?->idp_role, $user?->user_role])
            : collect([$user?->user_type]);
        $markers = $markers->map(fn ($value) => strtolower(trim((string) $value)))->filter();

        return match (true) {
            $markers->contains(fn (string $value) => str_contains($value, 'applicant')) => 'Applicant',
            $markers->contains(fn (string $value) => str_contains($value, 'student') || str_contains($value, 'ojt')) => 'Student',
            $markers->contains(fn (string $value) => str_contains($value, 'faculty')) => 'Faculty',
            $markers->contains(fn (string $value) => str_contains($value, 'admin') || str_contains($value, 'staff') || str_contains($value, 'employee')) => 'Admin',
            $markers->contains(fn (string $value) => str_contains($value, 'dependent') || str_contains($value, 'guest')) => 'Dependent',
            $source === 'employee' => 'Employee',
            $source === 'dependent' => 'Dependent',
            default => 'Student',
        };
    }

    private function healthFormsApplicantsListConditionDetails($record, string $source): array
    {
        $formatList = static function ($value): string {
            if (is_array($value)) {
                return collect($value)->filter(fn ($item) => trim((string) $item) !== '')->implode(', ');
            }

            return trim((string) $value);
        };
        $isTruthy = static fn ($value): bool => in_array(strtolower(trim((string) $value)), ['yes', '1', 'true'], true);
        $details = [];

        if ($source === 'employee') {
            $employeeValues = [
                'Past Medical History' => $formatList($record->past_medical_history),
                'Previous Hospitalization' => $record->previous_hospitalization ? 'Yes' : '',
                'Operation / Surgery' => $record->operation_surgery ? 'Yes' : '',
                'Current Medications' => $formatList($record->current_medications),
                'Allergies' => $formatList($record->allergies),
                'Family History' => $formatList($record->family_history),
                'Disability' => $isTruthy($record->has_disability) ? (trim((string) $record->disability_type) ?: 'Yes') : '',
            ];
        } else {
            $employeeValues = [
                'Disability' => $isTruthy($record->has_disability) ? (trim((string) $record->disability_type) ?: 'Yes') : '',
                'Medical History' => $isTruthy($record->has_illness) || $formatList($record->medical_history) !== ''
                    ? ($formatList($record->medical_history) ?: 'Yes') : '',
                'Other Illness' => $formatList($record->other_illness),
                'Food Allergies' => $formatList($record->food_allergies),
                'Medicine Allergies' => $formatList($record->medicine_allergies),
                'Other Medicine Allergies' => $formatList($record->other_med_allergies),
                'Nurse Remarks' => $formatList($record->medical_condition_remarks),
            ];
        }

        foreach ($employeeValues as $label => $value) {
            if (trim((string) $value) !== '' && trim((string) $value) !== '[]') {
                $details[] = ['label' => $label, 'value' => $value];
            }
        }

        return $details;
    }

    private function healthFormsApplicantsListCourses(): Collection
    {
        $courses = HealthProfile::query()
            ->with('user:id,course')
            ->get(['user_id', 'course_college', 'course_code'])
            ->map(fn (HealthProfile $profile) => [
                'name' => trim((string) ($profile->course_college ?: ($profile->user?->course ?? ''))),
                'code' => trim((string) ($profile->course_code ?: ($profile->course_college ?: ($profile->user?->course ?? '')))),
            ]);

        if (\Schema::hasTable('health_profile_emp')) {
            $courses = $courses->merge(
                EmployeeHealthProfile::query()
                    ->with('user:id,course')
                    ->get(['user_id', 'course_college', 'office'])
                    ->map(fn (EmployeeHealthProfile $profile) => [
                        'name' => trim((string) ($profile->course_college ?: ($profile->office ?: ($profile->user?->course ?? '')))),
                        'code' => trim((string) ($profile->course_college ?: ($profile->office ?: ($profile->user?->course ?? '')))),
                    ])
            );
        }

        return $courses
            ->filter(fn (array $course) => $course['name'] !== '')
            ->unique('name')
            ->sortBy('name')
            ->values();
    }

    public function healthFormsApplicantsList(Request $request)
    {
        [$records, $search, $courseFilter, $userTypeFilter, $genderFilter, $conditionFilter, $statusFilter] = $this->healthFormsApplicantsListQuery($request);

        $perPage = (string) $request->query('per_page', '20');
        if (!in_array($perPage, ['20', '40', '80', '100', 'all'], true)) {
            $perPage = '20';
        }

        $logbookCollection = $records
            ->sortBy(fn ($record) => strtolower((string) $record->report_patient_name), SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
        $logbookCurrentPage = LengthAwarePaginator::resolveCurrentPage();
        $logbookPerPage = $perPage === 'all'
            ? max(1, $logbookCollection->count())
            : (int) $perPage;
        $logbookRecords = new LengthAwarePaginator(
            $logbookCollection->slice(($logbookCurrentPage - 1) * $logbookPerPage, $logbookPerPage)->values(),
            $logbookCollection->count(),
            $logbookPerPage,
            $logbookCurrentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $courses = $this->healthFormsApplicantsListCourses();

        return view('admin.reports.health-forms-applicants-list', compact(
            'logbookRecords',
            'courses',
            'search',
            'courseFilter',
            'userTypeFilter',
            'genderFilter',
            'conditionFilter',
            'statusFilter',
            'perPage'
        ));
    }

    private function healthFormsLogbookQuery(Request $request): array
    {
        $search = trim((string) $request->query('q', ''));
        $courseFilter = trim((string) $request->query('course', ''));
        $userTypeFilter = trim((string) $request->query('type', ''));
        $genderFilter = trim((string) $request->query('gender', ''));
        $conditionFilter = trim((string) $request->query('condition', ''));
        $statusFilter = 'approved';

        $query = HealthProfile::query()
            ->with(['user', 'approvedBy', 'reviewStartedBy'])
            ->whereIn('clearance_status', ['Issued', 'Fully Cleared']);

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('reference_number', 'like', "%{$search}%")
                    ->orWhere('student_number', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('student_number', 'like', "%{$search}%");
                    });
            });
        }

        if ($courseFilter !== '') {
            $query->where(function ($q) use ($courseFilter) {
                $q->where('course_college', 'like', "%{$courseFilter}%")
                  ->orWhereHas('user', function ($uq) use ($courseFilter) {
                      $uq->where('course', 'like', "%{$courseFilter}%");
                  });
            });
        }

        if ($userTypeFilter !== '') {
            $query->whereHas('user', function ($q) use ($userTypeFilter) {
                $q->where('user_type', '=', $userTypeFilter);
            });
        }

        if ($genderFilter !== '') {
            $query->whereHas('user', function ($q) use ($genderFilter) {
                $q->where('gender', '=', $genderFilter);
            });
        }

        return [$query, $search, $courseFilter, $userTypeFilter, $genderFilter, $conditionFilter, $statusFilter];
    }

    private function healthFormsLogbookRecords(Carbon $dateFrom, Carbon $dateTo): Collection
    {
        $approvedStatuses = [HealthFormSubmission::STATUS_APPROVED, 'Approved'];
        $submissionRecords = collect();
        $healthProfileIdsWithHistory = [];
        $employeeProfileIdsWithHistory = [];

        if (\Schema::hasTable('health_form_submissions')) {
            $submissions = HealthFormSubmission::query()
                ->with([
                    'user.dependentProfile',
                    'healthProfile.user.dependentProfile',
                    'healthProfile.approvedBy',
                    'employeeHealthProfile.user.dependentProfile',
                    'employeeHealthProfile.approvedBy',
                ])
                ->whereIn('status', $approvedStatuses)
                ->whereNotNull('approved_at')
                ->whereBetween('approved_at', [$dateFrom, $dateTo])
                ->orderBy('approved_at')
                ->orderBy('id')
                ->get();

            $submissionRecords = $submissions
                ->map(fn (HealthFormSubmission $submission) => $this->healthFormsLogbookSubmissionEntry($submission))
                ->values();
            $healthProfileIdsWithHistory = $submissions
                ->pluck('health_profile_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
            $employeeProfileIdsWithHistory = $submissions
                ->pluck('employee_health_profile_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        $legacyStudentQuery = HealthProfile::query()
            ->with(['user.dependentProfile', 'approvedBy'])
            ->whereIn('clearance_status', ['Issued', 'Fully Cleared'])
            ->where(function ($query) use ($dateFrom, $dateTo) {
                $query->whereBetween('verified_at', [$dateFrom, $dateTo])
                    ->orWhere(function ($fallback) use ($dateFrom, $dateTo) {
                        $fallback->whereNull('verified_at')
                            ->whereBetween('created_at', [$dateFrom, $dateTo]);
                    });
            });

        if ($healthProfileIdsWithHistory !== []) {
            $legacyStudentQuery->whereNotIn('id', $healthProfileIdsWithHistory);
        }

        $records = collect($submissionRecords->all())->merge(
            $legacyStudentQuery
                ->get()
                ->map(fn (HealthProfile $profile) => $this->healthFormsLogbookProfileEntry($profile, 'health'))
                ->all()
        );

        if (\Schema::hasTable('health_profile_emp')) {
            $legacyEmployeeQuery = EmployeeHealthProfile::query()
                ->with(['user.dependentProfile', 'approvedBy'])
                ->whereIn('clearance_status', ['Approved', 'Issued', 'Fully Cleared', 'Cleared'])
                ->where(function ($query) use ($dateFrom, $dateTo) {
                    $query->whereBetween('verified_at', [$dateFrom, $dateTo])
                        ->orWhere(function ($fallback) use ($dateFrom, $dateTo) {
                            $fallback->whereNull('verified_at')
                                ->whereBetween('created_at', [$dateFrom, $dateTo]);
                        });
                });

            if ($employeeProfileIdsWithHistory !== []) {
                $legacyEmployeeQuery->whereNotIn('id', $employeeProfileIdsWithHistory);
            }

            $records = $records->merge(
                $legacyEmployeeQuery
                    ->get()
                    ->map(fn (EmployeeHealthProfile $profile) => $this->healthFormsLogbookProfileEntry($profile, 'employee'))
                    ->all()
            );
        }

        return $records
            ->sortBy(fn (array $record) => $record['sort_at']?->timestamp ?? 0)
            ->values();
    }

    private function healthFormsLogbookSubmissionEntry(HealthFormSubmission $submission): array
    {
        $source = $submission->employee_health_profile_id ? 'employee' : 'health';
        $record = $source === 'employee'
            ? $submission->employeeHealthProfile
            : $submission->healthProfile;

        return $this->healthFormsLogbookEntry($record, $source, $submission);
    }

    private function healthFormsLogbookProfileEntry($record, string $source): array
    {
        return $this->healthFormsLogbookEntry($record, $source);
    }

    private function healthFormsLogbookEntry($record, string $source, ?HealthFormSubmission $submission = null): array
    {
        $profileData = $submission?->snapshotProfile() ?? [];
        $snapshotUser = $submission?->snapshotUser() ?? [];
        $user = $submission?->user ?: $record?->user;
        $resolveProfileValue = static function (string $key) use ($profileData, $record) {
            if (array_key_exists($key, $profileData) && $profileData[$key] !== null && $profileData[$key] !== '') {
                return $profileData[$key];
            }

            return $record?->{$key};
        };
        $resolveUserValue = static function (string $key) use ($snapshotUser, $user) {
            if (array_key_exists($key, $snapshotUser) && $snapshotUser[$key] !== null && $snapshotUser[$key] !== '') {
                return $snapshotUser[$key];
            }

            return $user?->{$key};
        };
        $nameFromParts = static function (array $values): string {
            return trim(implode(' ', array_filter(array_map(
                static fn ($value) => trim((string) $value),
                $values
            ))));
        };

        $patientName = trim((string) (
            $snapshotUser['name']
            ?? $profileData['name']
            ?? $record?->name
            ?? $user?->name
            ?? ''
        ));
        if ($patientName === '') {
            $patientName = $nameFromParts([
                $snapshotUser['first_name'] ?? $profileData['first_name'] ?? $record?->first_name ?? $user?->first_name,
                $snapshotUser['middle_name'] ?? $profileData['middle_name'] ?? $record?->middle_name ?? $user?->middle_name,
                $snapshotUser['last_name'] ?? $profileData['last_name'] ?? $record?->last_name ?? $user?->last_name,
                $snapshotUser['suffix_name'] ?? $profileData['suffix_name'] ?? $record?->suffix_name ?? $user?->suffix_name,
            ]);
        }
        $patientName = $patientName !== '' ? $patientName : 'Unnamed Patient';

        $reference = trim((string) (
            $resolveProfileValue('reference_number')
            ?: $resolveProfileValue('student_number')
            ?: $resolveProfileValue('employee_number')
            ?: $resolveProfileValue('id_number')
            ?: $resolveUserValue('reference_number')
            ?: $resolveUserValue('student_number')
            ?: $resolveUserValue('employee_number')
            ?: ''
        ));
        $course = trim((string) (
            $source === 'employee'
                ? ($resolveProfileValue('course_college') ?: $resolveProfileValue('office') ?: $resolveUserValue('course'))
                : ($resolveProfileValue('course_college') ?: $resolveUserValue('course'))
        ));
        $yearSection = trim(implode(' - ', array_filter([
            trim((string) $resolveUserValue('year')),
            trim((string) $resolveUserValue('section')),
        ])));
        $courseDepartment = trim(implode(' / ', array_filter([$course, $yearSection])));
        $audience = $user?->dependentProfile
            ? 'Dependent'
            : $this->healthFormsApplicantsListUserType($user, $source);
        if ($audience === 'Student'
            && $this->healthFormsExportLooksLikeApplicantReference(strtoupper($reference))) {
            $audience = 'Applicant';
        }
        $category = trim((string) ($submission?->category ?: $resolveProfileValue('health_form_category')));
        $studentType = strtolower(trim((string) $resolveUserValue('student_type')));
        $approvalAt = $this->healthFormsLogbookCarbon($submission?->approved_at ?: $resolveProfileValue('verified_at'));
        // Never present submission, last edit, or modal-close timestamps as clinic review times.
        $profileTimeIn = $this->healthFormsLogbookCarbon($record?->review_started_at);
        $profileTimeInMatchesSubmission = !$submission;
        if ($submission && $profileTimeIn) {
            $submissionTimeInWindowStart = $this->healthFormsLogbookCarbon($submission->submitted_at);
            $submissionTimeInWindowEnd = $this->healthFormsLogbookCarbon($submission->approved_at);
            $profileTimeInMatchesSubmission = (!$submissionTimeInWindowStart || $profileTimeIn->greaterThanOrEqualTo($submissionTimeInWindowStart))
                && (!$submissionTimeInWindowEnd || $profileTimeIn->lessThanOrEqualTo($submissionTimeInWindowEnd));
        }
        $timeIn = $this->healthFormsLogbookCarbon(data_get($submission?->profile_snapshot, 'review_timing.opened_at'))
            ?: $this->healthFormsLogbookCarbon($submission ? ($profileData['review_started_at'] ?? null) : null)
            ?: ($profileTimeInMatchesSubmission ? $profileTimeIn : null);
        $timeOut = $approvalAt;
        $dateValue = $timeIn ?: $approvalAt ?: $this->healthFormsLogbookCarbon($record?->created_at);
        $snapshotReview = is_array($submission?->profile_snapshot)
            ? (array) data_get($submission->profile_snapshot, 'review', [])
            : [];
        $approvedBy = trim((string) ($snapshotReview['approved_by'] ?? ''))
            ?: trim((string) optional($record?->approvedBy)->name);
        $referral = collect([
            $resolveProfileValue('referred_to'),
            $resolveProfileValue('referred_to_others'),
            data_get($profileData, 'referral'),
            data_get($profileData, 'referral_details'),
        ])
            ->flatMap(fn ($value) => is_array($value) ? collect($value)->flatten() : [$value])
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn ($value) => $value !== '' && $value !== '[]')
            ->unique()
            ->implode(', ');
        if ($referral === '') {
            $referral = $this->healthFormsLogbookReferralFromRemarks([
                $resolveProfileValue('med_assessment_remarks'),
                $resolveProfileValue('assessment_remarks'),
                $resolveProfileValue('medical_condition_remarks'),
                $resolveProfileValue('encode_remarks'),
                $submission?->remarks,
            ]);
        }
        $pendingReason = trim((string) ($resolveProfileValue('pending_reason') ?: $submission?->remarks));

        return [
            'patient_name' => $patientName,
            'reference' => $reference,
            'course_department' => $courseDepartment,
            'transaction' => $this->healthFormsLogbookTransaction($audience, $studentType, $category),
            'pending_reason' => $pendingReason,
            'referral' => $referral,
            'date' => $dateValue,
            'time_in' => $timeIn,
            'time_out' => $timeOut,
            'approval_date' => $approvalAt,
            'approved_by' => $approvedBy,
            'sort_at' => $approvalAt ?: $dateValue,
            'search' => strtolower(implode(' ', array_filter([
                $patientName,
                $reference,
                $courseDepartment,
                $audience,
                $category,
            ]))),
        ];
    }

    private function healthFormsLogbookReferralFromRemarks(array $remarks): string
    {
        return collect($remarks)
            ->map(fn ($remark) => trim((string) $remark))
            ->filter()
            ->map(function (string $remark): string {
                if (!preg_match('/\b(?:refer|referred)\s+to\b\s*:?[\s-]*([^,\r\n-]+)/iu', $remark, $matches)) {
                    return '';
                }

                return trim((string) ($matches[1] ?? ''), " \t:;|.");
            })
            ->filter()
            ->unique()
            ->implode(', ');
    }

    private function healthFormsLogbookCarbon($value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (is_string($value) && trim($value) !== '') {
            try {
                return Carbon::parse($value);
            } catch (\Throwable $exception) {
                return null;
            }
        }

        return null;
    }

    private function healthFormsLogbookTransaction(string $audience, string $studentType, string $category): string
    {
        if ($audience === 'Applicant') {
            return 'Medical Clearance';
        }

        if ($audience === 'Faculty') {
            return 'Faculty Member';
        }

        if ($audience === 'Admin' || $audience === 'Employee') {
            return 'Annual Medical Clearance';
        }

        if ($audience === 'Dependent') {
            return 'Dependent Medical Clearance';
        }

        $categoryText = strtolower(trim((string) $category));
        $categoryText = preg_replace('/[^a-z0-9]+/', ' ', $categoryText) ?: '';
        $categoryStudentType = match (true) {
            str_contains($categoryText, 'ojt') || str_contains($categoryText, 'on the job') => 'ojt',
            str_contains($categoryText, 'ladder') => 'ladderized',
            str_contains($categoryText, 'return') => 'returnee',
            str_contains($categoryText, 'transfer') => 'transferee',
            str_contains($categoryText, 'shift') => 'shiftee',
            default => '',
        };
        $studentType = $categoryStudentType !== '' ? $categoryStudentType : ($studentType ?: 'regular');

        return match ($studentType) {
            'ojt' => 'Medical Clearance for OJT',
            'returnee' => 'Returning Student',
            'transferee' => 'Transfer from other School',
            'ladderized' => 'Medical Clearance for Ladderized',
            'shiftee' => 'Shifting Student',
            default => 'Currently Enrolled',
        };
    }

    public function healthFormsLogbook(Request $request)
    {
        $dateFrom = $this->parseReportDate(
            (string) $request->query('date_from', ''),
            now()->startOfMonth()
        )->startOfDay();
        $dateTo = $this->parseReportDate(
            (string) $request->query('date_to', ''),
            now()
        )->endOfDay();

        if ($dateFrom->gt($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo->copy()->startOfDay(), $dateFrom->copy()->endOfDay()];
        }

        $records = $this->healthFormsLogbookRecords($dateFrom, $dateTo);

        return view('admin.reports.health_forms_logbook', compact('records', 'dateFrom', 'dateTo'));
    }

    public function exportHealthFormsLogbook(Request $request)
    {
        \App\Support\ReportExportProgress::report(5, 'Reading logbook records');
        [$query, , , , , $conditionFilter] = $this->healthFormsLogbookQuery($request);

        $records = $query->orderByDesc('created_at')->get();
        if ($conditionFilter === 'yes') {
            $records = $records->filter(fn (HealthProfile $record) => $record->hasMedicalCondition())->values();
        } elseif ($conditionFilter === 'no') {
            $records = $records->reject(fn (HealthProfile $record) => $record->hasMedicalCondition())->values();
        }

        $filename = 'health-forms-approval-logbook-' . now()->format('Ymd-His') . '.csv';
        \App\Support\ReportExportProgress::report(70, 'Preparing CSV file');

        return response()->streamDownload(function () use ($records) {
            echo "\xEF\xBB\xBF";
            $output = fopen('php://output', 'w');

            fputcsv($output, [
                'Name',
                'Gender',
                'Course',
                'Type',
                'Submitted',
                'Time In',
                'Reviewed By',
                'Time Out',
                'Approved By',
                'Status',
                'Condition',
                'Medical Condition Details',
            ]);

            foreach ($records as $record) {
                $user = $record->user;
                $approver = $record->approvedBy;
                $reviewer = $record->reviewStartedBy;
                $isApproved = in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true);
                $hasCondition = $record->hasMedicalCondition();
                $formatList = static function ($value): string {
                    if (is_array($value)) {
                        return collect($value)
                            ->filter(fn ($item) => trim((string) $item) !== '')
                            ->implode(', ');
                    }

                    return trim((string) $value);
                };
                $conditionDetails = collect();

                if ($record->has_disability === 'Yes') {
                    $conditionDetails->push('Disability: ' . (trim((string) $record->disability_type) !== '' ? $record->disability_type : 'Yes'));
                }

                $medicalHistory = $formatList($record->medical_history);
                if ($record->has_illness === 'Yes' || $medicalHistory !== '') {
                    $conditionDetails->push('Medical History: ' . ($medicalHistory !== '' ? $medicalHistory : 'Yes'));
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
                        $conditionDetails->push($label . ': ' . $formattedValue);
                    }
                }

                fputcsv($output, [
                    optional($user)->name ?: 'N/A',
                    optional($user)->gender ?: 'N/A',
                    $record->course_college ?: optional($user)->course ?: 'N/A',
                    optional($user)->user_type ?: 'N/A',
                    optional($record->created_at)->format('M d, Y g:i A') ?: 'N/A',
                    $record->review_started_at ? Carbon::parse($record->review_started_at)->format('M d, Y g:i A') : 'N/A',
                    optional($reviewer)->name ?: 'N/A',
                    $isApproved && $this->healthApprovalDate($record) ? $this->healthApprovalDate($record)->format('M d, Y g:i A') : 'N/A',
                    $isApproved ? (optional($approver)->name ?: 'N/A') : 'N/A',
                    $isApproved ? 'Approved' : 'Pending',
                    $hasCondition ? 'Yes' : 'No',
                    $hasCondition ? ($conditionDetails->isNotEmpty() ? $conditionDetails->implode(' | ') : 'Condition flagged, but no details provided.') : 'N/A',
                ]);
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function serviceEvaluationReport(Request $request)
    {
        $dateToRules = ['nullable', 'date'];
        if ($request->filled('date_from')) {
            $dateToRules[] = 'after_or_equal:date_from';
        }
        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => $dateToRules,
        ]);
        $dateFrom = $filters['date_from'] ?? '';
        $dateTo = $filters['date_to'] ?? '';

        $sqdDefinitions = [
            'SQD0' => 'Overall Satisfaction',
            'SQD1' => 'Responsiveness / Time',
            'SQD2' => 'Requirements',
            'SQD3' => 'Ease of Transaction',
            'SQD4' => 'Accessibility of Information',
            'SQD5' => 'Cost / Fees',
            'SQD6' => 'Fairness',
            'SQD7' => 'Courtesy and Helpfulness',
            'SQD8' => 'Service Outcome',
        ];
        $sqdSummary = [];
        foreach ($sqdDefinitions as $code => $label) {
            $sqdSummary[$code] = [
                'label' => $label,
                'average' => null,
                'valid_count' => 0,
                'na_count' => 0,
                'distribution' => array_fill(0, 6, 0),
                'sum' => 0,
            ];
        }

        $ccDefinitions = [
            'cc1' => [
                'question' => 'Knowledge of the Citizen\'s Charter',
                'choices' => [
                    '1' => 'Knows it and saw it displayed',
                    '2' => 'Knows it but did not see it displayed',
                    '3' => 'Learned of it upon seeing it displayed',
                    '4' => 'Does not know it and did not see it displayed',
                ],
            ],
            'cc2' => [
                'question' => 'Visibility of the Citizen\'s Charter',
                'choices' => [
                    '1' => 'Very easy to find',
                    '2' => 'Somewhat easy to find',
                    '3' => 'Difficult to find',
                    '4' => 'Could not find it',
                ],
            ],
            'cc3' => [
                'question' => 'Helpfulness of the Citizen\'s Charter',
                'choices' => [
                    '1' => 'Very helpful',
                    '2' => 'Somewhat helpful',
                    '3' => 'Not helpful',
                ],
            ],
        ];
        $ccSummary = [];
        foreach ($ccDefinitions as $code => $definition) {
            $ccSummary[$code] = $definition + [
                'counts' => array_fill_keys(array_keys($definition['choices']), 0),
                'total' => 0,
            ];
        }

        $totalSubmissions = 0;
        $ratedCount = 0;
        $averageRating = 0.0;
        $satisfactionRate = 0.0;
        $positiveCount = 0;
        $needsAttentionCount = 0;
        $evaluationItems = new LengthAwarePaginator(
            collect(),
            0,
            5,
            LengthAwarePaginator::resolveCurrentPage(),
            ['path' => LengthAwarePaginator::resolveCurrentPath()]
        );

        if (Schema::hasTable('eval_form')) {
            $submittedQuery = ConsultationEvaluation::query()
                ->where('status', 'submitted')
                ->whereNotNull('submitted_at');

            if ($dateFrom !== '') {
                $submittedQuery->whereDate('submitted_at', '>=', $dateFrom);
            }
            if ($dateTo !== '') {
                $submittedQuery->whereDate('submitted_at', '<=', $dateTo);
            }

            $totalSubmissions = (clone $submittedQuery)->count();
            $ratedQuery = (clone $submittedQuery)->whereBetween('rating', [1, 5]);
            $ratedCount = (clone $ratedQuery)->count();
            $averageRating = round((float) ((clone $ratedQuery)->avg('rating') ?? 0), 1);
            $positiveCount = (clone $ratedQuery)->where('rating', '>=', 4)->count();
            $needsAttentionCount = (clone $ratedQuery)->where('rating', '<=', 2)->count();
            $satisfactionRate = $ratedCount > 0 ? round(($positiveCount / $ratedCount) * 100, 1) : 0.0;

            foreach ((clone $submittedQuery)->select(['sqd_answers', 'cc1', 'cc2', 'cc3'])->cursor() as $evaluation) {
                $answers = $evaluation->sqd_answers ?? [];
                foreach (array_keys($sqdDefinitions) as $code) {
                    $answer = data_get($answers, $code);
                    if (!is_numeric($answer) || (int) $answer < 0 || (int) $answer > 5) {
                        continue;
                    }

                    $answer = (int) $answer;
                    $sqdSummary[$code]['distribution'][$answer]++;
                    if ($answer === 0) {
                        $sqdSummary[$code]['na_count']++;
                    } else {
                        $sqdSummary[$code]['valid_count']++;
                        $sqdSummary[$code]['sum'] += $answer;
                    }
                }

                foreach (array_keys($ccDefinitions) as $code) {
                    $answer = (string) ($evaluation->{$code} ?? '');
                    if (array_key_exists($answer, $ccSummary[$code]['counts'])) {
                        $ccSummary[$code]['counts'][$answer]++;
                        $ccSummary[$code]['total']++;
                    }
                }
            }

            foreach ($sqdSummary as &$dimension) {
                $dimension['average'] = $dimension['valid_count'] > 0
                    ? round($dimension['sum'] / $dimension['valid_count'], 1)
                    : null;
                unset($dimension['sum']);
            }
            unset($dimension);

            $evaluationItems = (clone $submittedQuery)
                ->select(['id', 'user_id', 'consultation_id', 'source_type', 'client_type', 'submitted_at', 'rating', 'suggestions'])
                ->with(['consultation:id,service,consultation_date', 'user:id,first_name,last_name,name'])
                ->latest('submitted_at')
                ->latest('id')
                ->paginate(5)
                ->fragment('submitted-responses')
                ->withQueryString();
        }

        return view('admin.reports.evaluation_reports', compact(
            'dateFrom',
            'dateTo',
            'totalSubmissions',
            'ratedCount',
            'averageRating',
            'satisfactionRate',
            'positiveCount',
            'needsAttentionCount',
            'sqdSummary',
            'ccSummary',
            'evaluationItems'
        ));
    }

    private function buildInventoryReportData(string $monthFilter, string $inventoryScope = 'all')
    {
        $monthStart = Carbon::parse($monthFilter . '-01')->startOfMonth();
        $monthEnd = (clone $monthStart)->endOfMonth();

        $consumedByItem = InventoryMovement::query()
            ->select('item_id', DB::raw('SUM(ABS(quantity)) as consumed_total'))
            ->where('type', 'consumed')
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->groupBy('item_id')
            ->pluck('consumed_total', 'item_id');

          $itemsQuery = Item::query();

          if ($inventoryScope === 'medicines') {
              $itemsQuery->where('category', 'Medicine');
          } elseif ($inventoryScope === 'supplies') {
              $itemsQuery->where('category', '!=', 'Medicine');
          }

          return $itemsQuery
              ->orderBy('name')
              ->get()
              ->map(function ($item) use ($consumedByItem) {
                  $consumedInStockUnit = (float) ($consumedByItem[$item->id] ?? 0);
                  $item->unit = $item->unit ?: 'pcs';
                  $item->consumed = $consumedInStockUnit;
                  $item->consumed_display = $item->hasDispensingConversion()
                      ? $consumedInStockUnit * $item->unitsPerStockUnit()
                      : $consumedInStockUnit;
                  $item->current_balance = (float) $item->quantity;
                  $item->starting_stock = $item->current_balance + $consumedInStockUnit;
                  $item->report_category = $this->inventoryReportCategoryLabel($item);
                  return $item;
              });
    }

    public function marReport(Request $request)
{
    $monthFilter = $request->input('month', date('Y-m'));
    $monthStart = Carbon::parse($monthFilter . '-01')->startOfMonth();
    $monthEnd = (clone $monthStart)->endOfMonth();
    $dateFromInput = trim((string) $request->input('date_from', ''));
    $dateToInput = trim((string) $request->input('date_to', ''));

    try {
        $dateFrom = $dateFromInput !== '' ? Carbon::parse($dateFromInput)->startOfDay() : (clone $monthStart);
    } catch (\Throwable $exception) {
        $dateFrom = (clone $monthStart);
        $dateFromInput = '';
    }

    try {
        $dateTo = $dateToInput !== '' ? Carbon::parse($dateToInput)->endOfDay() : (clone $monthEnd);
    } catch (\Throwable $exception) {
        $dateTo = (clone $monthEnd);
        $dateToInput = '';
    }

    if ($dateFrom->gt($dateTo)) {
        [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        [$dateFromInput, $dateToInput] = [$dateToInput, $dateFromInput];
    }

    $monthFilter = $dateFrom->format('Y-m');

    // Gamitin ang consultations table columns directly para sa counting
    $categories = Category::with(['medicalConditions.consultations' => function($query) use ($dateFrom, $dateTo) {
        $query->whereBetween('consultation_date', [$dateFrom->toDateString(), $dateTo->toDateString()]);
    }])->get();

    $marClearanceTypes = MarClearanceType::withTrashed()
        ->where('is_active', true)
        ->with(['subcategories' => fn ($query) => $query->withTrashed()])
        ->orderBy('sort_order')
        ->orderBy('name')
        ->get();
    $marClearanceIssuances = app(MarClearanceIssuanceService::class)
        ->issuancesForReportPeriod($dateFrom, $dateTo);
    $marExcusedLetterBreakdown = app(MarClearanceIssuanceService::class)
        ->excusedLetterBreakdown($marClearanceIssuances);
    $gadTables = $this->buildMarGadTables($categories, $dateFrom, $dateTo, $marClearanceIssuances);
    $marServiceSummary = $this->buildMarServiceSummary($dateFrom, $dateTo);

    $allConditions = MedicalConditions::with('category')->get();
    $categoryList = Category::all();
    $totalToday = Consultation::whereDate('consultation_date', today())->count();

    return view('admin.reports.mar', [
        'categories' => $categories,
        'gadTables' => $gadTables,
        'allConditions' => $allConditions,
        'categoryList' => $categoryList,
        'month' => $monthFilter,
        'dateFrom' => $dateFrom->toDateString(),
        'dateTo' => $dateTo->toDateString(),
        'totalToday' => $totalToday,
        'marClearanceTypes' => $marClearanceTypes,
        'marClearanceIssuances' => $marClearanceIssuances,
        'marExcusedLetterBreakdown' => $marExcusedLetterBreakdown,
        'marServiceSummary' => $marServiceSummary,
    ]);
}
    // for managing mar
    public function manageMar(Request $request)
{
    $month = $request->get('month', date('Y-m'));
    
    // Para sa dropdown ng categories
    $categoryList = Category::all(); 
    
    // Para sa listahan ng conditions sa table
    $allConditions = MedicalConditions::with('category')->get(); 

    // Iba pang logic para sa reports...
    $categories = Category::with(['medicalConditions.consultations' => function($query) use ($month) {
        $query->where('consultation_date', 'like', $month . '%');
    }])->get();

    return view('admin.reports.manage-mar', compact('categoryList', 'allConditions', 'categories', 'month'));
}

//for changing category
public function update(Request $request, $id)
{
    $condition = MedicalConditions::findOrFail($id);

    $validated = $request->validate([
        'name' => 'required|string|max:255',
        'category_id' => 'required|exists:categories,id',
    ]);

    $normalizedName = mb_strtolower(trim((string) $validated['name']));
    $duplicateExists = MedicalConditions::query()
        ->where('id', '!=', $condition->id)
        ->whereRaw('LOWER(TRIM(name)) = ?', [$normalizedName])
        ->exists();

    if ($duplicateExists) {
        return redirect()
            ->back()
            ->withInput()
            ->withErrors([
                'name' => 'This medical condition already exists in the MAR list.',
            ]);
    }

    $condition->update([
        'name' => trim((string) $validated['name']),
        'category_id' => $validated['category_id'],
    ]);

    return back()->with('success', 'Condition updated successfully!');
}
// Para sa Export Hub Landing Page
public function exportHub() 
{
    $healthFormCourses = HealthProfile::query()
        ->with('user:id,course')
        ->get()
        ->map(function (HealthProfile $profile) {
            return trim((string) ($profile->course_college ?: optional($profile->user)->course));
        })
        ->filter()
        ->unique()
        ->sort()
        ->values();

    return view('admin.reports.export-reports', compact('healthFormCourses'));
}

public function exportReportsMar(Request $request)
{
    return $this->exportReportsPreview($request, 'mar');
}

public function exportReportsInventory(Request $request)
{
    return $this->exportReportsPreview($request, 'inventory');
}

public function exportReportsAppointments(Request $request)
{
    return $this->exportReportsPreview($request, 'appointments');
}

public function exportReportsAuditTrail(Request $request)
{
    return $this->exportReportsPreview($request, 'audit-trail');
}

public function exportReportsHealthForms(Request $request)
{
    return $this->exportReportsPreview($request, 'health-forms');
}

private function exportReportsPreview(Request $request, string $reportType)
{
    $role = User::normalizeRole(optional(auth()->user())->user_role ?? '');
    $isAssistant = $role === User::ROLE_ADMIN;
    $reportsHomeUrl = $isAssistant ? url('/assistant/reports') : url('/admin/reports');
    $hubUrl = $isAssistant ? url('/assistant/reports/export-hub') : url('/admin/reports/export-hub');
    $printReportUrl = $isAssistant ? url('/assistant/reports/print-reports') : url('/admin/reports/print-reports');
    $healthFormsExportUrl = $isAssistant ? url('/assistant/reports/health-forms/export') : url('/admin/reports/health-forms/export');

    $dateFrom = $this->exportPreviewDate($request->query('date_from'), now()->startOfMonth());
    $dateTo = $this->exportPreviewDate($request->query('date_to'), now());
    $submissionDate = $this->exportPreviewDate($request->query('submission_date'), now());

    if ($dateFrom->gt($dateTo)) {
        [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
    }

    $monthFilter = $dateFrom->format('Y-m');
    $baseExportQuery = [
        'date_from' => $dateFrom->toDateString(),
        'date_to' => $dateTo->toDateString(),
        'submission_date' => $submissionDate->toDateString(),
    ];
    $healthFormsExtraQuery = collect([
        'course' => trim((string) $request->query('course', '')),
        'user_type' => trim((string) $request->query('user_type', '')),
        'gender' => trim((string) $request->query('gender', '')),
        'condition' => trim((string) $request->query('condition', '')),
        'status' => trim((string) $request->query('status', '')),
        'year_level' => trim((string) $request->query('year_level', '')),
        'identifier_type' => trim((string) $request->query('identifier_type', '')),
        'sort' => $this->normalizeHealthFormsExportSort((string) $request->query('sort', 'name_asc')),
        'condition_keyword' => trim((string) $request->query('condition_keyword', '')),
        'condition_source' => trim((string) $request->query('condition_source', 'all')),
        'condition_match' => trim((string) $request->query('condition_match', 'any')),
        'course_sheets' => $request->boolean('course_sheets') ? '1' : '',
    ])->filter(fn ($value) => $value !== '')->all();
    $healthFormsBmiCategories = collect((array) $request->query('bmi_categories', []))
        ->flatMap(fn ($value) => explode(',', (string) $value))
        ->map(fn ($value) => strtolower(trim($value)))
        ->filter(fn ($value) => in_array($value, ['underweight', 'normal', 'overweight', 'obese', 'no_bmi'], true))
        ->unique()
        ->values()
        ->all();
    if (!empty($healthFormsBmiCategories)) {
        $healthFormsExtraQuery['bmi_categories'] = $healthFormsBmiCategories;
    }

    $healthFormsExportQuery = $baseExportQuery + $healthFormsExtraQuery;

    $config = [
        'mar' => [
            'view' => 'admin.reports.export-reports-mar',
            'title' => 'MAR Report Export',
            'kicker' => 'Monthly Report',
            'subtitle' => 'Preview medical accomplishment categories before exporting the MAR report.',
            'export_label' => 'MAR Report',
            'export_url' => $printReportUrl . '?' . http_build_query($baseExportQuery + ['type' => 'mar', 'output' => 'pdf', 'month' => $monthFilter]),
        ],
        'inventory' => [
            'view' => 'admin.reports.export-reports-inventory',
            'title' => 'Inventory Stock Export',
            'kicker' => 'Stocks & Supplies',
            'subtitle' => 'Preview inventory balances, consumed quantities, and stock categories before exporting.',
            'export_label' => 'Export Inventory',
            'export_url' => $printReportUrl . '?' . http_build_query($baseExportQuery + ['type' => 'inventory', 'output' => 'pdf', 'month' => $monthFilter, 'inventory_scope' => 'all']),
            'export_links' => [
                [
                    'label' => 'Inventory of Medicines',
                    'url' => $printReportUrl . '?' . http_build_query($baseExportQuery + ['type' => 'inventory', 'output' => 'pdf', 'month' => $monthFilter, 'inventory_scope' => 'medicines']),
                ],
                [
                    'label' => 'Inventory of Supplies',
                    'url' => $printReportUrl . '?' . http_build_query($baseExportQuery + ['type' => 'inventory', 'output' => 'pdf', 'month' => $monthFilter, 'inventory_scope' => 'supplies']),
                ],
            ],
        ],
        'appointments' => [
            'view' => 'admin.reports.export-reports-appointments',
            'title' => 'Appointments Export',
            'kicker' => 'Clinic Activity',
            'subtitle' => 'Preview appointment requests and clinic consultation activity for the selected period.',
            'export_label' => 'Appointments',
            'export_url' => $printReportUrl . '?' . http_build_query($baseExportQuery + ['type' => 'appointment', 'output' => 'pdf', 'month' => $monthFilter]),
        ],
        'audit-trail' => [
            'view' => 'admin.reports.export-reports-audit-trail',
            'title' => 'Audit Trail Export',
            'kicker' => 'System Monitoring',
            'subtitle' => 'Preview system activity logs before exporting the audit trail report.',
            'export_label' => 'Audit Trail',
            'export_url' => $printReportUrl . '?' . http_build_query($baseExportQuery + ['type' => 'audit', 'output' => 'pdf', 'month' => $monthFilter]),
        ],
        'health-forms' => [
            'view' => 'admin.reports.export-reports-health-forms',
            'title' => 'Health Forms Export',
            'kicker' => 'Medical Clearance',
            'subtitle' => 'Preview health form records before exporting the report.',
            'export_label' => 'Health Forms',
            'export_url' => $healthFormsExportUrl . '?' . http_build_query($healthFormsExportQuery + ['output' => 'xlsx']),
            'export_links' => [
                [
                    'label' => 'Excel Export',
                    'url' => $healthFormsExportUrl . '?' . http_build_query($healthFormsExportQuery + ['output' => 'xlsx']),
                ],
                [
                    'label' => 'PDF Export',
                    'url' => $healthFormsExportUrl . '?' . http_build_query($healthFormsExportQuery + ['output' => 'pdf']),
                ],
            ],
        ],
    ][$reportType] ?? null;

    abort_unless($config, 404);

    [$previewHeaders, $previewRows, $previewCount] = $this->exportPreviewTable($reportType, $dateFrom, $dateTo, $request);
    $previewMetrics = $this->exportPreviewMetrics($request, $reportType, $dateFrom, $dateTo, $previewCount);
    $filterActionUrl = $isAssistant
        ? url('/assistant/reports/export-hub/' . $reportType)
        : url('/admin/reports/export-hub/' . $reportType);

    return view($config['view'], [
        'reportType' => $reportType,
        'title' => $config['title'],
        'kicker' => $config['kicker'],
        'subtitle' => $config['subtitle'],
        'exportLabel' => $config['export_label'],
        'exportUrl' => $config['export_url'],
        'exportLinks' => $config['export_links'] ?? [],
        'filterActionUrl' => $filterActionUrl,
        'reportsHomeUrl' => $reportsHomeUrl,
        'hubUrl' => $hubUrl,
        'dateFrom' => $dateFrom,
        'dateTo' => $dateTo,
        'submissionDate' => $submissionDate,
        'previewHeaders' => $previewHeaders,
        'previewRows' => $previewRows,
        'previewCount' => $previewCount,
        'previewMetrics' => $previewMetrics,
        'healthFormCourses' => HealthProfile::query()
            ->with('user:id,course')
            ->get()
            ->map(fn (HealthProfile $profile) => trim((string) ($profile->course_college ?: optional($profile->user)->course)))
            ->filter()
            ->unique()
            ->sort()
            ->values(),
        'healthFormYearLevels' => collect(['1st Year', '2nd Year', '3rd Year', '4th Year']),
        'healthFormIdentifierTypes' => [
            'reference_number' => 'Reference Number',
            'student_number' => 'Student Number',
            'employee_number' => 'Employee Number',
        ],
        'healthConditionSuggestions' => $reportType === 'health-forms'
            ? $this->healthConditionKeywordSuggestions()
            : collect(),
    ]);
}

private function exportPreviewMetrics(Request $request, string $reportType, Carbon $dateFrom, Carbon $dateTo, int $previewCount): array
{
    if ($reportType === 'audit-trail') {
        $latestActivity = ActivityLog::query()
            ->whereBetween('created_at', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
            ->latest('created_at')
            ->first();

        return [
            'total_activities' => $previewCount,
            'last_audit_export' => optional($latestActivity?->created_at)->format('M d, Y') ?: 'N/A',
        ];
    }

    if ($reportType === 'health-forms') {
        $records = $this->exportHealthFormsPreviewRecords($request, $dateFrom, $dateTo);

        return [
            'total_issued' => $this->uniqueHealthFormsUserCount($records),
            'with_condition' => $records->filter(fn (HealthProfile $record) => $record->hasMedicalCondition())->count(),
        ];
    }

    if ($reportType !== 'appointments') {
        return [];
    }

    $commonService = Appointment::query()
        ->whereBetween('date', [$dateFrom->toDateString(), $dateTo->toDateString()])
        ->get()
        ->map(fn (Appointment $appointment) => trim((string) ($appointment->service ?: 'N/A')))
        ->filter(fn (string $service) => $service !== '')
        ->countBy()
        ->sortDesc()
        ->keys()
        ->first();

    return [
        'total_appointments' => $previewCount,
        'common_service' => $commonService ?: 'N/A',
    ];
}

private function uniqueHealthFormsUserCount(Collection $records): int
{
    return $records->unique(function (HealthProfile $record): string {
        $attributes = $record->getAttributes();
        $userId = trim((string) ($attributes['user_id'] ?? ''));

        if ($userId !== '') {
            return 'user:' . $userId;
        }

        return 'record:' . ($attributes['record_source'] ?? 'health') . ':' . ($attributes['id'] ?? spl_object_id($record));
    })->count();
}

private function exportPreviewDate($value, Carbon $fallback): Carbon
{
    try {
        $value = trim((string) $value);
        return $value !== '' ? Carbon::parse($value)->startOfDay() : (clone $fallback)->startOfDay();
    } catch (\Throwable $exception) {
        return (clone $fallback)->startOfDay();
    }
}

private function exportPreviewTable(string $reportType, Carbon $dateFrom, Carbon $dateTo, ?Request $request = null): array
{
    if ($reportType === 'mar') {
        $categories = Category::with(['medicalConditions.consultations' => function ($query) use ($dateFrom, $dateTo) {
            $query->whereBetween('consultation_date', [$dateFrom->toDateString(), $dateTo->toDateString()]);
        }])->get();

        $rows = $categories->map(function (Category $category) {
            $consultationCount = $category->medicalConditions->sum(fn ($condition) => $condition->consultations->count());
            return [$category->name, $category->medicalConditions->count(), $consultationCount, 'MAR category'];
        });

        return [['Category', 'Conditions', 'Consultations', 'Preview Type'], $rows->take(10)->values(), $rows->count()];
    }

    if ($reportType === 'inventory') {
        $items = $this->buildInventoryReportData($dateFrom->format('Y-m'), 'all');
        $rows = $items->map(fn ($item) => [
            $item->name,
            $item->report_category,
            $item->unit,
            $this->formatInventoryQuantity((float) $item->starting_stock),
            $this->formatInventoryQuantity((float) $item->consumed),
            $this->formatInventoryQuantity((float) $item->current_balance),
        ]);

        return [['Item', 'Category', 'Unit', 'Starting', 'Consumed', 'Current'], $rows->take(10)->values(), $rows->count()];
    }

    if ($reportType === 'appointments') {
        $appointments = Appointment::query()
            ->with(['user', 'consultation.medicalCondition'])
            ->whereBetween('date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->orderByDesc('date')
            ->orderByDesc('time')
            ->get();
        $rows = $appointments->map(fn (Appointment $appointment) => [
            $appointment->apt_id ?: $appointment->id,
            $appointment->name ?: optional($appointment->user)->name ?: 'N/A',
            $appointment->service ?: 'N/A',
            $appointment->consultation?->medicalCondition?->name ?: 'Not recorded',
            $appointment->date ? Carbon::parse($appointment->date)->format('M d, Y') : 'N/A',
            $appointment->time ? Carbon::parse($appointment->time)->format('g:i A') : 'N/A',
            ucfirst((string) $appointment->status),
        ]);

        return [['Appointment ID', 'Patient', 'Service', 'Medical Condition', 'Date', 'Time', 'Status'], $rows->take(10)->values(), $rows->count()];
    }

    if ($reportType === 'audit-trail') {
        $logs = ActivityLog::query()
            ->whereBetween('created_at', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
            ->latest()
            ->get();
        $rows = $logs->map(fn (ActivityLog $log) => [
            optional($log->created_at)->format('M d, Y g:i A') ?: 'N/A',
            $log->user_name ?: 'System',
            $log->action ?: 'N/A',
            Str::limit((string) $log->description, 70),
        ]);

        return [['Date & Time', 'User', 'Action', 'Description'], $rows->take(10)->values(), $rows->count()];
    }

    $request = $request ?? request();
    $records = $this->exportHealthFormsPreviewRecords($request, $dateFrom, $dateTo);
    [$headers, $columns] = $this->exportHealthFormsPreviewColumns($request);

    $rows = $records->map(function (HealthProfile $record) use ($columns) {
        return collect($columns)
            ->map(fn (callable $resolver) => $resolver($record))
            ->values()
            ->all();
    });

    return [$headers, $rows->take(10)->values(), $rows->count()];
}

private function exportHealthFormsPreviewColumns(Request $request): array
{
    $hasCourseFilter = trim((string) $request->query('course', '')) !== '';
    $hasUserTypeFilter = trim((string) $request->query('user_type', '')) !== '';
    $hasGenderFilter = trim((string) $request->query('gender', '')) !== '';
    $hasConditionFilter = trim((string) $request->query('condition', '')) !== '';
    $hasStatusFilter = trim((string) $request->query('status', '')) !== '';
    $hasConditionKeyword = trim((string) $request->query('condition_keyword', '')) !== '';
    $hasBmiFilter = collect((array) $request->query('bmi_categories', []))
        ->flatMap(fn ($value) => explode(',', (string) $value))
        ->filter(fn ($value) => trim((string) $value) !== '')
        ->isNotEmpty();

    $statusLabel = function (HealthProfile $record): string {
        return match (true) {
            in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true) => 'Approved',
            $record->clearance_status === 'Rejected' => 'Rejected',
            default => 'Pending',
        };
    };

    $recordDate = function (HealthProfile $record): string {
        $date = $record->verified_at ?: $record->created_at;

        return $date ? Carbon::parse($date)->format('M d, Y g:i A') : 'N/A';
    };

    $definitions = [
        'Reference' => fn (HealthProfile $record) => $record->reference_number ?: $record->student_number ?: optional($record->user)->student_number ?: 'N/A',
        'Name' => fn (HealthProfile $record) => $this->formatHealthFormsPatientReportName($record->user),
        'Course' => fn (HealthProfile $record) => $record->course_college ?: optional($record->user)->course ?: 'N/A',
        'User Type' => fn (HealthProfile $record) => $this->healthFormsExportUserType($record),
        'Gender' => fn (HealthProfile $record) => $record->sex ?: optional($record->user)->gender ?: 'N/A',
        'Status' => $statusLabel,
        'With Condition' => fn (HealthProfile $record) => $record->hasMedicalCondition() ? 'Yes' : 'No',
        'Condition Details' => fn (HealthProfile $record) => app(\App\Services\HealthFormReportFindings::class)->text($record),
        'BMI Category' => fn (HealthProfile $record) => $this->healthProfileBmiCategoryLabel($this->healthProfileBmi($record)),
        'BMI' => fn (HealthProfile $record) => ($bmi = $this->healthProfileBmi($record)) !== null ? number_format($bmi, 1) : 'N/A',
        'Record Date' => $recordDate,
    ];

    $headers = ['Reference', 'Name'];

    if (!$hasUserTypeFilter || $hasCourseFilter) {
        $headers[] = 'Course';
    }

    if ($hasUserTypeFilter) {
        $headers[] = 'User Type';
    }

    if ($hasGenderFilter) {
        $headers[] = 'Gender';
    }

    $headers[] = 'Status';

    if (!$hasConditionFilter && !$hasConditionKeyword && !$hasBmiFilter) {
        $headers[] = 'With Condition';
    }

    if ($hasConditionFilter || $hasConditionKeyword) {
        $headers[] = 'With Condition';
        $headers[] = 'Condition Details';
    }

    if ($hasBmiFilter) {
        $headers[] = 'BMI Category';
        $headers[] = 'BMI';
    }

    $headers[] = 'Record Date';
    $headers = collect($headers)->unique()->values();

    return [
        $headers->all(),
        $headers->map(fn (string $header) => $definitions[$header])->all(),
    ];
}

private function healthFormsPdfSourceQuery(Request $request, Carbon $dateFrom, Carbon $dateTo)
{
    $query = HealthProfile::query()->with('user')->whereNotNull('clearance_status')
        ->where(function ($builder) use ($dateFrom, $dateTo) {
            $builder->whereBetween('verified_at', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()])
                ->orWhere(fn ($fallback) => $fallback->whereNull('verified_at')
                    ->whereBetween('created_at', [$dateFrom->copy()->startOfDay(), $dateTo->copy()->endOfDay()]));
        });
    $course = trim((string) $request->query('course', ''));
    if ($course !== '') {
        $query->where(fn ($builder) => $builder->where('course_college', 'like', "%{$course}%")
            ->orWhereHas('user', fn ($user) => $user->where('course', 'like', "%{$course}%")));
    }
    match (strtolower(trim((string) $request->query('status', '')))) {
        'approved' => $query->whereIn('clearance_status', ['Issued', 'Fully Cleared']),
        'pending' => $query->whereNotIn('clearance_status', ['Issued', 'Fully Cleared', 'Rejected']),
        'rejected' => $query->where('clearance_status', 'Rejected'),
        default => null,
    };

    return $query;
}

// The worker uses the exact same selection rules and row formatter as the existing export.
// Only a bounded page of Eloquent models is hydrated, never the complete date range.
public function healthFormsPdfSourceBounds(array $filters): array
{
    $request = Request::create('/', 'GET', $filters);
    $query = $this->healthFormsPdfSourceQuery($request, Carbon::parse($filters['date_from']), Carbon::parse($filters['date_to']));

    return ['max_id' => (int) (clone $query)->max('health_profiles.id'), 'total' => (clone $query)->count()];
}

public function healthFormsPdfScan(array $filters, int $afterId, int $maxId): array
{
    $request = Request::create('/', 'GET', $filters);
    $from = Carbon::parse($filters['date_from']);
    $to = Carbon::parse($filters['date_to']);
    $limit = max(1, min(500, (int) config('health_pdf_exports.scan_size', 100)));
    $source = $this->healthFormsPdfSourceQuery($request, $from, $to)
        ->where('health_profiles.id', '>', $afterId)->where('health_profiles.id', '<=', $maxId)
        ->orderBy('health_profiles.id')->limit($limit)->get();
    $records = $this->exportHealthFormsPreviewRecords($request, $from, $to, $source, false);
    $rows = $this->healthFormsPdfRows($records);
    $entries = $records->values()->map(function (HealthProfile $record, int $index) use ($rows) {
        return [
            'id' => $record->id, 'name_key' => $this->healthFormsPatientNameSortKey($record),
            'date_key' => $this->healthFormsRecordDateSortKey($record), 'row' => $rows[$index],
            'course' => trim((string) ($record->course_college ?: optional($record->user)->course)),
            'school_year' => trim((string) $record->school_year),
            'level' => trim(implode('-', array_filter([trim((string) optional($record->user)->year), trim((string) optional($record->user)->section)]))),
        ];
    })->all();

    return ['entries' => $entries, 'scanned' => $source->count(), 'cursor' => (int) ($source->last()?->id ?? $maxId),
        'done' => $source->count() < $limit || (int) $source->last()?->id >= $maxId];
}

private function exportHealthFormsPreviewRecords(Request $request, Carbon $dateFrom, Carbon $dateTo, ?Collection $sourceRecords = null, bool $sort = true): Collection
{
    $userTypeFilter = strtolower(trim((string) $request->query('user_type', '')));
    $genderFilter = strtolower(trim((string) $request->query('gender', '')));
    $conditionFilter = strtolower(trim((string) $request->query('condition', '')));
    $yearLevelFilter = $this->normalizeHealthFormsYearLevel((string) $request->query('year_level', ''));
    $identifierTypeFilter = $this->normalizeHealthFormsIdentifierType((string) $request->query('identifier_type', ''));
    $sortMode = $this->normalizeHealthFormsExportSort((string) $request->query('sort', 'name_asc'));
    $conditionKeyword = trim((string) $request->query('condition_keyword', ''));
    $conditionSource = trim((string) $request->query('condition_source', 'all'));
    $conditionMatch = trim((string) $request->query('condition_match', 'any'));
    $bmiCategories = collect((array) $request->query('bmi_categories', []))
        ->flatMap(fn ($value) => explode(',', (string) $value))
        ->map(fn ($value) => strtolower(trim($value)))
        ->filter(fn ($value) => in_array($value, ['underweight', 'normal', 'overweight', 'obese', 'no_bmi'], true))
        ->unique()
        ->values();

    if (!in_array($conditionSource, ['all', 'health_form', 'final_review', 'remarks'], true)) {
        $conditionSource = 'all';
    }

    if (!in_array($conditionMatch, ['any', 'all', 'exact'], true)) {
        $conditionMatch = 'any';
    }

    $records = $sourceRecords ?? $this->healthFormsPdfSourceQuery($request, $dateFrom, $dateTo)
        ->orderByDesc(DB::raw('COALESCE(verified_at, created_at)'))->get();

    if ($yearLevelFilter !== '') {
        $records = $records->filter(fn (HealthProfile $record) =>
            $this->normalizeHealthFormsYearLevel((string) optional($record->user)->year) === $yearLevelFilter
        )->values();
    }

    if ($identifierTypeFilter !== '') {
        $records = $records->filter(fn (HealthProfile $record) =>
            $this->healthFormsRecordHasIdentifierType($record, $identifierTypeFilter)
        )->values();
    }

    if ($userTypeFilter !== '') {
        $records = $records->filter(function (HealthProfile $record) use ($userTypeFilter) {
            $role = strtolower($this->healthFormsExportUserType($record));
            return $role === $userTypeFilter || str_contains($role, $userTypeFilter);
        })->values();
    }

    if ($genderFilter !== '') {
        $records = $records->filter(function (HealthProfile $record) use ($genderFilter) {
            $gender = strtolower(trim((string) ($record->sex ?: optional($record->user)->gender)));
            return $gender === $genderFilter || str_contains($gender, $genderFilter);
        })->values();
    }

    if ($conditionFilter === 'yes') {
        $records = $records->filter(fn (HealthProfile $record) => $record->hasMedicalCondition())->values();
    } elseif ($conditionFilter === 'no') {
        $records = $records->filter(fn (HealthProfile $record) => ! $record->hasMedicalCondition())->values();
    }

    if ($bmiCategories->isNotEmpty()) {
        $records = $records->filter(function (HealthProfile $record) use ($bmiCategories) {
            $bmi = $this->healthProfileBmi($record);
            return $bmiCategories->contains($this->healthProfileBmiCategory($bmi));
        })->values();
    }

    if ($conditionKeyword !== '') {
        $terms = collect(preg_split('/[\s,]+/', mb_strtolower($conditionKeyword), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($term) => trim($term))
            ->filter()
            ->values();
        $exactNeedle = mb_strtolower($conditionKeyword);

        $records = $records->filter(function (HealthProfile $record) use ($conditionSource, $conditionMatch, $terms, $exactNeedle) {
            $haystack = mb_strtolower($this->healthProfileConditionText($record, $conditionSource));

            if ($conditionMatch === 'exact') {
                return $haystack === $exactNeedle || str_contains($haystack, $exactNeedle);
            }

            if ($terms->isEmpty()) {
                return true;
            }

            if ($conditionMatch === 'all') {
                return $terms->every(fn ($term) => str_contains($haystack, $term));
            }

            return $terms->contains(fn ($term) => str_contains($haystack, $term));
        })->values();
    }

    return $sort ? $this->sortHealthFormsExportRecords($records, $sortMode) : $records->values();
}

public function exportHealthForms(Request $request)
{
    \App\Support\ReportExportProgress::report(5, 'Reading health form records');
    if (strtolower(trim((string) $request->query('output', 'csv'))) === 'pdf') {
        return app(HealthFormsPdfExportController::class)->direct($request, app(HealthFormsPdfExport::class));
    }
    $dateFromInput = trim((string) $request->query('date_from', now()->startOfMonth()->toDateString()));
    $dateToInput = trim((string) $request->query('date_to', now()->toDateString()));
    $courseFilter = trim((string) $request->query('course', ''));
    $userTypeFilter = strtolower(trim((string) $request->query('user_type', '')));
    $genderFilter = strtolower(trim((string) $request->query('gender', '')));
    $conditionFilter = strtolower(trim((string) $request->query('condition', '')));
    $statusFilter = strtolower(trim((string) $request->query('status', '')));
    $yearLevelFilter = $this->normalizeHealthFormsYearLevel((string) $request->query('year_level', ''));
    $identifierTypeFilter = $this->normalizeHealthFormsIdentifierType((string) $request->query('identifier_type', ''));
    $sortMode = $this->normalizeHealthFormsExportSort((string) $request->query('sort', 'name_asc'));
    $conditionKeyword = trim((string) $request->query('condition_keyword', ''));
    $conditionSource = trim((string) $request->query('condition_source', 'all'));
    $conditionMatch = trim((string) $request->query('condition_match', 'any'));
    $bmiCategories = collect((array) $request->query('bmi_categories', []))
        ->flatMap(fn ($value) => explode(',', (string) $value))
        ->map(fn ($value) => strtolower(trim($value)))
        ->filter(fn ($value) => in_array($value, ['underweight', 'normal', 'overweight', 'obese', 'no_bmi'], true))
        ->unique()
        ->values();

    if (!in_array($conditionSource, ['all', 'health_form', 'final_review', 'remarks'], true)) {
        $conditionSource = 'all';
    }

    if (!in_array($conditionMatch, ['any', 'all', 'exact'], true)) {
        $conditionMatch = 'any';
    }

    $dateFrom = $dateFromInput !== ''
        ? Carbon::parse($dateFromInput)->startOfDay()
        : now()->startOfMonth();
    $dateTo = $dateToInput !== ''
        ? Carbon::parse($dateToInput)->endOfDay()
        : now()->endOfDay();

    if ($dateFrom->gt($dateTo)) {
        [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
    }

    $query = HealthProfile::query()
        ->with('user')
        ->whereNotNull('clearance_status')
        ->where(function ($builder) use ($dateFrom, $dateTo) {
            $builder->whereBetween('verified_at', [$dateFrom, $dateTo])
                ->orWhere(function ($fallback) use ($dateFrom, $dateTo) {
                    $fallback->whereNull('verified_at')
                        ->whereBetween('created_at', [$dateFrom, $dateTo]);
                });
        });

    if ($courseFilter !== '') {
        $query->where(function ($builder) use ($courseFilter) {
            $builder->where('course_college', 'like', "%{$courseFilter}%")
                ->orWhereHas('user', function ($userQuery) use ($courseFilter) {
                    $userQuery->where('course', 'like', "%{$courseFilter}%");
                });
        });
    }

    if ($statusFilter === 'approved') {
        $query->whereIn('clearance_status', ['Issued', 'Fully Cleared']);
    } elseif ($statusFilter === 'pending') {
        $query->whereNotIn('clearance_status', ['Issued', 'Fully Cleared', 'Rejected']);
    } elseif ($statusFilter === 'rejected') {
        $query->where('clearance_status', 'Rejected');
    }

    $records = $query->orderByDesc(DB::raw('COALESCE(verified_at, created_at)'))->get();

    if ($yearLevelFilter !== '') {
        $records = $records->filter(fn (HealthProfile $record) =>
            $this->normalizeHealthFormsYearLevel((string) optional($record->user)->year) === $yearLevelFilter
        )->values();
    }

    if ($identifierTypeFilter !== '') {
        $records = $records->filter(fn (HealthProfile $record) =>
            $this->healthFormsRecordHasIdentifierType($record, $identifierTypeFilter)
        )->values();
    }

    if ($userTypeFilter !== '') {
        $records = $records->filter(function (HealthProfile $record) use ($userTypeFilter) {
            $role = strtolower($this->healthFormsExportUserType($record));
            return $role === $userTypeFilter || str_contains($role, $userTypeFilter);
        })->values();
    }

    if ($genderFilter !== '') {
        $records = $records->filter(function (HealthProfile $record) use ($genderFilter) {
            $gender = strtolower(trim((string) ($record->sex ?: optional($record->user)->gender)));
            return $gender === $genderFilter || str_contains($gender, $genderFilter);
        })->values();
    }

    if ($conditionFilter === 'yes') {
        $records = $records->filter(fn (HealthProfile $record) => $record->hasMedicalCondition())->values();
    } elseif ($conditionFilter === 'no') {
        $records = $records->filter(fn (HealthProfile $record) => ! $record->hasMedicalCondition())->values();
    }

    if ($bmiCategories->isNotEmpty()) {
        $records = $records->filter(function (HealthProfile $record) use ($bmiCategories) {
            $bmi = $this->healthProfileBmi($record);
            return $bmiCategories->contains($this->healthProfileBmiCategory($bmi));
        })->values();
    }

    if ($conditionKeyword !== '') {
        $terms = collect(preg_split('/[\s,]+/', mb_strtolower($conditionKeyword), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($term) => trim($term))
            ->filter()
            ->values();
        $exactNeedle = mb_strtolower($conditionKeyword);

        $records = $records->filter(function (HealthProfile $record) use ($conditionSource, $conditionMatch, $terms, $exactNeedle) {
            $haystack = mb_strtolower($this->healthProfileConditionText($record, $conditionSource));

            if ($conditionMatch === 'exact') {
                return $haystack === $exactNeedle || str_contains($haystack, $exactNeedle);
            }

            if ($terms->isEmpty()) {
                return true;
            }

            if ($conditionMatch === 'all') {
                return $terms->every(fn ($term) => str_contains($haystack, $term));
            }

            return $terms->contains(fn ($term) => str_contains($haystack, $term));
        })->values();
    }

    $records = $this->sortHealthFormsExportRecords($records, $sortMode);

    \App\Support\ReportExportProgress::report(30, 'Preparing spreadsheet');

    if ($request->boolean('course_sheets')) {
        return $this->exportHealthFormsCourseSheets($records, $dateFrom, $dateTo, $sortMode);
    }

    if (strtolower(trim((string) $request->query('output', 'csv'))) === 'xlsx') {
        return $this->streamHealthFormsXlsx($records, $dateFrom, $dateTo);
    }

    $filename = 'health-forms-' . $dateFrom->format('Ymd') . '-' . $dateTo->format('Ymd') . '-' . now()->format('His') . '.csv';

    return response()->streamDownload(function () use ($records) {
        echo "\xEF\xBB\xBF";
        $output = fopen('php://output', 'w');

        fputcsv($output, [
            'Reference Number',
            'Full Name',
            'Course',
            'Gender',
            'Status',
            'Medical Condition',
            'BMI',
            'BMI Category',
            'Condition Details',
            'Approval Date and Time',
        ]);

        foreach ($records as $record) {
            $status = match (true) {
                in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true) => 'Approved',
                $record->clearance_status === 'Rejected' => 'Rejected',
                default => 'Pending',
            };

            fputcsv($output, [
                $record->reference_number ?: $record->student_number ?: optional($record->user)->student_number ?: 'N/A',
                $this->formatHealthFormsPatientReportName($record->user),
                $record->course_college ?: optional($record->user)->course ?: 'N/A',
                $record->sex ?: optional($record->user)->gender ?: 'N/A',
                $status,
                $record->hasMedicalCondition() ? 'Yes' : 'No',
                ($bmi = $this->healthProfileBmi($record)) !== null ? number_format($bmi, 1) : 'N/A',
                $this->healthProfileBmiCategoryLabel($bmi ?? null),
                app(\App\Services\HealthFormReportFindings::class)->text($record),
                $record->verified_at ? Carbon::parse($record->verified_at)->format('M d, Y g:i A') : 'N/A',
            ]);
        }

        fclose($output);
    }, $filename, [
        'Content-Type' => 'text/csv; charset=UTF-8',
        'Cache-Control' => 'no-store, no-cache, must-revalidate',
    ]);
}

public function healthFormsPdfRows(Collection $records): Collection
{
    $formatDose = function (array $dose, string $label): ?string {
        $brand = trim((string) ($dose['brand'] ?? ''));
        $dateValue = trim((string) ($dose['date'] ?? ''));

        if ($brand === '' && $dateValue === '') {
            return null;
        }

        $date = $dateValue;
        if ($dateValue !== '') {
            try {
                $date = Carbon::parse($dateValue)->format('m/d/Y');
            } catch (\Throwable $exception) {
                $date = $dateValue;
            }
        }

        $details = trim(implode(' - ', array_filter([$brand, $date])));

        return $label . ($details !== '' ? ': ' . $details : '');
    };

    return $records->map(function (HealthProfile $record) use ($formatDose) {
        $user = $record->user;
        $vaccineHistory = is_array($record->vaccine_history) ? $record->vaccine_history : [];
        $firstDose = $formatDose((array) ($vaccineHistory['first_dose'] ?? []), '1st Dose');
        $secondDose = $formatDose((array) ($vaccineHistory['second_dose'] ?? []), '2nd Dose');
        $isVaccinated = strtolower(trim((string) $record->covid_vaccinated)) === 'yes';
        $guardian = trim((string) $record->guardian_name);
        $guardianContact = trim((string) $record->cellphone);
        $guardianDetails = trim(implode(' - ', array_filter([$guardian, $guardianContact])));

        return [
            'name' => $this->formatHealthFormsPatientReportName($user),
            'address' => trim((string) $record->home_address) ?: 'N/A',
            'contact' => trim((string) optional($user)->contact_no) ?: (trim((string) $record->landline) ?: 'N/A'),
            'guardian' => $guardianDetails !== '' ? $guardianDetails : 'N/A',
            'vaccination_status' => $isVaccinated ? ($firstDose && $secondDose ? 'FV' : 'Vaccinated') : (trim((string) $record->covid_vaccinated) ?: 'N/A'),
            'vaccination_doses' => collect([$firstDose, $secondDose])->filter()->values()->all(),
            'illness' => app(\App\Services\HealthFormReportFindings::class)->text($record),
            'living_with' => 'N/A',
        ];
    })->values();

}

// Legacy one-shot renderer retained only for the synthetic regression benchmark, not HTTP exports.
private function streamHealthFormsPdf(Collection $records, Carbon $dateFrom, Carbon $dateTo, string $courseFilter)
{
    $pdfRows = $this->healthFormsPdfRows($records);
    $courseNames = $records
        ->map(fn (HealthProfile $record) => trim((string) ($record->course_college ?: optional($record->user)->course)))
        ->filter()
        ->unique()
        ->values();
    $reportCourse = trim($courseFilter) !== ''
        ? $courseFilter
        : ($courseNames->count() === 1 ? (string) $courseNames->first() : 'All Courses');

    $schoolYears = $records
        ->pluck('school_year')
        ->map(fn ($value) => trim((string) $value))
        ->filter()
        ->unique()
        ->values();
    $schoolYear = $schoolYears->count() === 1
        ? (string) $schoolYears->first()
        : $dateFrom->format('Y') . ($dateFrom->year !== $dateTo->year ? '-' . $dateTo->format('Y') : '');

    $yearSections = $records
        ->map(function (HealthProfile $record) {
            $year = trim((string) optional($record->user)->year);
            $section = trim((string) optional($record->user)->section);

            return trim(implode('-', array_filter([$year, $section])));
        })
        ->filter()
        ->unique()
        ->values();
    $reportLevel = $yearSections->count() === 1 ? (string) $yearSections->first() : '';

    $preparedBy = auth('admin')->user() ?? auth()->user();
    if ($preparedBy) {
        $preparedBy->loadMissing('adminProfile');
    }

    $pdf = Pdf::loadView('admin.reports.health-forms-export-pdf', [
        'rows' => $pdfRows,
        'reportCourse' => $reportCourse,
        'reportLevel' => $reportLevel,
        'schoolYear' => $schoolYear,
        'dateFrom' => $dateFrom,
        'dateTo' => $dateTo,
        'generatedAt' => now(),
        'preparedBy' => $preparedBy,
    ])->setPaper('a4', 'portrait');

    $filename = 'health-forms-' . $dateFrom->format('Ymd') . '-' . $dateTo->format('Ymd') . '-' . now()->format('His') . '.pdf';

    return $pdf->stream($filename, [
        'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        'Pragma' => 'no-cache',
        'Expires' => '0',
    ]);
}

private function exportHealthFormsCourseSheets(Collection $records, Carbon $dateFrom, Carbon $dateTo, string $sortMode = 'name_asc')
{
    $applicantRecords = $records
        ->filter(fn (HealthProfile $record) => $this->healthFormsCourseSheetIsApplicant($record))
        ->values();

    $sheets = $applicantRecords
        ->groupBy(fn (HealthProfile $record) => $this->healthFormsCourseSheetCourse($record))
        ->sortKeys()
        ->map(function (Collection $courseRecords) use ($sortMode) {
            return $this->sortHealthFormsExportRecords($courseRecords, $sortMode);
        });

    if ($sheets->isEmpty()) {
        $sheets = collect(['No Applicants' => collect()]);
    }

    $headers = [
        'Reference Number',
        'Full Name',
        'Course',
        'Gender',
        'Status',
        'Medical Condition',
        'BMI',
        'BMI Category',
        'Condition Details',
        'Approval Date and Time',
    ];

    $workbook = $this->healthFormsCourseSheetsXlsx($sheets, $headers);
    $filename = 'health-forms-course-sheets-' . $dateFrom->format('Ymd') . '-' . $dateTo->format('Ymd') . '-' . now()->format('His') . '.xlsx';

    return response($workbook, 200, [
        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        'Cache-Control' => 'no-store, no-cache, must-revalidate',
    ]);
}

private function streamHealthFormsXlsx(Collection $records, Carbon $dateFrom, Carbon $dateTo)
{
    $headers = ['Reference Number', 'Full Name', 'Course', 'Gender', 'Status', 'Medical Condition', 'BMI', 'BMI Category', 'Medical Condition / Findings', 'Approval Date and Time'];
    $bytes = $this->healthFormsCourseSheetsXlsx(collect(['Health Forms' => $records]), $headers);
    $filename = 'health-forms-' . $dateFrom->format('Ymd') . '-' . $dateTo->format('Ymd') . '-' . now()->format('His') . '.xlsx';
    return response($bytes, 200, [
        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        'Cache-Control' => 'no-store, no-cache, must-revalidate',
    ]);
}

private function healthFormsCourseSheetsXlsx(Collection $sheets, array $headers): string
{
    \App\Support\ReportExportProgress::report(35, 'Generating Excel sheets');
    $usedSheetNames = [];
    $files = [];
    $sheetMeta = [];
    $sheetIndex = 1;

    foreach ($sheets as $course => $records) {
        $sheetName = $this->healthFormsCourseSheetName((string) $course, $usedSheetNames);
        $sheetPath = 'xl/worksheets/sheet' . $sheetIndex . '.xml';
        $rows = $records
            ->map(fn (HealthProfile $record) => $this->healthFormsCourseSheetRow($record))
            ->values()
            ->all();

        $files[$sheetPath] = $this->xlsxWorksheetXml($headers, $rows);
        $sheetMeta[] = [
            'name' => $sheetName,
            'sheet_id' => $sheetIndex,
            'rel_id' => 'rId' . $sheetIndex,
            'target' => 'worksheets/sheet' . $sheetIndex . '.xml',
        ];

        $sheetIndex++;
        \App\Support\ReportExportProgress::report(35 + (int) (40 * count($sheetMeta) / max(1, $sheets->count())), 'Generating Excel sheets');
    }

    $files = array_merge([
        '[Content_Types].xml' => $this->xlsxContentTypesXml(count($sheetMeta)),
        '_rels/.rels' => $this->xlsxRootRelationshipsXml(),
        'xl/workbook.xml' => $this->xlsxWorkbookXml($sheetMeta),
        'xl/_rels/workbook.xml.rels' => $this->xlsxWorkbookRelationshipsXml($sheetMeta),
        'xl/styles.xml' => $this->xlsxStylesXml(),
    ], $files);

    \App\Support\ReportExportProgress::report(80, 'Packaging Excel file');
    return $this->buildStoredZip($files);
}

private function xlsxWorksheetXml(array $headers, array $rows): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    $xml .= '<sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane xSplit="2" ySplit="1" topLeftCell="C2" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>';
    $xml .= '<sheetFormatPr defaultRowHeight="24"/><cols>';
    foreach ([23, 34, 42, 12, 15, 20, 12, 18, 55, 27] as $index => $width) {
        $xml .= '<col min="'.($index + 1).'" max="'.($index + 1).'" width="'.$width.'" customWidth="1"/>';
    }
    $xml .= '</cols><sheetData>';
    $xml .= $this->xlsxRowXml(1, $headers, 1);

    foreach ($rows as $index => $row) {
        $xml .= $this->xlsxRowXml($index + 2, $row, 0);
    }

    $xml .= '</sheetData><autoFilter ref="A1:' . $this->xlsxColumnName(max(count($headers), 1)) . max(count($rows) + 1, 1) . '"/>';
    $xml .= '<pageMargins left="0.25" right="0.25" top="0.4" bottom="0.4" header="0.2" footer="0.2"/>';
    $xml .= '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';

    return $xml;
}

private function xlsxRowXml(int $rowNumber, array $values, int $styleIndex = 0): string
{
    $widths = [23, 34, 42, 12, 15, 20, 12, 18, 55, 27];
    $lines = 1;
    foreach (array_values($values) as $index => $value) {
        if ($value instanceof \DateTimeInterface) continue;
        $lines = max($lines, (int) ceil(mb_strlen((string) $value) / max(1, ($widths[$index] ?? 20) - 3)));
    }
    $height = $rowNumber === 1 ? 34 : max(24, min(409, $lines * 15 + 8));
    $xml = '<row r="' . $rowNumber . '" ht="'.$height.'" customHeight="1">';

    foreach (array_values($values) as $columnIndex => $value) {
        $cellRef = $this->xlsxColumnName($columnIndex + 1) . $rowNumber;
        if ($rowNumber > 1 && $value instanceof \DateTimeInterface) {
            $serial = Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')->diffInSeconds(Carbon::parse($value->format('Y-m-d H:i:s'), 'UTC'), false) / 86400;
            $xml .= '<c r="'.$cellRef.'" s="3" t="n"><v>'.number_format($serial, 10, '.', '').'</v></c>';
            continue;
        }
        if ($rowNumber > 1 && (is_int($value) || is_float($value))) {
            $xml .= '<c r="'.$cellRef.'" s="2" t="n"><v>'.$value.'</v></c>';
            continue;
        }
        $style = ' s="' . $styleIndex . '"';
        $xml .= '<c r="' . $cellRef . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">'
            . $this->excelXml($value)
            . '</t></is></c>';
    }

    return $xml . '</row>';
}

private function xlsxContentTypesXml(int $sheetCount): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $xml .= '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">';
    $xml .= '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>';
    $xml .= '<Default Extension="xml" ContentType="application/xml"/>';
    $xml .= '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>';
    $xml .= '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';

    for ($index = 1; $index <= $sheetCount; $index++) {
        $xml .= '<Override PartName="/xl/worksheets/sheet' . $index . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }

    return $xml . '</Types>';
}

private function xlsxRootRelationshipsXml(): string
{
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';
}

private function xlsxWorkbookXml(array $sheetMeta): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $xml .= '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';

    foreach ($sheetMeta as $sheet) {
        $xml .= '<sheet name="' . $this->excelXml($sheet['name']) . '" sheetId="' . (int) $sheet['sheet_id'] . '" r:id="' . $sheet['rel_id'] . '"/>';
    }

    return $xml . '</sheets></workbook>';
}

private function xlsxWorkbookRelationshipsXml(array $sheetMeta): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $xml .= '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

    foreach ($sheetMeta as $sheet) {
        $xml .= '<Relationship Id="' . $sheet['rel_id'] . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="' . $sheet['target'] . '"/>';
    }

    $xml .= '<Relationship Id="rId' . (count($sheetMeta) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

    return $xml . '</Relationships>';
}

private function xlsxStylesXml(): string
{
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="2"><numFmt numFmtId="164" formatCode="0.0"/><numFmt numFmtId="165" formatCode="mmm d, yyyy h:mm AM/PM"/></numFmts>'
        . '<fonts count="2"><font><sz val="11"/><name val="Arial"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Arial"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF70131B"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right" vertical="top"/></xf>'
        . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment vertical="top"/></xf></cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';
}

private function buildStoredZip(array $files): string
{
    $localFiles = '';
    $centralDirectory = '';
    $offset = 0;
    $timestamp = now();
    $dosTime = ((int) $timestamp->format('H') << 11)
        | ((int) $timestamp->format('i') << 5)
        | ((int) floor(((int) $timestamp->format('s')) / 2));
    $dosDate = (((int) $timestamp->format('Y') - 1980) << 9)
        | ((int) $timestamp->format('m') << 5)
        | (int) $timestamp->format('d');

    foreach ($files as $path => $content) {
        $path = str_replace('\\', '/', (string) $path);
        $content = (string) $content;
        $crc = crc32($content);
        $size = strlen($content);
        $pathLength = strlen($path);
        $localHeader = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $dosTime, $dosDate, $crc, $size, $size, $pathLength, 0) . $path;

        $localFiles .= $localHeader . $content;
        $centralDirectory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 0x0314, 20, 0, 0, $dosTime, $dosDate, $crc, $size, $size, $pathLength, 0, 0, 0, 0, 0, $offset) . $path;
        $offset += strlen($localHeader) + $size;
    }

    $centralOffset = strlen($localFiles);
    $centralSize = strlen($centralDirectory);
    $fileCount = count($files);
    $endRecord = pack('VvvvvVVv', 0x06054b50, 0, 0, $fileCount, $fileCount, $centralSize, $centralOffset, 0);

    return $localFiles . $centralDirectory . $endRecord;
}

private function xlsxColumnName(int $index): string
{
    $name = '';

    while ($index > 0) {
        $index--;
        $name = chr(65 + ($index % 26)) . $name;
        $index = intdiv($index, 26);
    }

    return $name;
}

private function healthFormsCourseSheetRow(HealthProfile $record): array
{
    $bmi = $this->healthProfileBmi($record);

    return [
        $record->reference_number ?: $record->student_number ?: optional($record->user)->student_number ?: 'N/A',
        $this->formatHealthFormsPatientReportName($record->user),
        $this->healthFormsCourseSheetCourse($record),
        $record->sex ?: optional($record->user)->gender ?: 'N/A',
        $this->healthFormsCourseSheetStatus($record),
        $record->hasMedicalCondition() ? 'Yes' : 'No',
        $bmi !== null ? round($bmi, 1) : 'N/A',
        $this->healthProfileBmiCategoryLabel($bmi),
        app(\App\Services\HealthFormReportFindings::class)->text($record),
        $record->verified_at ? Carbon::parse($record->verified_at) : 'N/A',
    ];
}

private function healthFormsExportUserType(HealthProfile $record): string
{
    $user = $record->user;
    $role = strtolower(trim((string) (optional($user)->user_type ?: optional($user)->user_role ?: optional($user)->idp_role)));
    $profileReference = strtoupper(trim((string) ($record->reference_number ?? '')));
    $userReference = strtoupper(trim((string) (optional($user)->reference_number ?? '')));

    if ($role === 'applicant' || str_contains($role, 'applicant')) {
        return 'Applicant';
    }

    if ($this->healthFormsExportLooksLikeApplicantReference($profileReference)
        || $this->healthFormsExportLooksLikeApplicantReference($userReference)) {
        return 'Applicant';
    }

    if ($role === 'faculty' || str_contains($role, 'faculty')) {
        return 'Faculty';
    }

    if (in_array($role, ['admin', 'superadmin', 'super_admin'], true) || str_contains($role, 'admin')) {
        return 'Admin';
    }

    if ($role === 'dependent' || str_contains($role, 'dependent')) {
        return 'Dependent';
    }

    if ($role === 'student' || str_contains($role, 'student')) {
        return 'Student';
    }

    return $role !== '' ? Str::headline($role) : 'N/A';
}

private function healthFormsExportLooksLikeApplicantReference(string $reference): bool
{
    if ($reference === '') {
        return false;
    }

    if (str_starts_with($reference, 'CLN-') || str_starts_with($reference, 'LOC-') || str_starts_with($reference, 'TEST-LOCAL')) {
        return false;
    }

    return (bool) preg_match('/^\d{4}-\d{4}-\d+$/', $reference);
}

private function healthFormsCourseSheetIsApplicant(HealthProfile $record): bool
{
    $role = strtolower($this->healthFormsExportUserType($record));

    return $role === 'applicant' || str_contains($role, 'applicant');
}

private function healthFormsCourseSheetCourse(HealthProfile $record): string
{
    $course = trim((string) ($record->course_college ?: optional($record->user)->course ?: ''));

    return $course !== '' ? $course : 'No Course';
}

private function healthFormsCourseSheetStatus(HealthProfile $record): string
{
    return match (true) {
        in_array($record->clearance_status, ['Issued', 'Fully Cleared'], true) => 'Approved',
        $record->clearance_status === 'Rejected' => 'Rejected',
        default => 'Pending',
    };
}

private function healthFormsCourseSheetStatusRank(HealthProfile $record): int
{
    return match ($this->healthFormsCourseSheetStatus($record)) {
        'Approved' => 0,
        'Rejected' => 1,
        default => 2,
    };
}

private function sortHealthFormsByPatientLastName(Collection $records): Collection
{
    return $records
        ->sortBy(fn (HealthProfile $record) => $this->healthFormsPatientNameSortKey($record), SORT_NATURAL | SORT_FLAG_CASE)
        ->values();
}

private function sortHealthFormsExportRecords(Collection $records, string $sortMode): Collection
{
    return match ($this->normalizeHealthFormsExportSort($sortMode)) {
        'name_desc' => $records
            ->sortByDesc(fn (HealthProfile $record) => $this->healthFormsPatientNameSortKey($record), SORT_NATURAL | SORT_FLAG_CASE)
            ->values(),
        'date_asc' => $records
            ->sortBy(fn (HealthProfile $record) => $this->healthFormsRecordDateSortKey($record))
            ->values(),
        'date_desc' => $records
            ->sortByDesc(fn (HealthProfile $record) => $this->healthFormsRecordDateSortKey($record))
            ->values(),
        default => $this->sortHealthFormsByPatientLastName($records),
    };
}

private function normalizeHealthFormsExportSort(string $sortMode): string
{
    $sortMode = strtolower(trim($sortMode));

    return in_array($sortMode, ['name_asc', 'name_desc', 'date_desc', 'date_asc'], true)
        ? $sortMode
        : 'name_asc';
}

private function normalizeHealthFormsYearLevel(string $yearLevel): string
{
    return match (strtolower(trim($yearLevel))) {
        '1', '1st', '1st year', 'first', 'first year', 'year 1' => '1st Year',
        '2', '2nd', '2nd year', 'second', 'second year', 'year 2' => '2nd Year',
        '3', '3rd', '3rd year', 'third', 'third year', 'year 3' => '3rd Year',
        '4', '4th', '4th year', 'fourth', 'fourth year', 'year 4' => '4th Year',
        default => '',
    };
}

private function normalizeHealthFormsIdentifierType(string $identifierType): string
{
    $identifierType = strtolower(trim($identifierType));

    return in_array($identifierType, ['reference_number', 'student_number', 'employee_number'], true)
        ? $identifierType
        : '';
}

private function healthFormsRecordHasIdentifierType(HealthProfile $record, string $identifierType): bool
{
    $user = $record->user;
    $identifier = match ($identifierType) {
        'reference_number' => $record->reference_number ?: optional($user)->reference_number,
        'student_number' => $record->student_number ?: optional($user)->student_number,
        'employee_number' => $record->getAttribute('employee_number') ?: optional($user)->employee_number,
        default => null,
    };

    return trim((string) $identifier) !== '';
}

private function healthFormsRecordDateSortKey(HealthProfile $record): int
{
    $attributes = $record->getAttributes();
    $date = $attributes['verified_at'] ?? $attributes['created_at'] ?? null;

    return $date ? Carbon::parse($date)->timestamp : 0;
}

private function formatHealthFormsPatientReportName(?User $user): string
{
    if (!$user) {
        return 'N/A';
    }

    $firstName = trim((string) $user->first_name);
    $middleName = trim((string) $user->middle_name);
    $lastName = trim((string) $user->last_name);

    if ($firstName !== '' || $middleName !== '' || $lastName !== '') {
        $givenNames = trim(implode(' ', array_filter([$firstName, $middleName])));

        return trim(strtoupper($lastName) . ($lastName !== '' && $givenNames !== '' ? ', ' : '') . $givenNames);
    }

    return trim((string) $user->name) ?: 'N/A';
}

private function healthFormsPatientNameSortKey(HealthProfile $record): string
{
    $user = $record->user;
    $firstName = trim((string) optional($user)->first_name);
    $middleName = trim((string) optional($user)->middle_name);
    $lastName = trim((string) optional($user)->last_name);
    $fullName = trim((string) optional($user)->name);

    if ($lastName === '' && $fullName !== '') {
        $nameParts = preg_split('/\s+/', $fullName) ?: [];
        $lastName = trim((string) array_pop($nameParts));

        if ($firstName === '') {
            $firstName = trim(implode(' ', $nameParts));
        }
    }

    $reference = trim((string) ($record->reference_number ?: $record->student_number ?: optional($user)->student_number ?: ''));

    return implode('|', [
        mb_strtolower($lastName !== '' ? $lastName : $fullName),
        mb_strtolower($firstName),
        mb_strtolower($middleName),
        mb_strtolower($fullName),
        mb_strtolower($reference),
        str_pad((string) ($record->id ?? 0), 10, '0', STR_PAD_LEFT),
    ]);
}

private function healthFormsCourseSheetName(string $course, array &$usedSheetNames): string
{
    $name = trim(preg_replace('/[:\\\\\/\?\*\[\]]+/', ' ', $course) ?? '');
    $name = $name !== '' ? $name : 'No Course';
    $name = mb_substr($name, 0, 31);
    $base = $name;
    $counter = 2;

    while (in_array(mb_strtolower($name), $usedSheetNames, true)) {
        $suffix = ' ' . $counter++;
        $name = mb_substr($base, 0, 31 - mb_strlen($suffix)) . $suffix;
    }

    $usedSheetNames[] = mb_strtolower($name);

    return $name;
}

private function excelXml($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

// Para sa Universal Printing System
public function printReport(Request $request)
{
    \App\Support\ReportExportProgress::report(5, 'Reading report records');
    $type = $request->query('type'); // mar, inventory, or appointment
    $output = trim((string) $request->query('output', 'html'));
    $inventoryScope = trim((string) $request->query('inventory_scope', 'all'));
    if (!in_array($inventoryScope, ['all', 'medicines', 'supplies'], true)) {
        $inventoryScope = 'all';
    }
    $monthFilter = $request->input('month', date('Y-m'));
    $year = date('Y', strtotime($monthFilter));
    $month = date('m', strtotime($monthFilter));
    $monthStart = Carbon::parse($monthFilter . '-01')->startOfMonth();
    $monthEnd = (clone $monthStart)->endOfMonth();
    $dateFromInput = trim((string) $request->input('date_from', ''));
    $dateToInput = trim((string) $request->input('date_to', ''));
    $dateFrom = $dateFromInput !== '' ? Carbon::parse($dateFromInput)->startOfDay() : (clone $monthStart);
    $dateTo = $dateToInput !== '' ? Carbon::parse($dateToInput)->endOfDay() : (clone $monthEnd);
    $submissionDate = $this->exportPreviewDate($request->input('submission_date'), now());

    if ($dateFrom->gt($dateTo)) {
        [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
    }

    $title = "";
    $data = [];

    if ($type == 'mar') {
        $title = "MONTHLY ACCOMPLISHMENT REPORT";
        $consultationUserRelations = array_map(
            fn (string $relation) => 'user.' . $relation,
            $this->reportUserProfileRelations()
        );
        $marConsultations = Consultation::query()
            ->with(array_merge(['user'], $consultationUserRelations))
            ->whereBetween('consultation_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->get();
        $consultationsByCondition = $marConsultations->groupBy('medical_condition_id');
        $data = Category::with('medicalConditions')->get();
        $data->each(function (Category $category) use ($consultationsByCondition): void {
            $category->medicalConditions->each(function (MedicalConditions $condition) use ($consultationsByCondition): void {
                $condition->setRelation(
                    'consultations',
                    $consultationsByCondition->get($condition->id, collect())
                );
            });
        });
        $marClearanceTypes = MarClearanceType::withTrashed()
            ->where('is_active', true)
            ->with(['subcategories' => fn ($query) => $query->withTrashed()])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $marClearanceIssuances = app(MarClearanceIssuanceService::class)
            ->issuancesForReportPeriod($dateFrom, $dateTo);
        $marExcusedLetterBreakdown = app(MarClearanceIssuanceService::class)
            ->excusedLetterBreakdown($marClearanceIssuances);
        $gadTables = $this->buildMarGadTables(
            $data,
            $dateFrom,
            $dateTo,
            $marClearanceIssuances,
            $marConsultations
        );
        $marServiceSummary = $this->buildMarServiceSummary($dateFrom, $dateTo, $marConsultations);
    } 
    elseif ($type == 'inventory') {
        $title = match ($inventoryScope) {
            'medicines' => "INVENTORY OF MEDICINES",
            'supplies' => "INVENTORY OF SUPPLIES",
            default => "INVENTORY STOCK REPORT",
        };
        $data = $this->buildInventoryReportData($monthFilter, $inventoryScope);
        $inventoryReportAsOf = $dateTo->copy();
        $inventoryPreparedBy = auth('admin')->user() ?? auth()->user();

        if ($inventoryPreparedBy) {
            $inventoryPreparedBy->loadMissing('adminProfile');
        }
    }
    elseif ($type == 'appointment') {
    $title = "APPOINTMENT SUMMARY REPORT";
    // for date
    $data = \App\Models\Appointment::with(['user', 'consultation.medicalCondition'])
            ->whereBetween('date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->get();
    $appointmentDispensings = \Illuminate\Support\Facades\Schema::hasTable('appointment_inventory_issuances')
        ? \App\Models\AppointmentInventoryIssuance::query()
            ->whereIn('appointment_id', $data->pluck('id'))
            ->orderBy('issued_on')
            ->orderBy('id')
            ->get()
            ->groupBy('appointment_id')
        : collect();
    }
    elseif ($type == 'audit') {
        $title = "AUDIT TRAIL REPORT";
        $data = ActivityLog::query()
            ->whereBetween('created_at', [$dateFrom, $dateTo])
            ->latest()
            ->get();
    }
    elseif ($type == 'health_forms') {
        $title = "ISSUED HEALTH FORMS REPORT";
        $monthStart = Carbon::parse($monthFilter . '-01')->startOfMonth();
        $monthEnd = (clone $monthStart)->endOfMonth();

        $data = HealthProfile::query()
            ->with('user')
            ->where('clearance_status', 'Issued')
            ->where(function ($builder) use ($monthStart, $monthEnd) {
                $builder->whereBetween('verified_at', [$monthStart, $monthEnd])
                    ->orWhere(function ($fallback) use ($monthStart, $monthEnd) {
                        $fallback->whereNull('verified_at')
                            ->whereBetween('created_at', [$monthStart, $monthEnd]);
                    });
            })
            ->get()
            ->groupBy(function (HealthProfile $form) {
                $course = trim((string) ($form->course_college ?: optional($form->user)->course ?: 'Unspecified Course'));
                return $course !== '' ? $course : 'Unspecified Course';
            })
            ->map(function ($forms, $course) {
                $sortedForms = $forms->sortByDesc(function (HealthProfile $form) {
                    return $form->verified_at ?? $form->created_at;
                })->values();

                $withConditionCount = $forms->filter(fn (HealthProfile $form) => $form->hasMedicalCondition())->count();
                $issuedCount = $forms->count();

                return (object) [
                    'course' => $course,
                    'issued_count' => $issuedCount,
                    'with_condition_count' => $withConditionCount,
                    'no_condition_count' => $issuedCount - $withConditionCount,
                    'last_issued_at' => optional($sortedForms->first())->verified_at ?? optional($sortedForms->first())->created_at,
                ];
            })
            ->sortByDesc('issued_count')
            ->values();
    }

    \App\Support\ReportExportProgress::report(35, 'Generating PDF pages');
    if ($output === 'pdf' && class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
        $pdf = Pdf::loadView('admin.reports.print-reports', [
            'data' => $data,
            'appointmentDispensings' => $appointmentDispensings ?? collect(),
            'type' => $type,
            'title' => $title,
            'monthFilter' => $monthFilter,
            'inventoryScope' => $inventoryScope,
            'inventoryReportAsOf' => $inventoryReportAsOf ?? null,
            'inventoryPreparedBy' => $inventoryPreparedBy ?? null,
            'gadTables' => $gadTables ?? [],
            'marClearanceTypes' => $marClearanceTypes ?? collect(),
            'marClearanceIssuances' => $marClearanceIssuances ?? collect(),
            'marExcusedLetterBreakdown' => $marExcusedLetterBreakdown ?? [],
            'marServiceSummary' => $marServiceSummary ?? [],
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'submissionDate' => $submissionDate,
            'isPdf' => true,
        ])->setPaper('a4', 'portrait');

        $fileType = $type === 'inventory' && $inventoryScope !== 'all' ? 'inventory-' . $inventoryScope : ($type !== '' ? $type : 'report');
        $safeMonth = preg_replace('/[^0-9\-]/', '', $monthFilter) ?: now()->format('Y-m');

        return $pdf->stream(
            "{$fileType}-report-{$safeMonth}-" . now()->format('YmdHis') . '.pdf',
            [
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]
        );
    }

    return response()->view('admin.reports.print-reports', [
        'data' => $data,
        'appointmentDispensings' => $appointmentDispensings ?? collect(),
        'type' => $type,
        'title' => $title,
        'monthFilter' => $monthFilter,
        'inventoryScope' => $inventoryScope,
        'inventoryReportAsOf' => $inventoryReportAsOf ?? null,
        'inventoryPreparedBy' => $inventoryPreparedBy ?? null,
        'gadTables' => $gadTables ?? [],
        'marClearanceTypes' => $marClearanceTypes ?? collect(),
        'marClearanceIssuances' => $marClearanceIssuances ?? collect(),
        'marExcusedLetterBreakdown' => $marExcusedLetterBreakdown ?? [],
        'marServiceSummary' => $marServiceSummary ?? [],
        'dateFrom' => $dateFrom,
        'dateTo' => $dateTo,
        'submissionDate' => $submissionDate,
        'isPdf' => false,
        'pdfUnavailable' => $output === 'pdf',
    ])->withHeaders([
        'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        'Pragma' => 'no-cache',
        'Expires' => '0',
    ]);
}
}
