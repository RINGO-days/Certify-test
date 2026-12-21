<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->inProgress()->create();
    }

    public function test_admin_sees_history_in_newest_order_with_target_names(): void
    {
        $certification = Certification::factory()->published()->create(['name' => '対象の資格']);
        $student = User::factory()->student()->inProgress()->create(['name' => '対象の受講生']);
        Announcement::factory()->create([
            'title' => '古いお知らせ',
            'target_type' => AnnouncementTargetType::Certification,
            'target_certification_id' => $certification->id,
            'dispatched_at' => now()->subDays(2),
        ]);
        Announcement::factory()->create([
            'title' => '新しいお知らせ',
            'target_type' => AnnouncementTargetType::User,
            'target_user_id' => $student->id,
            'dispatched_at' => now()->subDay(),
        ]);
        $student->delete();

        $this->actingAs($this->admin())->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertSeeInOrder(['新しいお知らせ', '対象の受講生', '古いお知らせ', '対象の資格']);
    }

    public function test_history_is_paginated(): void
    {
        Announcement::factory()->count(21)->create();

        $response = $this->actingAs($this->admin())->get(route('admin.announcements.index'))->assertOk();

        $this->assertCount(20, $response->viewData('announcements')->items());
        $this->assertSame(21, $response->viewData('announcements')->total());
    }

    public function test_empty_state_is_shown_without_history(): void
    {
        $this->actingAs($this->admin())->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertSee('まだ配信履歴がありません');
    }

    public function test_query_count_does_not_grow_with_announcements(): void
    {
        $admin = $this->admin();
        $this->createAnnouncementWithRelations();
        $few = $this->countQueriesForIndex($admin);

        for ($i = 0; $i < 5; $i++) {
            $this->createAnnouncementWithRelations();
        }

        $this->assertSame($few, $this->countQueriesForIndex($admin));
    }

    public function test_non_admin_is_forbidden_and_guest_is_redirected(): void
    {
        $this->get(route('admin.announcements.index'))->assertRedirect(route('login'));

        foreach ([User::factory()->student(), User::factory()->coach()] as $factory) {
            $this->actingAs($factory->inProgress()->create())
                ->get(route('admin.announcements.index'))
                ->assertForbidden();
        }
    }

    private function createAnnouncementWithRelations(): void
    {
        Announcement::factory()->create([
            'target_type' => AnnouncementTargetType::Certification,
            'target_certification_id' => Certification::factory()->published(),
        ]);
        Announcement::factory()->create([
            'target_type' => AnnouncementTargetType::User,
            'target_user_id' => User::factory()->student()->inProgress(),
        ]);
    }

    private function countQueriesForIndex(User $user): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($user)->get(route('admin.announcements.index'))->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
