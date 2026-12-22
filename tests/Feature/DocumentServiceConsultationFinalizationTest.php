<?php

namespace Tests\Feature;

use App\Http\Controllers\WalkInController;
use App\Models\User;
use App\Services\ClinicWorkflowService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class DocumentServiceConsultationFinalizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('mar_clearance_types', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('allow_direct_use')->default(false);
            $table->softDeletes();
        });
        Schema::create('mar_clearance_subcategories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mar_clearance_type_id');
            $table->string('code');
            $table->string('name');
            $table->softDeletes();
        });
        Schema::create('mar_clearance_subcategory_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mar_clearance_subcategory_id');
            $table->string('source');
        });
        Schema::create('mar_clearance_type_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mar_clearance_type_id');
            $table->string('source');
        });
        Schema::create('clinic_service_options', function (Blueprint $table) {
            $table->id();
            $table->string('option_group');
            $table->string('code');
            $table->boolean('is_active')->default(true);
        });

        $workflow = Mockery::mock(ClinicWorkflowService::class);
        $workflow->shouldReceive('doctorIsAvailable')->andReturn(true);
        $this->app->instance(ClinicWorkflowService::class, $workflow);
    }

    public function test_document_service_does_not_require_hidden_clinical_fields(): void
    {
        $typeId = DB::table('mar_clearance_types')->insertGetId([
            'code' => 'excused_letter_mc',
            'name' => 'Excused Letter / MC',
        ]);
        $subcategoryId = DB::table('mar_clearance_subcategories')->insertGetId([
            'mar_clearance_type_id' => $typeId,
            'code' => 'el_mc_validation',
            'name' => 'EL and MC validation',
        ]);
        DB::table('mar_clearance_subcategory_sources')->insert([
            'mar_clearance_subcategory_id' => $subcategoryId,
            'source' => 'consultation',
        ]);

        $request = Request::create('/admin/walkin/store', 'POST', [
            'service' => 'Clinic Document Services',
            'remarks' => 'Document validation completed.',
            'certificate_type' => 'el_mc_validation',
            'condition_id' => '99',
            'covid_status' => 'Yes',
            'item_id' => ['1'],
            'issued_quantity' => ['2'],
        ]);

        try {
            app(WalkInController::class)->store($request);
            $this->fail('The missing patient identifier should fail validation.');
        } catch (ValidationException $exception) {
            $this->assertSame(['student_number'], array_keys($exception->errors()));
            foreach (['condition_id', 'covid_status', 'item_id', 'issued_quantity'] as $field) {
                $this->assertEmpty($request->input($field));
            }
        }
    }

    public function test_doctor_out_override_only_allows_consultation_finalization(): void
    {
        $workflow = Mockery::mock(ClinicWorkflowService::class);
        $workflow->shouldReceive('doctorIsAvailable')->andReturn(false);
        $workflow->shouldReceive('activeClosure')->andReturn(null);
        $this->app->instance(ClinicWorkflowService::class, $workflow);

        $staff = new User(['user_role' => User::ROLE_ADMIN]);
        auth()->setUser($staff);

        foreach (['walkin', 'online'] as $source) {
            $request = Request::create('/admin/walkin/store', 'POST', [
                'source' => $source,
                'service' => 'General Consultation',
                'remarks' => 'Clinical assessment.',
            ]);

            $staff->allow_consultation_without_doctor = false;
            $blocked = app(WalkInController::class)->store($request);
            $this->assertTrue($blocked->isRedirection());

            $staff->allow_consultation_without_doctor = true;
            try {
                app(WalkInController::class)->store($request);
                $this->fail('The missing patient identifier should fail validation.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('student_number', $exception->errors());
            }
        }

        foreach (['Clinic Document Services', 'General Consultation'] as $service) {
            $documentRequest = Request::create('/admin/walkin/store', 'POST', [
                'service' => $service,
                'certificate_type' => 'none',
                'remarks' => 'Document service assessment.',
            ]);
            try {
                app(WalkInController::class)->store($documentRequest);
                $this->fail('The missing patient identifier should fail validation.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('student_number', $exception->errors());
            }
        }
    }

    public function test_clinical_consultation_requires_classification_but_not_vitals(): void
    {
        $request = Request::create('/admin/walkin/store', 'POST', [
            'service' => 'General Consultation',
            'remarks' => 'Clinical assessment.',
            'certificate_type' => 'none',
        ]);

        try {
            app(WalkInController::class)->store($request);
            $this->fail('Required clinical fields should fail validation.');
        } catch (ValidationException $exception) {
            foreach (['condition_id', 'covid_status'] as $field) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
            foreach (['height', 'weight', 'temp', 'bp', 'pulse_rate', 'respiratory_rate'] as $field) {
                $this->assertArrayNotHasKey($field, $exception->errors());
            }
        }
    }

    public function test_all_services_accept_missing_blank_or_partial_measurements(): void
    {
        foreach (['General Consultation', 'BP Monitoring', 'Wound Care', 'Clinic Document Services'] as $service) {
            foreach ([[], ['height' => '', 'weight' => ' ', 'temp' => '', 'bp' => '', 'pulse_rate' => '', 'respiratory_rate' => ''], ['temp' => '36.5'], ['height' => '5.6', 'weight' => '143', 'temp' => '36.5', 'bp' => '120/80', 'pulse_rate' => '72', 'respiratory_rate' => '18']] as $vitals) {
                $request = Request::create('/admin/walkin/store', 'POST', $vitals + [
                    'service' => $service, 'remarks' => 'Test assessment.', 'covid_status' => 'No',
                ]);
                try {
                    app(WalkInController::class)->store($request);
                    $this->fail('The missing patient identifier should stop this validation-only test.');
                } catch (ValidationException $exception) {
                    $this->assertSame($service === 'Clinic Document Services' ? ['student_number'] : ['student_number', 'condition_id'], array_keys($exception->errors()));
                    foreach (['height', 'weight', 'temp', 'bp', 'pulse_rate', 'respiratory_rate'] as $field) {
                        if (!isset($vitals[$field]) || trim($vitals[$field]) === '' || $service === 'Clinic Document Services') {
                            $this->assertNull($request->input($field));
                        } else {
                            $this->assertSame($vitals[$field], $request->input($field));
                        }
                    }
                }
            }
        }
    }

    public function test_provided_invalid_measurements_are_still_rejected(): void
    {
        foreach (['height' => '0', 'weight' => '1101', 'temp' => '99', 'bp' => 'invalid', 'pulse_rate' => '72.5', 'respiratory_rate' => '121'] as $field => $value) {
            $request = Request::create('/admin/walkin/store', 'POST', [
                'service' => 'General Consultation', 'remarks' => 'Test assessment.',
                'covid_status' => 'No', $field => $value,
            ]);
            try {
                app(WalkInController::class)->store($request);
                $this->fail('Invalid measurements must fail validation.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
        }
    }

    public function test_consultation_accepts_feet_inches_and_normalizes_before_numeric_validation(): void
    {
        $request = Request::create('/admin/walkin/store', 'POST', [
            'service' => 'General Consultation', 'remarks' => 'Test assessment.',
            'covid_status' => 'No', 'height' => "5'5",
        ]);
        try {
            app(WalkInController::class)->store($request);
            $this->fail('The missing patient identifier should stop this validation-only test.');
        } catch (ValidationException $exception) {
            $this->assertSame(['student_number', 'condition_id'], array_keys($exception->errors()));
            $this->assertSame('5.42', $request->input('height'));
        }
    }

    public function test_document_service_schema_accepts_null_clinical_fields(): void
    {
        Schema::create('consultations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('medical_condition_id');
            $table->decimal('temperature', 4, 2);
            $table->string('blood_pressure', 20);
            $table->unsignedInteger('pulse_rate');
            $table->unsignedInteger('respiratory_rate');
        });

        $migration = require database_path('migrations/2026_12_02_000000_allow_document_service_consultations_without_clinical_fields.php');
        $migration->up();

        DB::table('consultations')->insert([
            'medical_condition_id' => null,
            'temperature' => null,
            'blood_pressure' => null,
            'pulse_rate' => null,
            'respiratory_rate' => null,
        ]);

        $this->assertDatabaseCount('consultations', 1);
    }
}
