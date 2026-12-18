<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CertificationStatus;
use App\Enums\UserRole;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * 質問掲示板スレッドの認可ポリシー。
 *
 * - 投稿・編集・解決切替: 受講生(投稿者本人)のみ。管理者・コーチは不可
 * - 閲覧: admin=全件 / student=公開済資格 / coach=担当かつ公開済資格(公開停止中は存在自体を 404 で隠す)
 * - 削除: 受講生は自分のスレッドで回答が 0 件のときのみ。admin は常に可
 * 一覧の可視範囲は `QaThread::scopeVisibleTo` と同じ規則を表す。
 */
class QaThreadPolicy
{
    public function viewAny(User $auth): bool
    {
        return true;
    }

    public function view(User $auth, QaThread $thread): Response
    {
        if ($auth->role === UserRole::Admin) {
            return Response::allow();
        }

        $certification = $thread->certification;

        if ($certification === null || $certification->status !== CertificationStatus::Published) {
            return Response::denyAsNotFound();
        }

        if ($auth->role === UserRole::Coach
            && ! $certification->coaches()->where('users.id', $auth->id)->exists()) {
            return Response::deny('担当外の資格のスレッドは操作できません。');
        }

        return Response::allow();
    }

    public function create(User $auth): bool
    {
        return $auth->role === UserRole::Student;
    }

    public function update(User $auth, QaThread $thread): bool
    {
        return $this->isViewableAuthor($auth, $thread);
    }

    public function delete(User $auth, QaThread $thread): bool
    {
        if ($auth->role === UserRole::Admin) {
            return true;
        }

        return $this->isViewableAuthor($auth, $thread) && ! $thread->replies()->exists();
    }

    public function resolve(User $auth, QaThread $thread): bool
    {
        return $this->isViewableAuthor($auth, $thread);
    }

    public function unresolve(User $auth, QaThread $thread): bool
    {
        return $this->isViewableAuthor($auth, $thread);
    }

    /**
     * スレッドを閲覧できるか(Response ではなく bool で欲しい呼び出し元向け)。
     */
    public function canView(User $auth, QaThread $thread): bool
    {
        return $this->view($auth, $thread)->allowed();
    }

    private function isViewableAuthor(User $auth, QaThread $thread): bool
    {
        return $auth->role === UserRole::Student
            && $thread->user_id === $auth->id
            && $this->canView($auth, $thread);
    }
}
