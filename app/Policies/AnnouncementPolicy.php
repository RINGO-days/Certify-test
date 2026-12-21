<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\User;

/**
 * 管理者お知らせの認可ルール。全 ability が admin のみ true。
 * 配信は不可逆のため、update / delete の ability は持たない。
 */
class AnnouncementPolicy
{
    public function viewAny(User $auth): bool
    {
        return $this->isAdmin($auth);
    }

    public function view(User $auth, Announcement $announcement): bool
    {
        return $this->isAdmin($auth);
    }

    public function create(User $auth): bool
    {
        return $this->isAdmin($auth);
    }

    private function isAdmin(User $auth): bool
    {
        return $auth->role === UserRole::Admin;
    }
}
