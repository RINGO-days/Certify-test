<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;
use App\Policies\EnrollmentGoalPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnrollmentGoalPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_student_can_do_every_operation(): void
    {
        $student = User::factory()->student()->create();
        $enrollment = Enrollment::factory()->for($student)->create();
        $goal = EnrollmentGoal::factory()->forEnrollment($enrollment)->create();
        $policy = app(EnrollmentGoalPolicy::class);

        $this->assertTrue($policy->create($student, $enrollment));
        $this->assertTrue($policy->update($student, $goal));
        $this->assertTrue($policy->delete($student, $goal));
        $this->assertTrue($policy->markAchieved($student, $goal));
        $this->assertTrue($policy->unmarkAchieved($student, $goal));
    }

    public function test_other_student_cannot_do_any_operation(): void
    {
        $other = User::factory()->student()->create();
        $enrollment = Enrollment::factory()->create();
        $goal = EnrollmentGoal::factory()->forEnrollment($enrollment)->create();
        $policy = app(EnrollmentGoalPolicy::class);

        $this->assertFalse($policy->create($other, $enrollment));
        $this->assertFalse($policy->update($other, $goal));
        $this->assertFalse($policy->delete($other, $goal));
        $this->assertFalse($policy->markAchieved($other, $goal));
        $this->assertFalse($policy->unmarkAchieved($other, $goal));
    }

    public function test_assigned_coach_and_admin_cannot_do_any_operation(): void
    {
        $admin = User::factory()->admin()->create();
        $coach = User::factory()->coach()->create();
        $certification = Certification::factory()->published()->create();
        CertificationCoachAssignment::create([
            'id' => (string) Str::ulid(),
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
        ]);
        $enrollment = Enrollment::factory()->for($certification)->create();
        $goal = EnrollmentGoal::factory()->forEnrollment($enrollment)->create();
        $policy = app(EnrollmentGoalPolicy::class);

        foreach ([$coach, $admin] as $user) {
            $this->assertFalse($policy->create($user, $enrollment));
            $this->assertFalse($policy->update($user, $goal));
            $this->assertFalse($policy->delete($user, $goal));
            $this->assertFalse($policy->markAchieved($user, $goal));
            $this->assertFalse($policy->unmarkAchieved($user, $goal));
        }
    }
}
