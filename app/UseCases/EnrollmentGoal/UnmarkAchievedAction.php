<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentGoal;

use App\Models\EnrollmentGoal;

/**
 * 個人目標の達成解除 Action。冪等で、未達成の目標に対しては何もしない。
 */
final class UnmarkAchievedAction
{
    public function __invoke(EnrollmentGoal $goal): EnrollmentGoal
    {
        if ($goal->isAchieved()) {
            $goal->update(['achieved_at' => null]);
        }

        return $goal;
    }
}
