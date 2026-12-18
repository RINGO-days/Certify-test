<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Plan;
use App\Models\User;

/**
 * 受講プラン（マスタ）の認可ルール。全 ability が admin のみ true。
 *
 * 状態遷移の開始状態の検証は各 Action が行い、違反時はドメイン例外（HTTP 409）を投げる。
 * `delete` のみ、Blade が `@can('delete')` だけで削除ボタンを出し分けるため、削除可否（下書き・受講者なし・履歴なし）も含める。
 */
class PlanPolicy
{
    public function viewAny(User $auth): bool
    {
        return $this->isAdmin($auth);
    }

    public function view(User $auth, Plan $plan): bool
    {
        return $this->isAdmin($auth);
    }

    public function create(User $auth): bool
    {
        return $this->isAdmin($auth);
    }

    public function update(User $auth, Plan $plan): bool
    {
        return $this->isAdmin($auth);
    }

    public function delete(User $auth, Plan $plan): bool
    {
        return $this->isAdmin($auth) && $plan->isDeletable();
    }

    public function publish(User $auth, Plan $plan): bool
    {
        return $this->isAdmin($auth);
    }

    public function archive(User $auth, Plan $plan): bool
    {
        return $this->isAdmin($auth);
    }

    public function unarchive(User $auth, Plan $plan): bool
    {
        return $this->isAdmin($auth);
    }

    private function isAdmin(User $auth): bool
    {
        return $auth->role === UserRole::Admin;
    }
}
