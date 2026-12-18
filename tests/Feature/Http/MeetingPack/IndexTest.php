<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_index_ordered_by_sort_order(): void
    {
        $admin = User::factory()->admin()->create();
        MeetingPack::factory()->published()->state(['name' => '並び順30', 'sort_order' => 30])->create();
        MeetingPack::factory()->draft()->state(['name' => '並び順10', 'sort_order' => 10])->create();
        MeetingPack::factory()->archived()->state(['name' => '並び順20', 'sort_order' => 20])->create();

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index'));

        $response->assertOk();
        $response->assertSeeInOrder(['並び順10', '並び順20', '並び順30']);
    }

    public function test_keyword_filters_by_partial_name(): void
    {
        $admin = User::factory()->admin()->create();
        MeetingPack::factory()->published()->state(['name' => '長期サポートパック'])->create();
        MeetingPack::factory()->published()->state(['name' => '単発パック'])->create();

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', ['keyword' => 'サポート']));

        $response->assertOk();
        $response->assertSee('長期サポートパック');
        $response->assertDontSee('単発パック');
    }

    public function test_status_filter_narrows_to_that_status(): void
    {
        $admin = User::factory()->admin()->create();
        MeetingPack::factory()->draft()->state(['name' => '下書きパック'])->create();
        MeetingPack::factory()->published()->state(['name' => '公開パック'])->create();
        MeetingPack::factory()->archived()->state(['name' => '終売パック'])->create();

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', ['status' => 'archived']));

        $response->assertOk();
        $response->assertSee('終売パック');
        $response->assertDontSee('下書きパック');
        $response->assertDontSee('公開パック');
    }

    public function test_invalid_status_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.meeting-packs.index'))
            ->get(route('admin.meeting-packs.index', ['status' => 'unknown']))
            ->assertSessionHasErrors('status');
    }

    public function test_pagination_keeps_filter_in_query_string(): void
    {
        $admin = User::factory()->admin()->create();
        MeetingPack::factory()->count(25)->published()->create();

        $response = $this->actingAs($admin)->get(route('admin.meeting-packs.index', ['status' => 'published']));

        $response->assertOk();
        $response->assertSee('status=published', false);
        $response->assertSee('page=2', false);
    }

    public function test_query_count_does_not_grow_with_pack_count(): void
    {
        $admin = User::factory()->admin()->create();
        MeetingPack::factory()->count(3)->published()->create();
        $this->actingAs($admin)->get(route('admin.meeting-packs.index'));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('admin.meeting-packs.index'))->assertOk();
        $few = count(DB::getQueryLog());

        MeetingPack::factory()->count(15)->published()->create();
        DB::flushQueryLog();
        $this->get(route('admin.meeting-packs.index'))->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }
}
