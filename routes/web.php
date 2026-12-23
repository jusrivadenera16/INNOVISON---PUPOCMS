<?php

use App\Http\Controllers\AdminAssistantController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\DeveloperTestAccountController;
use App\Http\Controllers\EmergencyAccountController;
use App\Http\Controllers\AdminGlobalSearchController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\ClinicServiceOptionController;
use App\Http\Controllers\Auth\EmergencyAuthController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\HealthFormCategoryController;
use App\Http\Controllers\LandingWeatherController;
use App\Http\Controllers\MedicalConditionController;
use App\Http\Controllers\MarClearanceTypeController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MedicineTypeController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\StudentAssistantController;
use App\Http\Controllers\TriageSurveyController;
use App\Http\Controllers\WalkInController;
use App\Models\Announcement;
use App\Models\Faq;
use App\Models\User;
use App\Support\ClinicRoutes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

// --- PUBLIC ROUTES (No login required) ---
Route::get('/landing/weather', LandingWeatherController::class)
    ->middleware('throttle:60,1')
    ->name('landing.weather');

Route::get('/landing/doctor-availability', function () {
    $workflow = app(\App\Services\ClinicWorkflowService::class);
    $clinicClosed = false;

    try {
        $now = now(config('app.timezone'));
        $clinicHours = $workflow->clinicHoursStatus($now);
        $clinicClosed = !($clinicHours['is_open'] ?? false)
            || $workflow->activeClosure($now) !== null;
    } catch (\Throwable) {
        $clinicClosed = false;
    }

    try {
        $doctorMarkedAvailable = $workflow->doctorIsAvailable();
        $available = !$clinicClosed && $doctorMarkedAvailable;
    } catch (\Throwable) {
        $available = false;
    }

    return response()->json([
        'available' => $available,
        'clinic_closed' => $clinicClosed,
    ])
        ->header('Cache-Control', 'no-store, private');
})->middleware('throttle:60,1')->name('landing.doctor-availability');

Route::get('/', function (\Illuminate\Http\Request $request) {
    if ($request->has('weather-preview')) {
        $remainingQuery = $request->except('weather-preview');
        $cleanUrl = $request->url();

        if ($remainingQuery !== []) {
            $cleanUrl .= '?' . http_build_query($remainingQuery);
        }

        return redirect()->to($cleanUrl);
    }

    if (ClinicRoutes::maintenanceModeEnabled()) {
        return redirect()->route('maintenance');
    }

    $user = Auth::guard('admin')->user() ?? Auth::guard('student')->user();
    if ($user instanceof User) {
        return redirect(ClinicRoutes::workspaceRedirectForUser($user));
    }

    $landingAnnouncements = collect();

    try {
        if (Schema::hasTable('announcements')) {
            $landingAnnouncements = Announcement::query()
                ->where('status', Announcement::STATUS_ACTIVE)
                ->when(
                    Schema::hasColumn('announcements', 'show_on_landing'),
                    fn ($query) => $query->where('show_on_landing', true)
                )
                ->where(function ($query) {
                    $query->whereNull('expires_at')
                        ->orWhereDate('expires_at', '>=', now()->toDateString());
                })
                ->latest()
                ->take(15)
                ->get();
        }
    } catch (\Throwable) {
        $landingAnnouncements = collect();
    }

    $landingFaqs = collect();

    try {
        if (Schema::hasTable('faqs')) {
            $landingFaqs = Faq::query()
                ->where('is_active', true)
                ->latest()
                ->get();
        }
    } catch (\Throwable) {
        $landingFaqs = collect();
    }

    $landingReviews = collect();

    try {
        $landingReviews = app(\App\Services\ClinicReviewService::class)->recent(9);
    } catch (\Throwable) {
        $landingReviews = collect();
    }

    return view('landing', compact('landingAnnouncements', 'landingReviews', 'landingFaqs'));
})->name('landing');
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::view('/loader-preview', 'dev.loader-preview')->name('dev.loader-preview');
Route::get('/preview/student-account-type-selector', function () {
    abort_unless(app()->environment('local'), 404);

    return view('dev.student-account-type-selector-preview');
})->name('dev.student-account-type-selector-preview');
Route::get('/login/portal', [LoginController::class, 'redirectToIdpPortal'])->name('login.portal');
Route::get('/auth/callback', [LoginController::class, 'handleIdpCallback'])->name('auth.callback');
Route::post('/login-action', [LoginController::class, 'login'])->middleware('throttle:login');
Route::post('/post-login-terms/acknowledge', [LoginController::class, 'acknowledgePostLoginTerms'])->name('post-login-terms.acknowledge');
Route::middleware('emergency.enabled')->group(function () {
    Route::get('/system-admin/emergency-login', [EmergencyAuthController::class, 'showLoginForm'])->name('system-admin.emergency-login');
    Route::post('/system-admin/emergency-login', [EmergencyAuthController::class, 'login'])
        ->name('system-admin.emergency-login.submit');
    Route::get('/system-admin/emergency-login/enroll', [EmergencyAuthController::class, 'showEnrollment'])
        ->name('system-admin.emergency-login.enroll');
    Route::post('/system-admin/emergency-login/enroll/continue', [EmergencyAuthController::class, 'continueEnrollment'])
        ->middleware('throttle:5,15,emergency-enroll-continue:')
        ->name('system-admin.emergency-login.enroll.continue');
    Route::get('/system-admin/emergency-login/enroll/backup-codes', [EmergencyAuthController::class, 'showBackupCodes'])
        ->name('system-admin.emergency-login.enroll.backup-codes');
    Route::post('/system-admin/emergency-login/enroll/backup-codes', [EmergencyAuthController::class, 'confirmBackupCodes'])
        ->name('system-admin.emergency-login.enroll.backup-codes.confirm');
    Route::get('/system-admin/emergency-login/enroll/verify', [EmergencyAuthController::class, 'showEnrollmentVerification'])
        ->name('system-admin.emergency-login.enroll.verify');
    Route::post('/system-admin/emergency-login/enroll', [EmergencyAuthController::class, 'confirmEnrollment'])
        ->middleware('throttle:10,1,emergency-enroll-confirm:')
        ->name('system-admin.emergency-login.enroll.confirm');
    Route::get('/system-admin/emergency-login/method', [EmergencyAuthController::class, 'showMethodChoice'])
        ->name('system-admin.emergency-login.method');
    Route::post('/system-admin/emergency-login/method', [EmergencyAuthController::class, 'chooseMethod'])
        ->middleware('throttle:5,1,emergency-method-select:')
        ->name('system-admin.emergency-login.method.select');
    Route::get('/system-admin/emergency-login/verify', [EmergencyAuthController::class, 'showVerification'])
        ->name('system-admin.emergency-login.verify');
    Route::post('/system-admin/emergency-login/verify', [EmergencyAuthController::class, 'verify'])
        ->middleware('throttle:5,15,emergency-mfa-verify:')
        ->name('system-admin.emergency-login.verify.submit');
    Route::get('/system-admin/emergency-login/temporary-password', [EmergencyAuthController::class, 'showTemporaryPasswordChange'])
        ->name('system-admin.emergency-login.temporary-password');
    Route::post('/system-admin/emergency-login/temporary-password', [EmergencyAuthController::class, 'changeTemporaryPassword'])
        ->middleware('throttle:5,15,emergency-temporary-password:')
        ->name('system-admin.emergency-login.temporary-password.update');
});
Route::get('/maintenance', [MaintenanceController::class, 'show'])->name('maintenance');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
Route::get('/idp/logout', [LoginController::class, 'handleIdpLogout'])->name('idp.logout');

// --- WORKSPACE GATEWAY (Server-side session check) ---
// Direct page request that bypasses JavaScript cookie restrictions
Route::get('/clinic-workspace/gateway', [LoginController::class, 'handleWorkspaceGateway'])->name('workspace.gateway');

// --- API ROUTES (For AJAX/Frontend) ---
// These routes MUST have session middleware to access Auth guards
// Using explicit middleware stack to ensure StartSession runs
Route::middleware('web')->group(function () {
    Route::get('/api/check-session', [LoginController::class, 'apiCheckSession'])->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    Route::get('/api/get-redirect-path', [LoginController::class, 'apiGetRedirectPath'])->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
});

// --- PUBLIC STUDENT PAGES (Guest Mode) ---
Route::get('/student/home', [AppointmentController::class, 'home'])
    ->middleware('student.idle')
    ->name('student.home');
Route::get('/student/faq', [AppointmentController::class, 'faq'])
    ->middleware('student.idle')
    ->name('student.faq');
Route::get('/student/booking', [AppointmentController::class, 'create'])
    ->middleware('student.idle')
    ->name('student.booking');

