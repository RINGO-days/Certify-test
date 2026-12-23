<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

/**
 * `POST /api/v1/notifications/read-all`: 自分宛の未読をまとめて既読にする(他人宛には触れない)。
 */
class ApiMarkAllAsReadTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_guest_gets_401(): void
    {
        $notification = $this->makeNotification(User::factory()->student()->inProgress()->create());

        $this->postJson(route('api.v1.notifications.markAllAsRead'))->assertUnauthorized();
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_marks_only_own_unread_notifications_as_read(): void
    {
        foreach ([User::factory()->student()->inProgress()->create(), User::factory()->coach()->inProgress()->create()] as $user) {
            $other = User::factory()->student()->inProgress()->create();
            $mine = [$this->makeNotification($user), $this->makeNotification($user, createdAt: now()->subMinute())];
            $others = $this->makeNotification($other);

            $this->actingAs($user)
                ->postJson(route('api.v1.notifications.markAllAsRead'))
                ->assertOk()
                ->assertExactJson(['meta' => ['unread_count' => 0]]);

            foreach ($mine as $notification) {
                $this->assertNotNull($notification->fresh()->read_at);
            }
            $this->assertNull($others->fresh()->read_at);
        }
    }

    public function test_admin_is_forbidden_and_own_notifications_stay_unread(): void
    {
        $admin = User::factory()->admin()->create();
        $notification = $this->makeNotification($admin);

        $this->actingAs($admin)->postJson(route('api.v1.notifications.markAllAsRead'))->assertForbidden();

        $this->assertNull($notification->fresh()->read_at);
    }
}
