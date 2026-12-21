<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;

/**
 * 受講生メモ(EnrollmentNote)に対する認可ポリシー。
 *
 * - viewAny / create: 担当資格のコーチ / admin(受講生は本人でも不可)
 * - update / delete: admin、または担当資格を持ち続けている作成者本人のコーチ
 * - 親の受講登録が削除(SoftDelete)されている場合は、全員すべて不可
 *
 * viewAny / create は親 Enrollment、update / delete はメモそのものを受け取る。
 */
class EnrollmentNotePolicy
{
    public function viewAny(User $user, Enrollment $enrollment): bool
    {
        return $this->canAccess($user, $enrollment);
    }

    public function create(User $user, Enrollment $enrollment): bool
    {
        return $this->canAccess($user, $enrollment);
    }

    public function update(User $user, EnrollmentNote $note): bool
    {
        return $this->canManage($user, $note);
    }

    public function delete(User $user, EnrollmentNote $note): bool
    {
        return $this->canManage($user, $note);
    }

    private function canManage(User $user, EnrollmentNote $note): bool
    {
        if ($user->role === UserRole::Coach && $note->author_id !== $user->id) {
            return false;
        }

        $note->loadMissing('enrollment');

        return $note->enrollment !== null && $this->canAccess($user, $note->enrollment);
    }

    private function canAccess(User $user, Enrollment $enrollment): bool
    {
        if ($enrollment->trashed()) {
            return false;
        }

        return match ($user->role) {
            UserRole::Admin => true,
            UserRole::Coach => $this->isAssignedCoach($enrollment, $user),
            UserRole::Student => false,
        };
    }

    private function isAssignedCoach(Enrollment $enrollment, User $coach): bool
    {
        $enrollment->loadMissing('certification.coaches');

        return $enrollment->certification?->coaches->contains('id', $coach->id) ?? false;
    }
}
