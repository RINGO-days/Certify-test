<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

class ShowTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_owner_reads_full_announcement_body_without_marking_as_read(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->makeNotification($student, [
            'notification_type' => 'admin_announcement',
            'title' => '運営のお知らせ',
            'message' => '要約',
            'body' => "全文の 1 行目\n全文の 2 行目",
        ]);

        $this->actingAs($student)->get(route('notifications.show', $notification))
            ->assertOk()
            ->assertSee('運営からのお知らせ')
            ->assertSee("全文の 1 行目\n全文の 2 行目");

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_clicking_the_list_row_marks_as_read_and_opens_the_detail(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->makeNotification($student, ['notification_type' => 'admin_announcement']);
        $url = route('notifications.show', $notification, false);
        $notification->update(['data' => array_merge($notification->data, ['url' => $url])]);

        $this->actingAs($student)->post(route('notifications.markAsRead', $notification))->assertRedirect($url);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_other_users_notification_is_forbidden_and_guest_is_redirected(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $notification = $this->makeNotification($owner);

        $this->get(route('notifications.show', $notification))->assertRedirect(route('login'));

        foreach ([User::factory()->student(), User::factory()->admin()] as $factory) {
            $this->actingAs($factory->inProgress()->create())
                ->get(route('notifications.show', $notification))
                ->assertForbidden();
        }
    }
}
