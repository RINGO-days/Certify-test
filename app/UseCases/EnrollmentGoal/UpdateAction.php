<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;

/**
 * 個人目標の編集 Action。タイトル / 詳細 / 目標期日のみ更新し、達成状態(achieved_at)には触れない。
 */
final class UpdateAction
{
    /**
     * @param array{title: string, description?: string|null, target_date?: string|null} $validated
     */
    public function __invoke(EnrollmentGoal $goal, array $validated): EnrollmentGoal
    {
        $goal->update([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'target_date' => $validated['target_date'] ?? null,
        ]);

        return $goal;
    }
}
