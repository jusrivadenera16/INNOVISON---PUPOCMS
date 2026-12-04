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
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->string('name'); $table->softDeletes(); });
        DB::table('users')->insert([['id' => 1, 'name' => 'Synthetic patient'], ['id' => 2, 'name' => 'Synthetic issuer']]);
        foreach ([new Appointment(), new Item(), new InventoryMovement(), new ActivityLog()] as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                foreach (array_diff($model->getFillable(), ['id', 'created_at', 'updated_at', 'deleted_at']) as $column) {
                    $table->text($column)->nullable();
                }
                $table->timestamps();
                $table->softDeletes();
            });
        }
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
            'issue_appointment_id' => 20,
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
        $this->assertStringContainsString('OAPT-SYNTHETIC', InventoryMovement::first()->notes);
        $this->assertFalse(Schema::hasTable('health_profiles'));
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
        $this->issue(['issue_appointment_id' => null]);
        $this->issue(['issue_appointment_id' => null, 'issue_reason' => 'Clinic Usage']);
        $this->assertSame(14.0, (float) Item::find(30)->quantity);
        $this->assertSame(2, InventoryMovement::count());
    }

    public function test_invalid_or_changed_appointment_status_never_deducts_stock(): void
    {
        foreach (['Pending', 'Cancelled', 'Missed', 'Rejected', 'Expired', 'Scheduled'] as $status) {
            DB::table('appointments')->where('id', 20)->update(['status' => $status]);
            try { $this->issue(); $this->fail('Ineligible appointment was accepted.'); }
            catch (ValidationException $exception) { $this->assertArrayHasKey('issue_appointment_id', $exception->errors()); }
        }
        try { $this->issue(['issue_appointment_id' => 999]); $this->fail('Unknown appointment accepted.'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('issue_appointment_id', $exception->errors()); }
        $this->assertSame(20.0, (float) Item::find(30)->quantity);
        $this->assertSame(0, InventoryMovement::count());
        $this->assertSame(0, AppointmentInventoryIssuance::count());
    }

    public function test_patient_link_is_rejected_for_clinic_usage(): void
    {
        try { $this->issue(['issue_reason' => 'Clinic Usage']); $this->fail('Unrelated reason accepted a patient link.'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('issue_appointment_id', $exception->errors()); }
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
        catch (ValidationException $exception) { $this->assertArrayHasKey('issue_appointment_id', $exception->errors()); }
        $this->assertSame(17.0, (float) Item::find(30)->quantity);
        $this->assertSame(1, AppointmentInventoryIssuance::count());
        $this->assertSame(1, InventoryMovement::count());
    }

    public function test_insufficient_stock_or_movement_failure_rolls_back_snapshot_and_stock(): void
    {
        try { $this->issue(['issue_quantity' => 99]); $this->fail('Over issue accepted.'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('issue_quantity', $exception->errors()); }
        Schema::drop('inventory_movements');
        try { $this->issue(); $this->fail('Missing movement table accepted.'); }
        catch (\Illuminate\Database\QueryException $exception) { $this->assertStringContainsString('inventory_movements', $exception->getMessage()); }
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
        $this->assertSame(['appointments' => [], 'has_more' => false], $lookup());
        $this->assertSame(['appointments' => [], 'has_more' => false], $lookup('   '));
        $data = $lookup('synthetic');
        $this->assertCount(20, $data['appointments']);
        $this->assertTrue($data['has_more']);
        $found = $lookup('OAPT-SYNTHETIC')['appointments'];
        $this->assertCount(1, $found);
        $this->assertSame(['id', 'name', 'reference', 'date', 'time', 'service', 'status'], array_keys($found[0]));
        $this->assertCount(0, $lookup('Pending excluded')['appointments']);
        $this->assertCount(0, $lookup('%')['appointments']);
        DB::table('users')->where('id', 1)->delete();
        $this->assertCount(0, $lookup('synthetic')['appointments']);
        try { $this->issue(); $this->fail('Deleted patient accepted.'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('issue_appointment_id', $exception->errors()); }
    }

    public function test_lookup_route_requires_inventory_issuance_permission(): void
    {
        $route = app('router')->getRoutes()->getByName('admin.inventory.issuance-appointments');
        $this->assertContains('module.permission:inventory.issue_stock', $route->gatherMiddleware());
        $this->assertContains('admin.guard', $route->gatherMiddleware());
    }

    public function test_inactive_clinic_account_is_excluded_from_search_and_issuance(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('status')->nullable());
        Schema::create('admin_hub', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id'); $table->string('status'); });
        DB::table('users')->where('id', 1)->update(['status' => 'inactive']);
        DB::table('admin_hub')->insert(['user_id' => 1, 'status' => 'inactive']);
        $this->assertSame(0, app(AppointmentInventoryDispensing::class)->eligibleAppointments()->count());
        try { $this->issue(); $this->fail('Inactive patient accepted.'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('issue_appointment_id', $exception->errors()); }
        $this->assertSame(20.0, (float) Item::find(30)->quantity);
    }

    public function test_missing_migration_rejects_only_linked_issuance(): void
    {
        Schema::drop('appointment_inventory_issuances');
        try { $this->issue(); $this->fail('Missing snapshot schema accepted.'); }
        catch (ValidationException $exception) { $this->assertArrayHasKey('issue_appointment_id', $exception->errors()); }
        $response = app(InventoryAppointmentLookupController::class)(Request::create('/lookup', 'GET', ['q' => 'synthetic']), app(AppointmentInventoryDispensing::class));
        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame(20.0, (float) Item::find(30)->quantity);
    }
}
