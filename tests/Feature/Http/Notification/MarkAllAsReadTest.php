<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

/**
 * `POST /notifications/read-all`: 自分宛の未読通知をまとめて既読にする(他人宛は変化しない)。
 */
class MarkAllAsReadTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post(route('notifications.markAllAsRead'))->assertRedirect(route('login'));
    }

    public function test_marks_only_own_unread_notifications_as_read(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $other = User::factory()->coach()->inProgress()->create();
        $mine = [$this->makeNotification($student), $this->makeNotification($student)];
        $others = $this->makeNotification($other);

        $this->actingAs($student)
            ->post(route('notifications.markAllAsRead'))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('success');

        foreach ($mine as $notification) {
            $this->assertNotNull($notification->fresh()->read_at);
        }
        $this->assertNull($others->fresh()->read_at);
        $this->assertSame(0, $student->unreadNotifications()->count());
    }

    public function test_route_does_not_collide_with_single_read_route(): void
    {
        $this->assertSame('/notifications/read-all', route('notifications.markAllAsRead', absolute: false));
        $this->assertStringEndsWith('/read', route('notifications.markAsRead', 'x', false));
    }
}
