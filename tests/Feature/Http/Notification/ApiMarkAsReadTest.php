<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

/**
 * `POST /api/v1/notifications/{notification}/read`: 自分宛の通知を既読にし、更新後の未読件数と遷移先を返す。
 */
class ApiMarkAsReadTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_guest_gets_401_and_notification_stays_unread(): void
    {
        $notification = $this->makeNotification(User::factory()->student()->inProgress()->create());

        $this->postJson(route('api.v1.notifications.markAsRead', $notification))->assertUnauthorized();
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_owner_marks_as_read_and_gets_unread_count_and_redirect_url(): void
    {
        foreach ([User::factory()->student()->inProgress()->create(), User::factory()->coach()->inProgress()->create()] as $user) {
            $target = $this->makeNotification($user, ['url' => '/meetings/abc']);
            $this->makeNotification($user, createdAt: now()->subMinute());

            $this->actingAs($user)
                ->postJson(route('api.v1.notifications.markAsRead', $target))
                ->assertOk()
                ->assertJsonPath('data.id', $target->id)
                ->assertJsonPath('data.is_unread', false)
                ->assertJsonPath('meta.unread_count', 1)
                ->assertJsonPath('meta.redirect_url', '/meetings/abc');

            $this->assertNotNull($target->fresh()->read_at);
        }
    }

    public function test_other_users_notification_is_forbidden_and_stays_unread(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $intruder = User::factory()->coach()->inProgress()->create();
        $notification = $this->makeNotification($owner);

        $this->actingAs($intruder)
            ->postJson(route('api.v1.notifications.markAsRead', $notification))
            ->assertForbidden();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_admin_is_forbidden_even_for_a_notification_addressed_to_them(): void
    {
        $admin = User::factory()->admin()->create();
        $notification = $this->makeNotification($admin);

        $this->actingAs($admin)
            ->postJson(route('api.v1.notifications.markAsRead', $notification))
            ->assertForbidden();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_unknown_notification_returns_404(): void
    {
        $this->actingAs(User::factory()->student()->inProgress()->create())
            ->postJson(route('api.v1.notifications.markAsRead', '01HZZZZZZZZZZZZZZZZZZZZZZZ'))
            ->assertNotFound();
    }

    public function test_already_read_notification_keeps_its_read_at(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->makeNotification($student, read: true, createdAt: now()->subDays(2));
        $readAt = $notification->fresh()->read_at;

        $this->actingAs($student)->postJson(route('api.v1.notifications.markAsRead', $notification))->assertOk();

        $this->assertEquals($readAt, $notification->fresh()->read_at);
    }

    public function test_unsafe_url_redirects_to_notifications_index(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->makeNotification($student, ['url' => '//evil.example']);

        $this->actingAs($student)
            ->postJson(route('api.v1.notifications.markAsRead', $notification))
            ->assertOk()
            ->assertJsonPath('meta.redirect_url', '/notifications');
    }

    public function test_request_without_csrf_token_is_rejected_with_419(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->makeNotification($student);

        // テスト環境では CSRF 検証が省略されるため、本番相当の環境として扱い、stateful(同一オリジン)のリクエストにする
        $this->app['env'] = 'production';

        $this->actingAs($student)
            ->withHeaders(['Origin' => 'http://localhost:8000'])
            ->postJson(route('api.v1.notifications.markAsRead', $notification))
            ->assertStatus(419);

        $this->assertNull($notification->fresh()->read_at);
    }
}
