<?php

declare(strict_types=1);

namespace App\UseCases\Plan;

use App\Exceptions\Plan\PlanNotDeletableException;
use App\Models\Plan;
use Illuminate\Support\Facades\DB;

/**
 * プランを物理削除するユースケース。
 * 参照整合性（受講中ユーザーの plan_id / プラン履歴）を守るため、下書きかつ受講者・履歴なしのプランのみ削除できる。
 */
final class DestroyAction
{
    /**
     * @throws PlanNotDeletableException 削除条件（下書き・受講者なし・履歴なし）を満たさない
     */
    public function __invoke(Plan $plan): void
    {
        DB::transaction(function () use ($plan) {
            if (! $plan->isDeletable()) {
                throw new PlanNotDeletableException;
            }

            $plan->delete();
        });
    }
}
