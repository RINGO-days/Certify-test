<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * アプリ内通知(`DatabaseNotification`)に対する認可ポリシー。
 *
 * - viewAny: 認証ユーザーなら誰でも自分宛の一覧を開ける(取得スコープは Action 側で自分宛に絞る)
 * - view: 自分宛の通知のみ詳細を開ける
 * - markAsRead: 自分宛の通知のみ。他人宛の通知は既読化できない
 */
class NotificationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, DatabaseNotification $notification): bool
    {
        return $this->isOwnedBy($user, $notification);
    }

    public function markAsRead(User $user, DatabaseNotification $notification): bool
    {
        return $this->isOwnedBy($user, $notification);
    }

    private function isOwnedBy(User $user, DatabaseNotification $notification): bool
    {
        return $notification->notifiable_type === $user->getMorphClass()
            && (string) $notification->notifiable_id === (string) $user->getKey();
    }
}
