<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Models\Plan;
use App\Models\User;
use App\Models\UserPlanLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_deletes_draft_plan_without_users(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();

        $this->actingAs($admin)->delete(route('admin.plans.destroy', $plan))
            ->assertRedirect(route('admin.plans.index'));

        $this->assertDatabaseMissing('plans', ['id' => $plan->id]);
    }

    public function test_draft_plan_with_users_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();
        User::factory()->create(['plan_id' => $plan->id]);

        $this->actingAs($admin)->deleteJson(route('admin.plans.destroy', $plan))
            ->assertForbidden();

        $this->assertDatabaseHas('plans', ['id' => $plan->id]);
    }

    public function test_draft_plan_with_plan_logs_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();
        UserPlanLog::factory()->create(['plan_id' => $plan->id]);

        $this->actingAs($admin)->deleteJson(route('admin.plans.destroy', $plan))
            ->assertForbidden();

        $this->assertDatabaseHas('plans', ['id' => $plan->id]);
    }

    public function test_published_and_archived_plans_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $published = Plan::factory()->published()->create();
        $archived = Plan::factory()->archived()->create();

        $this->actingAs($admin)->deleteJson(route('admin.plans.destroy', $published))->assertForbidden();
        $this->deleteJson(route('admin.plans.destroy', $archived))->assertForbidden();

        $this->assertDatabaseHas('plans', ['id' => $published->id]);
        $this->assertDatabaseHas('plans', ['id' => $archived->id]);
    }
}
