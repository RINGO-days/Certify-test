<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Models\Plan;

/**
 * admin 用のプラン詳細を取得するユースケース。
 * メタ情報用に作成者・最終更新者を、受講者一覧用に紐づく受講者（受講期限の近い順）を Eager Loading する。
 */
final class ShowAction
{
    public function __invoke(Plan $plan): Plan
    {
        return $plan->load([
            'createdBy',
            'updatedBy',
            'users' => fn ($query) => $query->orderBy('plan_expires_at')->orderBy('created_at'),
        ]);
    }
}
