<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Notification;

use App\Models\User;
use App\UseCases\Notification\MarkAllAsReadAction;
use App\UseCases\Notification\MarkAsReadAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

class MarkAsReadActionTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_returns_stored_relative_url_and_marks_read(): void
    {
        $user = User::factory()->student()->inProgress()->create();
        $notification = $this->makeNotification($user, ['url' => '/qa-board/xyz#reply-1']);

        $destination = app(MarkAsReadAction::class)($notification);

        $this->assertSame('/qa-board/xyz#reply-1', $destination);
        $this->assertNotNull($notification->fresh()->read_at);
    }

    /**
     * @dataProvider unsafeUrls
     */
    public function test_falls_back_to_index_for_missing_or_external_url(?string $url): void
    {
        $user = User::factory()->student()->inProgress()->create();
        $notification = $this->makeNotification($user, ['url' => $url]);

        $this->assertSame('/notifications', app(MarkAsReadAction::class)($notification));
    }

    /**
     * @return array<string, array{0: ?string}>
     */
    public static function unsafeUrls(): array
    {
        return [
            'null' => [null],
            'absolute url' => ['https://evil.example.com/'],
            'protocol relative' => ['//evil.example.com/'],
            'not a path' => ['meetings/1'],
        ];
    }

    public function test_mark_all_returns_count_and_leaves_others_untouched(): void
    {
        $user = User::factory()->coach()->inProgress()->create();
        $other = User::factory()->coach()->inProgress()->create();
        $this->makeNotification($user);
        $this->makeNotification($user);
        $this->makeNotification($user, read: true);
        $this->makeNotification($other);

        $this->assertSame(2, app(MarkAllAsReadAction::class)($user));
        $this->assertSame(1, $other->unreadNotifications()->count());
    }
}
