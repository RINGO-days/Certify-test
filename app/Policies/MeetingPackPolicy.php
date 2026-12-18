<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\MeetingPack;
use App\Models\User;

/**
 * 面談パック（追加購入用 SKU マスタ）の認可ルール。全 ability が admin のみ true。
 *
 * 状態に依存するルール（公開中は削除不可 / 状態遷移の開始状態）は Policy ではなく各 Action が検証し、
 * 違反時はドメイン例外（HTTP 409）を投げる。
 */
class MeetingPackPolicy
{
    public function viewAny(User $auth): bool
    {
        return $this->isAdmin($auth);
    }

    public function view(User $auth, MeetingPack $pack): bool
    {
        return $this->isAdmin($auth);
    }

    public function create(User $auth): bool
    {
        return $this->isAdmin($auth);
    }

    public function update(User $auth, MeetingPack $pack): bool
    {
        return $this->isAdmin($auth);
    }

    public function delete(User $auth, MeetingPack $pack): bool
    {
        return $this->isAdmin($auth);
    }

    public function publish(User $auth, MeetingPack $pack): bool
    {
        return $this->isAdmin($auth);
    }

    public function archive(User $auth, MeetingPack $pack): bool
    {
        return $this->isAdmin($auth);
    }

    public function unarchive(User $auth, MeetingPack $pack): bool
    {
        return $this->isAdmin($auth);
    }

    private function isAdmin(User $auth): bool
    {
        return $auth->role === UserRole::Admin;
    }
}
