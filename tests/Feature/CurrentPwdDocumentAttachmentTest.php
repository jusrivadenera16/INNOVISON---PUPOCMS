<?php

namespace Tests\Feature;

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\WalkInController;
use App\Models\HealthFormSubmission;
use App\Models\HealthProfile;
use App\Models\User;
use App\Services\HealthProfileSnapshotService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CurrentPwdDocumentAttachmentTest extends TestCase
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
        foreach ([
            'users' => ['name', 'first_name', 'last_name', 'email', 'user_role', 'user_type', 'student_number'],
            'health_profiles' => ['user_id', 'has_disability', 'pwd_id_proof', 'clearance_status'],
            'health_form_submissions' => ['user_id', 'health_profile_id', 'status', 'profile_snapshot', 'pdf_path', 'submitted_at', 'approved_at', 'snapshot_captured_at'],
            'health_profile_correction_requests' => ['user_id', 'health_profile_id', 'type', 'status'],
            'activity_logs' => ['user_id', 'user_name', 'action', 'description', 'ip_address', 'user_agent'],
        ] as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($columns): void {
                $table->id();
                foreach ($columns as $column) $table->text($column)->nullable();
                $table->timestamps();
            });
        }
        Schema::create('admins', function (Blueprint $table): void {
            $table->id('admin_id');
            $table->unsignedBigInteger('user_id');
        });
        DB::table('users')->insert(['id' => 1, 'name' => 'Test Student', 'first_name' => 'Test', 'last_name' => 'Student',
            'email' => 'test@example.test', 'user_role' => 'Student', 'user_type' => 'Student', 'student_number' => '2026-00001-TG-1']);
        Auth::guard('student')->setUser(User::findOrFail(1));
        HealthProfile::create(['user_id' => 1, 'has_disability' => 'Yes', 'clearance_status' => 'Fully Cleared']);
        Storage::fake('health_private');
        Storage::disk('health_private')->put('approved/form.pdf', 'unchanged approved PDF');
    }

    public function test_upload_attaches_to_current_documents_without_rewriting_approved_data_or_old_versions(): void
    {
        $old = $this->approvedSubmission('2025-11-01');
        $current = $this->approvedSubmission('2026-11-01');
        $oldAttributes = $old->getAttributes();
        $expectedSnapshot = $current->profile_snapshot;
        $this->upload();
        $profile = HealthProfile::firstOrFail();
        $this->assertNotEmpty($profile->pwd_id_proof, session('error') ?? 'No proof saved');
        Storage::disk('health_private')->assertExists($profile->pwd_id_proof);
        $expectedSnapshot['profile']['pwd_id_proof'] = $profile->pwd_id_proof;
        $this->assertSame($expectedSnapshot, $current->fresh()->profile_snapshot);
        $this->assertSame('approved', $current->fresh()->status);
        $this->assertEquals($current->approved_at, $current->fresh()->approved_at);
        $this->assertEquals($current->snapshot_captured_at, $current->fresh()->snapshot_captured_at);
        $this->assertSame($oldAttributes, $old->fresh()->getAttributes());
        $this->assertSame('unchanged approved PDF', Storage::disk('health_private')->get('approved/form.pdf'));
        $this->assertSame('Fully Cleared', $profile->clearance_status);

        app(HealthProfileSnapshotService::class)->applySubmissionSnapshot($profile, $current->fresh());
        $html = view('admin.partials.current-pwd-document-card', ['profile' => $profile, 'documentRouteName' => 'walkin.document'])->render();
        $this->assertStringContainsString('PWD ID Proof (PDF)', $html);
        $this->assertStringContainsString(route('walkin.document', [$profile, 'pwd_id_proof']), $html);
        $response = app(WalkInController::class)->showApplicantDocument($profile, 'pwd_id_proof');
        ob_start();
        $response->sendContent();
        $contents = ob_get_clean();
        $this->assertStringContainsString('%PDF-1.4', $contents);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function test_pending_form_or_correction_prevents_attachment_to_the_approved_version(): void
    {
        $current = $this->approvedSubmission('2026-11-01');
        $original = $current->getAttributes();
        foreach (['requested', 'submitted', 'needs_correction', 'under_review'] as $status) {
            $id = DB::table('health_form_submissions')->insertGetId(['user_id' => 1, 'health_profile_id' => 1, 'status' => $status]);
            $this->upload();
            $this->assertSame($original, $current->fresh()->getAttributes(), $status);
            $html = view('admin.partials.current-pwd-document-card', [
                'profile' => HealthProfile::firstOrFail(), 'documentRouteName' => 'walkin.document',
                'currentHealthFormSubmission' => $current->fresh(), 'healthFormSubmissions' => HealthFormSubmission::all(),
            ])->render();
            $this->assertStringNotContainsString('PWD ID Proof (PDF)', $html);
            DB::table('health_form_submissions')->where('id', $id)->delete();
        }
        foreach (['pending', 'submitted', 'under_review'] as $status) {
            $id = DB::table('health_profile_correction_requests')->insertGetId([
                'user_id' => 1, 'health_profile_id' => 1, 'type' => 'file_correction', 'status' => $status,
            ]);
            $this->upload();
            $this->assertSame($original, $current->fresh()->getAttributes(), $status);
            $html = view('admin.partials.current-pwd-document-card', [
                'profile' => HealthProfile::firstOrFail(), 'documentRouteName' => 'walkin.document',
                'currentHealthFormSubmission' => $current->fresh(), 'activeFileCorrectionRequest' => (object) ['status' => $status],
            ])->render();
            $this->assertStringNotContainsString('PWD ID Proof (PDF)', $html);
            DB::table('health_profile_correction_requests')->where('id', $id)->delete();
        }
    }

    public function test_failed_attachment_rolls_back_profile_path_and_removes_the_new_file(): void
    {
        $current = $this->approvedSubmission('2026-11-01');
        $original = $current->getAttributes();
        $mock = \Mockery::mock(HealthProfileSnapshotService::class);
        $mock->shouldReceive('attachCurrentPwdProof')->once()->andThrow(new \RuntimeException('Synthetic write failure'));
        $this->app->instance(HealthProfileSnapshotService::class, $mock);
        $this->upload(false);
        $this->assertNull(HealthProfile::firstOrFail()->pwd_id_proof);
        $this->assertSame($original, $current->fresh()->getAttributes());
        $this->assertSame(['approved/form.pdf'], Storage::disk('health_private')->allFiles());
    }

    public function test_pending_upload_keeps_the_existing_approved_proof_and_its_download_link(): void
    {
        $current = $this->approvedSubmission('2026-11-01');
        $snapshot = $current->profile_snapshot;
        $snapshot['profile']['pwd_id_proof'] = 'approved/pwd.pdf';
        $current->forceFill(['profile_snapshot' => $snapshot])->save();
        Storage::disk('health_private')->put('approved/pwd.pdf', '%PDF-1.4 approved proof');
        DB::table('health_form_submissions')->insert(['user_id' => 1, 'health_profile_id' => 1, 'status' => 'requested']);
        $this->upload();
        $html = view('admin.partials.current-pwd-document-card', [
            'profile' => HealthProfile::firstOrFail(), 'documentRouteName' => 'walkin.document',
            'currentHealthFormSubmission' => $current->fresh(), 'healthFormSubmissions' => HealthFormSubmission::all(),
        ])->render();
        $this->assertStringContainsString(route('admin.health_form_submissions.document', [$current, 'pwd_id_proof']), $html);
        $this->assertStringNotContainsString(route('walkin.document', [1, 'pwd_id_proof']), $html);
        $response = app(AdminController::class)->showHealthFormSubmissionDocument($current->fresh(), 'pwd_id_proof');
        ob_start();
        $response->sendContent();
        $contents = ob_get_clean();
        $this->assertSame('%PDF-1.4 approved proof', $contents);
    }

    private function approvedSubmission(string $date): HealthFormSubmission
    {
        return HealthFormSubmission::create([
            'user_id' => 1, 'health_profile_id' => 1, 'status' => 'approved',
            'pdf_path' => 'approved/form.pdf', 'submitted_at' => $date, 'approved_at' => $date,
            'snapshot_captured_at' => $date,
            'profile_snapshot' => ['profile' => ['has_disability' => 'No', 'pwd_id_proof' => null, 'blood_type' => 'O+'],
                'review' => ['approved_by' => 'Test reviewer'], 'captured_at' => $date],
        ])->fresh();
    }

    private function upload(bool $expectSuccess = true): void
    {
        session()->forget(['success', 'error']);
        $request = Request::create('/student/account/health-record/documents', 'POST', [], [], [
            'pwd_id_proof' => UploadedFile::fake()->createWithContent('pwd-proof.pdf', "%PDF-1.4\nSynthetic PWD proof"),
        ]);
        app(AppointmentController::class)->uploadHealthRecordDocuments($request);
        if ($expectSuccess) $this->assertNotNull(session('success'), session('error') ?? 'Upload failed');
        else $this->assertNotNull(session('error'));
    }
}
