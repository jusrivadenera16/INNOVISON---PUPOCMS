<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminController;
use App\Http\Controllers\InventoryAppointmentLookupController;
use App\Models\{ActivityLog, Appointment, AppointmentInventoryIssuance, InventoryMovement, Item, User};
use App\Services\AppointmentInventoryDispensing;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB, Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryAppointmentIssuanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('status')->nullable();
            $table->string('student_number')->nullable(); $table->string('student_id')->nullable();
            $table->string('reference_number')->nullable(); $table->softDeletes();
        });
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Synthetic patient'], ['id' => 2, 'name' => 'Synthetic issuer'],
        ]);
        foreach ([new Appointment(), new Item(), new InventoryMovement(), new ActivityLog()] as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                $newInventoryAuditFields = $model instanceof InventoryMovement
                    ? ['patient_type', 'patient_name', 'patient_identifier_type', 'patient_identifier', 'appointment_reference', 'request_token']
                    : [];
                foreach (array_diff($model->getFillable(), ['id', 'created_at', 'updated_at', 'deleted_at', ...$newInventoryAuditFields]) as $column) {
                    $table->text($column)->nullable();
                }
                $table->timestamps();
                $table->softDeletes();
            });
        }
        (require database_path('migrations/2026_12_09_000001_add_patient_snapshots_to_inventory_movements.php'))->up();
        (require database_path('migrations/2026_12_04_000002_create_appointment_inventory_issuances_table.php'))->up();
        DB::table('appointments')->insert([
            'id' => 20, 'user_id' => 1, 'name' => 'Synthetic patient', 'apt_id' => 'OAPT-SYNTHETIC',
            'status' => 'Approved', 'date' => '2026-12-04', 'time' => '09:00:00', 'service' => 'General Consultation',
        ]);
        DB::table('items')->insert(['id' => 30, 'name' => 'Synthetic medicine', 'category' => 'Medicine', 'unit' => 'tablet', 'quantity' => 20, 'consumed' => 0]);
        $this->actingAs(User::findOrFail(2));
    }

    private function issue(array $overrides = []): void
    {
        $request = Request::create('/admin/inventory/30/issue', 'POST', array_replace([
            'issue_quantity' => 3, 'date_consumed' => now()->toDateString(),
            'issue_reason' => 'Dispensed to Patient', 'issue_request_token' => (string) Str::uuid(),
            'issue_appointment_id' => 20, 'issue_patient_type' => 'appointment', 'issue_patient_record_id' => 20,
        ], $overrides));
        app(AdminController::class)->issueStock(30, $request);
    }

    public function test_approved_appointment_gets_a_snapshot_and_stock_is_deducted_once_without_a_consultation(): void
    {
        $this->issue();
        $snapshot = AppointmentInventoryIssuance::firstOrFail();
        $this->assertSame(20, $snapshot->appointment_id);
        $this->assertSame('Synthetic medicine', $snapshot->item_name);
        $this->assertSame('3.000000', $snapshot->quantity);
        $this->assertSame('tablet', $snapshot->unit);
        $this->assertSame(17.0, (float) Item::find(30)->quantity);
        $this->assertSame(3.0, (float) Item::find(30)->consumed);
        $this->assertSame('Approved', Appointment::find(20)->status);
        $this->assertNull(Appointment::find(20)->consultation_id);
        $this->assertSame(1, InventoryMovement::count());
        $this->assertSame('Synthetic patient', InventoryMovement::first()->patient_name);
        $this->assertSame('Appointment patient', InventoryMovement::first()->patient_type);
        $this->assertSame('OAPT-SYNTHETIC', InventoryMovement::first()->appointment_reference);
        $this->assertFalse(Schema::hasTable('health_profiles'));
    }

    public function test_patient_snapshot_fields_are_encrypted_when_health_data_encryption_is_enabled(): void
    {
        config([
            'health_data_encryption.enabled' => true,
            'health_data_encryption.key' => 'base64:'.base64_encode(str_repeat('i', 32)),
        ]);

        $this->issue();

        $raw = DB::table('inventory_movements')->first();
        $this->assertNotSame('Synthetic patient', $raw->patient_name);
        $this->assertNotSame('Appointment patient', $raw->patient_type);
        $this->assertSame('Synthetic patient', InventoryMovement::firstOrFail()->patient_name);
    }

    public function test_completed_appointment_is_eligible_and_remains_completed(): void
    {
        DB::table('appointments')->where('id', 20)->update(['status' => 'Completed']);
        $this->issue();
        $this->assertSame(1, AppointmentInventoryIssuance::count());
        $this->assertSame('Completed', Appointment::find(20)->status);
    }

    public function test_supply_issuance_is_saved_as_a_supply_snapshot(): void
    {
        DB::table('items')->where('id', 30)->update(['name' => 'Synthetic gauze', 'category' => 'Supplies', 'unit' => 'pcs']);
        $this->issue();
        $this->assertSame('Supplies', AppointmentInventoryIssuance::first()->item_category);
        $this->assertSame('Synthetic gauze', AppointmentInventoryIssuance::first()->item_name);
        $this->assertSame('pcs', AppointmentInventoryIssuance::first()->unit);
    }

    public function test_optional_patient_and_other_reasons_keep_stock_only_issuance_working(): void
    {
        Schema::drop('appointment_inventory_issuances');
        $this->issue(['issue_appointment_id' => null, 'issue_patient_type' => null, 'issue_patient_record_id' => null]);
        $this->issue(['issue_appointment_id' => null, 'issue_patient_type' => null, 'issue_patient_record_id' => null, 'issue_reason' => 'Clinic Usage']);
        $this->assertSame(14.0, (float) Item::find(30)->quantity);
        $this->assertSame(2, InventoryMovement::count());
    }

    public function test_typed_but_unselected_patient_search_cannot_be_saved_as_anonymous_dispensing(): void
    {
        try {
            $this->issue([
                'issue_appointment_id' => null,
                'issue_patient_type' => null,
                'issue_patient_record_id' => null,
                'issue_patient_query' => 'Clinic Student Example',
            ]);
            $this->fail('Unselected patient query was silently treated as no patient.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('issue_patient_record_id', $exception->errors());
        }
        $this->assertSame(20.0, (float) Item::find(30)->quantity);
        $this->assertSame(0, InventoryMovement::count());
    }

    public function test_invalid_or_changed_appointment_status_never_deducts_stock(): void
    {
        foreach (['Pending', 'Cancelled', 'Missed', 'Rejected', 'Expired', 'Scheduled'] as $status) {
            DB::table('appointments')->where('id', 20)->update(['status' => $status]);
            try { $this->issue(); $this->fail('Ineligible appointment was accepted.'); }
            catch (ValidationException $exception) { $this->assertTrue(isset($exception->errors()['issue_patient_record_id']) || isset($exception->errors()['issue_appointment_id'])); }
        }
        try { $this->issue(['issue_appointment_id' => 999]); $this->fail('Unknown appointment accepted.'); }
        catch (ValidationException $exception) { $this->assertTrue(isset($exception->errors()['issue_patient_record_id']) || isset($exception->errors()['issue_appointment_id'])); }
        $this->assertSame(20.0, (float) Item::find(30)->quantity);
        $this->assertSame(0, InventoryMovement::count());
        $this->assertSame(0, AppointmentInventoryIssuance::count());
    }

    public function test_patient_link_is_rejected_for_clinic_usage(): void
    {
        try { $this->issue(['issue_reason' => 'Clinic Usage']); $this->fail('Unrelated reason accepted a patient link.'); }
        catch (ValidationException $exception) { $this->assertTrue(isset($exception->errors()['issue_patient_type']) || isset($exception->errors()['issue_appointment_id'])); }
        $this->assertSame(20.0, (float) Item::find(30)->quantity);
    }

    public function test_conversion_records_dispensed_units_not_fractional_stock_units(): void
    {
        DB::table('items')->where('id', 30)->update(['unit' => 'box', 'dispensing_unit' => 'tablet', 'units_per_stock_unit' => 100]);
        $this->issue();
        $this->assertSame(19.97, (float) Item::find(30)->quantity);
        $this->assertSame('3.000000', AppointmentInventoryIssuance::first()->quantity);
        $this->assertSame('tablet', AppointmentInventoryIssuance::first()->unit);
        $this->assertSame(-0.03, (float) InventoryMovement::first()->quantity);
    }

    public function test_matching_packaged_units_can_be_issued_one_to_one(): void
    {
        DB::table('items')->where('id', 30)->update([
            'unit' => 'Sachet',
            'dispensing_unit' => 'sachet',
            'units_per_stock_unit' => 1,
        ]);

        $this->issue(['issue_quantity' => 3]);

        $this->assertSame(17.0, (float) Item::find(30)->quantity);
        $this->assertSame(3.0, (float) Item::find(30)->consumed);
        $this->assertSame('3.000000', AppointmentInventoryIssuance::first()->quantity);
        $this->assertSame('sachet', AppointmentInventoryIssuance::first()->unit);
        $this->assertSame(-3.0, (float) InventoryMovement::first()->quantity);
    }

    public function test_packaged_units_that_differ_are_still_blocked_without_a_real_conversion(): void
    {
        DB::table('items')->where('id', 30)->update([
            'unit' => 'sachet',
            'dispensing_unit' => 'piece',
            'units_per_stock_unit' => 1,
        ]);

        try {
            $this->issue();
            $this->fail('Different units with a 1:1 factor must not be treated as equivalent.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('issue_quantity', $exception->errors());
        }

        $this->assertSame(20.0, (float) Item::find(30)->quantity);
        $this->assertSame(0, InventoryMovement::count());
    }

    public function test_durable_duplicate_protection_survives_cache_expiry(): void
    {
        $token = (string) Str::uuid();
        $this->issue(['issue_request_token' => $token]);
        Cache::flush();
        try { $this->issue(['issue_request_token' => $token]); $this->fail('Duplicate accepted.'); }
        catch (ValidationException $exception) { $this->assertTrue(isset($exception->errors()['issue_patient_record_id']) || isset($exception->errors()['issue_appointment_id'])); }
        $this->assertSame(17.0, (float) Item::find(30)->quantity);
        $this->assertSame(1, AppointmentInventoryIssuance::count());
        $this->assertSame(1, InventoryMovement::count());
    }

    public function test_insufficient_stock_or_movement_failure_rolls_back_snapshot_and_stock(): void
    {
        try { $this->issue(['issue_quantity' => 99]); $this->fail('Over issue accepted.'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('issue_quantity', $exception->errors()); }
        Schema::drop('inventory_movements');
        try { $this->issue(); $this->fail('Patient-linked issuance accepted without its audit schema.'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('issue_patient_type', $exception->errors()); }
        $this->assertSame(20.0, (float) Item::find(30)->quantity);
        $this->assertSame(0, AppointmentInventoryIssuance::count());
    }

    public function test_snapshot_survives_item_rename_and_deletion(): void
    {
        $this->issue();
        DB::table('items')->where('id', 30)->update(['name' => 'Changed', 'unit' => 'capsule']);
        $this->assertSame('Synthetic medicine', AppointmentInventoryIssuance::first()->item_name);
        Item::find(30)->delete();
        $this->assertNull(AppointmentInventoryIssuance::first()->item_id);
        $this->assertSame('tablet', AppointmentInventoryIssuance::first()->unit);
    }

    public function test_lookup_is_limited_searchable_and_excludes_ineligible_and_deleted_patients(): void
    {
        for ($id = 21; $id <= 43; $id++) {
            DB::table('appointments')->insert(['id' => $id, 'user_id' => 1, 'name' => 'Another synthetic', 'apt_id' => 'OAPT-'.$id, 'status' => 'Completed', 'date' => '2026-12-04']);
        }
        DB::table('appointments')->insert(['id' => 50, 'user_id' => 1, 'name' => 'Pending excluded', 'status' => 'Pending']);
        $lookup = fn ($q = '') => app(InventoryAppointmentLookupController::class)(Request::create('/lookup', 'GET', ['q' => $q]), app(AppointmentInventoryDispensing::class))->getData(true);
        $this->assertSame(['patients' => [], 'has_more' => false], $lookup());
        $this->assertSame(['patients' => [], 'has_more' => false], $lookup('   '));
        $data = $lookup('synthetic');
        $this->assertCount(20, $data['patients']);
        $this->assertTrue($data['has_more']);
        $found = $lookup('OAPT-SYNTHETIC')['patients'];
        $this->assertCount(1, $found);
        $this->assertSame('appointment', $found[0]['record_type']);
        $this->assertCount(0, $lookup('Pending excluded')['patients']);
        $this->assertCount(0, $lookup('%')['patients']);
        DB::table('users')->where('id', 1)->delete();
        $this->assertCount(0, $lookup('synthetic')['patients']);
        try { $this->issue(); $this->fail('Deleted patient accepted.'); }
        catch (ValidationException $exception) { $this->assertTrue(isset($exception->errors()['issue_patient_record_id']) || isset($exception->errors()['issue_appointment_id'])); }
    }

    public function test_patient_without_an_appointment_can_be_found_and_saved_on_inventory_history(): void
    {
        DB::table('users')->insert(['id' => 3, 'name' => 'Clinic Student Example', 'student_number' => 'STU-2026-77']);
        Schema::create('health_profiles', function (Blueprint $table) {
            $table->id(); $table->foreignId('user_id'); $table->string('student_number')->nullable();
            $table->string('reference_number')->nullable(); $table->string('student_id')->nullable();
            $table->string('health_form_category')->nullable(); $table->timestamps();
        });
        DB::table('health_profiles')->insert([
            'id' => 70, 'user_id' => 3, 'student_number' => 'STU-2026-77', 'health_form_category' => 'student',
        ]);

        $response = app(InventoryAppointmentLookupController::class)(
            Request::create('/lookup', 'GET', ['q' => 'STU-2026-77']),
            app(AppointmentInventoryDispensing::class)
        );
        $patient = $response->getData(true)['patients'][0];
        $this->assertSame('student', $patient['record_type']);
        $this->assertSame('Clinic Student Example', $patient['name']);
        $this->assertSame('STU-2026-77', $patient['identifier']);
        $this->assertSame([], $patient['appointments']);

        $requestToken = (string) Str::uuid();
        $this->issue([
            'issue_appointment_id' => null,
            'issue_patient_type' => 'student',
            'issue_patient_record_id' => 70,
            'issue_request_token' => $requestToken,
        ]);

        $movement = InventoryMovement::firstOrFail();
        $this->assertSame('Clinic Student Example', $movement->patient_name);
        $this->assertSame('Student', $movement->patient_type);
        $this->assertSame('Student Number', $movement->patient_identifier_type);
        $this->assertSame('STU-2026-77', $movement->patient_identifier);
        $this->assertNull($movement->appointment_reference);
        $this->assertSame(0, AppointmentInventoryIssuance::count());

        Cache::flush();
        try {
            $this->issue([
                'issue_appointment_id' => null,
                'issue_patient_type' => 'student',
                'issue_patient_record_id' => 70,
                'issue_request_token' => $requestToken,
            ]);
            $this->fail('Patient-only issuance was accepted twice after the cache was cleared.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('issue_request_token', $exception->errors());
        }
        $this->assertSame(17.0, (float) Item::find(30)->quantity);
        $this->assertSame(1, InventoryMovement::count());
    }

    public function test_employee_and_dependent_records_are_searchable_by_existing_identifiers(): void
    {
        DB::table('users')->insert([
            ['id' => 3, 'name' => 'Clinic Employee Example'],
            ['id' => 4, 'name' => 'Clinic Dependent Example'],
        ]);
        Schema::create('health_profile_emp', function (Blueprint $table) {
            $table->id(); $table->foreignId('user_id'); $table->string('employee_number')->nullable();
            $table->string('id_number')->nullable(); $table->string('name')->nullable();
            $table->string('first_name')->nullable(); $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable(); $table->string('suffix_name')->nullable();
            $table->softDeletes(); $table->timestamps();
        });
        Schema::create('dependents_profiles', function (Blueprint $table) {
            $table->id(); $table->foreignId('user_id'); $table->string('id_number')->nullable();
            $table->string('first_name')->nullable(); $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable(); $table->string('suffix_name')->nullable(); $table->timestamps();
        });
        DB::table('health_profile_emp')->insert([
            'id' => 80, 'user_id' => 3, 'employee_number' => 'EMP-0080', 'name' => 'Clinic Employee Example',
        ]);
        DB::table('dependents_profiles')->insert([
            'id' => 90, 'user_id' => 4, 'id_number' => 'DEP-0090', 'first_name' => 'Clinic', 'last_name' => 'Dependent Example',
        ]);

        $lookup = fn (string $query) => app(InventoryAppointmentLookupController::class)(
            Request::create('/lookup', 'GET', ['q' => $query]),
            app(AppointmentInventoryDispensing::class)
        )->getData(true)['patients'];

        $employee = $lookup('EMP-0080')[0];
        $dependent = $lookup('DEP-0090')[0];
        $this->assertSame('employee', $employee['record_type']);
        $this->assertSame('Employee Number', $employee['identifier_type']);
        $this->assertSame('dependent', $dependent['record_type']);
        $this->assertSame('ID Number', $dependent['identifier_type']);
    }

    public function test_lookup_route_requires_inventory_issuance_permission(): void
    {
        $route = app('router')->getRoutes()->getByName('admin.inventory.issuance-appointments');
        $this->assertContains('module.permission:inventory.issue_stock', $route->gatherMiddleware());
        $this->assertContains('admin.guard', $route->gatherMiddleware());
    }

    public function test_inactive_clinic_account_is_excluded_from_search_and_issuance(): void
    {
        Schema::create('admin_hub', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id'); $table->string('status'); });
        DB::table('users')->where('id', 1)->update(['status' => 'inactive']);
        DB::table('admin_hub')->insert(['user_id' => 1, 'status' => 'inactive']);
        $this->assertSame(0, app(AppointmentInventoryDispensing::class)->eligibleAppointments()->count());
        try { $this->issue(); $this->fail('Inactive patient accepted.'); }
        catch (ValidationException $exception) { $this->assertTrue(isset($exception->errors()['issue_patient_record_id']) || isset($exception->errors()['issue_appointment_id'])); }
        $this->assertSame(20.0, (float) Item::find(30)->quantity);
    }

    public function test_missing_migration_rejects_only_linked_issuance(): void
    {
        Schema::drop('appointment_inventory_issuances');
        try { $this->issue(); $this->fail('Missing snapshot schema accepted.'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('issue_appointment_id', $exception->errors()); }
        $response = app(InventoryAppointmentLookupController::class)(Request::create('/lookup', 'GET', ['q' => 'synthetic']), app(AppointmentInventoryDispensing::class));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertNotEmpty($response->getData(true)['patients']);
        $this->assertSame(20.0, (float) Item::find(30)->quantity);
    }
}
