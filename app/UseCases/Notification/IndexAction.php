<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Http\Requests\Notification\IndexRequest;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 自分宛の通知一覧(新しい順・ページネーション)と未読件数の取得ユースケース。
 *
 * 通知の `data` は JSON を 1 行に持つので関連の先読みは不要。一覧 1 クエリ + 件数 1 クエリで、通知件数に比例して増えない。
 */
final class IndexAction
{
    public const PER_PAGE = 15;

    /**
     * @return array{notifications: LengthAwarePaginator<DatabaseNotification>, unreadCount: int}
     */
    public function __invoke(User $user, string $tab): array
    {
        $notifications = $user->notifications()
            ->when($tab === IndexRequest::TAB_UNREAD, fn ($query) => $query->whereNull('read_at'))
            ->reorder()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            'notifications' => $notifications,
            'unreadCount' => $user->unreadNotifications()->count(),
        ];
    }
}
