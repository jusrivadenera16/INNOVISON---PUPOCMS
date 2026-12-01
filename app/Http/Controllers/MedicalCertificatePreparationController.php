<?php

namespace App\Http\Controllers;

use App\Models\{HealthFormSubmission, HealthProfile, User};
use App\Services\{HealthFileStorage, MedicalClearancePurposeCatalog, MedicalClearanceService, ModulePermissionService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Draft preparation only. This controller deliberately has no approval or issuance action. */
class MedicalCertificatePreparationController extends Controller
{
    private function authorizePreparer(Request $request): void
    {
        $permissions = app(ModulePermissionService::class);
        foreach (['walkin.view', 'walkin.employee_view', 'walkin.employee_lookup', 'walkin.prepare_medical_certificate'] as $permission) {
            abort_unless($permissions->can($request->user(), $permission), 403);
        }
    }

    public function index(Request $request, string $type, int $profile, MedicalClearanceService $service)
    {
        $this->authorizePreparer($request);
        $response = app(MedicalClearanceController::class)->index($request, $type, $profile, $service);
        $data = $response->getData(true);
        $data['can_issue'] = false;
        $data['can_manage_configuration'] = false;
        $data['can_start_review'] = (bool) $service->approvedSubmission($service->profile($type, $profile));
        $data['start_review_url'] = route('admin.medical_certificate_preparations.start', [$type, $profile]);
        $data['documents'] = [];
        return $response->setData($data);
    }

    public function start(Request $request, string $type, int $profile, MedicalClearanceService $service)
    {
        $this->authorizePreparer($request);
        $input = $request->validate(['clearance_purpose' => ['required', 'string', 'max:180']]);
        return DB::transaction(function () use ($request, $type, $profile, $service, $input) {
            $record = $service->profile($type, $profile);
            User::whereKey($record->user_id)->lockForUpdate()->firstOrFail();
            $record = $service->profile($type, $profile, true);
            abort_unless($service->approvedSubmission($record), 422, 'Only an active approved record without a pending request can start a certificate request.');
            $choice = app(MedicalClearancePurposeCatalog::class)->resolve($type, $record, $input['clearance_purpose']);
            abort_unless($choice, 422, 'Select a configured certificate type for this patient.');
            // Do not accept generic renewal, status, signing, or approval inputs from this endpoint.
            $request->replace(['clearance_purpose' => $choice['value'], 'category' => $choice['category'],
                'clinic_action' => 'start', 'review_after_start' => true]);
            $controller = app(AdminController::class);
            return $type === 'student'
                ? $controller->requestNewHealthForm($request, $profile)
                : $controller->requestNewEmployeeHealthForm($request, $record);
        });
    }

    private function pendingSubmission(string $type, $record, bool $lock = false): HealthFormSubmission
    {
        abort_if($record->clearance_revoked_at || in_array(strtolower((string) $record->pullout_status),
            ['pending', 'pulled_out', 'withdrawn', 'active'], true), 422, 'This record is not available for certificate preparation.');
        $key = $type === 'student' ? 'health_profile_id' : 'employee_health_profile_id';
        $submission = HealthFormSubmission::where($key, $record->id)->where('user_id', $record->user_id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->latest('id')->first();
        abort_unless($submission && $submission->submitted_at && !$submission->approved_at
            && in_array($submission->status, ['submitted', 'under_review'], true)
            && data_get($submission->profile_snapshot, 'medical_certificate_request.purpose'),
            422, 'No submitted medical certificate request is awaiting preparation.');
        return $submission;
    }

    public function reviewOptions(Request $request, string $type, int $profile, MedicalClearanceService $service)
    {
        $this->authorizePreparer($request);
        $submission = $this->pendingSubmission($type, $service->profile($type, $profile));
        $response = app(MedicalClearanceController::class)->reviewOptions($type, $profile, $service);
        return $response->setData(array_merge($response->getData(true), [
            'preparation_only' => true, 'submission_id' => $submission->id,
            'draft_url' => route('admin.medical_certificate_preparations.draft', [$type, $profile]),
        ]));
    }

    public function saveDraft(Request $request, string $type, int $profile, MedicalClearanceService $service)
    {
        $this->authorizePreparer($request);
        $request->validate(['certificate_preparation_submission_id' => ['required', 'integer', 'min:1'],
            'medical_clearance.request_key' => ['nullable', 'uuid']]);
        $fields = [
            'height', 'weight', 'blood_pressure', 'pulse_rate', 'respiratory_rate', 'temperature',
            'applicant_covid_positive', 'covid_positive_date', 'applicant_findings_status', 'medical_condition', 'condition_remarks',
            'normal_remarks', 'med_assessment_remarks', 'encode_remarks', 'referral_to', 'referral_notes',
            'other_pending_reason', 'has_medical_condition', 'referral_required', 'incomplete_requirements',
            'needs_physician_evaluation', 'needs_further_evaluation', 'needs_health_form_correction', 'other_pending_reason_selected',
            'employee_exam_distress', 'employee_exam_height', 'employee_exam_weight', 'employee_exam_bmi',
            'employee_exam_bp', 'employee_exam_hr', 'employee_exam_rr', 'employee_exam_temperature',
            'employee_exam_chest_lungs', 'employee_exam_chest_xray', 'employee_exam_heart_murmur',
            'employee_exam_heart_rhythm', 'employee_exam_last_menstruation', 'employee_exam_vertebral_column',
            'employee_exam_scars', 'employee_exam_working_impression', 'employee_exam_fit', 'employee_exam_fit_other',
            'employee_exam_for_work_up', 'employee_exam_referred_to_others', 'employee_exam_follow_up_on',
        ];
        $rules = [];
        foreach ($fields as $field) {
            $rules[$field] = ['nullable', function ($attribute, $value, $fail) {
                if (!is_scalar($value) || mb_strlen((string) $value) > 4000) $fail('Invalid assessment draft value.');
            }];
        }
        foreach (['head', 'eyes', 'ears', 'throat', 'breast', 'abdomen', 'extremities', 'skin', 'referred_to'] as $field) {
            $rules['employee_exam_' . $field] = ['sometimes', 'array', 'max:20'];
            $rules['employee_exam_' . $field . '.*'] = ['string', 'max:120'];
        }
        $draft = $request->validate($rules);
        DB::transaction(function () use ($request, $type, $profile, $service, $draft) {
            $record = $service->profile($type, $profile);
            User::whereKey($record->user_id)->lockForUpdate()->firstOrFail();
            $record = $service->profile($type, $profile, true);
            $submission = $this->pendingSubmission($type, $record, true);
            abort_unless((int) $request->input('certificate_preparation_submission_id') === $submission->id,
                409, 'The certificate request changed. Reopen the record before saving.');
            $draft['certificate_preparation_submission_id'] = $submission->id;
            $draft['lookup_scope'] = $type === 'student' ? 'student_local' : 'employee_local';
            $draft['medical_clearance'] = ['request_key' => $request->input('medical_clearance.request_key'),
                'certificate_preparation_submission_id' => $submission->id,
                'issue_medical_clearance' => null,
                'purpose' => data_get($submission->profile_snapshot, 'medical_certificate_request.purpose'), 'other_purpose' => ''];
            $column = $record instanceof HealthProfile ? 'final_review_draft_data' : 'draft_data';
            // Only the unfinished JSON draft changes. Approval, issued files and Pending Approval stay untouched.
            $record->{$column} = $draft;
            $record->save();
        });
        return response()->json(['success' => true, 'message' => 'Medical certificate assessment draft saved. Awaiting Super Admin approval.',
            'saved_at' => now()->toIso8601String()])->withHeaders(HealthFileStorage::NO_STORE_HEADERS);
    }
}
