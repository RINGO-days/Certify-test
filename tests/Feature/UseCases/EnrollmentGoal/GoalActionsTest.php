<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\EnrollmentGoal;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\UseCases\EnrollmentGoal\DestroyAction;
use App\UseCases\EnrollmentGoal\MarkAchievedAction;
use App\UseCases\EnrollmentGoal\StoreAction;
use App\UseCases\EnrollmentGoal\UnmarkAchievedAction;
use App\UseCases\EnrollmentGoal\UpdateAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoalActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_creates_unachieved_goal_under_enrollment(): void
    {
        $enrollment = Enrollment::factory()->create();

        $goal = app(StoreAction::class)($enrollment, ['title' => 't', 'description' => 'd', 'target_date' => '2030-05-05']);

        $this->assertSame($enrollment->id, $goal->enrollment_id);
        $this->assertFalse($goal->isAchieved());
        $this->assertSame('2030-05-05', $goal->fresh()->target_date->toDateString());
    }

    public function test_update_changes_only_editable_fields(): void
    {
        $goal = EnrollmentGoal::factory()->achieved()->create(['title' => '旧']);

        app(UpdateAction::class)($goal, ['title' => '新', 'description' => null, 'target_date' => null]);

        $goal->refresh();
        $this->assertSame('新', $goal->title);
        $this->assertTrue($goal->isAchieved());
    }

    public function test_mark_and_unmark_toggle_achieved_at(): void
    {
        $goal = EnrollmentGoal::factory()->create();

        app(MarkAchievedAction::class)($goal);
        $this->assertTrue($goal->fresh()->isAchieved());

        app(UnmarkAchievedAction::class)($goal);
        $this->assertFalse($goal->fresh()->isAchieved());
    }

    public function test_destroy_deletes_row_physically(): void
    {
        $goal = EnrollmentGoal::factory()->create();

        app(DestroyAction::class)($goal);

        $this->assertDatabaseMissing('enrollment_goals', ['id' => $goal->id]);
    }
}
