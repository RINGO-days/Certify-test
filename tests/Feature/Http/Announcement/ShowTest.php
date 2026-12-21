<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_detail_with_creator_name_even_after_withdrawal(): void
    {
        $creator = User::factory()->admin()->inProgress()->create(['name' => '配信した管理者']);
        $announcement = Announcement::factory()->create([
            'title' => '詳細のお知らせ',
            'body' => '<script>alert(1)</script>',
            'created_by_user_id' => $creator->id,
            'dispatched_count' => 7,
        ]);
        $creator->delete();

        $this->actingAs(User::factory()->admin()->inProgress()->create())
            ->get(route('admin.announcements.show', $announcement))
            ->assertOk()
            ->assertSee('詳細のお知らせ')
            ->assertSee('配信した管理者')
            ->assertSee('7 件')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_non_admin_is_forbidden_and_guest_is_redirected(): void
    {
        $announcement = Announcement::factory()->create();

        $this->get(route('admin.announcements.show', $announcement))->assertRedirect(route('login'));

        foreach ([User::factory()->student(), User::factory()->coach()] as $factory) {
            $this->actingAs($factory->inProgress()->create())
                ->get(route('admin.announcements.show', $announcement))
                ->assertForbidden();
        }
    }
}
