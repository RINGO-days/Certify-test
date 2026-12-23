<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Http\Requests\Notification\IndexRequest;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * 通知ポップオーバー用に、自分宛の最新通知(新しい順・件数固定)と未読総数を返すユースケース。
 *
 * ページネーションはせず、深掘りは /notifications フルページに委ねる。
 * 通知の `data` は JSON を 1 行に持つので関連の先読みは不要で、一覧 1 クエリ + 件数 1 クエリで通知件数に比例しない。
 */
final class ListRecentAction
{
    public const LIMIT = 20;

    /**
     * @return array{notifications: Collection<int, DatabaseNotification>, unreadCount: int}
     */
    public function __invoke(User $user, string $tab): array
    {
        $notifications = $user->notifications()
            ->when($tab === IndexRequest::TAB_UNREAD, fn ($query) => $query->whereNull('read_at'))
            ->reorder()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();

        return [
            'notifications' => $notifications,
            'unreadCount' => $user->unreadNotifications()->count(),
        ];
    }
}
