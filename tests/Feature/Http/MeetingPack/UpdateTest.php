<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_edit_screen_is_displayed(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->draft()->state(['name' => '編集前パック'])->create();

        $this->actingAs($admin)->get(route('admin.meeting-packs.edit', $pack))
            ->assertOk()
            ->assertSee('編集前パック');
    }

    public function test_admin_updates_basic_info_and_updated_by(): void
    {
        $creator = User::factory()->admin()->create();
        $editor = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->published()->state([
            'created_by_user_id' => $creator->id,
            'updated_by_user_id' => $creator->id,
        ])->create();

        $response = $this->actingAs($editor)->patch(route('admin.meeting-packs.update', $pack), [
            'name' => '改定後パック',
            'description' => '改定後の説明',
            'meeting_count' => 5,
            'price' => 11000,
            'stripe_price_id' => null,
            'sort_order' => 15,
        ]);

        $response->assertRedirect(route('admin.meeting-packs.show', $pack));
        $fresh = $pack->fresh();
        $this->assertSame('改定後パック', $fresh->name);
        $this->assertSame(5, $fresh->meeting_count);
        $this->assertSame(11000, $fresh->price);
        $this->assertSame(15, $fresh->sort_order);
        $this->assertSame($creator->id, $fresh->created_by_user_id);
        $this->assertSame($editor->id, $fresh->updated_by_user_id);
    }

    public function test_status_in_request_does_not_change_status(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->draft()->create();

        $this->actingAs($admin)->patch(route('admin.meeting-packs.update', $pack), [
            'name' => $pack->name,
            'meeting_count' => $pack->meeting_count,
            'price' => $pack->price,
            'status' => 'published',
        ])->assertRedirect();

        $this->assertSame('draft', $pack->fresh()->status->value);
    }

    public function test_invalid_input_is_rejected_and_pack_is_unchanged(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->draft()->state(['name' => '変更されない'])->create();

        $this->actingAs($admin)->patch(route('admin.meeting-packs.update', $pack), [
            'name' => '',
            'meeting_count' => 0,
            'price' => -1,
        ])->assertSessionHasErrors(['name', 'meeting_count', 'price']);

        $this->assertSame('変更されない', $pack->fresh()->name);
    }
}
