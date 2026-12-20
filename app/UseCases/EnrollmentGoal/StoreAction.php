<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\Enrollment;
use App\Models\EnrollmentGoal;

/**
 * 個人目標の追加 Action。受講登録配下に未達成の目標を 1 件作成する。
 */
final class StoreAction
{
    /**
     * @param array{title: string, description?: string|null, target_date?: string|null} $validated
     */
    public function __invoke(Enrollment $enrollment, array $validated): EnrollmentGoal
    {
        return $enrollment->goals()->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'target_date' => $validated['target_date'] ?? null,
        ]);
    }
}
