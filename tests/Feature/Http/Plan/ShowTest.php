<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Models\Plan;
use App\Models\User;
use App\Models\UserPlanLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_show_with_meta_and_enrolled_users(): void
    {
        $admin = User::factory()->admin()->create(['name' => '作成管理者']);
        $plan = Plan::factory()->published()->state([
            'name' => '表示確認プラン',
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ])->create();
        User::factory()->create(['plan_id' => $plan->id, 'email' => 'enrolled@example.test']);

        $response = $this->actingAs($admin)->get(route('admin.plans.show', $plan));

        $response->assertOk();
        $response->assertSee('表示確認プラン');
        $response->assertSee('作成管理者');
        $response->assertSee('enrolled@example.test');
    }

    public function test_empty_state_is_shown_when_no_users(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->draft()->create();

        $this->actingAs($admin)->get(route('admin.plans.show', $plan))
            ->assertOk()
            ->assertSee('このプランを受講中のユーザーはまだいません。');
    }

    public function test_action_buttons_follow_status_and_enrollment(): void
    {
        $admin = User::factory()->admin()->create();
        $draft = Plan::factory()->draft()->create();
        $draftWithUser = Plan::factory()->draft()->create();
        User::factory()->create(['plan_id' => $draftWithUser->id]);
        $draftWithLog = Plan::factory()->draft()->create();
        UserPlanLog::factory()->create(['plan_id' => $draftWithLog->id]);
        $published = Plan::factory()->published()->create();
        $archived = Plan::factory()->archived()->create();

        $this->actingAs($admin)->get(route('admin.plans.show', $draft))
            ->assertSee(route('admin.plans.publish', $draft), false)
            ->assertSee('このプランを削除しますか')
            ->assertDontSee(route('admin.plans.archive', $draft), false);

        $this->get(route('admin.plans.show', $draftWithUser))
            ->assertSee(route('admin.plans.publish', $draftWithUser), false)
            ->assertDontSee('このプランを削除しますか');

        $this->get(route('admin.plans.show', $draftWithLog))
            ->assertDontSee('このプランを削除しますか');

        $this->get(route('admin.plans.show', $published))
            ->assertSee(route('admin.plans.archive', $published), false)
            ->assertDontSee('このプランを削除しますか');

        $this->get(route('admin.plans.show', $archived))
            ->assertSee(route('admin.plans.unarchive', $archived), false)
            ->assertDontSee('このプランを削除しますか');
    }
}
