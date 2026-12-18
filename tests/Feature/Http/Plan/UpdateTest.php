<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_edit_screen_is_displayed(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->state(['name' => '編集前プラン'])->create();

        $this->actingAs($admin)->get(route('admin.plans.edit', $plan))
            ->assertOk()
            ->assertSee('編集前プラン');
    }

    public function test_admin_updates_basic_info_and_updated_by(): void
    {
        $creator = User::factory()->admin()->create();
        $editor = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->state([
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ])->create();

        $response = $this->actingAs($editor)->put(route('admin.plans.update', $plan), [
            'name' => '改定後プラン',
            'description' => '改定後の説明',
            'duration_days' => 120,
            'default_meeting_quota' => 16,
            'sort_order' => 15,
        ]);

        $response->assertRedirect(route('admin.plans.show', $plan));
        $fresh = $plan->fresh();
        $this->assertSame('改定後プラン', $fresh->name);
        $this->assertSame('改定後の説明', $fresh->description);
        $this->assertSame(120, $fresh->duration_days);
        $this->assertSame(16, $fresh->default_meeting_quota);
        $this->assertSame(15, $fresh->sort_order);
        $this->assertSame($creator->id, $fresh->created_by_user_id);
        $this->assertSame($editor->id, $fresh->updated_by_user_id);
    }

    public function test_status_in_request_does_not_change_status(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();

        $this->actingAs($admin)->put(route('admin.plans.update', $plan), [
            'name' => $plan->name,
            'duration_days' => $plan->duration_days,
            'default_meeting_quota' => $plan->default_meeting_quota,
            'status' => 'published',
        ])->assertRedirect();

        $this->assertSame('draft', $plan->fresh()->status->value);
    }

    public function test_update_does_not_touch_enrolled_users(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->state(['duration_days' => 30, 'default_meeting_quota' => 4])->create();
        $user = User::factory()->create(['plan_id' => $plan->id, 'max_meetings' => 4]);

        $this->actingAs($admin)->put(route('admin.plans.update', $plan), [
            'name' => $plan->name,
            'duration_days' => 60,
            'default_meeting_quota' => 8,
        ])->assertRedirect();

        $this->assertSame($plan->id, $user->fresh()->plan_id);
        $this->assertSame(4, $user->fresh()->max_meetings);
    }

    public function test_invalid_input_is_rejected_and_plan_is_unchanged(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->state(['name' => '変更されない'])->create();

        $this->actingAs($admin)->put(route('admin.plans.update', $plan), [
            'name' => '',
            'duration_days' => 0,
            'default_meeting_quota' => -1,
        ])->assertSessionHasErrors(['name', 'duration_days', 'default_meeting_quota']);

        $this->assertSame('変更されない', $plan->fresh()->name);
    }
}
