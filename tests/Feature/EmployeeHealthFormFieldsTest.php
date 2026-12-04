<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class EmployeeHealthFormFieldsTest extends TestCase
{
    use DatabaseTransactions;

    private function renderForm(string $userType, bool $adminForm = false): string
    {
        $user = new User([
            'name' => 'Test Employee',
            'email' => 'employee@example.test',
            'user_type' => $userType,
            'user_role' => $adminForm ? User::ROLE_SUPERADMIN : User::ROLE_STUDENT,
        ]);
        $user->id = 123;

        return view('student.health_form_employee', [
            'user' => $user,
            'employeeProfile' => null,
            'employeePrefill' => [],
            'displayName' => 'Test Employee',
            'employeeHealthFormCategory' => 'Employee',
            'employeeConsentPurpose' => [],
            'isDependentAccount' => $userType === 'dependent',
            'isReturnedForCorrection' => false,
            'correctionNote' => '',
            'adminForm' => $adminForm,
            'schoolYearSnapshotToken' => '',
            'currentSchoolYear' => '2026-2027',
            'errors' => new ViewErrorBag(),
        ])->render();
    }

    public function test_faculty_form_hides_department_but_requires_emergency_relationship(): void
    {
        $html = $this->renderForm('faculty');

        $this->assertStringNotContainsString('name="office"', $html);
        $this->assertStringContainsString('name="emergency_contact_relationship"', $html);
        $this->assertStringContainsString('name="emergency_contact_relationship_other"', $html);
    }

    public function test_admin_form_offers_standard_departments_and_other(): void
    {
        $html = $this->renderForm('admin', true);

        $this->assertStringContainsString('<select id="office" name="office"', $html);
        $this->assertStringContainsString('Medical Clinic', $html);
        $this->assertStringContainsString('Guidance and Counseling Office', $html);
        $this->assertStringContainsString('name="office_other"', $html);
        $this->assertStringContainsString('name="emergency_contact_relationship"', $html);
    }

    public function test_faculty_submission_requires_relationship_but_not_department(): void
    {
        $faculty = User::factory()->create([
            'user_type' => 'faculty',
            'user_role' => User::ROLE_STUDENT,
        ]);

        $this->actingAs($faculty, 'student')
            ->post(route('store.health.form.employee'), [])
            ->assertSessionHasErrors('emergency_contact_relationship')
            ->assertSessionDoesntHaveErrors('office');
    }

    public function test_admin_submission_requires_department_and_relationship(): void
    {
        $admin = User::factory()->create([
            'user_type' => 'admin',
            'user_role' => User::ROLE_SUPERADMIN,
        ]);

        $this->withoutMiddleware()->actingAs($admin, 'admin')
            ->post(route('admin.settings.health-profile.form.store'), [])
            ->assertSessionHasErrors(['office', 'emergency_contact_relationship']);
    }

    public function test_dependent_form_is_unchanged_for_now(): void
    {
        $html = $this->renderForm('dependent');

        $this->assertStringNotContainsString('name="emergency_contact_relationship"', $html);
    }

    public function test_new_dropdown_options_are_alphabetical(): void
    {
        foreach (['employee_departments', 'emergency_contact_relationships'] as $key) {
            $options = config('health_form.' . $key);
            $sorted = $options;
            sort($sorted, SORT_NATURAL | SORT_FLAG_CASE);
            $this->assertSame($sorted, $options);
        }
    }
}
