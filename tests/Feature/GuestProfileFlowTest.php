<?php

namespace Tests\Feature;

use App\Models\GuestProfile;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class GuestProfileFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('user_type')->nullable();
            $table->string('user_role')->nullable();
            $table->string('idp_role')->nullable();
            $table->string('student_id')->nullable();
            $table->string('student_number')->nullable();
            $table->string('reference_number')->nullable();
            $table->date('DOB')->nullable();
            $table->string('gender')->nullable();
            $table->string('contact_no')->nullable();
            $table->boolean('is_health_profile_completed')->default(false);
            $table->timestamps();
        });

        require_once database_path('migrations/2026_12_04_000001_create_guest_profiles_table.php');
        (new \CreateGuestProfilesTable())->up();

        Schema::create('activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('action')->nullable();
            $table->text('description')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });
    }

    public function test_guest_form_saves_only_a_guest_profile_and_is_write_once(): void
    {
        $user = User::query()->create([
            'name' => 'Guest Visitor',
            'first_name' => 'Guest',
            'last_name' => 'Visitor',
            'email' => 'guest@example.test',
            'password' => 'test',
            'user_type' => 'Guest',
            'user_role' => User::ROLE_STUDENT,
            'idp_role' => 'guest',
        ]);

        $this->withoutMiddleware()->actingAs($user, 'student');
        View::share('errors', new ViewErrorBag());
        $this->get(route('health.form.guest'))
            ->assertOk()
            ->assertSee('Guest Information')
            ->assertDontSee('Dependent Information');

        $payload = [
            'first_name' => 'Guest', 'last_name' => 'Visitor', 'email' => 'guest@example.test',
            'birthday' => '2000-01-01', 'age' => 26, 'sex' => 'Female',
            'civil_status' => 'Single', 'street' => '1 Main Street',
            'barangay' => 'Test Barangay', 'municipality' => 'Taguig',
            'province' => 'Metro Manila', 'contact_no' => '09123456789',
            'emergency_contact_name' => 'Contact Person', 'emergency_contact_no' => '09987654321',
            'guest_profile_certified' => '1', 'guest_privacy_consent' => '1',
        ];

        $this->post(route('store.health.form.guest'), $payload)
            ->assertRedirect('/student/account');
        $this->assertSame('1 Main Street', GuestProfile::query()->where('user_id', $user->id)->firstOrFail()->street);

        $this->post(route('store.health.form.guest'), array_merge($payload, ['street' => 'Changed Street']))
            ->assertRedirect('/student/account');
        $this->assertSame('1 Main Street', GuestProfile::query()->where('user_id', $user->id)->firstOrFail()->street);
    }

    public function test_dependent_view_is_separate_and_keeps_medical_fields(): void
    {
        View::share('errors', new ViewErrorBag());
        $user = new User(['name' => 'Dependent Test', 'user_type' => 'Dependent', 'user_role' => User::ROLE_STUDENT]);
        $user->id = 123;

        $html = view('student.dependent_form', [
            'user' => $user,
            'employeeProfile' => null,
            'employeePrefill' => [],
            'displayName' => 'Dependent Test',
            'employeeHealthFormCategory' => 'Dependent',
            'employeeConsentPurpose' => [],
            'isDependentAccount' => true,
            'isReturnedForCorrection' => false,
            'correctionNote' => '',
            'adminForm' => false,
            'schoolYearSnapshotToken' => '',
            'currentSchoolYear' => '2026-2027',
        ])->render();

        $this->assertStringContainsString('Dependents: Health Examination Record', $html);
        $this->assertStringContainsString(route('store.health.form.dependent'), $html);
        $this->assertStringContainsString('name="emergency_contact_relationship"', $html);
        $this->assertStringNotContainsString('name="office"', $html);
    }
}
