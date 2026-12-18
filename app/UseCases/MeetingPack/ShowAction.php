<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Models\MeetingPack;

/**
 * admin 用の面談パック詳細を取得するユースケース。メタ情報表示用に作成者・最終更新者を Eager Loading する。
 *
 * 購入履歴（Payment）は購入導線チケットで実装されるため、ここでは取得しない。
 */
final class ShowAction
{
    public function __invoke(MeetingPack $pack): MeetingPack
    {
        return $pack->load(['createdBy', 'updatedBy']);
    }
}
