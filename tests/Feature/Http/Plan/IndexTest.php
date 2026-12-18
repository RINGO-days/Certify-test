<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Models\Plan;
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
        Plan::factory()->published()->state(['name' => '並び順30', 'sort_order' => 30])->create();
        Plan::factory()->draft()->state(['name' => '並び順10', 'sort_order' => 10])->create();
        Plan::factory()->archived()->state(['name' => '並び順20', 'sort_order' => 20])->create();

        $response = $this->actingAs($admin)->get(route('admin.plans.index'));

        $response->assertOk();
        $response->assertSeeInOrder(['並び順10', '並び順20', '並び順30']);
    }

    public function test_each_row_shows_enrolled_user_count(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->state(['name' => '受講者ありプラン'])->create();
        User::factory()->count(3)->create(['plan_id' => $plan->id]);

        $response = $this->actingAs($admin)->get(route('admin.plans.index'));

        $response->assertOk();
        $response->assertSee('3 名');
    }

    public function test_keyword_filters_by_partial_name(): void
    {
        $admin = User::factory()->admin()->create();
        Plan::factory()->published()->state(['name' => '長期サポートプラン'])->create();
        Plan::factory()->published()->state(['name' => '短期集中コース'])->create();

        $response = $this->actingAs($admin)->get(route('admin.plans.index', ['keyword' => 'サポート']));

        $response->assertOk();
        $response->assertSee('長期サポートプラン');
        $response->assertDontSee('短期集中コース');
    }

    public function test_status_filter_narrows_to_that_status(): void
    {
        $admin = User::factory()->admin()->create();
        Plan::factory()->draft()->state(['name' => '下書きプラン'])->create();
        Plan::factory()->published()->state(['name' => '公開プラン'])->create();
        Plan::factory()->archived()->state(['name' => '終売プラン'])->create();

        $response = $this->actingAs($admin)->get(route('admin.plans.index', ['status' => 'archived']));

        $response->assertOk();
        $response->assertSee('終売プラン');
        $response->assertDontSee('下書きプラン');
        $response->assertDontSee('公開プラン');
    }

    public function test_invalid_status_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.plans.index'))
            ->get(route('admin.plans.index', ['status' => 'unknown']))
            ->assertSessionHasErrors('status');
    }

    public function test_pagination_keeps_filter_in_query_string(): void
    {
        $admin = User::factory()->admin()->create();
        Plan::factory()->count(25)->published()->create();

        $response = $this->actingAs($admin)->get(route('admin.plans.index', ['status' => 'published']));

        $response->assertOk();
        $response->assertSee('status=published', false);
        $response->assertSee('page=2', false);
    }

    public function test_query_count_does_not_grow_with_plan_count(): void
    {
        $admin = User::factory()->admin()->create();
        Plan::factory()->count(3)->published()->create();
        $this->actingAs($admin)->get(route('admin.plans.index'));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('admin.plans.index'))->assertOk();
        $few = count(DB::getQueryLog());

        Plan::factory()->count(15)->published()->create();
        DB::flushQueryLog();
        $this->get(route('admin.plans.index'))->assertOk();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }
}
