<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\UserRole;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * 質問掲示板で選べる資格の一覧(絞り込みチップ・投稿フォームの選択肢)を返すユースケース。
 *
 * admin=公開停止中を含む全資格 / student=公開済 / coach=担当かつ公開済。
 */
final class CertificationOptionsAction
{
    /**
     * @return Collection<int, Certification>
     */
    public function __invoke(User $viewer): Collection
    {
        return Certification::query()
            ->when($viewer->role !== UserRole::Admin, fn ($q) => $q->published())
            ->when($viewer->role === UserRole::Coach, fn ($q) => $q->assignedTo($viewer))
            ->orderBy('name')
            ->get();
    }
}
