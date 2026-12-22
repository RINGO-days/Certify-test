<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\GoogleCredential;
use App\Models\User;

/**
 * Google カレンダー連携(コーチ本人のみ)の認可ポリシー。
 *
 * 連携・解除はコーチ本人の操作に限る。管理者を含む他ロールは、他人の連携を操作できない
 * (連携情報は常に「ログイン中のコーチ自身」のものだけを対象にするため、モデルの所有確認は不要)。
 */
class GoogleCredentialPolicy
{
    public function connect(User $user): bool
    {
        return $user->role === UserRole::Coach;
    }

    public function disconnect(User $user, ?GoogleCredential $credential = null): bool
    {
        if ($user->role !== UserRole::Coach) {
            return false;
        }

        return $credential === null || $credential->user_id === $user->id;
    }
}
