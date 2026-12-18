<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Enums\PlanStatus;
use App\Models\Plan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * admin 用のプラン一覧を、プラン名キーワード・状態で絞り込んで取得するユースケース。
 * 各行の受講者数は `withCount('users')`（`users_count`）で取得し、N+1 を避ける。
 * 並び順は `sort_order` 昇順 → 作成日時降順（`Plan::scopeOrdered`）。
 */
final class IndexAction
{
    public function __invoke(?string $keyword, ?PlanStatus $status, int $perPage = 20): LengthAwarePaginator
    {
        $query = Plan::query()->withCount('users')->ordered();

        if ($keyword !== null && $keyword !== '') {
            $query->where('name', 'LIKE', '%'.$keyword.'%');
        }

        if ($status !== null) {
            $query->where('status', $status->value);
        }

        return $query
            ->paginate($perPage)
            ->withQueryString();
    }
}
