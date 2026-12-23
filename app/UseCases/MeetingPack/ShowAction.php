<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Models\MeetingPack;

/**
 * admin 用の面談パック詳細を取得するユースケース。メタ情報表示用に作成者・最終更新者、
 * 購入履歴として直近の購入記録（購入者付き・新しい順に 20 件）を Eager Loading する。
 */
final class ShowAction
{
    private const RECENT_PAYMENTS = 20;

    public function __invoke(MeetingPack $pack): MeetingPack
    {
        return $pack->load([
            'createdBy',
            'updatedBy',
            'payments' => fn ($query) => $query->with('user')->latest()->limit(self::RECENT_PAYMENTS),
        ]);
    }
}
