<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_show_with_meta_and_empty_purchase_history(): void
    {
        $admin = User::factory()->admin()->create(['name' => '作成管理者']);
        $pack = MeetingPack::factory()->published()->state([
            'name' => '表示確認パック',
            'created_by_user_id' => $admin->id,
            'updated_by_user_id' => $admin->id,
        ])->create();

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.show', $pack));

        $response->assertOk();
        $response->assertSee('表示確認パック');
        $response->assertSee('作成管理者');
        $response->assertSee('この SKU の購入はまだありません。');
    }

    public function test_action_buttons_follow_status(): void
    {
        $admin = User::factory()->admin()->create();
        $draft = MeetingPack::factory()->draft()->create();
        $published = MeetingPack::factory()->published()->create();
        $archived = MeetingPack::factory()->archived()->create();

        $this->actingAs($admin)->get(route('admin.meeting-packs.show', $draft))
            ->assertSee(route('admin.meeting-packs.publish', $draft), false)
            ->assertSee('この面談パックを削除しますか')
            ->assertDontSee(route('admin.meeting-packs.archive', $draft), false);

        $this->get(route('admin.meeting-packs.show', $published))
            ->assertSee(route('admin.meeting-packs.archive', $published), false)
            ->assertDontSee('この面談パックを削除しますか');

        $this->get(route('admin.meeting-packs.show', $archived))
            ->assertSee(route('admin.meeting-packs.unarchive', $archived), false)
            ->assertSee('この面談パックを削除しますか');
    }
}
