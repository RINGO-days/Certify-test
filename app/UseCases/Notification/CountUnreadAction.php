<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Models\User;

/**
 * 自分宛の未読通知の件数を返すユースケース。既読化後にバッジを再計算する JSON API が使う。
 */
final class CountUnreadAction
{
    public function __invoke(User $user): int
    {
        return $user->unreadNotifications()->count();
    }
}
