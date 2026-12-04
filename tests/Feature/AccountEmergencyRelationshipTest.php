<?php

namespace Tests\Feature;

use App\Models\DependentsProfile;
use App\Models\EmployeeHealthProfile;
use App\Models\HealthProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AccountEmergencyRelationshipTest extends TestCase
{
    use DatabaseTransactions;

    public function test_student_and_applicant_relationship_updates_their_live_health_profile(): void
    {
        foreach (['student', 'applicant'] as $type) {
            $user = User::factory()->create(['user_type' => $type, 'user_role' => User::ROLE_STUDENT]);
            $profile = HealthProfile::create(['user_id' => $user->id]);

            $this->withoutMiddleware()->actingAs($user, 'student')
                ->post(route('student.updateContact'), ['emergency_contact_relationship' => 'Mother'])
                ->assertSessionHasNoErrors();

            $this->assertSame('Mother', $profile->fresh()->emergency_contact_relationship);
        }
    }

    public function test_dependent_relationship_updates_dependent_profile(): void
    {
        $user = User::factory()->create(['user_type' => 'dependent', 'user_role' => User::ROLE_STUDENT]);
        $profile = DependentsProfile::create(['user_id' => $user->id]);

        $this->withoutMiddleware()->actingAs($user, 'student')
            ->post(route('student.updateContact'), [
                'emergency_contact_relationship' => 'Other',
                'emergency_contact_relationship_other' => 'Aunt',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Aunt', $profile->fresh()->emergency_contact_relationship);
    }

    public function test_employee_relationship_updates_employee_profile(): void
    {
        $user = User::factory()->create(['user_type' => 'faculty', 'user_role' => User::ROLE_STUDENT]);
        $profile = EmployeeHealthProfile::create(['user_id' => $user->id]);

        $this->withoutMiddleware()->actingAs($user, 'student')
            ->post(route('student.updateContact'), ['emergency_contact_relationship' => 'Spouse'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Spouse', $profile->fresh()->emergency_contact_relationship);
    }

    public function test_unlisted_relationship_is_rejected(): void
    {
        $user = User::factory()->create(['user_type' => 'student', 'user_role' => User::ROLE_STUDENT]);
        $profile = HealthProfile::create(['user_id' => $user->id]);

        $this->withoutMiddleware()->actingAs($user, 'student')
            ->post(route('student.updateContact'), ['emergency_contact_relationship' => 'Unlisted'])
            ->assertSessionHasErrors('emergency_contact_relationship');

        $this->assertNull($profile->fresh()->emergency_contact_relationship);
    }
}
