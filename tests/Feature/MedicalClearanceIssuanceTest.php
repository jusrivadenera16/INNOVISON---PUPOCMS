<?php

namespace Tests\Feature;

use App\Http\Controllers\MedicalClearanceController;
use App\Models\{EmployeeHealthProfile, HealthFormCategory, HealthFormSubmission, HealthProfile, IssuedMedicalClearance, User, MarClearanceType, MarClearanceSubcategory, MarClearanceSourceMapping, MarClearanceIssuance};
use App\Services\{HealthFileEncryption, MedicalClearanceService};
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MedicalClearanceIssuanceTest extends TestCase
{
    private function certificatePreparer(): User
    {
        return new User(['user_role' => User::ROLE_ADMIN, 'module_permissions' => [
            'walkin.view', 'walkin.employee_view', 'walkin.employee_lookup', 'walkin.prepare_medical_certificate',
        ]]);
    }

    public function test_certificate_preparer_gets_scoped_start_options_but_no_issuance_or_configuration(): void
    {
        foreach (['student', 'employee'] as $type) {
            $profile = $this->patient($type, $type === 'student' ? 'On the Job Training' : 'Annual Medical Clearance');
            $request = Request::create('/', 'GET'); $request->setUserResolver(fn () => $this->certificatePreparer());
            $data = app(\App\Http\Controllers\MedicalCertificatePreparationController::class)
                ->index($request, $type, $profile->id, $this->service())->getData(true);
            $this->assertTrue($data['can_start_review']);
            $this->assertFalse($data['can_issue']);
            $this->assertFalse($data['can_manage_configuration']);
            $this->assertSame([], $data['documents']);
            $this->assertSame(route('admin.medical_certificate_preparations.start', [$type, $profile->id]), $data['start_review_url']);
        }
    }

    public function test_certificate_start_uses_configured_category_and_forces_pending_clinic_flow_only(): void
    {
        foreach (['student', 'employee'] as $type) {
            $profile = $this->patient($type, $type === 'student' ? 'On the Job Training' : 'Annual Medical Clearance');
            $choice = app(\App\Services\MedicalClearancePurposeCatalog::class)->options($type, $profile)->first();
            $method = $type === 'student' ? 'requestNewHealthForm' : 'requestNewEmployeeHealthForm';
            $this->mock(\App\Http\Controllers\AdminController::class)->shouldReceive($method)->once()->withArgs(function ($request) use ($choice) {
                $this->assertSame(['clearance_purpose' => $choice['value'], 'category' => $choice['category'],
                    'clinic_action' => 'start', 'review_after_start' => true], $request->all());
                return true;
            })->andReturn(redirect('/preparation'));
            $request = Request::create('/', 'POST', ['clearance_purpose' => $choice['value'], 'category' => 'Forged',
                'clinic_action' => 'send', 'clearance_decision' => 'approve', 'issue_medical_clearance' => true]);
            $request->setUserResolver(fn () => $this->certificatePreparer());
            $response = app(\App\Http\Controllers\MedicalCertificatePreparationController::class)->start($request, $type, $profile->id, $this->service());
            $this->assertStringEndsWith('/preparation', $response->getTargetUrl());
            $this->assertSame('approved', HealthFormSubmission::latest('id')->first()->status);
        }
    }

    public function test_certificate_drafts_preserve_pending_status_prior_approval_and_issued_documents(): void
    {
        $this->prepareRepeatDraftColumns();
        Schema::table('health_form_submissions', fn (Blueprint $table) => $table->json('profile_snapshot')->nullable());
        foreach (['student', 'employee'] as $type) {
            $category = $type === 'student' ? 'On the Job Training' : 'Annual Medical Clearance';
            $profile = $this->patient($type, $category);
            $approved = $this->service()->approvedSubmission($profile);
            $oldDocument = $this->service()->issue($type, $profile->id, $this->input(['purpose' => $category]), $this->actor());
            $oldAttributes = $approved->fresh()->getRawOriginal(); $oldDocumentAttributes = $oldDocument->fresh()->getRawOriginal();
            $choice = app(\App\Services\MedicalClearancePurposeCatalog::class)->options($type, $profile)->first();
            $key = $type === 'student' ? 'health_profile_id' : 'employee_health_profile_id';
            $pending = HealthFormSubmission::create(['user_id' => $profile->user_id, $key => $profile->id,
                'category' => $choice['category'], 'status' => 'submitted', 'submitted_at' => now(),
                'profile_snapshot' => ['medical_certificate_request' => ['purpose' => $choice['value'], 'label' => $choice['label']]]]);
            $preview = (new \ReflectionMethod(\App\Http\Controllers\WalkInController::class, 'clinicHealthFormPreview'))
                ->invoke(app(\App\Http\Controllers\WalkInController::class), $profile);
            $this->assertSame($pending->id, $preview['submission_id']);
            $this->assertTrue($preview['certificate_preparation_available']);
            $profile->forceFill(['submission_status' => 'submitted', 'clearance_status' => 'For Verification'])->save();
            $profileAttributes = $profile->getRawOriginal();
            $controller = app(\App\Http\Controllers\MedicalCertificatePreparationController::class);
            $request = Request::create('/', 'POST', ['certificate_preparation_submission_id' => $pending->id,
                'height' => "5'8\"", 'employee_exam_eyes' => ['with_glasses'], 'normal_remarks' => 'Prepared for review',
                'medical_clearance' => ['request_key' => (string) Str::uuid(), 'purpose' => 'Forged'],
                'clearance_decision' => 'approve', 'approved_by_user_id' => 999, 'clearance_status' => 'Issued', 'issue_medical_clearance' => true]);
            $request->setUserResolver(fn () => $this->certificatePreparer());
            $options = $controller->reviewOptions($request, $type, $profile->id, $this->service())->getData(true);
            $this->assertTrue($options['preparation_only']);
            $this->assertSame($pending->id, $options['submission_id']);
            $beforePending = $pending->fresh()->getRawOriginal();
            for ($retry = 0; $retry < 2; $retry++) {
                $this->assertSame(200, $controller->saveDraft($request, $type, $profile->id, $this->service())->getStatusCode());
            }
            $column = $type === 'student' ? 'final_review_draft_data' : 'draft_data';
            $saved = $profile->fresh(); $draft = $saved->{$column};
            $this->assertSame("5'8\"", $draft['height']);
            $this->assertSame(['with_glasses'], $draft['employee_exam_eyes']);
            $this->assertSame($choice['value'], $draft['medical_clearance']['purpose']);
            $this->assertNull($draft['medical_clearance']['issue_medical_clearance']);
            foreach (['clearance_decision', 'approved_by_user_id', 'clearance_status', 'issue_medical_clearance'] as $forbidden) $this->assertArrayNotHasKey($forbidden, $draft);
            foreach ($profileAttributes as $attribute => $value) {
                if (!in_array($attribute, [$column, 'updated_at'], true)) $this->assertSame($value, $saved->getRawOriginal($attribute), $attribute);
            }
            $this->assertSame($beforePending, $pending->fresh()->getRawOriginal());
            $this->assertSame($oldAttributes, $approved->fresh()->getRawOriginal());
            $this->assertSame($oldDocumentAttributes, $oldDocument->fresh()->getRawOriginal());
            $request->merge(['certificate_preparation_submission_id' => $approved->id]);
            try { $controller->saveDraft($request, $type, $profile->id, $this->service()); $this->fail('Stale drafts must be rejected.'); }
            catch (HttpException $exception) { $this->assertSame(409, $exception->getStatusCode()); }
            $this->assertSame($draft, $profile->fresh()->{$column});
        }
        $this->assertSame(2, IssuedMedicalClearance::count());
        $this->assertSame(4, HealthFormSubmission::count());
    }

    public function test_lookup_permission_alone_cannot_use_certificate_preparation_or_approve_or_issue(): void
    {
        $controller = app(\App\Http\Controllers\MedicalCertificatePreparationController::class);
        $actor = $this->certificatePreparer();
        $permissions = app(\App\Services\ModulePermissionService::class);
        $middleware = app(\App\Http\Middleware\EnsureModulePermission::class);
        $request = Request::create('/', 'POST'); $request->setUserResolver(fn () => $actor);
        foreach (['health_records.update_assessment', 'health_records.request_health_form', 'walkin.final_review'] as $permission) {
            try { $middleware->handle($request, fn () => response('forbidden'), $permission); $this->fail('Preparation must not grant '.$permission); }
            catch (HttpException $exception) { $this->assertSame(403, $exception->getStatusCode()); }
        }
        $actor->module_permissions = ['walkin.view', 'walkin.employee_view', 'walkin.employee_lookup'];
        foreach (['index', 'start', 'reviewOptions', 'saveDraft'] as $method) {
            try { $controller->{$method}($request, 'student', 999, $this->service()); $this->fail('Unassigned preparation access must fail.'); }
            catch (HttpException $exception) { $this->assertSame(403, $exception->getStatusCode()); }
        }
        foreach (['index', 'start', 'review_options', 'draft'] as $action) {
            $route = app('router')->getRoutes()->getByName('admin.medical_certificate_preparations.'.$action);
            $this->assertContains('module.permission:walkin.prepare_medical_certificate', $route->gatherMiddleware());
            $this->assertContains('module.permission:walkin.employee_lookup', $route->gatherMiddleware());
        }
    }

    public function test_preparer_cannot_finalize_a_certificate_request_through_student_assessment_even_without_issuance(): void
    {
        [$profile, $pending, $actor] = $this->prepareStudentReview();
        $actor->user_role = User::ROLE_ADMIN;
        // Even a separate assessment-edit grant must not bypass Super Admin final approval for this request.
        $actor->module_permissions = array_merge($this->certificatePreparer()->module_permissions,
            ['health_records.view', 'health_records.update_assessment']);
        $pending->update(['profile_snapshot' => ['medical_certificate_request' => ['purpose' => 'mapping:1']]]);
        $original = $profile->fresh()->getRawOriginal();
        $request = Request::create('/', 'POST', ['reference_number' => $profile->student_number,
            'clearance_decision' => 'approve', 'issue_medical_clearance' => false]);
        $request->setUserResolver(fn () => $actor);
        $response = app(\App\Http\Controllers\WalkInController::class)->saveStudentAssessment($request);
        $this->assertSame(403, $response->getStatusCode(), $response->getContent());
        $this->assertSame($original, $profile->fresh()->getRawOriginal());
        $this->assertSame('submitted', $pending->fresh()->status);
        $this->assertSame(0, IssuedMedicalClearance::count());
    }

    public function test_certificate_preparation_rejects_generic_forms_and_invalid_purpose_without_writes(): void
    {
        Schema::table('health_form_submissions', fn (Blueprint $table) => $table->json('profile_snapshot')->nullable());
        $profile = $this->patient(); $controller = app(\App\Http\Controllers\MedicalCertificatePreparationController::class);
        $request = Request::create('/', 'POST', ['clearance_purpose' => 'mapping:999999']);
        $request->setUserResolver(fn () => $this->certificatePreparer());
        try { $controller->start($request, 'student', $profile->id, $this->service()); $this->fail('Unconfigured purposes cannot create a request.'); }
        catch (HttpException $exception) { $this->assertSame(422, $exception->getStatusCode()); }
        $this->assertSame(1, HealthFormSubmission::count());
        $pending = HealthFormSubmission::create(['user_id' => $profile->user_id, 'health_profile_id' => $profile->id,
            'category' => 'On the Job Training', 'status' => 'submitted', 'submitted_at' => now()]);
        try { $controller->reviewOptions($request, 'student', $profile->id, $this->service()); $this->fail('Generic forms are not certificate preparation requests.'); }
        catch (HttpException $exception) { $this->assertSame(422, $exception->getStatusCode()); }
        $this->assertNull($pending->fresh()->approved_at);
        $preview = (new \ReflectionMethod(\App\Http\Controllers\WalkInController::class, 'clinicHealthFormPreview'))
            ->invoke(app(\App\Http\Controllers\WalkInController::class), $profile);
        $this->assertFalse($preview['certificate_preparation_available']);
    }
    public function test_clinic_started_review_redirect_uses_the_existing_final_review_lookup(): void
    {
        $actor = new User(['user_role' => User::ROLE_SUPERADMIN]);
        $controller = app(\App\Http\Controllers\AdminController::class);
        $redirect = new \ReflectionMethod($controller, 'clinicStartedFinalReviewRedirect');
        foreach ([new HealthProfile(['student_number' => '2026-00000-TG-2']), new EmployeeHealthProfile(['employee_number' => 'EMP-123'])] as $profile) {
            $profile->setRelation('user', new User());
            $response = $redirect->invoke($controller, $profile, $actor);
            $this->assertSame(route('walkin.index', [
                'review_reference' => $profile instanceof HealthProfile ? '2026-00000-TG-2' : 'EMP-123',
                'review_type' => 'employee', 'review_workflow' => 'final_review',
            ]), $response->getTargetUrl());
        }
        $emptyProfile = new HealthProfile();
        $emptyProfile->setRelation('user', new User());
        $this->assertNull($redirect->invoke($controller, $emptyProfile, $actor));
        $dependent = new EmployeeHealthProfile(['id_number' => 'DEP-123', 'employee_number' => 'PARENT-123']);
        $dependent->setRelation('user', new User(['user_type' => 'Dependent', 'employee_number' => 'PARENT-123']));
        $this->assertSame(route('walkin.index', [
            'review_reference' => 'DEP-123', 'review_type' => 'employee', 'review_workflow' => 'final_review',
        ]), $redirect->invoke($controller, $dependent, $actor)->getTargetUrl());
    }

    public function test_dependent_clearance_uses_its_own_employee_form_and_dependent_categories_only(): void
    {
        $profile = $this->patient('employee', 'Dependent School Clearance');
        $profile->user->update(['user_type' => 'Dependent']);
        $profile->unsetRelation('user');
        HealthFormCategory::where('name', 'Dependent School Clearance')->update(['available_for' => ['dependent']]);
        $this->configurePurpose('Employee Only', 'employee', 'Employee Only');
        $actor = $this->actor();
        $request = Request::create('/', 'GET'); $request->setUserResolver(fn () => $actor);
        $options = app(MedicalClearanceController::class)->index($request, 'employee', $profile->id, $this->service())->getData(true);
        $this->assertTrue($options['can_start_review']);
        $this->assertSame('dependent', $options['category_audience']);
        $this->assertSame(['Dependent School Clearance'], $options['health_form_categories']);
        $this->assertSame(['Dependent School Clearance'], array_column($options['purpose_options'], 'label'));
        $this->assertSame(route('admin.employee_health_profile.request_health_form', $profile->id), $options['start_review_url']);
        $audience = new \ReflectionMethod(\App\Http\Controllers\AdminController::class, 'employeeHealthFormCategoryAudience');
        $this->assertSame('dependent', $audience->invoke(app(\App\Http\Controllers\AdminController::class), $profile->user));
        $input = $this->input(['purpose' => 'Dependent School Clearance']);
        $document = $this->service()->issue('employee', $profile->id, $input, $actor);
        $this->assertSame('employee', $document->record_type);
        $this->assertSame($profile->id, $document->profile_id);
        $this->assertSame($profile->user_id, $document->user_id);
        $this->assertSame($document->id, $this->service()->issue('employee', $profile->id, $input, $actor)->id);
        $this->assertSame('dependent', MarClearanceIssuance::first()->user_type);
        $this->assertStringStartsWith('%PDF-', app(HealthFileEncryption::class)->decrypt(Storage::disk('health_private')->get($document->pdf_path)));
        $pending = HealthFormSubmission::create(['user_id' => $profile->user_id, 'employee_health_profile_id' => $profile->id,
            'category' => 'Dependent School Clearance', 'status' => 'submitted', 'submitted_at' => now()]);
        $options = app(MedicalClearanceController::class)->index($request, 'employee', $profile->id, $this->service())->getData(true);
        $this->assertFalse($options['can_start_review']);
        $pending->update(['status' => 'cancelled']);
        $options = app(MedicalClearanceController::class)->index($request, 'employee', $profile->id, $this->service())->getData(true);
        $this->assertTrue($options['can_start_review']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'health_data_encryption.enabled' => false, 'health_files.encryption_enabled' => true]);
        DB::purge('sqlite');
        Storage::fake('health_private');
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            foreach (['name', 'first_name', 'middle_name', 'last_name', 'email', 'user_type', 'user_role', 'idp_role', 'student_number', 'gender', 'DOB'] as $column) $table->string($column)->nullable();
            $table->timestamps();
        });
        foreach (['health_profiles', 'health_profile_emp'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                foreach (['name', 'clearance_status', 'health_form_category', 'pullout_status', 'birthday', 'age', 'sex', 'student_number'] as $column) $table->string($column)->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }
        Schema::create('health_form_submissions', function (Blueprint $table) {
            $table->id();
            foreach (['user_id', 'health_profile_id', 'employee_health_profile_id'] as $column) $table->unsignedBigInteger($column)->nullable();
            $table->string('category')->nullable();
            $table->string('status');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
        Schema::create('health_form_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->json('available_for');
            $table->json('student_types')->nullable();
            $table->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            foreach (['user_name', 'user_role', 'action', 'module', 'event_type', 'description', 'subject_type', 'subject_id', 'metadata'] as $column) $table->text($column)->nullable();
            $table->timestamps();
        });
        (require base_path('database/migrations/2026_11_11_190000_create_issued_medical_clearances_table.php'))->up();
        (require base_path('database/migrations/2026_11_11_210000_add_doctor_review_to_issued_medical_clearances.php'))->up();
        Schema::create('mar_clearance_types', function (Blueprint $table) {
            $table->id(); $table->string('code'); $table->string('name');
            $table->boolean('is_active')->default(true); $table->boolean('allow_direct_use')->default(true);
            $table->integer('sort_order')->default(0); $table->timestamps(); $table->softDeletes(); $table->string('report_name')->nullable();
        });
        Schema::create('mar_clearance_subcategories', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('mar_clearance_type_id'); $table->string('code');
            $table->string('name'); $table->integer('sort_order')->default(0); $table->timestamps(); $table->softDeletes(); $table->string('report_name')->nullable();
        });
        foreach (['mar_clearance_type_sources' => 'mar_clearance_type_id', 'mar_clearance_subcategory_sources' => 'mar_clearance_subcategory_id'] as $tableName => $key) {
            Schema::create($tableName, function (Blueprint $table) use ($key) {
                $table->id(); $table->unsignedBigInteger($key); $table->string('source'); $table->timestamps();
            });
        }
        Schema::create('mar_mc_source', function (Blueprint $table) {
            $table->id();
            foreach (['mar_clearance_type_id', 'mar_clearance_subcategory_id', 'source_category_id'] as $key) $table->unsignedBigInteger($key)->nullable();
            $table->string('source_key'); $table->json('source_config')->nullable();
            $table->date('effective_from')->nullable(); $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('mar_clearance_issuances', function (Blueprint $table) {
            $table->id();
            foreach (['user_id', 'clearance_type_id', 'clearance_subcategory_id'] as $key) $table->unsignedBigInteger($key)->nullable();
            foreach (['source_workflow', 'source_record_id', 'user_type', 'user_name_snapshot', 'clearance_name_snapshot'] as $key) $table->string($key)->nullable();
            $table->dateTime('approved_at'); $table->timestamps();
            $table->unique(['source_workflow', 'source_record_id']);
        });
    }

    protected function configurePurpose(string $name, string $type = 'student', string $categoryName = 'On the Job Training', ?MarClearanceType $parent = null): array
    {
        $category = HealthFormCategory::firstOrCreate(['name' => $categoryName], ['is_active' => true,
            'available_for' => $type === 'student' ? ['student'] : ['faculty', 'admin']]);
        $workflow = $type === 'student' ? 'student_nurse_review' : 'employee_nurse_review';
        $subcategory = null;
        if ($parent) {
            $subcategory = $parent->subcategories()->create(['name' => $name, 'code' => (string) Str::uuid()]);
            $subcategory->sources()->create(['source' => $workflow]);
        } else {
            $parent = MarClearanceType::firstOrCreate(['name' => $name], ['code' => (string) Str::uuid(), 'is_active' => true, 'allow_direct_use' => true]);
            $parent->sources()->firstOrCreate(['source' => $workflow]);
        }
        $mapping = MarClearanceSourceMapping::firstOrCreate(['mar_clearance_type_id' => $subcategory ? null : $parent->id,
            'mar_clearance_subcategory_id' => $subcategory?->id, 'source_key' => $type === 'student' ? 'student_health_form_category' : 'employee_health_form_category'],
            ['source_category_id' => $category->id, 'is_active' => true]);
        return compact('parent', 'subcategory', 'mapping');
    }

    private function prepareReportSchema(): void
    {
        foreach (['health_profiles', 'health_profile_emp'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                foreach (['verified_at', 'certified_at', 'form_date'] as $column) $table->dateTime($column)->nullable();
                $table->string('submission_status')->nullable();
            });
        }
        Schema::create('consultations', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id')->nullable();
            $table->string('certificate_type')->nullable(); $table->string('service')->nullable();
            $table->date('consultation_date')->nullable(); $table->softDeletes(); $table->timestamps();
        });
        Schema::create('appointments', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id');
            $table->date('date'); $table->string('status')->nullable(); $table->string('service')->nullable();
        });
    }

    private function prepareRepeatDraftColumns(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('student_id')->nullable(); $table->string('barcode')->nullable();
        });
        foreach (['health_profiles', 'health_profile_emp'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('reference_number')->nullable(); $table->string('student_id')->nullable();
                $table->string('employee_number')->nullable(); $table->string('submission_status')->nullable();
                $table->json('final_review_draft_data')->nullable(); $table->json('draft_data')->nullable();
            });
        }
    }

    public function test_lookup_preview_uses_latest_request_category_instead_of_current_profile_category(): void
    {
        $method = new \ReflectionMethod(\App\Http\Controllers\WalkInController::class, 'clinicHealthFormPreview');
        foreach (['student', 'employee'] as $type) {
            $profile = $this->patient($type, $type === 'student' ? 'On the Job Training' : 'Annual Medical Clearance');
            $profile->forceFill(['health_form_category' => 'Outdated Category'])->save();
            $approved = $method->invoke(app(\App\Http\Controllers\WalkInController::class), $profile);
            $this->assertSame('approved', $approved['status']);
            $this->assertNotSame('Outdated Category', $approved['category']);
            HealthFormSubmission::create(['user_id' => $profile->user_id,
                $type === 'student' ? 'health_profile_id' : 'employee_health_profile_id' => $profile->id,
                'category' => 'Ladderized', 'status' => 'submitted', 'submitted_at' => now()]);
            $preview = $method->invoke(app(\App\Http\Controllers\WalkInController::class), $profile);
            $this->assertSame('Ladderized', $preview['category']);
            $this->assertSame('submitted', $preview['status']);
            $this->assertTrue($preview['submitted']);
            $this->assertSame('Fully Cleared', $profile->fresh()->clearance_status);
        }
        $this->assertNull($method->invoke(app(\App\Http\Controllers\WalkInController::class), null));
    }

    public function test_certificate_request_preview_preserves_selection_and_uses_only_the_same_records_prior_approval(): void
    {
        Schema::table('health_form_submissions', fn (Blueprint $table) => $table->json('profile_snapshot')->nullable());
        $preview = new \ReflectionMethod(\App\Http\Controllers\WalkInController::class, 'clinicHealthFormPreview');
        foreach (['student', 'employee', 'dependent'] as $audience) {
            $type = $audience === 'student' ? 'student' : 'employee';
            $category = $audience === 'student' ? 'On the Job Training' : ucfirst($audience).' Annual';
            $profile = $this->patient($type, $category);
            if ($audience === 'dependent') {
                $profile->user->update(['user_type' => 'Dependent']); $profile->unsetRelation('user');
                HealthFormCategory::where('name', $category)->update(['available_for' => ['dependent']]);
            }
            $key = $type === 'student' ? 'health_profile_id' : 'employee_health_profile_id';
            $approved = HealthFormSubmission::where($key, $profile->id)->sole();
            $pending = HealthFormSubmission::create(['user_id' => $profile->user_id, $key => $profile->id, 'category' => $category,
                'status' => 'submitted', 'submitted_at' => now(), 'profile_snapshot' => ['review_timing' => ['opened_at' => 'kept']]]);
            $purpose = $this->service()->purposeOptions($type, $profile)[0];
            $this->service()->rememberCertificateRequest($profile, $pending, $purpose['value']);
            $data = $preview->invoke(app(\App\Http\Controllers\WalkInController::class), $profile);
            $this->assertSame($purpose['label'], $data['certificate_request']['type']);
            $options = app(MedicalClearanceController::class)->reviewOptions($type, $profile->id, $this->service())->getData(true);
            $this->assertSame($purpose['value'], $options['requested_purpose_value']);
            $this->assertSame($approved->approved_at->format('M d, Y, g:i A'), $data['certificate_request']['previous_approved_at']);
            $this->assertSame('kept', data_get($pending->fresh()->profile_snapshot, 'review_timing.opened_at'));
            $this->assertSame('submitted', $pending->fresh()->status);
            $this->assertSame('approved', $approved->fresh()->status);
            $this->assertSame(0, IssuedMedicalClearance::count());
            $approved->update(['status' => 'revoked']);
            $this->assertNull($preview->invoke(app(\App\Http\Controllers\WalkInController::class), $profile)['certificate_request']);
            $before = $pending->fresh()->profile_snapshot;
            $this->service()->rememberCertificateRequest($profile, $pending, 'unknown-mapping');
            $this->assertSame($before, $pending->fresh()->profile_snapshot);
        }
    }

    public function test_existing_draft_endpoints_save_repeat_review_without_changing_approval_and_clear_it_on_issue(): void
    {
        $this->prepareRepeatDraftColumns();
        foreach (['student', 'employee'] as $type) {
            $category = $type === 'student' ? 'On the Job Training' : 'Annual Medical Clearance';
            $profile = $this->patient($type, $category); $actor = $this->actor();
            $reference = $type === 'student' ? '2026-00001-TG-1' : 'EMP-1';
            $profile->forceFill(['student_number' => $reference, 'employee_number' => $reference])->save();
            $submission = $this->service()->approvedSubmission($profile);
            $original = $submission->getRawOriginal();
            $clearance = $this->input(['purpose' => $this->service()->purposeOptions($type, $profile)[0]['value']]);
            $draft = ['reference_number' => $reference, 'lookup_scope' => $type === 'student' ? 'student_local' : 'employee_local',
                'applicant_findings_status' => 'With Findings', 'applicant_height' => "5'8\"", 'medical_clearance' => $clearance,
                'medical_clearance_review' => ['submission_id' => $submission->id, 'category' => $category]];
            $request = Request::create('/', 'POST', $draft); $request->setUserResolver(fn () => $actor);
            $controller = app(\App\Http\Controllers\WalkInController::class);
            $response = $type === 'student' ? $controller->saveStudentAssessmentDraft($request) : $controller->saveEmployeeDraft($request);
            $this->assertSame(200, $response->getStatusCode(), $response->getContent());
            $saved = $profile->fresh();
            $draftField = $type === 'student' ? 'final_review_draft_data' : 'draft_data';
            $this->assertSame($clearance['request_key'], data_get($saved->{$draftField}, 'medical_clearance.request_key'));
            $this->assertSame('Fully Cleared', $saved->clearance_status);
            $this->assertNull($saved->submission_status);
            $this->assertSame($original, $submission->fresh()->getRawOriginal());
            $this->assertSame($type === 'student' ? 0 : 1, IssuedMedicalClearance::count());
            $this->service()->issue($type, $profile->id, $clearance, $actor);
            $this->assertNull($profile->fresh()->{$draftField});
            $this->assertSame($original, $submission->fresh()->getRawOriginal());
        }
        $this->assertSame(2, HealthFormSubmission::count());
        $this->assertSame(2, MarClearanceIssuance::count());
    }

    public function test_stale_or_already_issued_repeat_draft_is_rejected_without_changing_approved_form(): void
    {
        $this->prepareRepeatDraftColumns();
        $profile = $this->patient(); $actor = $this->actor();
        $clearance = $this->input();
        $request = Request::create('/', 'POST', ['medical_clearance' => $clearance,
            'medical_clearance_review' => ['submission_id' => 9999, 'category' => 'On the Job Training']]);
        $request->setUserResolver(fn () => $actor);
        try { $this->service()->validateReviewDraft($request, $profile); $this->fail('Stale submission must not save a review draft.'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('record', $exception->errors()); }
        $document = $this->service()->issue('student', $profile->id, $clearance, $actor);
        $request->merge(['medical_clearance_review' => ['submission_id' => $document->health_form_submission_id, 'category' => 'On the Job Training']]);
        try { $this->service()->validateReviewDraft($request, $profile); $this->fail('Already-issued request must not be saved again as a draft.'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('record', $exception->errors()); }
        $this->assertSame('Fully Cleared', $profile->fresh()->clearance_status);
        $this->assertSame(1, HealthFormSubmission::count());
    }

    public function test_repeat_review_draft_can_skip_certificate_without_a_request_key(): void
    {
        $profile = $this->patient(); $actor = $this->actor();
        $submission = $this->service()->approvedSubmission($profile);
        $request = Request::create('/', 'POST', [
            'medical_clearance' => [
                'request_key' => null,
                'issue_medical_clearance' => false,
                'purpose' => '',
                'other_purpose' => '',
            ],
            'medical_clearance_review' => ['submission_id' => $submission->id, 'category' => 'On the Job Training'],
        ]);
        $request->setUserResolver(fn () => $actor);

        $this->service()->validateReviewDraft($request, $profile);
        $this->assertSame(0, IssuedMedicalClearance::count());

        $request = Request::create('/', 'POST', [
            'medical_clearance' => ['request_key' => null, 'issue_medical_clearance' => true],
            'medical_clearance_review' => ['submission_id' => $submission->id, 'category' => 'On the Job Training'],
        ]);
        $request->setUserResolver(fn () => $actor);
        try {
            $this->service()->validateReviewDraft($request, $profile);
            $this->fail('An issuing draft must include a request key.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('medical_clearance.request_key', $exception->errors());
        }
    }

    public function test_same_ojt_form_has_separate_configured_parent_and_subcategory_purpose_counts(): void
    {
        $profile = $this->patient(); $actor = $this->actor();
        $parent = MarClearanceType::create(['name' => 'Teaching Certificates', 'code' => 'teaching', 'allow_direct_use' => false, 'is_active' => true]);
        $practice = $this->configurePurpose('Practice Teaching / Internship', 'student', 'On the Job Training', $parent);
        HealthFormCategory::create(['name' => 'Unconfigured Health Form', 'available_for' => ['student'], 'is_active' => true]);
        $request = Request::create('/'); $request->setUserResolver(fn () => $actor);
        $options = app(MedicalClearanceController::class)->index($request, 'student', $profile->id, $this->service())->getData(true);
        $this->assertContains('Practice Teaching / Internship', $options['purposes']);
        $this->assertNotContains('Teaching Certificates', $options['purposes']);
        $this->assertNotContains('Unconfigured Health Form', $options['purposes']);
        $value = 'mapping:' . $practice['mapping']->id;
        $this->assertContains(['value' => $value, 'label' => 'Practice Teaching / Internship'], $options['purpose_options']);
        $input = $this->input(['purpose' => $value]);
        $document = $this->service()->issue('student', $profile->id, $input, $actor);
        $this->assertSame('Practice Teaching / Internship', $document->purpose);
        $snapshot = MarClearanceIssuance::first();
        $this->assertSame($parent->id, $snapshot->clearance_type_id);
        $this->assertSame($practice['subcategory']->id, $snapshot->clearance_subcategory_id);
        $this->assertSame('medical-clearance:' . $document->id, $snapshot->source_record_id);
        $this->service()->issue('student', $profile->id, $input, $actor);
        app(MedicalClearanceController::class)->show('student', $profile->id, $document, $this->service());
        $this->assertSame(1, MarClearanceIssuance::count());
        $this->service()->issue('student', $profile->id, $this->input(), $actor);
        $this->assertSame(2, MarClearanceIssuance::count());
        $this->assertSame(1, HealthFormSubmission::count());
        $this->prepareReportSchema();
        $report = app(\App\Services\MarClearanceIssuanceService::class)->issuancesForReportPeriod('2026-11-01', '2026-11-30');
        $this->assertCount(2, $report);
        $this->assertSame(['On the Job Training', 'Practice Teaching / Internship'], $report->pluck('clearance_name_snapshot')->sort()->values()->all());
    }

    public function test_inactive_or_changed_mapping_is_rejected_without_issuance_or_count(): void
    {
        $profile = $this->patient();
        $option = $this->service()->purposeOptions('student', $profile)[0];
        MarClearanceSourceMapping::query()->update(['is_active' => false]);
        $this->assertSame([], $this->service()->purposeOptions('student', $profile));
        try {
            $this->service()->issue('student', $profile->id, $this->input(['purpose' => $option['value']]), $this->actor());
            $this->fail('A stale mapping must not issue.');
        } catch (ValidationException $exception) { $this->assertArrayHasKey('purpose', $exception->errors()); }
        $this->assertSame(0, IssuedMedicalClearance::count());
        $this->assertSame(0, MarClearanceIssuance::count());
    }

    public function test_employee_cannot_forge_a_student_purpose_mapping_and_only_sees_employee_configuration(): void
    {
        $this->patient();
        $studentMapping = MarClearanceSourceMapping::first();
        $profile = $this->patient('employee', 'Annual Medical Clearance');
        $this->assertSame(['Annual Medical Clearance'], $this->service()->purposes('employee', $profile));
        try {
            $this->service()->issue('employee', $profile->id, $this->input(['purpose' => 'mapping:' . $studentMapping->id]), $this->actor());
            $this->fail('An employee must not use a student mapping.');
        } catch (ValidationException $exception) { $this->assertArrayHasKey('purpose', $exception->errors()); }
        $this->assertSame(0, MarClearanceIssuance::count());
    }

    public function test_counting_failure_rolls_back_pdf_certificate_and_audit_together(): void
    {
        $profile = $this->patient();
        $this->mock(\App\Services\MarClearanceIssuanceService::class)
            ->shouldReceive('recordApprovedClearanceTarget')->once()->andThrow(new \RuntimeException('Count save failed'));
        try {
            $this->service()->issue('student', $profile->id, $this->input(), $this->actor());
            $this->fail('A certificate must not succeed without its count snapshot.');
        } catch (\RuntimeException $exception) { $this->assertSame('Count save failed', $exception->getMessage()); }
        $this->assertSame(0, IssuedMedicalClearance::count());
        $this->assertSame(0, MarClearanceIssuance::count());
        $this->assertSame(0, DB::table('activity_logs')->count());
        $this->assertSame([], Storage::disk('health_private')->allFiles());
    }

    public function test_saved_purpose_count_keeps_its_target_and_label_after_configuration_is_renamed(): void
    {
        $profile = $this->patient();
        $document = $this->service()->issue('student', $profile->id, $this->input(), $this->actor());
        $snapshot = MarClearanceIssuance::first();
        MarClearanceType::first()->update(['name' => 'Renamed OJT Purpose']);
        $this->prepareReportSchema();
        $report = app(\App\Services\MarClearanceIssuanceService::class)->issuancesForReportPeriod('2026-11-01', '2026-11-30');
        $this->assertCount(1, $report);
        $this->assertSame($snapshot->clearance_type_id, $report->first()->clearance_type_id);
        $this->assertSame('On the Job Training', $report->first()->clearance_name_snapshot);
        $this->assertSame('On the Job Training', $document->fresh()->purpose);
        $this->assertSame(['Renamed OJT Purpose'], $this->service()->purposes('student', $profile));
    }

    public function test_report_uses_certificates_not_old_form_approval_rows_and_legacy_pdf_is_counted_once(): void
    {
        $profile = $this->patient(); $actor = $this->actor();
        $this->prepareReportSchema();
        $service = app(\App\Services\MarClearanceIssuanceService::class);
        $target = MarClearanceType::first();
        $submission = HealthFormSubmission::first();
        $service->recordApprovedClearanceTarget($profile->user, $target, null, 'student_nurse_review', 'health_form_submission:' . $submission->id, '2026-11-11');
        $this->assertCount(0, $service->issuancesForReportPeriod('2026-11-01', '2026-11-30'));
        $document = $this->service()->issue('student', $profile->id, $this->input(), $actor);
        $this->assertCount(1, $service->issuancesForReportPeriod('2026-11-01', '2026-11-30'));
        // Simulate an existing certificate from before purpose-count snapshots were introduced.
        DB::table('mar_clearance_issuances')->where('source_record_id', 'medical-clearance:' . $document->id)->delete();
        $before = MarClearanceIssuance::count();
        $this->assertCount(1, $service->issuancesForReportPeriod('2026-11-01', '2026-11-30'));
        $this->assertCount(0, $service->issuancesForReportPeriod('2026-12-01', '2026-12-31'));
        $this->assertSame($before, MarClearanceIssuance::count());
    }

    public function test_another_clearance_for_student_and_employee_saves_review_without_mutating_approved_form(): void
    {
        HealthFormCategory::create(['name' => 'On the Job Training', 'is_active' => true, 'available_for' => ['student']]);
        HealthFormCategory::create(['name' => 'Annual Medical Clearance', 'is_active' => true, 'available_for' => ['faculty', 'admin']]);
        HealthFormCategory::create(['name' => 'Disabled Category', 'is_active' => false, 'available_for' => ['student', 'faculty']]);
        foreach (['student' => 'On the Job Training', 'employee' => 'Annual Medical Clearance'] as $type => $category) {
            $profile = $this->patient($type, $category);
            $originalProfile = $profile->fresh()->getRawOriginal();
            $submission = $this->service()->approvedSubmission($profile);
            $originalSubmission = $submission->getRawOriginal();
            $actor = $this->actor();
            $request = Request::create('/'); $request->setUserResolver(fn () => $actor);
            $options = app(MedicalClearanceController::class)->index($request, $type, $profile->id, $this->service())->getData(true);
            $this->assertSame([$category], $options['health_form_categories']);
            $count = HealthFormSubmission::count();
            $input = $this->input(['purpose' => $category, 'submission_id' => $submission->id,
                'doctor_review' => ['category' => $category, 'findings' => 'No Findings / Normal', 'decision' => 'issue', 'remarks' => 'Reviewed for another clearance.', 'assessment' => ['height' => "5'6\"", 'weight' => '120']]]);
            $request = Request::create('/', 'POST', $input); $request->setUserResolver(fn () => $actor);
            $response = app(MedicalClearanceController::class)->store($request, $type, $profile->id, $this->service());
            $this->assertSame(200, $response->getStatusCode());
            $document = IssuedMedicalClearance::latest('id')->first();
            $this->assertSame($category, $document->doctor_review['category']);
            $this->assertSame($actor->id, $document->doctor_review['reviewed_by_user_id']);
            $this->assertSame("5'6\"", $document->doctor_review['assessment']['height']);
            $this->assertStringNotContainsString('Reviewed for another clearance.', DB::table('issued_medical_clearances')->where('id', $document->id)->value('doctor_review'));
            $this->assertSame($originalProfile, $profile->fresh()->getRawOriginal());
            $this->assertSame($originalSubmission, $submission->fresh()->getRawOriginal());
            $this->assertSame($count, HealthFormSubmission::count());
            $this->assertSame($submission->id, $document->health_form_submission_id);
            $this->service()->issue($type, $profile->id, $input, $actor);
            $this->assertSame($type === 'student' ? 1 : 2, IssuedMedicalClearance::count());
        }
    }

    public function test_repeat_review_rejects_stale_submission_wrong_audience_and_not_cleared_decision(): void
    {
        $profile = $this->patient('employee', 'Annual Medical Clearance'); $actor = $this->actor();
        HealthFormCategory::create(['name' => 'On the Job Training', 'is_active' => true, 'available_for' => ['student']]);
        HealthFormCategory::create(['name' => 'Annual Medical Clearance', 'is_active' => true, 'available_for' => ['faculty']]);
        $id = $this->service()->approvedSubmission($profile)->id;
        foreach ([[999, 'Annual Medical Clearance', 'issue'], [$id, 'On the Job Training', 'issue'], [$id, 'Annual Medical Clearance', 'pending']] as [$submissionId, $category, $decision]) {
            try {
                $this->service()->issue('employee', $profile->id, $this->input(['purpose' => 'Annual Medical Clearance', 'submission_id' => $submissionId,
                    'doctor_review' => ['category' => $category, 'findings' => 'No Findings / Normal', 'decision' => $decision]]), $actor);
                $this->fail('Invalid repeat review must not issue a certificate.');
            } catch (ValidationException $exception) { $this->assertNotEmpty($exception->errors()); }
        }
        $this->assertSame(0, IssuedMedicalClearance::count()); $this->assertSame(1, HealthFormSubmission::count());
    }

    public function test_cancelled_or_rejected_renewal_keeps_prior_approval_eligible_but_active_or_revoked_form_does_not(): void
    {
        foreach (['student', 'employee'] as $type) {
            $profile = $this->patient($type, $type === 'student' ? 'On the Job Training' : 'Annual Medical Clearance');
            $approved = $this->service()->approvedSubmission($profile);
            $key = $type === 'student' ? 'health_profile_id' : 'employee_health_profile_id';
            foreach (['cancelled', 'canceled', 'rejected'] as $status) {
                HealthFormSubmission::create(['user_id' => $profile->user_id, $key => $profile->id, 'status' => $status, 'submitted_at' => now()]);
                $this->assertSame($approved->id, $this->service()->approvedSubmission($profile)?->id);
            }
            $actor = $this->actor();
            $document = $this->service()->issue($type, $profile->id, $this->input(['purpose' => $approved->category]), $actor);
            $this->assertSame($approved->id, $document->health_form_submission_id);
            foreach (['requested', 'submitted', 'under_review', 'needs_correction', 'withdrawn'] as $status) {
                $latest = HealthFormSubmission::create(['user_id' => $profile->user_id, $key => $profile->id, 'status' => $status, 'submitted_at' => now()]);
                $this->assertNull($this->service()->approvedSubmission($profile)); $latest->delete();
            }
            $revoked = HealthFormSubmission::create(['user_id' => $profile->user_id, $key => $profile->id, 'status' => 'cancelled', 'submitted_at' => now(), 'approved_at' => now()]);
            $this->assertNull($this->service()->approvedSubmission($profile)); $revoked->delete();
            $profile->forceFill(['pullout_status' => 'pulled_out'])->save();
            $this->assertNull($this->service()->approvedSubmission($profile));
        }
    }

    private function service(): MedicalClearanceService { return app(MedicalClearanceService::class); }

    public function test_legacy_regular_employee_with_designee_link_loads_purposes_without_changing_account_fields(): void
    {
        Schema::create('admin_hub', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id'); $table->string('role');
        });
        $profile = $this->patient('employee', 'Annual Medical Clearance');
        $profile->user->forceFill(['user_type' => 'Regular', 'user_role' => 'admin'])->save();
        DB::table('admin_hub')->insert(['user_id' => $profile->user_id, 'role' => 'admin_designee']);
        $submission = HealthFormSubmission::where('employee_health_profile_id', $profile->id)->first();
        $submission->update(['status' => 'submitted', 'approved_at' => null]);
        $response = app(MedicalClearanceController::class)->reviewOptions('employee', $profile->id, $this->service());
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Annual Medical Clearance', $response->getData(true)['purpose_options'][0]['label']);
        $this->assertSame('Regular', $profile->user->fresh()->user_type);
        $this->assertSame('admin', $profile->user->fresh()->user_role);
        $this->assertSame(0, IssuedMedicalClearance::count());
        DB::table('admin_hub')->delete();
        $this->assertNull($profile->user->fresh()->clinicAccountTypeKey(), 'Admin permissions alone are not employee identity.');
        $profile->user->forceFill(['idp_role' => 'student', 'student_number' => '2026-00001-TG-0'])->save();
        DB::table('admin_hub')->insert(['user_id' => $profile->user_id, 'role' => 'admin_designee']);
        $this->assertSame('student', $profile->user->fresh()->clinicAccountTypeKey());
    }

    public function test_reapproval_updates_only_latest_certificate_of_same_form_for_students_and_employees(): void
    {
        foreach (['student' => 'On the Job Training', 'employee' => 'Annual Medical Clearance'] as $type => $purpose) {
            $profile = $this->patient($type, $purpose);
            $actor = $this->actor();
            $oldForm = $this->service()->approvedSubmission($profile);
            $old = $this->service()->issue($type, $profile->id, $this->input(['purpose' => $purpose]), $actor);
            $key = $type === 'student' ? 'health_profile_id' : 'employee_health_profile_id';
            $latest = HealthFormSubmission::create(['user_id' => $profile->user_id, $key => $profile->id,
                'category' => $purpose, 'status' => 'approved', 'submitted_at' => now(), 'approved_at' => now()]);
            $first = $this->service()->issue($type, $profile->id, $this->input(['purpose' => $purpose]), $actor);
            $current = $this->service()->issue($type, $profile->id, $this->input(['purpose' => $purpose]), $actor);
            $oldPath = $current->pdf_path;
            $before = IssuedMedicalClearance::count();
            $counts = MarClearanceIssuance::count();
            $profile->user->update(['first_name' => 'Updated', 'middle_name' => 'Patient', 'last_name' => 'Name']);
            $latest->update(['approved_at' => now()->addHour()]);
            $input = $this->input(['purpose' => $purpose, 'issued_on' => '2026-11-13']);
            $updated = $this->service()->issueForApproval($type, $profile->id, $input, $actor);
            $this->assertSame($current->id, $updated->id);
            $this->assertSame($latest->id, $updated->health_form_submission_id);
            $this->assertSame('Updated Patient Name', $updated->patient_name);
            $this->assertSame('2026-11-13', $updated->issued_on->toDateString());
            $this->assertNotSame($oldPath, $updated->pdf_path);
            Storage::disk('health_private')->assertExists([$oldPath, $updated->pdf_path]);
            $this->assertSame($oldPath, data_get($updated->doctor_review, 'issuance_revisions.0.pdf_path'));
            $this->assertSame($before, IssuedMedicalClearance::count());
            $this->assertSame($counts, MarClearanceIssuance::count());
            $this->assertSame('Juan Dela Cruz', $old->fresh()->patient_name);
            $this->assertSame($oldForm->id, $old->fresh()->health_form_submission_id);
            $this->assertSame('Juan Dela Cruz', $first->fresh()->patient_name);
            $retry = $this->service()->issueForApproval($type, $profile->id, $input, $actor);
            $this->assertSame($updated->pdf_path, $retry->pdf_path);
            $this->assertCount(1, $retry->doctor_review['issuance_revisions']);
        }
    }

    public function test_direct_reapproval_retains_purpose_and_is_idempotent(): void
    {
        $profile = $this->patient();
        $actor = $this->actor();
        $document = $this->service()->issue('student', $profile->id, $this->input(), $actor);
        $profile->user->update(['first_name' => 'Corrected', 'middle_name' => null, 'last_name' => 'Student']);
        $updated = $this->service()->refreshAfterApproval($profile->fresh('user'), $actor);
        $this->assertSame($document->id, $updated->id);
        $this->assertSame('Corrected Student', $updated->patient_name);
        $this->assertSame($document->purpose, $updated->purpose);
        $retry = $this->service()->refreshAfterApproval($profile->fresh('user'), $actor);
        $this->assertSame($updated->pdf_path, $retry->pdf_path);
        $this->assertSame(1, IssuedMedicalClearance::count());
        $this->assertSame(1, MarClearanceIssuance::count());
    }

    public function test_failed_reapproval_preserves_existing_certificate_pdf_and_count(): void
    {
        $profile = $this->patient();
        $actor = $this->actor();
        $document = $this->service()->issue('student', $profile->id, $this->input(), $actor);
        $files = Storage::disk('health_private')->allFiles();
        Pdf::shouldReceive('loadView')->once()->andThrow(new \RuntimeException('PDF failed'));
        try {
            $this->service()->issueForApproval('student', $profile->id, $this->input(), $actor);
            $this->fail('PDF failure should abort reapproval.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('PDF failed', $exception->getMessage());
        }
        $this->assertSame($document->pdf_path, $document->fresh()->pdf_path);
        $this->assertNull($document->fresh()->doctor_review);
        $this->assertSame($files, Storage::disk('health_private')->allFiles());
        $this->assertSame(1, IssuedMedicalClearance::count());
        $this->assertSame(1, MarClearanceIssuance::count());
    }
    private function actor(): User { return User::forceCreate(['name' => 'Clinic Staff', 'user_role' => 'superadmin']); }
    private function patient(string $type = 'student', string $category = 'On the Job Training')
    {
        $this->configurePurpose($category, $type, $category);
        $user = User::forceCreate(['name' => 'Juan Dela Cruz', 'user_type' => $type === 'student' ? 'Student' : 'Faculty', 'gender' => 'Male', 'DOB' => '2004-01-15']);
        $class = $type === 'student' ? HealthProfile::class : EmployeeHealthProfile::class;
        $profile = $class::forceCreate(['user_id' => $user->id, 'clearance_status' => 'Fully Cleared', 'health_form_category' => $category]);
        HealthFormSubmission::create(['user_id' => $user->id, $type === 'student' ? 'health_profile_id' : 'employee_health_profile_id' => $profile->id,
            'category' => $category, 'status' => 'approved', 'submitted_at' => now()->subDay(), 'approved_at' => now()]);
        return $profile;
    }
    private function input(array $overrides = []): array
    {
        return array_merge(['request_key' => (string) Str::uuid(), 'issued_on' => '2026-11-11', 'purpose' => 'On the Job Training'], $overrides);
    }

    public function test_issued_documents_are_displayed_under_their_exact_student_or_employee_version(): void
    {
        foreach (['student', 'employee'] as $type) {
            $actor = $this->actor();
            $purpose = $type === 'student' ? 'On the Job Training' : 'Annual';
            $profile = $this->patient($type, $purpose);
            $document = $this->service()->issue($type, $profile->id, $this->input(['purpose' => $purpose]), $actor);
            $otherVersion = $document->replicate();
            $otherVersion->request_key = (string) Str::uuid();
            $otherVersion->health_form_submission_id = 9999;
            $otherVersion->save();
            $versions = IssuedMedicalClearance::documentVersions($type, $profile->id);
            $this->assertSame([$document->id], $versions->get($document->health_form_submission_id)->pluck('id')->all());
            $this->assertSame([$otherVersion->id], $versions->get(9999)->pluck('id')->all());
            $this->assertCount(0, IssuedMedicalClearance::documentVersions($type, 987654));
            $html = view('admin.partials.issued-clearance-document-cards', ['issuedClearances' => $versions->get($document->health_form_submission_id)])->render();
            $this->assertStringContainsString('Medical Certificate (Issued)', $html);
            $this->assertStringContainsString(' Open</a>', $html);
            $this->assertStringNotContainsString('View / Print', $html);
            $this->assertStringNotContainsString('<iframe', $html);
            $this->assertStringContainsString('private-document-thumbnail', $html);
            $this->assertStringContainsString('private-document-thumbnail-title', $html);
            $this->assertStringContainsString('private-document-thumbnail-subtitle', $html);
            $this->assertStringNotContainsString('issued-clearance-document-meta', $html);
            $this->assertLessThan(strpos($html, 'private-document-thumbnail-subtitle'), strpos($html, 'private-document-thumbnail-title'));
            $this->assertStringContainsString(e(route('admin.medical_clearances.show', [$type, $profile->id, $document])), $html);
            $this->assertStringNotContainsString(e(route('admin.medical_clearances.show', [$type, $profile->id, $otherVersion])), $html);
        }
        $studentView = file_get_contents(resource_path('views/admin/show_health.blade.php'));
        $employeeView = file_get_contents(resource_path('views/admin/show_employee_health.blade.php'));
        $this->assertSame(2, substr_count($studentView, "@include('admin.partials.issued-clearance-document-cards'"));
        $this->assertStringContainsString("@include('admin.partials.issued-clearance-document-cards'", $employeeView);
    }

    public function test_approved_student_issuance_saves_identity_private_pdf_and_audit_and_retry_is_idempotent(): void
    {
        $profile = $this->patient();
        $actor = $this->actor();
        $input = $this->input(['name' => 'Forged Name', 'age' => 99, 'sex' => 'F']);
        $document = $this->service()->issue('student', $profile->id, $input, $actor);
        $this->assertSame('Juan Dela Cruz', $document->patient_name);
        $this->assertSame(22, $document->patient_age);
        $this->assertSame('M', $document->patient_sex);
        $this->assertSame('On the Job Training', $document->purpose);
        $this->assertSame($actor->id, $document->issued_by_user_id);
        $this->assertNull($document->control_number);
        $this->assertNotSame('Juan Dela Cruz', DB::table('issued_medical_clearances')->value('patient_name'));
        $stored = Storage::disk('health_private')->get($document->pdf_path);
        $this->assertStringNotContainsString('%PDF-', $stored);
        $this->assertStringStartsWith('%PDF-', app(HealthFileEncryption::class)->decrypt($stored));
        $retry = $this->service()->issue('student', $profile->id, $input, $actor);
        $this->assertSame($document->id, $retry->id);
        $this->assertSame(1, IssuedMedicalClearance::count());
        $this->assertSame(1, DB::table('activity_logs')->count());
        $this->assertSame(1, MarClearanceIssuance::count());
    }

    public function test_reprint_refreshes_template_using_saved_details_without_reissuing_or_overwriting_archive(): void
    {
        $profile = $this->patient();
        $actor = $this->actor();
        $request = Request::create('/');
        $request->setUserResolver(fn () => $actor);
        $controller = app(MedicalClearanceController::class);
        $before = $controller->index($request, 'student', $profile->id, $this->service())->getData(true);
        $this->assertTrue($before['can_issue']);
        $this->assertSame([], $before['documents']);
        $document = $this->service()->issue('student', $profile->id, $this->input(), $actor);
        $document->forceFill(['control_number' => 'MC-2026-000087'])->save();
        $snapshot = $document->fresh()->getRawOriginal();
        $archived = app(HealthFileEncryption::class)->encrypt('%PDF-legacy-full-page');
        Storage::disk('health_private')->put($document->pdf_path, $archived);
        $profile->user->forceFill(['name' => 'Later Name', 'DOB' => '2000-01-01'])->save();
        $profile->forceFill(['clearance_status' => 'Pending/Conditional'])->save();
        $rendered = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $rendered->shouldReceive('setPaper')->with('letter')->once()->andReturnSelf();
        $rendered->shouldReceive('output')->once()->andReturn('%PDF-refreshed-half-page');
        Pdf::shouldReceive('loadView')->once()->with('admin.templates.medical-clearance', [
            'templatePreview' => false, 'clearance' => ['date' => 'Nov 11, 2026', 'name' => 'Juan Dela Cruz',
                'age' => 22, 'sex' => 'M', 'purpose' => 'On the Job Training'],
        ])->andReturn($rendered);
        $response = $controller->show('student', $profile->id, $document->fresh(), $this->service());
        $this->assertSame('%PDF-refreshed-half-page', $response->getContent());
        $this->assertSame($archived, Storage::disk('health_private')->get($document->pdf_path));
        $this->assertSame($snapshot, $document->fresh()->getRawOriginal());
        $this->assertSame(1, IssuedMedicalClearance::count());
        $this->assertSame(1, DB::table('activity_logs')->count());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('inline; filename="medical-clearance.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertSame('Juan Dela Cruz', $document->fresh()->patient_name);
        $after = $controller->index($request, 'student', $profile->id, $this->service())->getData(true);
        $this->assertFalse($after['can_issue']);
        $this->assertCount(1, $after['documents']);
        $this->assertStringContainsString('/student/'.$profile->id.'/'.$document->id, $after['documents'][0]['url']);
    }

    public function test_employee_uses_form_category_and_other_purpose_does_not_add_a_category(): void
    {
        $profile = $this->patient('employee', 'Annual Medical Clearance');
        $category = HealthFormCategory::create(['name' => 'Employment', 'is_active' => true, 'available_for' => ['faculty']]);
        $this->assertNotContains($category->name, $this->service()->purposes('employee', $profile));
        $this->configurePurpose('Employment', 'employee', 'Employment');
        $this->configurePurpose('Others', 'employee', 'Annual Medical Clearance');
        $categoryCount = HealthFormCategory::count();
        $purposes = $this->service()->purposes('employee', $profile);
        $this->assertContains('Annual Medical Clearance', $purposes);
        $this->assertContains($category->name, $purposes);
        $this->assertNotContains('On the Job Training', $purposes);
        $document = $this->service()->issue('employee', $profile->id, $this->input(['purpose' => '__other__', 'other_purpose' => 'Return to Work']), $this->actor());
        $this->assertSame('Return to Work', $document->purpose);
        $this->assertSame($categoryCount, HealthFormCategory::count());
        $this->assertSame('Others', MarClearanceIssuance::first()->clearance_name_snapshot);
    }

    public function test_employee_cannot_receive_ojt_even_through_others(): void
    {
        $profile = $this->patient('employee', 'Annual');
        $this->expectException(ValidationException::class);
        $this->service()->issue('employee', $profile->id, $this->input(['purpose' => '__other__', 'other_purpose' => 'OJT']), $this->actor());
    }

    public function test_new_pending_submission_blocks_issuance_despite_old_approved_profile(): void
    {
        $profile = $this->patient();
        HealthFormSubmission::create(['health_profile_id' => $profile->id, 'status' => 'submitted', 'submitted_at' => now()]);
        $this->assertNull($this->service()->approvedSubmission($profile));
        try {
            $this->service()->issue('student', $profile->id, $this->input(), $this->actor());
            $this->fail('Pending record should not issue a clearance.');
        } catch (ValidationException $exception) {
            $this->assertSame(0, IssuedMedicalClearance::count());
            $this->assertSame([], Storage::disk('health_private')->allFiles());
        }
    }

    public function test_missing_identity_is_blocked_and_female_age_uses_the_selected_issue_date(): void
    {
        $profile = $this->patient();
        $profile->user->forceFill(['gender' => 'Female', 'DOB' => '2004-11-12'])->save();
        $identity = $this->service()->identity($profile->fresh('user'), '2026-11-11');
        $this->assertSame(21, $identity['age']);
        $this->assertSame('F', $identity['sex']);
        $profile->user->forceFill(['gender' => null])->save();
        $this->expectException(ValidationException::class);
        $this->service()->issue('student', $profile->id, $this->input(), $this->actor());
    }

    public function test_failed_pdf_generation_rolls_back_document_and_audit(): void
    {
        $profile = $this->patient();
        Pdf::shouldReceive('loadView')->once()->andThrow(new \RuntimeException('PDF failure'));
        try {
            $this->service()->issue('student', $profile->id, $this->input(), $this->actor());
            $this->fail('Expected rendering failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('PDF failure', $exception->getMessage());
            $this->assertSame(0, IssuedMedicalClearance::count());
            $this->assertSame(0, DB::table('activity_logs')->count());
            $this->assertSame(0, MarClearanceIssuance::count());
            $this->assertSame([], Storage::disk('health_private')->allFiles());
        }
    }

    public function test_applicant_and_dependent_student_shadow_records_and_cross_record_document_access_are_rejected(): void
    {
        $profile = $this->patient();
        $document = $this->service()->issue('student', $profile->id, $this->input(), $this->actor());
        foreach (['Applicant', 'Dependent'] as $type) {
            $user = User::forceCreate(['user_type' => $type]);
            $other = HealthProfile::forceCreate(['user_id' => $user->id, 'clearance_status' => 'Fully Cleared']);
            try { $this->service()->profile('student', $other->id); $this->fail('Wrong account type must be rejected'); }
            catch (HttpException $exception) { $this->assertSame(404, $exception->getStatusCode()); }
        }
        $other = $this->patient();
        $this->expectException(HttpException::class);
        app(MedicalClearanceController::class)->show('student', $other->id, $document, $this->service());
    }

    public function test_routes_are_admin_only_and_issue_requires_assessment_permission(): void
    {
        foreach (['index', 'store', 'show'] as $action) {
            $middleware = app('router')->getRoutes()->getByName('admin.medical_clearances.'.$action)->gatherMiddleware();
            $this->assertContains('admin.guard', $middleware);
            $this->assertContains('role:superadmin,admin', $middleware);
            $this->assertContains('module.permission:health_records.'.($action === 'store' ? 'update_assessment' : 'view'), $middleware);
        }
        $student = User::forceCreate(['user_role' => 'student']);
        $request = Request::create('/');
        $request->setUserResolver(fn () => $student);
        $this->expectException(HttpException::class);
        app(\App\Http\Middleware\EnsureModulePermission::class)->handle($request, fn () => response('should not run'), 'health_records.view');
    }

    public function test_review_options_are_available_before_approval_and_use_the_pending_form_category(): void
    {
        $profile = $this->patient();
        $profile->forceFill(['clearance_status' => 'For Verification', 'health_form_category' => 'Regular'])->save();
        HealthFormSubmission::create(['user_id' => $profile->user_id, 'health_profile_id' => $profile->id,
            'category' => 'On the Job Training', 'status' => 'under_review', 'submitted_at' => now()]);
        $options = app(MedicalClearanceController::class)->reviewOptions('student', $profile->id, $this->service())->getData(true);
        $this->assertSame('On the Job Training', $options['default_purpose']);
        $this->assertSame('Juan Dela Cruz', $options['identity']['name']);
        $this->assertSame(0, IssuedMedicalClearance::count());
        $middleware = app('router')->getRoutes()->getByName('admin.medical_clearances.review_options')->gatherMiddleware();
        $this->assertContains('module.permission:health_records.update_assessment', $middleware);
    }

    public function test_pending_does_not_issue_but_student_employee_approval_requires_purpose(): void
    {
        $request = Request::create('/', 'POST', ['issue_medical_clearance' => true]);
        $this->assertNull($this->service()->approvalInput($request, false, true));
        $request = Request::create('/', 'POST', ['issue_medical_clearance' => '0']);
        $actor = $this->actor(); $request->setUserResolver(fn () => $actor);
        $this->assertNull($this->service()->approvalInput($request, true, true));
        $this->assertSame(0, IssuedMedicalClearance::count());
        $request = Request::create('/', 'POST');
        $actor = $this->actor(); $request->setUserResolver(fn () => $actor);
        $this->expectException(ValidationException::class);
        $this->service()->approvalInput($request, true, true);
        $this->assertSame(0, IssuedMedicalClearance::count());
    }

    public function test_ineligible_accounts_cannot_request_a_certificate_with_approval(): void
    {
        $this->expectException(ValidationException::class);
        $this->service()->approvalInput(Request::create('/', 'POST', ['issue_medical_clearance' => true]), true, false);
    }

    public function test_review_uses_server_issue_date_and_does_not_require_a_checkbox_patient_or_date_input(): void
    {
        $actor = $this->actor();
        $request = Request::create('/', 'POST', ['medical_clearance' => ['request_key' => (string) Str::uuid(), 'purpose' => 'On the Job Training', 'issued_on' => '2000-01-01', 'name' => 'Forged name']]);
        $request->setUserResolver(fn () => $actor);
        $input = $this->service()->approvalInput($request, true, true);
        $this->assertSame('On the Job Training', $input['purpose']);
        $this->assertSame(now()->toDateString(), $input['issued_on']);
        $this->assertArrayNotHasKey('name', $input);
        $this->assertSame(0, IssuedMedicalClearance::count());
    }

    private function prepareStudentReview(): array
    {
        Schema::table('users', function (Blueprint $table) { $table->boolean('is_health_profile_completed')->default(false); });
        $columns = ['student_id', 'reference_number', 'course_college', 'clearance_revoked_at', 'documents_valid', 'verified_at', 'review_closed_at',
            'approved_by_user_id', 'pending_reason', 'assessment_date', 'physical_assessment_status', 'review_started_at', 'review_started_by_user_id', 'final_review_draft_data'];
        Schema::table('health_profiles', function (Blueprint $table) use ($columns) { foreach ($columns as $column) $table->string($column)->nullable(); });
        Schema::table('health_form_submissions', function (Blueprint $table) {
            foreach (['pdf_path', 'profile_snapshot', 'snapshot_captured_at', 'school_year', 'remarks', 'approved_by_user_id', 'status_changed_by_user_id'] as $column) $table->text($column)->nullable();
        });
        Schema::table('activity_logs', function (Blueprint $table) {
            foreach (['route_name', 'http_method', 'request_path', 'status_code', 'ip_address', 'user_agent'] as $column) $table->text($column)->nullable();
        });
        Schema::create('dependents_profiles', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id'); });
        $profile = $this->patient();
        $profile->user->forceFill(['student_number' => '2026-00001-TG-1'])->save();
        $profile->forceFill(['student_number' => '2026-00001-TG-1', 'clearance_status' => 'For Verification'])->save();
        $submission = HealthFormSubmission::where('health_profile_id', $profile->id)->first();
        $submission->forceFill(['status' => 'submitted', 'approved_at' => null])->save();
        $actor = $this->actor();
        $this->actingAs($actor, 'admin');
        return [$profile, $submission, $actor];
    }

    public function test_student_doctor_review_approval_issues_and_saves_the_selected_certificate_in_one_request(): void
    {
        [$profile, $submission, $actor] = $this->prepareStudentReview();
        $openedAt = now()->subMinutes(15)->toIso8601String();
        $submission->update(['profile_snapshot' => array_merge($submission->profile_snapshot ?: [], ['review_timing' => ['opened_at' => $openedAt]])]);
        $request = Request::create('/', 'POST', ['reference_number' => '2026-00001-TG-1', 'clearance_decision' => 'approve',
            'issue_medical_clearance' => true, 'medical_clearance' => $this->input()]);
        $request->setUserResolver(fn () => $actor);
        $response = app(\App\Http\Controllers\WalkInController::class)->saveStudentAssessment($request);
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame('Fully Cleared', $profile->fresh()->clearance_status);
        $this->assertSame('approved', $submission->fresh()->status);
        $this->assertSame($openedAt, data_get($submission->fresh()->profile_snapshot, 'review_timing.opened_at'));
        $this->assertSame(1, IssuedMedicalClearance::count());
        $document = IssuedMedicalClearance::first();
        $this->assertSame($submission->id, $document->health_form_submission_id);
        $this->assertSame('On the Job Training', $document->purpose);
        $this->assertStringContainsString('/student/'.$profile->id.'/', $response->getData(true)['medical_clearance_url']);

        // Reopen the same form, then exercise the real approval endpoint again.
        $originalPath = $document->pdf_path;
        $profile->refresh()->forceFill(['clearance_status' => 'For Verification'])->save();
        $submission->refresh()->forceFill(['status' => 'submitted', 'approved_at' => null])->save();
        $profile->user->update(['first_name' => 'Updated', 'middle_name' => null, 'last_name' => 'Student']);
        $retry = Request::create('/', 'POST', ['reference_number' => '2026-00001-TG-1', 'clearance_decision' => 'approve',
            'medical_clearance' => $this->input()]);
        $retry->setUserResolver(fn () => $actor);
        $reapproved = app(\App\Http\Controllers\WalkInController::class)->saveStudentAssessment($retry);
        $this->assertSame(200, $reapproved->getStatusCode(), $reapproved->getContent());
        $this->assertSame(1, IssuedMedicalClearance::count());
        $this->assertSame('Updated Student', $document->fresh()->patient_name);
        $this->assertNotSame($originalPath, $document->fresh()->pdf_path);
        $this->assertSame($submission->id, $document->fresh()->health_form_submission_id);
    }

    public function test_dependent_final_review_issues_against_its_own_form_and_closes_only_that_request(): void
    {
        [$shadow, , $actor] = $this->prepareStudentReview();
        $shadow->user->update(['user_type' => 'Dependent']);
        $shadow->unsetRelation('user');
        $columns = array_diff((new EmployeeHealthProfile())->getFillable(), Schema::getColumnListing('health_profile_emp'));
        Schema::table('health_profile_emp', function (Blueprint $table) use ($columns) {
            foreach ($columns as $column) $table->text($column)->nullable();
        });
        Schema::create('health_profile_correction_requests', function (Blueprint $table) {
            $table->id();
            foreach (['user_id', 'employee_health_profile_id', 'health_form_submission_id', 'reviewed_by_user_id'] as $column) $table->unsignedBigInteger($column)->nullable();
            $table->string('type'); $table->string('status'); $table->timestamp('reviewed_at')->nullable(); $table->timestamps();
        });
        $category = 'Dependent School Clearance';
        HealthFormCategory::create(['name' => $category, 'is_active' => true, 'available_for' => ['dependent']]);
        $this->configurePurpose($category, 'employee', $category);
        $profile = EmployeeHealthProfile::forceCreate(['id' => 19, 'user_id' => $shadow->user_id, 'id_number' => 'DEP-123',
            'clearance_status' => 'For Verification', 'health_form_category' => $category]);
        $submission = HealthFormSubmission::create(['user_id' => $profile->user_id, 'employee_health_profile_id' => $profile->id,
            'category' => $category, 'status' => 'submitted', 'submitted_at' => now(),
            'profile_snapshot' => ['review_timing' => ['opened_at' => '2026-11-28T08:00:00+08:00']]]);
        $correction = \App\Models\HealthProfileCorrectionRequest::forceCreate(['user_id' => $profile->user_id,
            'employee_health_profile_id' => $profile->id, 'health_form_submission_id' => $submission->id,
            'type' => 'new_health_form', 'status' => 'submitted']);
        $other = $correction->replicate(); $other->health_form_submission_id = 9999; $other->save();
        $this->mock(\App\Services\EmployeeHealthFormPdfService::class)->shouldReceive('generate')->once()->andReturn('dependent-final-form.pdf');
        $request = Request::create('/', 'POST', ['reference_number' => '2026-00001-TG-1', 'clearance_decision' => 'approve',
            'employee_exam_height' => '170', 'employee_exam_weight' => 65, 'employee_exam_bp' => '120/80',
            'employee_exam_hr' => 75, 'employee_exam_rr' => 18, 'employee_exam_temperature' => 36.5,
            'medical_clearance' => $this->input(['purpose' => $category])]);
        $request->setUserResolver(fn () => $actor);
        $response = app(\App\Http\Controllers\WalkInController::class)->saveStudentAssessment($request);
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $document = IssuedMedicalClearance::sole();
        $this->assertSame('employee', $document->record_type);
        $this->assertSame(19, $document->profile_id);
        $this->assertSame($submission->id, $document->health_form_submission_id);
        $this->assertSame('approved', $submission->fresh()->status);
        $this->assertSame('2026-11-28T08:00:00+08:00', data_get($submission->fresh()->profile_snapshot, 'review_timing.opened_at'));
        $this->assertSame('submitted', HealthFormSubmission::where('health_profile_id', $shadow->id)->first()->status);
        $this->assertSame('approved', $correction->fresh()->status);
        $this->assertSame('submitted', $other->fresh()->status);
        $this->assertSame('Fully Cleared', $profile->fresh()->clearance_status);
        $this->assertStringContainsString('/employee/19/', $response->getData(true)['medical_clearance_url']);
    }

    public function test_student_health_form_can_be_approved_without_issuing_a_medical_certificate(): void
    {
        [$profile, $submission, $actor] = $this->prepareStudentReview();
        $formPdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $formPdf->shouldReceive('setPaper')->once()->andReturnSelf();
        $formPdf->shouldReceive('output')->once()->andReturn('approved Health Form PDF');
        Pdf::shouldReceive('loadView')->with('student.print_health_form', \Mockery::any())->once()->andReturn($formPdf);

        $request = Request::create('/', 'POST', [
            'reference_number' => '2026-00001-TG-1',
            'clearance_decision' => 'approve',
            'issue_medical_clearance' => '0',
        ]);
        $request->setUserResolver(fn () => $actor);
        $response = app(\App\Http\Controllers\WalkInController::class)->saveStudentAssessment($request);

        $payload = $response->getData(true);
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame('Fully Cleared', $profile->fresh()->clearance_status);
        $this->assertSame('approved', $submission->fresh()->status);
        $this->assertSame(0, IssuedMedicalClearance::count());
        $this->assertFalse($payload['medical_clearance_issued']);
        $this->assertNull($payload['medical_clearance_url']);
        $this->assertStringContainsString('No Medical Certificate was issued', $payload['message']);
    }

    public function test_certificate_failure_during_student_review_rolls_back_the_approval_and_submission(): void
    {
        [$profile, $submission, $actor] = $this->prepareStudentReview();
        $formPdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $formPdf->shouldReceive('setPaper')->once()->andReturnSelf();
        $formPdf->shouldReceive('output')->once()->andReturn('final Health Form PDF');
        Pdf::shouldReceive('loadView')->with('student.print_health_form', \Mockery::any())->once()->andReturn($formPdf);
        Pdf::shouldReceive('loadView')->with('admin.templates.medical-clearance', \Mockery::any())->once()->andThrow(new \RuntimeException('Certificate render failed'));
        $request = Request::create('/', 'POST', ['reference_number' => '2026-00001-TG-1', 'clearance_decision' => 'approve',
            'issue_medical_clearance' => true, 'medical_clearance' => $this->input()]);
        $request->setUserResolver(fn () => $actor);
        $response = app(\App\Http\Controllers\WalkInController::class)->saveStudentAssessment($request);
        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('For Verification', $profile->fresh()->clearance_status);
        $this->assertSame('submitted', $submission->fresh()->status);
        $this->assertNull($submission->fresh()->approved_at);
        $this->assertSame(0, IssuedMedicalClearance::count());
        $this->assertFalse((bool) $profile->user->fresh()->is_health_profile_completed);
    }

    public function test_removed_clearance_choice_preserves_certificate_and_filtered_mar_history(): void
    {
        $profile = $this->patient();
        $document = $this->service()->issue('student', $profile->id, $this->input(), $this->actor());
        $type = MarClearanceType::first();
        $this->prepareReportSchema();
        app(\App\Http\Controllers\MarClearanceTypeController::class)->destroy($type);
        $this->assertNull(MarClearanceType::find($type->id));
        $this->assertTrue(MarClearanceType::withTrashed()->find($type->id)->trashed());
        $this->assertSame('On the Job Training', $document->fresh()->purpose);
        $this->assertSame([], $this->service()->purposeOptions('student', $profile));
        $reportService = app(\App\Services\MarClearanceIssuanceService::class);
        $report = $reportService->issuancesForReportPeriod('2026-11-01', '2026-11-30');
        $this->assertCount(1, $report);
        $this->assertSame('On the Job Training', $report->first()->clearance_name_snapshot);
        $this->assertCount(0, $reportService->issuancesForReportPeriod('2026-12-01', '2026-12-31'));
        $this->assertNull($reportService->resolveClearanceTargetForWorkflow('On the Job Training', 'student_nurse_review'));
        // Reusing the label creates a different selection; historical identities are retained.
        $request = Request::create('/', 'POST', ['name' => 'On the Job Training', 'count_placement' => 'parent',
            'source_key' => 'student_health_form_category', 'source_category_id' => HealthFormCategory::first()->id], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $response = app(\App\Http\Controllers\MarClearanceTypeController::class)->store($request);
        $this->assertSame(201, $response->getStatusCode());
        $this->assertNotSame($type->id, $response->getData(true)['type']['id']);
        $this->assertSame($type->id, MarClearanceIssuance::first()->clearance_type_id);
    }

    public function test_removed_subcategory_keeps_its_counts_and_parent_and_report_names_are_independent(): void
    {
        $profile = $this->patient();
        $parent = MarClearanceType::create(['name' => 'Teaching Certificates', 'code' => 'teaching', 'allow_direct_use' => false, 'is_active' => true]);
        $target = $this->configurePurpose('Practice Teaching', 'student', 'On the Job Training', $parent);
        $document = $this->service()->issue('student', $profile->id, $this->input(['purpose' => 'mapping:' . $target['mapping']->id]), $this->actor());
        app(\App\Http\Controllers\MarClearanceTypeController::class)->destroySubcategory($target['subcategory']);
        $this->assertNotContains('Practice Teaching', $this->service()->purposes('student', $profile));
        $parent->update(['report_name' => 'Teaching Documents']);
        $target['subcategory']->update(['report_name' => 'Internship Clearance']);
        $this->prepareReportSchema();
        $report = app(\App\Services\MarClearanceIssuanceService::class)->issuancesForReportPeriod('2026-11-01', '2026-11-30');
        $types = MarClearanceType::withTrashed()->with(['subcategories' => fn ($q) => $q->withTrashed()])->get();
        $rows = app(\App\Services\MarClearanceReportRows::class)->build($types, $report);
        $this->assertCount(1, $rows);
        $this->assertSame('A. Teaching Documents', $rows->first()['label']);
        $this->assertSame('Internship Clearance', $rows->first()['rows']->first()['name']);
        $this->assertSame(1, $rows->first()['rows']->first()['student']);
        $this->assertSame('Practice Teaching', $document->fresh()->purpose);
        $this->assertCount(0, app(\App\Services\MarClearanceReportRows::class)->build($types, collect()));
    }

    public function test_consultation_can_add_its_first_subcategory_under_an_empty_active_parent(): void
    {
        $parent = MarClearanceType::create(['code' => 'excused_letter_mc', 'name' => 'Excused Letter / MC',
            'is_active' => true, 'allow_direct_use' => false]);
        $inactive = MarClearanceType::create(['code' => 'inactive', 'name' => 'Inactive Type', 'is_active' => false]);
        $removed = MarClearanceType::create(['code' => 'removed', 'name' => 'Removed Type', 'is_active' => true]);
        $removed->delete();
        $loadParents = new \ReflectionMethod(\App\Http\Controllers\WalkInController::class, 'consultationClearanceParentTypes');
        $parents = $loadParents->invoke(app(\App\Http\Controllers\WalkInController::class));
        $this->assertSame([$parent->id], $parents->pluck('id')->all());
        $this->assertCount(0, $parent->subcategories);
        $this->assertCount(0, $parent->sources);

        // Render the actual modal select before any selectable consultation certificate exists.
        $source = file_get_contents(resource_path('views/admin/consult-form.blade.php'));
        $start = strpos($source, '<select id="consultationMarParentSelect"');
        $select = substr($source, $start, strpos($source, '</select>', $start) - $start + strlen('</select>'));
        $html = \Illuminate\Support\Facades\Blade::render($select, ['clearanceParentTypes' => $parents, 'clearanceTypes' => collect()], true);
        $this->assertStringContainsString('value="'.$parent->id.'"', $html);
        $this->assertStringContainsString('Excused Letter / MC', $html);
        $this->assertStringNotContainsString('Inactive Type', $html);
        $this->assertStringNotContainsString('Removed Type', $html);

        $response = app(\App\Http\Controllers\MarClearanceTypeController::class)->storeConsultationSubcategory(
            Request::create('/', 'POST', ['name' => 'Excused Letter']), $parent);
        $this->assertSame(201, $response->getStatusCode());
        $child = $parent->subcategories()->with('sources')->sole();
        $this->assertSame(['consultation'], $child->sources->pluck('source')->all());
        $this->assertSame($child->code, $response->getData(true)['subcategory']['code']);
        $this->assertSame('Excused Letter / MC - Excused Letter', $response->getData(true)['subcategory']['label']);
        $this->assertCount(0, $parent->fresh()->sources);
        $this->assertFalse($parent->fresh()->allow_direct_use);
        $this->assertSame([$parent->id], $loadParents->invoke(app(\App\Http\Controllers\WalkInController::class))->pluck('id')->all());
    }

    public function test_consultation_counts_survive_choice_removal_and_zero_subcategories_are_omitted(): void
    {
        $profile = $this->patient(); $this->prepareReportSchema();
        $type = MarClearanceType::create(['code' => 'consultation_docs', 'name' => 'Consultation Documents', 'is_active' => true, 'allow_direct_use' => false]);
        $controller = app(\App\Http\Controllers\MarClearanceTypeController::class);
        $controller->storeConsultationSubcategory(Request::create('/', 'POST', ['name' => 'Fever']), $type);
        $controller->storeConsultationSubcategory(Request::create('/', 'POST', ['name' => 'Unused']), $type);
        $child = $type->subcategories()->where('name', 'Fever')->first();
        DB::table('consultations')->insert(['id' => 99, 'user_id' => $profile->user_id, 'certificate_type' => $child->code,
            'service' => 'Medical Consultation', 'consultation_date' => '2026-11-10']);
        DB::table('appointments')->insert(['user_id' => $profile->user_id, 'service' => 'Medical Consultation', 'date' => '2026-11-10', 'status' => 'Completed']);
        $controller->destroy($type);
        // Includes older completed consultations without needing a write-side backfill.
        $report = app(\App\Services\MarClearanceIssuanceService::class)->issuancesForReportPeriod('2026-11-01', '2026-11-30');
        $rows = app(\App\Services\MarClearanceReportRows::class)->build(MarClearanceType::withTrashed()->with('subcategories')->get(), $report);
        $this->assertCount(1, $rows);
        $this->assertCount(1, $rows->first()['rows']);
        $this->assertSame('Fever', $rows->first()['rows']->first()['name']);
        $this->assertSame(1, $rows->first()['rows']->first()['student']);
    }

    public function test_quick_add_category_and_type_return_choices_with_a_default_and_keep_settings_permission(): void
    {
        $profile = $this->patient(); $actor = $this->actor();
        $categoryResponse = app(\App\Http\Controllers\HealthFormCategoryController::class)->store(
            Request::create('/', 'POST', ['name' => 'Practice Teaching', 'audiences' => ['student']], [], [], ['HTTP_ACCEPT' => 'application/json'])
        );
        $this->assertSame(201, $categoryResponse->getStatusCode());
        $id = $categoryResponse->getData(true)['category']['id'];
        $response = app(\App\Http\Controllers\MarClearanceTypeController::class)->store(
            Request::create('/', 'POST', ['name' => 'Teaching Clearance', 'count_placement' => 'parent',
                'source_key' => 'student_health_form_category', 'source_category_id' => $id], [], [], ['HTTP_ACCEPT' => 'application/json'])
        );
        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame($response->getData(true)['purpose_value'], $this->service()->defaultPurposeValue('student', $profile, 'Practice Teaching'));
        $this->assertContains('Teaching Clearance', $this->service()->purposes('student', $profile));
        foreach (['mar-clearance-types.store', 'health-form-categories.store', 'mar-clearance-types.report-names'] as $name) {
            $this->assertContains('module.permission:settings.medical', app('router')->getRoutes()->getByName($name)->gatherMiddleware());
        }
    }

    public function test_mar_pdf_template_hides_empty_rows_and_clinic_document_services(): void
    {
        $type = MarClearanceType::create(['code' => 'pdf_ojt', 'name' => 'On the Job Training', 'report_name' => 'OJT Clearance', 'is_active' => true]);
        $blank = MarClearanceType::create(['code' => 'pdf_empty', 'name' => 'Empty Annual Clearance', 'is_active' => true]);
        $record = new MarClearanceIssuance(['clearance_type_id' => $type->id, 'user_type' => 'Student']);
        $counts = ['student' => 0, 'faculty' => 0, 'admin' => 0, 'dependent' => 0];
        $summary = ['referrals' => [], 'clinic_document_services' => $counts, 'other_services' => $counts, 'online_consultations' => []];
        $payload = ['type' => 'mar', 'title' => 'MAR Test', 'monthFilter' => '2026-11', 'dateTo' => '2026-11-30',
            'isPdf' => true, 'data' => collect(), 'marClearanceTypes' => MarClearanceType::with('subcategories')->get(),
            'marClearanceIssuances' => collect([$record]), 'marServiceSummary' => $summary];
        $html = view('admin.reports.print-reports', $payload)->render();
        $this->assertStringContainsString('A. OJT Clearance', $html);
        $this->assertStringNotContainsString('Empty Annual Clearance', $html);
        $this->assertStringNotContainsString('Clinic Document Services', $html);
        $payload['marServiceSummary']['clinic_document_services']['faculty'] = 1;
        $html = view('admin.reports.print-reports', $payload)->render();
        $this->assertStringContainsString('A. Clinic Document Services', $html);
        $this->assertStringContainsString('B. Other Services', $html);
        $pdf = Pdf::loadView('admin.reports.print-reports', $payload)->setPaper('a4', 'portrait');
        $this->assertStringStartsWith('%PDF-', $pdf->output());
        $this->assertGreaterThan(0, $pdf->getDomPDF()->getCanvas()->get_page_count());
    }

    public function test_clearance_history_migration_can_add_and_rollback_columns_in_isolated_database(): void
    {
        foreach (['mar_clearance_types', 'mar_clearance_subcategories'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['deleted_at', 'report_name']));
        }
        $migration = require base_path('database/migrations/2026_11_27_000001_preserve_removed_clearance_types.php');
        $migration->up();
        foreach (['mar_clearance_types', 'mar_clearance_subcategories'] as $name) {
            $this->assertTrue(Schema::hasColumns($name, ['deleted_at', 'report_name']));
        }
        $migration->down();
        $this->assertFalse(Schema::hasColumn('mar_clearance_types', 'deleted_at'));
    }

    public function test_employee_doctor_review_approval_saves_its_certificate_with_the_employee_category(): void
    {
        [, , $actor] = $this->prepareStudentReview();
        $columns = array_merge(\App\Services\EmployeeHealthFormHistoryService::ASSESSMENT_FIELDS,
            ['employee_number', 'submission_status', 'documents_valid', 'pending_reason', 'resubmission_required_fields', 'resubmission_requested_at',
                'verified_at', 'certified_at', 'approved_by_user_id', 'staff_health_form_pdf_path', 'school_year']);
        Schema::table('health_profile_emp', function (Blueprint $table) use ($columns) { foreach ($columns as $column) $table->text($column)->nullable(); });
        Schema::create('health_profile_correction_requests', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('user_id')->nullable(); $table->unsignedBigInteger('employee_health_profile_id'); $table->string('type'); $table->string('status');
            $table->timestamp('reviewed_at')->nullable(); $table->unsignedBigInteger('reviewed_by_user_id')->nullable(); $table->timestamps();
        });
        $profile = $this->patient('employee', 'Annual Medical Clearance');
        $profile->forceFill(['employee_number' => 'EMP-1', 'clearance_status' => 'For Verification'])->save();
        $submission = HealthFormSubmission::where('employee_health_profile_id', $profile->id)->first();
        $submission->forceFill(['status' => 'submitted', 'approved_at' => null])->save();
        $openedAt = now()->subMinutes(15)->toIso8601String();
        $submission->update(['profile_snapshot' => array_merge($submission->profile_snapshot ?: [], ['review_timing' => ['opened_at' => $openedAt]])]);
        $this->mock(\App\Services\EmployeeHealthFormPdfService::class)->shouldReceive('generate')->once()->andReturnUsing(function ($record) {
            $record->forceFill(['staff_health_form_pdf_path' => 'employee-final-form.pdf'])->save(); return 'employee-final-form.pdf';
        });
        $this->mock(\App\Services\MarClearanceIssuanceService::class)->makePartial()->shouldReceive('syncApprovedEmployeeHealthProfile')->once();
        $this->mock(\App\Services\StudentNotificationMailer::class)->shouldReceive('sendHealthRecordNotice')->once()->andReturn(['status' => 'skipped']);
        $request = Request::create('/', 'POST', ['issue_medical_clearance' => true, 'medical_clearance' => $this->input(['purpose' => 'Annual Medical Clearance'])]);
        $request->setUserResolver(fn () => $actor);
        $response = (new \ReflectionMethod(\App\Http\Controllers\WalkInController::class, 'approveEmployeeHealthProfile'))->invoke(
            app(\App\Http\Controllers\WalkInController::class), $request, [], 'EMP-1', 'Fully Cleared', false, false, [], [], 'No Findings / Normal', '', '', '');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('approved', $submission->fresh()->status);
        $this->assertSame('Fully Cleared', $profile->fresh()->clearance_status);
        $this->assertSame($openedAt, data_get($submission->fresh()->profile_snapshot, 'review_timing.opened_at'));
        $this->assertSame(1, IssuedMedicalClearance::count());
        $document = IssuedMedicalClearance::first();
        $this->assertSame('employee', $document->record_type);
        $this->assertSame('Annual Medical Clearance', $document->purpose);
        $this->assertSame($submission->id, $document->health_form_submission_id);
        $this->assertStringContainsString('/employee/'.$profile->id.'/', $response->getData(true)['medical_clearance_url']);
    }
}
