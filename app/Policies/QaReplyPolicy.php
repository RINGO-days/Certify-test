<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問掲示板の回答の認可ポリシー。
 *
 * - 投稿: 受講生・コーチ(スレッドを閲覧できる範囲のみ)。管理者は不可
 * - 編集: 投稿者本人のみ(管理者による内容編集は不可)
 * - 削除: 投稿者本人 + 管理者(モデレーション)
 */
class QaReplyPolicy
{
    public function __construct(private readonly QaThreadPolicy $threadPolicy) {}

    public function create(User $auth, QaThread $thread): bool
    {
        return in_array($auth->role, [UserRole::Student, UserRole::Coach], true)
            && $this->threadPolicy->canView($auth, $thread);
    }

    public function update(User $auth, QaReply $reply): bool
    {
        return $this->isViewableAuthor($auth, $reply);
    }

    public function delete(User $auth, QaReply $reply): bool
    {
        if ($auth->role === UserRole::Admin) {
            return true;
        }

        return $this->isViewableAuthor($auth, $reply);
    }

    private function isViewableAuthor(User $auth, QaReply $reply): bool
    {
        return in_array($auth->role, [UserRole::Student, UserRole::Coach], true)
            && $reply->user_id === $auth->id
            && $this->threadPolicy->canView($auth, $reply->thread);
    }
}
