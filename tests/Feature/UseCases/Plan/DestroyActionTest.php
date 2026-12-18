<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Plan;

use App\Exceptions\Plan\PlanNotDeletableException;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserPlanLog;
use App\UseCases\Plan\DestroyAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DestroyActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_plan_without_references_is_physically_deleted(): void
    {
        $plan = Plan::factory()->draft()->create();

        app(DestroyAction::class)($plan);

        $this->assertDatabaseMissing('plans', ['id' => $plan->id]);
    }

    public function test_draft_plan_with_user_throws_and_remains(): void
    {
        $plan = Plan::factory()->draft()->create();
        User::factory()->create(['plan_id' => $plan->id]);

        $this->expectException(PlanNotDeletableException::class);

        try {
            app(DestroyAction::class)($plan);
        } finally {
            $this->assertDatabaseHas('plans', ['id' => $plan->id]);
        }
    }

    public function test_draft_plan_with_plan_log_throws_and_remains(): void
    {
        $plan = Plan::factory()->draft()->create();
        UserPlanLog::factory()->create(['plan_id' => $plan->id]);

        $this->expectException(PlanNotDeletableException::class);

        try {
            app(DestroyAction::class)($plan);
        } finally {
            $this->assertDatabaseHas('plans', ['id' => $plan->id]);
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonDraftStatuses(): array
    {
        return ['published' => ['published'], 'archived' => ['archived']];
    }

    #[DataProvider('nonDraftStatuses')]
    public function test_non_draft_plan_throws_and_remains(string $status): void
    {
        $plan = Plan::factory()->state(['status' => $status])->create();

        $this->expectException(PlanNotDeletableException::class);

        try {
            app(DestroyAction::class)($plan);
        } finally {
            $this->assertDatabaseHas('plans', ['id' => $plan->id]);
        }
    }
}
