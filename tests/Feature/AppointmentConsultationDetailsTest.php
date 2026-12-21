<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminController;
use App\Models\{ActivityLog, Appointment, ClinicServiceOption, Consultation, ConsultationMedicine, ConsultationSupply, Item, MarClearanceSubcategory, MarClearanceType, MedicalConditions, User};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class AppointmentConsultationDetailsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::connection()->getPdo()->sqliteCreateFunction('TIMESTAMP', fn ($date, $time) => $date.' '.$time, 2);
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->string('name'); });
        DB::table('users')->insert([['id' => 1, 'name' => 'Synthetic patient'], ['id' => 2, 'name' => 'Synthetic clinician']]);
        foreach ([new Appointment(), new Consultation(), new ConsultationMedicine(), new ConsultationSupply(), new Item(), new MedicalConditions(), new ActivityLog(), new MarClearanceType(), new MarClearanceSubcategory(), new ClinicServiceOption()] as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model) {
                $table->id();
                foreach (array_diff($model->getFillable(), ['id', 'created_at', 'updated_at', 'deleted_at']) as $column) {
                    $table->text($column)->nullable();
                }
                $table->timestamps();
                $table->softDeletes();
            });
        }
        foreach (['healthProfile', 'healthProfileStaff', 'employeeHealthProfile', 'dependentProfile'] as $relation) {
            $tableName = (new User())->{$relation}()->getRelated()->getTable();
            if (Schema::hasTable($tableName)) {
                continue;
            }
            Schema::create($tableName, function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id'); $table->softDeletes(); });
        }
        DB::table('consultations')->insert([
            'id' => 10, 'user_id' => 1, 'attending_staff_id' => 2, 'attending_staff_name' => 'Saved clinician name',
            'consultation_date' => '2026-11-29', 'time_in' => '09:10:00', 'time_out' => '09:25:00',
            'service' => 'General Consultation', 'consultation_source' => 'walkin',
            'reason_for_visit' => 'Consultation concern', 'comments' => 'Consultation assessment only',
            'height' => '5.6', 'weight' => '143', 'temperature' => '36.5', 'blood_pressure' => '120/80',
            'pulse_rate' => '72', 'respiratory_rate' => '18', 'covid_status' => 'No',
            'certificate_type' => 'medical_clearance', 'certificate_details' => 'Synthetic clearance',
            'referral_type' => 'others', 'referral_details' => 'Synthetic referral',
        ]);
        DB::table('appointments')->insert([
            'id' => 20, 'user_id' => 1, 'consultation_id' => 10, 'status' => 'Completed', 'type' => 'walkin',
            'service' => 'General Consultation', 'date' => '2026-11-29', 'time' => '09:00:00',
            'reason' => 'Booking concern', 'remarks' => 'Appointment remarks only',
        ]);
    }

    private function appointment(): Appointment
    {
        return app(AdminController::class)->appointments()->getData()['appointments']->firstWhere('id', 20);
    }

    public function test_appointment_summary_paginates_recent_history_and_keeps_active_queue(): void
    {
        $today = now()->toDateString();
        $oldDate = now()->subYears(2)->toDateString();
        $rows = [];
        for ($id = 30; $id < 55; $id++) {
            $rows[] = ['id' => $id, 'status' => 'Completed', 'type' => 'online',
                'service' => 'General Consultation', 'date' => $today, 'time' => '10:00:00'];
        }
        $rows[] = ['id' => 70, 'status' => 'Completed', 'type' => 'online',
            'service' => 'General Consultation', 'date' => $oldDate, 'time' => '10:00:00'];
        $rows[] = ['id' => 71, 'status' => 'Approved', 'type' => 'online',
            'service' => 'General Consultation', 'date' => now()->addDay()->toDateString(), 'time' => '10:00:00'];
        DB::table('appointments')->insert($rows);

        $data = app(AdminController::class)->appointments()->getData();
        $this->assertSame(26, $data['summaryPage']->total());
        $this->assertCount(20, $data['summaryPage']->items());
        $this->assertNotNull($data['appointments']->firstWhere('id', 71));
        $this->assertNull($data['appointments']->firstWhere('id', 70));

        app()->instance('request', \Illuminate\Http\Request::create('/admin/appointments', 'GET', ['page' => 2]));
        $secondPage = app(AdminController::class)->appointments()->getData();
        $this->assertSame(26, $secondPage['summaryPage']->total());
        $this->assertCount(6, $secondPage['summaryPage']->items());

        app()->instance('request', \Illuminate\Http\Request::create('/admin/appointments', 'GET', [
            'date_from' => $oldDate, 'date_to' => $oldDate, 'type' => 'online',
            'service' => 'General Consultation', 'status' => 'Completed',
        ]));
        $filtered = app(AdminController::class)->appointments()->getData();
        $this->assertSame(1, $filtered['summaryPage']->total());
        $this->assertSame(70, $filtered['summaryPage']->first()->id);
        $this->assertNotNull($filtered['appointments']->firstWhere('id', 71));

        app()->instance('request', \Illuminate\Http\Request::create('/admin/appointments', 'GET', [
            'date_from' => $oldDate, 'date_to' => $oldDate, 'type' => 'walkin',
            'service' => 'General Consultation', 'status' => 'Completed',
        ]));
        $this->assertSame(0, app(AdminController::class)->appointments()->getData()['summaryPage']->total());
    }

    public function test_inventory_issuance_displays_on_approved_appointment_without_fabricating_a_consultation(): void
    {
        (require database_path('migrations/2026_12_04_000002_create_appointment_inventory_issuances_table.php'))->up();
        DB::table('appointments')->where('id', 20)->update(['status' => 'Approved', 'consultation_id' => null]);
        DB::table('appointment_inventory_issuances')->insert([
            'appointment_id' => 20, 'item_name' => 'Snapshot medicine', 'item_category' => 'Medicine',
            'quantity' => 2, 'unit' => 'tablet', 'issued_on' => '2026-12-04', 'request_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);
        $appointment = $this->appointment();
        $this->assertNull($appointment->consultation_details_payload);
        $this->assertSame(['Snapshot medicine - 2 tablet (Issued Dec 04, 2026)'], $appointment->inventory_dispensing_payload['medicines']);
        $this->assertSame([], $appointment->inventory_dispensing_payload['supplies']);
        DB::table('appointments')->where('id', 20)->update(['status' => 'Completed', 'consultation_id' => 10]);
        DB::table('consultation_supplies')->insert(['consultation_id' => 10, 'supply' => 'Consultation supply', 'quantity' => 1, 'unit' => 'pcs']);
        $appointment = $this->appointment();
        $this->assertSame(['Consultation supply - 1 pcs'], $appointment->consultation_details_payload['supplies']);
        $this->assertCount(1, $appointment->inventory_dispensing_payload['medicines']);
    }

    public function test_summary_search_matches_medical_condition_and_actual_issued_items_only(): void
    {
        (require database_path('migrations/2026_12_04_000002_create_appointment_inventory_issuances_table.php'))->up();
        DB::table('medical_conditions')->insert(['id' => 5, 'name' => 'Wound Care']);
        DB::table('consultations')->where('id', 10)->update(['medical_condition_id' => 5]);
        DB::table('consultation_medicines')->insert([
            'consultation_id' => 10, 'medicine' => 'Prescribed Only', 'quantity' => 1, 'unit' => 'tablet',
        ]);
        DB::table('appointment_inventory_issuances')->insert([
            ['appointment_id' => 20, 'item_name' => 'Sterile Bandage', 'item_category' => 'Supply',
                'quantity' => 1, 'unit' => 'piece', 'issued_on' => '2026-11-29', 'request_token' => (string) \Illuminate\Support\Str::uuid()],
            ['appointment_id' => 20, 'item_name' => 'Sterile Bandage', 'item_category' => 'Supply',
                'quantity' => 1, 'unit' => 'piece', 'issued_on' => '2026-11-29', 'request_token' => (string) \Illuminate\Support\Str::uuid()],
        ]);

        foreach (['Wound Care', 'Sterile Bandage'] as $term) {
            app()->instance('request', \Illuminate\Http\Request::create('/admin/appointments', 'GET', ['search' => $term]));
            $page = app(AdminController::class)->appointments()->getData()['summaryPage'];
            $this->assertSame(1, $page->total());
            $this->assertSame(20, $page->first()->id);
        }

        app()->instance('request', \Illuminate\Http\Request::create('/admin/appointments', 'GET', ['search' => 'Prescribed Only']));
        $this->assertSame(0, app(AdminController::class)->appointments()->getData()['summaryPage']->total());
    }

    public function test_completed_appointment_includes_saved_medicines_supplies_and_encounter_details(): void
    {
        DB::table('consultation_medicines')->insert([
            ['consultation_id' => 10, 'medicine' => 'Saved medicine A', 'quantity' => 2, 'unit' => 'pcs'],
            ['consultation_id' => 10, 'medicine' => 'Saved medicine B', 'quantity' => 1.5, 'unit' => 'mL'],
        ]);
        DB::table('consultation_supplies')->insert(['consultation_id' => 10, 'supply' => 'Saved supply', 'quantity' => 1, 'unit' => 'box']);
        $appointment = $this->appointment();
        $payload = $appointment->consultation_details_payload;
        $details = collect($payload['details'])->pluck('value', 'label');
        $this->assertSame(['Saved medicine A - 2 pcs', 'Saved medicine B - 1.5 mL'], $payload['medicines']);
        $this->assertSame(['Saved supply - 1 box'], $payload['supplies']);
        $this->assertSame('Consultation concern', $payload['reason']);
        $this->assertSame('Consultation assessment only', $appointment->clinical_findings_comment);
        $this->assertSame('Appointment remarks only', $appointment->remarks);
        $this->assertSame('Nov 29, 2026', $details['Consultation date']);
        $this->assertSame('Saved clinician name', $details['Attending staff']);
        $this->assertSame('09:10 AM', $details['Time In']);
        $this->assertSame('09:25 AM', $details['Time Out']);
        $this->assertSame('Synthetic clearance', collect($payload['clearances'])->pluck('value', 'label')['Details']);
        $this->assertSame('Synthetic referral', collect($payload['referrals'])->pluck('value', 'label')['Details']);
        $this->assertCount(6, $payload['vitals']);
        $this->assertTrue($payload['showVitals']);
        $this->assertSame('Booking concern', DB::table('appointments')->where('id', 20)->value('reason'));
    }

    public function test_legacy_medicine_and_staff_name_fallbacks_work_without_live_inventory(): void
    {
        DB::table('consultations')->where('id', 10)->update([
            'medicine' => 'Legacy saved medicine', 'medicine_quantity' => 3, 'medicine_unit' => 'capsules',
            'attending_staff_name' => null, 'time_in' => null, 'time_out' => null,
        ]);
        $payload = $this->appointment()->consultation_details_payload;
        $this->assertSame(['Legacy saved medicine - 3 capsules'], $payload['medicines']);
        $details = collect($payload['details'])->pluck('value', 'label');
        $this->assertSame('Synthetic clinician', $details['Attending staff']);
        $this->assertFalse($details->has('Time In'));
        $this->assertFalse($details->has('Time Out'));
    }

    public function test_fallback_consultation_keeps_the_correct_source_and_issued_lines(): void
    {
        DB::table('appointments')->where('id', 20)->update(['consultation_id' => null]);
        DB::table('consultations')->insert([
            'id' => 11, 'user_id' => 1, 'consultation_date' => '2026-11-29', 'time_in' => '12:00:00',
            'service' => 'General Consultation', 'consultation_source' => 'online', 'comments' => 'Different encounter',
        ]);
        DB::table('consultation_medicines')->insert(['consultation_id' => 10, 'medicine' => 'Walk-in medicine', 'quantity' => 1, 'unit' => 'pcs']);
        $appointment = $this->appointment();
        $this->assertSame(['Walk-in medicine - 1 pcs'], $appointment->consultation_details_payload['medicines']);
        $this->assertSame('Consultation assessment only', $appointment->clinical_findings_comment);
        $this->assertNull(DB::table('appointments')->where('id', 20)->value('consultation_id'));
    }

    public function test_non_completed_appointment_does_not_expose_consultation_details(): void
    {
        DB::table('appointments')->where('id', 20)->update(['status' => 'Pending', 'date' => '2999-01-01']);
        $appointment = $this->appointment();
        $this->assertNull($appointment->consultation_details_payload);
        $this->assertSame('', $appointment->clinical_findings_comment);
    }

    public function test_recorded_vitals_are_not_hidden_by_the_service_name(): void
    {
        DB::table('appointments')->where('id', 20)->update(['service' => 'Other clinical service']);
        $payload = $this->appointment()->consultation_details_payload;
        $this->assertTrue($payload['showVitals']);
        $this->assertCount(6, $payload['vitals']);
    }

    public function test_excused_letter_subcategory_keeps_readable_names_and_details_after_catalog_removal(): void
    {
        DB::table('mar_clearance_types')->insert(['id' => 30, 'code' => 'letters', 'name' => 'Excused Letter', 'is_active' => false, 'deleted_at' => now()]);
        DB::table('mar_clearance_subcategories')->insert(['mar_clearance_type_id' => 30, 'code' => 'EL-FEVER', 'name' => 'Medical Clearance For Fever', 'deleted_at' => now()]);
        DB::table('consultations')->where('id', 10)->update(['certificate_type' => 'EL-FEVER', 'certificate_details' => 'Patient-specific Excused Letter details']);
        $payload = $this->appointment()->consultation_details_payload;
        $this->assertSame([
            ['label' => 'Type', 'value' => 'Excused Letter - Medical Clearance For Fever'],
            ['label' => 'Details', 'value' => 'Patient-specific Excused Letter details'],
        ], $payload['clearances']);
        $this->assertFalse(collect($payload['details'])->pluck('value', 'label')->has('Certificate details'));
    }

    public function test_empty_optional_sections_ignore_none_and_stale_free_text(): void
    {
        foreach ([null, '', 'none', 'None'] as $selection) {
            DB::table('consultations')->where('id', 10)->update([
                'certificate_type' => $selection, 'certificate_details' => 'Old unselected details',
                'referral_type' => $selection, 'referral_details' => 'Old unselected referral',
            ]);
            $payload = $this->appointment()->consultation_details_payload;
            $this->assertSame([], $payload['clearances']);
            $this->assertSame([], $payload['referrals']);
            $this->assertSame([], $payload['supplies']);
        }
    }

    public function test_selected_clearance_and_referral_show_names_without_blank_details_rows(): void
    {
        DB::table('mar_clearance_types')->insert(['code' => 'EL', 'name' => 'Excused Letter', 'is_active' => true]);
        DB::table('clinic_service_options')->insert(['option_group' => 'referral', 'code' => 'REF-1', 'name' => 'Hospital With Nurse', 'is_active' => false]);
        DB::table('consultations')->where('id', 10)->update([
            'certificate_type' => 'EL', 'certificate_details' => '  ', 'referral_type' => 'REF-1', 'referral_details' => null,
        ]);
        $payload = $this->appointment()->consultation_details_payload;
        $this->assertSame([['label' => 'Type', 'value' => 'Excused Letter']], $payload['clearances']);
        $this->assertSame([['label' => 'Referral', 'value' => 'Hospital With Nurse']], $payload['referrals']);
        foreach (['Age', 'Sex', 'Birthday', 'Emergency contact'] as $label) {
            $this->assertFalse(collect($payload['details'])->pluck('value', 'label')->has($label));
        }
    }

    public function test_clinic_document_services_keeps_actual_clearance_referral_and_supply_entries(): void
    {
        DB::table('consultations')->where('id', 10)->update(['service' => 'Clinic Document Services']);
        DB::table('appointments')->where('id', 20)->update(['service' => 'Clinic Document Services']);
        DB::table('consultation_supplies')->insert(['consultation_id' => 10, 'supply' => 'Preserved supply', 'quantity' => 2, 'unit' => 'pcs']);
        $payload = $this->appointment()->consultation_details_payload;
        $this->assertCount(2, $payload['clearances']);
        $this->assertCount(2, $payload['referrals']);
        $this->assertSame(['Preserved supply - 2 pcs'], $payload['supplies']);
        $this->assertSame('Synthetic clearance', DB::table('consultations')->where('id', 10)->value('certificate_details'));
    }
}