// --- PROTECTED ROUTES (Login required) ---
Route::middleware(['auth:student', 'student.idle', 'account.active', 'idp.session', 'audit'])->group(function () {
    Route::middleware('role:student')->group(function () {
        Route::post('/student/account-type', [\App\Http\Controllers\ClinicAccountTypeController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('student.account_type.store');
        Route::get('/student/account-type/options', [\App\Http\Controllers\ClinicAccountTypeController::class, 'options'])
            ->middleware('throttle:15,1')
            ->name('student.account_type.options');

        Route::middleware(\App\Http\Middleware\EnsureClinicAccountType::class)->group(function () {

        // 1. Route para ipakita ang blankong form
        Route::post('/student/health-form/employee/activity', fn () => response()->noContent())
            ->middleware('throttle:12,1')
            ->withoutMiddleware('audit')
            ->name('student.health_form.employee.activity');
        Route::get('/student/health-form', [AppointmentController::class, 'showHealthForm'])->name('health.form');
        Route::get('/student/health-form/student', [AppointmentController::class, 'showHealthForm'])->name('health.form.student');
        Route::post('/student/health-form/use-existing', [AppointmentController::class, 'submitExistingHealthForm'])
            ->middleware('throttle:6,1')
            ->name('student.health_form.use_existing');
        Route::post('/student/health-form/request', [AppointmentController::class, 'requestStudentHealthForm'])
            ->middleware('throttle:6,1')->name('student.health_form.request');
        Route::get('/student/health-form/transferee', [AppointmentController::class, 'showHealthForm'])->name('health.form.transferee');
        Route::get('/student/health-form/employee', [AppointmentController::class, 'showEmployeeHealthForm'])->name('health.form.employee');
        Route::get('/student/health-form/dependent', [AppointmentController::class, 'showDependentHealthForm'])->name('health.form.dependent');
        Route::get('/student/health-form/guest', [AppointmentController::class, 'showGuestHealthForm'])->name('health.form.guest');
        Route::get('/student/health-form/staff', [AppointmentController::class, 'showStaffHealthForm'])->name('health.form.staff');
        Route::get('/student/dependent-profile', [AppointmentController::class, 'showDependentProfileForm'])->name('dependent.profile.form');
        Route::redirect('/health-form', '/student/health-form');
        Route::redirect('/health-form/employee', '/student/health-form/employee');
        Route::redirect('/health-form/staff', '/student/health-form/staff');
        Route::post('/student/health-form', [AppointmentController::class, 'storeHealthForm'])
            ->name('store.health.form.fallback');
        Route::post('/student/health-form/employee', [AppointmentController::class, 'storeEmployeeHealthForm'])->name('store.health.form.employee');
        Route::post('/student/health-form/dependent', [AppointmentController::class, 'storeDependentHealthForm'])->name('store.health.form.dependent');
        Route::post('/student/health-form/guest', [AppointmentController::class, 'storeGuestHealthForm'])->name('store.health.form.guest');
        Route::post('/student/health-form/staff', [AppointmentController::class, 'storeStaffHealthForm'])->name('store.health.form.staff');
        Route::post('/student/dependent-profile', [AppointmentController::class, 'storeDependentProfile'])->name('dependent.profile.store');
        Route::get('/student/health-form/reference/validate', [AppointmentController::class, 'validateHealthFormReference'])
            ->middleware('throttle:15,1')
            ->name('student.health_form.reference.validate');
        Route::get('/student/health-form-legacy', function () {
            return redirect()->route('health.form');
        })->name('student.health.form');

        // 2. Route para i-save ang data (Dito galing ang form submit)
        Route::post('/student/store-health-form', [AppointmentController::class, 'storeHealthForm'])->name('store.health.form');
        Route::post('/student/health-form/student', [AppointmentController::class, 'storeHealthForm'])->name('store.health.form.student');
        Route::post('/student/health-form/transferee', [AppointmentController::class, 'storeHealthForm'])->name('store.health.form.transferee');
        Route::get('/student/store-health-form', function () {
            return redirect()->route('health.form')
                ->with('error', 'Your previous submission was interrupted. Please review the form, re-upload your files, and submit again.');
        })->name('store.health.form.interrupted');
        if (app()->environment('local')) {
            Route::post('/student/health-form/testing-skip', [AppointmentController::class, 'testingSkipHealthForm'])
                ->name('student.health_form.testing_skip');
        }
        Route::get('/student/health-form/print', [AppointmentController::class, 'printHealthForm'])->name('student.health_form.print');
        Route::get('/student/health-form/download', [AppointmentController::class, 'downloadHealthForm'])->name('student.health_form.download');
        Route::get('/student/health-form/submissions/{submission}', [AppointmentController::class, 'showHealthFormSubmissionPdf'])->name('student.health_form.submission');
        Route::get('/student/health-form/submissions/{submission}/documents/{document}', [AppointmentController::class, 'showHealthFormSubmissionDocument'])->name('student.health_form.submission.document');
        Route::get('/student/health-record/document/{document}', [AppointmentController::class, 'showStudentHealthRecordDocument'])
            ->name('student.health_record.document');
        Route::get('/student/health-record/signature', [AppointmentController::class, 'showStudentHealthRecordSignature'])
            ->name('student.health_record.signature');
        Route::post('/student/health-record/resubmit', [AppointmentController::class, 'resubmitHealthRecordRequirements'])
            ->name('student.health_record.resubmit');
        Route::post('/student/health-record/correction-requests/{correctionRequest}/cancel', [AppointmentController::class, 'cancelStudentHealthRecordCorrectionRequest'])
            ->name('student.health_record.correction_requests.cancel');
        Route::post('/student/health-record/documents', [AppointmentController::class, 'uploadHealthRecordDocuments'])
            ->name('student.health_record.documents');
        Route::post('/student/health-record/health-declaration', [AppointmentController::class, 'uploadHealthDeclaration'])
            ->name('student.health_record.health_declaration');
        Route::post('/student/health-record/e-sign', [AppointmentController::class, 'uploadHealthRecordSignature'])
            ->name('student.health_record.e_signature');
        Route::post('/student/health-record/e-sign/remove', [AppointmentController::class, 'removeHealthRecordSignature'])
            ->name('student.health_record.e_signature.remove');

        });

        Route::get('/student/account', [AppointmentController::class, 'account']);
        Route::get('/student/history', [AppointmentController::class, 'history']);
        Route::get('/student/appointments/store', function () {
            return redirect()
                ->route('student.booking')
                ->with('booking_retry_notice', 'This submission link cannot retry an appointment. Check your appointment list before submitting the booking form again.');
        })->name('student.appointments.store.get');
        Route::post('/student/appointments/store', [AppointmentController::class, 'store']);
        Route::get('/student/appointments/availability', [AppointmentController::class, 'availability'])->name('student.appointments.availability');
        Route::post('/student/appointments/{id}/cancel', [AppointmentController::class, 'cancel']);
        Route::post('/student/update-contact', [AppointmentController::class, 'updateContact'])->name('student.updateContact');

        Route::get('/student/notifications/feed', [AppointmentController::class, 'notificationsFeed'])->name('student.notifications.feed');
        Route::get('/student/notifications/{notificationId}', [AppointmentController::class, 'openNotification'])->name('student.notifications.open');
        Route::post('/student/notifications/mark-all-read', [AppointmentController::class, 'markAllNotificationsRead'])->name('student.notifications.read_all');
        Route::post('/student/notifications/preferences', [AppointmentController::class, 'updateNotificationPreferences'])->name('student.notifications.preferences');
        Route::get('/student/evaluation-form/preview', [AppointmentController::class, 'previewEvaluationForm'])->name('student.evaluation.preview');
        Route::get('/student/evaluations/{evaluation}', [AppointmentController::class, 'showEvaluationForm'])->name('student.evaluation.show');
        Route::post('/student/evaluations/{evaluation}', [AppointmentController::class, 'storeEvaluation'])->name('student.evaluation.store');
    });

    Route::get('/account', [AppointmentController::class, 'index'])->name('account');
    Route::get('/fetch-user/{student_id}', [AppointmentController::class, 'fetchUser']);
});

Route::middleware(['admin.guard', 'account.active', 'idp.session', 'audit'])->group(function () {
    Route::middleware('role:admin')->group(function () {
        Route::get('/assistant/choose-portal', [LoginController::class, 'showStudentAssistantPortalChooser'])->name('assistant.choose-portal');
        Route::get('/assistant/enter-student', [LoginController::class, 'enterStudentPortal'])->name('assistant.enter-student');
        Route::get('/assistant/enter-admin', [LoginController::class, 'enterAdminPortal'])->name('assistant.enter-admin');
    });

    Route::get('/health-records', [AdminController::class, 'viewHealth'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.view'])
        ->name('admin.health_records');
    Route::prefix('/admin/walkin/medical-certificate-preparations/{type}/{profile}')
        ->where(['type' => 'student|employee', 'profile' => '[0-9]+'])
        ->middleware(['role:superadmin,admin', 'module.permission:walkin.employee_lookup', 'module.permission:walkin.prepare_medical_certificate'])
        ->controller(\App\Http\Controllers\MedicalCertificatePreparationController::class)->group(function () {
            Route::get('/', 'index')->name('admin.medical_certificate_preparations.index');
            Route::post('/start', 'start')->name('admin.medical_certificate_preparations.start');
            Route::get('/review-options', 'reviewOptions')->name('admin.medical_certificate_preparations.review_options');
            Route::post('/draft', 'saveDraft')->name('admin.medical_certificate_preparations.draft');
        });
    Route::get('/admin/medical-clearances/{type}/{profile}', [\App\Http\Controllers\MedicalClearanceController::class, 'index'])
        ->whereIn('type', ['student', 'employee'])->whereNumber('profile')
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.view'])
        ->name('admin.medical_clearances.index');
    Route::post('/admin/medical-clearances/{type}/{profile}', [\App\Http\Controllers\MedicalClearanceController::class, 'store'])
        ->whereIn('type', ['student', 'employee'])->whereNumber('profile')
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.update_assessment'])
        ->name('admin.medical_clearances.store');
    Route::get('/admin/medical-clearances/{type}/{profile}/review-options', [\App\Http\Controllers\MedicalClearanceController::class, 'reviewOptions'])
        ->whereIn('type', ['student', 'employee'])->whereNumber('profile')
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.update_assessment'])
        ->name('admin.medical_clearances.review_options');
    Route::get('/admin/medical-clearances/{type}/{profile}/{document}', [\App\Http\Controllers\MedicalClearanceController::class, 'show'])
        ->whereIn('type', ['student', 'employee'])->whereNumber('profile')
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.view'])
        ->name('admin.medical_clearances.show');
    Route::get('/health-records/stats', [AdminController::class, 'healthRecordStats'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.view'])
        ->name('admin.health_records.stats');
    Route::get('/health-profile/{id}', [AdminController::class, 'showHealth'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.view'])
        ->name('admin.show_health');
    // Temporary student-only correction; no new form/request or approval is created.
    Route::get('/health-profile/{healthProfile}/pending-category', [\App\Http\Controllers\TemporaryStudentFormCategoryController::class, 'show'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.update_assessment'])
        ->name('admin.health_profile.pending_category');
    Route::post('/health-profile/{healthProfile}/pending-category', [\App\Http\Controllers\TemporaryStudentFormCategoryController::class, 'update'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.update_assessment'])
        ->name('admin.health_profile.pending_category.update');
    Route::get('/employee-health-profile/{employeeProfile}', [AdminController::class, 'showEmployeeHealthProfile'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.view'])
        ->name('admin.employee_health_profile.show');
    Route::get('/health-profile/{id}/plain', [AdminController::class, 'showHealthPlain'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.view'])
        ->name('admin.show_health_plain');
    Route::get('/health-profile/{id}/pdf', [AdminController::class, 'exportHealthPdf'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.view'])
        ->name('admin.health_pdf');
    Route::post('/health-profile/{id}/resync-puptas', [AdminController::class, 'resyncPuptasHealthProfile'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.update_assessment'])
        ->name('admin.health_profile.resync_puptas');
    Route::post('/health-profile/{id}/request-resubmission', [AdminController::class, 'requestHealthProfileResubmission'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.request_resubmission'])
        ->name('admin.health_profile.request_resubmission');
    Route::post('/health-records/{type}/{profile}/return-for-correction', [\App\Http\Controllers\HealthRecordCorrectionController::class, 'store'])
        ->whereIn('type', ['student', 'employee'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.request_resubmission'])
        ->name('admin.health_records.return_for_correction');
    Route::post('/health-profile/{id}/withdraw', [AdminController::class, 'withdrawHealthProfile'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.request_resubmission'])
        ->name('admin.health_profile.withdraw');
    Route::post('/employee-health-profile/{employeeProfile}/request-resubmission', [AdminController::class, 'requestEmployeeHealthProfileResubmission'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.request_resubmission'])
        ->name('admin.employee_health_profile.request_resubmission');
    Route::post('/employee-health-profile/{employeeProfile}/withdraw', [AdminController::class, 'withdrawEmployeeHealthProfile'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.request_resubmission'])
        ->name('admin.employee_health_profile.withdraw');
    Route::post('/employee-health-profile/{employeeProfile}/request-health-form', [AdminController::class, 'requestNewEmployeeHealthForm'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.request_health_form'])
        ->name('admin.employee_health_profile.request_health_form');
    Route::post('/employee-health-profile/{employeeProfile}/assessment/{submissionId}/cancel', [AdminController::class, 'cancelEmployeeHealthAssessment'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.request_health_form'])
        ->name('admin.employee_health_profile.assessment.cancel');
    Route::post('/health-records/bulk-request-health-form', [AdminController::class, 'requestBulkEmployeeHealthForms'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.request_health_form'])
        ->name('admin.health_records.bulk_request_health_form');
    Route::post('/health-profile/{id}/request-health-form', [AdminController::class, 'requestNewHealthForm'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.request_health_form'])
        ->name('admin.health_profile.request_health_form');
    Route::post('/health-profile/{id}/health-form-request/{submissionId}/cancel', [AdminController::class, 'cancelNewHealthFormRequest'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.request_health_form'])
        ->name('admin.health_profile.health_form_request.cancel');
    Route::post('/health-profile/{id}/revoke-clearance', [AdminController::class, 'revokeHealthProfileClearance'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.revoke_clearance'])
        ->name('admin.health_profile.revoke_clearance');
    Route::put('/health-profile/{id}/medical-information', [AdminController::class, 'updateStudentMedicalInformation'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.update_assessment'])
        ->name('admin.health_profile.medical_information.update');
    Route::put('/employee-health-profile/{employeeProfile}/medical-information', [AdminController::class, 'updateEmployeeMedicalInformation'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.update_assessment'])
        ->name('admin.employee_health_profile.medical_information.update');
    Route::post('/health-profile/{healthProfile}/send-evaluation', [WalkInController::class, 'sendStudentRecordEvaluation'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.update_assessment'])
        ->name('admin.health_profile.send_evaluation');
    Route::post('/employee-health-profile/{employeeProfile}/send-evaluation', [WalkInController::class, 'sendEmployeeRecordEvaluation'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.update_assessment'])
        ->name('admin.employee_health_profile.send_evaluation');
    Route::post('/health-profile/{id}/pullout/request', [AdminController::class, 'requestHealthProfilePullout'])
        ->middleware('role:superadmin')
        ->name('admin.health_profile.pullout.request');
    Route::post('/health-profile/{id}/pullout/complete', [AdminController::class, 'completeHealthProfilePullout'])
        ->middleware('role:superadmin')
        ->name('admin.health_profile.pullout.complete');
    Route::post('/health-profile/{id}/pullout/restore', [AdminController::class, 'restoreHealthProfilePullout'])
        ->middleware('role:superadmin')
        ->name('admin.health_profile.pullout.restore');
    Route::post('/health-form-submissions/{submission}/status', [AdminController::class, 'updateHealthFormSubmissionStatus'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.review_documents'])
        ->name('admin.health_form_submissions.status');
    Route::get('/health-form-submissions/{submission}/pdf', [AdminController::class, 'showHealthFormSubmissionPdf'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.view'])
        ->name('admin.health_form_submissions.pdf');
    Route::get('/health-form-submissions/{submission}/document/{document}', [AdminController::class, 'showHealthFormSubmissionDocument'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.view'])
        ->name('admin.health_form_submissions.document');
    Route::post('/health-profile/{id}/for-final-review', [AdminController::class, 'markHealthProfileForFinalReview'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.review_documents'])
        ->name('admin.health_profile.for_final_review');
    Route::post('/health-profile/{id}/for-approval', [AdminController::class, 'markHealthProfileForApproval'])
        ->middleware(['role:superadmin,admin', 'module.permission:health_records.review_documents'])
        ->name('admin.health_profile.for_approval');
    Route::post('/health-profile/medical-assessment-upload', [AdminController::class, 'uploadMedicalAssessmentCopy'])
        ->middleware(['role:superadmin,admin,nurse', 'module.permission:health_records.update_assessment'])
        ->name('admin.medical_assessment_upload');
    Route::get('/health-profile/{id}/sign', [AdminController::class, 'showSignPage'])
        ->middleware('role:superadmin')
        ->name('admin.sign_page');
    Route::put('/health-profile/{id}/update', [AdminController::class, 'updateClearance'])
        ->middleware('role:superadmin')
        ->name('admin.update_clearance');

    Route::middleware('role:superadmin,admin')->group(function () {
        Route::post('/admin/assistant/intent', [AdminAssistantController::class, 'handle'])->name('admin.assistant.intent');
        Route::post('/assistant/intent', [AdminAssistantController::class, 'handle'])
            ->middleware('assistant.schedule')
            ->name('assistant.intent');
        Route::get('/admin/global-search', [AdminGlobalSearchController::class, 'search'])->name('admin.global-search');

        Route::get('/admin/dashboard', [AdminController::class, 'dashboard'])->name('admin.dashboard');
        Route::post('/admin/doctor-availability', [AdminController::class, 'updateDoctorAvailability'])
            ->name('admin.doctor-availability.update');
        Route::get('/admin/appointments', [AdminController::class, 'appointments'])->middleware('module.permission:appointments.view')->name('admin.appointments');
        Route::get('/admin/appointments/{id}/{status}', [AdminController::class, 'updateStatus'])->middleware('module.permission:appointments.status')->name('admin.appointments.status');
        Route::post('/admin/appointments/{id}/reschedule', [AdminController::class, 'reschedule'])->middleware('module.permission:appointments.reschedule')->name('admin.appointments.reschedule');

        Route::get('/admin/inventory', [AdminController::class, 'inventory'])->middleware('module.permission:inventory.view')->name('admin.inventory');
        Route::get('/admin/inventory/issuance-appointments', \App\Http\Controllers\InventoryAppointmentLookupController::class)
            ->middleware('module.permission:inventory.issue_stock')->name('admin.inventory.issuance-appointments');
        Route::get('/admin/inventory/items/{item}/movements', [AdminController::class, 'inventoryItemMovements'])
            ->middleware('module.permission:inventory.view')
            ->name('admin.inventory.item-movements');

        Route::get('/admin/walkin', [WalkInController::class, 'index'])->middleware('module.permission:walkin.view')->name('walkin.index');
        Route::get('/admin/walkin/get-student', [WalkInController::class, 'getStudent'])->middleware('module.permission:walkin.scan_id|walkin.register_patient|walkin.encode_assessment|walkin.review_submission|walkin.reference_lookup|walkin.employee_lookup|walkin.edit_information')->name('walkin.getStudent');
        Route::get('/admin/walkin/final-review-applicants', [WalkInController::class, 'finalReviewApplicants'])->middleware('module.permission:walkin.review_submission')->name('walkin.final-review-applicants');
        Route::get('/admin/walkin/employee-drafts', [WalkInController::class, 'employeeDrafts'])->middleware('module.permission:walkin.employee_lookup')->name('walkin.employee-drafts');
        Route::get('/admin/walkin/draft-photo/{employeeProfile}', [WalkInController::class, 'showEmployeeDraftPhoto'])->middleware('module.permission:walkin.employee_lookup')->name('walkin.draft-photo');
        Route::get('/admin/walkin/student-draft-photo/{healthProfile}', [WalkInController::class, 'showStudentDraftPhoto'])->middleware('module.permission:walkin.employee_lookup')->name('walkin.student-draft-photo');
        Route::get('/admin/walkin/consultation-drafts', [WalkInController::class, 'consultationDrafts'])->middleware('module.permission:walkin.scan_id')->name('walkin.consultation-drafts');
        Route::get('/admin/walkin/consultation-candidates', [WalkInController::class, 'consultationCandidates'])->middleware('module.permission:walkin.scan_id')->name('walkin.consultation-candidates');
        Route::get('/admin/walkin/consultation-photo/{source}/{profile}', [WalkInController::class, 'showConsultationCandidatePhoto'])->middleware(['module.permission:walkin.scan_id', 'signed'])->name('walkin.consultation-photo');
        Route::post('/admin/walkin/verify-id-ai', [WalkInController::class, 'verifyStudentIdWithAi'])->middleware(['module.permission:walkin.scan_id', 'throttle:10,1'])->name('walkin.verify-id-ai');
        Route::post('/admin/walkin/register', [WalkInController::class, 'registerStudent'])->middleware('module.permission:walkin.register_patient')->name('walkin.registerStudent');
        Route::get('/admin/walkin/form/{student_id}', [WalkInController::class, 'showWalkinForm'])->middleware('module.permission:walkin.scan_id|walkin.register_patient|walkin.encode_assessment')->name('walkin.form');
        Route::get('/admin/walkin/health-form/{healthProfile}', [WalkInController::class, 'showApplicantHealthForm'])->middleware('module.permission:walkin.encode_assessment|walkin.review_submission|walkin.edit_information')->name('walkin.healthForm');
        Route::get('/admin/walkin/document/{healthProfile}/{document}', [WalkInController::class, 'showApplicantDocument'])->middleware('module.permission:walkin.encode_assessment|walkin.review_submission')->name('walkin.document');
        Route::get('/admin/walkin/applicant-photo/{healthProfile}', [WalkInController::class, 'showApplicantPhoto'])->middleware('module.permission:walkin.reference_lookup|walkin.encode_assessment|walkin.review_submission')->name('walkin.applicant-photo');
        Route::get('/admin/walkin/employee-health-form/{employeeProfile}', [WalkInController::class, 'showEmployeeHealthForm'])->middleware('module.permission:walkin.employee_view')->name('walkin.employeeHealthForm');
        Route::get('/admin/walkin/employee-document/{employeeProfile}/{document}', [WalkInController::class, 'showEmployeeDocument'])->middleware('module.permission:walkin.employee_view')->name('walkin.employeeDocument');
        Route::get('/admin/walkin/staff-health-form/{staffProfile}', [WalkInController::class, 'showStaffHealthForm'])->middleware('module.permission:walkin.employee_view')->name('walkin.staffHealthForm');
        Route::get('/admin/walkin/staff-document/{staffProfile}/{document}', [WalkInController::class, 'showStaffDocument'])->middleware('module.permission:walkin.employee_view')->name('walkin.staffDocument');
        Route::post('/admin/walkin/health-profile-information/{healthProfile}', [WalkInController::class, 'updateHealthProfileInformation'])->middleware('module.permission:walkin.encode_assessment|walkin.edit_information')->name('walkin.health-profile-information.update');
        Route::put('/admin/walkin/employee-health-profile-information/{employeeProfile}', [AdminController::class, 'updateEmployeeMedicalInformation'])->middleware('module.permission:walkin.edit_information')->name('walkin.employee-health-profile-information.update');
        Route::post('/admin/walkin/store', [WalkInController::class, 'store'])->middleware('module.permission:walkin.encode_assessment')->name('walkin.store');
        Route::post('/admin/walkin/consultation-evaluation', [WalkInController::class, 'sendConsultationEvaluation'])->middleware('module.permission:walkin.encode_assessment')->name('walkin.consultation-evaluation');
        Route::post('/admin/walkin/approval-evaluation', [WalkInController::class, 'sendApprovalEvaluation'])->middleware(['module.permission:walkin.final_review', 'role:superadmin'])->name('admin.walkin.approval-evaluation');
        Route::post('/admin/walkin/consultation-draft', [WalkInController::class, 'saveConsultationDraft'])->middleware('module.permission:walkin.encode_assessment')->name('walkin.consultation-draft');
        Route::post('/admin/walkin/applicant-encoding', [WalkInController::class, 'saveApplicantEncoding'])->middleware('module.permission:walkin.encode_assessment')->name('admin.walkin.applicant_encoding');
        Route::post('/admin/walkin/student-assessment', [WalkInController::class, 'saveStudentAssessment'])->middleware('module.permission:walkin.encode_assessment|walkin.employee_lookup')->name('admin.walkin.student_assessment');
        Route::post('/admin/walkin/student-approval-evaluation', [WalkInController::class, 'sendStudentApprovalEvaluation'])->middleware('module.permission:walkin.encode_assessment|walkin.employee_lookup')->name('admin.walkin.student-approval-evaluation');
        Route::post('/admin/walkin/student-assessment-draft', [WalkInController::class, 'saveStudentAssessmentDraft'])->middleware('module.permission:walkin.employee_lookup')->name('admin.walkin.student_assessment_draft');
        Route::post('/admin/walkin/final-review/time-in', [WalkInController::class, 'markFinalReviewTimeIn'])->middleware(['module.permission:walkin.final_review|walkin.employee_lookup|walkin.review_submission', 'role:superadmin,admin'])->name('admin.walkin.final_review.time_in');
        Route::post('/admin/walkin/final-review/time-out', [WalkInController::class, 'markFinalReviewTimeOut'])->middleware(['module.permission:walkin.final_review', 'role:superadmin'])->name('admin.walkin.final_review.time_out');
        Route::post('/admin/walkin/approve-applicant', [WalkInController::class, 'approveApplicant'])->middleware(['module.permission:walkin.final_review', 'role:superadmin'])->name('admin.walkin.approve_applicant');
        Route::post('/admin/walkin/applicant-final-review-draft', [WalkInController::class, 'saveApplicantFinalReviewDraft'])->middleware(['module.permission:walkin.final_review', 'role:superadmin'])->name('admin.walkin.applicant_final_review_draft');
        Route::post('/admin/walkin/employee-draft', [WalkInController::class, 'saveEmployeeDraft'])->middleware(['module.permission:walkin.final_review', 'role:superadmin'])->name('admin.walkin.employee_draft');

        Route::get('/admin/reports', [AdminController::class, 'reports'])->middleware('module.permission:reports.view')->name('admin.reports');
        Route::get('/admin/reports/digital-logbook', [ReportsController::class, 'digitalLogbook'])->middleware('module.permission:reports.digital_logbook|reports.health_forms')->name('reports.digital-logbook');
        Route::get('/admin/reports/mar', [ReportsController::class, 'marReport'])->middleware('module.permission:reports.mar')->name('reports.mar');
        Route::get('/admin/reports/inventory-summary', [AdminController::class, 'inventorySummary'])->middleware('module.permission:reports.inventory_summary')->name('reports.inventory-summary');
        Route::get('/admin/reports/daily-treatment-record', [ReportsController::class, 'dailyTreatmentRecord'])->middleware('module.permission:reports.digital_logbook')->name('reports.daily-treatment-record');
        Route::get('/admin/reports/appointment-statistics', [ReportsController::class, 'appointmentStatistics'])->middleware('module.permission:reports.appointment_statistics')->name('reports.appointment-statistics');
        Route::get('/admin/reports/appointment-history', [ReportsController::class, 'appointmentHistory'])->middleware('module.permission:reports.appointment_statistics')->name('reports.appointment-history');
        Route::get('/admin/reports/appointment-history/print', [ReportsController::class, 'printAppointmentHistory'])
            ->middleware(['module.permission:reports.export_reports', 'superadmin.export'])
            ->name('reports.appointment-history-print');
        Route::get('/admin/reports/health-forms', [ReportsController::class, 'healthFormsReport'])->middleware('module.permission:reports.health_forms')->name('reports.health-forms');
        Route::get('/admin/reports/health-forms/applicants-list', [ReportsController::class, 'healthFormsApplicantsList'])->middleware('module.permission:reports.health_forms')->name('reports.health-forms.applicants-list');
        Route::get('/admin/reports/health-forms/export', [ReportsController::class, 'exportHealthForms'])
            ->middleware(['module.permission:reports.export_reports', 'superadmin.export', \App\Http\Middleware\TrackReportExportProgress::class])
            ->name('reports.health-forms.export');
        Route::middleware(['module.permission:reports.export_reports', 'superadmin.export', 'throttle:60,1,health-pdf'])->group(function () {
            Route::post('/admin/reports/health-forms/pdf', [\App\Http\Controllers\HealthFormsPdfExportController::class, 'store'])->name('reports.health-forms.pdf.store');
            Route::get('/admin/reports/health-forms/pdf/{exportId}', [\App\Http\Controllers\HealthFormsPdfExportController::class, 'status'])->whereUuid('exportId')->name('reports.health-forms.pdf.status');
            Route::get('/admin/reports/health-forms/pdf/{exportId}/download', [\App\Http\Controllers\HealthFormsPdfExportController::class, 'download'])->whereUuid('exportId')->name('reports.health-forms.pdf.download');
        });
        Route::get('/admin/reports/health-forms-logbook', [ReportsController::class, 'healthFormsLogbook'])->middleware('module.permission:reports.health_forms')->name('reports.health-forms-logbook');
        Route::get('/admin/reports/health-forms-logbook/export', [ReportsController::class, 'exportHealthFormsLogbook'])
            ->middleware(['module.permission:reports.export_reports', 'superadmin.export', \App\Http\Middleware\TrackReportExportProgress::class])
            ->name('reports.health-forms-logbook.export');
        Route::get('/admin/reports/evaluation-reports', [ReportsController::class, 'serviceEvaluationReport'])->middleware('module.permission:reports.service_evaluation')->name('reports.evaluation-reports');
        Route::get('/admin/reports/digital-logbook/pulled-out-records', [ReportsController::class, 'pulledOutRecords'])
            ->middleware('role:superadmin')
            ->name('reports.pulled-out-records');
        Route::get('/admin/reports/digital-logbook/pulled-out-records/{healthProfile}', [ReportsController::class, 'showPulledOutRecord'])
            ->middleware('role:superadmin')
            ->name('reports.pulled-out-records.show');
        Route::middleware(['module.permission:reports.export_reports', 'superadmin.export'])->group(function () {
            Route::get('/admin/reports/export-hub', [ReportsController::class, 'exportHub'])->name('reports.exportHub');
            Route::get('/admin/reports/export-hub/mar', [ReportsController::class, 'exportReportsMar'])->name('reports.exportHub.mar');
            Route::get('/admin/reports/export-hub/inventory', [ReportsController::class, 'exportReportsInventory'])->name('reports.exportHub.inventory');
            Route::get('/admin/reports/export-hub/appointments', [ReportsController::class, 'exportReportsAppointments'])->name('reports.exportHub.appointments');
            Route::get('/admin/reports/export-hub/audit-trail', [ReportsController::class, 'exportReportsAuditTrail'])->middleware('role:superadmin')->name('reports.exportHub.audit-trail');
            Route::get('/admin/reports/export-hub/health-forms', [ReportsController::class, 'exportReportsHealthForms'])->name('reports.exportHub.health-forms');
            Route::get('/admin/reports/print-reports', [ReportsController::class, 'printReport'])->middleware(\App\Http\Middleware\TrackReportExportProgress::class)->name('reports.print');
        });
        Route::get('/admin/notifications/feed', [AdminController::class, 'notificationsFeed'])->name('admin.notifications.feed');
        Route::post('/admin/notifications/mark-all-read', [AdminController::class, 'markAllAdminNotificationsRead'])->name('admin.notifications.read_all');
        Route::get('/admin/announcements', [AdminController::class, 'announcements'])->middleware('module.permission:announcements.view')->name('admin.announcements');
        Route::post('/admin/announcements', [AdminController::class, 'storeAnnouncement'])->middleware('module.permission:announcements.publish')->name('admin.announcements.store');
        Route::patch('/admin/announcements/{announcement}', [AdminController::class, 'updateAnnouncement'])->middleware('module.permission:announcements.publish')->name('admin.announcements.update');
        Route::patch('/admin/announcements/{announcement}/archive', [AdminController::class, 'archiveAnnouncement'])->middleware('module.permission:announcements.archive')->name('admin.announcements.archive');
        Route::patch('/admin/announcements/{announcement}/restore', [AdminController::class, 'restoreAnnouncement'])->middleware('module.permission:announcements.archive')->name('admin.announcements.restore');
        Route::delete('/admin/announcements/{announcement}', [AdminController::class, 'destroyAnnouncement'])->middleware('module.permission:announcements.archive')->name('admin.announcements.destroy');
        Route::middleware('role:superadmin')->group(function () {
            Route::get('/admin/user-management', [AdminUserController::class, 'index'])->name('admin.user-management');
            Route::get('/admin/user-management/account-access', [AdminUserController::class, 'accountAccess'])->name('admin.user-management.account-access');
            Route::get('/admin/user-management/account-access/lookup', [AdminUserController::class, 'accountAccessLookup'])->name('admin.user-management.account-access.lookup');
            Route::get('/admin/user-management/admin-hub', [AdminUserController::class, 'adminHub'])->name('admin.user-management.admin-hub');
            Route::get('/admin/user-management/admin-hub/lookup', [AdminUserController::class, 'adminHubLookup'])->name('admin.user-management.admin-hub.lookup');
            Route::post('/admin/user-management/from-lookup', [AdminUserController::class, 'storeFromLookup'])->name('admin.user-management.store-from-lookup');
            Route::put('/admin/user-management/{user}', [AdminUserController::class, 'update'])->name('admin.user-management.update');
            Route::delete('/admin/user-management/{user}/account', [AdminUserController::class, 'deleteAccount'])->name('admin.user-management.delete-account');
            Route::delete('/admin/user-management/{user}', [AdminUserController::class, 'destroy'])->name('admin.user-management.destroy');
            Route::put('/admin/user-management/admin-hub/{admin}', [AdminUserController::class, 'updateAdminHub'])->name('admin.user-management.admin-hub.update');
            Route::delete('/admin/user-management/admin-hub/{admin}', [AdminUserController::class, 'destroyAdminHub'])->name('admin.user-management.admin-hub.destroy');
            Route::delete('/admin/user-management/admin-hub/{admin}/delete-record', [AdminUserController::class, 'deleteAdminHubRecord'])->name('admin.user-management.admin-hub.delete-record');
        });

        Route::middleware('role:superadmin')->group(function () {
            Route::get('/admin/developer-tools', [AdminController::class, 'developerTools'])->name('admin.developer-tools');
            Route::post('/admin/developer-tools/clinic-logo', [AdminController::class, 'updateClinicLogo'])->name('admin.developer-tools.clinic-logo.update');
            Route::get('/admin/developer-tools/test-accounts', [DeveloperTestAccountController::class, 'index'])->name('admin.developer-tools.test-accounts');
            Route::post('/admin/developer-tools/test-accounts', [DeveloperTestAccountController::class, 'store'])->middleware('throttle:5,1')->name('admin.developer-tools.test-accounts.store');
            Route::put('/admin/developer-tools/test-accounts/{userId}', [DeveloperTestAccountController::class, 'update'])->middleware('throttle:10,1')->name('admin.developer-tools.test-accounts.update');
            Route::delete('/admin/developer-tools/test-accounts/{userId}', [DeveloperTestAccountController::class, 'destroy'])->middleware('throttle:5,1')->name('admin.developer-tools.test-accounts.destroy');
            Route::get('/admin/api-testing', [AdminController::class, 'apiTesting'])->name('admin.api-testing');
            Route::get('/admin/emergency-accounts', [EmergencyAccountController::class, 'index'])->name('admin.emergency-accounts');
            Route::put('/admin/emergency-accounts/authenticator-name', [EmergencyAccountController::class, 'updateAuthenticatorName'])->middleware('throttle:10,1')->name('admin.emergency-accounts.authenticator-name');
            Route::post('/admin/emergency-accounts/otp', [EmergencyAccountController::class, 'sendOtp'])->middleware('throttle:3,1')->name('admin.emergency-accounts.otp');
            Route::post('/admin/emergency-accounts/otp/verify', [EmergencyAccountController::class, 'verifyAddOtp'])->middleware('throttle:8,1')->name('admin.emergency-accounts.otp.verify');
            Route::post('/admin/emergency-accounts', [EmergencyAccountController::class, 'store'])->middleware('throttle:5,1')->name('admin.emergency-accounts.store');
            Route::put('/admin/emergency-accounts/primary/password', [AdminController::class, 'resetPrimaryEmergencyPassword'])->middleware('throttle:5,1')->name('admin.emergency-accounts.primary.password');
            Route::delete('/admin/emergency-accounts/{account}', [EmergencyAccountController::class, 'destroy'])->middleware('throttle:5,1')->name('admin.emergency-accounts.destroy');
            Route::put('/admin/emergency-accounts/requests/{changeRequest}/approve', [EmergencyAccountController::class, 'approve'])->middleware('throttle:5,1')->name('admin.emergency-accounts.requests.approve');
            Route::put('/admin/emergency-accounts/requests/{changeRequest}/reject', [EmergencyAccountController::class, 'reject'])->middleware('throttle:5,1')->name('admin.emergency-accounts.requests.reject');
            Route::post('/admin/api-testing/sync-student-numbers', [AdminController::class, 'syncMissingStudentNumbers'])->name('admin.api-testing.sync-student-numbers');
            Route::get('/admin/api/health-monitor', [AdminController::class, 'apiHealthMonitor'])->name('admin.api.health-monitor');
            Route::get('/admin/api/error-logs', [AdminController::class, 'apiErrorLogs'])->name('admin.api.error-logs');
            Route::get('/admin/api/system-status', [AdminController::class, 'apiSystemStatus'])->name('admin.api.system-status');
            Route::post('/admin/emergency-credentials/otp/send', [AdminController::class, 'sendEmergencyPasswordResetOtp'])->middleware('throttle:3,1')->name('admin.emergency-credentials.otp.send');
            Route::post('/admin/emergency-credentials/otp/verify', [AdminController::class, 'verifyEmergencyPasswordResetOtp'])->middleware('throttle:8,1')->name('admin.emergency-credentials.otp.verify');
            Route::post('/admin/emergency-credentials/otp/cancel', [AdminController::class, 'cancelPrimaryEmergencyPasswordReset'])->middleware('throttle:20,1')->name('admin.emergency-credentials.otp.cancel');
            Route::put('/admin/emergency-credentials', [AdminController::class, 'updateEmergencyCredentials'])->name('admin.emergency-credentials.update');
            Route::put('/admin/maintenance-policy', [AdminController::class, 'updateMaintenancePolicy'])->name('admin.maintenance-policy.update');
            Route::get('/admin/integration-tokens', [AdminController::class, 'integrationTokens'])->name('admin.integration-tokens');
            Route::get('/admin/integration-tokens/docs', [AdminController::class, 'integrationTokensDocs'])->name('admin.integration-tokens.docs');
            Route::get('/admin/integration-tokens/activity', [AdminController::class, 'integrationTokensActivity'])->name('admin.integration-tokens.activity');
            Route::post('/admin/integration-tokens/generate', [AdminController::class, 'generateIntegrationToken'])->name('admin.integration-tokens.generate');
            Route::post('/admin/integration-tokens/revoke', [AdminController::class, 'revokeIntegrationToken'])->name('admin.integration-tokens.revoke');
            Route::post('/admin/integration-clients/store', [AdminController::class, 'createIntegrationClient'])->name('admin.integration-clients.store');
            Route::delete('/admin/integration-clients/{clientId}', [AdminController::class, 'deleteIntegrationClient'])->whereNumber('clientId')->name('admin.integration-clients.destroy');
        });
        Route::get('/admin/activity-logs', [AdminController::class, 'indexLogs'])
            ->middleware('role:superadmin')
            ->name('admin.logs');
    });

    // Super Admin-only routes
    Route::middleware('role:superadmin')->group(function () {
        Route::put('/admin/api-testing/database/{table}/{id}', [AdminController::class, 'updateApiTestingDatabaseRecord'])->name('admin.api-testing.database.update');
        Route::get('/admin/api-testing/database/users/{id}/health-profiles', [AdminController::class, 'apiTestingUserHealthProfiles'])->name('admin.api-testing.database.user.health-profiles');

        Route::get('/admin/student-assistants', [StudentAssistantController::class, 'index'])->name('admin.student-assistants.index');
        Route::post('/admin/student-assistants', [StudentAssistantController::class, 'store'])->name('admin.student-assistants.store');
        Route::put('/admin/student-assistants/{assistant}', [StudentAssistantController::class, 'update'])->name('admin.student-assistants.update');
        Route::delete('/admin/student-assistants/{assistant}', [StudentAssistantController::class, 'destroy'])->name('admin.student-assistants.destroy');
    });

    Route::get('/admin/settings/my-health-profile/health-form', [AppointmentController::class, 'showAdminEmployeeHealthForm'])
        ->middleware('role:superadmin,admin')
        ->name('admin.settings.health-profile.form');
    Route::post('/admin/settings/my-health-profile/health-form', [AppointmentController::class, 'storeAdminEmployeeHealthForm'])
        ->middleware('role:superadmin,admin')
        ->name('admin.settings.health-profile.form.store');
    Route::post('/admin/settings/my-health-profile/documents/{document}', [AdminController::class, 'uploadMyHealthProfileDocument'])
        ->middleware('role:superadmin,admin')
        ->name('admin.settings.health-profile.document.upload');
    Route::get('/admin/settings/my-health-profile/documents/{document}/download', [AdminController::class, 'downloadMyHealthProfileDocument'])
        ->middleware('role:superadmin,admin')
        ->name('admin.settings.health-profile.document.download');

    Route::get('/admin/settings/my-health-profile', [AdminController::class, 'myHealthProfile'])
        ->middleware('role:superadmin,admin')
        ->name('admin.settings.health-profile');

    Route::middleware('module.permission:settings.view')->group(function () {
        Route::get('/admin/settings', [AdminController::class, 'settings'])->name('admin.settings');
        Route::get('/admin/settings/personal-information', [AdminController::class, 'settingsPersonal'])->middleware('module.permission:settings.personal')->name('admin.settings.personal');
        Route::post('/admin/settings/personal-information/emergency-password/request', [EmergencyAccountController::class, 'requestPasswordChange'])->middleware(['module.permission:settings.personal', 'throttle:3,1'])->name('admin.emergency-password.request');
        Route::post('/admin/settings/personal-information/emergency-password/otp', [EmergencyAccountController::class, 'sendOwnOtp'])->middleware(['module.permission:settings.personal', 'throttle:3,1'])->name('admin.emergency-password.otp');
        Route::post('/admin/settings/personal-information/emergency-password/verify', [EmergencyAccountController::class, 'verifyOwnPasswordCode'])->middleware(['module.permission:settings.personal', 'throttle:8,1'])->name('admin.emergency-password.verify');
        Route::post('/admin/settings/personal-information/emergency-password/cancel', [EmergencyAccountController::class, 'cancelOwnPasswordChange'])->middleware(['module.permission:settings.personal', 'throttle:20,1'])->name('admin.emergency-password.cancel');
        Route::put('/admin/settings/personal-information/emergency-password', [EmergencyAccountController::class, 'updateOwnPassword'])->middleware(['module.permission:settings.personal', 'throttle:5,1'])->name('admin.emergency-password.update');
        Route::get('/admin/settings/clinic-information', [AdminController::class, 'settingsClinic'])->middleware('module.permission:settings.clinic')->name('admin.settings.clinic');
        Route::get('/admin/settings/system-preferences', [AdminController::class, 'settingsPreferences'])->middleware('module.permission:settings.preferences')->name('admin.settings.preferences');
        Route::post('/admin/settings/system-preferences/school-year-reminder', [AdminController::class, 'handleSchoolYearReminder'])
            ->middleware('module.permission:settings.preferences')
            ->name('admin.settings.school-year-reminder');
        Route::get('/admin/settings/medical-configuration', [AdminController::class, 'settingsMedicalConfiguration'])->middleware('module.permission:settings.medical')->name('admin.settings.medical');
        Route::get('/admin/settings/faqs', [AdminController::class, 'settingsFaqs'])->middleware('module.permission:settings.faqs')->name('admin.settings.faqs');
        Route::post('/admin/settings/faqs', [AdminController::class, 'storeFaq'])->middleware('module.permission:settings.faqs')->name('admin.settings.faqs.store');
        Route::post('/admin/settings/faqs/category/rename', [AdminController::class, 'renameFaqCategory'])->middleware('module.permission:settings.faqs')->name('admin.settings.faqs.category.rename');
        Route::put('/admin/settings/faqs/{faq}', [AdminController::class, 'updateFaq'])->middleware('module.permission:settings.faqs')->name('admin.settings.faqs.update');
        Route::delete('/admin/settings/faqs/{faq}', [AdminController::class, 'destroyFaq'])->middleware('module.permission:settings.faqs')->name('admin.settings.faqs.destroy');
        Route::put('/admin/settings/update', [AdminController::class, 'updateSettings'])->name('admin.settings.update');
        Route::put('/admin/profile/update', [AdminController::class, 'updateProfile'])->middleware('module.permission:settings.personal')->name('admin.profile.update');
    });

    Route::middleware('module.permission:inventory.add_stock')->group(function () {
        Route::post('/admin/inventory/{id}/restock', [AdminController::class, 'restockItem'])->name('admin.inventory.restock');
    });
    Route::middleware('module.permission:inventory.import')->group(function () {
        Route::get('/admin/inventory/import/drafts/{draft}', [AdminController::class, 'openInventoryImportDraft'])->whereUuid('draft')->name('admin.inventory.import.drafts.open');
        Route::post('/admin/inventory/import/analyze', [AdminController::class, 'analyzeInventoryImport'])->name('admin.inventory.import.analyze');
        Route::post('/admin/inventory/import/commit', [AdminController::class, 'commitInventoryImport'])->name('admin.inventory.import.commit');
        Route::post('/admin/inventory/import/pending', [AdminController::class, 'savePendingInventoryImport'])->name('admin.inventory.import.pending');
        Route::post('/admin/inventory/import/clear', [AdminController::class, 'clearInventoryImportPreview'])->name('admin.inventory.import.clear');
    });
    Route::post('/admin/inventory/units', [\App\Http\Controllers\InventoryUnitController::class, 'store'])
        ->middleware('module.permission:inventory.manage')
        ->name('admin.inventory.units.store');
    Route::post('/admin/inventory/medicine-types', [MedicineTypeController::class, 'storeForInventory'])
        ->middleware('module.permission:inventory.manage')
        ->name('admin.inventory.medicine-types.store');
    Route::middleware('module.permission:inventory.manage')->group(function () {
        Route::post('/admin/inventory/store', [AdminController::class, 'storeItem'])->name('admin.inventory.store');
        Route::put('/admin/inventory/{id}', [AdminController::class, 'updateItem'])->name('admin.inventory.update');
        Route::delete('/admin/inventory/{id}', [AdminController::class, 'deleteItem'])->name('admin.inventory.delete');
    });
    Route::post('/admin/inventory/{id}/issue', [AdminController::class, 'issueStock'])
        ->middleware('module.permission:inventory.issue_stock')
        ->name('admin.inventory.issue');

    Route::middleware('module.permission:settings.medical')->group(function () {
        Route::get('/admin/reports/manage-mar', [ReportsController::class, 'manageMar'])->name('admin.reports.manage-mar');
        Route::get('/admin/reports/manage-medicine-types', [MedicineTypeController::class, 'index'])->name('admin.reports.manage-medicine-types');
        Route::get('/admin/reports/manage-health-form-categories', [HealthFormCategoryController::class, 'index'])->name('admin.reports.manage-health-form-categories');
        Route::get('/admin/reports/manage-referral-services', [ClinicServiceOptionController::class, 'referrals'])->name('clinic-service-options.referrals');
        Route::get('/admin/reports/manage-other-services', [ClinicServiceOptionController::class, 'otherServices'])->name('clinic-service-options.other-services');
        Route::get('/admin/reports/manage-online-consultations', [ClinicServiceOptionController::class, 'onlineConsultations'])->name('clinic-service-options.online-consultations');
        Route::get('/admin/reports/manage-triage-survey', [TriageSurveyController::class, 'index'])->name('triage-survey.index');
        Route::post('/admin/clinic-service-options/{optionGroup}', [ClinicServiceOptionController::class, 'store'])
            ->where('optionGroup', 'referral|other_service|online_consultation')
            ->name('clinic-service-options.store');
        Route::put('/admin/clinic-service-options/{optionGroup}/{option}', [ClinicServiceOptionController::class, 'update'])
            ->where('optionGroup', 'referral|other_service|online_consultation')
            ->name('clinic-service-options.update');
        Route::delete('/admin/clinic-service-options/{optionGroup}/{option}', [ClinicServiceOptionController::class, 'destroy'])
            ->where('optionGroup', 'referral|other_service|online_consultation')
            ->name('clinic-service-options.destroy');
        Route::put('/admin/conditions/{id}', [ReportsController::class, 'update'])->name('conditions.update');
        Route::post('/admin/medical-conditions', [MedicalConditionController::class, 'store'])->name('conditions.store');
        Route::delete('/admin/medical-conditions/{id}', [MedicalConditionController::class, 'destroy'])->name('conditions.destroy');
        Route::post('/admin/mar-clearance-types', [MarClearanceTypeController::class, 'store'])->name('mar-clearance-types.store');
        Route::put('/admin/mar-report-display-names', [MarClearanceTypeController::class, 'reportNames'])->name('mar-clearance-types.report-names');
        Route::get('/admin/mar-clearance-types', [MarClearanceTypeController::class, 'index'])->name('mar-clearance-types.index');
        Route::put('/admin/mar-clearance-types/{marClearanceType}', [MarClearanceTypeController::class, 'update'])->name('mar-clearance-types.update');
        Route::delete('/admin/mar-clearance-types/{marClearanceType}', [MarClearanceTypeController::class, 'destroy'])->name('mar-clearance-types.destroy');
        Route::post('/admin/mar-clearance-types/{marClearanceType}/subcategories', [MarClearanceTypeController::class, 'storeSubcategory'])->name('mar-clearance-subcategories.store');
        Route::post('/admin/mar-clearance-types/{marClearanceType}/subcategories/consultation', [MarClearanceTypeController::class, 'storeConsultationSubcategory'])->name('mar-clearance-subcategories.consultation.store');
        Route::put('/admin/mar-clearance-subcategories/{marClearanceSubcategory}', [MarClearanceTypeController::class, 'updateSubcategory'])->name('mar-clearance-subcategories.update');
        Route::delete('/admin/mar-clearance-subcategories/{marClearanceSubcategory}', [MarClearanceTypeController::class, 'destroySubcategory'])->name('mar-clearance-subcategories.destroy');
        Route::post('/admin/medicine-types', [MedicineTypeController::class, 'store'])->name('medicine-types.store');
        Route::delete('/admin/medicine-types/{id}', [MedicineTypeController::class, 'destroy'])->name('medicine-types.destroy');
        Route::post('/admin/health-form-categories', [HealthFormCategoryController::class, 'store'])->name('health-form-categories.store');
        Route::put('/admin/health-form-categories/{id}', [HealthFormCategoryController::class, 'update'])->name('health-form-categories.update');
        Route::delete('/admin/health-form-categories/{id}', [HealthFormCategoryController::class, 'destroy'])->name('health-form-categories.destroy');
    });

    // Admin prefixed entry points (same modules, different UI context)
    Route::middleware(['role:admin', 'assistant.schedule'])->prefix('assistant')->name('assistant.')->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/appointments', [AdminController::class, 'appointments'])->middleware('module.permission:appointments.view')->name('appointments');
        Route::get('/appointments/{id}/{status}', [AdminController::class, 'updateStatus'])->middleware('module.permission:appointments.status')->name('appointments.status');
        Route::post('/appointments/{id}/reschedule', [AdminController::class, 'reschedule'])->middleware('module.permission:appointments.reschedule')->name('appointments.reschedule');
        Route::get('/inventory', [AdminController::class, 'inventory'])->middleware('module.permission:inventory.view')->name('inventory');

        Route::get('/walkin', [WalkInController::class, 'index'])->middleware('module.permission:walkin.view')->name('walkin.index');
        Route::get('/walkin/get-student', [WalkInController::class, 'getStudent'])->middleware('module.permission:walkin.scan_id|walkin.register_patient|walkin.encode_assessment|walkin.review_submission|walkin.reference_lookup|walkin.employee_lookup|walkin.edit_information')->name('walkin.getStudent');
        Route::get('/walkin/final-review-applicants', [WalkInController::class, 'finalReviewApplicants'])->middleware('module.permission:walkin.review_submission')->name('walkin.final-review-applicants');
        Route::get('/walkin/employee-drafts', [WalkInController::class, 'employeeDrafts'])->middleware('module.permission:walkin.employee_lookup')->name('walkin.employee-drafts');
        Route::get('/walkin/draft-photo/{employeeProfile}', [WalkInController::class, 'showEmployeeDraftPhoto'])->middleware('module.permission:walkin.employee_lookup')->name('walkin.draft-photo');
        Route::get('/walkin/student-draft-photo/{healthProfile}', [WalkInController::class, 'showStudentDraftPhoto'])->middleware('module.permission:walkin.employee_lookup')->name('walkin.student-draft-photo');
        Route::get('/walkin/consultation-drafts', [WalkInController::class, 'consultationDrafts'])->middleware('module.permission:walkin.scan_id')->name('walkin.consultation-drafts');
        Route::get('/walkin/consultation-candidates', [WalkInController::class, 'consultationCandidates'])->middleware('module.permission:walkin.scan_id')->name('walkin.consultation-candidates');
        Route::get('/walkin/consultation-photo/{source}/{profile}', [WalkInController::class, 'showConsultationCandidatePhoto'])->middleware(['module.permission:walkin.scan_id', 'signed'])->name('walkin.consultation-photo');
        Route::post('/walkin/verify-id-ai', [WalkInController::class, 'verifyStudentIdWithAi'])->middleware(['module.permission:walkin.scan_id', 'throttle:10,1'])->name('walkin.verify-id-ai');
        Route::post('/walkin/register', [WalkInController::class, 'registerStudent'])->middleware('module.permission:walkin.register_patient')->name('walkin.registerStudent');
        Route::get('/walkin/form/{student_id}', [WalkInController::class, 'showWalkinForm'])->middleware('module.permission:walkin.scan_id|walkin.register_patient|walkin.encode_assessment')->name('walkin.form');
        Route::get('/walkin/health-form/{healthProfile}', [WalkInController::class, 'showApplicantHealthForm'])->middleware('module.permission:walkin.encode_assessment|walkin.review_submission|walkin.edit_information')->name('walkin.healthForm');
        Route::get('/walkin/document/{healthProfile}/{document}', [WalkInController::class, 'showApplicantDocument'])->middleware('module.permission:walkin.encode_assessment|walkin.review_submission')->name('walkin.document');
        Route::get('/walkin/applicant-photo/{healthProfile}', [WalkInController::class, 'showApplicantPhoto'])->middleware('module.permission:walkin.reference_lookup|walkin.encode_assessment|walkin.review_submission')->name('walkin.applicant-photo');
        Route::get('/walkin/employee-health-form/{employeeProfile}', [WalkInController::class, 'showEmployeeHealthForm'])->middleware('module.permission:walkin.employee_view')->name('walkin.employeeHealthForm');
        Route::get('/walkin/employee-document/{employeeProfile}/{document}', [WalkInController::class, 'showEmployeeDocument'])->middleware('module.permission:walkin.employee_view')->name('walkin.employeeDocument');
        Route::get('/walkin/staff-health-form/{staffProfile}', [WalkInController::class, 'showStaffHealthForm'])->middleware('module.permission:walkin.employee_view')->name('walkin.staffHealthForm');
        Route::get('/walkin/staff-document/{staffProfile}/{document}', [WalkInController::class, 'showStaffDocument'])->middleware('module.permission:walkin.employee_view')->name('walkin.staffDocument');
        Route::post('/walkin/health-profile-information/{healthProfile}', [WalkInController::class, 'updateHealthProfileInformation'])->middleware('module.permission:walkin.encode_assessment|walkin.edit_information')->name('walkin.health-profile-information.update');
        Route::put('/walkin/employee-health-profile-information/{employeeProfile}', [AdminController::class, 'updateEmployeeMedicalInformation'])->middleware('module.permission:walkin.edit_information')->name('walkin.employee-health-profile-information.update');
        Route::post('/walkin/store', [WalkInController::class, 'store'])->middleware('module.permission:walkin.encode_assessment')->name('walkin.store');
        Route::post('/walkin/consultation-evaluation', [WalkInController::class, 'sendConsultationEvaluation'])->middleware('module.permission:walkin.encode_assessment')->name('walkin.consultation-evaluation');
        Route::post('/walkin/approval-evaluation', [WalkInController::class, 'sendApprovalEvaluation'])->middleware(['module.permission:walkin.final_review', 'role:superadmin'])->name('walkin.approval-evaluation');
        Route::post('/walkin/consultation-draft', [WalkInController::class, 'saveConsultationDraft'])->middleware('module.permission:walkin.encode_assessment')->name('walkin.consultation-draft');
        Route::post('/walkin/applicant-encoding', [WalkInController::class, 'saveApplicantEncoding'])->middleware('module.permission:walkin.encode_assessment')->name('walkin.applicant_encoding');
        Route::post('/walkin/student-assessment', [WalkInController::class, 'saveStudentAssessment'])->middleware('module.permission:walkin.encode_assessment|walkin.employee_lookup')->name('walkin.student_assessment');
        Route::post('/walkin/student-approval-evaluation', [WalkInController::class, 'sendStudentApprovalEvaluation'])->middleware('module.permission:walkin.encode_assessment|walkin.employee_lookup')->name('walkin.student-approval-evaluation');
        Route::post('/walkin/student-assessment-draft', [WalkInController::class, 'saveStudentAssessmentDraft'])->middleware('module.permission:walkin.employee_lookup')->name('walkin.student_assessment_draft');
        Route::post('/walkin/final-review/time-in', [WalkInController::class, 'markFinalReviewTimeIn'])->middleware(['module.permission:walkin.final_review|walkin.employee_lookup|walkin.review_submission', 'role:superadmin,admin'])->name('walkin.final_review.time_in');
        Route::post('/walkin/final-review/time-out', [WalkInController::class, 'markFinalReviewTimeOut'])->middleware(['module.permission:walkin.final_review', 'role:superadmin'])->name('walkin.final_review.time_out');
        Route::post('/walkin/approve-applicant', [WalkInController::class, 'approveApplicant'])->middleware(['module.permission:walkin.final_review', 'role:superadmin'])->name('walkin.approve_applicant');
        Route::post('/walkin/applicant-final-review-draft', [WalkInController::class, 'saveApplicantFinalReviewDraft'])->middleware(['module.permission:walkin.final_review', 'role:superadmin'])->name('walkin.applicant_final_review_draft');

        Route::get('/reports', [AdminController::class, 'reports'])->middleware('module.permission:reports.view')->name('reports');
        Route::get('/reports/digital-logbook', [ReportsController::class, 'digitalLogbook'])->middleware('module.permission:reports.digital_logbook|reports.health_forms')->name('reports.digital-logbook');
        Route::get('/reports/mar', [ReportsController::class, 'marReport'])->middleware('module.permission:reports.mar')->name('reports.mar');
        Route::get('/reports/inventory-summary', [AdminController::class, 'inventorySummary'])->middleware('module.permission:reports.inventory_summary')->name('reports.inventory-summary');
        Route::get('/reports/daily-treatment-record', [ReportsController::class, 'dailyTreatmentRecord'])->middleware('module.permission:reports.digital_logbook')->name('reports.daily-treatment-record');
        Route::get('/reports/appointment-statistics', [ReportsController::class, 'appointmentStatistics'])->middleware('module.permission:reports.appointment_statistics')->name('reports.appointment-statistics');
        Route::get('/reports/appointment-history', [ReportsController::class, 'appointmentHistory'])->middleware('module.permission:reports.appointment_statistics')->name('reports.appointment-history');
        Route::get('/reports/health-forms', [ReportsController::class, 'healthFormsReport'])->middleware('module.permission:reports.health_forms')->name('reports.health-forms');
        Route::get('/reports/health-forms/applicants-list', [ReportsController::class, 'healthFormsApplicantsList'])->middleware('module.permission:reports.health_forms')->name('reports.health-forms.applicants-list');
        Route::get('/reports/health-forms/export', [ReportsController::class, 'exportHealthForms'])
            ->middleware(['module.permission:reports.export_reports', 'superadmin.export', \App\Http\Middleware\TrackReportExportProgress::class])
            ->name('reports.health-forms.export');
        Route::middleware(['module.permission:reports.export_reports', 'superadmin.export', 'throttle:60,1,health-pdf'])->group(function () {
            Route::post('/reports/health-forms/pdf', [\App\Http\Controllers\HealthFormsPdfExportController::class, 'store'])->name('reports.health-forms.pdf.store');
            Route::get('/reports/health-forms/pdf/{exportId}', [\App\Http\Controllers\HealthFormsPdfExportController::class, 'status'])->whereUuid('exportId')->name('reports.health-forms.pdf.status');
            Route::get('/reports/health-forms/pdf/{exportId}/download', [\App\Http\Controllers\HealthFormsPdfExportController::class, 'download'])->whereUuid('exportId')->name('reports.health-forms.pdf.download');
        });
        Route::get('/reports/health-forms-logbook', [ReportsController::class, 'healthFormsLogbook'])->middleware('module.permission:reports.health_forms')->name('reports.health-forms-logbook');
        Route::get('/reports/health-forms-logbook/export', [ReportsController::class, 'exportHealthFormsLogbook'])
            ->middleware(['module.permission:reports.export_reports', 'superadmin.export', \App\Http\Middleware\TrackReportExportProgress::class])
            ->name('reports.health-forms-logbook.export');
        Route::get('/reports/evaluation-reports', [ReportsController::class, 'serviceEvaluationReport'])->middleware('module.permission:reports.service_evaluation')->name('reports.evaluation-reports');
        Route::middleware(['module.permission:reports.export_reports', 'superadmin.export'])->group(function () {
            Route::get('/reports/export-hub', [ReportsController::class, 'exportHub'])->name('reports.exportHub');
            Route::get('/reports/export-hub/mar', [ReportsController::class, 'exportReportsMar'])->name('reports.exportHub.mar');
            Route::get('/reports/export-hub/inventory', [ReportsController::class, 'exportReportsInventory'])->name('reports.exportHub.inventory');
            Route::get('/reports/export-hub/appointments', [ReportsController::class, 'exportReportsAppointments'])->name('reports.exportHub.appointments');
            Route::get('/reports/export-hub/audit-trail', [ReportsController::class, 'exportReportsAuditTrail'])->middleware('role:superadmin')->name('reports.exportHub.audit-trail');
            Route::get('/reports/export-hub/health-forms', [ReportsController::class, 'exportReportsHealthForms'])->name('reports.exportHub.health-forms');
            Route::get('/reports/print-reports', [ReportsController::class, 'printReport'])->middleware(\App\Http\Middleware\TrackReportExportProgress::class)->name('reports.print');
        });
        Route::get('/notifications/feed', [AdminController::class, 'notificationsFeed'])->name('notifications.feed');
        Route::post('/notifications/mark-all-read', [AdminController::class, 'markAllAdminNotificationsRead'])->name('notifications.read_all');
        Route::get('/developer-tools', [AdminController::class, 'developerTools'])->middleware('role:superadmin')->name('developer-tools');
        Route::get('/api-testing', [AdminController::class, 'apiTesting'])->middleware('role:superadmin')->name('api-testing');
    });
});

if (app()->environment('local')) {
    Route::get('/_evidence/err-01', function () {
        throw new \RuntimeException('ERR-01 controlled exception; this detail must remain server-side.');
    });

}
