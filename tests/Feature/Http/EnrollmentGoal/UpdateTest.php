<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\EnrollmentGoal;

class UpdateTest extends GoalTestCase
{
    public function test_student_can_open_edit_page(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create(['title' => '編集前']);

        $this->actingAs($this->student)
            ->get(route('enrollment-goals.edit', $goal))
            ->assertOk()
            ->assertViewIs('enrollment-goal.edit')
            ->assertSee('編集前');
    }

    public function test_student_can_update_goal_without_touching_achievement(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->achieved()->create();
        $achievedAt = $goal->fresh()->achieved_at;

        $response = $this->actingAs($this->student)->patch(route('enrollment-goals.update', $goal), [
            'title' => '更新後',
            'description' => '詳細更新',
            'target_date' => '2031-03-01',
        ]);

        $response->assertRedirect(route('enrollments.show', $this->enrollment));
        $response->assertSessionHas('success');
        $goal->refresh();
        $this->assertSame('更新後', $goal->title);
        $this->assertSame('詳細更新', $goal->description);
        $this->assertSame('2031-03-01', $goal->target_date->toDateString());
        $this->assertTrue($goal->achieved_at->equalTo($achievedAt));
    }

    public function test_update_can_clear_optional_fields(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create([
            'description' => 'あり',
            'target_date' => '2031-03-01',
        ]);

        $this->actingAs($this->student)
            ->patch(route('enrollment-goals.update', $goal), ['title' => 't', 'description' => '', 'target_date' => ''])
            ->assertRedirect();

        $goal->refresh();
        $this->assertNull($goal->description);
        $this->assertNull($goal->target_date);
    }

    public function test_update_validates_title(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create(['title' => '元']);

        $this->actingAs($this->student)
            ->from(route('enrollment-goals.edit', $goal))
            ->patch(route('enrollment-goals.update', $goal), ['title' => ''])
            ->assertRedirect(route('enrollment-goals.edit', $goal))
            ->assertSessionHasErrors('title');

        $this->assertSame('元', $goal->fresh()->title);
    }

    public function test_non_owners_cannot_edit_or_update(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create(['title' => '元']);

        foreach ([$this->assignedCoach, $this->otherCoach, $this->admin, $this->otherStudent] as $user) {
            $this->actingAs($user)->get(route('enrollment-goals.edit', $goal))->assertForbidden();
            $this->actingAs($user)
                ->patch(route('enrollment-goals.update', $goal), ['title' => '改ざん'])
                ->assertForbidden();
        }

        $this->assertSame('元', $goal->fresh()->title);
    }
}
