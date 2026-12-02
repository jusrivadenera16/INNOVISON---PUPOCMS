<?php

namespace Tests\Feature;

use App\Http\Controllers\AppointmentController;
use App\Models\ActivityLog;
use App\Models\EmployeeHealthProfile;
use App\Models\HealthFormSubmission;
use App\Models\HealthProfile;
use App\Models\HealthProfileCorrectionRequest;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentOnlyCorrectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        config()->set('health_data_encryption.enabled', false);
        config()->set('health_files.write_disk', 'health_private');
        config()->set('health_files.encryption_enabled', false);
        config()->set('health_files.legacy_fallback', false);
        DB::purge('sqlite');
        foreach ([User::class, HealthProfile::class, EmployeeHealthProfile::class, HealthFormSubmission::class,
            HealthProfileCorrectionRequest::class, ActivityLog::class] as $class) {
            $model = new $class();
            Schema::create($model->getTable(), function (Blueprint $table) use ($model): void {
                $table->id();
                foreach (array_diff(array_unique($model->getFillable()), ['id', 'created_at', 'updated_at']) as $column) {
                    $table->text($column)->nullable();
                }
                $table->timestamps();
                if ($model instanceof EmployeeHealthProfile) $table->softDeletes();
            });
        }
        Schema::create('admins', function (Blueprint $table): void {
            $table->id('admin_id');
            $table->unsignedBigInteger('user_id');
        });
        Schema::create('admin_hub', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
        });
        DB::table('users')->insert(['id' => 1, 'name' => 'Synthetic Student', 'first_name' => 'Synthetic', 'last_name' => 'Student',
            'email' => 'synthetic@example.test', 'user_role' => 'Student', 'user_type' => 'Student', 'student_number' => '2026-00001-TG-1']);
        Auth::setUser(User::findOrFail(1));
        Storage::fake('health_private');
        Storage::disk('health_private')->put('approved/form.pdf', 'original signed PDF');
    }

    public function test_student_file_correction_updates_current_documents_without_a_new_ojt_version_or_pdf(): void
    {
        $profile = $this->profile();
        $approved = $this->submission($profile);
        $original = $approved->fresh()->attributesToArray();
        $request = $this->correction($profile);
        $this->upload();
        $profile->refresh();
        $approved->refresh();
        $request->refresh();
        $this->assertSame(1, HealthFormSubmission::count());
        $this->assertSame('Student', $approved->category);
        $this->assertSame('approved', $approved->status);
        $this->assertSame('approved/form.pdf', $approved->pdf_path);
        $this->assertEquals($original['approved_at'], $approved->attributesToArray()['approved_at']);
        $this->assertSame('O+', $approved->snapshotProfile()['blood_type']);
        $this->assertSame($profile->pwd_id_proof, $approved->snapshotProfile()['pwd_id_proof']);
        $this->assertSame((int) $approved->id, (int) $request->health_form_submission_id);
        $this->assertSame('submitted', $request->status);
        $this->assertNotNull($request->submitted_at);
        $this->assertSame($profile->pwd_id_proof, $request->metadata['uploaded_documents']['pwd_id_proof']);
        $html = view('admin.partials.current-pwd-document-card', [
            'profile' => $profile, 'documentRouteName' => 'walkin.document',
            'currentHealthFormSubmission' => $approved, 'activeFileCorrectionRequest' => $request,
        ])->render();
        $this->assertStringContainsString('PWD ID Proof (PDF)', $html);
        $this->assertOriginalPdfAndNoGeneratedFiles($profile->pwd_id_proof);
    }

    public function test_file_correction_does_not_use_or_change_an_unrelated_pending_ojt_form(): void
    {
        $profile = $this->profile();
        $approved = $this->submission($profile);
        $pending = HealthFormSubmission::create([
            'user_id' => 1, 'health_profile_id' => $profile->id, 'status' => 'submitted',
            'category' => 'On the Job Training', 'submitted_at' => now(), 'pdf_path' => 'pending/ojt.pdf',
            'profile_snapshot' => ['profile' => ['blood_type' => 'O+', 'pwd_id_proof' => 'pending/old-pwd.pdf']],
        ])->fresh();
        $original = $pending->getAttributes();
        $this->correction($profile);
        $this->upload();
        $this->assertSame(2, HealthFormSubmission::count());
        $this->assertSame($original, $pending->fresh()->getAttributes());
        $this->assertSame(HealthProfile::first()->pwd_id_proof, $approved->fresh()->snapshotProfile()['pwd_id_proof']);
    }

    public function test_legacy_document_upload_without_a_saved_form_does_not_create_one(): void
    {
        $profile = $this->profile();
        $request = $this->correction($profile);
        $this->upload();
        $this->assertSame(0, HealthFormSubmission::count());
        $this->assertSame('submitted', $request->fresh()->status);
        $this->assertNull($request->fresh()->health_form_submission_id);
        $this->assertOriginalPdfAndNoGeneratedFiles($profile->fresh()->pwd_id_proof);
    }

    public function test_employee_file_correction_does_not_generate_a_pdf_or_new_form(): void
    {
        DB::table('users')->where('id', 1)->update(['user_type' => 'faculty', 'user_role' => 'Admin', 'student_number' => null]);
        Auth::setUser(User::findOrFail(1));
        $profile = $this->profile(true);
        $approved = $this->submission($profile);
        $this->correction($profile);
        $this->upload();
        $this->assertSame(1, HealthFormSubmission::count());
        $this->assertSame('approved/form.pdf', $approved->fresh()->pdf_path);
        $this->assertSame($profile->fresh()->pwd_id_proof, $approved->fresh()->snapshotProfile()['pwd_id_proof']);
        $this->assertOriginalPdfAndNoGeneratedFiles($profile->fresh()->pwd_id_proof);
    }

    public function test_explicit_pending_form_target_is_updated_in_place_without_changing_approved_history(): void
    {
        $profile = $this->profile();
        $approved = $this->submission($profile)->fresh();
        $original = $approved->getAttributes();
        $pending = HealthFormSubmission::create([
            'user_id' => 1, 'health_profile_id' => $profile->id, 'status' => 'submitted',
            'category' => 'On the Job Training', 'submitted_at' => now(), 'pdf_path' => 'pending/ojt.pdf',
            'profile_snapshot' => ['profile' => ['pwd_id_proof' => null]],
        ]);
        $request = $this->correction($profile);
        $request->forceFill(['health_form_submission_id' => $pending->id])->save();
        $this->upload();
        $this->assertSame(2, HealthFormSubmission::count());
        $this->assertSame($original, $approved->fresh()->getAttributes());
        $this->assertSame('pending/ojt.pdf', $pending->fresh()->pdf_path);
        $this->assertNotEmpty($pending->fresh()->snapshotProfile()['pwd_id_proof']);
    }

    public function test_medical_certificate_replacement_changes_only_the_requested_file_reference(): void
    {
        $profile = $this->profile();
        $profile->forceFill(['resubmission_required_documents' => ['medical_certificate']])->save();
        $approved = $this->submission($profile);
        $correction = $this->correction($profile);
        $correction->forceFill(['required_documents' => ['medical_certificate']])->save();
        $expected = $approved->profile_snapshot;
        $this->upload('medical_certificate');
        $expected['profile']['medical_certificate'] = $profile->fresh()->medical_certificate;
        $this->assertSame($expected, $approved->fresh()->profile_snapshot);
        $this->assertSame(1, HealthFormSubmission::count());
        $this->assertOriginalPdfAndNoGeneratedFiles($profile->fresh()->medical_certificate);
    }

    public function test_employee_xray_updates_the_existing_employee_field_without_a_new_version(): void
    {
        DB::table('users')->where('id', 1)->update(['user_type' => 'faculty', 'user_role' => 'Admin', 'student_number' => null]);
        Auth::setUser(User::findOrFail(1));
        $profile = $this->profile(true);
        $profile->forceFill(['resubmission_required_fields' => ['chest_xray_result']])->save();
        $approved = $this->submission($profile);
        $correction = $this->correction($profile);
        $correction->forceFill(['required_documents' => ['chest_xray_result']])->save();
        $this->upload('chest_xray_result');
        $this->assertSame(1, HealthFormSubmission::count());
        $this->assertSame($profile->fresh()->chest_xray_document, $approved->fresh()->snapshotProfile()['chest_xray_document']);
        $this->assertOriginalPdfAndNoGeneratedFiles($profile->fresh()->chest_xray_document);
    }

    public function test_correction_cannot_update_a_form_belonging_to_another_profile(): void
    {
        $profile = $this->profile();
        $foreign = HealthFormSubmission::create(['user_id' => 2, 'health_profile_id' => 999,
            'status' => 'approved', 'approved_at' => now(), 'profile_snapshot' => ['profile' => ['pwd_id_proof' => null]]])->fresh();
        $original = $foreign->getAttributes();
        $correction = $this->correction($profile);
        $correction->forceFill(['health_form_submission_id' => $foreign->id])->save();
        $request = Request::create('/student/health-record/resubmit', 'POST', [], [], [
            'pwd_id_proof' => UploadedFile::fake()->createWithContent('pwd-proof.pdf', "%PDF-1.4\nSynthetic proof"),
        ]);
        session()->forget(['success', 'error']);
        app(AppointmentController::class)->resubmitHealthRecordRequirements($request);
        $this->assertNotNull(session('error'));
        $this->assertSame($original, HealthFormSubmission::withoutGlobalScopes()->findOrFail($foreign->id)->getAttributes());
        $this->assertNull($profile->fresh()->pwd_id_proof);
        $this->assertSame('pending', $correction->fresh()->status);
        $this->assertSame(['approved/form.pdf'], Storage::disk('health_private')->allFiles());
    }

    private function profile(bool $employee = false): HealthProfile|EmployeeHealthProfile
    {
        $class = $employee ? EmployeeHealthProfile::class : HealthProfile::class;
        return $class::create([
            'user_id' => 1, 'clearance_status' => $employee ? 'Approved' : 'Fully Cleared',
            'health_form_category' => 'On the Job Training', 'verified_at' => now()->subDay(), 'documents_valid' => true,
            'pending_reason' => 'Please upload PWD proof.', 'resubmission_requested_at' => now(),
            $employee ? 'resubmission_required_fields' : 'resubmission_required_documents' => ['pwd_id_proof'],
        ]);
    }

    private function submission(HealthProfile|EmployeeHealthProfile $profile): HealthFormSubmission
    {
        return HealthFormSubmission::create([
            'user_id' => 1, $profile instanceof EmployeeHealthProfile ? 'employee_health_profile_id' : 'health_profile_id' => $profile->id,
            'category' => 'Student', 'status' => 'approved', 'submitted_at' => now()->subDays(2), 'approved_at' => now()->subDay(),
            'pdf_path' => 'approved/form.pdf', 'profile_snapshot' => ['profile' => ['blood_type' => 'O+', 'pwd_id_proof' => null]],
        ]);
    }

    private function correction(HealthProfile|EmployeeHealthProfile $profile): HealthProfileCorrectionRequest
    {
        return HealthProfileCorrectionRequest::create([
            'user_id' => 1, $profile instanceof EmployeeHealthProfile ? 'employee_health_profile_id' : 'health_profile_id' => $profile->id,
            'type' => 'file_correction', 'status' => 'pending', 'required_documents' => ['pwd_id_proof'],
            'requested_at' => now(), 'metadata' => ['was_already_issued' => true],
        ]);
    }

    private function upload(string $document = 'pwd_id_proof'): void
    {
        $request = Request::create('/student/health-record/resubmit', 'POST', [], [], [
            $document => UploadedFile::fake()->createWithContent('document.pdf', "%PDF-1.4\nSynthetic replacement proof"),
        ]);
        session()->forget(['success', 'error']);
        app(AppointmentController::class)->resubmitHealthRecordRequirements($request);
        $this->assertNotNull(session('success'), session('error') ?? 'No successful upload response');
    }

    private function assertOriginalPdfAndNoGeneratedFiles(string $proof): void
    {
        $this->assertSame('original signed PDF', Storage::disk('health_private')->get('approved/form.pdf'));
        $this->assertEqualsCanonicalizing(['approved/form.pdf', $proof], Storage::disk('health_private')->allFiles());
    }
}
