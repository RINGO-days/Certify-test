<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\EnrollmentGoal;

class DestroyTest extends GoalTestCase
{
    public function test_student_can_physically_delete_goal(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create();

        $this->actingAs($this->student)
            ->delete(route('enrollment-goals.destroy', $goal))
            ->assertRedirect(route('enrollments.show', $this->enrollment))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal->id]);
    }

    public function test_non_owners_cannot_delete(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create();

        foreach ([$this->assignedCoach, $this->otherCoach, $this->admin, $this->otherStudent] as $user) {
            $this->actingAs($user)->delete(route('enrollment-goals.destroy', $goal))->assertForbidden();
        }

        $this->assertDatabaseHas('enrollment_goals', ['id' => $goal->id]);
    }

    public function test_deleting_enrollment_deletes_its_goals(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create();
        $otherGoal = EnrollmentGoal::factory()->create();

        $this->enrollment->delete();

        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal->id]);
        $this->assertDatabaseHas('enrollment_goals', ['id' => $otherGoal->id]);
    }

    public function test_force_deleting_enrollment_deletes_its_goals(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create();

        $this->enrollment->forceDelete();

        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal->id]);
    }
}
