<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_deletes_draft_pack(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->draft()->create();

        $this->actingAs($admin)->delete(route('admin.meeting-packs.destroy', $pack))
            ->assertRedirect(route('admin.meeting-packs.index'));

        $this->assertDatabaseMissing('meeting_packs', ['id' => $pack->id]);
    }

    public function test_admin_deletes_archived_pack(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->archived()->create();

        $this->actingAs($admin)->delete(route('admin.meeting-packs.destroy', $pack))
            ->assertRedirect(route('admin.meeting-packs.index'));

        $this->assertDatabaseMissing('meeting_packs', ['id' => $pack->id]);
    }

    public function test_published_pack_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->published()->create();

        $this->actingAs($admin)->deleteJson(route('admin.meeting-packs.destroy', $pack))
            ->assertStatus(409);

        $this->assertDatabaseHas('meeting_packs', ['id' => $pack->id]);
    }
}
