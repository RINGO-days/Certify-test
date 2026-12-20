<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * 通知(アプリ内 + メール)の受信対象を判定する単一の定義元。
 *
 * - 管理者: 受信対象外(管理者向け通知は本 MVP のスコープ外)
 * - 受講生: 学習中(`in_progress`)のみ対象。招待中 / 修了 / 退会は対象外
 * - コーチ: 常に対象
 */
final class NotificationRecipientService
{
    public function isEligible(User $user): bool
    {
        return match ($user->role) {
            UserRole::Admin => false,
            UserRole::Coach => true,
            UserRole::Student => $user->status === UserStatus::InProgress,
        };
    }

    /**
     * @param iterable<User> $users
     *
     * @return Collection<int, User>
     */
    public function filter(iterable $users): Collection
    {
        return collect($users)
            ->filter(fn (User $user): bool => $this->isEligible($user))
            ->unique('id')
            ->values();
    }
}
