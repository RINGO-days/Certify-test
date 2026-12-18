<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Exceptions\Plan\PlanInvalidTransitionException;
use App\Models\Plan;
use App\Models\User;
use App\UseCases\Plan\ArchiveAction;
use App\UseCases\Plan\PublishAction;
use App\UseCases\Plan\UnarchiveAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransitionActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_lifecycle_draft_to_published_to_archived_and_back_to_draft(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();

        $plan = app(PublishAction::class)($plan, $admin);
        $this->assertSame(PlanStatus::Published, $plan->status);

        $plan = app(ArchiveAction::class)($plan, $admin);
        $this->assertSame(PlanStatus::Archived, $plan->status);

        $plan = app(UnarchiveAction::class)($plan, $admin);
        $this->assertSame(PlanStatus::Draft, $plan->status);
    }

    public function test_publish_from_non_draft_throws(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(PlanInvalidTransitionException::class);
        app(PublishAction::class)(Plan::factory()->published()->create(), $admin);
    }

    public function test_archive_from_non_published_throws(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(PlanInvalidTransitionException::class);
        app(ArchiveAction::class)(Plan::factory()->draft()->create(), $admin);
    }

    public function test_unarchive_from_non_archived_throws(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(PlanInvalidTransitionException::class);
        app(UnarchiveAction::class)(Plan::factory()->published()->create(), $admin);
    }
}
