<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Enums\PaymentStatus;
use App\Models\MeetingPack;
use App\Models\Payment;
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

    public function test_purchase_history_lists_payments_of_the_pack_with_their_status(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->published()->create();
        $other = MeetingPack::factory()->published()->create();
        $buyer = User::factory()->student()->create(['name' => '購入者太郎']);
        Payment::factory()->forPack($pack)->succeeded()->create(['user_id' => $buyer->id]);
        Payment::factory()->forPack($pack)->failed()->create(['user_id' => $buyer->id]);
        Payment::factory()->forPack($other)->create(['user_id' => User::factory()->student()->create(['name' => '他パック購入者'])->id]);

        $this->actingAs($admin)
            ->get(route('admin.meeting-packs.show', $pack))
            ->assertOk()
            ->assertSee('購入者太郎')
            ->assertSee(PaymentStatus::Succeeded->label())
            ->assertSee(PaymentStatus::Failed->label())
            ->assertDontSee('他パック購入者')
            ->assertDontSee('この SKU の購入はまだありません。');
    }

    public function test_purchase_history_shows_only_the_latest_20_payments(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->published()->create();
        $buyer = User::factory()->student()->create();
        Payment::factory()->count(25)->forPack($pack)->create(['user_id' => $buyer->id]);

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.show', $pack))->assertOk();

        $this->assertSame(20, $response->viewData('plan')->payments->count());
    }
}
