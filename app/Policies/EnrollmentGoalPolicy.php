<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Enrollment;
use App\Models\EnrollmentGoal;
use App\Models\User;

/**
 * 個人学習目標(EnrollmentGoal)に対する認可ポリシー。
 *
 * - 閲覧: 親の Enrollment を見られる人(本人 / 担当コーチ / admin)。受講登録詳細画面の中でのみ表示されるため
 *   専用の view ability は持たず EnrollmentPolicy::view に委ねる
 * - create / update / delete / markAchieved / unmarkAchieved: 受講生本人のみ(coach / admin / 他受講生は不可)
 *
 * create は親 Enrollment、それ以外は目標そのものを受け取る。
 */
class EnrollmentGoalPolicy
{
    public function create(User $user, Enrollment $enrollment): bool
    {
        return $user->role === UserRole::Student
            && $enrollment->user_id === $user->id;
    }

    public function update(User $user, EnrollmentGoal $goal): bool
    {
        return $this->isOwnerStudent($user, $goal);
    }

    public function delete(User $user, EnrollmentGoal $goal): bool
    {
        return $this->isOwnerStudent($user, $goal);
    }

    public function markAchieved(User $user, EnrollmentGoal $goal): bool
    {
        return $this->isOwnerStudent($user, $goal);
    }

    public function unmarkAchieved(User $user, EnrollmentGoal $goal): bool
    {
        return $this->isOwnerStudent($user, $goal);
    }

    private function isOwnerStudent(User $user, EnrollmentGoal $goal): bool
    {
        $goal->loadMissing('enrollment');

        return $user->role === UserRole::Student
            && $goal->enrollment?->user_id === $user->id;
    }
}
