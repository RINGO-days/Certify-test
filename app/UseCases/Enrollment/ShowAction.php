<?php

declare(strict_types=1);

namespace App\UseCases\Enrollment;

use App\Models\Enrollment;

/**
 * Enrollment 詳細取得 Action。受講生 / コーチ / admin 共通(認可は Controller の Policy で済ませる前提)。
 *
 * 詳細ビューで必要な coaches / 修了証 / 最新の状態遷移ログ / 個人目標を eager load する。
 * 個人目標には親の Enrollment を逆セットし、Blade の @can(目標ごとの Policy 判定)で親を再取得しないようにする。
 */
final class ShowAction
{
    public function __invoke(Enrollment $enrollment): Enrollment
    {
        $enrollment->loadMissing([
            'certification.category',
            'certification.coaches',
            'certificate',
            'latestStatusLog.changedBy',
            'goals',
        ]);

        $enrollment->goals->each(fn ($goal) => $goal->setRelation('enrollment', $enrollment));

        return $enrollment;
    }
}
