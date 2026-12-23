<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use App\UseCases\Notification\ListRecentAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

/**
 * `GET /api/v1/notifications`: 通知ポップオーバー向けに、自分宛の最新通知を JSON で返す。
 */
class ApiIndexTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_guest_gets_401_json(): void
    {
        $this->getJson(route('api.v1.notifications.index'))->assertUnauthorized();
    }

    public function test_student_and_coach_get_only_their_own_notifications_newest_first(): void
    {
        foreach ([User::factory()->student()->inProgress()->create(), User::factory()->coach()->inProgress()->create()] as $user) {
            $other = User::factory()->student()->inProgress()->create();
            $old = $this->makeNotification($user, ['title' => '古い'], read: true, createdAt: now()->subDays(2));
            $new = $this->makeNotification($user, ['title' => '新しい', 'url' => '/meetings/abc'], createdAt: now()->subMinute());
            $this->makeNotification($other, ['title' => '他人の通知']);

            $response = $this->actingAs($user)
                ->getJson(route('api.v1.notifications.index'))
                ->assertOk()
                ->assertJsonPath('meta.unread_count', 1)
                ->assertJsonCount(2, 'data')
                ->assertJsonPath('data.0.id', $new->id)
                ->assertJsonPath('data.0.title', '新しい')
                ->assertJsonPath('data.0.url', '/meetings/abc')
                ->assertJsonPath('data.0.is_unread', true)
                ->assertJsonPath('data.1.id', $old->id)
                ->assertJsonPath('data.1.is_unread', false);

            $this->assertStringNotContainsString('他人の通知', $response->getContent());
            $response->assertJsonStructure(['data' => [['id', 'type', 'title', 'message', 'url', 'is_unread', 'read_at', 'created_at', 'created_at_human']], 'meta' => ['unread_count']]);
        }
    }

    public function test_admin_is_forbidden(): void
    {
        $admin = User::factory()->admin()->create();
        $this->makeNotification($admin);

        $this->actingAs($admin)->getJson(route('api.v1.notifications.index'))->assertForbidden();
    }

    public function test_unread_tab_returns_only_unread_but_unread_count_is_the_total(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $unread = $this->makeNotification($student, ['title' => '未読']);
        $this->makeNotification($student, ['title' => '既読'], read: true);

        $this->actingAs($student)
            ->getJson(route('api.v1.notifications.index', ['tab' => 'unread']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $unread->id)
            ->assertJsonPath('meta.unread_count', 1);
    }

    public function test_invalid_tab_returns_422(): void
    {
        $this->actingAs(User::factory()->student()->inProgress()->create())
            ->getJson(route('api.v1.notifications.index', ['tab' => 'bogus']))
            ->assertUnprocessable();
    }

    public function test_empty_list_returns_empty_data_and_zero_count(): void
    {
        $this->actingAs(User::factory()->student()->inProgress()->create())
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['unread_count' => 0]]);
    }

    public function test_unsafe_destination_url_falls_back_to_notifications_index(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $this->makeNotification($student, ['url' => 'https://evil.example/phish']);
        $this->makeNotification($student, ['url' => '//evil.example'], createdAt: now()->subMinute());

        $this->actingAs($student)
            ->getJson(route('api.v1.notifications.index'))
            ->assertOk()
            ->assertJsonPath('data.0.url', '/notifications')
            ->assertJsonPath('data.1.url', '/notifications');
    }

    public function test_list_is_capped_and_query_count_does_not_grow_with_notifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $this->makeNotification($student);

        $countQueries = function () use ($student): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($student)->getJson(route('api.v1.notifications.index'))->assertOk();

            return count(DB::getQueryLog());
        };
        $few = $countQueries();

        for ($i = 0; $i < ListRecentAction::LIMIT + 5; $i++) {
            $this->makeNotification($student, createdAt: now()->subMinutes($i + 1));
        }
        $many = $countQueries();

        $this->assertSame($few, $many);
        $this->actingAs($student)
            ->getJson(route('api.v1.notifications.index'))
            ->assertJsonCount(ListRecentAction::LIMIT, 'data');
    }

    public function test_is_not_blocked_for_graduated_student(): void
    {
        $graduated = User::factory()->student()->graduated()->create();
        $this->makeNotification($graduated);

        $this->actingAs($graduated)->getJson(route('api.v1.notifications.index'))->assertOk()->assertJsonCount(1, 'data');
    }
}
