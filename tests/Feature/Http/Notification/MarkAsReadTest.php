<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

/**
 * `POST /notifications/{notification}/read`: 自分宛の通知を既読にし、関連する業務画面へ遷移する。
 */
class MarkAsReadTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $notification = $this->makeNotification(User::factory()->student()->inProgress()->create());

        $this->post(route('notifications.markAsRead', $notification))->assertRedirect(route('login'));
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_owner_marks_as_read_and_is_redirected_to_destination(): void
    {
        foreach ([User::factory()->student()->inProgress()->create(), User::factory()->coach()->inProgress()->create()] as $user) {
            $notification = $this->makeNotification($user, ['url' => '/meetings/abc']);

            $this->actingAs($user)
                ->post(route('notifications.markAsRead', $notification))
                ->assertRedirect('/meetings/abc');

            $this->assertNotNull($notification->fresh()->read_at);
        }
    }

    public function test_other_users_notification_is_forbidden_and_stays_unread(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $intruder = User::factory()->coach()->inProgress()->create();
        $notification = $this->makeNotification($owner);

        $this->actingAs($intruder)
            ->post(route('notifications.markAsRead', $notification))
            ->assertForbidden();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_unknown_notification_returns_404(): void
    {
        $this->actingAs(User::factory()->student()->inProgress()->create())
            ->post(route('notifications.markAsRead', '01HZZZZZZZZZZZZZZZZZZZZZZZ'))
            ->assertNotFound();
    }

    public function test_already_read_notification_keeps_its_read_at(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->makeNotification($student, read: true, createdAt: now()->subDays(2));
        $readAt = $notification->fresh()->read_at;

        $this->actingAs($student)->post(route('notifications.markAsRead', $notification))->assertRedirect();

        $this->assertEquals($readAt, $notification->fresh()->read_at);
    }

    public function test_is_not_blocked_for_graduated_student(): void
    {
        $graduated = User::factory()->student()->graduated()->create();
        $notification = $this->makeNotification($graduated);

        $this->actingAs($graduated)->get(route('notifications.index'))->assertOk();
        $this->actingAs($graduated)->post(route('notifications.markAsRead', $notification))->assertRedirect();
        $this->assertNotNull($notification->fresh()->read_at);
    }
}
