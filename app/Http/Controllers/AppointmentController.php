<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Admin;
use App\Models\AdminHub;
use App\Models\Announcement;
use App\Models\ActivityLog;
use App\Services\AnnouncementContent;
use App\Models\Appointment;
use App\Models\ClinicServiceOption;
use App\Models\Consultation;
use App\Models\ConsultationEvaluation;
use App\Models\DependentsProfile;
use App\Models\GuestProfile;
use App\Models\HealthFormCategory;
use App\Models\HealthFormSubmission;
use App\Models\HealthProfileCorrectionRequest;
use App\Models\HealthProfile;
use App\Models\EmployeeHealthProfile;
use App\Models\Faq;
use App\Models\SystemSetting;
use App\Services\StudentNotificationMailer;
use App\Models\User;
use App\Services\GuisisApiService;
use App\Services\PuptasWebhookService;
use App\Services\ClinicWorkflowService;
use App\Services\EmployeeHealthFormPdfService;
use App\Services\EmployeeHealthFormHistoryService;
use App\Services\HealthFileStorage;
use App\Services\HealthFormPdfSnapshotService;
use App\Services\HealthProfileSnapshotService;
use App\Support\EmployeeNumber;
use App\Support\HealthFormRecoveryInput;
use App\Support\SensitiveLogRedactor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class AppointmentController extends Controller
{
    private function healthFiles(): HealthFileStorage
    {
        return app(HealthFileStorage::class);
    }

    private function promoteDesigneeAdminToStudentGuard(): ?User
    {
        /** @var \App\Models\User|null $studentUser */
        $studentUser = Auth::guard('student')->user();
        if ($studentUser) {
            return $studentUser;
        }

        /** @var \App\Models\User|null $adminUser */
        $adminUser = Auth::guard('admin')->user();
        if (!$adminUser instanceof User || User::normalizeRole((string) ($adminUser->user_role ?? '')) !== User::ROLE_ADMIN) {
            return null;
        }

        $linkedAdminHub = $adminUser->relationLoaded('adminHubProfile')
            ? $adminUser->adminHubProfile
            : $adminUser->adminHubProfile()->first();

        if (!$linkedAdminHub && Schema::hasTable('admin_hub')) {
            $adminUuid = trim((string) ($adminUser->student_id ?? ''));
            $email = trim(strtolower((string) ($adminUser->email ?? '')));
            $linkedAdminHub = AdminHub::query()
                ->where(function ($builder) use ($adminUser, $adminUuid, $email) {
                    if (AdminHub::hasColumn('user_id')) {
                        $builder->orWhere('user_id', $adminUser->id);
                    }
                    if ($adminUuid !== '' && AdminHub::hasColumn('admin_uuid')) {
                        $builder->orWhere('admin_uuid', $adminUuid);
                    }
                    if ($email !== '' && AdminHub::hasColumn('email')) {
                        $builder->orWhereRaw('LOWER(email) = ?', [$email]);
                    }
                })
                ->first();
        }

        $resolvedRole = strtolower(trim((string) ($linkedAdminHub?->role ?? '')));
        $resolvedStatus = strtolower(trim((string) ($linkedAdminHub?->status ?? 'active')));

        if ($resolvedStatus === 'inactive' || !in_array($resolvedRole, ['designee', 'admin_designee'], true)) {
            return null;
        }

        Auth::guard('student')->login($adminUser);
        Auth::shouldUse('student');
        Auth::guard('admin')->logout();

        return $adminUser;
    }

    private function getNotificationReadMap(User $user): array
    {
        $readMap = $user->notification_read_map ?? [];
        return is_array($readMap) ? $readMap : [];
    }

    private function markNotificationAsRead(User $user, string $notificationId): void
    {
        $readMap = $this->getNotificationReadMap($user);
        $readMap[$notificationId] = now()->toIso8601String();
        $user->notification_read_map = $readMap;
        $user->save();
    }

    private function buildNotificationId(string $prefix, array $parts = []): string
    {
        $normalizedParts = array_map(static fn ($value) => trim((string) $value), $parts);
        return $prefix . '-' . substr(sha1(implode('|', $normalizedParts)), 0, 16);
    }

    public function getStudentNotifications(User $user): array
    {
        Appointment::expireOverduePending();

        if ($user->getAttribute('notification_system_enabled') === false) {
            return [];
        }

        $workflow = app(ClinicWorkflowService::class);
        $settings = $workflow->settings();

        $user->loadMissing('healthProfile');

        $appointments = Appointment::where('user_id', $user->id)
            ->orderBy('updated_at', 'desc')
            ->get();

        $notifications = [];
        if (Schema::hasTable('health_profile_correction_requests')) {
            $returnedForms = HealthProfileCorrectionRequest::query()->where('user_id', $user->id)
                ->where('type', HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION)->active()->get();
            foreach ($returnedForms as $returned) {
                if (!data_get($returned->metadata, 'return_for_correction')) continue;
                $formRoute = $returned->employee_health_profile_id ? $user->clinicHealthFormRoute()
                    : ($user->clinicAccountTypeKey() === 'student' ? 'health.form.student'
                        : ($user->applicant_type === 'transferee' ? 'health.form.transferee' : 'health.form'));
                $notifications[] = [
                    'id' => $this->buildNotificationId('returned-health-form', [$returned->id, $returned->updated_at?->timestamp]),
                    'type' => 'warning', 'icon' => '!', 'title' => 'Health Form returned for correction',
                    'message' => 'Edit and resubmit your existing Health Form. Clinic remarks: ' . $returned->admin_note,
                    'time' => $returned->requested_at?->diffForHumans() ?? 'Correction requested',
                    'link' => route($formRoute),
                ];
            }
        }
        foreach ($appointments as $appt) {
            $timeAgo = $appt->updated_at ? $appt->updated_at->diffForHumans() : 'Just now';
            $dateStr = $appt->date ? date('M d', strtotime($appt->date)) : 'N/A';

            if ($appt->status === 'Approved') {
                $notifications[] = [
                    'id' => $this->buildNotificationId('appointment-approved', [$appt->id, $appt->status, optional($appt->updated_at)->timestamp]),
                    'type' => 'success',
                    'icon' => 'OK',
                    'message' => 'Your appointment has been approved.',
                    'time' => $timeAgo,
                    'link' => url('/student/history'),
                ];
            } elseif ($appt->status === 'Rejected') {
                $notifications[] = [
                    'id' => $this->buildNotificationId('appointment-rejected', [$appt->id, $appt->status, optional($appt->updated_at)->timestamp]),
                    'type' => 'danger',
                    'icon' => 'X',
                    'message' => 'Your appointment request was not approved.',
                    'time' => $timeAgo,
                    'link' => url('/student/history'),
                ];
            } elseif ($appt->status === 'Cancelled') {
                $cancelledForClosure = str_contains((string) $appt->remarks, '[Clinic Closure]');
                $notifications[] = [
                    'id' => $this->buildNotificationId('appointment-cancelled', [$appt->id, $appt->status, optional($appt->updated_at)->timestamp]),
                    'type' => 'danger',
                    'icon' => 'X',
                    'message' => $cancelledForClosure
                        ? "Your {$appt->service} on {$dateStr} was cancelled because the clinic is unavailable during that schedule. Please book a new appointment after reopening."
                        : "Your {$appt->service} on {$dateStr} was cancelled.",
                    'time' => $timeAgo,
                    'link' => $cancelledForClosure ? url('/student/booking') : url('/student/history'),
                ];
            } elseif ($appt->status === 'Expired') {
                $timeLabel = $appt->time ? date('g:i A', strtotime((string) $appt->time)) : 'N/A';
                $notifications[] = [
                    'id' => $this->buildNotificationId('appointment-expired', [$appt->id, $appt->status, optional($appt->updated_at)->timestamp]),
                    'type' => 'warning',
                    'icon' => '!',
                    'message' => "Your {$appt->service} on {$dateStr} at {$timeLabel} expired because it was not approved in time. Tap to book again.",
                    'time' => $timeAgo,
                    'link' => url('/student/booking'),
                ];
            }

            $reminderHours = (int) ($settings->appointment_reminder_hours ?? 0);
            if ($appt->isReminderDue($reminderHours)) {
                $appointmentAt = Carbon::parse($appt->date . ' ' . $appt->time);
                $notifications[] = [
                    'id' => $this->buildNotificationId('appointment-reminder', [$appt->id, $reminderHours, $appt->date, $appt->time]),
                    'type' => 'info',
                    'icon' => '!',
                    'message' => "Reminder: Your {$appt->service} appointment is on {$dateStr} at " . Carbon::parse($appt->time)->format('g:i A') . '.',
                    'time' => $appointmentAt->format('M j, g:i A'),
                    'link' => url('/student/history'),
                ];
            }
        }

        if (Schema::hasTable('eval_form')) {
            $evaluations = ConsultationEvaluation::query()
                ->where('user_id', $user->id)
                ->whereIn('status', ['sent', 'submitted'])
                ->with('consultation')
                ->latest('updated_at')
                ->get();

            foreach ($evaluations as $evaluation) {
                $isSubmitted = $evaluation->status === 'submitted' && $evaluation->submitted_at;
                $consultationDate = optional($evaluation->consultation?->consultation_date)->format('M d');
                $notifications[] = [
                    'id' => $this->buildNotificationId('consultation-evaluation', [
                        $evaluation->id,
                        $evaluation->status,
                        optional($evaluation->updated_at)->timestamp,
                    ]),
                    'type' => $isSubmitted ? 'success' : 'info',
                    'icon' => $isSubmitted ? 'OK' : '!',
                    '_evaluation_status' => $evaluation->status,
                    'message' => $isSubmitted
                        ? 'Thank you for submitting your service evaluation.'
                        : 'The clinic invited you to evaluate your recent ' . strtolower($evaluation->serviceLabel())
                            . ($consultationDate ? " ({$consultationDate})." : '.'),
                    'time' => $isSubmitted
                        ? ($evaluation->submitted_at?->diffForHumans() ?? 'Evaluation submitted')
                        : ($evaluation->sent_at?->diffForHumans() ?? 'New service evaluation'),
                    'link' => route('student.evaluation.show', ['evaluation' => $evaluation->id]),
                ];
            }
        }

        $healthProfile = $user->healthProfile;
        $healthProfileStatus = optional($healthProfile)->clearance_status;
        $puptasSyncStatus = optional($healthProfile)->puptas_sync_status;
        $pulloutStatus = optional($healthProfile)->pullout_status;
        $isHealthProfileIssued = in_array($healthProfileStatus, ['Issued', 'Fully Cleared'], true);
        $isHealthProfileResubmission = $healthProfileStatus === 'Pending Resubmission';
        $needsHealthFormCorrection = $this->healthProfileNeedsFormCorrection($healthProfile);

        if ($healthProfile) {
            $pulloutNotification = match ($pulloutStatus) {
                HealthProfile::PULLOUT_PENDING => [
                    'type' => 'warning',
                    'icon' => '!',
                    'message' => 'Your approved health record has a pending manual pullout request. Your health information and files remain preserved while the clinic reviews it.',
                    'time' => $healthProfile->pullout_requested_at?->diffForHumans() ?? 'Pullout pending',
                ],
                HealthProfile::PULLOUT_COMPLETED => [
                    'type' => 'warning',
                    'icon' => '!',
                    'message' => 'Your health record was marked as pulled out. Your health information and submitted files remain archived by the clinic.',
                    'time' => $healthProfile->pullout_completed_at?->diffForHumans() ?? 'Pulled out',
                ],
                HealthProfile::PULLOUT_RESTORED => [
                    'type' => 'success',
                    'icon' => 'OK',
                    'message' => 'Your pulled-out health record was restored to active access. Your original clearance and medical information were preserved.',
                    'time' => $healthProfile->pullout_restored_at?->diffForHumans() ?? 'Health record restored',
                ],
                default => null,
            };

            $notifications[] = [
                'id' => $this->buildNotificationId(
                    $pulloutNotification ? 'health-record-pullout' : ($needsHealthFormCorrection ? 'health-form-correction' : 'health-record'),
                    [
                        $healthProfile->id,
                        $healthProfileStatus,
                        $pulloutStatus,
                        optional($healthProfile->resubmission_requested_at)->timestamp,
                        optional($healthProfile->pullout_requested_at)->timestamp,
                        optional($healthProfile->pullout_completed_at)->timestamp,
                        optional($healthProfile->pullout_restored_at)->timestamp,
                        optional($healthProfile->updated_at)->timestamp,
                    ]
                ),
                'type' => $pulloutNotification['type'] ?? ($needsHealthFormCorrection ? 'warning' : ($isHealthProfileIssued ? 'success' : 'warning')),
                'icon' => $pulloutNotification['icon'] ?? ($needsHealthFormCorrection ? '!' : ($isHealthProfileIssued ? 'OK' : '...')),
                'message' => $pulloutNotification['message'] ?? ($needsHealthFormCorrection
                    ? 'The clinic requested corrections to your Health Information Form. You may now edit and resubmit it.'
                    : ($isHealthProfileIssued
                    ? 'Your health profile has been approved by the clinic.'
                    : ($isHealthProfileResubmission
                        ? 'The clinic requested replacement files for your health profile.'
                        : 'Your health profile was submitted and is awaiting medical review.'))),
                '_health_status' => $pulloutNotification
                    ? match ($pulloutStatus) {
                        HealthProfile::PULLOUT_PENDING => 'pullout_pending',
                        HealthProfile::PULLOUT_COMPLETED => 'pulled_out',
                        HealthProfile::PULLOUT_RESTORED => 'restored',
                        default => 'under_review',
                    }
                    : ($needsHealthFormCorrection
                        ? 'correction_requested'
                        : ($isHealthProfileIssued
                            ? 'approved'
                            : ($isHealthProfileResubmission ? 'documents_requested' : 'under_review'))),
                'time' => $pulloutNotification['time'] ?? ($needsHealthFormCorrection && $healthProfile->resubmission_requested_at
                    ? $healthProfile->resubmission_requested_at->diffForHumans()
                    : (($healthProfile->verified_at ?: $healthProfile->updated_at ?: $healthProfile->created_at)?->diffForHumans() ?? 'Just now')),
                'link' => $needsHealthFormCorrection
                    ? route('health.form')
                    : url('/student/account?view=health-record'),
            ];

            if ($isHealthProfileIssued && $puptasSyncStatus !== null) {
                $notifications[] = [
                    'id' => $this->buildNotificationId('puptas-sync', [$healthProfile->id, $puptasSyncStatus, optional($healthProfile->puptas_synced_at)->timestamp, optional($healthProfile->updated_at)->timestamp]),
                    'type' => $puptasSyncStatus === 'synced' ? 'success' : ($puptasSyncStatus === 'syncing' ? 'info' : 'warning'),
                    'icon' => $puptasSyncStatus === 'synced' ? 'OK' : ($puptasSyncStatus === 'syncing' ? '...' : '!'),
                    'message' => match ($puptasSyncStatus) {
                        'synced' => 'Your approved health clearance was synced to PUPTAS.',
                        'syncing' => 'Your approved health clearance is being prepared for PUPTAS sync.',
                        'missing_reference_number', 'missing_student_number' => 'Your clearance is approved, but PUPTAS sync is waiting for a valid reference number.',
                        'missing_student_id' => 'Your clearance is approved, but PUPTAS sync is waiting for your IdP student ID.',
                        'failed' => 'Your clearance is approved, but the PUPTAS sync still needs attention.',
                        default => 'Your clearance approval is being checked for PUPTAS sync.',
                    },
                    'time' => 'PUPTAS sync status',
                    'link' => url('/student/account?view=health-record'),
                ];
            }
        }

        $pendingHealthFormRequest = HealthFormSubmission::query()
            ->where('user_id', $user->id)
            ->where('status', HealthFormSubmission::STATUS_REQUESTED)
            ->latest('requested_at')
            ->latest('id')
            ->first();

        if ($pendingHealthFormRequest) {
            $notifications[] = [
                'id' => $this->buildNotificationId('new-health-form-request', [
                    $pendingHealthFormRequest->id,
                    optional($pendingHealthFormRequest->requested_at)->timestamp,
                    $pendingHealthFormRequest->category,
                ]),
                'type' => 'info',
                'icon' => '!',
                'message' => 'The clinic requested a new Health Information Form. Sign in to the Student Portal to review it.',
                'time' => $pendingHealthFormRequest->requested_at
                    ? $pendingHealthFormRequest->requested_at->diffForHumans()
                    : 'New health form request',
                'link' => route('health.form.student'),
            ];
        }

        if (Schema::hasTable('announcements')) {
            $activeAnnouncements = Announcement::query()
                ->where('status', Announcement::STATUS_ACTIVE)
                ->when(
                    Schema::hasColumn('announcements', 'show_in_portal'),
                    function ($query): void {
                        $query->where(function ($visibility): void {
                            $visibility->where('show_in_portal', true);

                            if (Schema::hasColumn('announcements', 'show_on_landing')) {
                                $visibility->orWhere('show_on_landing', true);
                            }
                        });
                    }
                )
                ->whereIn('target_audience', ['all', 'student', 'students'])
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhereDate('expires_at', '>=', now(config('app.timezone'))->toDateString());
                })
                ->latest()
                ->take(8)
                ->get();

            foreach ($activeAnnouncements as $announcement) {
                $announcementMessage = AnnouncementContent::toPlainText($announcement->message);
                $notifications[] = [
                    'id' => $this->buildNotificationId('announcement', [
                        $announcement->id,
                        optional($announcement->updated_at)->timestamp,
                    ]),
                    'type' => strtolower((string) $announcement->priority) === 'urgent' ? 'danger' : 'info',
                    'icon' => '!',
                    'announcement_id' => $announcement->id,
                    'title' => trim((string) $announcement->title) ?: 'Clinic Announcement',
                    'message' => $announcementMessage !== '' ? $announcementMessage : 'A new clinic announcement is available.',
                    'message_html' => AnnouncementContent::toHtml($announcement->message),
                    'image_urls' => $announcement->image_urls,
                    'time' => $announcement->created_at
                        ? $announcement->created_at->diffForHumans()
                        : 'Clinic announcement',
                    'link' => url('/student/home') . '?announcement=' . $announcement->id . '#announcements',
                ];
            }
        }

        $closure = $workflow->activeClosure();
        if ($closure) {
            $notifications[] = [
                'id' => $this->buildNotificationId('clinic-closure', [
                    $closure['reason'],
                    optional($closure['updated_at'])->timestamp,
                    optional($closure['ends_at'])->timestamp,
                ]),
                'type' => 'warning',
                'icon' => '!',
                'message' => $closure['reason'] . ': ' . $closure['message'],
                'time' => $closure['ends_at']
                    ? 'Expected reopening ' . $closure['ends_at']->format('M d, g:i A')
                    : 'Clinic advisory',
                'link' => url('/student/booking'),
            ];
        }

        $readMap = $this->getNotificationReadMap($user);

        return array_map(function (array $notification) use ($readMap) {
            $notification['is_unread'] = !isset($readMap[$notification['id']]);
            return $this->decorateStudentNotification($notification);
        }, $notifications);
    }

    private function decorateStudentNotification(array $notification): array
    {
        $id = strtolower((string) ($notification['id'] ?? ''));
        $healthStatus = (string) ($notification['_health_status'] ?? '');
        $evaluationStatus = (string) ($notification['_evaluation_status'] ?? '');
        unset($notification['_health_status']);
        unset($notification['_evaluation_status']);

        $category = match (true) {
            str_starts_with($id, 'appointment-') => 'appointments',
            str_starts_with($id, 'health-'),
            str_starts_with($id, 'new-health-'),
            str_starts_with($id, 'puptas-') => 'health-records',
            str_starts_with($id, 'announcement-'),
            str_starts_with($id, 'clinic-closure-') => 'announcements',
            default => 'system',
        };

        $notification['category'] = $category;
        $notification['category_label'] = match ($category) {
            'appointments' => 'Appointment',
            'health-records' => 'Health Record',
            'announcements' => 'Announcement',
            default => 'System',
        };
        $notification['letter_icon'] = match ($category) {
            'appointments' => 'AP',
            'health-records' => 'HR',
            'announcements' => 'AN',
            default => 'SY',
        };

        $derivedTitle = match (true) {
            str_starts_with($id, 'appointment-rejected-') => 'Appointment Rejected',
            str_starts_with($id, 'appointment-approved-') => 'Appointment Approved',
            str_starts_with($id, 'appointment-cancelled-') => 'Appointment Cancelled',
            str_starts_with($id, 'appointment-expired-') => 'Appointment Expired',
            str_starts_with($id, 'appointment-feedback-') => 'Consultation Completed',
            str_starts_with($id, 'appointment-reminder-') => 'Appointment Reminder',
            str_starts_with($id, 'health-form-correction-') => 'Health Form Correction Requested',
            str_starts_with($id, 'new-health-form-request-') => 'New Health Form Requested',
            str_starts_with($id, 'health-record-') => 'Health Record Status Updated',
            str_starts_with($id, 'puptas-sync-') => 'Health Record Sync Updated',
            str_starts_with($id, 'clinic-closure-') => 'Clinic Advisory',
            str_starts_with($id, 'announcement-') => 'Clinic Announcement',
            default => 'Clinic Update',
        };

        $isConsultationEvaluation = str_starts_with($id, 'consultation-evaluation-');
        $appointmentCopy = match (true) {
            str_starts_with($id, 'appointment-approved-') => ['Appointment Approved', 'Your appointment has been approved.'],
            str_starts_with($id, 'appointment-rejected-') => ['Appointment Rejected', 'Your appointment request was not approved.'],
            str_starts_with($id, 'appointment-cancelled-') => ['Appointment Cancelled', 'Your appointment was cancelled.'],
            str_starts_with($id, 'appointment-expired-') => ['Appointment Request Expired', 'Your appointment request expired before approval.'],
            str_starts_with($id, 'appointment-reminder-') => ['Appointment Reminder', 'You have an upcoming appointment.'],
            default => ['Appointment Update', 'Your appointment status has changed.'],
        };
        $healthCopy = match (true) {
            str_starts_with($id, 'health-form-correction-') => ['Health Form Changes Requested', 'The clinic requested updates to your Health Form.'],
            str_starts_with($id, 'new-health-form-request-') => ['New Health Form Requested', 'The clinic requested a new Health Form.'],
            $healthStatus === 'approved' => ['Health Form Approved', 'Your Health Form has been approved.'],
            $healthStatus === 'correction_requested' => ['Health Form Changes Requested', 'The clinic requested updates to your Health Form.'],
            $healthStatus === 'documents_requested' => ['Health Form Documents Requested', 'The clinic requested replacement documents for your Health Form.'],
            $healthStatus === 'pullout_pending' => ['Health Record Request Pending', 'The clinic is reviewing a request about your Health Record.'],
            $healthStatus === 'pulled_out' => ['Health Record Archived', 'Your Health Record was archived by the clinic.'],
            $healthStatus === 'restored' => ['Health Record Restored', 'Your Health Record has been restored.'],
            $healthStatus === 'under_review' => ['Health Form Under Review', 'Your Health Form is awaiting clinic review.'],
            default => ['Health Record Update', 'Your Health Record has a status update. Open your account to review it.'],
        };
        $evaluationCopy = $evaluationStatus === 'submitted'
            ? ['Survey Submitted', 'Thank you for completing your clinic survey.']
            : ['Clinic Survey', 'Please complete your clinic visit survey.'];
        $privacySafeTitle = $category === 'appointments'
            ? $appointmentCopy[0]
            : ($category === 'health-records' ? $healthCopy[0] : ($isConsultationEvaluation ? $evaluationCopy[0] : null));
        $privacySafeMessage = $category === 'appointments'
            ? $appointmentCopy[1]
            : ($category === 'health-records' ? $healthCopy[1] : ($isConsultationEvaluation ? $evaluationCopy[1] : null));

        $notification['title'] = $privacySafeTitle
            ?? (trim((string) ($notification['title'] ?? '')) ?: $derivedTitle);
        if ($privacySafeMessage !== null) {
            $notification['message'] = $privacySafeMessage;
        }

        $notification['action_label'] = match (true) {
            str_starts_with($id, 'appointment-expired-') => 'Book Again',
            $isConsultationEvaluation && $evaluationStatus !== 'submitted' => 'Take Survey',
            $isConsultationEvaluation => 'View Survey',
            $category === 'appointments' => 'View Appointment',
            $category === 'health-records' => 'View Health Record',
            str_starts_with($id, 'appointment-feedback-') => 'Open Feedback',
            str_starts_with($id, 'health-form-correction-'),
            str_starts_with($id, 'new-health-form-request-') => 'Review Form',
            str_starts_with($id, 'health-record-'),
            str_starts_with($id, 'puptas-sync-') => 'View Record',
            str_starts_with($id, 'announcement-'),
            str_starts_with($id, 'clinic-closure-') => 'View Details',
            default => 'Open',
        };

        return $notification;
    }

    private function fetchPuptasApplicantLookupForUser(User $user): array
    {
        $puptasService = app(PuptasWebhookService::class);
        $lookupResults = [];

        $referenceNumber = trim((string) ($user->reference_number ?? ''));
        if (
            $referenceNumber !== ''
            && !$this->looksLikeIdpIdentifier($referenceNumber, $user)
            && !$this->isClinicReference($referenceNumber)
        ) {
            $lookup = $puptasService->fetchApplicantByReferenceNumberDetailed($referenceNumber);
            Log::info('PUPTAS applicant reference lookup finished.', [
                'user_id' => $user->id,
                'lookup_type' => 'reference',
                'outcome' => $lookup['outcome'] ?? null,
                'status' => $lookup['status'] ?? null,
                'attempts' => $lookup['attempts'] ?? null,
                'message_present' => trim((string) ($lookup['message'] ?? '')) !== '',
                'has_data' => is_array($lookup['data'] ?? null),
                'has_reference_number' => trim((string) data_get($lookup, 'data.reference_number', data_get($lookup, 'data.user.reference_number', ''))) !== '',
            ]);
            $lookupResults[] = $lookup;
            if (($lookup['outcome'] ?? '') === 'found' && is_array($lookup['data'] ?? null)) {
                return $lookup;
            }
        }

        $idpUserId = trim((string) ($user->student_id ?? ''));
        if ($idpUserId !== '') {
            $lookup = $puptasService->fetchApplicantByIdpUserIdDetailed($idpUserId);
            Log::info('PUPTAS applicant IDP lookup finished.', [
                'user_id' => $user->id,
                'lookup_type' => 'idp',
                'outcome' => $lookup['outcome'] ?? null,
                'status' => $lookup['status'] ?? null,
                'attempts' => $lookup['attempts'] ?? null,
                'message_present' => trim((string) ($lookup['message'] ?? '')) !== '',
                'has_data' => is_array($lookup['data'] ?? null),
                'has_reference_number' => trim((string) data_get($lookup, 'data.reference_number', data_get($lookup, 'data.user.reference_number', ''))) !== '',
            ]);
            $lookupResults[] = $lookup;
            if (($lookup['outcome'] ?? '') === 'found' && is_array($lookup['data'] ?? null)) {
                return $lookup;
            }
        }

        $unavailable = collect($lookupResults)->first(
            fn ($lookup) => ($lookup['outcome'] ?? '') === 'unavailable'
        );
        if (is_array($unavailable)) {
            return $unavailable;
        }

        $notFound = collect($lookupResults)->first(
            fn ($lookup) => ($lookup['outcome'] ?? '') === 'not_found'
        );
        if (is_array($notFound)) {
            return $notFound;
        }

        return [
            'success' => false,
            'outcome' => 'not_found',
            'status' => null,
            'message' => 'No PUPTAS applicant identifiers are available for this account.',
            'data' => null,
            'attempts' => 0,
        ];
    }

    private function fetchPuptasApplicantForUser(User $user): ?array
    {
        $lookup = $this->fetchPuptasApplicantLookupForUser($user);

        return ($lookup['outcome'] ?? '') === 'found' && is_array($lookup['data'] ?? null)
            ? $lookup['data']
            : null;
    }

    private function isClinicReference(?string $referenceNumber): bool
    {
        // Legacy CLN values are recognized only to keep them out of official-ID flows.
        return str_starts_with(strtoupper(trim((string) $referenceNumber)), 'CLN');
    }

    private function looksLikeReferenceIdentifier(?string $value): bool
    {
        $value = strtoupper(trim((string) $value));

        return $value === ''
            || str_starts_with($value, 'CLN')
            || str_starts_with($value, 'TEST-')
            || str_starts_with($value, 'TESTLOCAL')
            || str_starts_with($value, 'LOC-')
            || (bool) preg_match('/^\d{4}-\d{4}-\d{4}/', $value)
            || (bool) preg_match('/^\d{4}-[A-Z]+-\d+/', $value);
    }

    private function shouldGenerateStudentDeclarationTemplate(?HealthProfile $healthProfile, ?string $category = null, ?string $referenceNumber = null): bool
    {
        $category = strtolower(trim((string) ($category ?? $healthProfile?->health_form_category ?? '')));
        if ($category === '' || $category === 'general') {
            return false;
        }

        if (str_contains($category, 'ojt') || str_contains($category, 'on-the-job') || str_contains($category, 'student')) {
            return true;
        }

        $referenceNumber = trim((string) ($referenceNumber ?? $healthProfile?->reference_number ?? ''));

        return $referenceNumber !== ''
            && !$this->looksLikeReferenceIdentifier($referenceNumber)
            && trim((string) ($healthProfile?->student_number ?? '')) !== '';
    }

    private function formatDisplayNameParts(?string $firstName, ?string $middleName, ?string $lastName, ?string $suffixName = ''): string
    {
        return trim(preg_replace('/\s+/', ' ', implode(' ', array_filter([
            trim((string) $firstName),
            $this->normalizeOptionalNamePart($middleName) ?? '',
            trim((string) $lastName),
            $this->normalizeOptionalNamePart($suffixName) ?? '',
        ])))) ?: '';
    }

    private function normalizeOptionalNamePart($value): ?string
    {
        $value = trim((string) $value);

        return $value === '' || in_array(strtoupper($value), ['N/A', 'NA', 'NONE'], true)
            ? null
            : $value;
    }

    private function normalizePuptasApplicantIdentity(?array $applicantData): array
    {
        if (!is_array($applicantData) || empty($applicantData)) {
            return [
                'available' => false,
                'first_name' => '',
                'middle_name' => '',
                'last_name' => '',
                'suffix_name' => '',
                'full_name' => '',
                'reference_number' => '',
                'email' => '',
                'school_year' => '',
            ];
        }

        $firstName = trim((string) (
            data_get($applicantData, 'user.firstname')
            ?: data_get($applicantData, 'user.first_name')
            ?: data_get($applicantData, 'firstname')
            ?: data_get($applicantData, 'first_name')
            ?: data_get($applicantData, 'given_name')
        ));
        $middleName = trim((string) (
            data_get($applicantData, 'user.middlename')
            ?: data_get($applicantData, 'user.middle_name')
            ?: data_get($applicantData, 'middlename')
            ?: data_get($applicantData, 'middle_name')
        ));
        $lastName = trim((string) (
            data_get($applicantData, 'user.lastname')
            ?: data_get($applicantData, 'user.last_name')
            ?: data_get($applicantData, 'lastname')
            ?: data_get($applicantData, 'last_name')
            ?: data_get($applicantData, 'family_name')
            ?: data_get($applicantData, 'surname')
        ));
        $suffixName = trim((string) (
            data_get($applicantData, 'user.suffix_name')
            ?: data_get($applicantData, 'user.suffixName')
            ?: data_get($applicantData, 'user.extension_name')
            ?: data_get($applicantData, 'user.extensionName')
            ?: data_get($applicantData, 'user.suffix')
            ?: data_get($applicantData, 'suffix_name')
            ?: data_get($applicantData, 'suffixName')
            ?: data_get($applicantData, 'extension_name')
            ?: data_get($applicantData, 'extensionName')
            ?: data_get($applicantData, 'suffix')
            ?: data_get($applicantData, 'name_suffix')
        ));
        $referenceNumber = trim((string) (
            data_get($applicantData, 'user.reference_number')
            ?: data_get($applicantData, 'reference_number')
            ?: data_get($applicantData, 'application.reference_number')
            ?: data_get($applicantData, 'admission.reference_number')
        ));
        $email = trim((string) (
            data_get($applicantData, 'user.email')
            ?: data_get($applicantData, 'email')
        ));
        $schoolYear = trim((string) (
            data_get($applicantData, 'user.school_year')
            ?: data_get($applicantData, 'user.schoolyear')
            ?: data_get($applicantData, 'school_year')
            ?: data_get($applicantData, 'schoolyear')
            ?: data_get($applicantData, 'academic_year')
        ));

        return [
            'available' => $firstName !== '' || $lastName !== '' || $referenceNumber !== '',
            'first_name' => $firstName,
            'middle_name' => $middleName,
            'last_name' => $lastName,
            'suffix_name' => $suffixName,
            'full_name' => $this->formatDisplayNameParts($firstName, $middleName, $lastName, $suffixName),
            'reference_number' => $referenceNumber,
            'email' => $email,
            'school_year' => $schoolYear,
        ];
    }

    private function persistPuptasApplicantIdentity(User $user, array $identity): void
    {
        if (empty($identity['available'])) {
            return;
        }

        $firstName = trim((string) ($identity['first_name'] ?? ''));
        $middleName = trim((string) ($identity['middle_name'] ?? ''));
        $lastName = trim((string) ($identity['last_name'] ?? ''));
        $suffixName = trim((string) ($identity['suffix_name'] ?? ''));
        $referenceNumber = trim((string) ($identity['reference_number'] ?? ''));
        $shouldSave = false;

        if ($firstName !== '' && trim((string) $user->first_name) !== $firstName) {
            $user->first_name = $firstName;
            $shouldSave = true;
        }

        // PUPTAS does not always provide a middle-name key. In that case the
        // health form must show N/A instead of reconstructing one from the IDP name.
        $resolvedMiddleName = $middleName !== '' ? $middleName : null;
        if (($user->middle_name ?: null) !== $resolvedMiddleName) {
            $user->middle_name = $resolvedMiddleName;
            $shouldSave = true;
        }

        if ($lastName !== '' && trim((string) $user->last_name) !== $lastName) {
            $user->last_name = $lastName;
            $shouldSave = true;
        }

        if (\Schema::hasColumn('users', 'suffix_name')) {
            $resolvedSuffixName = $suffixName !== '' ? $suffixName : null;
            if (($user->suffix_name ?: null) !== $resolvedSuffixName) {
                $user->suffix_name = $resolvedSuffixName;
                $shouldSave = true;
            }
        }

        if (
            $referenceNumber !== ''
            && !$this->looksLikeIdpIdentifier($referenceNumber, $user)
            && \Schema::hasColumn('users', 'reference_number')
            && trim((string) ($user->reference_number ?? '')) !== $referenceNumber
        ) {
            $user->reference_number = $referenceNumber;
            $shouldSave = true;
        }

        if ($shouldSave) {
            $user->save();
        }
    }

    private function buildRecentEvaluationCollection(?int $limit = null)
    {
        return app(\App\Services\ClinicReviewService::class)->recent($limit);
    }

    public function home()
    {
        if (
            Schema::hasTable('system_settings')
            && SystemSetting::booleanValue('maintenance_mode_enabled', false)
        ) {
            return redirect()->route('maintenance');
        }

        $this->promoteDesigneeAdminToStudentGuard();
        $recentEvaluations = $this->buildRecentEvaluationCollection(9);
        $clinicHoursStatus = $this->buildClinicHoursStatus();
        $homeAnnouncements = Announcement::query()
            ->where('status', Announcement::STATUS_ACTIVE)
            ->when(
                Schema::hasColumn('announcements', 'show_in_portal'),
                function ($query): void {
                    $query->where(function ($visibility): void {
                        $visibility->where('show_in_portal', true);

                        if (Schema::hasColumn('announcements', 'show_on_landing')) {
                            $visibility->orWhere('show_on_landing', true);
                        }
                    });
                }
            )
            ->whereIn('target_audience', ['all', 'student', 'students'])
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhereDate('expires_at', '>=', now(config('app.timezone'))->toDateString());
            })
            ->latest()
            ->take(15)
            ->get()
            ->map(fn (Announcement $announcement) => [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'message' => AnnouncementContent::toPlainText($announcement->message),
                'message_html' => AnnouncementContent::toHtml($announcement->message),
                'image_urls' => $announcement->image_urls,
                'priority' => strtoupper((string) ($announcement->priority ?: 'Announcement')),
                'date' => $announcement->created_at?->format('M j, Y') ?? now(config('app.timezone'))->format('M j, Y'),
            ])
            ->values();

        return view('student.home', compact('recentEvaluations', 'clinicHoursStatus', 'homeAnnouncements'));
    }

    private function buildClinicHoursStatus(): array
    {
        return app(ClinicWorkflowService::class)->clinicHoursStatus();
    }

    private function looksLikeIdpIdentifier(?string $value, ?User $user = null): bool
    {
        $value = trim((string) $value);
        if ($value === '') {
            return false;
        }

        $userStudentId = trim((string) optional($user)->student_id);
        if ($userStudentId !== '' && strcasecmp($value, $userStudentId) === 0) {
            return true;
        }

        return (bool) preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $value
        );
    }

    private function resolveStudentNumber(User $user, ?HealthProfile $healthProfile = null, ?array $applicantData = null): string
    {
        $candidates = [
            trim((string) data_get($applicantData, 'student_number')),
            trim((string) optional($healthProfile)->student_number),
            trim((string) ($user->student_number ?? '')),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === '' || $this->looksLikeIdpIdentifier($candidate, $user) || $this->looksLikeReferenceIdentifier($candidate)) {
                continue;
            }

            return $candidate;
        }

        return '';
    }

    private function normalizeManualStudentNumber(?string $value): string
    {
        $value = strtoupper(trim((string) $value));
        $value = preg_replace('/[^A-Z0-9\-_]/', '', $value) ?? '';

        return substr($value, 0, 120);
    }

    private function looksLikeStudentNumberValue(?string $value): bool
    {
        return (bool) preg_match(
            '/^\d{4}-\d{5}-[A-Z]{2}-\d+$/i',
            trim((string) $value)
        );
    }

    private function studentNumberBelongsToAnotherUser(User $user, ?string $studentNumber): bool
    {
        $studentNumber = trim((string) $studentNumber);
        if (
            !$this->looksLikeStudentNumberValue($studentNumber)
            || !\Schema::hasColumn('users', 'student_number')
        ) {
            return false;
        }

        return User::query()
            ->where('student_number', $studentNumber)
            ->where($user->getKeyName(), '<>', $user->getKey())
            ->exists();
    }

    private function duplicateStudentNumberMessage(): string
    {
        return 'This Student ID is already linked to another account. Please contact the clinic to verify your record.';
    }

    private function hasAdmissionReferenceIdentity(User $user, ?HealthProfile $healthProfile = null): bool
    {
        foreach ([
            $user->reference_number ?? null,
            optional($healthProfile)->reference_number,
        ] as $referenceNumber) {
            $referenceNumber = trim((string) $referenceNumber);
            if (
                $referenceNumber === ''
                || $this->looksLikeIdpIdentifier($referenceNumber, $user)
                || $this->isClinicReference($referenceNumber)
                || $this->looksLikeStudentNumberValue($referenceNumber)
            ) {
                continue;
            }

            return true;
        }

        return false;
    }

    private function canEnterInitialDirectLadderizedStudentNumber(
        ?User $user,
        ?HealthProfile $healthProfile = null
    ): bool {
        if (!$user instanceof User
            || !$this->isStudentAccount($user)
            || $user->clinicAccountTypeKey() !== 'student'
            || strtolower(trim((string) $user->student_type)) !== 'ladderized'
            || $healthProfile
            || $user->hasExistingClinicHealthRecord()
        ) {
            return false;
        }

        return !$this->hasAdmissionReferenceIdentity($user, $healthProfile);
    }

    private function canUpdateLadderizedStudentNumber(?User $user): bool
    {
        return $user instanceof User
            && Schema::hasColumn('users', 'ladderized_student_number_updated_at')
            && $this->isStudentAccount($user)
            && $user->clinicAccountTypeKey() === 'student'
            && strtolower(trim((string) ($user->student_type ?? ''))) === 'ladderized'
            && blank($user->getAttribute('ladderized_student_number_updated_at'));
    }

    private function wantsManualStudentNumberMode(Request $request): bool
    {
        return trim((string) $request->input('reference_mode_selected')) === 'student_number';
    }

    private function canUseManualStudentNumberMode(
        User $user,
        ?HealthProfile $healthProfile = null,
        ?array $applicantData = null,
        ?string $lookupOutcome = null
    ): bool {
        if ($this->isApplicantAccount($user)) {
            return false;
        }

        if ($this->isStudentAccount($user)) {
            return true;
        }

        if ($lookupOutcome === 'found') {
            return false;
        }

        if (($this->normalizePuptasApplicantIdentity($applicantData)['available'] ?? false) === true) {
            return false;
        }

        $studentNumber = trim((string) (
            optional($healthProfile)->student_number
            ?: ($user->student_number ?? '')
        ));

        foreach ([optional($healthProfile)->reference_number, $user->reference_number ?? null] as $referenceNumber) {
            $referenceNumber = trim((string) $referenceNumber);
            if (
                $referenceNumber !== ''
                && ($studentNumber === '' || strcasecmp($referenceNumber, $studentNumber) !== 0)
                && !$this->looksLikeIdpIdentifier($referenceNumber, $user)
                && !$this->isClinicReference($referenceNumber)
            ) {
                return false;
            }
        }

        return true;
    }

    private function resolveReferenceNumber(User $user, ?HealthProfile $healthProfile = null, ?array $applicantData = null): string
    {
        $candidates = [
            trim((string) data_get($applicantData, 'user.reference_number')),
            trim((string) data_get($applicantData, 'reference_number')),
            trim((string) data_get($applicantData, 'application.reference_number')),
            trim((string) data_get($applicantData, 'admission.reference_number')),
            trim((string) optional($healthProfile)->reference_number),
            trim((string) ($user->reference_number ?? '')),
        ];

        foreach ($candidates as $candidate) {
            if (
                $candidate !== ''
                && !$this->looksLikeIdpIdentifier($candidate, $user)
                && !$this->isClinicReference($candidate)
            ) {
                return $candidate;
            }
        }

        return '';
    }

    private function persistResolvedStudentNumber(
        User $user,
        ?HealthProfile $healthProfile,
        ?string $studentNumber,
        bool $replaceExisting = false
    ): void
    {
        $studentNumber = trim((string) $studentNumber);
        if ($studentNumber === '' || $this->looksLikeIdpIdentifier($studentNumber, $user) || $this->looksLikeReferenceIdentifier($studentNumber)) {
            return;
        }

        if (
            ($replaceExisting || trim((string) $user->student_number) === '')
            && trim((string) $user->student_number) !== $studentNumber
        ) {
            if ($this->studentNumberBelongsToAnotherUser($user, $studentNumber)) {
                throw ValidationException::withMessages([
                    'reference_number' => $this->duplicateStudentNumberMessage(),
                ]);
            }

            $user->student_number = $studentNumber;
            $user->save();
        }

        if (
            $healthProfile
            && ($replaceExisting || trim((string) $healthProfile->student_number) === '')
            && trim((string) $healthProfile->student_number) !== $studentNumber
        ) {
            $healthProfile->student_number = $studentNumber;
            $healthProfile->save();
        }
    }

    private function persistResolvedReferenceNumber(User $user, ?string $referenceNumber, ?HealthProfile $healthProfile = null): void
    {
        $referenceNumber = trim((string) $referenceNumber);
        if (
            $referenceNumber === ''
            || $this->looksLikeIdpIdentifier($referenceNumber, $user)
            || !\Schema::hasColumn('users', 'reference_number')
        ) {
            return;
        }

        $currentUserReference = trim((string) ($user->reference_number ?? ''));
        $userHasAdmissionReference = $currentUserReference !== ''
            && !$this->looksLikeIdpIdentifier($currentUserReference, $user)
            && !$this->isClinicReference($currentUserReference);
        $incomingIsClinicReference = $this->isClinicReference($referenceNumber);

        if (!$userHasAdmissionReference || !$incomingIsClinicReference) {
            if ($currentUserReference !== $referenceNumber) {
                $user->reference_number = $referenceNumber;
                $user->save();
            }
        }

        $currentHealthReference = trim((string) optional($healthProfile)->reference_number);
        $healthProfileHasAdmissionReference = $currentHealthReference !== ''
            && !$this->looksLikeIdpIdentifier($currentHealthReference, $user)
            && !$this->isClinicReference($currentHealthReference);

        if (
            $healthProfile
            && (!$healthProfileHasAdmissionReference || !$incomingIsClinicReference)
            && $currentHealthReference !== $referenceNumber
        ) {
            $healthProfile->reference_number = $referenceNumber;
            $healthProfile->save();
        }
    }

    private function persistResolvedUserProfileFields(User $user, array $prefill): void
    {
        $resolvedStudentNumber = trim((string) ($prefill['student_number'] ?? ''));
        $resolvedGender = trim((string) ($prefill['sex'] ?? ''));

        $shouldSave = false;

        if (
            $resolvedStudentNumber !== ''
            && !$this->looksLikeIdpIdentifier($resolvedStudentNumber, $user)
            && !$this->looksLikeReferenceIdentifier($resolvedStudentNumber)
            && !$this->studentNumberBelongsToAnotherUser($user, $resolvedStudentNumber)
            && trim((string) $user->student_number) === ''
        ) {
            $user->student_number = $resolvedStudentNumber;
            $shouldSave = true;
        }

        if ($resolvedGender !== '' && trim((string) $user->gender) === '') {
            $user->gender = $resolvedGender;
            $shouldSave = true;
        }

        if ($shouldSave) {
            $user->save();
        }
    }

    private function normalizeSexValue(?string $value): string
    {
        $value = strtolower(trim((string) $value));

        return match ($value) {
            'male', 'm', 'man', 'boy', '1' => 'Male',
            'female', 'f', 'woman', 'girl', '2' => 'Female',
            default => '',
        };
    }

    private function sanitizeAcademicCourse(?string $value): string
    {
        $course = trim((string) $value);
        $normalized = strtolower(preg_replace('/\s+/', ' ', $course));
        $roleLabels = [
            'admin', 'admin - designee', 'admin designee', 'designee',
            'admin - clinic staff', 'clinic staff', 'student assistant',
            'faculty', 'faculty / staff', 'faculty/staff', 'guest', 'applicant',
            'regular', 'superadmin', 'super admin',
        ];

        return $course !== '' && !in_array($normalized, $roleLabels, true) ? $course : '';
    }

    private function healthFormCourseOptions(): array
    {
        $courses = \App\Services\StudentHealthFormRequestService::COURSES;

        return collect($courses)
            ->map(fn (string $name, string $code) => [
                'code' => $code,
                'name' => $name,
                'label' => $code . ' - ' . $name,
            ])
            ->values()
            ->all();
    }

    private function healthFormCourseMap(): array
    {
        return collect($this->healthFormCourseOptions())
            ->keyBy('code')
            ->all();
    }

    private function normalizeCourseCode(?string $value): string
    {
        return strtoupper(trim((string) $value));
    }

    private function isHealthCourseApplicable(User $user): bool
    {
        if (($audience = $user->clinicHealthFormAudience()) !== null) {
            return in_array($audience, ['student', 'applicant'], true);
        }
        $idpRole = strtolower(trim((string) ($user->idp_role ?? '')));
        $userType = strtolower(trim((string) ($user->user_type ?? '')));
        $userRole = User::normalizeRole((string) ($user->user_role ?? ''));

        if (in_array($userType, ['faculty', 'guest', 'regular', 'assistant', 'student assistant'], true)) {
            return false;
        }

        if (in_array($idpRole, ['faculty', 'guest', 'admin', 'superadmin', 'super_admin'], true)) {
            return false;
        }

        return in_array($userType, ['student', 'applicant'], true)
            || in_array($idpRole, ['student', 'applicant'], true)
            || ($userType === '' && $userRole === User::ROLE_STUDENT);
    }

    private function isApplicantAccount(User $user): bool
    {
        if (($audience = $user->clinicHealthFormAudience()) !== null) {
            return $audience === 'applicant';
        }
        return strtolower(trim((string) ($user->idp_role ?? ''))) === 'applicant'
            || strtolower(trim((string) ($user->user_type ?? ''))) === 'applicant';
    }

    private function isStudentAccount(User $user): bool
    {
        if (($audience = $user->clinicHealthFormAudience()) !== null) {
            return $audience === 'student';
        }
        if ($this->isApplicantAccount($user)) {
            return false;
        }

        $idpRole = strtolower(trim((string) ($user->idp_role ?? '')));
        $userType = strtolower(trim((string) ($user->user_type ?? '')));
        $userRole = User::normalizeRole((string) ($user->user_role ?? ''));

        return $idpRole === 'student'
            || $userType === 'student'
            || ($userType === '' && $userRole === User::ROLE_STUDENT);
    }

    private function enrolledStudentReferenceNumber(User $user, ?HealthProfile $healthProfile = null, ?array $guisisAccountData = null): string
    {
        if (!$this->isStudentAccount($user)) {
            return '';
        }

        $candidates = [
            trim((string) data_get($guisisAccountData, 'student_number')),
            trim((string) optional($healthProfile)->student_number),
            trim((string) ($user->student_number ?? '')),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === '' || $this->looksLikeIdpIdentifier($candidate, $user) || $this->looksLikeReferenceIdentifier($candidate)) {
                continue;
            }

            return $candidate;
        }

        return '';
    }

    private function findHealthFormCourse(?string $code, ?string $name = null): array
    {
        $map = $this->healthFormCourseMap();
        $normalizedCode = $this->normalizeCourseCode($code);

        if ($normalizedCode !== '' && isset($map[$normalizedCode])) {
            return $map[$normalizedCode];
        }

        $normalizedName = strtolower(preg_replace('/\s+/', ' ', trim((string) $name)));
        if ($normalizedName !== '') {
            foreach ($map as $option) {
                $candidateName = strtolower(preg_replace('/\s+/', ' ', $option['name']));
                $candidateLabel = strtolower(preg_replace('/\s+/', ' ', $option['label']));
                if ($normalizedName === $candidateName || $normalizedName === $candidateLabel) {
                    return $option;
                }
            }
        }

        return ['code' => '', 'name' => '', 'label' => ''];
    }

    private function resolveHealthFormCourse(User $user, ?HealthProfile $healthProfile = null, ?array $applicantData = null, ?Request $request = null): array
    {
        if (!$this->isHealthCourseApplicable($user)) {
            return ['code' => '', 'name' => '', 'label' => ''];
        }

        $requestedCode = $request ? $this->normalizeCourseCode($request->input('course_code')) : '';
        if ($requestedCode !== '') {
            return $this->findHealthFormCourse($requestedCode);
        }

        $existingCode = $this->normalizeCourseCode(optional($healthProfile)->course_code);
        $existingName = $this->sanitizeAcademicCourse(optional($healthProfile)->course_college);
        $existingCourse = $this->findHealthFormCourse($existingCode, $existingName);
        if ($existingCourse['code'] !== '') {
            return $existingCourse;
        }

        $puptasCode = $this->normalizeCourseCode(
            data_get($applicantData, 'program.code')
            ?: data_get($applicantData, 'program_code')
            ?: data_get($applicantData, 'programCode')
            ?: data_get($applicantData, 'course.code')
            ?: data_get($applicantData, 'course_code')
        );
        $puptasName = trim((string) (
            data_get($applicantData, 'program.name')
            ?: data_get($applicantData, 'program_name')
            ?: data_get($applicantData, 'programName')
            ?: data_get($applicantData, 'course.name')
            ?: data_get($applicantData, 'course_name')
            ?: data_get($applicantData, 'program')
            ?: data_get($applicantData, 'course')
        ));

        $puptasCourse = $this->findHealthFormCourse($puptasCode, $puptasName);
        if ($puptasCourse['code'] !== '') {
            return $puptasCourse;
        }

        $userCourse = $this->sanitizeAcademicCourse($user->course ?? null);
        return $this->findHealthFormCourse(null, $userCourse);
    }

    private function isPuptasApplicant(array $applicantData): bool
    {
        if (empty($applicantData)) {
            return false;
        }

        if (is_array(data_get($applicantData, 'application'))) {
            return true;
        }

        if (trim((string) data_get($applicantData, 'medical_process_status')) !== '') {
            return true;
        }

        return trim((string) data_get($applicantData, 'student_number')) === '';
    }

    private function configuredCurrentSchoolYear(): string
    {
        return app(\App\Services\AcademicYearService::class)->label();
    }

    private function resolveSchoolYear(?array $applicantData, User $user): string
    {
        $providedSchoolYear = trim((string) (
            data_get($applicantData, 'user.school_year')
            ?: data_get($applicantData, 'user.schoolyear')
            ?: data_get($applicantData, 'school_year')
            ?: data_get($applicantData, 'schoolyear')
            ?: data_get($applicantData, 'academic_year')
        ));

        if ($providedSchoolYear !== '') {
            return $providedSchoolYear;
        }

        $now = now();
        $calendarYear = (int) $now->format('Y');
        $academicStartMonth = 5;

        $startYear = ((int) $now->format('n')) >= $academicStartMonth
            ? $calendarYear
            : ($calendarYear - 1);

        return $startYear . '-' . ($startYear + 1);
    }

    private function normalizeMeasurement(?string $value, string $unit): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $normalizedUnit = strtolower(trim($unit));
        $normalizedValue = preg_replace('/\s+/', ' ', $value) ?? $value;

        if (!str_contains(strtolower($normalizedValue), $normalizedUnit)) {
            $normalizedValue .= ' ' . $normalizedUnit;
        }

        return $normalizedValue;
    }

    private function extractMeasurementNumber($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (!preg_match('/\d+(?:\.\d+)?/', $value, $matches)) {
            return null;
        }

        $number = $matches[0];
        if (str_contains($number, '.')) {
            $number = rtrim(rtrim($number, '0'), '.');
        }

        return $number === '' ? null : $number;
    }

    private function normalizeDoctorName(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $value = preg_replace('/^(dr\.?\s*)+/i', '', $value) ?? $value;

        return 'Dr. ' . trim($value);
    }

    private function resolveHealthReferenceMode(
        User $user,
        ?Admin $linkedAdminProfile = null,
        ?array $applicantData = null,
        ?string $lookupOutcome = null
    ): string
    {
        $linkedAdminProfile = $linkedAdminProfile ?: $this->resolveLinkedAdminProfile($user);
        if ($this->enrolledStudentReferenceNumber($user) !== '') {
            return 'student_number';
        }

        if (!is_array($applicantData) && $lookupOutcome === null) {
            $lookup = $this->fetchPuptasApplicantLookupForUser($user);
            $applicantData = is_array($lookup['data'] ?? null) ? $lookup['data'] : null;
            $lookupOutcome = (string) ($lookup['outcome'] ?? '');
        }

        $existingReference = trim((string) ($user->reference_number ?? ''));
        if (
            $existingReference !== ''
            && !$this->looksLikeIdpIdentifier($existingReference, $user)
            && !$this->isClinicReference($existingReference)
        ) {
            return 'admission';
        }

        $applicantIdentity = $this->normalizePuptasApplicantIdentity($applicantData);
        $normalizedIdpRole = strtolower(trim((string) ($user->idp_role ?? '')));
        $isApplicantAccount = $this->isApplicantAccount($user);

        if ($isApplicantAccount) {
            return $lookupOutcome === 'unavailable'
                ? 'verification_unavailable'
                : 'admission';
        }

        if ($this->isStudentAccount($user)) {
            return 'student_number';
        }

        if ($lookupOutcome === 'found' || ($applicantIdentity['available'] ?? false) === true) {
            return 'admission';
        }

        if (in_array($normalizedIdpRole, ['student', 'guest', 'faculty', 'admin', 'superadmin', 'super_admin'], true)) {
            return 'clinic';
        }

        $hasLinkedDirectoryProfile = $linkedAdminProfile instanceof Admin;
        $isAdminLikeUser = User::normalizeRole((string) ($user->user_role ?? '')) === User::ROLE_ADMIN
            || User::normalizeRole((string) ($user->user_role ?? '')) === User::ROLE_SUPERADMIN;

        if ($hasLinkedDirectoryProfile || $isAdminLikeUser) {
            return 'clinic';
        }

        return 'guest';
    }

    private function buildHealthFormPrefill(User $user, ?Admin $linkedAdminProfile = null, ?HealthProfile $healthProfile = null): array
    {
        $linkedAdminProfile = $linkedAdminProfile ?: $this->resolveLinkedAdminProfile($user);
        $isTransfereeApplicant = $user->clinicAccountTypeKey() === 'applicant'
            && $user->applicant_type === 'transferee';
        $isInitialDirectLadderizedStudent = $this->canEnterInitialDirectLadderizedStudentNumber($user, $healthProfile);
        $guisisAccountData = $this->isStudentAccount($user) && !$isInitialDirectLadderizedStudent
            ? $this->buildGuisisAccountData($user)
            : ['available' => false];
        $studentNumberReference = $this->enrolledStudentReferenceNumber($user, $healthProfile, $guisisAccountData);
        $storedAdmissionReference = $this->resolveReferenceNumber($user, $healthProfile);
        if ($isTransfereeApplicant) {
            $applicantLookup = [
                'success' => false,
                'outcome' => 'skipped_transferee_sis_reference',
                'status' => null,
                'message' => 'Transferee SIS Reference Number is verified locally.',
                'data' => null,
            ];
            $applicantData = null;
            $lookupOutcome = 'skipped_transferee_sis_reference';
            $referenceMode = 'sis_reference';
        } elseif ($isInitialDirectLadderizedStudent) {
            $applicantLookup = [
                'success' => false,
                'outcome' => 'skipped_direct_student',
                'status' => null,
                'message' => 'Direct Ladderized student setup does not require applicant verification.',
                'data' => null,
            ];
            $applicantData = null;
            $lookupOutcome = 'skipped_direct_student';
            $referenceMode = 'student_number';
        } elseif ($studentNumberReference !== '') {
            $applicantLookup = [
                'success' => false,
                'outcome' => 'skipped_student_number',
                'status' => null,
                'message' => 'Student number from GUISIS is used for enrolled student health profiles.',
                'data' => null,
            ];
            $applicantData = null;
            $lookupOutcome = 'skipped_student_number';
            $referenceMode = 'student_number';
        } elseif ($storedAdmissionReference !== '') {
            // References are persisted only after a confirmed PUPTAS lookup or
            // successful manual verification, so the form can safely reuse it.
            $applicantLookup = [
                'success' => true,
                'outcome' => 'stored_reference',
                'status' => null,
                'message' => 'Previously verified Admission Reference loaded from this account.',
                'data' => null,
            ];
            $applicantData = null;
            $lookupOutcome = 'stored_reference';
            $referenceMode = 'admission';
        } else {
            $applicantLookup = $this->fetchPuptasApplicantLookupForUser($user);
            $applicantData = is_array($applicantLookup['data'] ?? null) ? $applicantLookup['data'] : null;
            $lookupOutcome = (string) ($applicantLookup['outcome'] ?? 'not_found');
            $referenceMode = $this->resolveHealthReferenceMode($user, $linkedAdminProfile, $applicantData, $lookupOutcome);
        }
        $studentNumberConflict = $referenceMode === 'student_number'
            && (!empty($guisisAccountData['student_number_conflict'])
                || $this->studentNumberBelongsToAnotherUser($user, $studentNumberReference));
        $applicantIdentity = $this->normalizePuptasApplicantIdentity($applicantData);
        $manualStudentNumberAllowed = !$isTransfereeApplicant && $this->canUseManualStudentNumberMode(
            $user,
            $healthProfile,
            $applicantData,
            $lookupOutcome
        );
        $this->persistPuptasApplicantIdentity($user, $applicantIdentity);
        $usePuptasApplicantPrefill = $referenceMode === 'admission' && is_array($applicantData) && !empty($applicantData);
        $useGuisisStudentPrefill = $referenceMode === 'student_number' && (bool) ($guisisAccountData['available'] ?? false);

        $calculatedAge = null;
        if (!empty($user->DOB)) {
            try {
                $calculatedAge = \Carbon\Carbon::parse($user->DOB)->age;
            } catch (\Throwable $exception) {
                $calculatedAge = null;
            }
        }

        $resolvedSex = $this->normalizeSexValue(
            $usePuptasApplicantPrefill
                ? (data_get($applicantData, 'sex') ?: optional($healthProfile)->sex)
                : (optional($healthProfile)->sex
                    ?: ($useGuisisStudentPrefill ? data_get($guisisAccountData, 'sex') : null)
                    ?: $user->gender
                    ?: optional($linkedAdminProfile)->gender
                    ?: '')
        );

        $resolvedCivilStatus = trim((string) (optional($healthProfile)->civil_status ?? optional($linkedAdminProfile)->civil_status ?? ''));
        $resolvedCivilStatus = in_array($resolvedCivilStatus, ['Single', 'Married'], true) ? $resolvedCivilStatus : 'Single';

        $birthdayCandidates = [
            optional($healthProfile)->birthday,
            $usePuptasApplicantPrefill ? data_get($applicantData, 'birthday') : null,
            $useGuisisStudentPrefill ? data_get($guisisAccountData, 'birthday') : null,
            $user->DOB,
            optional($linkedAdminProfile)->birthday,
        ];
        $resolvedBirthday = '';
        foreach ($birthdayCandidates as $birthdayCandidate) {
            $birthdayCandidate = trim((string) $birthdayCandidate);
            if ($birthdayCandidate === '') {
                continue;
            }

            try {
                $resolvedBirthday = \Carbon\Carbon::parse($birthdayCandidate)->format('Y-m-d');
                break;
            } catch (\Throwable $exception) {
                $resolvedBirthday = '';
            }
        }

        $resolvedAge = optional($healthProfile)->age ?? $calculatedAge;
        if ($resolvedBirthday !== '') {
            try {
                $resolvedAge = \Carbon\Carbon::parse($resolvedBirthday)->age;
            } catch (\Throwable $exception) {
                // keep existing resolved age
            }
        }

        $resolvedAddress = $usePuptasApplicantPrefill ? trim(implode(', ', array_filter([
            data_get($applicantData, 'street_address'),
            data_get($applicantData, 'barangay'),
            data_get($applicantData, 'city'),
            data_get($applicantData, 'province'),
        ]))) : '';
        if ($resolvedAddress === '' && $useGuisisStudentPrefill) {
            $resolvedAddress = trim((string) data_get($guisisAccountData, 'home_address'));
        }
        $resolvedZipcode = '';
        foreach ([
            optional($healthProfile)->zipcode,
            $usePuptasApplicantPrefill ? data_get($applicantData, 'postal_code') : null,
            $useGuisisStudentPrefill ? data_get($guisisAccountData, 'zipcode') : null,
        ] as $zipcodeCandidate) {
            $zipcodeCandidate = trim((string) $zipcodeCandidate);
            if ($zipcodeCandidate !== '') {
                $resolvedZipcode = $zipcodeCandidate;
                break;
            }
        }
        $resolvedCourse = $this->resolveHealthFormCourse($user, $healthProfile, $applicantData);

        $applicantFirstName = trim((string) $applicantIdentity['first_name']);
        $applicantMiddleName = trim((string) $applicantIdentity['middle_name']);
        $applicantLastName = trim((string) $applicantIdentity['last_name']);
        $applicantSuffixName = trim((string) $applicantIdentity['suffix_name']);
        $applicantStructuredName = trim((string) $applicantIdentity['full_name']);
        $hasOfficialApplicantIdentity = (bool) $applicantIdentity['available'];
        $resolvedReferenceNumber = match ($referenceMode) {
            'admission' => $this->resolveReferenceNumber($user, $healthProfile, $applicantData),
            'student_number' => $studentNumberReference,
            'sis_reference' => strtoupper(trim((string) (
                optional($healthProfile)->sis_reference_number
                ?: $user->sis_reference_number
                ?: ''
            ))),
            'verification_unavailable' => '',
            'clinic' => EmployeeNumber::normalize(
                optional($user->employeeHealthProfile)->employee_number
                ?: $user->employee_number
                ?: optional($linkedAdminProfile)->employee_number
            ) ?? '',
            default => '',
        };

        $configuredSchoolYear = $this->configuredCurrentSchoolYear();

        return [
            'reference_mode' => $referenceMode,
            'manual_student_number_allowed' => $manualStudentNumberAllowed,
            'reference_requires_validation' => $referenceMode === 'admission',
            'reference_label' => $referenceMode === 'admission'
                ? 'Admission Reference Number'
                : ($referenceMode === 'student_number'
                    ? 'Student Number'
                    : ($referenceMode === 'sis_reference'
                        ? 'SIS Reference Number'
                        : ($referenceMode === 'clinic'
                            ? 'Employee Number'
                            : ($referenceMode === 'verification_unavailable' ? 'PUPTAS Verification' : 'Official Identifier')))),
            'step_1_title' => $referenceMode === 'admission'
                ? 'Admission Reference'
                : ($referenceMode === 'student_number'
                    ? 'Student Number'
                    : ($referenceMode === 'sis_reference'
                        ? 'SIS Reference Number'
                        : ($referenceMode === 'clinic'
                            ? 'Employee Number'
                            : ($referenceMode === 'verification_unavailable' ? 'PUPTAS Verification' : 'Official Identifier')))),
            'step_1_description' => match ($referenceMode) {
                'admission' => 'Confirm your admission reference, complete your health information, then upload the required clinic documents.',
                'student_number' => 'Review your official student number, complete your health information, then upload any available clinic documents.',
                'sis_reference' => 'Enter or review your SIS Reference Number, then complete your health information.',
                'verification_unavailable' => 'PUPTAS verification is temporarily unavailable. The form remains locked until the official reference can be verified.',
                'clinic' => 'Review the employee number linked to your account before completing your health information.',
                default => 'Use the official identifier assigned to your account before completing your health information.',
            },
            'puptas_verification_status' => $lookupOutcome,
            'puptas_verification_http_status' => $applicantLookup['status'] ?? null,
            'puptas_verification_message' => trim((string) ($applicantLookup['message'] ?? '')),
            'identity_from_puptas' => $hasOfficialApplicantIdentity,
            'puptas_full_name' => $applicantStructuredName,
            'puptas_first_name' => $applicantFirstName,
            'puptas_middle_name' => $applicantMiddleName,
            'puptas_last_name' => $applicantLastName,
            'puptas_suffix_name' => $applicantSuffixName,
            'full_name' => $applicantStructuredName
                ?: trim((string) (data_get($applicantData, 'full_name') ?: data_get($applicantData, 'name') ?: $user->name)),
            'first_name' => $applicantFirstName
                ?: trim((string) (optional($linkedAdminProfile)->first_name ?? $user->first_name ?? '')),
            'middle_name' => $hasOfficialApplicantIdentity
                ? $applicantMiddleName
                : trim((string) ($user->middle_name ?? optional($linkedAdminProfile)->middle_name ?? '')),
            'last_name' => $applicantLastName
                ?: trim((string) (optional($linkedAdminProfile)->last_name ?? $user->last_name ?? '')),
            'suffix_name' => trim((string) (
                optional($healthProfile)->suffix_name
                ?: $applicantSuffixName
                ?: ($useGuisisStudentPrefill
                    ? data_get($guisisAccountData, 'suffix_name')
                    : (optional($linkedAdminProfile)->suffix_name ?? ($user->suffix_name ?? '')))
            )),
            'student_id' => (string) (optional($healthProfile)->student_id ?? $user->student_id ?? ''),
            'reference_number' => $resolvedReferenceNumber,
            'student_number' => $this->resolveStudentNumber($user, $healthProfile, $applicantData),
            'student_number_conflict' => $studentNumberConflict,
            'school_year_from_puptas' => trim((string) $applicantIdentity['school_year']) !== '',
            'school_year_from_preferences' => true,
            'email' => (string) (
                $applicantIdentity['email']
                ?: optional(optional($healthProfile)->user)->email
                ?: ($user->email ?? optional($linkedAdminProfile)->email ?? '')
            ),
            'course_options' => $this->healthFormCourseOptions(),
            'course_applicable' => $this->isHealthCourseApplicable($user),
            'course_code' => $resolvedCourse['code'],
            'course_college' => $resolvedCourse['name'],
            'year_level' => trim((string) ($useGuisisStudentPrefill ? data_get($guisisAccountData, 'year') : '')),
            'section' => trim((string) ($useGuisisStudentPrefill ? data_get($guisisAccountData, 'section') : '')),
            'home_address' => trim((string) (
                optional($healthProfile)->home_address
                ?: ($resolvedAddress !== '' ? $resolvedAddress : trim((string) (optional($linkedAdminProfile)->address ?? '')))
            )),
            'home_address_street' => trim((string) (optional($healthProfile)->street ?: ($useGuisisStudentPrefill ? data_get($guisisAccountData, 'home_address_street') : ''))),
            'home_address_barangay' => trim((string) (optional($healthProfile)->barangay ?: ($useGuisisStudentPrefill ? data_get($guisisAccountData, 'home_address_barangay') : ''))),
            'home_address_city_municipality' => trim((string) (optional($healthProfile)->municipality ?: ($useGuisisStudentPrefill ? data_get($guisisAccountData, 'home_address_city_municipality') : ''))),
            'home_address_province' => trim((string) (optional($healthProfile)->province ?: ($useGuisisStudentPrefill ? data_get($guisisAccountData, 'home_address_province') : ''))),
            'zipcode' => $resolvedZipcode,
            'school_year' => $configuredSchoolYear
                ?: (string) (optional($healthProfile)->school_year ?? $this->resolveSchoolYear($applicantData, $user)),
            'height' => (string) ($this->extractMeasurementNumber(optional($healthProfile)->height ?? $user->height ?? '') ?? ''),
            'weight' => (string) ($this->extractMeasurementNumber(optional($healthProfile)->weight ?? $user->weight ?? '') ?? ''),
            'birthday' => $resolvedBirthday,
            'age' => $resolvedAge,
            'sex' => $resolvedSex,
            'civil_status' => $resolvedCivilStatus,
            'blood_type' => (string) (optional($healthProfile)->blood_type ?? 'Not Known'),
            'contact_number' => trim((string) (
                ($usePuptasApplicantPrefill ? data_get($applicantData, 'contactnumber') : null)
                ?: ($useGuisisStudentPrefill ? data_get($guisisAccountData, 'contact_number') : null)
                ?: $user->contact_no
                ?: ''
            )),
            'guardian_name' => trim((string) (optional($healthProfile)->guardian_name ?? optional($linkedAdminProfile)->emergency_contact_person ?? '')),
            'cellphone' => trim((string) (
                optional($healthProfile)->cellphone
                ?: (optional($linkedAdminProfile)->emergency_contact_no ?? '')
            )),
            'landline' => (string) (optional($healthProfile)->landline ?? ''),
            'office' => trim((string) (optional($linkedAdminProfile)->office ?? '')),
            'access_level' => trim((string) (optional($linkedAdminProfile)->access_level ?? '')),
            'health_form_correction_mode' => $this->healthProfileNeedsFormCorrection($healthProfile),
            'health_form_correction_notes' => trim((string) (optional($healthProfile)->pending_reason ?? '')),
            'resubmission_required_documents' => $this->requestedHealthProfileDocuments($healthProfile),
            'existing_documents' => [
                'student_photo' => trim((string) (optional($healthProfile)->student_photo ?? '')),
                'health_declaration' => trim((string) (optional($healthProfile)->health_declaration ?? '')),
                'medical_certificate' => trim((string) (optional($healthProfile)->medical_certificate ?? '')),
                'chest_xray_result' => trim((string) (optional($healthProfile)->chest_xray_result ?? '')),
                'pwd_id_proof' => trim((string) (optional($healthProfile)->pwd_id_proof ?? '')),
            ],
            'has_illness' => (string) (optional($healthProfile)->has_illness ?? 'No'),
            'medical_history' => is_array(optional($healthProfile)->medical_history) ? $healthProfile->medical_history : [],
            'other_illness' => (string) (optional($healthProfile)->other_illness ?? ''),
            'has_disability' => (string) (optional($healthProfile)->has_disability ?? 'No'),
            'disability_type' => (string) (optional($healthProfile)->disability_type ?? ''),
            'food_allergies' => (string) (optional($healthProfile)->food_allergies ?? ''),
            'no_allergies' => (bool) (optional($healthProfile)->no_allergies ?? false),
            'medicine_allergies' => is_array(optional($healthProfile)->medicine_allergies) ? $healthProfile->medicine_allergies : [],
            'other_med_allergies' => (string) (optional($healthProfile)->other_med_allergies ?? ''),
            'is_smoker' => (string) (optional($healthProfile)->is_smoker ?? 'No'),
            'is_drinker' => (string) (optional($healthProfile)->is_drinker ?? 'No'),
            'covid_vaccinated' => (string) (optional($healthProfile)->covid_vaccinated ?? ''),
            'vaccine_history' => is_array(optional($healthProfile)->vaccine_history) ? $healthProfile->vaccine_history : [],
            'doctor_name' => (string) (optional($healthProfile)->doctor_name ?? ''),
            'med_cert_date' => (string) (optional($healthProfile)->med_cert_date ?? ''),
            'med_cert_findings' => (string) (optional($healthProfile)->med_cert_findings ?? ''),
            'med_cert_findings_details' => (string) (optional($healthProfile)->med_cert_findings_details ?? ''),
            'xray_date' => (string) (optional($healthProfile)->xray_date ?? ''),
            'xray_findings' => (string) (optional($healthProfile)->xray_findings ?? ''),
            'xray_findings_details' => (string) (optional($healthProfile)->xray_findings_details ?? ''),
            'digital_signature' => (string) (optional($healthProfile)->digital_signature ?? ''),
        ];
    }

    private function unwrapGuisisPayload($payload): array
    {
        if (!is_array($payload)) {
            return [];
        }

        foreach (['data.student', 'data.profile', 'data.personalInfo', 'data.personal_info', 'data', 'student', 'profile'] as $path) {
            $candidate = data_get($payload, $path);
            if (is_array($candidate) && !array_is_list($candidate)) {
                return $candidate;
            }
        }

        return array_is_list($payload) ? [] : $payload;
    }

    private function unwrapGuisisAddressPayload($payload): array
    {
        if (!is_array($payload)) {
            return [];
        }

        $addresses = data_get($payload, 'data', $payload);
        if (!is_array($addresses)) {
            return [];
        }

        if (!array_is_list($addresses)) {
            return $addresses;
        }

        $ranked = collect($addresses)
            ->filter(fn ($address) => is_array($address))
            ->sortByDesc(fn ($address) => $this->guisisAddressCompletenessScore($address))
            ->values();

        return $ranked->first() ?: (is_array($addresses[0] ?? null) ? $addresses[0] : []);
    }

    private function guisisAddressRows($payload): array
    {
        if (!is_array($payload)) {
            return [];
        }

        $addresses = data_get($payload, 'data', $payload);
        if (!is_array($addresses)) {
            return [];
        }

        if (!array_is_list($addresses)) {
            return [$addresses];
        }

        return collect($addresses)
            ->filter(fn ($address) => is_array($address))
            ->values()
            ->all();
    }

    private function guisisAddressCompletenessScore(array $address): int
    {
        $score = 0;
        foreach ([
            ['streetDetail.string'],
            ['barangay.name'],
            ['city.name'],
            ['province.name.string'],
            ['city.zipCode.string'],
        ] as $paths) {
            if ($this->firstGuisisValue([$address], $paths) !== '') {
                $score++;
            }
        }

        $addressType = strtolower(trim((string) $this->firstGuisisValue([$address], ['addressType'])));
        if (str_contains($addressType, 'current') || str_contains($addressType, 'present') || str_contains($addressType, 'home')) {
            $score += 2;
        } elseif (str_contains($addressType, 'permanent')) {
            $score++;
        }

        return $score;
    }

    private function firstGuisisValue(array $sources, array $paths): string
    {
        foreach ($sources as $source) {
            if (!is_array($source)) {
                continue;
            }

            foreach ($paths as $path) {
                $value = data_get($source, $path);
                if (is_scalar($value) && trim((string) $value) !== '') {
                    return trim((string) $value);
                }

                if (is_array($value)) {
                    $wrappedValue = data_get($value, 'string');
                    if (is_scalar($wrappedValue) && trim((string) $wrappedValue) !== '') {
                        return trim((string) $wrappedValue);
                    }

                    $namedValue = data_get($value, 'name');
                    if (is_scalar($namedValue) && trim((string) $namedValue) !== '') {
                        return trim((string) $namedValue);
                    }

                    $nestedNameValue = data_get($value, 'name.string');
                    if (is_scalar($nestedNameValue) && trim((string) $nestedNameValue) !== '') {
                        return trim((string) $nestedNameValue);
                    }

                    $zipValue = data_get($value, 'zipCode.string');
                    if (is_scalar($zipValue) && trim((string) $zipValue) !== '') {
                        return trim((string) $zipValue);
                    }
                }
            }
        }

        return '';
    }

    private function buildGuisisAddress(array $sources): string
    {
        $directAddress = $this->firstGuisisValue($sources, [
            'address',
            'home_address',
            'homeAddress',
            'current_address',
            'currentAddress',
            'permanent_address',
            'permanentAddress',
            'full_address',
            'fullAddress',
        ]);

        if ($directAddress !== '') {
            return $directAddress;
        }

        $parts = [];
        foreach ([
            ['streetDetail.string', 'house_number', 'houseNumber', 'street_address', 'streetAddress', 'street'],
            ['barangay.name', 'barangay', 'brgy'],
            ['city.name', 'city', 'municipality'],
            ['province.name.string', 'province.name', 'province'],
            ['city.zipCode.string', 'city.zipCode', 'postal_code', 'postalCode', 'zip_code', 'zipCode'],
        ] as $aliases) {
            $part = $this->firstGuisisValue($sources, $aliases);
            if ($part !== '') {
                $parts[] = $part;
            }
        }

        return implode(', ', array_unique($parts));
    }

    private function buildGuisisAccountData(User $user): array
    {
        $email = trim((string) $user->email);
        if ($email === '') {
            return ['available' => false, 'status' => 'missing_email'];
        }

        try {
            $service = app(GuisisApiService::class);
            $emailResult = $service->getStudentByEmailDetailed($email);
            if (!($emailResult['ok'] ?? false)) {
                Log::warning('GUISIS My Account email lookup failed', [
                    'user_id' => $user->id,
                    'status' => $emailResult['status'] ?? null,
                    'message_present' => trim((string) ($emailResult['message'] ?? '')) !== '',
                ]);

                return [
                    'available' => false,
                    'status' => 'email_lookup_failed',
                    'message' => $emailResult['message'] ?? 'GUISIS record is currently unavailable.',
                ];
            }

            $emailProfile = $this->unwrapGuisisPayload($emailResult['data'] ?? []);
            $studentNumber = $this->firstGuisisValue([$emailProfile], [
                'studentNumber',
                'student_number',
                'student_no',
                'studentNo',
                'student_id',
                'studentId',
            ]);

            $studentProfile = [];
            $personalInfo = [];
            $addressInfo = [];
            if ($studentNumber !== '') {
                $studentResult = $service->getStudentByStudentNumberDetailed($studentNumber);
                if ($studentResult['ok'] ?? false) {
                    $studentProfile = $this->unwrapGuisisPayload($studentResult['data'] ?? []);
                }

                $personalResult = $service->getStudentPersonalInfoDetailed($studentNumber);
                if ($personalResult['ok'] ?? false) {
                    $personalInfo = $this->unwrapGuisisPayload($personalResult['data'] ?? []);
                } else {
                    Log::warning('GUISIS My Account personal info lookup failed', [
                        'user_id' => $user->id,
                        'student_number' => SensitiveLogRedactor::identifier($studentNumber),
                        'status' => $personalResult['status'] ?? null,
                        'message_present' => trim((string) ($personalResult['message'] ?? '')) !== '',
                        'attempted_path_count' => count((array) ($personalResult['attempted_paths'] ?? [])),
                        'attempted_url_count' => count((array) ($personalResult['attempted_urls'] ?? [])),
                    ]);
                }

                $addressResult = $service->getStudentAddressesDetailed($studentNumber);
                if ($addressResult['ok'] ?? false) {
                    $addressInfo = $this->unwrapGuisisAddressPayload($addressResult['data'] ?? []);
                } else {
                    Log::warning('GUISIS My Account address lookup failed', [
                        'user_id' => $user->id,
                        'student_number' => SensitiveLogRedactor::identifier($studentNumber),
                        'status' => $addressResult['status'] ?? null,
                        'message_present' => trim((string) ($addressResult['message'] ?? '')) !== '',
                    ]);
                }
            }

            $sources = [$personalInfo, $studentProfile, $emailProfile];
            $addressSources = [$addressInfo];
            $firstName = $this->firstGuisisValue($sources, ['first_name', 'firstName', 'firstname', 'given_name', 'givenName']);
            $middleName = $this->firstGuisisValue($sources, [
                'middleName.string',
                'middle_name',
                'middleName',
                'middlename',
            ]);
            $lastName = $this->firstGuisisValue($sources, ['last_name', 'lastName', 'lastname', 'surname']);
            $suffixName = $this->firstGuisisValue($sources, ['suffix', 'suffix_name', 'suffixName', 'name_suffix']);
            $fullName = $this->firstGuisisValue($sources, ['full_name', 'fullName', 'name']);
            $structuredFullName = $this->formatDisplayNameParts($firstName, $middleName, $lastName, $suffixName);

            $fullName = $structuredFullName !== '' ? $structuredFullName : $fullName;

            $courseCode = $this->firstGuisisValue($sources, [
                'course.code',
                'program.code',
                'program_code',
                'programCode',
                'course_code',
                'courseCode',
            ]);
            $courseName = $this->firstGuisisValue($sources, [
                'course.name',
                'program.name',
                'program_name',
                'programName',
                'course_name',
                'courseName',
                'program',
                'course',
            ]);
            $courseCollege = trim(implode(' - ', array_unique(array_filter([$courseCode, $courseName]))));

            $birthday = $this->firstGuisisValue($sources, [
                'dateOfBirth',
                'dateOfBirth.string',
                'date_of_birth',
                'date_of_birth.string',
                'birthDate',
                'birthDate.string',
                'birth_date',
                'birth_date.string',
                'birthday',
                'birthday.string',
                'dob',
                'dob.string',
            ]);
            if ($birthday !== '') {
                try {
                    $birthday = Carbon::parse($birthday)->format('Y-m-d');
                } catch (\Throwable $exception) {
                    // Keep the source value when GUISIS uses a non-standard date format.
                }
            }
            $age = '';
            if ($birthday !== '') {
                try {
                    $age = (string) Carbon::parse($birthday)->age;
                } catch (\Throwable $exception) {
                    // Leave age blank when the source birthday cannot be parsed.
                }
            }

            $resolvedStudentNumber = $studentNumber !== ''
                ? $studentNumber
                : $this->firstGuisisValue($sources, ['studentNumber', 'student_number', 'studentNo', 'student_no']);

            $data = [
                'available' => true,
                'status' => 'synced',
                'student_number' => $resolvedStudentNumber,
                'first_name' => $firstName,
                'middle_name' => $middleName,
                'last_name' => $lastName,
                'suffix_name' => $suffixName,
                'full_name' => $fullName,
                'email' => $this->firstGuisisValue($sources, ['email', 'email_address', 'emailAddress']) ?: $email,
                'course_college' => $courseCollege,
                'year' => $this->firstGuisisValue($sources, ['yearLevel', 'year_level', 'year', 'level']),
                'section' => $this->firstGuisisValue($sources, ['section', 'section_name', 'sectionName']),
                'sex' => $this->normalizeSexValue($this->firstGuisisValue($sources, [
                    'gender.name',
                    'gender.string',
                    'genderName',
                    'sex',
                    'sex.name',
                    'sex.string',
                    'gender',
                    'gender.id',
                    'sex.id',
                ])),
                'birthday' => $birthday,
                'age' => $age,
                'civil_status' => $this->firstGuisisValue($sources, ['civil_status', 'civilStatus', 'marital_status', 'maritalStatus']),
                'contact_number' => $this->firstGuisisValue($sources, [
                    'contact_number',
                    'contactNumber',
                    'mobile_number',
                    'mobileNumber',
                    'phone_number',
                    'phoneNumber',
                    'cellphone',
                ]),
                'home_address' => $this->buildGuisisAddress(array_merge($addressSources, $sources)),
                'home_address_street' => $this->firstGuisisValue($addressSources, [
                    'streetDetail.string',
                    'street_detail',
                    'streetDetail',
                    'street_address',
                    'streetAddress',
                ]),
                'home_address_barangay' => $this->firstGuisisValue($addressSources, [
                    'barangay.name',
                    'barangay',
                    'brgy',
                ]),
                'home_address_city_municipality' => $this->firstGuisisValue($addressSources, [
                    'city.name',
                    'city',
                    'municipality',
                ]),
                'home_address_province' => $this->firstGuisisValue($addressSources, [
                    'province.name.string',
                    'province.name',
                    'provinceName',
                    'provinceName.string',
                    'province',
                    'region.name',
                ]),
                'zipcode' => $this->firstGuisisValue($addressSources, [
                    'city.zipCode.string',
                    'city.zipCode',
                    'city.zip_code',
                    'city.zipcode',
                    'city.postalCode.string',
                    'city.postalCode',
                    'city.postal_code.string',
                    'city.postal_code',
                    'city.zip_code.string',
                    'city.zip_code',
                    'city.zipcode.string',
                    'city.zipcode',
                    'zipCode.string',
                    'zipCode',
                    'zip_code.string',
                    'postal_code',
                    'postal_code.string',
                    'postalCode',
                    'postalCode.string',
                    'zip_code',
                ]),
                'guardian_name' => $this->firstGuisisValue($sources, [
                    'guardian_name',
                    'guardianName',
                    'emergency_contact_name',
                    'emergencyContactName',
                    'parent_guardian_name',
                    'parentGuardianName',
                ]),
                'cellphone' => $this->firstGuisisValue($sources, [
                    'guardian_contact_number',
                    'guardianContactNumber',
                    'emergency_contact_number',
                    'emergencyContactNumber',
                ]),
            ];
            $studentNumberConflict = $this->studentNumberBelongsToAnotherUser($user, $data['student_number'] ?? null);
            $data['student_number_conflict'] = $studentNumberConflict;

            if ($addressInfo !== [] && trim((string) ($data['zipcode'] ?? '')) === '') {
                $cityPayload = data_get($addressInfo, 'city');
                $provincePayload = data_get($addressInfo, 'province');

                Log::info('GUISIS My Account address did not include zipcode', [
                    'user_id' => $user->id,
                    'student_number' => SensitiveLogRedactor::identifier($resolvedStudentNumber),
                    'address_type' => data_get($addressInfo, 'addressType'),
                    'top_level_keys' => array_keys($addressInfo),
                    'city_keys' => is_array($cityPayload) ? array_keys($cityPayload) : null,
                    'has_city_zip_code' => trim((string) data_get($addressInfo, 'city.zipCode')) !== '',
                    'has_city_postal_code' => trim((string) data_get($addressInfo, 'city.postalCode')) !== '',
                    'province_keys' => is_array($provincePayload) ? array_keys($provincePayload) : null,
                ]);
            }

            $shouldSave = false;
            foreach ([
                'student_number' => 'student_number',
                'course_college' => 'course',
                'year' => 'year',
                'section' => 'section',
                'sex' => 'gender',
                'birthday' => 'DOB',
                'contact_number' => 'contact_no',
            ] as $sourceKey => $userColumn) {
                $incomingValue = trim((string) ($data[$sourceKey] ?? ''));
                $currentValue = trim((string) ($user->{$userColumn} ?? ''));
                $isOfficialAcademicField = in_array($sourceKey, ['year', 'section'], true);

                if ($sourceKey === 'student_number' && $studentNumberConflict) {
                    continue;
                }

                if ($incomingValue !== '' && ($currentValue === '' || ($isOfficialAcademicField && $currentValue !== $incomingValue))) {
                    $user->{$userColumn} = $incomingValue;
                    $shouldSave = true;
                }
            }

            if (\Schema::hasColumn('users', 'suffix_name') && ($data['suffix_name'] ?? '') !== '') {
                if (trim((string) ($user->suffix_name ?? '')) === '') {
                    $user->suffix_name = $data['suffix_name'];
                    $shouldSave = true;
                }
            }

            if ($shouldSave) {
                $user->save();
            }

            return $data;
        } catch (\Illuminate\Database\QueryException $exception) {
            Log::warning('GUISIS My Account synchronization failed', [
                'user_id' => $user->id,
                ...SensitiveLogRedactor::exceptionContext($exception),
            ]);

            return [
                'available' => false,
                'status' => 'request_failed',
                'message' => 'GUISIS record is currently unavailable.',
            ];
        }
    }

    private function hasSubmittedHealthProfile(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if ($user->relationLoaded('healthProfile')) {
            return $user->healthProfile !== null;
        }

        return HealthProfile::query()->where('user_id', $user->id)->exists();
    }

    private function isDependentProfileUser(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if (($audience = $user->clinicHealthFormAudience()) !== null) {
            return $audience === 'dependent';
        }

        $userType = strtolower(trim((string) ($user->user_type ?? '')));
        $idpRole = strtolower(trim((string) ($user->idp_role ?? '')));

        $hasDependentMarker = str_contains($userType, 'dependent')
            || str_contains($userType, 'guest')
            || str_contains($idpRole, 'dependent')
            || str_contains($idpRole, 'guest');

        if (!$hasDependentMarker) {
            return false;
        }

        foreach ([$userType, $idpRole] as $marker) {
            if ($marker === '' || str_contains($marker, 'dependent') || str_contains($marker, 'guest')) {
                continue;
            }

            foreach (['student', 'applicant', 'faculty', 'admin', 'staff', 'employee', 'designee', 'non-teaching', 'non teaching'] as $excluded) {
                if (str_contains($marker, $excluded)) {
                    return false;
                }
            }
        }

        if ($this->resolveLinkedAdminProfile($user)) {
            return false;
        }

        if (
            Schema::hasColumn('users', 'employee_number')
            && trim((string) ($user->employee_number ?? '')) !== ''
            && !str_contains($idpRole, 'dependent')
            && !str_contains($idpRole, 'guest')
        ) {
            return false;
        }

        if (
            trim((string) ($user->reference_number ?? '')) !== ''
            && !str_contains($idpRole, 'dependent')
            && !str_contains($idpRole, 'guest')
        ) {
            return false;
        }

        return true;
    }

    private function hasSubmittedDependentProfile(?User $user): bool
    {
        if (!$user || !Schema::hasTable('dependents_profiles')) {
            return false;
        }

        return DependentsProfile::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->exists();
    }

    private function shouldUseEmployeeHealthForm(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if (($audience = $user->clinicHealthFormAudience()) !== null) {
            return $audience === 'employee';
        }

        $markers = strtolower(trim(implode(' ', array_filter([
            (string) ($user->user_type ?? ''),
            (string) ($user->user_role ?? ''),
            (string) ($user->idp_role ?? ''),
            (string) data_get($user, 'adminProfile.access_level', ''),
            (string) data_get($user, 'adminHubProfile.role', ''),
            (string) data_get($user, 'adminHubProfile.access_level', ''),
        ]))));

        foreach (['faculty', 'admin', 'staff', 'employee', 'designee', 'non-teaching', 'non teaching'] as $needle) {
            if (str_contains($markers, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function healthFormCategoriesForAudience(string $audience)
    {
        return HealthFormCategory::query()
            ->where('is_active', true)
            ->availableFor($audience)
            ->orderBy('name')
            ->get();
    }

    private function activeHealthFormCategories(string $audience)
    {
        if (!array_key_exists($audience, HealthFormCategory::AUDIENCE_LABELS)) {
            return collect();
        }

        $query = HealthFormCategory::query()->where('is_active', true);
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return $query->availableFor($audience)->orderBy('id')->get();
        }

        return $query->orderBy('id')->get()->filter(function (HealthFormCategory $category) use ($audience): bool {
            return in_array($audience, (array) $category->available_for, true);
        })->values();
    }

    private function activeHealthFormCategoryByValue(?string $value, string $audience = 'student'): ?HealthFormCategory
    {
        $value = trim((string) $value);
        $normalized = strtolower($value);
        if ($value === '' || $normalized === 'general') {
            return null;
        }

        $category = $this->activeHealthFormCategories($audience)->first(function (HealthFormCategory $category) use ($normalized): bool {
            return strtolower(trim((string) $category->name)) === $normalized;
        });

        if ($category) {
            return $category;
        }

        return null;
    }

    private function resolvedHealthFormCategory(
        ?User $user,
        ?HealthFormSubmission $pendingHealthFormRequest = null,
        ?HealthProfile $existingHealthProfile = null,
        string $audience = 'student'
    ): string {
        foreach ([
            optional($pendingHealthFormRequest)->category,
            optional($existingHealthProfile)->health_form_category,
        ] as $storedCategory) {
            $storedCategory = trim((string) $storedCategory);
            if ($storedCategory === '' || strtolower($storedCategory) === 'general') {
                continue;
            }

            if (strtolower($storedCategory) === 'student') {
                return 'Student';
            }

            $category = $this->activeHealthFormCategoryByValue($storedCategory, $audience);
            if ($category) {
                return (string) $category->name;
            }
        }

        $studentType = strtolower(trim((string) (
            $user?->student_type ?: (($user?->applicant_type ?? null) === 'transferee' ? 'transferee' : '')
        )));
        if ($studentType === '' || $studentType === 'regular') {
            return 'Student';
        }

        return '';
    }

    private function studentDeclarationCategoryForUser(User $user, string $category): string
    {
        if ($user->clinicAccountTypeKey() === 'applicant') {
            return $user->applicant_type === 'transferee' ? 'Transferee' : 'New Applicant';
        }

        $studentType = strtolower(trim((string) (
            $user->student_type ?: ($user->applicant_type === 'transferee' ? 'transferee' : '')
        )));

        if ($studentType === 'ladderized') {
            return 'Ladderized Program';
        }

        if (trim($category) !== '') {
            return $category;
        }

        return match ($studentType) {
            'ojt' => 'OJT',
            'transferee' => 'Transferee',
            'returnee' => 'Returnee',
            'shiftee' => 'Shiftee',
            default => 'Student',
        };
    }

    private function normalizeStudentHealthFormCategory(?string $category): string
    {
        $category = trim((string) $category);
        $normalized = strtolower($category);

        if ($normalized === '' || $normalized === 'general') {
            return '';
        }

        if (str_contains($normalized, 'ojt') || str_contains($normalized, 'on-the-job')) {
            return 'OJT';
        }

        return $category;
    }

    private function studentDeclarationPurposeText(
        ?string $category,
        ?string $studentType = null,
        ?string $accountType = 'student'
    ): array {
        $accountType = strtolower(trim((string) $accountType));
        $selectedType = strtolower(trim((string) $studentType));

        if ($accountType === 'applicant') {
            return $selectedType === 'transferee'
                ? ['purpose' => 'transferee admission', 'endorsement' => 'transfer as a student']
                : ['purpose' => 'incoming freshman admission', 'endorsement' => 'admission as an incoming freshman'];
        }

        if ($accountType === 'faculty') {
            return ['purpose' => 'faculty duties', 'endorsement' => 'fitness for faculty duties'];
        }

        if ($accountType === 'non_teaching_staff') {
            return ['purpose' => 'non-teaching staff employment', 'endorsement' => 'fitness for employment duties'];
        }

        if ($accountType === 'dependent') {
            return ['purpose' => 'clinic services', 'endorsement' => 'fitness for clinic services'];
        }

        return app(\App\Services\StudentHealthDeclarationService::class)->purpose($category, $studentType);
    }

    private function employeeHealthFormRecordCategory(User $user): string
    {
        return match ($user->clinicAccountTypeKey()) {
            'faculty' => 'Faculty',
            'dependent' => 'Dependent',
            default => 'Employee',
        };
    }

    private function employeeConsentPurpose(?User $user): array
    {
        return match ($user?->clinicAccountTypeKey()) {
            'faculty' => ['purpose' => 'Faculty member', 'endorsement' => 'fitness for faculty duties'],
            'dependent' => ['purpose' => 'Dependent of a PUP employee', 'endorsement' => 'eligibility for clinic services'],
            default => ['purpose' => 'Administrative personnel', 'endorsement' => 'fitness for administrative duties'],
        };
    }

    private function hasSubmittedEmployeeHealthProfile(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if ($user->relationLoaded('employeeHealthProfile')) {
            return $user->employeeHealthProfile !== null;
        }

        return EmployeeHealthProfile::query()->where('user_id', $user->id)->exists();
    }

    private function activeHealthProfileCorrectionRequest(?HealthProfile $healthProfile, ?string $type = null): ?HealthProfileCorrectionRequest
    {
        if (!$healthProfile) {
            return null;
        }

        $query = HealthProfileCorrectionRequest::query()
            ->where('health_profile_id', $healthProfile->id)
            ->active()
            ->latest('requested_at')
            ->latest('id');

        if ($type !== null) {
            $query->where('type', $type);
        }

        return $query->first();
    }

    private function healthProfileNeedsFormCorrection(?HealthProfile $healthProfile): bool
    {
        if (!$healthProfile) {
            return false;
        }

        if ($this->activeHealthProfileCorrectionRequest($healthProfile, HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION)) {
            return true;
        }

        $reason = strtolower(trim((string) $healthProfile->pending_reason));
        if ($reason === '') {
            return false;
        }

        if (str_contains($reason, 'health form correction')) {
            return true;
        }

        $status = strtolower(trim((string) $healthProfile->clearance_status));
        if (!str_contains($status, 'pending') && !str_contains($status, 'conditional')) {
            return false;
        }

        foreach ([
            'health information form',
            'health form',
            'correct address',
            'home address',
            'correct information',
            'correct details',
        ] as $needle) {
            if (str_contains($reason, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function requestedHealthProfileDocuments(?HealthProfile $healthProfile): array
    {
        if (!$healthProfile) {
            return [];
        }

        $activeCorrectionRequest = $this->activeHealthProfileCorrectionRequest($healthProfile);
        if ($activeCorrectionRequest) {
            return collect($activeCorrectionRequest->required_documents ?? [])
                ->filter()
                ->intersect(['student_photo', 'health_declaration', 'medical_certificate', 'chest_xray_result', 'pwd_id_proof'])
                ->values()
                ->all();
        }

        return collect($healthProfile->resubmission_required_documents ?? [])
            ->filter()
            ->intersect(['student_photo', 'health_declaration', 'medical_certificate', 'chest_xray_result', 'pwd_id_proof'])
            ->values()
            ->all();
    }

    private function healthProfileFileRule(
        bool $isCorrectionMode,
        array $requestedDocuments,
        string $document,
        array $rules,
        bool $requiredOnFirstSubmission = true
    ): array {
        $presenceRule = $isCorrectionMode
            ? (in_array($document, $requestedDocuments, true) ? 'required' : 'nullable')
            : ($requiredOnFirstSubmission ? 'required' : 'nullable');

        return array_merge([$presenceRule], $rules);
    }

    private function storeHealthProfileFileOrKeep(
        Request $request,
        ?HealthProfile $existingHealthProfile,
        string $document,
        string $folder,
        array &$oldPaths
    ): ?string {
        $existingPath = trim((string) (optional($existingHealthProfile)->{$document} ?? ''));

        if (!$request->hasFile($document)) {
            return $existingPath !== '' ? $existingPath : null;
        }

        if ($existingPath !== '') {
            $oldPaths[$document] = ltrim($existingPath, '/');
        }

        return $this->healthFiles()->store($request->file($document), $folder);
    }

    private function storeDigitalSignatureOrKeep(Request $request, ?HealthProfile $existingHealthProfile, array &$oldPaths): ?string
    {
        $existingPath = trim((string) (optional($existingHealthProfile)->digital_signature ?? ''));

        if ($request->hasFile('digital_signature_upload')) {
            if ($existingPath !== '') {
                $oldPaths['digital_signature'] = ltrim($existingPath, '/');
            }

            return $this->healthFiles()->store(
                $request->file('digital_signature_upload'),
                'health_profiles/signatures'
            );
        }

        $signatureData = trim((string) $request->input('digital_signature_data'));
        if ($signatureData !== '') {
            if (!preg_match('/^data:image\/(png|jpe?g);base64,/', $signatureData, $signatureMatches)) {
                throw ValidationException::withMessages([
                    'digital_signature_data' => 'Drawn e-signature is invalid. Please clear it and draw again.',
                ]);
            }

            $decodedSignature = base64_decode(substr($signatureData, strpos($signatureData, ',') + 1), true);
            if ($decodedSignature === false || strlen($decodedSignature) < 200) {
                throw ValidationException::withMessages([
                    'digital_signature_data' => 'Drawn e-signature is empty. Please draw your signature again.',
                ]);
            }

            if ($existingPath !== '') {
                $oldPaths['digital_signature'] = ltrim($existingPath, '/');
            }

            $signatureExtension = str_starts_with(strtolower($signatureMatches[1]), 'jp') ? 'jpg' : 'png';
            $path = 'health_profiles/signatures/signature_' . uniqid('', true) . '.' . $signatureExtension;
            $this->healthFiles()->put($path, $decodedSignature);

            return $path;
        }

        return $existingPath !== '' ? $existingPath : null;
    }

    private function deleteHealthFileIfUnreferenced(?string $path): void
    {
        $normalizedPath = ltrim((string) $path, '/');
        if ($normalizedPath === '' || str_starts_with($normalizedPath, 'data:image/')) {
            return;
        }

        $normalizedPath = preg_replace('#^(?:public/)?storage/#', '', $normalizedPath) ?? $normalizedPath;
        $snapshotFields = array_unique(array_merge(
            HealthProfileSnapshotService::DOCUMENT_FIELDS,
            ['digital_signature', 'guardian_signature']
        ));
        $snapshotColumn = config('health_data_encryption.enabled', false)
            && Schema::hasColumn('health_form_submissions', 'profile_snapshot_encrypted')
                ? 'profile_snapshot_encrypted'
                : 'profile_snapshot';
        $isReferenced = HealthFormSubmission::query()
            ->whereNotNull($snapshotColumn)
            ->get([$snapshotColumn])
            ->contains(function (HealthFormSubmission $submission) use ($normalizedPath, $snapshotFields): bool {
                $snapshot = $submission->snapshotProfile();

                foreach ($snapshotFields as $field) {
                    $snapshotPath = ltrim((string) ($snapshot[$field] ?? ''), '/');
                    $snapshotPath = preg_replace('#^(?:public/)?storage/#', '', $snapshotPath) ?? $snapshotPath;

                    if ($snapshotPath === $normalizedPath) {
                        return true;
                    }
                }

                return false;
            });

        if (!$isReferenced && $this->healthFiles()->exists($normalizedPath)) {
            $this->healthFiles()->delete($normalizedPath);
        }
    }

    private function resolveStudentContext(?User $user): array
    {
        if (!$user) {
            return [
                'student_id' => '',
                'student_number' => '',
                'id_number_label' => 'Student Number',
                'uses_staff_health_form' => false,
            ];
        }

        $user->loadMissing('healthProfile', 'employeeHealthProfile', 'adminProfile', 'dependentProfile');
        if ($user->clinicAccountTypeKey() === 'dependent') {
            return [
                'student_id' => trim((string) ($user->student_id ?? '')),
                'student_number' => trim((string) (optional($user->employeeHealthProfile)->id_number ?? '')),
                'id_number_label' => 'ID Number',
                'uses_staff_health_form' => true,
            ];
        }

        if ($this->isDependentProfileUser($user)) {
            return [
                'student_id' => trim((string) ($user->student_id ?? '')),
                'student_number' => trim((string) (optional($user->dependentProfile)->id_number ?: $user->student_number ?: $user->reference_number)),
                'id_number_label' => 'ID Number',
                'uses_staff_health_form' => false,
            ];
        }

        if ($this->shouldUseEmployeeHealthForm($user)) {
            $linkedAdminProfile = $this->resolveLinkedAdminProfile($user);
            $employeeNumber = trim((string) (
                optional($user->employeeHealthProfile)->employee_number
                ?: $user->employee_number
                ?: optional($linkedAdminProfile)->employee_number
            ));

            return [
                'student_id' => trim((string) ($user->student_id ?? '')),
                'student_number' => $employeeNumber,
                'id_number_label' => 'Employee Number',
                'uses_staff_health_form' => true,
            ];
        }

        $linkedAdminProfile = $this->resolveLinkedAdminProfile($user);
        $prefill = $this->buildHealthFormPrefill($user, $linkedAdminProfile, $user->healthProfile);

        return [
            'student_id' => trim((string) ($prefill['student_id'] ?? $user->student_id ?? '')),
            'student_number' => trim((string) ($prefill['student_number'] ?? $user->student_number ?? '')),
            'id_number_label' => 'Student Number',
            'uses_staff_health_form' => false,
        ];
    }

    private function resolveAppointmentIdentifier(User $user, array $studentContext = []): string
    {
        $user->loadMissing('healthProfile', 'employeeHealthProfile', 'dependentProfile');

        if ($user->clinicAccountTypeKey() === 'dependent') {
            return trim((string) optional($user->employeeHealthProfile)->id_number);
        }

        if ($this->isDependentProfileUser($user)) {
            return trim((string) (
                optional($user->dependentProfile)->id_number
                ?: ($studentContext['student_number'] ?? '')
                ?: $user->student_number
                ?: $user->reference_number
            ));
        }

        if ($this->shouldUseEmployeeHealthForm($user)) {
            return trim((string) (
                ($studentContext['student_number'] ?? '')
                ?: optional($user->employeeHealthProfile)->employee_number
                ?: $user->employee_number
            ));
        }

        $studentNumber = $this->enrolledStudentReferenceNumber($user, $user->healthProfile);
        if ($studentNumber !== '') {
            return $studentNumber;
        }

        return trim((string) (
            ($studentContext['student_number'] ?? '')
            ?: optional($user->healthProfile)->reference_number
            ?: $user->reference_number
        ));
    }

    private function resolveAppointmentBookingAccess(?User $user): array
    {
        if (!$user) {
            return [
                'allowed' => false,
                'is_applicant' => false,
                'has_student_number' => false,
                'has_approved_health_form' => false,
            ];
        }

        $user->loadMissing('healthProfile');
        $healthProfile = $user->healthProfile;
        $healthStatus = strtolower(trim((string) optional($healthProfile)->clearance_status));
        $hasStudentNumber = $this->enrolledStudentReferenceNumber($user, $healthProfile) !== '';
        $hasApprovedHealthForm = in_array($healthStatus, ['approved', 'issued', 'fully cleared', 'cleared'], true);
        $isApplicant = $this->isApplicantAccount($user);

        return [
            'allowed' => !$isApplicant || $hasStudentNumber || $hasApprovedHealthForm,
            'is_applicant' => $isApplicant,
            'has_student_number' => $hasStudentNumber,
            'has_approved_health_form' => $hasApprovedHealthForm,
        ];
    }

    private function resolveLinkedAdminProfile(?User $user): ?Admin
    {
        if (!$user || !Admin::hasColumn('email')) {
            return null;
        }

        $email = trim(strtolower((string) $user->email));
        if ($email === '') {
            return null;
        }

        return Admin::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();
    }

    // -------------------------------
    // 1. STUDENT DASHBOARD
    // -------------------------------
    public function index()
    {
        Appointment::expireOverduePending();

        $user = Auth::user() ?? User::where('email', 'guest@pup.edu.ph')->first();

        if (!$user) {
            $user = User::create([
                'first_name' => 'Guest',
                'last_name' => 'Student',
                'name' => 'Guest Student',
                'email' => 'guest@pup.edu.ph',
                'password' => bcrypt('password'),
                'is_admin' => 0,
            ]);
        }

        $appointments = Appointment::where('user_id', $user->id)->get();
        $upcoming = $appointments->where('status', 'Approved');
        $pending = $appointments->where('status', 'Pending');
        $history = $appointments->whereIn('status', ['Completed', 'Cancelled', 'Rejected', 'Expired']);

        return view('student.home', compact('upcoming', 'pending', 'history'));
    }

    // -------------------------------
    // 2. BOOKING FORM
    // -------------------------------
    private function activeAppointmentsForUser(User $user, array $studentContext = [], string $studentNumber = '')
    {
        $studentId = trim((string) ($studentContext['student_id'] ?? ''));
        $studentNumber = trim($studentNumber);

        return Appointment::query()
            ->whereIn('status', Appointment::ACTIVE_BOOKING_STATUSES)
            ->where(function ($query) use ($user, $studentId, $studentNumber) {
                $query->where('user_id', $user->id);
                if ($studentId !== '') {
                    $query->orWhere('student_id', $studentId);
                }
                if ($studentNumber !== '') {
                    $query->orWhere('student_number', $studentNumber);
                }
            });
    }

    public function create()
    {
        Appointment::expireOverduePending();
        $workflow = app(ClinicWorkflowService::class);
        /** @var \App\Models\User|null $user */
        $user = $this->promoteDesigneeAdminToStudentGuard() ?? Auth::guard('student')->user();
        if (!$user) {
            return view('student.booking-public');
        }

        $studentContext = $this->resolveStudentContext($user);
        $studentContext['student_number'] = $this->resolveAppointmentIdentifier($user, $studentContext);
        $appointments = $this->activeAppointmentsForUser($user, $studentContext, $studentContext['student_number'])
            ->orderBy('date', 'asc')
            ->get();
        $confirmationAppointmentId = trim((string) data_get(session('appointment_confirmation'), 'apt_id', ''));
        $confirmedAppointment = $confirmationAppointmentId !== ''
            ? $appointments->firstWhere('apt_id', $confirmationAppointmentId)
            : null;
        $bookingFormAppointment = $confirmedAppointment ?? $appointments->first();
        $bookingFormLocked = $bookingFormAppointment !== null;

        $bookingAccess = $this->resolveAppointmentBookingAccess($user);

        $clinicClosure = $workflow->activeClosure();
        $clinicHours = $workflow->clinicHoursStatus();
        $otherServiceOptions = ClinicServiceOption::query()
            ->forGroup(ClinicServiceOption::GROUP_OTHER_SERVICE)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $onlineConsultationOptions = ClinicServiceOption::query()
            ->forGroup(ClinicServiceOption::GROUP_ONLINE_CONSULTATION)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('student.booking', compact(
            'user',
            'appointments',
            'bookingFormAppointment',
            'bookingFormLocked',
            'studentContext',
            'clinicClosure',
            'clinicHours',
            'otherServiceOptions',
            'onlineConsultationOptions',
            'bookingAccess'
        ));
    }

    // -------------------------------
    // 3. STORE APPOINTMENT
    // -------------------------------
    public function store(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = $this->promoteDesigneeAdminToStudentGuard() ?? Auth::guard('student')->user() ?? Auth::user();
        if (!$user) {
            return redirect()->back()->withInput()->with('error', 'Please sign in before booking an appointment.');
        }

        $bookingAccess = $this->resolveAppointmentBookingAccess($user);
        if (!$bookingAccess['allowed']) {
            return redirect()->back()->withInput()->with(
                'error',
                'Appointment booking is restricted until your Student Number is available or your health form is approved and issued a clearance.'
            );
        }

        Appointment::expireOverduePending();
        $studentContext = $this->resolveStudentContext($user);
        $appointmentIdentifier = $this->resolveAppointmentIdentifier($user, $studentContext);
        $activeAppointment = $this->activeAppointmentsForUser($user, $studentContext, $appointmentIdentifier)
            ->orderBy('created_at')
            ->first();
        if ($activeAppointment) {
            return redirect()->back()->withInput()->with(
                'error',
                'You already have an active appointment (' . $activeAppointment->status . '). Please wait until it is completed or cancelled before booking another.'
            );
        }

        $workflow = app(ClinicWorkflowService::class);
        $closure = $workflow->activeClosure();
        if ($closure) {
            return redirect()->back()->withInput()->with(
                'error',
                'New appointment booking is temporarily unavailable. ' . $closure['message']
            );
        }

        $activeConfiguredOptions = ClinicServiceOption::query()
            ->active()
            ->whereIn('option_group', [
                ClinicServiceOption::GROUP_OTHER_SERVICE,
                ClinicServiceOption::GROUP_ONLINE_CONSULTATION,
            ])
            ->get();
        $configuredServices = $activeConfiguredOptions
            ->map(fn (ClinicServiceOption $option) => $option->serviceLabel())
            ->prepend('Clinic Document Services')
            ->prepend('General Consultation')
            ->push('BP Monitoring')
            ->toBase()
            ->unique()
            ->values()
            ->all();
        $appointmentScheduling = app(\App\Services\AppointmentSchedulingService::class);

        $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i', Rule::in($appointmentScheduling->bookableTimeSlots())],
            'service' => ['required', Rule::in($configuredServices)],
            'reason' => 'required|string|max:100',
        ], [
            'date.required' => 'Please select a preferred appointment date.',
            'date.date_format' => 'Please select a valid appointment date.',
            'time.required' => 'Please select an available appointment time.',
            'time.date_format' => 'Please select an available appointment time.',
            'time.in' => 'Please select one of the available appointment times.',
            'service.required' => 'Please select a clinic service.',
            'reason.required' => 'Please enter a reason or describe your symptoms.',
            'reason.max' => 'The reason must not exceed 100 characters.',
        ]);

        $selectedDate = Carbon::parse($request->date)->startOfDay();
        $today = Carbon::today();
        if ($selectedDate->lt($today)) {
            return redirect()->back()->withInput()->with('error', 'Past dates are not available.');
        }

        if ($selectedDate->isWeekend()) {
            return redirect()->back()->withInput()->with('error', 'Appointments are available from Monday to Friday only.');
        }

        $selectedDateTime = Carbon::parse($request->date . ' ' . $request->time);
        if ($selectedDateTime->lt(Carbon::now())) {
            return redirect()->back()->withInput()->with('error', 'Please choose a future appointment time.');
        }

        $scheduledClosure = $workflow->activeClosure($selectedDateTime);
        if ($scheduledClosure) {
            $reopening = $scheduledClosure['ends_at']
                ? ' Reopening is expected on ' . $scheduledClosure['ends_at']->format('M d, Y g:i A') . '.'
                : '';

            return redirect()->back()->withInput()->with(
                'error',
                'That appointment time falls within a temporary clinic closure.' . $reopening . ' Please choose another schedule.'
            );
        }

        $bookingError = null;
        try {
            $appointment = DB::transaction(function () use (
                $appointmentScheduling,
                $request,
                $user,
                $studentContext,
                $appointmentIdentifier,
                $workflow,
                &$bookingError
            ) {
                $appointmentScheduling->lockSchedule();

                if ($this->activeAppointmentsForUser($user, $studentContext, $appointmentIdentifier)->exists()) {
                    $bookingError = 'You already have an active appointment. Please wait until it is completed or cancelled before booking another.';
                    return null;
                }

                if ($appointmentScheduling->hasReservedSlot($request->date, $request->time)) {
                    $bookingError = 'That time slot is already taken. Please choose another time.';
                    return null;
                }

                if ($appointmentScheduling->dailyAppointmentCount($request->date) >= 10) {
                    $bookingError = 'Fully booked for this date. Please choose another date.';
                    return null;
                }

                $appointment = new Appointment();
                $appointment->apt_id = Appointment::generateAppointmentNumber(now(), 'online');
                $appointment->user_id = $user->id;
                $appointment->student_id = $studentContext['student_id'] ?: ($user->student_id ?: $appointmentIdentifier);
                $appointment->student_number = $appointmentIdentifier;
                $appointment->name = $user->name;
                $appointment->email = $user->email;
                $appointment->date = $request->date;
                $appointment->time = $request->time;
                $appointment->service = $request->service;
                $autoApproved = $workflow->settings()->auto_approve;
                $appointment->status = $autoApproved ? 'Approved' : 'Pending';
                $appointment->approved_at = $autoApproved ? now() : null;
                $appointment->reason = $request->reason;
                $appointment->type = 'online';
                $appointment->user_type = Appointment::normalizeUserType($user->user_role);
                $appointment->save();

                return $appointment;
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            Log::error('Appointment booking failed', array_merge([
                'user_id' => $user->id,
            ], SensitiveLogRedactor::exceptionContext($exception)));

            return redirect()->back()->withInput()->with(
                'error',
                'We could not submit your appointment right now. Your details were kept. Please try again.'
            );
        }

        if ($bookingError !== null) {
            return redirect()->back()->withInput()->with('error', $bookingError);
        }

        app(\App\Services\AdminAppointmentAlertMailer::class)->sendNewAppointmentAlert($appointment);
        app(StudentNotificationMailer::class)->sendAppointmentNotice($user, $appointment, 'booked');

        $successMessage = $appointment->status === 'Approved'
            ? 'Appointment booked and approved automatically.'
            : 'Appointment request submitted! Please wait for admin approval.';

        return redirect()->back()
            ->with('success', $successMessage)
            ->with('appointment_confirmation', [
                'apt_id' => $appointment->apt_id,
                'service' => $appointment->service,
                'date' => Carbon::parse($appointment->date)->format('M d, Y'),
                'time' => Carbon::parse($appointment->time)->format('g:i A'),
                'status' => $appointment->status,
            ]);
    }

    public function availability(Request $request)
    {
        $workflow = app(ClinicWorkflowService::class);
        $closure = $workflow->activeClosure();
        if ($closure) {
            return response()->json([
                'date' => (string) $request->query('date', ''),
                'available' => false,
                'reason' => 'clinic_temporarily_closed',
                'message' => $closure['message'],
                'slots' => [],
            ], 423);
        }

        $request->validate([
            'date' => 'required|date_format:Y-m-d',
        ]);

        $selectedDate = Carbon::parse($request->date)->startOfDay();
        $today = Carbon::today();

        if ($selectedDate->lt($today)) {
            return response()->json([
                'date' => $selectedDate->toDateString(),
                'available' => false,
                'reason' => 'past_date',
                'message' => 'Past dates are not available.',
                'slots' => [],
            ]);
        }

        if ($selectedDate->isWeekend()) {
            return response()->json([
                'date' => $selectedDate->toDateString(),
                'available' => false,
                'reason' => 'weekend',
                'message' => 'Appointments are available from Monday to Friday only.',
                'slots' => [],
            ]);
        }

        $appointmentScheduling = app(\App\Services\AppointmentSchedulingService::class);
        $takenTimes = Appointment::whereDate('date', $selectedDate->toDateString())
            ->whereIn('status', Appointment::ACTIVE_BOOKING_STATUSES)
            ->pluck('time')
            ->map(function ($time) {
                return Carbon::parse($time)->format('H:i');
            })
            ->values()
            ->all();

        $dailyBookedCount = $appointmentScheduling->dailyAppointmentCount($selectedDate->toDateString());

        if ($dailyBookedCount >= 10) {
            return response()->json([
                'date' => $selectedDate->toDateString(),
                'available' => false,
                'reason' => 'fully_booked',
                'message' => 'This date is fully booked.',
                'slots' => [],
            ]);
        }

        $takenLookup = array_fill_keys($takenTimes, true);
        $slots = [];
        $now = Carbon::now();
        $dailyCount = 0;
        $closureBlockedCount = 0;
        $workflow = app(ClinicWorkflowService::class);

        foreach ($appointmentScheduling->bookableTimeSlots() as $slotValue) {
            $slotTime = Carbon::createFromFormat('H:i', $slotValue);
            $slotDateTime = Carbon::parse($selectedDate->toDateString() . ' ' . $slotValue);
            $isTaken = isset($takenLookup[$slotValue]);
            $isPastTime = $slotDateTime->lt($now);
            $isClosureBlocked = $workflow->activeClosure($slotDateTime) !== null;
            $isAvailable = !$isTaken && !$isPastTime && !$isClosureBlocked;

            if ($isClosureBlocked) {
                $closureBlockedCount++;
            }

            if ($isAvailable) {
                $dailyCount++;
            }

            $slots[] = [
                'value' => $slotValue,
                'label' => $slotTime->format('g:i A'),
                'available' => $isAvailable,
            ];
        }

        return response()->json([
            'date' => $selectedDate->toDateString(),
            'available' => $dailyCount > 0,
            'reason' => $dailyCount > 0 ? null : ($closureBlockedCount > 0 ? 'clinic_closure' : 'fully_booked'),
            'message' => $dailyCount > 0
                ? null
                : ($closureBlockedCount > 0
                    ? 'No appointments are available during the temporary clinic closure. Please choose a schedule after reopening.'
                    : 'No available time slots for this date.'),
            'slots' => $slots,
        ]);
    }
    // -------------------------------
    // 4. STUDENT ACCOUNT
    // -------------------------------
public function account(Request $request)
{
    Appointment::expireOverduePending();

    // 1. Kunin ang logged-in user. Kung walang session, redirect sa login page.
    $user = Auth::user();

    if (!$user) {
        // Imbis na gumawa ng guest, force login natin para stable ang testing
        return redirect('/login-as-student')->with('error', 'Please login first.');
    }

    $user->load(array_values(array_filter([
        'healthProfile',
        'employeeHealthProfile',
        Schema::hasTable('dependents_profiles') ? 'dependentProfile' : null,
        Schema::hasTable('guest_profiles') ? 'guestProfile' : null,
        'adminProfile',
    ])));

    // 2. Kunin ang appointments ng SPECIFIC user na naka-login
    $appointments = Appointment::where('user_id', $user->id)
                                ->orderBy('updated_at', 'desc')
                                ->get();

    // 3. Stats calculation
    $pendingCount   = $appointments->where('status', 'Pending')->count();
    $approvedCount  = $appointments->where('status', 'Approved')->count();
    $completedCount = $appointments->where('status', 'Completed')->count();
    $cancelledCount = $appointments->where('status', 'Cancelled')->count();
    $rejectedCount = $appointments->where('status', 'Rejected')->count();

    // 4. Notification Logic
    $notifications = collect($this->getStudentNotifications($user))->values();
    $notificationFilter = strtolower(trim((string) $request->query('filter', 'all')));
    $allowedNotificationFilters = ['all', 'unread', 'appointments', 'health-records', 'announcements', 'system'];
    if (!in_array($notificationFilter, $allowedNotificationFilters, true)) {
        $notificationFilter = 'all';
    }

    $notificationCounts = [
        'total' => $notifications->count(),
        'unread' => $notifications->where('is_unread', true)->count(),
        'appointments' => $notifications->where('category', 'appointments')->count(),
        'health-records' => $notifications->where('category', 'health-records')->count(),
        'announcements' => $notifications->where('category', 'announcements')->count(),
        'system' => $notifications->where('category', 'system')->count(),
    ];

    $filteredNotifications = $notifications
        ->when($notificationFilter === 'unread', fn ($items) => $items->where('is_unread', true))
        ->when(
            !in_array($notificationFilter, ['all', 'unread'], true),
            fn ($items) => $items->where('category', $notificationFilter)
        )
        ->values();
    $notificationPageName = 'notification_page';
    $notificationLastPage = max(1, (int) ceil($filteredNotifications->count() / 5));
    $notificationCurrentPage = min(
        $notificationLastPage,
        max(1, (int) $request->query($notificationPageName, 1))
    );
    $notificationPaginator = new \Illuminate\Pagination\LengthAwarePaginator(
        $filteredNotifications->forPage($notificationCurrentPage, 5)->values(),
        $filteredNotifications->count(),
        5,
        $notificationCurrentPage,
        [
            'path' => $request->url(),
            'pageName' => $notificationPageName,
        ]
    );
    $notificationPaginator->appends(array_merge(
        $request->except($notificationPageName),
        ['view' => 'notifications', 'filter' => $notificationFilter]
    ));
    $studentUsesDependentProfile = $this->isDependentProfileUser($user);
    $studentUsesEmployeeHealthForm = !$studentUsesDependentProfile && $this->shouldUseEmployeeHealthForm($user);
    // Requirements follow current information, not the approved display snapshot below.
    $currentPwdRequirement = ($studentUsesEmployeeHealthForm
        ? $user->employeeHealthProfile
        : $user->healthProfile)?->only(['has_disability', 'pwd_id_proof']) ?? [];
    $hasSubmittedEmployeeHealthProfile = $this->hasSubmittedEmployeeHealthProfile($user);
    $hasSubmittedDependentProfile = $this->hasSubmittedDependentProfile($user);
    $hasSubmittedHealthProfile = $studentUsesEmployeeHealthForm
        ? $hasSubmittedEmployeeHealthProfile
        : ($studentUsesDependentProfile ? $hasSubmittedDependentProfile : $this->hasSubmittedHealthProfile($user));
    $canUpdateLadderizedStudentNumber = $this->canUpdateLadderizedStudentNumber($user);
    $pendingHealthFormRequest = HealthFormSubmission::query()
        ->where('user_id', $user->id)
        ->where('status', HealthFormSubmission::STATUS_REQUESTED)
        ->latest('requested_at')
        ->first();
    $healthFormSubmissions = HealthFormSubmission::query()
        ->where('user_id', $user->id)
        ->latest('id')
        ->get();
    if (trim((string) $request->query('view')) === 'health-record' && !$studentUsesEmployeeHealthForm) {
        $latestApprovedHealthForm = $healthFormSubmissions->first(fn (HealthFormSubmission $submission) => in_array(
            $submission->status,
            [HealthFormSubmission::STATUS_APPROVED, 'Approved'],
            true
        ) && filled($submission->approved_at));
        $healthProfile = $user->healthProfile;

        if ($latestApprovedHealthForm
            && $healthProfile
            && !$healthProfile->clearance_revoked_at
            && !in_array($healthProfile->pullout_status, [HealthProfile::PULLOUT_PENDING, HealthProfile::PULLOUT_COMPLETED], true)
            && strcasecmp(trim((string) $healthProfile->clearance_status), 'Withdrawn') !== 0) {
            app(HealthProfileSnapshotService::class)->applySubmissionSnapshot(
                $healthProfile,
                $latestApprovedHealthForm,
                $user
            );
        }
    }

    // 5. Return view user
    $linkedAdminProfile = $this->resolveLinkedAdminProfile($user);
    $accountProfileData = $this->buildHealthFormPrefill($user, $linkedAdminProfile, $user->healthProfile);
    $guestProfile = $user->clinicAccountTypeKey() === 'guest' ? $user->guestProfile : null;
    if ($guestProfile) {
        $accountProfileData = array_merge($accountProfileData, [
            'student_number' => '',
            'employee_number' => '',
            'id_number' => trim((string) $guestProfile->id_number),
            'first_name' => trim((string) $guestProfile->first_name),
            'middle_name' => trim((string) $guestProfile->middle_name),
            'last_name' => trim((string) $guestProfile->last_name),
            'suffix_name' => trim((string) $guestProfile->suffix_name),
            'full_name' => $this->formatDisplayNameParts($guestProfile->first_name, $guestProfile->middle_name, $guestProfile->last_name, $guestProfile->suffix_name),
            'email' => trim((string) $guestProfile->email),
            'contact_number' => trim((string) $guestProfile->contact_no),
            'home_address' => trim((string) $guestProfile->home_address),
            'guardian_name' => trim((string) $guestProfile->emergency_contact_name),
            'cellphone' => trim((string) $guestProfile->emergency_contact_no),
            'birthday' => $this->normalizeDateValue($guestProfile->birthday),
            'age' => trim((string) $guestProfile->age),
            'sex' => trim((string) $guestProfile->sex),
            'civil_status' => trim((string) $guestProfile->civil_status),
            'course_college' => '', 'year' => '', 'section' => '', 'office' => '',
        ]);
    } elseif ($studentUsesDependentProfile) {
        $dependentProfile = $user->dependentProfile;
        $dependentFirstName = trim((string) (optional($dependentProfile)->first_name ?? $user->first_name ?? ''));
        $dependentMiddleName = $this->normalizeOptionalNamePart(optional($dependentProfile)->middle_name ?? $user->middle_name ?? null);
        $dependentLastName = trim((string) (optional($dependentProfile)->last_name ?? $user->last_name ?? ''));
        $dependentSuffixName = trim((string) (optional($dependentProfile)->suffix_name ?? $user->suffix_name ?? ''));
        $accountProfileData = array_merge($accountProfileData, [
            'student_number' => '',
            'employee_number' => trim((string) (optional($dependentProfile)->id_number ?? '')),
            'first_name' => $dependentFirstName,
            'middle_name' => $dependentMiddleName ?? '',
            'last_name' => $dependentLastName,
            'suffix_name' => $dependentSuffixName,
            'full_name' => $this->formatDisplayNameParts(
                $dependentFirstName,
                $dependentMiddleName,
                $dependentLastName,
                $dependentSuffixName
            ),
            'email' => trim((string) (optional($dependentProfile)->email ?? $user->email ?? '')),
            'course_college' => '',
            'year' => '',
            'section' => '',
            'contact_number' => trim((string) (optional($dependentProfile)->contact_no ?? $user->contact_no ?? '')),
            'home_address' => trim((string) optional($dependentProfile)->home_address),
            'guardian_name' => trim((string) optional($dependentProfile)->emergency_contact_name),
            'emergency_contact_relationship' => trim((string) optional($dependentProfile)->emergency_contact_relationship),
            'cellphone' => trim((string) optional($dependentProfile)->emergency_contact_no),
            'birthday' => $this->normalizeDateValue(optional($dependentProfile)->birthday ?? $user->DOB ?? ''),
            'age' => trim((string) optional($dependentProfile)->age),
            'sex' => trim((string) (optional($dependentProfile)->sex ?? $user->gender ?? '')),
            'civil_status' => trim((string) optional($dependentProfile)->civil_status),
            'office' => '',
        ]);
    } elseif ($studentUsesEmployeeHealthForm) {
        $employeeProfileData = $this->buildEmployeeHealthFormPrefill($user, $user->employeeHealthProfile);
        $employeeMiddleName = $this->normalizeOptionalNamePart($employeeProfileData['middle_name'] ?? null);
        $employeeFirstName = trim((string) ($employeeProfileData['first_name'] ?? $user->first_name ?? ''));
        $employeeLastName = trim((string) ($employeeProfileData['last_name'] ?? $user->last_name ?? ''));
        $accountProfileData = array_merge($accountProfileData, [
            'student_number' => '',
            'employee_number' => trim((string) ($employeeProfileData['employee_number'] ?? $user->employee_number ?? '')),
            'id_number' => trim((string) ($employeeProfileData['id_number'] ?? '')),
            'first_name' => $employeeFirstName,
            'middle_name' => $employeeMiddleName ?? '',
            'last_name' => $employeeLastName,
            'suffix_name' => trim((string) ($employeeProfileData['suffix_name'] ?? $user->suffix_name ?? '')),
            'full_name' => $this->formatDisplayNameParts(
                $employeeFirstName,
                $employeeMiddleName,
                $employeeLastName,
                trim((string) ($employeeProfileData['suffix_name'] ?? $user->suffix_name ?? ''))
            ),
            'email' => trim((string) ($employeeProfileData['email'] ?? $user->email ?? '')),
            'course_college' => trim((string) ($employeeProfileData['course_college'] ?? '')),
            'year' => trim((string) ($employeeProfileData['school_year'] ?? '')),
            'section' => '',
            'contact_number' => trim((string) ($employeeProfileData['contact_no'] ?? $user->contact_no ?? '')),
            'home_address' => trim(implode(', ', array_filter([
                $employeeProfileData['street_address'] ?? '',
                $employeeProfileData['barangay'] ?? '',
                $employeeProfileData['city_municipality'] ?? '',
                $employeeProfileData['province'] ?? '',
            ]))),
            'guardian_name' => trim((string) ($employeeProfileData['emergency_contact_person'] ?? '')),
            'emergency_contact_relationship' => trim((string) ($employeeProfileData['emergency_contact_relationship'] ?? '')),
            'cellphone' => trim((string) ($employeeProfileData['emergency_contact_no'] ?? '')),
            'birthday' => trim((string) ($employeeProfileData['birthday'] ?? '')),
            'age' => trim((string) ($employeeProfileData['age'] ?? '')),
            'sex' => trim((string) ($employeeProfileData['sex'] ?? '')),
            'civil_status' => trim((string) ($employeeProfileData['civil_status'] ?? '')),
            'office' => trim((string) ($employeeProfileData['office'] ?? '')),
        ]);
    }

    // These fields belong to the submitted clinic Health Profile for now.
    $profileSource = $studentUsesEmployeeHealthForm
        ? $user->employeeHealthProfile
        : ($guestProfile ?: ($studentUsesDependentProfile ? $user->dependentProfile : $user->healthProfile));
    $profileBirthday = trim((string) (optional($profileSource)->birthday ?: $user->DOB));
    $profileAge = optional($profileSource)->age;
    if ($profileBirthday !== '') {
        try {
            $profileAge = Carbon::parse($profileBirthday)->age;
        } catch (\Throwable $exception) { /* Keep the saved age if the birthday is invalid. */ }
    }
    $accountProfileData['birthday'] = $profileBirthday;
    $accountProfileData['age'] = $profileAge;
    $accountProfileData['sex'] = trim((string) (optional($profileSource)->sex ?: $user->gender));
    $accountProfileData['civil_status'] = trim((string) optional($profileSource)->civil_status);
    $accountProfileData['home_address'] = trim((string) optional($profileSource)->home_address) ?: ($accountProfileData['home_address'] ?? '');
    $accountProfileData['guardian_name'] = trim((string) (
        optional($profileSource)->guardian_name
        ?? optional($profileSource)->emergency_contact_person
        ?? optional($profileSource)->emergency_contact_name
    )) ?: ($accountProfileData['guardian_name'] ?? '');
    $accountProfileData['cellphone'] = trim((string) (
        optional($profileSource)->cellphone
        ?? optional($profileSource)->emergency_contact_no
    )) ?: ($accountProfileData['cellphone'] ?? '');
    $accountProfileData['emergency_contact_relationship'] = trim((string) optional($profileSource)->emergency_contact_relationship);
    $accountProfileData['contact_number'] = trim((string) ($user->contact_no ?? '')) ?: ($accountProfileData['contact_number'] ?? '');

    $guisisAccountData = $this->buildGuisisAccountData($user);
    if (!$studentUsesEmployeeHealthForm && ($guisisAccountData['available'] ?? false)) {
        foreach ([
            'student_number',
            'first_name',
            'middle_name',
            'last_name',
            'suffix_name',
            'full_name',
            'email',
            'course_college',
            'year',
            'section',
        ] as $key) {
            // GUISIS is authoritative for account information. Assign blank
            // values too, so stale clinic-form data is not shown as GUISIS data.
            $accountProfileData[$key] = trim((string) ($guisisAccountData[$key] ?? ''));
        }
    }

    $hasLocalProfileData = collect([
        $accountProfileData['birthday'] ?? '',
        $accountProfileData['sex'] ?? '',
        $accountProfileData['civil_status'] ?? '',
        $accountProfileData['home_address'] ?? '',
        $accountProfileData['guardian_name'] ?? '',
        $accountProfileData['cellphone'] ?? '',
        $accountProfileData['reference_number'] ?? '',
        optional($linkedAdminProfile)->office ?? '',
    ])->contains(fn ($value) => trim((string) $value) !== '');

    $isEnrolled = (bool) ($guisisAccountData['available'] ?? false)
        || trim((string) ($accountProfileData['student_number'] ?? '')) !== ''
        || (bool) $user->is_health_profile_completed
        || $hasLocalProfileData;
    $accountView = in_array((string) $request->query('view', 'profile'), ['profile', 'health-record', 'notifications'], true)
        ? (string) $request->query('view', 'profile')
        : 'profile';

    if ($accountView === 'health-record' && $studentUsesEmployeeHealthForm && $user->employeeHealthProfile) {
        $this->ensureEmployeeHealthDeclaration($user->employeeHealthProfile, $user);
    }

    return view('student.account', compact(
        'user', 
        'appointments', 
        'pendingCount', 
        'approvedCount', 
        'completedCount', 
        'cancelledCount', 
        'rejectedCount',
        'notifications',
        'notificationFilter',
        'notificationCounts',
        'notificationPaginator',
        'linkedAdminProfile',
        'hasSubmittedHealthProfile',
        'hasSubmittedEmployeeHealthProfile',
        'studentUsesEmployeeHealthForm',
        'currentPwdRequirement',
        'canUpdateLadderizedStudentNumber',
        'accountProfileData',
        'guisisAccountData',
        'isEnrolled',
        'accountView',
        'pendingHealthFormRequest',
        'healthFormSubmissions'
    ));
}

    public function showStudentHealthRecordDocument(string $document)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::guard('student')->user() ?: Auth::user();
        if ($user) {
            $user = User::with(['adminProfile'])->find($user->id);
        }
        abort_unless($user, 403);

        $usesEmployeeHealthForm = $this->shouldUseEmployeeHealthForm($user);

        $allowedDocuments = [
            'health_form',
            'medical_certificate',
            'chest_xray_result',
            'student_photo',
            'profile_photo',
            'health_declaration',
            'pwd_id_proof',
            'medical_assessment_upload',
        ];

        abort_unless(in_array($document, $allowedDocuments, true), 404);

        if ($document === 'profile_photo') {
            $path = ltrim((string) ($user->profile_photo ?? ''), '/');
            abort_if($path === '' || !$this->healthFiles()->exists($path), 404, 'Profile photo not found.');

            $disk = $this->healthFiles();

            return $disk->fileResponse($path, [
                'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
                'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
            ]);
        }

        if ($usesEmployeeHealthForm) {
            $employeeProfile = EmployeeHealthProfile::query()->where('user_id', $user->id)->firstOrFail();

            if ($document === 'health_form') {
                $path = ltrim((string) $employeeProfile->staff_health_form_pdf_path, '/');
                $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;

                if ($path !== '' && $this->healthFiles()->exists($path)) {
                    return $this->healthFiles()->fileResponse($path, [
                        'Content-Type' => 'application/pdf',
                        'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
                        'X-Content-Type-Options' => 'nosniff',
                        'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                        'Pragma' => 'no-cache',
                        'Expires' => '0',
                    ]);
                }

                $employeeProfile->loadMissing('user');
                $pdf = Pdf::loadView('student.print_employee_health_form', [
                    'user' => $employeeProfile->user,
                    'employeeProfile' => $employeeProfile,
                    'pdfMode' => true,
                ])->setPaper([0, 0, 612, 936]);

                $identifier = trim((string) ($employeeProfile->employee_number ?: $employeeProfile->user?->employee_number ?: $employeeProfile->id));
                $fileName = 'health-examination-record-' . (preg_replace('/[^A-Za-z0-9\-_]+/', '-', $identifier) ?: $employeeProfile->id) . '.pdf';

                return $pdf->stream($fileName, [
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                    'Pragma' => 'no-cache',
                    'Expires' => '0',
                ]);
            }

            $employeeDocumentMap = [
                'medical_certificate' => 'medical_certificate',
                'chest_xray_result' => 'chest_xray_document',
                'student_photo' => 'student_photo',
                'health_declaration' => 'health_declaration',
                'pwd_id_proof' => 'pwd_id_proof',
            ];

            abort_unless(isset($employeeDocumentMap[$document]), 404);

            if ($document === 'health_declaration') {
                $this->ensureEmployeeHealthDeclaration($employeeProfile, $user);
            }

            $path = ltrim((string) $employeeProfile->{$employeeDocumentMap[$document]}, '/');
            $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;

            abort_if($path === '' || !$this->healthFiles()->exists($path), 404, 'Uploaded document not found.');

            $disk = $this->healthFiles();
            $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
            $filename = basename($path);

            return $disk->fileResponse($path, [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="' . str_replace('"', '', $filename) . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
            ]);
        }

        $healthProfile = HealthProfile::query()->where('user_id', $user->id)->firstOrFail();

        if ($document === 'health_form') {
            $submission = $this->latestHealthFormSubmissionForProfile($healthProfile);
            $path = ltrim((string) ($submission?->pdf_path ?? ''), '/');
            $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;

            $healthProfileStatus = strtolower(trim((string) $healthProfile->clearance_status));
            $canCreateApprovedFallback = in_array($healthProfileStatus, ['approved', 'issued', 'fully cleared'], true);
            if (($path === '' || !$this->healthFiles()->exists($path)) && $healthProfile->user && $canCreateApprovedFallback) {
                try {
                    $submission = app(HealthFormPdfSnapshotService::class)->ensureApprovedSnapshot($healthProfile->fresh('user'));
                    $path = ltrim((string) ($submission?->pdf_path ?? ''), '/');
                    $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;
                } catch (\Throwable $exception) {
                    \Log::warning('Unable to create fallback Health Form PDF snapshot for student health record.', [
                        'health_profile_id' => $healthProfile->id,
                        ...SensitiveLogRedactor::exceptionContext($exception),
                    ]);
                }
            }

            if ($path !== '' && $this->healthFiles()->exists($path)) {
                return $this->healthFiles()->fileResponse($path, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                    'Pragma' => 'no-cache',
                    'Expires' => '0',
                ]);
            }

            return $this->printHealthForm();
        }

        if ($document === 'health_declaration') {
            $path = ltrim((string) $healthProfile->health_declaration, '/');
            $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;
            if ($path !== '' && $this->healthFiles()->exists($path)) {
                $disk = $this->healthFiles();
                $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';

                return $disk->fileResponse($path, [
                    'Content-Type' => $mimeType,
                    'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                    'Pragma' => 'no-cache',
                ]);
            }

            abort_unless($this->shouldGenerateStudentDeclarationTemplate($healthProfile), 404, 'Uploaded document not found.');

            $healthProfile->loadMissing('user');
            $user = $healthProfile->user;

            $categorySelected = trim((string) ($healthProfile->health_form_category ?? ''));
            if ($categorySelected === '') {
                $categorySelected = 'Student';
            }
            $declarationAccountType = $user?->clinicAccountTypeKey() ?: 'student';
            $declarationType = $declarationAccountType === 'applicant'
                ? $user?->applicant_type
                : $user?->student_type;
            $declarationPurpose = $this->studentDeclarationPurposeText(
                $categorySelected,
                $declarationType,
                $declarationAccountType
            );
            $purposeUnderline1 = $declarationPurpose['purpose'];
            $purposeUnderline2 = $declarationPurpose['endorsement'];

            $studentFullName = trim(implode(' ', array_filter([
                $user?->first_name,
                $user?->middle_name,
                $user?->last_name,
                $user?->suffix_name,
            ]))) ?: ($user?->name ?? '');

            $digitalSignaturePath = ltrim((string) ($healthProfile->digital_signature ?? ''), '/');
            $studentSignatureSrc = $digitalSignaturePath !== '' && $this->healthFiles()->exists($digitalSignaturePath)
                ? app(\App\Services\StoredImageDataUri::class)->fromStorage($digitalSignaturePath)
                : null;

            $isMinorStudent = (int) ($healthProfile->age ?? 0) < 18;
            $guardianSignaturePath = Schema::hasColumn('health_profiles', 'guardian_signature')
                ? ltrim((string) ($healthProfile->guardian_signature ?? ''), '/')
                : '';
            $guardianSignatureSrc = $isMinorStudent && $guardianSignaturePath !== '' && $this->healthFiles()->exists($guardianSignaturePath)
                ? app(\App\Services\StoredImageDataUri::class)->fromStorage($guardianSignaturePath)
                : null;

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('student.print_declaration_form', [
                'user' => $user,
                'studentFullName' => $studentFullName,
                'studentNumber' => $healthProfile->student_number ?: $healthProfile->reference_number,
                'course' => $healthProfile->course_college,
                'age' => $healthProfile->age,
                'guardianName' => $healthProfile->guardian_name,
                'isMinor' => $isMinorStudent,
                'categorySelected' => $categorySelected,
                'purposeUnderline1' => $purposeUnderline1,
                'purposeUnderline2' => $purposeUnderline2,
                'studentSignatureSrc' => $studentSignatureSrc,
                'guardianSignatureSrc' => $guardianSignatureSrc,
                'signatureDate' => optional($healthProfile->updated_at)->format('m/d/Y') ?: now()->format('m/d/Y'),
                'remarks' => '',
            ])->setPaper('letter', 'portrait');

            return $pdf->stream('declaration-form-' . ($healthProfile->student_number ?: $healthProfile->id) . '.pdf', [
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
        }

        $path = ltrim((string) $healthProfile->{$document}, '/');
        $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;

        abort_if($path === '' || !$this->healthFiles()->exists($path), 404, 'Uploaded document not found.');

        $disk = $this->healthFiles();
        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
        $filename = basename($path);

        return $disk->fileResponse($path, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="' . str_replace('"', '', $filename) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function showStudentHealthRecordSignature()
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::guard('student')->user() ?: Auth::user();
        abort_unless($user, 403);

        $usesEmployeeHealthForm = $this->shouldUseEmployeeHealthForm($user);
        $profile = $usesEmployeeHealthForm
            ? EmployeeHealthProfile::query()->where('user_id', $user->id)->firstOrFail()
            : HealthProfile::query()->where('user_id', $user->id)->firstOrFail();
        $signatureValue = $usesEmployeeHealthForm
            ? trim((string) ($profile->uploaded_signature_path ?: $profile->staff_signature))
            : trim((string) $profile->digital_signature);

        if (str_starts_with($signatureValue, 'data:image/')) {
            if (!preg_match('/^data:image\/(png|jpe?g);base64,(.+)$/s', $signatureValue, $matches)) {
                abort(404);
            }
            $decodedSignature = base64_decode($matches[2], true);
            abort_if($decodedSignature === false || $decodedSignature === '', 404);
            $mimeType = strtolower($matches[1]) === 'png' ? 'image/png' : 'image/jpeg';

            return response($decodedSignature, 200, [
                'Content-Type' => $mimeType,
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
            ]);
        }

        $path = preg_replace('#^(?:public/)?storage/#', '', ltrim($signatureValue, '/')) ?? $signatureValue;
        abort_if($path === '' || !$this->healthFiles()->exists($path), 404);

        return $this->healthFiles()->fileResponse($path, [
            'Content-Type' => $this->healthFiles()->mimeType($path) ?: 'image/png',
            'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function resubmitHealthRecordRequirements(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$user) {
            return redirect('/login-as-student')->with('error', 'Please login first.');
        }

        $usesEmployeeHealthForm = $this->shouldUseEmployeeHealthForm($user);
        $healthProfile = $usesEmployeeHealthForm
            ? EmployeeHealthProfile::query()->where('user_id', $user->id)->first()
            : HealthProfile::query()->where('user_id', $user->id)->first();
        if (!$healthProfile) {
            return redirect('/student/account?view=health-record')
                ->with('error', 'Submit your health profile before uploading replacement requirements.');
        }

        $activeCorrectionRequest = $usesEmployeeHealthForm
            ? HealthProfileCorrectionRequest::query()
                ->where('user_id', $user->id)
                ->where('employee_health_profile_id', $healthProfile->id)
                ->active()
                ->latest('requested_at')
                ->latest('id')
                ->first()
            : $this->activeHealthProfileCorrectionRequest($healthProfile);
        $legacyRequiredDocuments = $usesEmployeeHealthForm
            ? $healthProfile->resubmission_required_fields
            : $healthProfile->resubmission_required_documents;
        $requiredDocuments = collect($activeCorrectionRequest?->required_documents ?? $legacyRequiredDocuments ?? [])
            ->filter()
            ->intersect(['student_photo', 'health_declaration', 'medical_certificate', 'chest_xray_result', 'pwd_id_proof'])
            ->values();

        $statusNormalized = strtolower(trim((string) $healthProfile->clearance_status));
        $approvedStatuses = $usesEmployeeHealthForm
            ? ['issued', 'fully cleared', 'approved', 'cleared']
            : ['issued', 'fully cleared'];
        $isApprovedStatus = in_array($statusNormalized, $approvedStatuses, true);
        $preserveApprovalHistory = !empty($healthProfile->verified_at)
            || !empty($healthProfile->approved_by_user_id)
            || $isApprovedStatus;
        $allowsResubmission = $statusNormalized === 'pending resubmission'
            || ($requiredDocuments->isNotEmpty() && (
                str_contains($statusNormalized, 'pending')
                || str_contains($statusNormalized, 'conditional')
                || $isApprovedStatus
            ));

        if (!$allowsResubmission || $requiredDocuments->isEmpty()) {
            return redirect('/student/account?view=health-record')
                ->with('error', 'There are no replacement requirements requested for this record.');
        }

        $pendingReasonBeforeUpload = trim((string) $healthProfile->pending_reason);
        $pendingReasonSearch = strtolower($pendingReasonBeforeUpload);
        $requiresManualComplianceAfterUpload = str_contains($pendingReasonSearch, 'others:')
            || str_contains($pendingReasonSearch, 'health information form')
            || str_contains($pendingReasonSearch, 'health form correction');

        $documentRules = [
            'student_photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', 'max:1024'],
            'health_declaration' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:1024'],
            'medical_certificate' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:2048'],
            'chest_xray_result' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:2048'],
            'pwd_id_proof' => ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:2048'],
        ];

        $attributeNames = [
            'student_photo' => '2x2 Student Photo',
            'health_declaration' => 'Health Declaration',
            'medical_certificate' => 'Medical Certificate',
            'chest_xray_result' => 'Chest X-ray Result',
            'pwd_id_proof' => 'PWD ID Proof',
        ];

        $rules = $requiredDocuments
            ->mapWithKeys(fn ($document) => [$document => $documentRules[$document]])
            ->all();

        if (collect(array_keys($request->allFiles()))->diff($requiredDocuments)->isNotEmpty()) {
            throw ValidationException::withMessages([
                $requiredDocuments->first() => 'Upload only the document or documents requested by the clinic.',
            ]);
        }

        $request->validate($rules, [], $attributeNames);

        $fieldMap = $usesEmployeeHealthForm
            ? [
                'student_photo' => 'student_photo',
                'health_declaration' => 'health_declaration',
                'medical_certificate' => 'medical_certificate',
                'chest_xray_result' => 'chest_xray_document',
                'pwd_id_proof' => 'pwd_id_proof',
            ]
            : [
                'student_photo' => 'student_photo',
                'health_declaration' => 'health_declaration',
                'medical_certificate' => 'medical_certificate',
                'chest_xray_result' => 'chest_xray_result',
                'pwd_id_proof' => 'pwd_id_proof',
            ];
        $storageFolders = $usesEmployeeHealthForm
            ? [
                'student_photo' => 'health_profile_employees/photos',
                'health_declaration' => 'health_profile_employees/health_declarations',
                'medical_certificate' => 'health_profile_employees/medical_certificates',
                'chest_xray_result' => 'health_profile_employees/chest_xray_documents',
                'pwd_id_proof' => 'health_profile_employees/pwd_id_proofs',
            ]
            : [
                'student_photo' => 'health_profiles/photos',
                'health_declaration' => 'health_profiles/health_declarations',
                'medical_certificate' => 'health_profiles/medical_certificates',
                'chest_xray_result' => 'health_profiles/chest_xray_results',
                'pwd_id_proof' => 'health_profiles/pwd_id_proofs',
            ];

        $storedPaths = [];
        $oldPaths = [];
        $resubmissionTransactionLevel = DB::transactionLevel();

        try {
            DB::beginTransaction();
            foreach ($requiredDocuments as $document) {
                if (!$request->hasFile($document)) {
                    continue;
                }

                $field = $fieldMap[$document];
                $oldPaths[$document] = ltrim((string) $healthProfile->{$field}, '/');
                $storedPaths[$document] = $this->healthFiles()->store(
                    $request->file($document),
                    $storageFolders[$document]
                );
            }

            foreach ($storedPaths as $document => $path) {
                $healthProfile->{$fieldMap[$document]} = $path;
            }

            $healthProfile->clearance_status = $requiresManualComplianceAfterUpload ? 'Pending/Conditional' : 'For Verification';
            $healthProfile->pending_reason = $requiresManualComplianceAfterUpload ? $pendingReasonBeforeUpload : null;
            $healthProfile->documents_valid = false;
            if (!$preserveApprovalHistory) {
                $healthProfile->verified_at = null;
                $healthProfile->approved_by_user_id = null;
            }
            if ($usesEmployeeHealthForm) {
                $healthProfile->resubmission_required_fields = null;
            } else {
                $healthProfile->resubmission_required_documents = null;
            }
            $healthProfile->resubmission_requested_at = null;
            $healthProfile->resubmitted_at = now();
            $healthProfile->save();

            $reviewSubmission = app(\App\Services\HealthFormDocumentAttachmentService::class)->updateExisting(
                $healthProfile,
                array_map(fn ($document) => $fieldMap[$document], array_keys($storedPaths)),
                $activeCorrectionRequest,
                $preserveApprovalHistory
            );

            if ($activeCorrectionRequest) {
                $metadata = is_array($activeCorrectionRequest->metadata) ? $activeCorrectionRequest->metadata : [];
                $metadata['uploaded_documents'] = $storedPaths;
                $metadata['legacy_health_profile_updated'] = true;
                if ($reviewSubmission) {
                    $activeCorrectionRequest->health_form_submission_id = $reviewSubmission->id;
                }

                if ($activeCorrectionRequest->type === HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION) {
                    $activeCorrectionRequest->forceFill([
                        'required_documents' => [],
                        'submitted_at' => now(),
                        'metadata' => $metadata,
                    ])->save();
                } else {
                    $activeCorrectionRequest->forceFill([
                        'status' => HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                        'submitted_at' => now(),
                        'metadata' => $metadata,
                    ])->save();
                }
            }

            if (!$preserveApprovalHistory) {
                $user->is_health_profile_completed = 0;
                $user->save();
            }

            \App\Models\ActivityLog::create([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'action' => 'Health Requirements Resubmitted',
                'description' => ($usesEmployeeHealthForm ? 'Employee' : 'Student') . ' uploaded replacement health profile requirement files.',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            DB::commit();
            if (!$usesEmployeeHealthForm) {
                foreach ($oldPaths as $oldPath) {
                    try {
                        $this->deleteHealthFileIfUnreferenced($oldPath);
                    } catch (\Throwable $cleanupException) {
                        Log::warning('Unable to clean up a replaced requirement file.', ['profile_id' => $healthProfile->id]);
                    }
                }
            }

            $successMessage = $requiresManualComplianceAfterUpload
                ? 'Replacement files uploaded successfully. Your record remains pending compliance until the remaining correction is reviewed.'
                : 'Replacement requirement files uploaded successfully. Your record is back for clinic review.';

            return redirect('/student/account?view=health-record')
                ->with('success', $successMessage);
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > $resubmissionTransactionLevel) {
                DB::rollBack();
            }
            foreach ($storedPaths as $path) {
                if ($path && $this->healthFiles()->exists($path)) {
                    $this->healthFiles()->delete($path);
                }
            }

            Log::error('Health requirement resubmission failed', [
                'user_id' => $user->id,
                'profile_type' => $usesEmployeeHealthForm ? 'employee' : 'student',
                'profile_id' => $healthProfile->id,
                ...SensitiveLogRedactor::exceptionContext($e),
            ]);

            return back()->withInput()
                ->with('error', 'Unable to upload replacement files right now. Please try again.');
        }
    }

    public function cancelStudentHealthFormRequest(int $submissionId)
    {
        $user = Auth::guard('student')->user() ?: Auth::user();
        abort_unless($user, 403);

        $cancelled = DB::transaction(function () use ($submissionId, $user): bool {
            $submission = HealthFormSubmission::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($submissionId);

            if ($submission->status !== HealthFormSubmission::STATUS_REQUESTED) {
                return false;
            }

            $correctionRequest = HealthProfileCorrectionRequest::query()
                ->where('user_id', $user->id)
                ->where('health_profile_id', $submission->health_profile_id)
                ->where('type', HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)
                ->whereIn('status', [
                    HealthProfileCorrectionRequest::STATUS_PENDING,
                    HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                    HealthProfileCorrectionRequest::STATUS_UNDER_REVIEW,
                ])
                ->latest('requested_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (!$correctionRequest || $correctionRequest->status !== HealthProfileCorrectionRequest::STATUS_PENDING) {
                return false;
            }

            $hasFormSubmissionAfterRequest = HealthFormSubmission::query()
                ->where('user_id', $user->id)
                ->where('id', '>', $submission->id)
                ->whereIn('status', [
                    HealthFormSubmission::STATUS_SUBMITTED,
                    HealthFormSubmission::STATUS_APPROVED,
                    HealthFormSubmission::STATUS_NEEDS_CORRECTION,
                ])
                ->exists();
            if ($hasFormSubmissionAfterRequest) {
                return false;
            }

            $submission->forceFill([
                'status' => HealthFormSubmission::STATUS_CANCELLED,
                'status_changed_by_user_id' => $user->id,
            ])->save();

            $correctionRequest->forceFill([
                'status' => HealthProfileCorrectionRequest::STATUS_CANCELLED,
                'reviewed_at' => now(),
                'reviewed_by_user_id' => $user->id,
            ])->save();

            return true;
        });

        if (!$cancelled) {
            return redirect('/student/account?view=health-record')
                ->with('error', 'This Health Form request can no longer be cancelled because it has already been submitted or closed.');
        }

        \App\Models\ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => strtolower((string) $user->user_role),
            'action' => 'Health Form Request Cancelled',
            'module' => 'Health Records',
            'event_type' => 'student_health_form_request_cancelled',
            'description' => 'Student cancelled Health Form request #' . $submissionId . ' before submitting the form.',
            'route_name' => optional(request()->route())->getName(),
            'http_method' => request()->method(),
            'request_path' => '/' . ltrim((string) request()->path(), '/'),
            'status_code' => 200,
            'subject_type' => HealthFormSubmission::class,
            'subject_id' => (string) $submissionId,
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);

        return redirect('/student/account?view=health-record')
            ->with('success', 'Health Form request cancelled. Your approved health record was not changed.');
    }

    public function cancelStudentHealthRecordCorrectionRequest(int $correctionRequestId)
    {
        $user = Auth::guard('student')->user() ?: Auth::user();
        abort_unless($user, 403);

        $result = DB::transaction(function () use ($correctionRequestId, $user): string {
            $correctionRequest = HealthProfileCorrectionRequest::query()
                ->where('user_id', $user->id)
                ->where('type', HealthProfileCorrectionRequest::TYPE_FILE_CORRECTION)
                ->where('status', HealthProfileCorrectionRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->findOrFail($correctionRequestId);
            $metadata = is_array($correctionRequest->metadata) ? $correctionRequest->metadata : [];
            $previousState = $metadata['previous_profile_state'] ?? null;
            $profile = HealthProfile::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($correctionRequest->health_profile_id);

            $legacyApprovedFallback = !is_array($previousState);
            if ($legacyApprovedFallback) {
                $wasAlreadyIssued = (bool) ($metadata['was_already_issued']
                    ?? (in_array($profile->clearance_status, ['Issued', 'Fully Cleared'], true) && $profile->verified_at));
                if (!$wasAlreadyIssued || (bool) ($metadata['cleared_document_references'] ?? false)) {
                    return 'cannot_restore';
                }
            }

            $requestedAt = $correctionRequest->requested_at;
            if ($profile->resubmission_requested_at && $requestedAt
                && $profile->resubmission_requested_at->greaterThan($requestedAt->copy()->addSeconds(2))) {
                return 'superseded';
            }

            if ($legacyApprovedFallback) {
                $profile->resubmission_required_documents = null;
                $profile->resubmission_requested_at = null;
                $profile->resubmitted_at = null;
                $profile->pending_compliance_reminder_sent_at = null;
                $profile->pending_compliance_reminder_count = 0;
                if ($profile->pending_reason === $correctionRequest->admin_note) {
                    $profile->pending_reason = null;
                }
            } else {
                foreach ([
                    'clearance_status',
                    'pending_reason',
                    'documents_valid',
                    'resubmission_required_documents',
                    'resubmission_requested_at',
                    'resubmitted_at',
                    'pending_compliance_reminder_sent_at',
                    'pending_compliance_reminder_count',
                ] as $field) {
                    if (array_key_exists($field, $previousState)) {
                        $profile->{$field} = $previousState[$field];
                    }
                }
            }

            $documentColumns = [
                'student_photo',
                'health_declaration',
                'medical_certificate',
                'chest_xray_result',
                'pwd_id_proof',
            ];
            foreach ((array) ($metadata['cleared_document_values'] ?? []) as $column => $value) {
                if (in_array($column, $documentColumns, true)) {
                    $profile->{$column} = $value;
                }
            }
            $profile->save();

            if (!$legacyApprovedFallback && array_key_exists('is_health_profile_completed', $previousState)) {
                $user->is_health_profile_completed = $previousState['is_health_profile_completed'];
                $user->save();
            }

            $metadata['cancelled_by_user_id'] = $user->id;
            $metadata['cancelled_at'] = now()->toISOString();
            $correctionRequest->forceFill([
                'status' => HealthProfileCorrectionRequest::STATUS_CANCELLED,
                'reviewed_at' => now(),
                'reviewed_by_user_id' => $user->id,
                'metadata' => $metadata,
            ])->save();

            return 'cancelled';
        });

        if ($result !== 'cancelled') {
            $message = match ($result) {
                'cannot_restore' => 'This older document request cannot be cancelled online. Please contact the Medical Clinic.',
                'superseded' => 'A newer document request is already active, so this request was not cancelled.',
                default => 'This document request can no longer be cancelled because it has already been submitted or closed.',
            };

            return redirect('/student/account?view=health-record')->with('error', $message);
        }

        \App\Models\ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_role' => strtolower((string) $user->user_role),
            'action' => 'Document Resubmission Request Cancelled',
            'module' => 'Health Records',
            'event_type' => 'student_document_resubmission_cancelled',
            'description' => 'Student cancelled document resubmission request #' . $correctionRequestId . ' before uploading replacement files.',
            'route_name' => optional(request()->route())->getName(),
            'http_method' => request()->method(),
            'request_path' => '/' . ltrim((string) request()->path(), '/'),
            'status_code' => 200,
            'subject_type' => HealthProfileCorrectionRequest::class,
            'subject_id' => (string) $correctionRequestId,
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);

        return redirect('/student/account?view=health-record')
            ->with('success', 'Document resubmission request cancelled. Your existing approved files and clearance were restored.');
    }

    public function uploadHealthRecordDocuments(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::guard('student')->user() ?: Auth::user();
        if ($user) {
            $user = User::with(['adminProfile'])->find($user->id);
        }

        if (!$user) {
            return redirect('/login-as-student')->with('error', 'Please login first.');
        }

        $usesEmployeeHealthForm = $this->shouldUseEmployeeHealthForm($user);
        $healthProfile = $usesEmployeeHealthForm
            ? EmployeeHealthProfile::query()->where('user_id', $user->id)->first()
            : HealthProfile::query()->where('user_id', $user->id)->first();

        if (!$healthProfile) {
            return redirect('/student/account?view=health-record')
                ->with('error', 'Submit your health profile before uploading documents.');
        }

        $fieldMap = $usesEmployeeHealthForm
            ? [
                'student_photo' => 'student_photo',
                'health_declaration' => 'health_declaration',
                'medical_certificate' => 'medical_certificate',
                'chest_xray_result' => 'chest_xray_document',
                'pwd_id_proof' => 'pwd_id_proof',
            ]
            : [
                'student_photo' => 'student_photo',
                'health_declaration' => 'health_declaration',
                'medical_certificate' => 'medical_certificate',
                'chest_xray_result' => 'chest_xray_result',
                'pwd_id_proof' => 'pwd_id_proof',
            ];

        $documentRules = [
            'student_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', 'max:1024'],
            'health_declaration' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:1024'],
            'medical_certificate' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:2048'],
            'chest_xray_result' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:2048'],
            'pwd_id_proof' => ['nullable', 'file', 'mimes:pdf', 'extensions:pdf', 'max:2048'],
        ];

        $attributeNames = [
            'student_photo' => '2x2 Student Photo',
            'health_declaration' => 'Health Declaration',
            'medical_certificate' => 'Medical Certificate',
            'chest_xray_result' => 'Chest X-ray Result',
            'pwd_id_proof' => 'PWD ID Proof',
        ];

        $request->validate($documentRules, [], $attributeNames);

        if (collect(array_keys($request->allFiles()))->diff(array_keys($fieldMap))->isNotEmpty()) {
            throw ValidationException::withMessages([
                'student_photo' => 'Upload only the supported health-record documents shown in this form.',
            ]);
        }

        $uploadedDocuments = collect(array_keys($fieldMap))
            ->filter(fn ($document) => $request->hasFile($document))
            ->values();

        if ($uploadedDocuments->isEmpty()) {
            return redirect('/student/account?view=health-record')
                ->with('error', 'Please choose at least one document to upload.');
        }

        $storageFolders = $usesEmployeeHealthForm
            ? [
                'student_photo' => 'health_profile_employees/photos',
                'health_declaration' => 'health_profile_employees/health_declarations',
                'medical_certificate' => 'health_profile_employees/medical_certificates',
                'chest_xray_result' => 'health_profile_employees/chest_xray_documents',
                'pwd_id_proof' => 'health_profile_employees/pwd_id_proofs',
            ]
            : [
                'student_photo' => 'health_profiles/photos',
                'health_declaration' => 'health_profiles/health_declarations',
                'medical_certificate' => 'health_profiles/medical_certificates',
                'chest_xray_result' => 'health_profiles/chest_xray_results',
                'pwd_id_proof' => 'health_profiles/pwd_id_proofs',
            ];

        $storedPaths = [];
        $oldPaths = [];

        try {
            foreach ($uploadedDocuments as $document) {
                $field = $fieldMap[$document];
                $oldPaths[$field] = ltrim((string) $healthProfile->{$field}, '/');
                $storedPaths[$field] = $this->healthFiles()->store(
                    $request->file($document),
                    $storageFolders[$document]
                );
            }

            DB::transaction(function () use ($healthProfile, $storedPaths, $usesEmployeeHealthForm): void {
                foreach ($storedPaths as $field => $path) {
                    $healthProfile->{$field} = $path;
                }
                $healthProfile->save();
                if (!$usesEmployeeHealthForm && array_key_exists('pwd_id_proof', $storedPaths)) {
                    app(HealthProfileSnapshotService::class)->attachCurrentPwdProof($healthProfile);
                }
            });

            foreach ($oldPaths as $oldPath) {
                if ($usesEmployeeHealthForm) {
                    $oldPath = preg_replace('#^(?:public/)?storage/#', '', $oldPath) ?? $oldPath;
                    if ($oldPath !== '' && $this->healthFiles()->exists($oldPath)) {
                        $this->healthFiles()->delete($oldPath);
                    }
                } else {
                    $this->deleteHealthFileIfUnreferenced($oldPath);
                }
            }

            \App\Models\ActivityLog::create([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'action' => 'Health Record Documents Uploaded',
                'description' => 'User uploaded optional or missing health record document files.',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return redirect('/student/account?view=health-record')
                ->with('success', 'Health record document files uploaded successfully.');
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                if ($path && $this->healthFiles()->exists($path)) {
                    $this->healthFiles()->delete($path);
                }
            }

            Log::error('Health record document upload failed', [
                'user_id' => $user->id,
                'profile_type' => $usesEmployeeHealthForm ? 'employee' : 'student',
                'profile_id' => $healthProfile->id,
                ...SensitiveLogRedactor::exceptionContext($e),
            ]);

            return back()->withInput()
                ->with('error', 'Unable to upload health record documents right now. Please try again.');
        }
    }

    public function uploadHealthDeclaration(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$user) {
            return redirect('/login-as-student')->with('error', 'Please login first.');
        }

        $healthProfile = HealthProfile::query()->where('user_id', $user->id)->first();
        if (!$healthProfile) {
            return redirect('/student/account?view=health-record')
                ->with('error', 'Submit your health profile before uploading your Health Declaration.');
        }

        $request->validate([
            'health_declaration' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:1024'],
        ], [], [
            'health_declaration' => 'Health Declaration',
        ]);

        $oldPath = ltrim((string) $healthProfile->health_declaration, '/');

        try {
            $newPath = $this->healthFiles()->store(
                $request->file('health_declaration'),
                'health_profiles/health_declarations'
            );
            $healthProfile->health_declaration = $newPath;
            $healthProfile->save();

            $oldPath = preg_replace('#^(?:public/)?storage/#', '', $oldPath) ?? $oldPath;
            if ($oldPath !== '' && $this->healthFiles()->exists($oldPath)) {
                $this->healthFiles()->delete($oldPath);
            }

            \App\Models\ActivityLog::create([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'action' => 'Health Declaration Uploaded',
                'description' => 'Student uploaded a Health Declaration document.',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return redirect('/student/account?view=health-record')
                ->with('success', 'Health Declaration uploaded successfully.');
        } catch (\Throwable $e) {
            Log::error('Health Declaration upload failed', [
                'user_id' => $user->id,
                'health_profile_id' => $healthProfile->id,
                ...SensitiveLogRedactor::exceptionContext($e),
            ]);

            return back()->withInput()
                ->with('error', 'Unable to upload the Health Declaration right now. Please try again.');
        }
    }

    public function uploadHealthRecordSignature(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::guard('student')->user() ?: Auth::user();
        if ($user) {
            $user = User::with(['adminProfile'])->find($user->id);
        }
        if (!$user) {
            return redirect('/login-as-student')->with('error', 'Please login first.');
        }

        $usesEmployeeHealthForm = $this->shouldUseEmployeeHealthForm($user);
        $healthProfile = $usesEmployeeHealthForm
            ? EmployeeHealthProfile::query()->where('user_id', $user->id)->first()
            : HealthProfile::query()->where('user_id', $user->id)->first();

        if (!$healthProfile) {
            return redirect('/student/account?view=health-record')
                ->with('error', 'Submit your health profile before adding your e-signature.');
        }

        $hasExistingSignature = $usesEmployeeHealthForm
            ? filled($healthProfile->staff_signature) || filled($healthProfile->uploaded_signature_path)
            : filled($healthProfile->digital_signature);

        if ($hasExistingSignature && !$request->boolean('replace_existing')) {
            return redirect('/student/account?view=health-record')
                ->with('info', 'Your e-signature is already attached to your health record.');
        }

        $request->validate([
            'signature_method' => ['required', 'in:draw,upload'],
            'digital_signature_data' => ['nullable', 'string'],
            'digital_signature_upload' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'extensions:png,jpg,jpeg', 'max:1024'],
            'replace_existing' => ['nullable', 'boolean'],
        ]);

        $signatureMethod = (string) $request->input('signature_method', 'draw');
        if ($signatureMethod === 'draw' && trim((string) $request->input('digital_signature_data')) === '') {
            throw ValidationException::withMessages([
                'digital_signature_data' => 'Please draw your e-signature.',
            ]);
        }

        if ($signatureMethod === 'upload' && !$request->hasFile('digital_signature_upload')) {
            throw ValidationException::withMessages([
                'digital_signature_upload' => 'Please upload your e-signature file.',
            ]);
        }

        $oldPaths = [];

        try {
            if ($usesEmployeeHealthForm) {
                $oldPaths[] = trim((string) ($healthProfile->uploaded_signature_path ?: $healthProfile->staff_signature));
                if ($signatureMethod === 'upload') {
                    $healthProfile->uploaded_signature_path = $this->healthFiles()->store(
                        $request->file('digital_signature_upload'),
                        'health_profile_employees/signatures'
                    );
                    $healthProfile->staff_signature = null;
                    $healthProfile->signature_type = 'uploaded';
                } else {
                    $signatureData = trim((string) $request->input('digital_signature_data'));
                    if (!preg_match('/^data:image\/(png|jpe?g);base64,(.+)$/s', $signatureData, $signatureMatches)) {
                        throw ValidationException::withMessages([
                            'digital_signature_data' => 'Drawn e-signature is invalid. Please clear it and draw again.',
                        ]);
                    }

                    $decodedSignature = base64_decode($signatureMatches[2], true);
                    if ($decodedSignature === false || $decodedSignature === '') {
                        throw ValidationException::withMessages([
                            'digital_signature_data' => 'Drawn e-signature is empty. Please draw your signature again.',
                        ]);
                    }
                    $signatureExtension = strtolower($signatureMatches[1]) === 'png' ? 'png' : 'jpg';
                    $healthProfile->uploaded_signature_path = 'health_profile_employees/signatures/signature_' . uniqid('', true) . '.' . $signatureExtension;
                    $this->healthFiles()->put($healthProfile->uploaded_signature_path, $decodedSignature);
                    $healthProfile->staff_signature = null;
                    $healthProfile->signature_type = 'drawn';
                }
            } else {
                $oldPaths[] = trim((string) $healthProfile->digital_signature);
                $healthProfile->digital_signature = $this->storeDigitalSignatureOrKeep($request, $healthProfile, $oldPaths);
            }
            $healthProfile->save();

            foreach ($oldPaths as $oldPath) {
                if ($usesEmployeeHealthForm) {
                    if ($oldPath === '' || str_starts_with($oldPath, 'data:image/')) {
                        continue;
                    }
                    $oldPath = preg_replace('#^(?:public/)?storage/#', '', ltrim($oldPath, '/')) ?? $oldPath;
                    if ($this->healthFiles()->exists($oldPath)) {
                        $this->healthFiles()->delete($oldPath);
                    }
                } else {
                    $this->deleteHealthFileIfUnreferenced($oldPath);
                }
            }

            if (!$usesEmployeeHealthForm) {
                $snapshotProfile = $healthProfile->fresh('user') ?: $healthProfile->load('user');
                app(HealthFormPdfSnapshotService::class)->refreshExistingSnapshot($snapshotProfile);
            } else {
                $healthProfile = $healthProfile->fresh('user') ?: $healthProfile->load('user');
                $this->generateEmployeeHealthFormPdf($healthProfile);
            }

            \App\Models\ActivityLog::create([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'action' => 'Health Record E-signature Added',
                'description' => 'Student added an e-signature to the health record.',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return redirect('/student/account?view=health-record')
                ->with('signature_attached', true)
                ->with('success', 'E-signature attached successfully.');
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $e) {
            Log::error('Health record e-signature upload failed', [
                'user_id' => $user->id,
                'health_profile_id' => $healthProfile->id,
                ...SensitiveLogRedactor::exceptionContext($e),
            ]);

            return back()->withInput()
                ->with('error', 'Unable to attach your e-signature right now. Please try again.');
        }
    }

    public function removeHealthRecordSignature(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::guard('student')->user() ?: Auth::user();
        if (!$user) {
            return redirect('/login-as-student')->with('error', 'Please login first.');
        }

        $usesEmployeeHealthForm = $this->shouldUseEmployeeHealthForm($user);
        $healthProfile = $usesEmployeeHealthForm
            ? EmployeeHealthProfile::query()->where('user_id', $user->id)->first()
            : HealthProfile::query()->where('user_id', $user->id)->first();

        if (!$healthProfile) {
            return redirect('/student/account?view=health-record');
        }

        $paths = $usesEmployeeHealthForm
            ? [
                trim((string) $healthProfile->uploaded_signature_path),
                trim((string) $healthProfile->staff_signature),
            ]
            : [trim((string) $healthProfile->digital_signature)];

        foreach ($paths as $path) {
            if ($path === '' || str_starts_with($path, 'data:image/')) {
                continue;
            }
            $path = preg_replace('#^(?:public/)?storage/#', '', ltrim($path, '/')) ?? $path;
            if ($this->healthFiles()->exists($path)) {
                $this->healthFiles()->delete($path);
            }
        }

        if ($usesEmployeeHealthForm) {
            $healthProfile->uploaded_signature_path = null;
            $healthProfile->staff_signature = null;
            $healthProfile->signature_type = null;
            $healthProfile->staff_health_form_pdf_path = null;
        } else {
            $healthProfile->digital_signature = null;
        }
        $healthProfile->save();

        return redirect('/student/account?view=health-record')
            ->with('signature_removed', true)
            ->with('success', 'E-signature removed.');
    }

    public function openNotification(string $notificationId)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$user) {
            return redirect('/login-as-student')->with('error', 'Please login first.');
        }

        $notification = collect($this->getStudentNotifications($user))
            ->firstWhere('id', $notificationId);

        if (!$notification) {
            return redirect('/student/account')->with('error', 'Notification not found.');
        }

        $this->markNotificationAsRead($user, $notificationId);

        return redirect($notification['link'] ?? '/student/account');
    }

    public function notificationsFeed()
    {
        $user = Auth::guard('student')->user();
        if (!$user) {
            return response()->json(['notifications' => [], 'unread_count' => 0], 401);
        }

        $unreadNotifications = collect($this->getStudentNotifications($user))
            ->where('is_unread', true)
            ->values();

        return response()->json([
            'unread_count' => $unreadNotifications->count(),
            'notifications' => $unreadNotifications->map(fn (array $notification) => [
                'id' => (string) $notification['id'],
                'category' => (string) ($notification['category'] ?? 'system'),
                'message' => (string) ($notification['message'] ?? 'A new clinic update is available.'),
                'time' => (string) ($notification['time'] ?? 'Just now'),
                'open_url' => route('student.notifications.open', ['notificationId' => $notification['id']]),
            ])->all(),
        ]);
    }

    public function markAllNotificationsRead()
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$user) {
            return redirect('/login-as-student')->with('error', 'Please login first.');
        }

        $readMap = $this->getNotificationReadMap($user);
        foreach ($this->getStudentNotifications($user) as $notification) {
            $readMap[$notification['id']] = now()->toIso8601String();
        }

        $user->notification_read_map = $readMap;
        $user->save();

        return back()->with('success', 'All notifications marked as read.');
    }

    public function updateNotificationPreferences(Request $request)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        if (!$user) {
            return redirect('/login-as-student')->with('error', 'Please login first.');
        }

        $emailEnabled = $request->boolean('notification_email_enabled');
        $systemEnabled = true;

        $user->notification_email_enabled = $emailEnabled;
        $user->notification_system_enabled = $systemEnabled;
        $user->save();

        $message = $emailEnabled
            ? 'Email and in-system notifications are enabled.'
            : 'In-system notifications are enabled.';

        return redirect('/student/account?view=notifications')->with('success', $message);
    }

    public function showEvaluationForm(ConsultationEvaluation $evaluation)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::guard('student')->user() ?: Auth::user();
        if (!$user || $evaluation->user_id !== $user->id) {
            return redirect('/student/history')->with('error', 'This service evaluation form is not available to this account.');
        }

        $evaluation->load('consultation');

        if ($evaluation->status !== 'submitted' && !$evaluation->opened_at) {
            $evaluation->forceFill([
                'opened_at' => now(),
            ])->save();
        }

        return view('student.evaluation_form', [
            'evaluation' => $evaluation,
            'consultation' => $evaluation->consultation,
        ]);
    }

    public function previewEvaluationForm()
    {
        $evaluation = new ConsultationEvaluation([
            'status' => 'preview',
            'feedback' => '',
        ]);
        $evaluation->id = 0;

        $consultation = new Consultation([
            'service' => 'Medical Consultation',
        ]);
        $consultation->consultation_date = now()->toDateString();

        return view('student.evaluation_form', [
            'evaluation' => $evaluation,
            'consultation' => $consultation,
            'isPreview' => true,
        ]);
    }

    public function storeEvaluation(Request $request, ConsultationEvaluation $evaluation)
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::guard('student')->user() ?: Auth::user();
        if (!$user || $evaluation->user_id !== $user->id) {
            return redirect('/student/history')->with('error', 'This service evaluation form is not available to this account.');
        }

        if ($evaluation->status === 'submitted' && $evaluation->submitted_at) {
            return redirect()
                ->route('student.evaluation.show', ['evaluation' => $evaluation->id])
                ->with('success', 'Your service evaluation has already been submitted.');
        }

        $sqdCodes = array_map(static fn (int $number): string => 'SQD' . $number, range(0, 8));
        $evaluationRules = [
            'consent' => ['accepted'],
            'client_type' => [
                'required',
                Rule::in([
                    'Faculty',
                    'Administrative Employee',
                    'Student',
                    'Alumni',
                    'Parent of a Student',
                    'Industry Partner',
                    'Visitor/Guest',
                ]),
            ],
            'sex' => ['required', Rule::in(['Male', 'Female', 'Prefer not to say'])],
            'age_group' => [
                'required',
                Rule::in([
                    '19 or lower',
                    '20-34 years old',
                    '35-49 years old',
                    '50-64 years old',
                    '65 or higher',
                    'Prefer not to say',
                ]),
            ],
            'cc1' => ['required', Rule::in(['1', '2', '3', '4'])],
            'cc2' => ['required', Rule::in(['1', '2', '3', '4'])],
            'cc3' => ['required', Rule::in(['1', '2', '3'])],
            'suggestions' => ['nullable', 'string', 'max:1500'],
            'sqd_answers' => ['required', 'array'],
        ];

        foreach ($sqdCodes as $sqdCode) {
            $evaluationRules["sqd_answers.{$sqdCode}"] = ['required', 'integer', 'between:0,5'];
        }

        $validated = $request->validate($evaluationRules);
        $sqdAnswers = collect($validated['sqd_answers'])
            ->only($sqdCodes)
            ->map(static fn ($value): int => (int) $value)
            ->all();

        $evaluation->forceFill([
            'status' => 'submitted',
            'consent_at' => now(),
            'client_type' => $validated['client_type'],
            'sex' => $validated['sex'],
            'age_group' => $validated['age_group'],
            'cc1' => $validated['cc1'],
            'cc2' => $validated['cc2'],
            'cc3' => $validated['cc3'],
            'sqd_answers' => $sqdAnswers,
            'rating' => $sqdAnswers['SQD0'] ?? null,
            'feedback' => trim((string) ($validated['suggestions'] ?? '')),
            'suggestions' => trim((string) ($validated['suggestions'] ?? '')),
            'submitted_at' => now(),
        ])->save();

        ActivityLog::create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'action' => 'Service Evaluation Submitted',
            'description' => "Submitted a service evaluation for {$evaluation->serviceLabel()}.",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect('/student/account?view=notifications')->with('success', 'Thank you for evaluating our clinic service.');
    }


    // -------------------------------
    // 5. CANCEL APPOINTMENT
    // -------------------------------
    public function cancel($id)
    {
        $user = Auth::user() ?? User::where('email', 'guest@pup.edu.ph')->first();
        $appointment = Appointment::where('id', $id)->where('user_id', $user->id)->first();

        if ($appointment) {
            $appointment->status = 'Cancelled';
            $appointment->save();
            return redirect()->back()->with('success', 'Appointment cancelled.');
        }

        return redirect()->back()->with('error', 'Appointment not found.');
    }

    // -------------------------------
    // 6. FAQ PAGE
    // -------------------------------
    public function faq()
    {
        Appointment::expireOverduePending();

        /** @var \App\Models\User|null $user */
        $user = $this->promoteDesigneeAdminToStudentGuard() ?? Auth::guard('student')->user();
        $pendingCount = 0;
        $upcomingCount = 0;
        $completedCount = 0;
        $cancelledCount = 0;
        $rejectedCount = 0;

        if ($user) {
            $appointments = Appointment::where('user_id', $user->id)->get();
            $pendingCount = $appointments->where('status', 'Pending')->count();
            $upcomingCount = $appointments->where('status', 'Approved')->count();
            $completedCount = $appointments->where('status', 'Completed')->count();
            $cancelledCount = $appointments->where('status', 'Cancelled')->count();
            $rejectedCount = $appointments->where('status', 'Rejected')->count();
        }

        $faqs = Faq::query()->where('is_active', true)->latest()->get();

        return view('student.faq', compact('user', 'pendingCount', 'upcomingCount', 'completedCount', 'cancelledCount', 'rejectedCount', 'faqs'));
    }

    //-------------------------------
    // 7. UPDATE CONTACT
    //-------------------------------
public function updateContact(Request $request)
{
    // 1. Kunin ang user
    $user = Auth::user() ?? User::where('email', 'guest@pup.edu.ph')->first();

    if (!$user) {
        return redirect()->back()->with('error', 'User session not found.');
    }

    $hasStudentNumberField = $request->has('student_number');
    $canUpdateStudentNumber = $this->canUpdateLadderizedStudentNumber($user);
    if ($hasStudentNumberField && !$canUpdateStudentNumber) {
        throw ValidationException::withMessages([
            'student_number' => 'Only a ladderized student may update the student number, and only once.',
        ]);
    }

    if ($hasStudentNumberField) {
        $request->merge([
            'student_number' => strtoupper(trim((string) $request->input('student_number'))),
        ]);
    }

    // Faculty and Admin employee accounts may use either a mobile number or a landline.
    $allowEmployeeLandline = in_array($user->clinicAccountTypeKey(), ['faculty', 'non_teaching_staff'], true);
    $employeePhoneRules = ['nullable', 'string', 'max:24', new \App\Rules\PhilippinePhoneNumber()];

    // 2. Save only clinic-controlled personal information from the account profile page.
    $validationRules = [
        'contact_no' => $allowEmployeeLandline ? $employeePhoneRules : ['nullable', 'string', 'max:50'],
        'address' => ['nullable', 'string', 'max:255'],
        'address_street' => ['nullable', 'string', 'max:255', 'required_with:address_barangay,address_city_municipality,address_province'],
        'address_barangay' => ['nullable', 'string', 'max:120', 'required_with:address_street,address_city_municipality,address_province'],
        'address_city_municipality' => ['nullable', 'string', 'max:120', 'required_with:address_street,address_barangay,address_province'],
        'address_province' => ['nullable', 'string', 'max:120', 'required_with:address_street,address_barangay,address_city_municipality'],
        'emergency_contact_person' => ['nullable', 'string', 'max:255'],
        'emergency_contact_no' => $allowEmployeeLandline ? $employeePhoneRules : ['nullable', 'string', 'max:50'],
        'emergency_contact_relationship' => ['nullable', 'string', 'max:120'],
        'emergency_contact_relationship_other' => ['nullable', 'string', 'max:120'],
        'civil_status' => ['nullable', 'string', 'max:80'],
        'height' => ['nullable', 'numeric', 'between:1,8'],
        'weight' => ['nullable', 'numeric', 'between:1,1500'],
    ];
    if ($hasStudentNumberField) {
        $validationRules['student_number'] = [
            'required',
            'string',
            'max:120',
            'regex:/^\d{4}-\d{5}-[A-Za-z]{2}-\d+$/',
            Rule::unique('users', 'student_number')->ignore($user->id),
        ];
    }

    $validated = $request->validate($validationRules, [
        'address_street.required_with' => 'Complete the street, barangay, city or municipality, and province fields for your address.',
        'address_barangay.required_with' => 'Complete the street, barangay, city or municipality, and province fields for your address.',
        'address_city_municipality.required_with' => 'Complete the street, barangay, city or municipality, and province fields for your address.',
        'address_province.required_with' => 'Complete the street, barangay, city or municipality, and province fields for your address.',
        'height.numeric' => 'Height must be entered as a number in feet.',
        'height.between' => 'Height must be between 1 and 8 feet.',
        'weight.numeric' => 'Weight must be entered as a number in pounds.',
        'weight.between' => 'Weight must be between 1 and 1,500 pounds.',
        'student_number.regex' => 'Enter a valid Student Number in the format YYYY-#####-TG-#.',
        'student_number.unique' => 'That Student Number is already assigned to another account.',
    ]);

    if ($request->has('emergency_contact_relationship')) {
        $relationship = trim((string) ($validated['emergency_contact_relationship'] ?? ''));
        if ($relationship === 'Other') {
            $relationship = trim((string) ($validated['emergency_contact_relationship_other'] ?? ''));
            if ($relationship === '') {
                throw ValidationException::withMessages([
                    'emergency_contact_relationship_other' => 'Enter the emergency contact relationship.',
                ]);
            }
        } elseif ($relationship !== '' && !in_array($relationship, config('health_form.emergency_contact_relationships', []), true)) {
            throw ValidationException::withMessages([
                'emergency_contact_relationship' => 'Select a relationship from the list or choose Other.',
            ]);
        }
        $validated['emergency_contact_relationship'] = $relationship;
    }

    $heightNumeric = $this->extractMeasurementNumber($validated['height'] ?? null);
    $weightNumeric = $this->extractMeasurementNumber($validated['weight'] ?? null);

    $clean = fn (string $key): ?string => array_key_exists($key, $validated)
        ? (trim((string) $validated[$key]) !== '' ? trim((string) $validated[$key]) : null)
        : null;
    $hasField = fn (string $key): bool => $request->has($key);
    $addressKeys = ['address_street', 'address_barangay', 'address_city_municipality', 'address_province'];
    $addressParts = array_map(fn (string $key): ?string => $clean($key), $addressKeys);
    $hasStructuredAddress = collect($addressParts)->contains(fn ($part): bool => $part !== null);
    $addressValue = $hasStructuredAddress
        ? implode(', ', array_values(array_filter($addressParts)))
        : $clean('address');
    $addressSubmitted = $hasField('address') || collect($addressKeys)->contains(fn (string $key): bool => $hasField($key));
    $clearStructuredAddress = $addressSubmitted
        && !$hasStructuredAddress
        && trim((string) $request->input('address', '')) === '';

    if ($addressValue !== null && mb_strlen($addressValue) > 255) {
        throw ValidationException::withMessages([
            'address_street' => 'The complete address must be 255 characters or fewer.',
        ]);
    }

    $healthProfileForStudentNumber = $hasStudentNumberField
        ? HealthProfile::query()->where('user_id', $user->id)->first()
        : null;
    $requestedStudentNumber = $hasStudentNumberField
        ? trim((string) ($validated['student_number'] ?? ''))
        : '';
    $currentStudentNumber = trim((string) ($user->student_number ?? ''))
        ?: trim((string) ($healthProfileForStudentNumber?->student_number ?? ''));
    $studentNumberChanged = $hasStudentNumberField
        && $requestedStudentNumber !== ''
        && strcasecmp($currentStudentNumber, $requestedStudentNumber) !== 0;

    // 3. Keep the student account table in sync for fields it already owns.
    if ($hasField('contact_no')) {
        $user->contact_no = $clean('contact_no');
    }
    if ($studentNumberChanged) {
        $user->student_number = $requestedStudentNumber;
        $user->ladderized_student_number_updated_at = now();

        if (
            Schema::hasColumn('users', 'reference_number')
            && (
                trim((string) ($user->reference_number ?? '')) === ''
                || strcasecmp(trim((string) ($user->reference_number ?? '')), $currentStudentNumber) === 0
                || $this->looksLikeStudentNumberValue($user->reference_number)
            )
        ) {
            $user->reference_number = $requestedStudentNumber;
        }
    }
    $user->height = $heightNumeric ?? $user->height;
    $user->weight = $weightNumeric ?? $user->weight;
    $user->save();

    if (($user->clinicAccountTypeKey() === 'dependent' && $user->dependentProfile()->exists())
        || $this->isDependentProfileUser($user)) {
        $dependentProfile = $user->dependentProfile()->first();
        if ($dependentProfile && $hasField('emergency_contact_relationship')) {
            $dependentProfile->emergency_contact_relationship = $clean('emergency_contact_relationship');
            $dependentProfile->save();
        }
    } elseif ($this->shouldUseEmployeeHealthForm($user)) {
        $employeeProfile = $user->employeeHealthProfile()->first();
        if ($employeeProfile) {
            if ($hasField('contact_no')) {
                $employeeProfile->contact_no = $clean('contact_no');
            }
            if ($hasField('address')) {
                $employeeProfile->home_address = $addressValue;
            }
            if ($hasStructuredAddress || $clearStructuredAddress) {
                foreach ([
                    'street' => $addressParts[0],
                    'barangay' => $addressParts[1],
                    'municipality' => $addressParts[2],
                    'province' => $addressParts[3],
                ] as $column => $value) {
                    if (Schema::hasColumn($employeeProfile->getTable(), $column)) {
                        $employeeProfile->{$column} = $value;
                    }
                }
            }
            if ($hasField('emergency_contact_person')) {
                $employeeProfile->emergency_contact_person = $clean('emergency_contact_person');
            }
            if ($hasField('emergency_contact_no')) {
                $employeeProfile->emergency_contact_no = $clean('emergency_contact_no');
            }
            if ($hasField('emergency_contact_relationship')) {
                $employeeProfile->emergency_contact_relationship = $clean('emergency_contact_relationship');
            }
            if ($hasField('civil_status')) {
                $employeeProfile->civil_status = $clean('civil_status');
            }
            if ($heightNumeric !== null) {
                $employeeProfile->height = $heightNumeric;
            }
            if ($weightNumeric !== null) {
                $employeeProfile->weight = $weightNumeric;
            }
            $employeeProfile->save();
        }
    } else {
        $healthProfile = $user->healthProfile()->first();
        if ($healthProfile) {
            if ($studentNumberChanged) {
                $healthProfile->student_number = $requestedStudentNumber;

                if (
                    Schema::hasColumn('health_profiles', 'reference_number')
                    && (
                        trim((string) ($healthProfile->reference_number ?? '')) === ''
                        || strcasecmp(trim((string) ($healthProfile->reference_number ?? '')), $currentStudentNumber) === 0
                        || $this->looksLikeStudentNumberValue($healthProfile->reference_number)
                    )
                ) {
                    $healthProfile->reference_number = $requestedStudentNumber;
                }
            }
            if ($hasField('address')) {
                $healthProfile->home_address = $addressValue;
            }
            if ($hasStructuredAddress || $clearStructuredAddress) {
                $healthProfile->street = $addressParts[0];
                $healthProfile->barangay = $addressParts[1];
                $healthProfile->municipality = $addressParts[2];
                $healthProfile->province = $addressParts[3];
            }
            if ($hasField('emergency_contact_person')) {
                $healthProfile->guardian_name = $clean('emergency_contact_person');
            }
            if ($hasField('emergency_contact_no')) {
                $healthProfile->cellphone = $clean('emergency_contact_no');
            }
            if ($hasField('emergency_contact_relationship')) {
                $healthProfile->emergency_contact_relationship = $clean('emergency_contact_relationship');
            }
            if ($hasField('civil_status')) {
                $healthProfile->civil_status = $clean('civil_status');
            }
            if ($heightNumeric !== null) {
                $healthProfile->height = $heightNumeric;
            }
            if ($weightNumeric !== null) {
                $healthProfile->weight = $weightNumeric;
            }
            $healthProfile->save();
        }
    }

    $linkedAdminProfile = $this->resolveLinkedAdminProfile($user);
    if ($linkedAdminProfile) {
        $adminUpdates = [
            'contact_no' => $clean('contact_no'),
            'address' => $clean('address'),
            'emergency_contact_person' => $clean('emergency_contact_person'),
            'emergency_contact_no' => $clean('emergency_contact_no'),
            'civil_status' => $clean('civil_status'),
        ];

        foreach ($adminUpdates as $column => $value) {
            if ($hasField($column) && Admin::hasColumn($column)) {
                $linkedAdminProfile->{$column} = $value;
            }
        }

        $linkedAdminProfile->save();
    }

    // 5. SYSTEM LOG ---
    \App\Models\ActivityLog::create([
        'user_id'     => $user->id,
        'user_name'   => $user->name,
        'action'      => 'Profile Update',
        'description' => $studentNumberChanged
            ? 'Updated the ladderized student number through the one-time account update.'
            : ($newProfilePhotoPath !== null
                ? 'Updated clinic personal information and profile photo.'
                : 'Updated clinic personal information fields.'),
        'ip_address'  => $request->ip(),
        'user_agent'  => $request->userAgent(),
    ]);

    return redirect()->back()->with('success', 'Profile details updated successfully.');
}

    // -------------------------------
    // 8. APPOINTMENT HISTORY
    // -------------------------------
    public function history()
    {
        Appointment::expireOverduePending();

        $user = Auth::user() ?? User::where('email', 'guest@pup.edu.ph')->first();

        if (!$user) {
            $user = User::create([
                'first_name' => 'Guest',
                'last_name' => 'Student',
                'name' => 'Guest Student',
                'email' => 'guest@pup.edu.ph',
                'password' => bcrypt('password'),
                'is_admin' => 0,
            ]);
        }

        $appointments = Appointment::where('user_id', $user->id)
                                   ->orderBy('date', 'desc')
                                   ->orderBy('time', 'desc')
                                   ->get();

        $completedAppointments = $appointments->filter(function ($appointment) {
            return strtolower(trim((string) $appointment->status)) === 'completed';
        });
        $completedDates = $completedAppointments
            ->pluck('date')
            ->filter()
            ->map(fn ($date) => Carbon::parse($date)->format('Y-m-d'))
            ->unique()
            ->values();

        $consultationsByDate = $completedDates->isEmpty()
            ? collect()
            : Consultation::query()
                ->where('user_id', $user->id)
                ->whereIn('consultation_date', $completedDates)
                ->orderByDesc('time_in')
                ->get()
                ->groupBy(fn ($consultation) => optional($consultation->consultation_date)->format('Y-m-d'));

        $completedAppointments->each(function ($appointment) use ($consultationsByDate) {
            $dateKey = Carbon::parse($appointment->date)->format('Y-m-d');
            $dateConsultations = $consultationsByDate->get($dateKey, collect());
            $serviceKey = strtolower(trim((string) $appointment->service));
            $consultation = $dateConsultations->first(function ($candidate) use ($serviceKey) {
                return strtolower(trim((string) $candidate->service)) === $serviceKey;
            }) ?: $dateConsultations->first();

            $appointment->setRelation('historyConsultation', $consultation);
        });

        $studentContext = $this->resolveStudentContext($user);

        return view('student.history', compact('appointments', 'studentContext'));
    }

    // -------------------------------
    // FETCH USER USING STUDENT ID (Bridge for Walk-in)
    // -------------------------------
    public function fetchUser($student_id)
    {
        $user = User::visibleForAdminHubRecords()
            ->where('student_id', $student_id)
            ->first();

        if ($user) {
            return response()->json([
                'success' => true,
                'name' => $user->name,
                'student_id' => $user->student_id,
                'student_number' => $user->student_number,
                'barcode' => $user->barcode
            ]);
        }

        return response()->json(['success' => false]);
    }


    // ---------------------------------------------------------
// HEALTH FORM FUNCTIONS
// ---------------------------------------------------------

public function showHealthForm()
{
    /** @var \App\Models\User|null $user */
    $user = Auth::guard('student')->user() ?: Auth::user();
    $isDedicatedStudentForm = request()->routeIs('health.form.student');
    $isDedicatedTransfereeForm = request()->routeIs('health.form.transferee');
    $isDedicatedStudentWorkflow = $isDedicatedStudentForm || $isDedicatedTransfereeForm;

    // Refresh user from database to ensure all fields are populated
    if ($user) {
        $user = User::with(['adminProfile', 'adminHubProfile'])->find($user->id);
    }

    if ($this->isDependentProfileUser($user)) {
        return redirect()->route($user->clinicHealthFormRoute());
    }

    if (!$isDedicatedTransfereeForm
        && $user?->clinicAccountTypeKey() === 'applicant'
        && $user?->applicant_type === 'transferee') {
        return redirect()->route('health.form.transferee');
    }

    if (!$isDedicatedStudentForm && $this->shouldUseEmployeeHealthForm($user)) {
        return redirect()->route($user->clinicHealthFormRoute());
    }

    $existingHealthProfile = $user
        ? (app(\App\Services\HealthRecordCorrectionService::class)->returnedProfile($user, 'student')
            ?: HealthProfile::query()->where('user_id', $user->id)->first())
        : null;
    $isHealthFormCorrectionMode = $this->healthProfileNeedsFormCorrection($existingHealthProfile);
    $pendingHealthFormRequest = $user
        ? HealthFormSubmission::query()
            ->where('user_id', $user->id)
            ->where('status', HealthFormSubmission::STATUS_REQUESTED)
            ->latest('requested_at')
            ->first()
        : null;
    $isStagedNewHealthForm = (bool) ($pendingHealthFormRequest && $existingHealthProfile);

    if ($isStagedNewHealthForm
        && !$existingHealthProfile->clearance_revoked_at
        && !in_array($existingHealthProfile->pullout_status, [HealthProfile::PULLOUT_PENDING, HealthProfile::PULLOUT_COMPLETED], true)) {
        $latestApprovedSubmission = HealthFormSubmission::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [HealthFormSubmission::STATUS_APPROVED, 'Approved'])
            ->whereNotNull('approved_at')
            ->latest('submitted_at')
            ->latest('approved_at')
            ->latest('id')
            ->first();

        if ($latestApprovedSubmission) {
            app(HealthProfileSnapshotService::class)->applySubmissionSnapshot(
                $existingHealthProfile,
                $latestApprovedSubmission,
                $user
            );
        }
    }

    if (!$isDedicatedStudentForm
        && $pendingHealthFormRequest
        && !$isHealthFormCorrectionMode
        && $user?->clinicHealthFormAudience() === 'student') {
        return redirect()->route('health.form.student');
    }

    if ($this->hasSubmittedHealthProfile($user) && !$isHealthFormCorrectionMode && !$pendingHealthFormRequest) {
        return redirect('/student/account?view=health-record')
            ->with('info', 'You have already submitted your health profile.');
    }

    // Resolve the linked admin profile (Required by your view to avoid Undefined Variable error)
    $linkedAdminProfile = $this->resolveLinkedAdminProfile($user);
    $profileForPrefill = $existingHealthProfile
        ? app(\App\Services\HealthRecordCorrectionService::class)->prefill($existingHealthProfile,
            $this->activeHealthProfileCorrectionRequest($existingHealthProfile, HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION))
        : null;
    $healthFormPrefill = $this->buildHealthFormPrefill($user, $linkedAdminProfile, $profileForPrefill);
    if ($isHealthFormCorrectionMode && trim((string) ($existingHealthProfile?->school_year ?? '')) !== '') {
        $healthFormPrefill['school_year'] = trim((string) $existingHealthProfile->school_year);
    }
    $healthFormPrefill['pending_health_form_request'] = $pendingHealthFormRequest;
    if ($isDedicatedTransfereeForm && $user?->applicant_type !== 'transferee') {
        return redirect()->route($user->clinicHealthFormRoute());
    }

    if ($isDedicatedStudentForm) {
        // Keep the GUISIS-resolved number from the shared prefill even when
        // the student opened the initial form without a pending request.
        $requestedStudentReference = trim((string) (
            (($healthFormPrefill['reference_mode'] ?? '') === 'student_number'
                ? ($healthFormPrefill['reference_number'] ?? '')
                : '')
            ?: $this->enrolledStudentReferenceNumber($user, $existingHealthProfile)
            ?: optional($existingHealthProfile)->student_number
            ?: ($user->student_number ?? '')
        ));
        $healthFormPrefill['reference_mode'] = 'student_number';
        $healthFormPrefill['reference_number'] = $requestedStudentReference;
        $manualStudentNumberAllowed = $this->canEnterInitialDirectLadderizedStudentNumber(
            $user,
            $existingHealthProfile
        );
        $healthFormPrefill['manual_student_number_allowed'] = $manualStudentNumberAllowed;
        $healthFormPrefill['reference_requires_validation'] = $manualStudentNumberAllowed
            || $requestedStudentReference === '';
        $healthFormPrefill['step_1_title'] = 'Student ID';
        $healthFormPrefill['step_1_description'] = 'Enter your Student ID, then complete your health information.';
        $healthFormPrefill['reference_label'] = 'Student ID / Student Number';
    } elseif ($isDedicatedTransfereeForm) {
        $sisReference = trim((string) (
            $user->sis_reference_number
            ?: optional($existingHealthProfile)->sis_reference_number
        ));
        if ($sisReference !== '' && trim((string) $user->sis_reference_number) === '') {
            $user->sis_reference_number = $sisReference;
            $user->save();
        }
        $healthFormPrefill['reference_mode'] = 'sis_reference';
        $healthFormPrefill['reference_number'] = $sisReference;
        $healthFormPrefill['manual_student_number_allowed'] = false;
        $healthFormPrefill['reference_requires_validation'] = $sisReference === '';
        $healthFormPrefill['step_1_title'] = 'SIS Reference Number';
        $healthFormPrefill['step_1_description'] = 'Enter your SIS Reference Number, then complete your health information.';
        $healthFormPrefill['reference_label'] = 'SIS Reference Number';
    } else {
        $healthFormPrefill['reference_mode'] = 'admission';
        $healthFormPrefill['reference_number'] = trim((string) (
            optional($existingHealthProfile)->reference_number
            ?: ($user->reference_number ?? '')
        ));
        $healthFormPrefill['manual_student_number_allowed'] = false;
        $healthFormPrefill['reference_requires_validation'] = true;
        $healthFormPrefill['step_1_title'] = 'Admission Reference Number';
        $healthFormPrefill['step_1_description'] = 'Enter your Admission Reference Number, then complete your health information and upload the required clinic documents.';
        $healthFormPrefill['reference_label'] = 'Admission Reference Number';
    }
    if (!$isStagedNewHealthForm) {
        $this->persistResolvedUserProfileFields($user, $healthFormPrefill);
        if (!$isDedicatedTransfereeForm && empty($healthFormPrefill['student_number_conflict'])) {
            $this->persistResolvedReferenceNumber($user, $healthFormPrefill['reference_number'] ?? '');
        }
    }
    $calculatedAge = $healthFormPrefill['age'] ?? null;

    // Return the view with all required variables
    $displayFirstName = $healthFormPrefill['first_name'] ?? '';
    $displayMiddleName = $healthFormPrefill['middle_name'] ?? '';
    $displayLastName = $healthFormPrefill['last_name'] ?? '';
    $displayReferenceNumber = $healthFormPrefill['reference_number'] ?? '';
    $prefill = $healthFormPrefill;
    $schoolYearSnapshotToken = app(\App\Services\HealthFormSchoolYearSnapshotService::class)->issue(
        (int) $user->id,
        trim((string) ($prefill['school_year'] ?? $this->configuredCurrentSchoolYear()))
    );
    $studentHealthFormCategory = $isDedicatedStudentWorkflow
        ? $this->resolvedHealthFormCategory(
            $user,
            $pendingHealthFormRequest,
            $existingHealthProfile,
            $isDedicatedTransfereeForm ? 'applicant' : 'student'
        )
        : '';
    if ($isDedicatedStudentWorkflow && $studentHealthFormCategory === '') {
        $studentHealthFormCategory = $this->studentDeclarationCategoryForUser($user, '');
    }
    $studentDeclarationAccountType = $isDedicatedTransfereeForm
        ? 'applicant'
        : ($user->clinicAccountTypeKey() ?: 'student');
    $studentTypeForDeclaration = $studentDeclarationAccountType === 'applicant'
        ? ($isDedicatedTransfereeForm ? 'transferee' : $user->applicant_type)
        : $user->student_type;
    $studentDeclarationPurpose = $this->studentDeclarationPurposeText(
        $studentHealthFormCategory,
        $studentTypeForDeclaration,
        $studentDeclarationAccountType
    );
    $transfereeDocumentDateMin = $isDedicatedTransfereeForm
        ? Carbon::today()->subMonthsNoOverflow(6)->toDateString()
        : null;
    $transfereeDocumentDateMax = $isDedicatedTransfereeForm
        ? Carbon::today()->toDateString()
        : null;

    return view(
        $isDedicatedTransfereeForm
            ? 'student.health_form_transferee'
            : ($isDedicatedStudentForm ? 'student.health_form_student' : 'student.health_form'),
        compact('user', 'calculatedAge', 'linkedAdminProfile', 'healthFormPrefill', 'displayFirstName', 'displayMiddleName', 'displayLastName', 'displayReferenceNumber', 'prefill', 'pendingHealthFormRequest', 'studentHealthFormCategory', 'studentDeclarationPurpose', 'transfereeDocumentDateMin', 'transfereeDocumentDateMax', 'schoolYearSnapshotToken')
    );
}

public function showDependentProfileForm()
{
    $user = Auth::guard('student')->user() ?: Auth::user();

    return redirect()->route($user?->clinicHealthFormRoute() ?: 'health.form');
}

public function storeDependentProfile()
{
    $user = Auth::guard('student')->user() ?: Auth::user();

    return redirect()->route($user?->clinicHealthFormRoute() ?: 'health.form')
        ->with('info', 'Please use the current form for your account type.');
}

public function showGuestHealthForm()
{
    /** @var \App\Models\User|null $user */
    $user = Auth::guard('student')->user() ?: Auth::user();
    if ($user) {
        $query = User::query();
        if (Schema::hasTable('guest_profiles')) {
            $query->with('guestProfile');
        }
        $user = $query->find($user->id);
    }

    if (!$user) {
        return redirect('/login')->with('error', 'Please login first.');
    }

    if (!Schema::hasTable('guest_profiles')) {
        return redirect()->route('student.home')
            ->with('error', 'Guest profile storage is not ready yet. Please contact the clinic administrator.');
    }

    if ($user->clinicAccountTypeKey() !== 'guest') {
        return redirect()->route($user->clinicHealthFormRoute() ?: 'health.form')
            ->with('info', 'Please use the form assigned to your account role.');
    }

    if ($user->guestProfile()->exists()) {
        return redirect('/student/account')
            ->with('info', 'Your guest information is already saved.');
    }

    $guestProfile = $user->guestProfile;
    $prefill = [
        'id_number' => trim((string) ($guestProfile->id_number ?? $user->student_number ?? $user->employee_number ?? '')),
        'first_name' => trim((string) ($guestProfile->first_name ?? $user->first_name ?? '')),
        'middle_name' => trim((string) ($guestProfile->middle_name ?? $user->middle_name ?? '')),
        'last_name' => trim((string) ($guestProfile->last_name ?? $user->last_name ?? '')),
        'suffix_name' => trim((string) ($guestProfile->suffix_name ?? $user->suffix_name ?? '')),
        'email' => trim((string) ($guestProfile->email ?? $user->email ?? '')),
        'birthday' => $this->normalizeDateValue($guestProfile->birthday ?? $user->DOB ?? ''),
        'age' => trim((string) ($guestProfile->age ?? '')),
        'sex' => $this->normalizeSexValue((string) ($guestProfile->sex ?? $user->gender ?? '')),
        'civil_status' => trim((string) ($guestProfile->civil_status ?? '')),
        'street' => trim((string) ($guestProfile->street ?? '')),
        'barangay' => trim((string) ($guestProfile->barangay ?? '')),
        'municipality' => trim((string) ($guestProfile->municipality ?? '')),
        'province' => trim((string) ($guestProfile->province ?? '')),
        'home_address' => trim((string) ($guestProfile->home_address ?? '')),
        'contact_no' => trim((string) ($guestProfile->contact_no ?? $user->contact_no ?? '')),
        'landline' => trim((string) ($guestProfile->landline ?? '')),
        'emergency_contact_name' => trim((string) ($guestProfile->emergency_contact_name ?? '')),
        'emergency_contact_no' => trim((string) ($guestProfile->emergency_contact_no ?? '')),
    ];

    if ($prefill['age'] === '' && $prefill['birthday'] !== '') {
        try {
            $prefill['age'] = (string) Carbon::parse($prefill['birthday'])->age;
        } catch (\Throwable $exception) {
            $prefill['age'] = '';
        }
    }

    return view('student.guest_form', compact('user', 'prefill'));
}

public function storeGuestHealthForm(Request $request)
{
    /** @var \App\Models\User|null $user */
    $user = Auth::guard('student')->user() ?: Auth::user();
    if ($user) {
        $user = User::query()->find($user->id);
    }

    if (!$user) {
        return redirect('/login')->with('error', 'Please login first.');
    }

    if ($user->clinicAccountTypeKey() !== 'guest') {
        return redirect()->route($user->clinicHealthFormRoute() ?: 'health.form')
            ->with('info', 'Please use the form assigned to your account role.');
    }

    if (!Schema::hasTable('guest_profiles')) {
        return back()->with('error', 'Guest profile storage is not ready yet. Please contact the clinic administrator.');
    }

    if ($user->guestProfile()->exists()) {
        return redirect('/student/account')
            ->with('info', 'Your guest information is already saved. Please contact the clinic to request a correction.');
    }

    $guestBirthdayMin = '1950-01-01';
    $guestBirthdayMax = Carbon::today()->subYears(15)->toDateString();

    $validated = $request->validate([
        'id_number' => ['nullable', 'string', 'max:120'],
        'first_name' => ['required', 'string', 'max:120'],
        'middle_name' => ['nullable', 'string', 'max:120'],
        'last_name' => ['required', 'string', 'max:120'],
        'suffix_name' => ['nullable', 'string', 'max:120'],
        'email' => ['required', 'email', 'max:255'],
        'birthday' => ['required', 'date', 'after_or_equal:' . $guestBirthdayMin, 'before_or_equal:' . $guestBirthdayMax],
        'age' => ['required', 'integer', 'min:15', 'max:100'],
        'sex' => ['required', 'string', 'max:40'],
        'civil_status' => ['required', 'string', 'max:80'],
        'street' => ['required', 'string', 'max:255'],
        'barangay' => ['required', 'string', 'max:120'],
        'municipality' => ['required', 'string', 'max:120'],
        'province' => ['required', 'string', 'max:120'],
        'contact_no' => ['required', 'string', 'size:11', 'regex:/^09\d{9}$/'],
        'landline' => ['nullable', 'string', 'max:20', 'regex:/^(?:[0-9+\-\s()]+|N\/?A|NONE)$/i'],
        'emergency_contact_name' => ['required', 'string', 'max:255'],
        'emergency_contact_no' => ['required', 'string', 'size:11', 'regex:/^09\d{9}$/'],
        'guest_profile_certified' => ['accepted'],
        'guest_privacy_consent' => ['accepted'],
    ], [
        'contact_no.size' => 'Please put an 11-digit mobile number starting with 09.',
        'contact_no.regex' => 'Please put an 11-digit mobile number starting with 09.',
        'emergency_contact_no.size' => 'Please put an 11-digit mobile number starting with 09.',
        'emergency_contact_no.regex' => 'Please put an 11-digit mobile number starting with 09.',
        'birthday.after_or_equal' => 'Birthday must be January 1, 1950 or later.',
        'birthday.before_or_equal' => 'Age must be at least 15 years old.',
        'age.min' => 'Age must be at least 15 years old.',
    ]);

    $validated['first_name'] = trim((string) ($user->first_name ?? '')) ?: $validated['first_name'];
    $validated['middle_name'] = trim((string) ($user->middle_name ?? '')) ?: ($validated['middle_name'] ?? null);
    $validated['last_name'] = trim((string) ($user->last_name ?? '')) ?: $validated['last_name'];
    $validated['suffix_name'] = trim((string) ($user->suffix_name ?? '')) ?: ($validated['suffix_name'] ?? null);
    $validated['email'] = trim((string) ($user->email ?? '')) ?: $validated['email'];

    $validated['middle_name'] = $this->normalizeOptionalNamePart($validated['middle_name'] ?? null);
    $validated['suffix_name'] = $this->normalizeOptionalNamePart($validated['suffix_name'] ?? null);
    $validated['sex'] = $this->normalizeSexValue($validated['sex']) ?: $validated['sex'];
    $homeAddress = trim(implode(', ', array_filter([
        $validated['street'],
        $validated['barangay'],
        $validated['municipality'],
        $validated['province'],
    ])));

    $guestProfileCreated = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $validated, $homeAddress) {
        User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

        if (GuestProfile::query()->where('user_id', $user->id)->lockForUpdate()->exists()) {
            return false;
        }

        $profileAttributes = [
            'user_id' => $user->id,
            'idp_user_id' => trim((string) ($user->student_id ?? '')) ?: null,
            'idp_role' => trim((string) ($user->idp_role ?? $user->user_type ?? '')) ?: null,
            'id_number' => trim((string) ($validated['id_number'] ?? '')) ?: null,
            'first_name' => $validated['first_name'],
            'middle_name' => $validated['middle_name'] ?: null,
            'last_name' => $validated['last_name'],
            'suffix_name' => $validated['suffix_name'] ?: null,
            'email' => $validated['email'],
            'birthday' => $validated['birthday'],
            'age' => $validated['age'],
            'sex' => $validated['sex'],
            'civil_status' => $validated['civil_status'],
            'street' => $validated['street'],
            'barangay' => $validated['barangay'],
            'municipality' => $validated['municipality'],
            'province' => $validated['province'],
            'home_address' => $homeAddress,
            'contact_no' => $validated['contact_no'],
            'landline' => trim((string) ($validated['landline'] ?? '')) ?: null,
            'emergency_contact_name' => $validated['emergency_contact_name'],
            'emergency_contact_no' => $validated['emergency_contact_no'],
            'submitted_at' => now(),
        ];
        if (Schema::hasColumn('guest_profiles', 'privacy_consent_version')) {
            $profileAttributes['privacy_consent_version'] = config('health_form_privacy.consent_version');
        }
        if (Schema::hasColumn('guest_profiles', 'privacy_consent_at')) {
            $profileAttributes['privacy_consent_at'] = now();
        }
        GuestProfile::create($profileAttributes);

        return true;
    });

    if (!$guestProfileCreated) {
        return redirect('/student/account')
            ->with('info', 'Your guest information is already saved. Please contact the clinic to request a correction.');
    }

    $user->first_name = $validated['first_name'];
    $user->middle_name = $validated['middle_name'] ?: null;
    $user->last_name = $validated['last_name'];
    if (Schema::hasColumn('users', 'suffix_name')) {
        $user->suffix_name = $validated['suffix_name'] ?: null;
    }
    $user->email = $validated['email'];
    $user->DOB = $validated['birthday'];
    $user->gender = $validated['sex'];
    $user->contact_no = $validated['contact_no'];
    $user->is_health_profile_completed = 1;
    $user->save();

    ActivityLog::create([
        'user_id' => $user->id,
        'user_name' => $user->name,
        'action' => 'Guest Profile Saved',
        'description' => 'Guest saved personal clinic profile information.',
        'ip_address' => $request->ip(),
        'user_agent' => substr((string) $request->userAgent(), 0, 255),
    ]);

    return redirect('/student/account')
        ->with('success', 'Guest information saved successfully.');
}

public function showEmployeeHealthForm()
{
    /** @var \App\Models\User|null $user */
    $user = Auth::guard('student')->user() ?: Auth::user();
    if ($user?->clinicAccountTypeKey() === 'dependent') {
        return redirect()->route('health.form.dependent');
    }
    return $this->renderEmployeeHealthForm($user, false);
}

public function showDependentHealthForm()
{
    $user = Auth::guard('student')->user() ?: Auth::user();
    abort_unless($user?->clinicAccountTypeKey() === 'dependent', 403);

    return $this->renderEmployeeHealthForm($user, false);
}

public function showAdminEmployeeHealthForm()
{
    /** @var \App\Models\User|null $user */
    $user = Auth::guard('admin')->user() ?: Auth::user();
    return $this->renderEmployeeHealthForm($user, true);
}

private function renderEmployeeHealthForm(?User $user, bool $adminForm = false)
{
    if ($user) {
        $user = User::with(['adminProfile', 'adminHubProfile', 'employeeHealthProfile'])->find($user->id);
    }

    if (!$user) {
        return redirect('/login')->with('error', 'Please login first.');
    }

    if ($adminForm) {
        abort_unless($this->canUseAdminEmployeeHealthForm($user), 403);
    } elseif (!$this->shouldUseEmployeeHealthForm($user)) {
        return redirect()->route('health.form');
    }

    $employeeProfile = app(\App\Services\HealthRecordCorrectionService::class)->returnedProfile($user, 'employee')
        ?: $user->employeeHealthProfile;
    $isDependentAccount = $user->clinicAccountTypeKey() === 'dependent';
    $activeEmployeeHealthFormRequest = $employeeProfile
        ? HealthProfileCorrectionRequest::query()
            ->where('user_id', $user->id)
            ->where('employee_health_profile_id', $employeeProfile->id)
            ->whereIn('type', [
                HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION,
                HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM,
            ])
            ->active()
            ->latest('requested_at')
            ->latest('id')
            ->first()
        : null;

    if ($adminForm && $employeeProfile?->isAwaitingHealthFormReview() && !$activeEmployeeHealthFormRequest) {
        return redirect()->route('admin.settings.health-profile')
            ->with('info', 'Your health examination record is awaiting clinic approval.');
    }

    if (!$adminForm && $this->hasSubmittedEmployeeHealthProfile($user) && !$activeEmployeeHealthFormRequest) {
        return redirect('/student/account?view=health-record')
            ->with('info', 'Your health examination record has already been submitted for clinic review.');
    }

    $isReturnedForCorrection = (bool) data_get($activeEmployeeHealthFormRequest?->metadata, 'return_for_correction');
    if ($employeeProfile && $isReturnedForCorrection) {
        $employeeProfile = app(\App\Services\HealthRecordCorrectionService::class)->prefill($employeeProfile, $activeEmployeeHealthFormRequest);
    }
    $employeePrefill = $this->buildEmployeeHealthFormPrefill($user, $employeeProfile);
    $correctionNote = $isReturnedForCorrection ? $activeEmployeeHealthFormRequest->admin_note : '';
    $configuredSchoolYear = $this->configuredCurrentSchoolYear();
    if ($isReturnedForCorrection && trim((string) ($employeeProfile?->school_year ?? '')) !== '') {
        $configuredSchoolYear = trim((string) $employeeProfile->school_year);
    }
    $employeePrefill['school_year'] = $configuredSchoolYear;
    $employeePrefill['school_year_from_preferences'] = true;
    $schoolYearSnapshotToken = app(\App\Services\HealthFormSchoolYearSnapshotService::class)->issue(
        (int) $user->id,
        $configuredSchoolYear
    );
    $displayName = trim((string) ($user->name ?? ''));

    $employeeHealthFormCategory = trim((string) data_get($activeEmployeeHealthFormRequest?->metadata, 'category'))
        ?: trim((string) ($employeeProfile?->health_form_category ?? ''))
        ?: $this->employeeHealthFormRecordCategory($user);
    $employeeConsentPurpose = $this->employeeConsentPurpose($user);

    $view = $isDependentAccount ? 'student.dependent_form' : 'student.health_form_employee';

    return view($view, array_merge(compact(
        'user',
        'employeeProfile',
        'employeePrefill',
        'displayName',
        'employeeHealthFormCategory',
        'employeeConsentPurpose',
        'isDependentAccount',
        'isReturnedForCorrection',
        'correctionNote',
        'adminForm',
        'schoolYearSnapshotToken'
    ), ['currentSchoolYear' => $configuredSchoolYear]));
}

private function canUseAdminEmployeeHealthForm(User $user): bool
{
    $currentRole = User::normalizeRole((string) ($user->user_role ?? ''));
    $accessLevel = strtolower(trim((string) ($user->adminProfile?->access_level ?? '')));
    $isClinicStaff = $currentRole === User::ROLE_ADMIN
        && in_array($accessLevel, ['clinic_staff', 'clinic staff', 'staff'], true);

    return $currentRole === User::ROLE_SUPERADMIN || $isClinicStaff;
}

private function generateEmployeeHealthFormPdf(EmployeeHealthProfile $profile): string
{
    return app(EmployeeHealthFormPdfService::class)->generate($profile);
}

private function ensureEmployeeHealthDeclaration(EmployeeHealthProfile $profile, ?User $user = null): ?string
{
    $disk = $this->healthFiles();
    $existingPath = $disk->normalizePath($profile->health_declaration ?? null);

    if ($existingPath !== '' && $disk->exists($existingPath)) {
        return $existingPath;
    }

    $signatureValue = trim((string) ($profile->uploaded_signature_path ?: $profile->staff_signature));
    if ($signatureValue === '') {
        return $existingPath !== '' ? $existingPath : null;
    }

    try {
        if (str_starts_with($signatureValue, 'data:image/')) {
            $employeeSignatureSrc = $signatureValue;
        } else {
            $signaturePath = $disk->normalizePath($signatureValue);
            if ($signaturePath === '' || !$disk->exists($signaturePath)) {
                return $existingPath !== '' ? $existingPath : null;
            }

            $employeeSignatureSrc = app(\App\Services\StoredImageDataUri::class)->fromStorage($signaturePath);
        }

        $user = $user ?: $profile->user;
        $employeeCategory = trim((string) ($profile->health_form_category ?? '')) ?: 'Medical Clearance';
        $employeePurpose = $this->employeeConsentPurpose($user);
        $fullName = trim((string) ($profile->name ?? ''));
        if ($fullName === '') {
            $fullName = $this->formatDisplayNameParts(
                $profile->first_name ?: $user?->first_name,
                $profile->middle_name ?: $user?->middle_name,
                $profile->last_name ?: $user?->last_name,
                $profile->suffix_name ?: $user?->suffix_name
            );
        }

        $signatureDateSource = $profile->certified_at ?: $profile->updated_at ?: $profile->created_at;
        $signatureDate = $signatureDateSource
            ? Carbon::parse($signatureDateSource)->format('m/d/Y')
            : now()->format('m/d/Y');

        $declarationPdf = Pdf::loadView('student.print_declaration_form', [
            'user' => $user,
            'studentFullName' => $fullName,
            'categorySelected' => $employeeCategory,
            'purposeUnderline1' => $employeePurpose['purpose'],
            'purposeUnderline2' => $employeePurpose['endorsement'],
            'studentSignatureSrc' => $employeeSignatureSrc,
            'signatureDate' => $signatureDate,
            'remarks' => '',
            'isMinor' => false,
            'guardianName' => '',
            'guardianSignatureSrc' => null,
            'hideGuardianBlock' => true,
            'signatureAlt' => 'Employee Signature',
            'signatureCaption' => "Employee's Signature Over Printed Name/ Date",
            'fallbackSignerName' => 'EMPLOYEE NAME',
            'postRemarksNote' => 'Both employee and clinic staff will affix their signature if required by the Medical Clinic.',
        ])->setPaper('letter', 'portrait');

        $identifier = preg_replace('/[^A-Za-z0-9\-_]+/', '-', (string) (
            $profile->employee_number
            ?: $user?->employee_number
            ?: $profile->id
        )) ?: 'employee-' . $profile->id;
        $generatedPath = 'health_profile_employees/health_declarations/declaration-'
            . $identifier . '-' . now()->format('Ymd-His') . '.pdf';

        $disk->put($generatedPath, $declarationPdf->output());
        $profile->forceFill(['health_declaration' => $generatedPath])->save();

        return $generatedPath;
    } catch (\Throwable $exception) {
        Log::warning('Unable to generate employee health declaration PDF.', [
            'employee_health_profile_id' => $profile->id,
            'user_id' => $profile->user_id,
            ...SensitiveLogRedactor::exceptionContext($exception),
        ]);

        return $existingPath !== '' ? $existingPath : null;
    }
}

public function showStaffHealthForm()
{
    return $this->showEmployeeHealthForm();
}

private function buildEmployeeHealthFormPrefill(User $user, ?EmployeeHealthProfile $employeeProfile): array
{
    $linkedAdminProfile = $this->resolveLinkedAdminProfile($user);
    $facultyProfile = $user->clinicAccountTypeKey() === 'dependent'
        ? null
        : $this->fetchPuptFlssFacultyProfileForUser($user);
    $facultyAddress = data_get($facultyProfile, 'profile.address', []);
    $facultyBirthday = $this->normalizeDateValue(data_get($facultyProfile, 'profile.birthday'));
    $fallbackBirthday = $this->normalizeDateValue(optional($employeeProfile)->birthday ?: $user->DOB ?: optional($linkedAdminProfile)->birthday);
    $birthday = $facultyBirthday !== '' ? $facultyBirthday : $fallbackBirthday;
    $age = (string) (optional($employeeProfile)->age ?? '');
    if ($birthday !== '') {
        try {
            $age = (string) Carbon::parse($birthday)->age;
        } catch (\Throwable $exception) {
            // Leave any existing age untouched if the source date cannot be parsed.
        }
    }

    $address = trim((string) (optional($employeeProfile)->home_address ?: $this->buildPuptFlssAddress($facultyAddress) ?: optional($linkedAdminProfile)->address));
    $addressParts = array_map('trim', explode(',', $address));

    return [
        'first_name' => trim((string) (optional($employeeProfile)->first_name ?: data_get($facultyProfile, 'first_name') ?: $user->first_name)),
        'middle_name' => trim((string) (optional($employeeProfile)->middle_name ?: data_get($facultyProfile, 'middle_name') ?: $user->middle_name)),
        'last_name' => trim((string) (optional($employeeProfile)->last_name ?: data_get($facultyProfile, 'last_name') ?: $user->last_name)),
        'suffix_name' => trim((string) (optional($employeeProfile)->suffix_name ?: data_get($facultyProfile, 'suffix_name') ?: data_get($facultyProfile, 'suffixName') ?: $user->suffix_name)),
        'email' => trim((string) ($user->email ?: data_get($facultyProfile, 'email') ?: optional($linkedAdminProfile)->email)),
        'employee_number' => EmployeeNumber::fromFaculty($facultyProfile ?? [])
            ?? EmployeeNumber::normalize(optional($employeeProfile)->employee_number)
            ?? EmployeeNumber::normalize($user->employee_number)
            ?? EmployeeNumber::normalize(optional($linkedAdminProfile)->employee_number)
            ?? '',
        'id_number' => trim((string) optional($employeeProfile)->id_number),
        'office' => trim((string) (optional($employeeProfile)->office ?: data_get($facultyProfile, 'department') ?: optional($linkedAdminProfile)->office)),
        'birthday' => $birthday,
        'age' => $age,
        'civil_status' => trim((string) (optional($employeeProfile)->civil_status ?: optional($linkedAdminProfile)->civil_status)),
        'sex' => $this->normalizeSexValue(trim((string) (optional($employeeProfile)->sex ?: data_get($facultyProfile, 'profile.gender') ?: data_get($facultyProfile, 'gender') ?: $user->gender ?: optional($linkedAdminProfile)->gender))),
        'course_college' => trim((string) (optional($employeeProfile)->course_college ?: $user->course)),
        'contact_no' => trim((string) (optional($employeeProfile)->contact_no ?: $user->contact_no ?: optional($linkedAdminProfile)->contact_no)),
        'street_address' => trim((string) (optional($employeeProfile)->street ?: ($addressParts[0] ?? ''))),
        'barangay' => trim((string) (optional($employeeProfile)->barangay ?: ($addressParts[1] ?? ''))),
        'city_municipality' => trim((string) (optional($employeeProfile)->municipality ?: ($addressParts[2] ?? ''))),
        'province' => trim((string) (optional($employeeProfile)->province ?: ($addressParts[3] ?? ''))),
        'emergency_contact_person' => trim((string) (optional($employeeProfile)->emergency_contact_person ?: optional($linkedAdminProfile)->emergency_contact_person)),
        'emergency_contact_relationship' => trim((string) optional($employeeProfile)->emergency_contact_relationship),
        'emergency_contact_no' => trim((string) (optional($employeeProfile)->emergency_contact_no ?: optional($linkedAdminProfile)->emergency_contact_no)),
    ];
}

private function fetchPuptFlssFacultyProfileForUser(User $user): ?array
{
    $searchTerms = array_values(array_unique(array_filter(array_map('trim', [
        (string) ($user->email ?? ''),
        (string) ($user->employee_number ?? ''),
        (string) ($user->student_id ?? ''),
    ]))));

    if ($searchTerms === []) {
        return null;
    }

    try {
        $facultySyncService = app(\App\Services\FacultySyncService::class);
        foreach ($searchTerms as $searchTerm) {
            $faculties = $facultySyncService->fetchFaculties($searchTerm);
            $matchedFaculty = collect($faculties)
                ->filter(fn ($faculty) => is_array($faculty))
                ->first(function (array $faculty) use ($user): bool {
                    $facultyEmail = strtolower(trim((string) ($faculty['email'] ?? '')));
                    $userEmail = strtolower(trim((string) ($user->email ?? '')));
                    $facultyIdentifiers = array_filter(array_map(
                        fn ($value) => strtolower(trim((string) $value)),
                        [
                            EmployeeNumber::fromFaculty($faculty),
                            $faculty['faculty_code'] ?? '',
                            $faculty['employee_number'] ?? '',
                            $faculty['employee_no'] ?? '',
                            data_get($faculty, 'fields.faculty_code'),
                            data_get($faculty, 'fields.identifier'),
                            data_get($faculty, 'profile.faculty_code'),
                            data_get($faculty, 'profile.identifier'),
                            $faculty['faculty_id'] ?? '',
                            data_get($faculty, 'fields.faculty_id'),
                            $faculty['id'] ?? '',
                        ]
                    ));
                    $userIdentifiers = array_filter(array_map(
                        fn ($value) => strtolower(trim((string) $value)),
                        [
                            EmployeeNumber::normalize($user->employee_number),
                            $user->employee_number ?? '',
                            $user->student_id ?? '',
                        ]
                    ));

                    return ($facultyEmail !== '' && $facultyEmail === $userEmail)
                        || array_intersect($facultyIdentifiers, $userIdentifiers) !== [];
                });

            if (is_array($matchedFaculty)) {
                return $matchedFaculty;
            }
        }
    } catch (\Throwable $exception) {
        Log::warning('PUPT-FLSS employee health form prefill unavailable', [
            'user_id' => $user->id,
            ...SensitiveLogRedactor::exceptionContext($exception),
        ]);
    }

    return null;
}

private function buildPuptFlssAddress($address): string
{
    if (!is_array($address)) {
        return '';
    }

    $houseStreet = trim(implode(' ', array_filter(array_map(
        fn ($value) => trim((string) $value),
        [
            data_get($address, 'house_num'),
            data_get($address, 'street'),
        ]
    ))));

    return trim(implode(', ', array_filter(array_map(
        fn ($value) => trim((string) $value),
        [
            $houseStreet,
            data_get($address, 'barangay'),
            data_get($address, 'city'),
            data_get($address, 'province'),
        ]
    ))));
}

private function normalizeDateValue($value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }

    try {
        return Carbon::parse($value)->format('Y-m-d');
    } catch (\Throwable $exception) {
        return '';
    }
}

public function storeAdminEmployeeHealthForm(Request $request)
{
    return $this->storeEmployeeHealthForm($request, true);
}

public function storeEmployeeHealthForm(Request $request, bool $adminForm = false)
{
    if (!$adminForm && (Auth::guard('student')->user() ?: Auth::user())?->clinicAccountTypeKey() === 'dependent'
        && !$request->routeIs('store.health.form.dependent')) {
        return redirect()->route('health.form.dependent');
    }

    try {
        return $this->processEmployeeHealthForm($request, $adminForm);
    } catch (ValidationException|AuthorizationException|HttpExceptionInterface $exception) {
        throw $exception;
    } catch (\Throwable $exception) {
        $user = Auth::guard($adminForm ? 'admin' : 'student')->user() ?: Auth::user();

        Log::error('Employee health form save failed', array_merge([
            'user_id' => $user?->id,
        ], SensitiveLogRedactor::exceptionContext($exception)));

        return back()
            ->withInput(HealthFormRecoveryInput::fromRequest($request))
            ->with('error', 'We could not save the health form. Your text entries were kept. Please reselect uploaded files and redraw your signature, then try again.');
    }
}

public function storeDependentHealthForm(Request $request)
{
    $user = Auth::guard('student')->user() ?: Auth::user();
    abort_unless($user?->clinicAccountTypeKey() === 'dependent', 403);

    return $this->storeEmployeeHealthForm($request);
}

private function processEmployeeHealthForm(Request $request, bool $adminForm = false)
{
    /** @var \App\Models\User|null $user */
    $user = $adminForm
        ? (Auth::guard('admin')->user() ?: Auth::user())
        : (Auth::guard('student')->user() ?: Auth::user());
    if ($user) {
        $user = User::with(['adminProfile', 'adminHubProfile', 'employeeHealthProfile'])->find($user->id);
    }

    if (!$user) {
        return redirect('/login')->with('error', 'Please login first.');
    }

    $isDependentAccount = !$adminForm && $user->clinicAccountTypeKey() === 'dependent';
    $isFacultyAccount = !$isDependentAccount && $user->clinicAccountTypeKey() === 'faculty';
    $isAdminEmployeeAccount = !$isDependentAccount && !$isFacultyAccount;

    if ($adminForm) {
        abort_unless($this->canUseAdminEmployeeHealthForm($user), 403);
    } elseif (!$this->shouldUseEmployeeHealthForm($user)) {
        return redirect()->route('health.form')
            ->with('info', 'Please use the student/applicant Health Information Form.');
    }

    // Serialize self-service submissions, including the first form when no profile exists.
    if ($adminForm && !$request->attributes->get('admin_health_form_transaction')) {
        $request->attributes->set('admin_health_form_transaction', true);
        try {
            return DB::transaction(function () use ($request, $user) {
                User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                return $this->processEmployeeHealthForm($request, true);
            });
        } finally {
            $request->attributes->remove('admin_health_form_transaction');
        }
    }

    $existingEmployeeProfile = app(\App\Services\HealthRecordCorrectionService::class)->returnedProfile($user, 'employee')
        ?: $user->employeeHealthProfile;
    $employeeHistory = app(EmployeeHealthFormHistoryService::class);
    $activeEmployeeHealthFormRequest = $existingEmployeeProfile
        ? HealthProfileCorrectionRequest::query()
            ->where('user_id', $user->id)
            ->where('employee_health_profile_id', $existingEmployeeProfile->id)
            ->whereIn('type', [
                HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION,
                HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM,
            ])
            ->active()
            ->latest('requested_at')
            ->latest('id')
            ->first()
        : null;

    if ($adminForm && $existingEmployeeProfile?->isAwaitingHealthFormReview() && !$activeEmployeeHealthFormRequest) {
        return redirect()->route('admin.settings.health-profile')
            ->with('info', 'Your health examination record is awaiting clinic approval.');
    }

    if ($existingEmployeeProfile && !$adminForm && !$activeEmployeeHealthFormRequest) {
        return redirect('/student/account?view=health-record')
            ->with('info', 'Your health examination record has already been submitted for clinic review.');
    }

    $isReturnedForCorrection = (bool) data_get($activeEmployeeHealthFormRequest?->metadata, 'return_for_correction');
    if ($isReturnedForCorrection && !$request->attributes->get('returned_form_transaction')) {
        $request->attributes->set('returned_form_transaction', true);
        return DB::transaction(function () use ($request, $adminForm, $existingEmployeeProfile, $activeEmployeeHealthFormRequest) {
            EmployeeHealthProfile::query()->whereKey($existingEmployeeProfile->id)->lockForUpdate()->firstOrFail();
            app(\App\Services\HealthRecordCorrectionService::class)->resubmissionTarget($existingEmployeeProfile, $activeEmployeeHealthFormRequest);
            return $this->processEmployeeHealthForm($request, $adminForm);
        });
    }

    if ($existingEmployeeProfile && (
        in_array($existingEmployeeProfile->clearance_status, ['Approved', 'Issued', 'Fully Cleared', 'Cleared'], true)
        || $existingEmployeeProfile->verified_at
    )) {
        $employeeHistory->ensureApprovedSnapshot($existingEmployeeProfile);
    }

    $employeeHealthFormCategory = trim((string) data_get($activeEmployeeHealthFormRequest?->metadata, 'category'))
        ?: trim((string) ($existingEmployeeProfile?->health_form_category ?? ''))
        ?: $this->employeeHealthFormRecordCategory($user);
    $request->merge(['employee_health_form_category' => $employeeHealthFormCategory]);

    $employeeNumberRule = Rule::unique('health_profile_emp', 'employee_number')
        ->where(fn ($query) => $query->whereNull('deleted_at'));
    if (($adminForm || $isReturnedForCorrection) && $existingEmployeeProfile) {
        $employeeNumberRule->ignore($existingEmployeeProfile->id);
    }

    $employeeBirthdayMin = '1950-01-01';
    $employeeBirthdayMax = Carbon::today()->subYears(15)->toDateString();
    $schoolYearSnapshot = app(\App\Services\HealthFormSchoolYearSnapshotService::class)->resolve(
        $request->input('school_year_snapshot'),
        (int) ($user?->id ?? 0)
    );
    $configuredSchoolYear = $schoolYearSnapshot ?: $this->configuredCurrentSchoolYear();

    $validated = $request->validate([
        'employee_number' => $isDependentAccount ? ['prohibited'] : [
            'nullable',
            'string',
            'regex:/^\d{5}$/',
            $employeeNumberRule,
        ],
        'id_number' => $isDependentAccount
            ? ['required', 'string', 'max:120']
            : ['prohibited'],
        'first_name' => ['required', 'string', 'max:120'],
        'middle_name' => ['nullable', 'string', 'max:120'],
        'last_name' => ['required', 'string', 'max:120'],
        'suffix_name' => ['nullable', 'string', 'max:120'],
        'street_address' => ['required', 'string', 'max:255'],
        'barangay' => ['required', 'string', 'max:120'],
        'city_municipality' => ['required', 'string', 'max:120'],
        'province' => ['required', 'string', 'max:120'],
        'contact_no' => ['required', 'string', 'size:11', 'regex:/^09\d{9}$/'],
        'emergency_contact_person' => ['required', 'string', 'max:255'],
        'emergency_contact_relationship' => ['required', 'string', 'max:120'],
        'emergency_contact_relationship_other' => ['nullable', 'string', 'max:120'],
        'emergency_contact_no' => $isDependentAccount
            ? ['required', 'string', 'size:11', 'regex:/^09\d{9}$/']
            : ['required', 'string', 'max:24', new \App\Rules\PhilippinePhoneNumber()],
        'form_date' => ['required', 'date'],
        'office' => $isDependentAccount || $isFacultyAccount
            ? ['nullable', 'string', 'max:255']
            : ['required', 'string', 'max:255'],
        'office_other' => ['nullable', 'string', 'max:255'],
        'school_year' => ['nullable', 'string', 'max:40'],
        'school_year_not_applicable' => ['nullable', 'boolean'],
        'school_year_from' => $configuredSchoolYear !== '' ? ['nullable'] : ['nullable', 'integer', 'digits:4', 'between:1950,2100', 'required_with:school_year_to'],
        'school_year_to' => $configuredSchoolYear !== '' ? ['nullable'] : ['nullable', 'integer', 'digits:4', 'between:1950,2100', 'required_with:school_year_from'],
        'age' => ['required', 'numeric', 'min:15', 'max:100'],
        'sex' => ['required', 'string', 'max:40'],
        'civil_status' => ['required', 'string', 'max:80'],
        'birthday' => ['required', 'date', 'after_or_equal:' . $employeeBirthdayMin, 'before_or_equal:' . $employeeBirthdayMax],
        'past_medical_history' => ['nullable', 'array'],
        'past_medical_history.*' => ['string', 'max:80'],
        'past_medical_history_others' => ['nullable', 'string', 'max:255'],
        'previous_hospitalization' => ['nullable', 'boolean'],
        'previous_hospitalization_details' => ['nullable', 'string', 'max:1000'],
        'operation_surgery' => ['nullable', 'boolean'],
        'operation_surgery_details' => ['nullable', 'string', 'max:1000'],
        'current_medications' => ['nullable', 'string', 'max:1000'],
        'allergies' => ['nullable', 'string', 'max:1000'],
        'family_history' => ['nullable', 'array'],
        'family_history.*' => ['string', 'max:80'],
        'family_history_others' => ['nullable', 'string', 'max:255'],
        'cigarette_smoking' => ['required', 'boolean'],
        'alcohol_drinking' => ['required', 'boolean'],
        'traveled_abroad' => ['required', 'boolean'],
        ...\App\Support\LatestTravelDetails::rules(),
        'has_disability' => ['required', 'boolean'],
        ...\App\Support\EmployeeDisabilityDetails::rules(),
        'student_photo' => [($isReturnedForCorrection && $existingEmployeeProfile?->student_photo) ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png', 'extensions:jpg,jpeg,png', 'max:1024'],
        'health_declaration' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:1024'],
        'medical_certificate' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:1024'],
        'chest_xray_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:1024'],
        'pwd_id_proof' => ['nullable', 'file', 'mimes:pdf', 'extensions:pdf', 'max:1024'],
        'vital_signs_distress_status' => ['nullable', 'string', 'max:80'],
        'height' => ['nullable', 'string', 'max:40'],
        'weight' => ['nullable', 'string', 'max:40'],
        'bmi' => ['nullable', 'string', 'max:40'],
        'bp' => ['nullable', 'string', 'max:40'],
        'hr' => ['nullable', 'string', 'max:40'],
        'rr' => ['nullable', 'string', 'max:40'],
        'temperature' => ['nullable', 'string', 'max:40'],
        'head_findings' => ['nullable', 'array'],
        'eyes_findings' => ['nullable', 'array'],
        'ears_findings' => ['nullable', 'array'],
        'throat_findings' => ['nullable', 'array'],
        'chest_lungs_findings' => ['nullable', 'array'],
        'chest_xray_result' => ['nullable', 'string', 'max:120'],
        'breast_findings' => ['nullable', 'string', 'max:120'],
        'heart_murmur' => ['nullable', 'string', 'max:120'],
        'heart_rhythm' => ['nullable', 'string', 'max:120'],
        'abdomen_findings' => ['nullable', 'string', 'max:120'],
        'genito_urinary_date_lmp' => ['nullable', 'date'],
        'extremities_findings' => ['nullable', 'string', 'max:120'],
        'vertebral_column_findings' => ['nullable', 'string', 'max:120'],
        'skin_findings' => ['nullable', 'array'],
        'working_impression' => ['nullable', 'string', 'max:1000'],
        'fit_status' => ['nullable', 'string', 'max:120'],
        'for_work_up' => ['nullable', 'string', 'max:1000'],
        'referred_to' => ['nullable', 'array'],
        'referred_to.*' => ['string', 'max:80'],
        'referred_to_others' => ['nullable', 'string', 'max:255'],
        'follow_up_on' => ['nullable', 'date'],
        'physician_signature' => ['nullable', 'string', 'max:255'],
        'employee_signature_method' => ['required', 'in:draw,upload'],
        'employee_signature' => ['nullable', 'string'],
        'uploaded_signature' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'extensions:png,jpg,jpeg', 'max:1024'],
        'employee_health_form_category' => [
            'required',
            'string',
            'max:120',
        ],
        'employee_consent_acknowledged' => ['accepted'],
        'employee_health_profile_certified' => ['accepted'],
    ], [
        'employee_number.unique' => 'This employee number is already registered. Please use the correct employee number for this account.',
        'school_year_from.required_with' => 'Select both the starting and ending school years.',
        'school_year_to.required_with' => 'Select both the starting and ending school years.',
        'birthday.after_or_equal' => 'Birthday must be January 1, 1950 or later.',
        'birthday.before_or_equal' => 'Age must be at least 15 years old.',
        'age.min' => 'Age must be at least 15 years old.',
    ]);

    if ($isFacultyAccount) {
        $validated['office'] = null;
    } elseif ($isAdminEmployeeAccount) {
        $department = trim((string) ($validated['office'] ?? ''));
        if ($department === 'Other') {
            $department = trim((string) ($validated['office_other'] ?? ''));
        } elseif (!in_array($department, config('health_form.employee_departments'), true)) {
            throw ValidationException::withMessages(['office' => 'Select a department from the list or choose Other.']);
        }
        if ($department === '') {
            throw ValidationException::withMessages(['office_other' => 'Enter your department.']);
        }
        $validated['office'] = $department;
    }

    $relationship = trim((string) $validated['emergency_contact_relationship']);
    if ($relationship === 'Other') {
        $relationship = trim((string) ($validated['emergency_contact_relationship_other'] ?? ''));
    } elseif (!in_array($relationship, config('health_form.emergency_contact_relationships'), true)) {
        throw ValidationException::withMessages([
            'emergency_contact_relationship' => 'Select a relationship from the list or choose Other.',
        ]);
    }
    if ($relationship === '') {
        throw ValidationException::withMessages([
            'emergency_contact_relationship_other' => 'Enter the emergency contact relationship.',
        ]);
    }
    $validated['emergency_contact_relationship'] = $relationship;

    $linkedEmployee = $isDependentAccount ? $existingEmployeeProfile?->linkedEmployee : null;

    $schoolYearFrom = trim((string) ($validated['school_year_from'] ?? ''));
    $schoolYearTo = trim((string) ($validated['school_year_to'] ?? ''));
    if ($configuredSchoolYear !== '') {
        $validated['school_year'] = $configuredSchoolYear;
    } elseif ($request->boolean('school_year_not_applicable')) {
        $validated['school_year'] = null;
    } elseif ($schoolYearFrom !== '' && $schoolYearTo !== '') {
        if ((int) $schoolYearTo !== (int) $schoolYearFrom + 1) {
            throw ValidationException::withMessages([
                'school_year_to' => 'The ending year must be one year after the starting year.',
            ]);
        }

        $validated['school_year'] = sprintf('%04d-%04d', (int) $schoolYearFrom, (int) $schoolYearTo);
    } else {
        $legacySchoolYear = trim((string) (
            $validated['school_year']
            ?? $existingEmployeeProfile?->school_year
            ?? ''
        ));
        $validated['school_year'] = $legacySchoolYear !== '' ? $legacySchoolYear : null;
    }

    $employeeSignatureMethod = (string) $validated['employee_signature_method'];
    if ($employeeSignatureMethod === 'draw' && trim((string) $request->input('employee_signature')) === '') {
        throw ValidationException::withMessages([
            'employee_signature' => 'Please draw your signature before submitting.',
        ]);
    }

    if ($employeeSignatureMethod === 'upload' && !$request->hasFile('uploaded_signature')) {
        throw ValidationException::withMessages([
            'uploaded_signature' => 'Please upload your signature file before submitting.',
        ]);
    }

    $signaturePath = null;
    $signatureType = null;
    if ($employeeSignatureMethod === 'upload' && $request->hasFile('uploaded_signature')) {
        $signaturePath = $this->healthFiles()->store(
            $request->file('uploaded_signature'),
            'health_profile_employees/signatures'
        );
        $signatureType = 'uploaded';
    } elseif ($employeeSignatureMethod === 'draw' && trim((string) $request->input('employee_signature')) !== '') {
        $signatureData = trim((string) $request->input('employee_signature'));
        if (!preg_match('/^data:image\/(png|jpe?g);base64,(.+)$/s', $signatureData, $signatureMatches)) {
            throw ValidationException::withMessages([
                'employee_signature' => 'Drawn e-signature is invalid. Please clear it and draw again.',
            ]);
        }
        $decodedSignature = base64_decode($signatureMatches[2], true);
        if ($decodedSignature === false || $decodedSignature === '') {
            throw ValidationException::withMessages([
                'employee_signature' => 'Drawn e-signature is empty. Please draw your signature again.',
            ]);
        }
        $signatureExtension = strtolower($signatureMatches[1]) === 'png' ? 'png' : 'jpg';
        $signaturePath = 'health_profile_employees/signatures/signature_' . uniqid('', true) . '.' . $signatureExtension;
        $this->healthFiles()->put($signaturePath, $decodedSignature);
        $signatureType = 'drawn';
    }

    $validated['middle_name'] = $this->normalizeOptionalNamePart($validated['middle_name'] ?? null);
    $validated['suffix_name'] = $this->normalizeOptionalNamePart($validated['suffix_name'] ?? null);
    $fullName = $this->formatDisplayNameParts(
        $validated['first_name'],
        $validated['middle_name'],
        $validated['last_name'],
        $validated['suffix_name']
    );
    $homeAddress = trim(implode(', ', array_filter([
        $validated['street_address'],
        $validated['barangay'],
        $validated['city_municipality'],
        $validated['province'],
    ])));
    $employeeRequirementFiles = [
        'student_photo' => 'health_profile_employees/photos',
        'health_declaration' => 'health_profile_employees/health_declarations',
        'medical_certificate' => 'health_profile_employees/medical_certificates',
        'chest_xray_document' => 'health_profile_employees/chest_xray_documents',
        'pwd_id_proof' => 'health_profile_employees/pwd_id_proofs',
    ];
    $employeeRequirementPaths = [];
    foreach ($employeeRequirementFiles as $field => $directory) {
        $employeeRequirementPaths[$field] = $request->hasFile($field)
            ? $this->healthFiles()->store($request->file($field), $directory)
            : ($field === 'student_photo'
                ? ($existingEmployeeProfile?->student_photo ?: null)
                : ($existingEmployeeProfile?->{$field} ?: null));
    }

    $employeeHealthDeclarationPath = $employeeRequirementPaths['health_declaration'];
    if (empty($employeeHealthDeclarationPath) && !empty($signaturePath)) {
        $employeeCategory = $validated['employee_health_form_category'];
        $employeePurpose = $this->employeeConsentPurpose($user);
        $employeeSignatureSrc = app(\App\Services\StoredImageDataUri::class)->fromStorage($signaturePath);

        $declarationPdf = Pdf::loadView('student.print_declaration_form', [
            'user' => $user,
            'studentFullName' => $fullName,
            'categorySelected' => $employeeCategory,
            'purposeUnderline1' => $employeePurpose['purpose'],
            'purposeUnderline2' => $employeePurpose['endorsement'],
            'studentSignatureSrc' => $employeeSignatureSrc,
            'signatureDate' => now()->format('m/d/Y'),
            'remarks' => '',
            'isMinor' => false,
            'guardianName' => '',
            'guardianSignatureSrc' => null,
            'hideGuardianBlock' => true,
            'signatureAlt' => $isDependentAccount ? 'Dependent Signature' : 'Employee Signature',
            'signatureCaption' => $isDependentAccount ? "Dependent's Signature Over Printed Name/ Date" : "Employee's Signature Over Printed Name/ Date",
            'fallbackSignerName' => $isDependentAccount ? 'DEPENDENT NAME' : 'EMPLOYEE NAME',
            'postRemarksNote' => 'Both employee and clinic staff will affix their signature if required by the Medical Clinic.',
        ])->setPaper('letter', 'portrait');

        $declarationIdentifier = $isDependentAccount
            ? 'dependent-' . $user->id
            : (preg_replace('/[^A-Za-z0-9\-_]+/', '-', (string) (
                $validated['employee_number'] ?? $user->employee_number ?? $user->id
            )) ?: 'employee-' . $user->id);
        $employeeHealthDeclarationPath = 'health_profile_employees/health_declarations/declaration-'
            . $declarationIdentifier . '-' . now()->format('Ymd-His') . '.pdf';
        $this->healthFiles()->put($employeeHealthDeclarationPath, $declarationPdf->output());
    }

    $profile = $existingEmployeeProfile ?: new EmployeeHealthProfile();
    $profile->fill([
        'user_id' => $user->id,
        'employee_number' => $isDependentAccount ? null : ($validated['employee_number'] ?? null),
        ...($isDependentAccount && Schema::hasColumn('health_profile_emp', 'id_number') ? [
            'id_number' => $validated['id_number'],
        ] : []),
        ...($isDependentAccount && Schema::hasColumn('health_profile_emp', 'linked_employee_user_id') ? [
            'linked_employee_user_id' => $linkedEmployee?->id,
        ] : []),
        ...(\Schema::hasColumn('health_profile_emp', 'health_form_category') ? [
            'health_form_category' => $validated['employee_health_form_category'],
        ] : []),
        'first_name' => $validated['first_name'],
        'middle_name' => $validated['middle_name'] ?? null,
        'last_name' => $validated['last_name'],
        'suffix_name' => $validated['suffix_name'] ?? null,
        'name' => $fullName,
        'home_address' => $homeAddress,
        ...(\Schema::hasColumn('health_profile_emp', 'street') ? [
            'street' => $validated['street_address'],
        ] : []),
        ...(\Schema::hasColumn('health_profile_emp', 'barangay') ? [
            'barangay' => $validated['barangay'],
        ] : []),
        ...(\Schema::hasColumn('health_profile_emp', 'municipality') ? [
            'municipality' => $validated['city_municipality'],
        ] : []),
        ...(\Schema::hasColumn('health_profile_emp', 'province') ? [
            'province' => $validated['province'],
        ] : []),
        'contact_no' => $validated['contact_no'],
        'emergency_contact_person' => $validated['emergency_contact_person'],
        'emergency_contact_relationship' => $validated['emergency_contact_relationship'] ?? $existingEmployeeProfile?->emergency_contact_relationship,
        'emergency_contact_no' => $validated['emergency_contact_no'],
        'form_date' => $validated['form_date'],
        'office' => $validated['office'] ?? null,
        'school_year' => $validated['school_year'] ?? null,
        'age' => $validated['age'],
        'sex' => $validated['sex'],
        'civil_status' => $validated['civil_status'],
        'birthday' => $validated['birthday'],
        'past_medical_history' => array_values($request->input('past_medical_history', [])),
        'past_medical_history_others' => $validated['past_medical_history_others'] ?? null,
        'previous_hospitalization' => $request->boolean('previous_hospitalization'),
        'previous_hospitalization_details' => $request->boolean('previous_hospitalization') ? $request->input('previous_hospitalization_details') : null,
        'operation_surgery' => $request->boolean('operation_surgery'),
        'operation_surgery_details' => $request->boolean('operation_surgery') ? $request->input('operation_surgery_details') : null,
        'current_medications' => $validated['current_medications'] ?? null,
        'allergies' => $validated['allergies'] ?? null,
        'family_history' => array_values($request->input('family_history', [])),
        'family_history_others' => $validated['family_history_others'] ?? null,
        'cigarette_smoking' => $request->boolean('cigarette_smoking'),
        'alcohol_drinking' => $request->boolean('alcohol_drinking'),
        'traveled_abroad' => $request->boolean('traveled_abroad'),
        ...\App\Support\LatestTravelDetails::values($request->boolean('traveled_abroad'), $validated),
        'has_disability' => $request->boolean('has_disability'),
        'disability_type' => \App\Support\EmployeeDisabilityDetails::value($request->boolean('has_disability'), $validated),
        ...(\Schema::hasColumn('health_profile_emp', 'employee_photo') ? [
            'employee_photo' => $employeeRequirementPaths['student_photo'],
        ] : [
            'student_photo' => $employeeRequirementPaths['student_photo'],
        ]),
        'health_declaration' => $employeeHealthDeclarationPath,
        'medical_certificate' => $employeeRequirementPaths['medical_certificate'],
        'chest_xray_document' => $employeeRequirementPaths['chest_xray_document'],
        'pwd_id_proof' => $employeeRequirementPaths['pwd_id_proof'],
        'vital_signs_distress_status' => $validated['vital_signs_distress_status'] ?? null,
        'height' => $validated['height'] ?? null,
        'weight' => $validated['weight'] ?? null,
        'bmi' => $validated['bmi'] ?? null,
        'bp' => $validated['bp'] ?? null,
        'hr' => $validated['hr'] ?? null,
        'rr' => $validated['rr'] ?? null,
        'temperature' => $validated['temperature'] ?? null,
        'head_findings' => array_values($request->input('head_findings', [])),
        'eyes_findings' => array_values($request->input('eyes_findings', [])),
        'ears_findings' => array_values($request->input('ears_findings', [])),
        'throat_findings' => array_values($request->input('throat_findings', [])),
        'chest_lungs_findings' => array_values($request->input('chest_lungs_findings', [])),
        'chest_xray_result' => $validated['chest_xray_result'] ?? null,
        'breast_findings' => $validated['breast_findings'] ?? null,
        'heart_murmur' => $validated['heart_murmur'] ?? null,
        'heart_rhythm' => $validated['heart_rhythm'] ?? null,
        'abdomen_findings' => $validated['abdomen_findings'] ?? null,
        'genito_urinary_date_lmp' => $validated['genito_urinary_date_lmp'] ?? null,
        'extremities_findings' => $validated['extremities_findings'] ?? null,
        'vertebral_column_findings' => $validated['vertebral_column_findings'] ?? null,
        'skin_findings' => array_values($request->input('skin_findings', [])),
        'working_impression' => $validated['working_impression'] ?? null,
        'fit_status' => $validated['fit_status'] ?? null,
        'for_work_up' => $validated['for_work_up'] ?? null,
        'referred_to' => array_values($request->input('referred_to', [])),
        'referred_to_others' => $validated['referred_to_others'] ?? null,
        'follow_up_on' => $validated['follow_up_on'] ?? null,
        'physician_signature' => $validated['physician_signature'] ?? null,
        'staff_signature' => null,
        'uploaded_signature_path' => $signaturePath,
        'signature_type' => $signatureType,
        'certified_at' => now(),
        'submission_status' => 'submitted',
        'clearance_status' => 'For Verification',
        'pending_reason' => null,
        'documents_valid' => null,
        'resubmission_required_fields' => null,
        'resubmission_requested_at' => null,
        'pending_compliance_reminder_sent_at' => null,
        'pending_compliance_reminder_count' => 0,
        'resubmitted_at' => $activeEmployeeHealthFormRequest
            ? now()
            : $existingEmployeeProfile?->resubmitted_at,
        'verified_at' => null,
        'approved_by_user_id' => null,
    ]);
    if (Schema::hasColumn('health_profile_emp', 'privacy_consent_version')) {
        $profile->privacy_consent_version = config('health_form_privacy.consent_version');
    }
    if (Schema::hasColumn('health_profile_emp', 'privacy_consent_at')) {
        $profile->privacy_consent_at = now();
    }
    $profile->save();

    $user->contact_no = $validated['contact_no'];
    $user->DOB = $validated['birthday'];
    $user->first_name = $validated['first_name'];
    $user->middle_name = $validated['middle_name'] ?? null;
    $user->last_name = $validated['last_name'];
    if (\Schema::hasColumn('users', 'suffix_name')) {
        $user->suffix_name = $validated['suffix_name'] ?? null;
    }
    $user->name = $fullName;
    $user->gender = $validated['sex'];
    if (!$isDependentAccount) {
        $user->employee_number = $validated['employee_number'] ?? null;
    }
    $user->is_health_profile_completed = 0;
    $user->save();

    // Capture the submitted identity/contact details, not the user's previous values.
    $profile->setRelation('user', $user);
    $this->generateEmployeeHealthFormPdf($profile);
    $employeeSubmission = $employeeHistory->createSubmittedSnapshot(
        $profile->fresh(['user', 'approvedBy']),
        $activeEmployeeHealthFormRequest
    );

    if ($activeEmployeeHealthFormRequest) {
        $requestMetadata = is_array($activeEmployeeHealthFormRequest->metadata)
            ? $activeEmployeeHealthFormRequest->metadata
            : [];
        $requestMetadata['submitted_category'] = $profile->health_form_category;
        $requestMetadata['health_form_submission_id'] = $employeeSubmission->id;

        $activeEmployeeHealthFormRequest->forceFill([
            'status' => HealthProfileCorrectionRequest::STATUS_SUBMITTED,
            'submitted_at' => now(),
            'health_form_submission_id' => $employeeSubmission->id,
            'metadata' => $requestMetadata,
        ])->save();
    }

    \App\Models\ActivityLog::create([
        'user_id' => $user->id,
        'user_name' => $user->name,
        'action' => 'Employee Health Examination Submitted',
        'description' => $adminForm
            ? 'Super Admin/Clinic Staff submitted a Health Examination Record for clinic approval.'
            : ($isDependentAccount
                ? 'Dependent submitted a Health Examination Record.'
                : 'Faculty/administrative employee submitted a Health Examination Record.'),
        'ip_address' => $request->ip(),
        'user_agent' => $request->userAgent(),
    ]);

    if ($adminForm) {
        return redirect()->route('admin.settings.health-profile')
            ->with('success', 'Health Examination Record submitted successfully and is awaiting clinic approval.');
    }

    return redirect('/student/account?view=health-record')
        ->with('success', 'Health Examination Record submitted successfully.')
        ->with('employee_health_profile_submitted', $profile->id);
}

public function storeStaffHealthForm(Request $request)
{
    return $this->storeEmployeeHealthForm($request);
}

public function validateHealthFormReference(Request $request)
{
    /** @var \App\Models\User|null $user */
    $user = Auth::guard('student')->user() ?: Auth::user();
    if ($this->isDependentProfileUser($user)) {
        return response()->json([
            'success' => false,
            'message' => 'Please complete the Dependent Information Form assigned to your account.',
            'redirect_url' => route('dependent.profile.form'),
        ], 403);
    }

    $linkedAdminProfile = $this->resolveLinkedAdminProfile($user);
    $existingHealthProfile = $user
        ? HealthProfile::query()->where('user_id', $user->id)->first()
        : null;
    $studentNumberReference = $user ? $this->enrolledStudentReferenceNumber($user, $existingHealthProfile) : '';
    $storedAdmissionReference = $user ? $this->resolveReferenceNumber($user, $existingHealthProfile) : '';

    $formMode = strtolower(trim((string) $request->input('form_mode')));
    $isStudentFormVerification = $formMode === 'student';
    $isTransfereeFormVerification = $formMode === 'transferee';
    $isApplicantFormVerification = $formMode === 'applicant';
    $requestedReferenceMode = trim((string) $request->input('reference_mode_selected'));
    $isAdmissionFormVerification = $isApplicantFormVerification
        || (!$isStudentFormVerification && $requestedReferenceMode === 'admission');

    $submittedReference = strtoupper(trim((string) $request->input('reference_number')));
    if ($isTransfereeFormVerification) {
        if (!$user || $user->applicant_type !== 'transferee') {
            return response()->json([
                'success' => false,
                'message' => 'This SIS Reference Number option is only available for transferee applicants.',
            ], 403);
        }

        $validated = $request->validate([
            'reference_number' => [
                'required', 'string', 'size:14', 'regex:/^\d{4}-\d{4}-\d{4}$/',
                Rule::unique('users', 'sis_reference_number')->ignore($user->id),
                Rule::unique('health_profiles', 'sis_reference_number')->ignore($existingHealthProfile?->id),
            ],
        ], [
            'reference_number.size' => 'Enter a valid SIS Reference Number in the format 0000-0000-0000.',
            'reference_number.regex' => 'Enter a valid SIS Reference Number in the format 0000-0000-0000.',
            'reference_number.unique' => 'This SIS Reference Number is already linked to another account.',
        ]);

        $sisReference = trim((string) $validated['reference_number']);
        $user->sis_reference_number = $sisReference;
        $user->save();
        RateLimiter::clear($this->healthReferenceAttemptKey($request, $user));

        return response()->json([
            'success' => true,
            'reference_number' => $sisReference,
            'message' => 'SIS Reference Number format accepted. No external SIS lookup is performed.',
        ]);
    }

    if ($isAdmissionFormVerification && $this->isLocalHealthFormTestReference($submittedReference)) {
        $this->persistResolvedReferenceNumber($user, $submittedReference, $existingHealthProfile);
        RateLimiter::clear($this->healthReferenceAttemptKey($request, $user));

        return response()->json([
            'success' => true,
            'reference_number' => $submittedReference,
            'message' => 'Local test reference verified. This is only allowed in local testing.',
        ]);
    }

    if ($user && !$isAdmissionFormVerification && $this->wantsManualStudentNumberMode($request)) {
        if (!$isStudentFormVerification) {
            $manualModeLookup = $this->fetchPuptasApplicantLookupForUser($user);
            $manualModeApplicantData = is_array($manualModeLookup['data'] ?? null)
                ? $manualModeLookup['data']
                : null;

            if (!$this->canUseManualStudentNumberMode(
                $user,
                $existingHealthProfile,
                $manualModeApplicantData,
                (string) ($manualModeLookup['outcome'] ?? 'not_found')
            )) {
                return response()->json([
                    'success' => false,
                    'message' => 'This Student ID option is only available for current students and OJT students.',
                ], 403);
            }
        }

        $validated = $request->validate([
            'reference_number' => ['required', 'string', 'max:120', 'regex:/^\d{4}-\d{5}-[A-Za-z]{2}-\d+$/'],
        ]);

        $studentNumberReference = $this->normalizeManualStudentNumber($validated['reference_number']);
        if ($this->studentNumberBelongsToAnotherUser($user, $studentNumberReference)) {
            return response()->json([
                'success' => false,
                'code' => 'duplicate_student_number',
                'message' => $this->duplicateStudentNumberMessage(),
            ], 422);
        }

        $replaceInitialLadderizedNumber = $this->canEnterInitialDirectLadderizedStudentNumber(
            $user,
            $existingHealthProfile
        );
        $this->persistResolvedStudentNumber(
            $user,
            $existingHealthProfile,
            $studentNumberReference,
            $replaceInitialLadderizedNumber
        );
        $this->persistResolvedReferenceNumber($user, $studentNumberReference, $existingHealthProfile);
        $guisisResult = app(GuisisApiService::class)->getStudentByStudentNumberDetailed($studentNumberReference);
        $guisisMessage = ($guisisResult['ok'] ?? false)
            ? 'Student ID verified from GUISIS.'
            : ((int) ($guisisResult['status'] ?? 0) === 404
                ? 'Student ID accepted. No matching GUISIS record was found.'
                : 'Student ID accepted. GUISIS verification is currently unavailable.');

        return response()->json([
            'success' => true,
            'reference_number' => $studentNumberReference,
            'message' => $guisisMessage,
        ]);
    }

    $accountLookup = null;
    if (!$isAdmissionFormVerification && $studentNumberReference !== '') {
        $referenceMode = 'student_number';
        $accountApplicantData = null;
        $accountLookupOutcome = 'skipped_student_number';
    } elseif ($storedAdmissionReference !== '') {
        $referenceMode = 'admission';
        $accountApplicantData = null;
        $accountLookupOutcome = 'stored_reference';
    } else {
        $accountLookup = $this->fetchPuptasApplicantLookupForUser($user);
        $accountApplicantData = is_array($accountLookup['data'] ?? null) ? $accountLookup['data'] : null;
        $accountLookupOutcome = (string) ($accountLookup['outcome'] ?? 'not_found');
        $referenceMode = $this->resolveHealthReferenceMode(
            $user,
            $linkedAdminProfile,
            $accountApplicantData,
            $accountLookupOutcome
        );
    }

    if ($referenceMode === 'verification_unavailable') {
        $lookupStatus = (int) ($accountLookup['status'] ?? 0);
        $isRateLimited = $lookupStatus === 429;

        return response()->json([
            'success' => false,
            'service_unavailable' => true,
            'rate_limited' => $isRateLimited,
            'message' => trim((string) ($accountLookup['message'] ?? ''))
                ?: 'PUPTAS verification is temporarily unavailable. Please try again later or contact Admissions or clinic staff.',
        ], $isRateLimited ? 429 : 503);
    }

    if ($referenceMode !== 'admission') {
        if ($referenceMode === 'student_number' && $studentNumberReference !== '') {
            $this->persistResolvedReferenceNumber($user, $studentNumberReference);

            return response()->json([
                'success' => true,
                'reference_number' => $studentNumberReference,
                'message' => 'Student number is ready for this account.',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'No supported official identifier is available for this account. Use the employee number, student number, Admission Reference, or SIS Reference Number assigned to you.',
        ], 422);
    }

    $validated = $request->validate([
        'reference_number' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)+$/'],
    ]);

    $referenceNumber = strtoupper(trim((string) $validated['reference_number']));
    $currentReference = strtoupper(trim((string) ($storedAdmissionReference ?: ($user->reference_number ?? ''))));

    if (
        $currentReference !== ''
        && !$this->isClinicReference($currentReference)
        && $referenceNumber === $currentReference
    ) {
        $this->persistResolvedReferenceNumber($user, $currentReference, $existingHealthProfile);
        RateLimiter::clear($this->healthReferenceAttemptKey($request, $user));
        return response()->json([
            'success' => true,
            'reference_number' => $currentReference,
            'message' => 'Reference already verified.',
        ]);
    }

    if ($currentReference !== '' && !$this->isClinicReference($currentReference)) {
        return response()->json([
            'success' => false,
            'message' => 'A verified Admission Reference is already linked to this account and cannot be replaced.',
        ], 409);
    }

    $attemptKey = $this->healthReferenceAttemptKey($request, $user);

    if ($this->isLocalHealthFormTestReference($referenceNumber)) {
        $existingHealthProfile = HealthProfile::query()->where('user_id', $user->id)->first();
        $this->persistResolvedReferenceNumber($user, $referenceNumber, $existingHealthProfile);
        RateLimiter::clear($attemptKey);

        return response()->json([
            'success' => true,
            'reference_number' => $referenceNumber,
            'message' => 'Local test reference verified. This is only allowed in local testing.',
        ]);
    }

    if (RateLimiter::tooManyAttempts($attemptKey, 3)) {
        $retryAfter = RateLimiter::availableIn($attemptKey);

        return response()->json([
            'success' => false,
            'rate_limited' => true,
            'attempts_remaining' => 0,
            'retry_after_seconds' => $retryAfter,
            'retry_at' => now()->addSeconds($retryAfter)->format('g:i A'),
            'message' => 'Too many failed verification attempts. Try again at '
                . now()->addSeconds($retryAfter)->format('g:i A')
                . ' or contact Admissions or clinic staff.',
        ], 429);
    }

    $lookup = app(PuptasWebhookService::class)->fetchApplicantByReferenceNumberDetailed($referenceNumber);
    if (empty($lookup['success']) || !is_array($lookup['data'] ?? null)) {
        if (($lookup['outcome'] ?? '') === 'unavailable') {
            $lookupStatus = (int) ($lookup['status'] ?? 0);
            $isRateLimited = $lookupStatus === 429;

            return response()->json([
                'success' => false,
                'service_unavailable' => true,
                'rate_limited' => $isRateLimited,
                'message' => trim((string) ($lookup['message'] ?? ''))
                    ?: 'PUPTAS verification is temporarily unavailable. Please try again later or contact Admissions or clinic staff.',
            ], $isRateLimited ? 429 : 503);
        }

        RateLimiter::hit($attemptKey, 3600);
        $attemptsRemaining = max(0, 3 - RateLimiter::attempts($attemptKey));

        return response()->json([
            'success' => false,
            'attempts_remaining' => $attemptsRemaining,
            'message' => 'The reference number could not be verified for this account. '
                . ($attemptsRemaining > 0
                    ? "You have {$attemptsRemaining} attempt(s) remaining this hour."
                    : 'Manual verification is locked for one hour.'),
        ], 422);
    }

    $applicantData = $lookup['data'];
    $applicantIdpUserId = trim((string) (
        data_get($applicantData, 'idp_user_id')
        ?: data_get($applicantData, 'user.idp_user_id')
        ?: data_get($applicantData, 'user_id')
        ?: data_get($applicantData, 'user.id')
    ));
    $applicantEmail = strtolower(trim((string) (
        data_get($applicantData, 'email')
        ?: data_get($applicantData, 'user.email')
    )));

    $currentIdpUserId = trim((string) ($user->student_id ?? ''));
    $currentEmail = strtolower(trim((string) ($user->email ?? '')));

    $matchesCurrentAccount = false;
    if ($currentIdpUserId !== '' && $applicantIdpUserId !== '' && strcasecmp($currentIdpUserId, $applicantIdpUserId) === 0) {
        $matchesCurrentAccount = true;
    } elseif ($currentEmail !== '' && $applicantEmail !== '' && $currentEmail === $applicantEmail) {
        $matchesCurrentAccount = true;
    }

    if (!$matchesCurrentAccount) {
        RateLimiter::hit($attemptKey, 3600);
        $attemptsRemaining = max(0, 3 - RateLimiter::attempts($attemptKey));

        return response()->json([
            'success' => false,
            'attempts_remaining' => $attemptsRemaining,
            'message' => 'The reference number could not be verified for this account. '
                . ($attemptsRemaining > 0
                    ? "You have {$attemptsRemaining} attempt(s) remaining this hour."
                    : 'Manual verification is locked for one hour.'),
        ], 422);
    }

    $identity = $this->normalizePuptasApplicantIdentity($applicantData);
    $this->persistPuptasApplicantIdentity($user, $identity);
    $existingHealthProfile = HealthProfile::query()->where('user_id', $user->id)->first();
    $this->persistResolvedReferenceNumber($user, $referenceNumber, $existingHealthProfile);
    RateLimiter::clear($attemptKey);

    return response()->json([
        'success' => true,
        'reference_number' => $referenceNumber,
        'message' => 'Reference number verified successfully.',
    ]);
}

private function healthReferenceAttemptKey(Request $request, User $user): string
{
    return 'health-reference-verification:' . $user->id . ':' . sha1((string) $request->ip());
}

private function allowsLocalHealthFormTestReferences(): bool
{
    return app()->environment('local')
        && (bool) config('health_form.allow_local_test_references', false);
}

private function isLocalHealthFormTestReference(string $referenceNumber): bool
{
    if (!$this->allowsLocalHealthFormTestReferences()) {
        return false;
    }

    return in_array(
        strtoupper(trim($referenceNumber)),
        (array) config('health_form.local_test_references', []),
        true
    );
}

public function storeHealthForm(Request $request)
{
    /** @var \App\Models\User|null $user */
    $user = Auth::guard('student')->user() ?: Auth::user();
    $isDedicatedStudentForm = $request->routeIs('store.health.form.student');
    $isDedicatedTransfereeForm = $request->routeIs('store.health.form.transferee');
    $isDedicatedStudentWorkflow = $isDedicatedStudentForm || $isDedicatedTransfereeForm;
    if ($this->isDependentProfileUser($user)) {
        return redirect()->route($user->clinicHealthFormRoute())
            ->with('info', 'Please complete the form assigned to your account.');
    }

    if (!$isDedicatedTransfereeForm
        && $user?->clinicAccountTypeKey() === 'applicant'
        && $user?->applicant_type === 'transferee') {
        return redirect()->route('health.form.transferee');
    }

    if ($this->shouldUseEmployeeHealthForm($user)) {
        return redirect()->route($user->clinicHealthFormRoute())
            ->with('info', 'Please use the Faculty, Administrative Employee, and Dependent Health Examination Record.');
    }
    if ($isDedicatedTransfereeForm && $user?->applicant_type !== 'transferee') {
        return redirect()->route($user->clinicHealthFormRoute());
    }
    $existingHealthProfile = ($user ? app(\App\Services\HealthRecordCorrectionService::class)->returnedProfile($user, 'student') : null)
        ?: ($user?->relationLoaded('healthProfile') && $user?->healthProfile
            ? $user->healthProfile
            : \App\Models\HealthProfile::where('user_id', $user?->id)->first());
    $isHealthFormCorrectionMode = $this->healthProfileNeedsFormCorrection($existingHealthProfile);
    $activeHealthFormCorrectionRequest = $this->activeHealthProfileCorrectionRequest(
        $existingHealthProfile,
        HealthProfileCorrectionRequest::TYPE_HEALTH_FORM_CORRECTION
    );
    if (data_get($activeHealthFormCorrectionRequest?->metadata, 'return_for_correction')
        && !$request->attributes->get('returned_form_transaction')) {
        $request->attributes->set('returned_form_transaction', true);
        try {
            return DB::transaction(function () use ($request, $existingHealthProfile, $activeHealthFormCorrectionRequest) {
                HealthProfile::query()->whereKey($existingHealthProfile->id)->lockForUpdate()->firstOrFail();
                app(\App\Services\HealthRecordCorrectionService::class)->resubmissionTarget($existingHealthProfile, $activeHealthFormCorrectionRequest);
                return $this->storeHealthForm($request);
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            return back()->withInput(HealthFormRecoveryInput::fromRequest($request))
                ->with('error', 'The corrected form could not be saved. Your existing submission was kept. Please try again.');
        }
    }
    $requestedCorrectionDocuments = $this->requestedHealthProfileDocuments($existingHealthProfile);
    $pendingHealthFormRequest = $user
        ? HealthFormSubmission::query()
            ->where('user_id', $user->id)
            ->where('status', HealthFormSubmission::STATUS_REQUESTED)
            ->latest('requested_at')
            ->first()
        : null;
    $isStagedNewHealthForm = (bool) ($pendingHealthFormRequest && $existingHealthProfile);

    if (!$isDedicatedStudentForm
        && $pendingHealthFormRequest
        && !$isHealthFormCorrectionMode
        && $user?->clinicHealthFormAudience() === 'student') {
        return redirect()->route('health.form.student');
    }

    if ($this->hasSubmittedHealthProfile($user) && !$isHealthFormCorrectionMode && !$pendingHealthFormRequest) {
        return redirect('/student/account?view=health-record')
            ->with('info', 'Your health profile is already submitted.');
    }

    $linkedAdminProfile = $this->resolveLinkedAdminProfile($user);
    $studentNumberReference = $user ? $this->enrolledStudentReferenceNumber($user, $existingHealthProfile) : '';
    $manualStudentNumberRequested = $isDedicatedStudentForm
        && $this->wantsManualStudentNumberMode($request);
    $admissionReferenceRequested = !$isDedicatedStudentWorkflow;
    $manualStudentNumberReference = '';
    $transfereeSisReference = '';

    if ($isDedicatedTransfereeForm) {
        $validated = $request->validate([
            'reference_number' => [
                'required', 'string', 'size:14', 'regex:/^\d{4}-\d{4}-\d{4}$/',
                Rule::unique('users', 'sis_reference_number')->ignore($user->id),
                Rule::unique('health_profiles', 'sis_reference_number')->ignore($existingHealthProfile?->id),
            ],
        ], [
            'reference_number.size' => 'Enter a valid SIS Reference Number in the format 0000-0000-0000.',
            'reference_number.regex' => 'Enter a valid SIS Reference Number in the format 0000-0000-0000.',
            'reference_number.unique' => 'This SIS Reference Number is already linked to another account.',
        ]);
        $transfereeSisReference = trim((string) $validated['reference_number']);
        if (strtoupper(trim((string) $user->sis_reference_number)) !== strtoupper($transfereeSisReference)) {
            throw ValidationException::withMessages([
                'reference_number' => 'Verify your SIS Reference Number before submitting the form.',
            ]);
        }
        $accountApplicantData = null;
        $referenceMode = 'sis_reference';
    } elseif ($manualStudentNumberRequested) {
        if (!$isDedicatedStudentForm) {
            $manualModeLookup = $this->fetchPuptasApplicantLookupForUser($user);
            $manualModeApplicantData = is_array($manualModeLookup['data'] ?? null)
                ? $manualModeLookup['data']
                : null;

            if (!$this->canUseManualStudentNumberMode(
                $user,
                $existingHealthProfile,
                $manualModeApplicantData,
                (string) ($manualModeLookup['outcome'] ?? 'not_found')
            )) {
                throw ValidationException::withMessages([
                    'reference_number' => 'This Student ID option is only available for current students and OJT students.',
                ]);
            }
        }

        $request->validate([
            'reference_number' => ['required', 'string', 'max:120', 'regex:/^\d{4}-\d{5}-[A-Za-z]{2}-\d+$/'],
        ], [
            'reference_number.regex' => 'Enter a valid Student ID in the format YYYY-#####-TG-#.',
        ]);
        $manualStudentNumberReference = $this->normalizeManualStudentNumber($request->input('reference_number'));
    }

    if (!$isDedicatedTransfereeForm) {
        if ($manualStudentNumberReference !== '') {
            $studentNumberReference = $manualStudentNumberReference;
            $accountApplicantData = null;
            $referenceMode = 'student_number';
        } elseif (!$admissionReferenceRequested && $studentNumberReference !== '') {
            $accountApplicantData = null;
            $referenceMode = 'student_number';
        } else {
            $accountLookup = $this->fetchPuptasApplicantLookupForUser($user);
            $accountApplicantData = is_array($accountLookup['data'] ?? null) ? $accountLookup['data'] : null;
            $referenceMode = $this->resolveHealthReferenceMode(
                $user,
                $linkedAdminProfile,
                $accountApplicantData,
                (string) ($accountLookup['outcome'] ?? 'not_found')
            );
        }
    }
    if ($referenceMode === 'verification_unavailable') {
        throw ValidationException::withMessages([
            'reference_number' => 'PUPTAS verification is temporarily unavailable. Please try again later or contact Admissions or clinic staff.',
        ]);
    }
    $resolvedCourse = $user
        ? $this->resolveHealthFormCourse($user, $existingHealthProfile, $accountApplicantData, $request)
        : ['code' => '', 'name' => '', 'label' => ''];
    $resolvedCourseCode = $resolvedCourse['code'];
    $resolvedCourseCollege = $resolvedCourse['name'];

    $schoolYearSnapshot = app(\App\Services\HealthFormSchoolYearSnapshotService::class)->resolve(
        $request->input('school_year_snapshot'),
        (int) ($user?->id ?? 0)
    );
    $resolvedSchoolYear = $schoolYearSnapshot ?: $this->configuredCurrentSchoolYear()
        ?: trim((string) $request->input('school_year'));
    if ($resolvedSchoolYear === '') {
        $resolvedSchoolYear = trim((string) (
            optional($existingHealthProfile)->school_year
            ?: ($user ? $this->resolveSchoolYear(null, $user) : '')
        ));
    }

    $request->merge([
        'course_code' => $resolvedCourseCode,
        'course_college' => $resolvedCourseCollege,
        'school_year' => $resolvedSchoolYear,
    ]);

    $isStudentNumberReferenceMode = $referenceMode === 'student_number';
    $isSisReferenceMode = $referenceMode === 'sis_reference';
    $manualStudentDocumentsRequired = !$isDedicatedStudentWorkflow && $manualStudentNumberReference !== '';
    $applicantDocumentsRequired = $referenceMode === 'admission' || $manualStudentDocumentsRequired;
    $referenceNumberRules = $isStudentNumberReferenceMode
        ? ['required', 'string', 'max:120', 'regex:/^\d{4}-\d{5}-[A-Za-z]{2}-\d+$/']
        : ($isSisReferenceMode
            ? ['required', 'string', 'size:14', 'regex:/^\d{4}-\d{4}-\d{4}$/']
            : ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)+$/']);

    $healthFormCategoryAudience = $isDedicatedTransfereeForm ? 'applicant' : 'student';
    $resolvedStudentHealthFormCategory = $isDedicatedStudentWorkflow
        ? $this->resolvedHealthFormCategory(
            $user,
            $pendingHealthFormRequest,
            $existingHealthProfile,
            $healthFormCategoryAudience
        )
        : '';
    if ($isDedicatedStudentWorkflow) {
        if ($resolvedStudentHealthFormCategory === '') {
            $resolvedStudentHealthFormCategory = $this->studentDeclarationCategoryForUser($user, '');
        }

        $request->merge([
            'health_form_category' => $resolvedStudentHealthFormCategory,
        ]);
    }

    $applicantDocumentDateMin = Carbon::today()->subMonthsNoOverflow(6)->toDateString();
    $applicantDocumentDateMax = Carbon::today()->toDateString();
    $applicantDocumentDateRule = $isDedicatedTransfereeForm
        ? ['nullable', 'date', 'after_or_equal:' . $applicantDocumentDateMin, 'before_or_equal:' . $applicantDocumentDateMax]
        : ($applicantDocumentsRequired
            ? ['required', 'date', 'after_or_equal:' . $applicantDocumentDateMin, 'before_or_equal:' . $applicantDocumentDateMax]
            : ['nullable', 'date']);
    $studentYearRule = $isDedicatedStudentWorkflow
        ? ['required', 'string', Rule::in(['1st Year', '2nd Year', '3rd Year', '4th Year'])]
        : ['nullable', 'string', Rule::in(['1st Year', '2nd Year', '3rd Year', '4th Year'])];
    $studentSectionRule = $isDedicatedStudentWorkflow
        ? ['required', 'string', Rule::in(['1', '2', '3', '4'])]
        : ['nullable', 'string', Rule::in(['1', '2', '3', '4'])];
    $studentMobileRule = ['required', 'string', 'size:11', 'regex:/^09\d{9}$/'];
    $studentZipcodeRule = ['required', 'digits:4'];
    $healthFormBirthdayMin = '1950-01-01';
    $healthFormBirthdayMax = Carbon::today()->subYears(15)->toDateString();

    $request->validate([
        'student_id'        => 'nullable|string|max:255',
        'reference_number'  => $referenceNumberRules,
        'school_year'       => ['required', 'string', 'regex:/^\d{4}-\d{4}$/'],
        'year'              => $studentYearRule,
        'section'           => $studentSectionRule,
        'home_address'      => 'required|string|max:255',
        'home_address_street' => 'required|string|max:255',
        'home_address_barangay' => 'required|string|max:120',
        'home_address_city_municipality' => 'required|string|max:120',
        'home_address_province' => 'required|string|max:120',
        'zipcode'           => $studentZipcodeRule,
        'birthday'          => [
            'required',
            'date',
            'after_or_equal:' . $healthFormBirthdayMin,
            'before_or_equal:' . $healthFormBirthdayMax,
        ],
        'student_photo'     => $this->healthProfileFileRule($isHealthFormCorrectionMode, $requestedCorrectionDocuments, 'student_photo', ['image', 'mimes:jpeg,png,jpg', 'extensions:jpeg,png,jpg', 'max:1024']),
        'health_declaration' => $this->healthProfileFileRule($isHealthFormCorrectionMode, $requestedCorrectionDocuments, 'health_declaration', ['file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:1024'], $applicantDocumentsRequired),
        'age'               => 'required|numeric|min:15|max:100',
        'sex'               => 'required|string',
        'civil_status'      => 'required|string',
        'suffix_name'        => 'nullable|string|max:120',
        'course_code'       => 'nullable|string|max:30',
        'course_college'    => 'nullable|string|max:255',
        'health_form_category' => $isDedicatedStudentWorkflow
            ? ['required', 'string', 'max:120']
            : ['nullable', 'string', 'max:120'],
        'blood_type'        => 'required|string|max:20',
        'contact_no'        => $studentMobileRule,
        'guardian_name'     => 'required|string|max:255',
        'landline'          => ['required', 'string', 'max:20', 'regex:/^(?:[0-9+\-\s()]+|N\/?A|NONE)$/i'],
        'cellphone'         => $studentMobileRule,
        'has_illness'       => 'required|string|in:Yes,No',
        'medical_history'   => 'exclude_unless:has_illness,Yes|required_without:other_illness|array',
        'medical_history.*' => 'string|max:100',
        'other_illness'     => 'nullable|string|max:1000',
        'food_allergies'    => 'nullable|string|max:255',
        'no_allergies'      => 'nullable|boolean',
        'medicine_allergies' => 'nullable|array',
        'medicine_allergies.*' => 'string|max:100',
        'other_med_allergies' => 'nullable|string|max:255',
        'is_smoker'         => 'required|string|in:Yes,No',
        'is_drinker'        => 'required|string|in:Yes,No',
        'covid_vaccinated'  => 'required|string|in:Yes,No',
        'vaccine_history'   => 'nullable|array',
        'vaccine_history.first_dose.date' => 'nullable|required_with:vaccine_history.first_dose.brand|date|after_or_equal:2021-03-01|before_or_equal:today',
        'vaccine_history.first_dose.brand' => 'nullable|required_with:vaccine_history.first_dose.date|string|max:100',
        'vaccine_history.second_dose.date' => 'nullable|required_with:vaccine_history.second_dose.brand|date|after_or_equal:2021-03-01|before_or_equal:today',
        'vaccine_history.second_dose.brand' => 'nullable|required_with:vaccine_history.second_dose.date|string|max:100',
        'vaccine_history.booster_1.date' => 'nullable|required_with:vaccine_history.booster_1.brand|date|after_or_equal:2021-03-01|before_or_equal:today',
        'vaccine_history.booster_1.brand' => 'nullable|required_with:vaccine_history.booster_1.date|string|max:100',
        'vaccine_history.booster_2.date' => 'nullable|required_with:vaccine_history.booster_2.brand|date|after_or_equal:2021-03-01|before_or_equal:today',
        'vaccine_history.booster_2.brand' => 'nullable|required_with:vaccine_history.booster_2.date|string|max:100',

        'chest_xray_result' => $this->healthProfileFileRule($isHealthFormCorrectionMode, $requestedCorrectionDocuments, 'chest_xray_result', ['file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:1024'], $applicantDocumentsRequired),
        'xray_date'         => $applicantDocumentDateRule,
        'xray_findings'     => $applicantDocumentsRequired ? 'required|string|in:Normal,With Findings,Not Sure / For Clinic Review' : 'nullable|string|in:Normal,With Findings,Not Sure / For Clinic Review',
        'xray_findings_details' => 'required_if:xray_findings,With Findings|nullable|string|max:1000',
        'has_disability'    => 'required|string',
        'disability_type'   => 'required_if:has_disability,Yes|nullable|string|max:255',
        'pwd_id_proof'      => $isHealthFormCorrectionMode
            ? $this->healthProfileFileRule(true, $requestedCorrectionDocuments, 'pwd_id_proof', ['file', 'mimes:pdf', 'extensions:pdf', 'max:1024'], false)
            : ['required_if:has_disability,Yes', 'file', 'mimes:pdf', 'extensions:pdf', 'max:1024'],
        'medical_certificate' => $this->healthProfileFileRule($isHealthFormCorrectionMode, $requestedCorrectionDocuments, 'medical_certificate', ['file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:1024'], $applicantDocumentsRequired),
        'doctor_name'       => $applicantDocumentsRequired ? 'required|string|max:255' : 'nullable|string|max:255',
        'med_cert_date'     => $applicantDocumentDateRule,
        'med_cert_findings' => $applicantDocumentsRequired ? 'required|string|in:No Findings / Normal,With Findings,Not Sure / For Clinic Review' : 'nullable|string|in:No Findings / Normal,With Findings,Not Sure / For Clinic Review',
        'med_cert_findings_details' => 'required_if:med_cert_findings,With Findings|nullable|string|max:1000',
        'signature_method' => 'required|in:draw,upload',
        'consent_acknowledged' => ['accepted'],
        'digital_signature_data' => 'nullable|string',
        'digital_signature_upload' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'extensions:png,jpg,jpeg', 'max:1024'],
        'guardian_signature_method' => $isDedicatedStudentWorkflow ? 'nullable|in:draw,upload' : 'nullable',
        'guardian_signature_data' => 'nullable|string',
        'guardian_signature_upload' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'extensions:png,jpg,jpeg', 'max:1024'],
        'digital_signature_existing' => 'nullable|string|max:255',
        'health_profile_certified' => 'accepted',
    ], [
        'contact_no.size' => 'Please put an 11-digit mobile number starting with 09.',
        'contact_no.regex' => 'Please put an 11-digit mobile number starting with 09.',
        'cellphone.size' => 'Please put an 11-digit mobile number starting with 09.',
        'cellphone.regex' => 'Please put an 11-digit mobile number starting with 09.',
        'zipcode.digits' => 'ZIP Code must contain exactly 4 digits.',
        'birthday.after_or_equal' => 'Birthday must be January 1, 1950 or later.',
        'birthday.before_or_equal' => 'Age must be at least 15 years old.',
        'age.min' => 'Age must be at least 15 years old.',
        'medical_history.required_without' => 'Select at least one known condition or enter Other Illness / Medical Notes.',
        'med_cert_date.after_or_equal' => 'The certificate date must be within the last six months.',
        'med_cert_date.before_or_equal' => 'The certificate date cannot be in the future.',
        'xray_date.after_or_equal' => 'The X-ray examination date must be within the last six months.',
        'xray_date.before_or_equal' => 'The X-ray examination date cannot be in the future.',
    ]);

    if ($isHealthFormCorrectionMode) {
        $allowedCorrectionUploads = collect($requestedCorrectionDocuments)
            ->merge(['digital_signature_upload', 'guardian_signature_upload']);
        if (collect(array_keys($request->allFiles()))->diff($allowedCorrectionUploads)->isNotEmpty()) {
            throw ValidationException::withMessages([
                $requestedCorrectionDocuments[0] ?? 'student_photo' => 'Upload only the replacement document or documents requested by the clinic.',
            ]);
        }
    }

    $signatureMethod = (string) $request->input('signature_method', 'draw');
    if ($signatureMethod === 'draw' && trim((string) $request->input('digital_signature_data')) === '') {
        throw ValidationException::withMessages([
            'digital_signature_data' => 'Please draw your e-signature.',
        ]);
    }

    if ($signatureMethod === 'upload' && !$request->hasFile('digital_signature_upload')) {
        throw ValidationException::withMessages([
            'digital_signature_upload' => 'Please upload your e-signature file.',
        ]);
    }

    $isMinorStudent = (int) $request->input('age', 0) < 18;
    if ($isMinorStudent && $isDedicatedStudentWorkflow) {
        $guardianSignatureMethod = (string) $request->input('guardian_signature_method', 'draw');
        if ($guardianSignatureMethod === 'draw' && trim((string) $request->input('guardian_signature_data')) === '') {
            throw ValidationException::withMessages([
                'guardian_signature_data' => 'Please have your parent/guardian draw their signature.',
            ]);
        }
        if ($guardianSignatureMethod === 'upload' && !$request->hasFile('guardian_signature_upload')) {
            throw ValidationException::withMessages([
                'guardian_signature_upload' => 'Please upload your parent/guardian\'s signature file.',
            ]);
        }
    }

    if ($user && $this->isHealthCourseApplicable($user) && $resolvedCourseCode === '') {
        throw ValidationException::withMessages([
            'course_code' => 'Please select the correct course/program.',
        ]);
    }

    $submittedReference = strtoupper(trim((string) $request->input('reference_number')));

    if ($request->input('covid_vaccinated') === 'Yes') {
        $doseDateFields = [
            'first_dose' => '1st Dose',
            'second_dose' => '2nd Dose',
            'booster_1' => 'Booster 1',
            'booster_2' => 'Booster 2',
        ];
        $usedDates = [];
        $dateErrors = [];

        foreach ($doseDateFields as $doseKey => $doseLabel) {
            $date = trim((string) $request->input("vaccine_history.{$doseKey}.date"));
            if ($date === '') {
                continue;
            }

            if (isset($usedDates[$date])) {
                $dateErrors["vaccine_history.{$doseKey}.date"] =
                    "{$doseLabel} cannot use the same date as {$usedDates[$date]}.";
            } else {
                $usedDates[$date] = $doseLabel;
            }
        }

        $firstDoseDate = trim((string) $request->input('vaccine_history.first_dose.date'));
        $secondDoseDate = trim((string) $request->input('vaccine_history.second_dose.date'));
        $booster1Date = trim((string) $request->input('vaccine_history.booster_1.date'));
        $booster2Date = trim((string) $request->input('vaccine_history.booster_2.date'));

        if ($firstDoseDate !== '' && $secondDoseDate !== '') {
            $minimumSecondDoseDate = Carbon::parse($firstDoseDate)->addWeeks(2)->startOfDay();
            $selectedSecondDoseDate = Carbon::parse($secondDoseDate)->startOfDay();

            if ($selectedSecondDoseDate->lt($minimumSecondDoseDate)) {
                $dateErrors['vaccine_history.second_dose.date'] =
                    'The 2nd Dose must be at least 2 weeks after the 1st Dose.';
            }
        }

        if ($secondDoseDate !== '' && $booster1Date !== '') {
            $minimumBooster1Date = Carbon::parse($secondDoseDate)->addWeeks(2)->startOfDay();
            $selectedBooster1Date = Carbon::parse($booster1Date)->startOfDay();

            if ($selectedBooster1Date->lt($minimumBooster1Date)) {
                $dateErrors['vaccine_history.booster_1.date'] =
                    'Booster 1 must be at least 2 weeks after the 2nd Dose.';
            }
        }

        if ($booster1Date !== '' && $booster2Date !== '') {
            $minimumBooster2Date = Carbon::parse($booster1Date)->addWeeks(2)->startOfDay();
            $selectedBooster2Date = Carbon::parse($booster2Date)->startOfDay();

            if ($selectedBooster2Date->lt($minimumBooster2Date)) {
                $dateErrors['vaccine_history.booster_2.date'] =
                    'Booster 2 must be at least 2 weeks after Booster 1.';
            }
        }

        if ($dateErrors !== []) {
            throw ValidationException::withMessages($dateErrors);
        }
    }

    $submittedVaccineHistory = [];
    if ($request->input('covid_vaccinated') === 'Yes') {
        foreach (['first_dose', 'second_dose', 'booster_1', 'booster_2'] as $doseKey) {
            $date = trim((string) $request->input("vaccine_history.{$doseKey}.date"));
            $brand = trim((string) $request->input("vaccine_history.{$doseKey}.brand"));

            if ($date !== '' || $brand !== '') {
                $submittedVaccineHistory[$doseKey] = [
                    'date' => $date,
                    'brand' => $brand,
                ];
            }
        }
    }

    if ($referenceMode === 'student_number') {
        $officialReference = $studentNumberReference;
        if ($officialReference === '' || $submittedReference !== strtoupper($officialReference)) {
            throw ValidationException::withMessages([
                'reference_number' => $manualStudentDocumentsRequired
                    ? 'Enter your Student ID before submitting the Health Profile.'
                    : 'Student Number must come from your official GUISIS account before submitting the Health Profile.',
            ]);
        }

        if ($this->studentNumberBelongsToAnotherUser($user, $officialReference)) {
            throw ValidationException::withMessages([
                'reference_number' => $this->duplicateStudentNumberMessage(),
            ]);
        }

        if ($manualStudentDocumentsRequired) {
            $this->persistResolvedStudentNumber($user, $existingHealthProfile, $officialReference);
        }

        if ($this->canEnterInitialDirectLadderizedStudentNumber($user, $existingHealthProfile)) {
            $this->persistResolvedStudentNumber($user, $existingHealthProfile, $officialReference, true);
        }
    } elseif ($referenceMode === 'sis_reference') {
        $officialReference = strtoupper(trim($transfereeSisReference));
        if ($officialReference === '' || $submittedReference !== $officialReference) {
            throw ValidationException::withMessages([
                'reference_number' => 'Enter and verify your SIS Reference Number before submitting the Health Profile.',
            ]);
        }
    } elseif ($referenceMode === 'admission') {
        $officialReference = strtoupper(trim((string) ($user->reference_number ?? '')));
        if ($this->isClinicReference($officialReference)) {
            $officialReference = '';
        }
        if ($officialReference === '' && $existingHealthProfile) {
            $officialReference = strtoupper(trim((string) ($existingHealthProfile->reference_number ?? '')));
            if ($this->isClinicReference($officialReference)) {
                $officialReference = '';
            }
        }

        if ($this->isLocalHealthFormTestReference($submittedReference)) {
            $officialReference = $submittedReference;
        }

        if ($officialReference === '' || $submittedReference !== $officialReference) {
            throw ValidationException::withMessages([
                'reference_number' => 'Admission Reference must come from the Admission System before submitting the Health Profile.',
            ]);
        }
    } else {
        throw ValidationException::withMessages([
            'reference_number' => 'Use the employee number, student number, Admission Reference, or SIS Reference Number assigned to your account.',
        ]);
    }

    $oldPaths = [];

    try {
        if ($isStagedNewHealthForm) {
            app(HealthProfileSnapshotService::class)->preserveCurrentBeforeNewSubmission(
                $existingHealthProfile->fresh('user') ?: $existingHealthProfile,
                $pendingHealthFormRequest
            );
        }

        $user->DOB = $request->input('birthday');
        $user->contact_no = $request->input('contact_no');
        if ($isDedicatedStudentWorkflow) {
            $user->year = $request->input('year');
            $user->section = $request->input('section');
        }
        $resolvedGender = trim((string) $request->input('sex'));
        if ($resolvedGender !== '') {
            $user->gender = $resolvedGender;
        }
        if (\Schema::hasColumn('users', 'suffix_name')) {
            $user->suffix_name = $this->normalizeOptionalNamePart($request->input('suffix_name'));
        }
        $user->reference_number = $officialReference;
        if ($isDedicatedTransfereeForm) {
            $user->sis_reference_number = $transfereeSisReference;
        }
        if (!$isStagedNewHealthForm) {
            $user->save();
        }

        $photoPath = $this->storeHealthProfileFileOrKeep($request, $existingHealthProfile, 'student_photo', 'health_profiles/photos', $oldPaths);
        $chestXrayPath = $this->storeHealthProfileFileOrKeep($request, $existingHealthProfile, 'chest_xray_result', 'health_profiles/chest_xray_results', $oldPaths);
        $pwdIdProofPath = $this->storeHealthProfileFileOrKeep($request, $existingHealthProfile, 'pwd_id_proof', 'health_profiles/pwd_id_proofs', $oldPaths);
        $medicalCertificatePath = $this->storeHealthProfileFileOrKeep($request, $existingHealthProfile, 'medical_certificate', 'health_profiles/medical_certificates', $oldPaths);
        $healthDeclarationPath = $this->storeHealthProfileFileOrKeep($request, $existingHealthProfile, 'health_declaration', 'health_profiles/health_declarations', $oldPaths);
        $digitalSignaturePath = $this->storeDigitalSignatureOrKeep($request, $existingHealthProfile, $oldPaths);
        $isMinorStudent = (int) $request->input('age', 0) < 18;
        $guardianSignaturePath = Schema::hasColumn('health_profiles', 'guardian_signature')
            ? trim((string) optional($existingHealthProfile)->guardian_signature)
            : null;

        if (!$isMinorStudent && $guardianSignaturePath !== null && $guardianSignaturePath !== '') {
            $oldPaths['guardian_signature'] = ltrim($guardianSignaturePath, '/');
            $guardianSignaturePath = null;
        }

        if ($isDedicatedStudentWorkflow && !empty($digitalSignaturePath)) {
            $categorySelected = $this->normalizeStudentHealthFormCategory($request->input('health_form_category', ''));
            if ($categorySelected === '') {
                $categorySelected = $this->normalizeStudentHealthFormCategory(optional($pendingHealthFormRequest)->category) ?: 'Student';
            }
            $declarationPurpose = $this->studentDeclarationPurposeText(
                $categorySelected,
                $isDedicatedTransfereeForm
                    ? 'transferee'
                    : ($user->clinicAccountTypeKey() === 'applicant' ? $user->applicant_type : $user->student_type),
                $isDedicatedTransfereeForm ? 'applicant' : ($user->clinicAccountTypeKey() ?: 'student')
            );
            $purposeUnderline1 = $declarationPurpose['purpose'];
            $purposeUnderline2 = $declarationPurpose['endorsement'];

            $studentFullName = trim(implode(' ', array_filter([
                $user->first_name,
                $user->middle_name,
                $user->last_name,
                $user->suffix_name,
            ]))) ?: ($user->name ?? '');

            $studentSignatureSrc = app(\App\Services\StoredImageDataUri::class)->fromStorage($digitalSignaturePath);

            $guardianSignatureSrc = null;
            if ($isMinorStudent) {
                if ($request->hasFile('guardian_signature_upload')) {
                    if ($guardianSignaturePath !== null && $guardianSignaturePath !== '') {
                        $oldPaths['guardian_signature'] = ltrim($guardianSignaturePath, '/');
                    }
                    $guardianSignaturePath = $this->healthFiles()->store(
                        $request->file('guardian_signature_upload'),
                        'health_profiles/guardian_signatures'
                    );
                } else {
                    $guardianSigData = trim((string) $request->input('guardian_signature_data'));
                    if ($guardianSigData !== '' && preg_match('/^data:image\/(png|jpe?g);base64,/', $guardianSigData, $gSigMatches)) {
                        $decodedGuardianSig = base64_decode(substr($guardianSigData, strpos($guardianSigData, ',') + 1), true);
                        if ($decodedGuardianSig !== false && strlen($decodedGuardianSig) >= 200) {
                            if ($guardianSignaturePath !== null && $guardianSignaturePath !== '') {
                                $oldPaths['guardian_signature'] = ltrim($guardianSignaturePath, '/');
                            }
                            $gSigExt = str_starts_with(strtolower($gSigMatches[1]), 'jp') ? 'jpg' : 'png';
                            $guardianSignaturePath = 'health_profiles/guardian_signatures/guardian_sig_' . uniqid('', true) . '.' . $gSigExt;
                            $this->healthFiles()->put($guardianSignaturePath, $decodedGuardianSig);
                        }
                    }
                }
                if ($guardianSignaturePath) {
                    $guardianSignatureSrc = app(\App\Services\StoredImageDataUri::class)->fromStorage($guardianSignaturePath);
                }
            }

            $declarationPdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('student.print_declaration_form', [
                'user' => $user,
                'studentFullName' => $studentFullName,
                'studentNumber' => $isDedicatedTransfereeForm ? $transfereeSisReference : $officialReference,
                'course' => $resolvedCourseCollege,
                'age' => $request->input('age'),
                'guardianName' => $request->input('guardian_name'),
                'isMinor' => $isMinorStudent,
                'categorySelected' => $categorySelected,
                'purposeUnderline1' => $purposeUnderline1,
                'purposeUnderline2' => $purposeUnderline2,
                'studentSignatureSrc' => $studentSignatureSrc,
                'guardianSignatureSrc' => $guardianSignatureSrc,
                'signatureDate' => now()->format('m/d/Y'),
                'remarks' => trim((string) $request->input('health_form_request_remarks')),
            ])->setPaper('letter', 'portrait');

            $generatedFilename = 'declaration-' . $user->id . '-' . now()->format('Ymd-His') . '.pdf';
            $generatedRelPath = 'health_profiles/health_declarations/' . $generatedFilename;
            $this->healthFiles()->put($generatedRelPath, $declarationPdf->output());
            $healthDeclarationPath = $generatedRelPath;
        }

        $submittedHealthFormCategory = trim((string) $request->input('health_form_category', ''));
        if ($submittedHealthFormCategory === '') {
            $submittedHealthFormCategory = optional($pendingHealthFormRequest)->category ?: ($isDedicatedStudentWorkflow ? 'Student' : 'General');
        }
        if ($isDedicatedStudentWorkflow) {
            $submittedHealthFormCategory = $resolvedStudentHealthFormCategory ?: 'Student';
        }

        $healthProfileData = [
                'student_id'         => $request->student_id,
                'student_number'     => $referenceMode === 'student_number' ? $officialReference : $this->resolveStudentNumber($user, $existingHealthProfile, $accountApplicantData),
                'reference_number'   => $officialReference,
                ...(Schema::hasColumn('health_profiles', 'sis_reference_number') ? [
                    'sis_reference_number' => $isDedicatedTransfereeForm
                        ? $transfereeSisReference
                        : optional($existingHealthProfile)->sis_reference_number,
                ] : []),
                'school_year'        => $request->school_year,
                'home_address'       => $request->home_address,
                ...(\Schema::hasColumn('health_profiles', 'street') ? [
                    'street' => trim((string) $request->input('home_address_street')),
                ] : []),
                ...(\Schema::hasColumn('health_profiles', 'barangay') ? [
                    'barangay' => trim((string) $request->input('home_address_barangay')),
                ] : []),
                ...(\Schema::hasColumn('health_profiles', 'municipality') ? [
                    'municipality' => trim((string) $request->input('home_address_city_municipality')),
                ] : []),
                ...(\Schema::hasColumn('health_profiles', 'province') ? [
                    'province' => trim((string) $request->input('home_address_province')),
                ] : []),
                'zipcode'            => $request->zipcode,
                'birthday'           => $request->input('birthday'),
                'student_photo'      => $photoPath,
                'health_declaration' => $healthDeclarationPath,
                'digital_signature'  => $digitalSignaturePath,
                'age'                => $request->age,
                'sex'                => $request->sex,
                'civil_status'       => $request->civil_status,
                'course_college'     => $resolvedCourseCollege !== '' ? $resolvedCourseCollege : null,
                'course_code'        => \Schema::hasColumn('health_profiles', 'course_code') && $resolvedCourseCode !== '' ? $resolvedCourseCode : null,
                'blood_type'         => $request->blood_type,
                'guardian_name'      => $request->guardian_name,
                'landline'           => $request->landline,
                'cellphone'          => $request->cellphone,
                'has_illness'        => $request->input('has_illness'),
                'medical_history'    => $request->input('has_illness') === 'Yes'
                    ? array_values($request->input('medical_history', []))
                    : [],
                'other_illness'      => $request->input('has_illness') === 'Yes'
                    ? $request->input('other_illness')
                    : null,
                'food_allergies'     => $request->boolean('no_allergies') ? null : $request->input('food_allergies'),
                'no_allergies'       => $request->boolean('no_allergies'),
                'medicine_allergies' => $request->boolean('no_allergies') ? [] : array_values($request->input('medicine_allergies', [])),
                'other_med_allergies' => $request->boolean('no_allergies') ? null : $request->input('other_med_allergies'),
                'is_smoker'          => $request->input('is_smoker'),
                'is_drinker'         => $request->input('is_drinker'),
                'covid_vaccinated'   => $request->input('covid_vaccinated'),
                'vaccine_history'    => $submittedVaccineHistory,
                'chest_xray_result'  => $chestXrayPath,
                'xray_date'          => $request->input('xray_date'),
                'xray_findings'      => $request->input('xray_findings'),
                'xray_findings_details' => \Schema::hasColumn('health_profiles', 'xray_findings_details')
                    ? ($request->input('xray_findings') === 'With Findings'
                        ? trim((string) $request->input('xray_findings_details'))
                        : null)
                    : null,
                'has_disability'     => $request->has_disability,
                'disability_type'    => $request->disability_type,
                'pwd_id_proof'       => $pwdIdProofPath,
                'medical_certificate' => $medicalCertificatePath,
                'doctor_name'        => $request->input('doctor_name'),
                'med_cert_date'      => $request->input('med_cert_date'),
                'med_cert_findings'  => $request->input('med_cert_findings'),
                'med_cert_findings_details' => \Schema::hasColumn('health_profiles', 'med_cert_findings_details')
                    ? ($request->input('med_cert_findings') === 'With Findings'
                        ? trim((string) $request->input('med_cert_findings_details'))
                        : null)
                    : null,
                'clearance_status'   => 'For Verification',
                'pending_reason'     => null,
                'resubmission_required_documents' => null,
                'resubmission_requested_at' => null,
                'resubmitted_at'      => $isHealthFormCorrectionMode ? now() : optional($existingHealthProfile)->resubmitted_at,
                'verified_at'        => null,
            ];

        if ($isHealthFormCorrectionMode && Schema::hasColumn('health_profiles', 'medical_condition_remarks')) {
            $healthProfileData['medical_condition_remarks'] = null;
        }

        if (Schema::hasColumn('health_profiles', 'guardian_signature')) {
            $healthProfileData['guardian_signature'] = $isDedicatedStudentWorkflow && $isMinorStudent
                ? $guardianSignaturePath
                : null;
        }

        if (\Schema::hasColumn('health_profiles', 'health_form_category')) {
            $healthProfileData['health_form_category'] = $submittedHealthFormCategory;
        }

        if (\Schema::hasColumn('health_profiles', 'suffix_name')) {
            $healthProfileData['suffix_name'] = $this->normalizeOptionalNamePart($request->input('suffix_name'));
        }

        if (Schema::hasColumn('health_profiles', 'privacy_consent_version')) {
            $healthProfileData['privacy_consent_version'] = config('health_form_privacy.consent_version');
        }
        if (Schema::hasColumn('health_profiles', 'privacy_consent_at')) {
            $healthProfileData['privacy_consent_at'] = now();
        }

        $submittedHealthProfile = $existingHealthProfile
            ? clone $existingHealthProfile
            : new \App\Models\HealthProfile(['user_id' => $user->id]);
        $submittedHealthProfile->forceFill($healthProfileData);
        $submittedHealthProfile->setRelation('user', clone $user);

        if ($isStagedNewHealthForm) {
            $healthProfile = $existingHealthProfile;
            $studentHealthInformationChanges = [];
        } else {
            if (data_get($activeHealthFormCorrectionRequest?->metadata, 'return_for_correction')) {
                $healthProfile = $existingHealthProfile;
                $healthProfile->fill($healthProfileData)->save();
            } else {
                $healthProfile = \App\Models\HealthProfile::updateOrCreate(
                    ['user_id' => $user->id],
                    $healthProfileData
                );
            }
            $studentHealthInformationChanges = $existingHealthProfile
                ? $this->studentHealthInformationChangeMetadata($existingHealthProfile, $healthProfile)
                : [];
        }

        if (!$pendingHealthFormRequest && !data_get($activeHealthFormCorrectionRequest?->metadata, 'return_for_correction')) {
            foreach ($oldPaths as $oldPath) {
                $this->deleteHealthFileIfUnreferenced($oldPath);
            }
        }

        if (!$isStagedNewHealthForm) {
            $user->is_health_profile_completed = 0;
            $user->save();
        }

        $correctionTarget = app(\App\Services\HealthRecordCorrectionService::class)->resubmissionTarget($healthProfile, $activeHealthFormCorrectionRequest);
        $healthFormSubmission = app(HealthFormPdfSnapshotService::class)->recordSubmittedWithoutPdf(
            $healthProfile->fresh('user'),
            $user,
            $submittedHealthFormCategory,
            trim((string) $request->input('health_form_request_remarks')),
            $isHealthFormCorrectionMode && !$pendingHealthFormRequest && !$correctionTarget,
            $isStagedNewHealthForm ? $submittedHealthProfile : null,
            false,
            $correctionTarget
        );

        if ($activeHealthFormCorrectionRequest) {
            $metadata = is_array($activeHealthFormCorrectionRequest->metadata)
                ? $activeHealthFormCorrectionRequest->metadata
                : [];
            $metadata['health_form_submission_id'] = $healthFormSubmission->id;

            $activeHealthFormCorrectionRequest->forceFill([
                'status' => HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                'health_form_submission_id' => $healthFormSubmission->id,
                'submitted_at' => now(),
                'metadata' => $metadata,
            ])->save();
        }

        if ($pendingHealthFormRequest) {
            $activeNewHealthFormRequest = HealthProfileCorrectionRequest::query()
                ->where('user_id', $user->id)
                ->where('health_profile_id', $healthProfile->id)
                ->where('type', HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)
                ->active()
                ->latest('requested_at')
                ->latest('id')
                ->first();

            if ($activeNewHealthFormRequest) {
                $activeNewHealthFormRequest->forceFill([
                    'status' => HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                    'health_form_submission_id' => $healthFormSubmission->id,
                    'submitted_at' => now(),
                ])->save();
            }
        }

        \App\Models\ActivityLog::create([
            'user_id'     => $user->id,
            'user_name'   => $user->name,
            'user_role'   => strtolower((string) $user->user_role),
            'action'      => $isHealthFormCorrectionMode ? 'Health Profile Correction Submitted' : 'Health Profile Completed',
            'module'      => 'Health Records',
            'event_type'  => $studentHealthInformationChanges !== [] ? 'student_medical_information_updated' : null,
            'description' => $isHealthFormCorrectionMode
                ? 'Student submitted requested Health Form corrections.'
                : 'Student completed the Health Profile requirements.',
            'subject_type' => $studentHealthInformationChanges !== [] ? HealthProfile::class : null,
            'subject_id' => $studentHealthInformationChanges !== [] ? (string) $healthProfile->id : null,
            'metadata' => $studentHealthInformationChanges !== [] ? $studentHealthInformationChanges : null,
            'route_name' => optional($request->route())->getName(),
            'http_method' => 'POST',
            'request_path' => '/' . ltrim((string) $request->path(), '/'),
            'status_code' => 200,
            'ip_address'  => $request->ip(),
            'user_agent'  => $request->userAgent(),
        ]);

        if (!$isHealthFormCorrectionMode && $referenceMode === 'admission') {
            $puptasService = new \App\Services\PuptasWebhookService();
            $webhookResult = $puptasService->sendMedicalClearance(
                $officialReference,
                $request->input('student_id'),
                false
            );

            if (!$webhookResult['success']) {
                \Log::warning('PUPTAS webhook sync failed after health form submission', [
                    'user_id' => $user->id,
                    'reference_number' => SensitiveLogRedactor::identifier($officialReference),
                    'status' => $webhookResult['status'] ?? null,
                    'error_type' => $webhookResult['error_type'] ?? 'webhook_error',
                ]);
            }
        }

        $successMessage = $isHealthFormCorrectionMode
            ? 'Health Form corrections submitted successfully. Your record is back for clinic review.'
            : 'Health Profile saved successfully.';

        return redirect('/student/account?view=health-record')
            ->with('success', $successMessage)
            ->with('health_profile_submitted', true)
            ->with('show_health_print_reminder', !$isHealthFormCorrectionMode);

    } catch (\Throwable $e) {
        Log::error('Health form save failed', array_merge([
            'user_id' => $user?->id,
        ], SensitiveLogRedactor::exceptionContext($e)));

        if ($request->attributes->get('returned_form_transaction')) throw $e;

        return back()
            ->withInput(HealthFormRecoveryInput::fromRequest($request))
            ->with('error', 'We could not save the health form. Your text entries were kept. Please reselect uploaded files and redraw your signature, then try again.');
    }
}

public function requestStudentHealthForm(Request $request)
{
    $user = Auth::guard('student')->user();
    abort_unless($user, 401);
    $validated = $request->validate([
        'purpose_id' => ['required', 'integer'],
        'information_handling' => ['required', 'in:existing,update'],
    ]);
    return DB::transaction(function () use ($request, $user, $validated) {
        $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $purpose = app(\App\Services\StudentHealthFormRequestService::class)
            ->eligiblePurposes($user)->firstWhere('id', (int) $validated['purpose_id']);
        if (!$purpose) {
            throw ValidationException::withMessages(['purpose_id' => 'You are not eligible for this request, the request period is closed, you already have an active Health Form cycle, or your latest approval was less than 24 hours ago.']);
        }
        $profile = $user->healthProfile()->firstOrFail();
        $submission = HealthFormSubmission::create([
            'user_id' => $user->id, 'health_profile_id' => $profile->id,
            'category' => $purpose->name, 'school_year' => $profile->school_year,
            'status' => HealthFormSubmission::STATUS_REQUESTED,
            'requested_by_user_id' => $user->id, 'requested_at' => now(),
        ]);
        HealthProfileCorrectionRequest::create([
            'user_id' => $user->id, 'health_profile_id' => $profile->id,
            'health_form_submission_id' => $submission->id,
            'type' => HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM,
            'status' => HealthProfileCorrectionRequest::STATUS_PENDING, 'profile_kind' => 'student',
            'requested_by_user_id' => $user->id, 'requested_at' => now(), 'required_documents' => [],
            'metadata' => ['category' => $purpose->name, 'request_source' => 'student', 'information_handling' => $validated['information_handling']],
        ]);
        ActivityLog::create([
            'user_id' => $user->id, 'user_name' => $user->name, 'user_role' => $user->user_role,
            'action' => 'New Health Form Requested', 'module' => 'Health Records',
            'description' => 'Student started a new Health Form for ' . $purpose->name . '.',
            'subject_type' => HealthProfile::class, 'subject_id' => (string) $profile->id,
            'metadata' => ['health_form_submission_id' => $submission->id, 'request_source' => 'student'],
            'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
        ]);
        if ($validated['information_handling'] === 'existing') {
            $request->merge(['submission_id' => $submission->id]);
            return $this->submitExistingHealthForm($request);
        }
        return redirect()->route('health.form.student');
    });
}

public function submitExistingHealthForm(Request $request)
{
    $user = Auth::guard('student')->user();
    abort_unless($user && !$this->shouldUseEmployeeHealthForm($user), 403);
    $validated = $request->validate(['submission_id' => ['required', 'integer']]);

    DB::transaction(function () use ($user, $validated, $request) {
        User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
        $pending = HealthFormSubmission::query()
            ->where('user_id', $user->id)
            ->where('status', HealthFormSubmission::STATUS_REQUESTED)
            ->latest('requested_at')->latest('id')->lockForUpdate()->first();
        abort_unless($pending && (int) $pending->id === (int) $validated['submission_id'], 409, 'This Health Form request is no longer awaiting submission. Refresh the page.');
        $profile = HealthProfile::query()->where('user_id', $user->id)
            ->whereKey($pending->health_profile_id)->firstOrFail();
        abort_if(in_array($profile->pullout_status, [HealthProfile::PULLOUT_PENDING, HealthProfile::PULLOUT_COMPLETED], true), 409);

        $snapshot = clone $profile;
        $snapshot->forceFill([
            'health_form_category' => $pending->category,
            'clearance_status' => 'For Verification',
            'verified_at' => null,
        ]);
        $submission = app(HealthFormPdfSnapshotService::class)->recordSubmittedWithoutPdf(
            $profile, $user, $pending->category, $pending->remarks, false, $snapshot, true
        );
        HealthProfileCorrectionRequest::query()
            ->where('user_id', $user->id)
            ->where('health_profile_id', $profile->id)
            ->where('health_form_submission_id', $pending->id)
            ->where('type', HealthProfileCorrectionRequest::TYPE_NEW_HEALTH_FORM)
            ->active()->get()->each(function ($correction) use ($submission) {
                $correction->forceFill([
                    'status' => HealthProfileCorrectionRequest::STATUS_SUBMITTED,
                    'submitted_at' => $submission->submitted_at,
                ])->save();
            });
        ActivityLog::create([
            'user_id' => $user->id, 'user_name' => $user->name,
            'user_role' => strtolower((string) $user->user_role),
            'action' => 'Health Form Submitted', 'module' => 'Health Records',
            'description' => 'Submitted the requested Health Form using existing information.',
            'subject_type' => HealthProfile::class, 'subject_id' => (string) $profile->id,
            'metadata' => ['health_form_submission_id' => $submission->id, 'information_handling' => 'existing'],
            'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
        ]);
    });

    return redirect('/student/account?view=health-record')
        ->with('success', 'Health Form submitted using your saved information. It is now pending clinic approval.');
}

private function studentHealthInformationChangeMetadata(HealthProfile $before, HealthProfile $after): array
{
    $labels = [
        'birthday' => 'Date of birth',
        'age' => 'Age',
        'sex' => 'Sex',
        'civil_status' => 'Civil status',
        'blood_type' => 'Blood type',
        'course_college' => 'Program',
        'home_address' => 'Home address',
        'zipcode' => 'ZIP code',
        'guardian_name' => 'Guardian name',
        'landline' => 'Landline',
        'cellphone' => 'Contact number',
        'has_illness' => 'Known illness',
        'medical_history' => 'Medical conditions',
        'other_illness' => 'Other illness',
        'has_disability' => 'Disability',
        'disability_type' => 'Disability type',
        'no_allergies' => 'Known allergies',
        'food_allergies' => 'Food allergies',
        'medicine_allergies' => 'Medicine allergies',
        'other_med_allergies' => 'Other medicine allergies',
        'is_smoker' => 'Smoking',
        'is_drinker' => 'Alcohol use',
        'covid_vaccinated' => 'COVID-19 vaccination',
        'vaccine_history' => 'Vaccine history',
        'covid_positive' => 'COVID-19 positive',
        'covid_positive_date' => 'COVID-19 positive date',
        'height' => 'Height',
        'weight' => 'Weight',
        'blood_pressure' => 'Blood pressure',
        'pulse_rate' => 'Pulse rate',
        'respiratory_rate' => 'Respiratory rate',
        'temperature' => 'Temperature',
        'assessment_date' => 'Assessment date',
        'med_assessment_remarks' => 'Assessment remarks',
        'medical_certificate_issued_by' => 'Certificate doctor',
        'med_cert_date' => 'Certificate date',
        'med_cert_findings' => 'Certificate findings',
        'med_cert_findings_details' => 'Certificate findings details',
        'xray_date' => 'Chest X-ray date',
        'xray_findings' => 'Chest X-ray findings',
        'xray_findings_details' => 'Chest X-ray findings details',
        'student_photo' => '2x2 photo',
        'health_declaration' => 'Health declaration',
        'medical_certificate' => 'Medical certificate file',
        'chest_xray_result' => 'Chest X-ray file',
        'pwd_id_proof' => 'PWD ID proof',
    ];
    $normalize = static function (mixed $value) use (&$normalize): mixed {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (is_string($value)) {
            $value = trim($value);
            return $value === '' ? null : $value;
        }
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value);
        }
        foreach ($value as $key => $item) {
            $value[$key] = $normalize($item);
        }

        return $value;
    };
    $previousValues = [];
    $updatedValues = [];
    $updatedFields = [];

    foreach ($labels as $field => $label) {
        $previous = $before->getAttribute($field);
        $updated = $after->getAttribute($field);
        $documentField = in_array($field, ['student_photo', 'health_declaration', 'medical_certificate', 'chest_xray_result', 'pwd_id_proof'], true);
        if ($field === 'no_allergies') {
            $previous = $previous === null ? null : ($previous ? 'No' : 'Yes');
            $updated = $updated === null ? null : ($updated ? 'No' : 'Yes');
        }
        $numericField = in_array($field, ['age', 'height', 'weight', 'pulse_rate', 'respiratory_rate', 'temperature'], true);
        $equivalent = $numericField && is_numeric($previous) && is_numeric($updated)
            ? (float) $previous === (float) $updated
            : json_encode($normalize($previous)) === json_encode($normalize($updated));
        if ($equivalent) {
            continue;
        }

        if ($documentField) {
            $previousUploaded = filled($previous);
            $updatedUploaded = filled($updated);
            $previous = $previousUploaded ? 'Uploaded' : 'Not uploaded';
            $updated = $updatedUploaded
                ? ($previousUploaded ? 'Replaced' : 'Uploaded')
                : 'Removed';
        }

        $updatedFields[] = $field;
        $previousValues[$field] = $previous;
        $updatedValues[$field] = $updated;
    }

    if ($updatedFields === []) {
        return [];
    }

    return [
        'profile_type' => 'student',
        'source' => 'student_health_form',
        'updated_fields' => $updatedFields,
        'updated_field_labels' => array_map(fn (string $field): string => $labels[$field], $updatedFields),
        'updated_values_encrypted' => Crypt::encryptString(json_encode($updatedValues, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}'),
        'previous_values_encrypted' => Crypt::encryptString(json_encode($previousValues, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}'),
    ];
}

public function printHealthForm()
{
    /** @var \App\Models\User|null $user */
    $user = Auth::guard('student')->user();
    if (!$user) {
        return redirect('/login-as-student')->with('error', 'Please login first.');
    }

    if ($this->shouldUseEmployeeHealthForm($user)) {
        $employeeProfile = EmployeeHealthProfile::query()
            ->where('user_id', $user->id)
            ->first();

        $snapshotPath = ltrim((string) ($employeeProfile?->staff_health_form_pdf_path ?? ''), '/');
        $snapshotPath = preg_replace('#^(?:public/)?storage/#', '', $snapshotPath) ?? $snapshotPath;
        if ($snapshotPath !== '' && $this->healthFiles()->exists($snapshotPath)) {
            return $this->healthFiles()->download($snapshotPath, basename($snapshotPath), [
                'Content-Type' => 'application/pdf',
            ]);
        }

        return redirect('/student/account?view=health-record')
            ->with('error', 'Approved Employee Health Examination PDF is not available yet.');
    }

    $profile = HealthProfile::query()
        ->with('user')
        ->where('user_id', $user->id)
        ->first();

    if (!$profile) {
        return redirect('/student/account')
            ->with('error', 'Submit your health profile before printing the form.');
    }

    $submission = $this->latestHealthFormSubmissionForProfile($profile);
    $snapshotPath = ltrim((string) ($submission?->pdf_path ?? ''), '/');
    $snapshotPath = preg_replace('#^(?:public/)?storage/#', '', $snapshotPath) ?? $snapshotPath;
    if ($snapshotPath !== '' && $this->healthFiles()->exists($snapshotPath)) {
        return $this->healthFiles()->fileResponse($snapshotPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($snapshotPath)) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    $pdf = $this->buildStudentHealthFormPdf($profile);
    $fileName = $this->studentHealthFormFileName($profile, $user);

    return $pdf->stream($fileName, [
        'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        'Pragma' => 'no-cache',
        'Expires' => '0',
    ]);
}

public function downloadHealthForm()
{
    /** @var \App\Models\User|null $user */
    $user = Auth::guard('student')->user();
    if (!$user) {
        return redirect('/login-as-student')->with('error', 'Please login first.');
    }

    $profile = HealthProfile::query()
        ->with('user')
        ->where('user_id', $user->id)
        ->first();

    if (!$profile) {
        return redirect('/student/account')
            ->with('error', 'Submit your health profile before downloading the form.');
    }

    $submission = $this->latestHealthFormSubmissionForProfile($profile);
    $snapshotPath = ltrim((string) ($submission?->pdf_path ?? ''), '/');
    $snapshotPath = preg_replace('#^(?:public/)?storage/#', '', $snapshotPath) ?? $snapshotPath;
    $profileStatus = strtolower(trim((string) $profile->clearance_status));
    $canCreateApprovedFallback = in_array($profileStatus, ['approved', 'issued', 'fully cleared'], true);
    if (($snapshotPath === '' || !$this->healthFiles()->exists($snapshotPath)) && $canCreateApprovedFallback) {
        try {
            $submission = app(HealthFormPdfSnapshotService::class)->ensureApprovedSnapshot($profile->fresh('user'));
            $snapshotPath = ltrim((string) ($submission?->pdf_path ?? ''), '/');
            $snapshotPath = preg_replace('#^(?:public/)?storage/#', '', $snapshotPath) ?? $snapshotPath;
        } catch (\Throwable $exception) {
            \Log::warning('Unable to create fallback Health Form PDF snapshot for download.', [
                'health_profile_id' => $profile->id,
                ...SensitiveLogRedactor::exceptionContext($exception),
            ]);
        }
    }
    if ($snapshotPath !== '' && $this->healthFiles()->exists($snapshotPath)) {
        return $this->healthFiles()->download($snapshotPath, basename($snapshotPath), [
            'Content-Type' => 'application/pdf',
        ]);
    }

    $pdf = $this->buildStudentHealthFormPdf($profile);
    $fileName = $this->studentHealthFormFileName($profile, $user);

    $response = $pdf->download($fileName);
    $response->headers->add(HealthFileStorage::NO_STORE_HEADERS);

    return $response;
}

public function showHealthFormSubmissionPdf(HealthFormSubmission $submission)
{
    /** @var \App\Models\User|null $user */
    $user = Auth::guard('student')->user();
    abort_unless($user && (int) $submission->user_id === (int) $user->id, 403);

    $path = ltrim((string) $submission->pdf_path, '/');
    $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;
    abort_if($path === '' || !$this->healthFiles()->exists($path), 404, 'Saved Health Form PDF not found.');

    return $this->healthFiles()->fileResponse($path, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
        'X-Content-Type-Options' => 'nosniff',
        'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        'Pragma' => 'no-cache',
        'Expires' => '0',
    ]);
}

public function showHealthFormSubmissionDocument(HealthFormSubmission $submission, string $document)
{
    abort_unless(in_array($document, HealthProfileSnapshotService::DOCUMENT_FIELDS, true), 404);

    /** @var \App\Models\User|null $user */
    $user = Auth::guard('student')->user();
    abort_unless($user && (int) $submission->user_id === (int) $user->id, 403);

    $healthProfile = $submission->healthProfile;
    $profileData = $submission->snapshotProfile();
    if ($profileData === []) {
        $latestSubmission = HealthFormSubmission::query()
            ->where('user_id', $submission->user_id)
            ->whereIn('status', [
                HealthFormSubmission::STATUS_SUBMITTED,
                HealthFormSubmission::STATUS_APPROVED,
                HealthFormSubmission::STATUS_NEEDS_CORRECTION,
            ])
            ->latest('submitted_at')
            ->latest('approved_at')
            ->latest('id')
            ->first();

        if ($latestSubmission && (int) $latestSubmission->id === (int) $submission->id) {
            $profileData = $healthProfile?->attributesToArray() ?? [];
        }
    }

    $path = ltrim((string) ($profileData[$document] ?? ''), '/');
    if ($path === '' && $document === 'chest_xray_result') {
        $path = ltrim((string) ($profileData['chest_xray_document'] ?? ''), '/');
    }
    if ($path === '' && $document === 'student_photo' && $submission->employee_health_profile_id) {
        $employeeProfile = $submission->employeeHealthProfile;
        $path = ltrim((string) ($profileData['employee_photo'] ?? $employeeProfile?->student_photo ?? ''), '/');
    }
    $path = preg_replace('#^(?:public/)?storage/#', '', $path) ?? $path;

    if ($path !== '' && $this->healthFiles()->exists($path)) {
        $disk = $this->healthFiles();
        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';

        return $disk->fileResponse($path, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="' . str_replace('"', '', basename($path)) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    if ($document === 'health_declaration') {
        $categorySelected = trim((string) ($submission->category ?: optional($healthProfile)->health_form_category ?: ''));
        abort_unless($this->shouldGenerateStudentDeclarationTemplate(
            $healthProfile,
            $categorySelected,
            (string) ($profileData['reference_number'] ?? optional($healthProfile)->reference_number ?? '')
        ), 404, 'Historical document not found.');

        $healthProfile?->loadMissing('user');
        $submissionUser = $submission->user ?? $healthProfile?->user;
        if ($categorySelected === '') {
            $categorySelected = 'Student';
        }
        $snapshotUser = $submission->snapshotUser();
        $snapshotUserType = strtolower(trim((string) ($snapshotUser['user_type'] ?? '')));
        $declarationAccountType = str_contains($snapshotUserType, 'applicant')
            ? 'applicant'
            : ($submissionUser?->clinicAccountTypeKey() ?: 'student');
        $declarationType = $declarationAccountType === 'applicant'
            ? ($snapshotUser['applicant_type'] ?? $submissionUser?->applicant_type)
            : ($snapshotUser['student_type'] ?? $submissionUser?->student_type);
        $declarationPurpose = $this->studentDeclarationPurposeText(
            $categorySelected,
            $declarationType,
            $declarationAccountType
        );
        $purposeUnderline1 = $declarationPurpose['purpose'];
        $purposeUnderline2 = $declarationPurpose['endorsement'];
        $studentFullName = trim(implode(' ', array_filter([
            $submissionUser?->first_name,
            $submissionUser?->middle_name,
            $submissionUser?->last_name,
            $submissionUser?->suffix_name,
        ]))) ?: ($submissionUser?->name ?? '');
        $digitalSignaturePath = ltrim((string) ($profileData['digital_signature'] ?? optional($healthProfile)->digital_signature ?? ''), '/');
        $studentSignatureSrc = $digitalSignaturePath !== '' && $this->healthFiles()->exists($digitalSignaturePath)
            ? app(\App\Services\StoredImageDataUri::class)->fromStorage($digitalSignaturePath)
            : null;
        $age = (int) ($profileData['age'] ?? optional($healthProfile)->age ?? 0);
        $isMinorStudent = $age < 18;
        $guardianSignaturePath = ltrim((string) ($profileData['guardian_signature'] ?? optional($healthProfile)->guardian_signature ?? ''), '/');
        $guardianSignatureSrc = $isMinorStudent && $guardianSignaturePath !== '' && $this->healthFiles()->exists($guardianSignaturePath)
            ? app(\App\Services\StoredImageDataUri::class)->fromStorage($guardianSignaturePath)
            : null;

        $pdf = Pdf::loadView('student.print_declaration_form', [
            'user' => $submissionUser,
            'studentFullName' => $studentFullName,
            'studentNumber' => $profileData['student_number'] ?? optional($healthProfile)->student_number ?? optional($healthProfile)->reference_number,
            'course' => $profileData['course_college'] ?? optional($healthProfile)->course_college,
            'age' => $age,
            'guardianName' => $profileData['guardian_name'] ?? optional($healthProfile)->guardian_name,
            'isMinor' => $isMinorStudent,
            'categorySelected' => $categorySelected,
            'purposeUnderline1' => $purposeUnderline1,
            'purposeUnderline2' => $purposeUnderline2,
            'studentSignatureSrc' => $studentSignatureSrc,
            'guardianSignatureSrc' => $guardianSignatureSrc,
            'signatureDate' => optional($submission->submitted_at ?? optional($healthProfile)->updated_at)->format('m/d/Y') ?: now()->format('m/d/Y'),
            'remarks' => '',
        ])->setPaper('letter', 'portrait');

        return $pdf->stream('declaration-form-' . $submission->id . '.pdf', [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    abort(404, 'Historical document not found.');
}

private function buildStudentHealthFormPdf(HealthProfile $profile)
{
    $healthFormIdentity = $this->buildHealthFormPrefill(
        $profile->user,
        $this->resolveLinkedAdminProfile($profile->user),
        $profile
    );
    $this->persistResolvedReferenceNumber(
        $profile->user,
        $healthFormIdentity['reference_number'] ?? '',
        $profile
    );
    $profile->load('user');
    $submission = $this->latestHealthFormSubmissionForProfile($profile);

    $pdf = Pdf::loadView('student.print_health_form', [
        'profile' => $profile,
        'pdfMode' => true,
        'healthFormIdentity' => $healthFormIdentity,
        'healthFormSubmittedAt' => $submission?->submitted_at
            ?: $profile->resubmitted_at
            ?: $profile->created_at,
    ]);
    $pdf->setPaper([0, 0, 612, 936]);

    return $pdf;
}

private function latestHealthFormSubmissionForProfile(HealthProfile $profile): ?HealthFormSubmission
{
    return HealthFormSubmission::query()
        ->where(function ($query) use ($profile) {
            $query->where('health_profile_id', $profile->id)
                ->orWhere('user_id', $profile->user_id);
        })
        ->whereNotNull('pdf_path')
        ->whereIn('status', [
            HealthFormSubmission::STATUS_SUBMITTED,
            HealthFormSubmission::STATUS_APPROVED,
            'Approved',
            HealthFormSubmission::STATUS_NEEDS_CORRECTION,
            'under_review',
        ])
        ->latest('submitted_at')
        ->latest('id')
        ->first();
}

private function studentHealthFormFileName(HealthProfile $profile, User $user): string
{
    $identifier = trim((string) (
        $profile->reference_number
        ?: $user->reference_number
        ?: $profile->student_number
        ?: $user->student_number
        ?: $user->student_id
        ?: $profile->id
    ));

    return 'health-form-' . preg_replace('/[^A-Za-z0-9\-_]+/', '-', $identifier) . '.pdf';
}

public function testingSkipHealthForm()
{
    abort_unless(app()->environment('local'), 404);

    /** @var \App\Models\User|null $user */
    $user = Auth::guard('student')->user();
    if (!$user) {
        return redirect('/login-as-student')->with('error', 'Please login first.');
    }

    $birthday = $user->DOB ?: '2000-01-01';
    try {
        $age = \Carbon\Carbon::parse($birthday)->age;
    } catch (\Throwable $exception) {
        $birthday = '2000-01-01';
        $age = 25;
    }

    HealthProfile::query()->firstOrCreate(
        ['user_id' => $user->id],
        [
            'student_id' => $user->student_id,
            'student_number' => $user->student_number ?: 'TEST-STUDENT',
            'reference_number' => $user->reference_number ?: 'TEST-REFERENCE',
            'school_year' => '2025-2026',
            'home_address' => 'Testing Address',
            'zipcode' => '0000',
            'birthday' => $birthday,
            'height' => $user->height ?: '5.5 ft',
            'weight' => $user->weight ?: '132 lbs',
            'age' => $age,
            'sex' => $user->gender ?: 'Male',
            'civil_status' => 'Single',
            'course_college' => $user->course ?: 'Testing Course',
            'blood_type' => 'Unknown',
            'guardian_name' => 'Testing Guardian',
            'landline' => null,
            'cellphone' => $user->contact_no ?: '09000000000',
            'has_illness' => 'No',
            'medical_history' => [],
            'has_disability' => 'No',
            'no_allergies' => true,
            'medicine_allergies' => [],
            'is_smoker' => 'No',
            'is_drinker' => 'No',
            'covid_vaccinated' => 'Yes',
            'vaccine_history' => [
                'first_dose' => ['date' => '2021-06-01', 'brand' => 'Testing Brand'],
                'second_dose' => ['date' => '2021-07-01', 'brand' => 'Testing Brand'],
                'booster_1' => ['date' => '2022-03-01', 'brand' => 'Testing Brand'],
                'booster_2' => ['date' => '2023-03-01', 'brand' => 'Testing Brand'],
            ],
            'clearance_status' => 'For Verification',
        ]
    );

    return redirect()->route('student.health_form.print');
}

}
