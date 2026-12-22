<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;

/**
 * 受講生本人の面談回数履歴閲覧・追加面談の購入に関する認可。
 */
class MeetingQuotaPolicy
{
    /**
     * 面談回数履歴の閲覧。本人のみ可。
     */
    public function viewHistory(User $auth, User $target): bool
    {
        return $auth->id === $target->id;
    }

    /**
     * 追加面談パックの購入。学習中(in_progress)の受講生のみ可。
     *
     * ルートの `active-learning` ミドルウェアは現状 in_progress 以外を弾かないため、状態の検証はここで必ず行う。
     * コーチ・管理者・修了者・退会者は購入できない。
     */
    public function purchase(User $auth): bool
    {
        return $auth->role === UserRole::Student && $auth->status === UserStatus::InProgress;
    }
}
