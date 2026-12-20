<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\EnrollmentGoal;

class AchieveTest extends GoalTestCase
{
    public function test_student_can_mark_goal_achieved(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create();

        $this->actingAs($this->student)
            ->post(route('enrollment-goals.markAchieved', $goal))
            ->assertRedirect(route('enrollments.show', $this->enrollment))
            ->assertSessionHas('success');

        $this->assertNotNull($goal->fresh()->achieved_at);
    }

    public function test_marking_again_keeps_original_achieved_at(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create([
            'achieved_at' => now()->subDays(3),
        ]);
        $original = $goal->fresh()->achieved_at;

        $this->actingAs($this->student)->post(route('enrollment-goals.markAchieved', $goal))->assertRedirect();

        $this->assertTrue($goal->fresh()->achieved_at->equalTo($original));
    }

    public function test_student_can_unmark_achieved_goal(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->achieved()->create();

        $this->actingAs($this->student)
            ->delete(route('enrollment-goals.unmarkAchieved', $goal))
            ->assertRedirect(route('enrollments.show', $this->enrollment))
            ->assertSessionHas('success');

        $this->assertNull($goal->fresh()->achieved_at);
    }

    public function test_unmarking_unachieved_goal_is_idempotent(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create();

        $this->actingAs($this->student)->delete(route('enrollment-goals.unmarkAchieved', $goal))->assertRedirect();

        $this->assertNull($goal->fresh()->achieved_at);
    }

    public function test_non_owners_cannot_mark_or_unmark(): void
    {
        $unachieved = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create();
        $achieved = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->achieved()->create();

        foreach ([$this->assignedCoach, $this->otherCoach, $this->admin, $this->otherStudent] as $user) {
            $this->actingAs($user)->post(route('enrollment-goals.markAchieved', $unachieved))->assertForbidden();
            $this->actingAs($user)->delete(route('enrollment-goals.unmarkAchieved', $achieved))->assertForbidden();
        }

        $this->assertNull($unachieved->fresh()->achieved_at);
        $this->assertNotNull($achieved->fresh()->achieved_at);
    }
}
