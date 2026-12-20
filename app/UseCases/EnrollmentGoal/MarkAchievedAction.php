<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;

/**
 * 個人目標の達成マーク Action。冪等で、既に達成済みなら最初の達成日時を保持する。
 */
final class MarkAchievedAction
{
    public function __invoke(EnrollmentGoal $goal): EnrollmentGoal
    {
        if (! $goal->isAchieved()) {
            $goal->update(['achieved_at' => now()]);
        }

        return $goal;
    }
}
