<?php

namespace Tests\Feature;

use App\Models\HealthFormSubmission;
use App\Models\HealthProfile;
use App\Services\HealthProfileSnapshotService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CurrentPwdRequirementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]);
        config()->set('health_data_encryption.enabled', false);
        config()->set('health_files.write_disk', 'health_private');
        config()->set('health_files.legacy_fallback', false);
        DB::purge('sqlite');
        Schema::create('health_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('has_disability')->nullable();
            $table->string('pwd_id_proof')->nullable();
        });
        Storage::fake('health_private');
    }

    public function test_current_requirement_survives_approved_snapshot_projection(): void
    {
        $profile = (new HealthProfile())->forceFill([
            'has_disability' => 'Yes', 'pwd_id_proof' => null,
            'clearance_status' => 'Fully Cleared',
        ]);
        $current = $profile->only(['has_disability', 'pwd_id_proof']);
        $submission = (new HealthFormSubmission())->forceFill([
            'status' => 'approved', 'pdf_path' => 'approved/form.pdf',
            'profile_snapshot' => ['profile' => ['has_disability' => 'No', 'pwd_id_proof' => null]],
        ]);
        $originalSubmission = $submission->getAttributes();
        app(HealthProfileSnapshotService::class)->applySubmissionSnapshot($profile, $submission);

        $state = $this->renderPwdState($profile, $current);
        $this->assertSame(['pwd_id_proof'], $state['missing']);
        $this->assertNotContains('pwd_id_proof', $state['visible']);
        $this->assertSame('No', $profile->has_disability);
        $this->assertSame('Fully Cleared', $profile->clearance_status);
        $this->assertSame($originalSubmission, $submission->getAttributes());

        // A later request has the new upload even though the approved snapshot has none.
        Storage::disk('health_private')->put('proof/current.pdf', '%PDF-1.4 test proof');
        $current['pwd_id_proof'] = 'proof/current.pdf';
        $state = $this->renderPwdState($profile, $current);
        $this->assertSame([], $state['missing']);
        $this->assertContains('pwd_id_proof', $state['visible']);
        $this->assertNull($profile->pwd_id_proof);
        $this->assertSame($originalSubmission, $submission->getAttributes());
    }

    public function test_missing_file_is_required_and_hidden_even_if_a_path_was_saved(): void
    {
        $state = $this->renderPwdState(new HealthProfile(), [
            'has_disability' => 'Yes', 'pwd_id_proof' => 'proof/not-found.pdf',
        ]);
        $this->assertSame(['pwd_id_proof'], $state['missing']);
        $this->assertNotContains('pwd_id_proof', $state['visible']);
    }

    public function test_current_no_disability_does_not_require_proof_despite_old_snapshot(): void
    {
        $profile = (new HealthProfile())->forceFill(['has_disability' => 'Yes']);
        $state = $this->renderPwdState($profile, ['has_disability' => 'No', 'pwd_id_proof' => null]);
        $this->assertSame([], $state['missing']);
        $this->assertNotContains('pwd_id_proof', $state['visible']);
    }

    public function test_view_falls_back_to_current_profile_when_no_snapshot_context_is_supplied(): void
    {
        $profile = (new HealthProfile())->forceFill(['has_disability' => 'Yes']);
        $this->assertSame(['pwd_id_proof'], $this->renderPwdState($profile)['missing']);
    }

    public function test_controller_captures_current_fields_before_display_snapshot(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/AppointmentController.php'));
        $start = strpos($source, 'public function account(');
        $capture = strpos($source, '$currentPwdRequirement =', $start);
        $projection = strpos($source, '->applySubmissionSnapshot(', $start);
        $this->assertNotFalse($capture);
        $this->assertNotFalse($projection);
        $this->assertLessThan($projection, $capture);
        $this->assertStringContainsString("'currentPwdRequirement',", substr($source, $start, strpos($source, 'public function showStudentHealthRecordDocument', $start) - $start));
    }

    private function renderPwdState(HealthProfile $profile, ?array $current = null): array
    {
        $source = file_get_contents(resource_path('views/student/account.blade.php'));
        $php = $this->between($source, '$currentPwdRequirement =', '$resubmissionDocuments = $resubmissionDocuments');
        $php .= $this->between($source, '$hasStoredHealthRecordDocument =', '$clinicResubmissionUploadKeys =');
        $php .= $this->between($source, '$recordDocuments = [', '@endphp');
        $template = '@php ' . $php . ' @endphp @json(["missing" => $healthRecordMissingDocumentKeys->all(), "visible" => $visibleRecordDocuments->pluck("key")->values()->all()])';
        $data = [
            'healthProfileRecord' => $profile, 'healthFormSubmitted' => true,
            'usesEmployeeHealthForm' => false,
            'resubmissionDocumentLabels' => ['pwd_id_proof' => 'PWD ID Proof'],
            'healthRecordDocumentFields' => ['pwd_id_proof' => 'pwd_id_proof'],
        ];
        if ($current !== null) {
            $data['currentPwdRequirement'] = $current;
        }

        return json_decode(trim(Blade::render($template, $data)), true, 512, JSON_THROW_ON_ERROR);
    }

    private function between(string $source, string $start, string $end): string
    {
        $offset = strpos($source, $start);
        $this->assertNotFalse($offset);
        $endOffset = strpos($source, $end, $offset);
        $this->assertNotFalse($endOffset);

        return substr($source, $offset, $endOffset - $offset);
    }
}
