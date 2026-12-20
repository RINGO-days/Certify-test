<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\EnrollmentGoal;

class StoreTest extends GoalTestCase
{
    public function test_student_can_create_goal_on_own_enrollment(): void
    {
        $response = $this->actingAs($this->student)->post(route('enrollments.goals.store', $this->enrollment), [
            'title' => '過去問を解く',
            'description' => '5 年分',
            'target_date' => '2030-01-31',
        ]);

        $response->assertRedirect(route('enrollments.show', $this->enrollment));
        $response->assertSessionHas('success');
        $goal = EnrollmentGoal::query()->where('enrollment_id', $this->enrollment->id)->sole();
        $this->assertSame('過去問を解く', $goal->title);
        $this->assertSame('5 年分', $goal->description);
        $this->assertSame('2030-01-31', $goal->target_date->toDateString());
        $this->assertNull($goal->achieved_at);
    }

    public function test_description_and_target_date_are_optional(): void
    {
        $this->actingAs($this->student)
            ->post(route('enrollments.goals.store', $this->enrollment), ['title' => '目標だけ'])
            ->assertRedirect();

        $goal = EnrollmentGoal::query()->sole();
        $this->assertNull($goal->description);
        $this->assertNull($goal->target_date);
    }

    public function test_title_is_required_and_limited_to_100_chars(): void
    {
        $this->actingAs($this->student)
            ->post(route('enrollments.goals.store', $this->enrollment), ['title' => ''])
            ->assertSessionHasErrors('title');

        $this->actingAs($this->student)
            ->post(route('enrollments.goals.store', $this->enrollment), ['title' => str_repeat('あ', 101)])
            ->assertSessionHasErrors('title');

        $this->assertDatabaseCount('enrollment_goals', 0);
    }

    public function test_description_and_target_date_are_validated(): void
    {
        $this->actingAs($this->student)
            ->post(route('enrollments.goals.store', $this->enrollment), [
                'title' => 'ok',
                'description' => str_repeat('あ', 1001),
                'target_date' => 'not-a-date',
            ])
            ->assertSessionHasErrors(['description', 'target_date']);
    }

    public function test_coach_admin_and_other_student_cannot_create(): void
    {
        foreach ([$this->assignedCoach, $this->otherCoach, $this->admin, $this->otherStudent] as $user) {
            $this->actingAs($user)
                ->post(route('enrollments.goals.store', $this->enrollment), ['title' => '不正'])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('enrollment_goals', 0);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post(route('enrollments.goals.store', $this->enrollment), ['title' => 'x'])
            ->assertRedirect(route('login'));
    }

    public function test_cannot_create_on_deleted_enrollment(): void
    {
        $this->enrollment->delete();

        $this->actingAs($this->student)
            ->post(route('enrollments.goals.store', $this->enrollment->id), ['title' => 'x'])
            ->assertNotFound();
    }

    public function test_goal_routes_are_protected_by_active_learning_middleware(): void
    {
        $route = app('router')->getRoutes()->getByName('enrollments.goals.store');

        $this->assertContains('active-learning', $route->gatherMiddleware());
        $this->assertContains('role:student', $route->gatherMiddleware());
    }
}
