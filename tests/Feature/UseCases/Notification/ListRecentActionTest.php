<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Notification;

use App\Http\Requests\Notification\IndexRequest;
use App\Models\User;
use App\UseCases\Notification\CountUnreadAction;
use App\UseCases\Notification\ListRecentAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

class ListRecentActionTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_returns_own_notifications_newest_first_with_total_unread_count(): void
    {
        $user = User::factory()->student()->inProgress()->create();
        $old = $this->makeNotification($user, read: true, createdAt: now()->subDay());
        $new = $this->makeNotification($user, createdAt: now()->subMinute());
        $this->makeNotification(User::factory()->student()->inProgress()->create());

        $result = app(ListRecentAction::class)($user, IndexRequest::TAB_ALL);

        $this->assertSame([$new->id, $old->id], $result['notifications']->pluck('id')->all());
        $this->assertSame(1, $result['unreadCount']);
    }

    public function test_unread_tab_filters_to_unread_only(): void
    {
        $user = User::factory()->student()->inProgress()->create();
        $unread = $this->makeNotification($user);
        $this->makeNotification($user, read: true, createdAt: now()->subDay());

        $result = app(ListRecentAction::class)($user, IndexRequest::TAB_UNREAD);

        $this->assertSame([$unread->id], $result['notifications']->pluck('id')->all());
    }

    public function test_caps_the_list_at_the_limit_but_counts_all_unread(): void
    {
        $user = User::factory()->student()->inProgress()->create();
        for ($i = 0; $i < ListRecentAction::LIMIT + 3; $i++) {
            $this->makeNotification($user, createdAt: now()->subMinutes($i));
        }

        $result = app(ListRecentAction::class)($user, IndexRequest::TAB_ALL);

        $this->assertCount(ListRecentAction::LIMIT, $result['notifications']);
        $this->assertSame(ListRecentAction::LIMIT + 3, $result['unreadCount']);
    }

    public function test_count_unread_ignores_read_and_other_users_notifications(): void
    {
        $user = User::factory()->student()->inProgress()->create();
        $this->makeNotification($user);
        $this->makeNotification($user, read: true);
        $this->makeNotification(User::factory()->student()->inProgress()->create());

        $this->assertSame(1, app(CountUnreadAction::class)($user));
    }
}
