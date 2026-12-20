<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Models\User;

/**
 * 自分宛の未読通知をまとめて既読にするユースケース。他人宛の通知には触れない。
 */
final class MarkAllAsReadAction
{
    /**
     * @return int 既読にした件数
     */
    public function __invoke(User $user): int
    {
        return $user->unreadNotifications()->update(['read_at' => now()]);
    }
}
