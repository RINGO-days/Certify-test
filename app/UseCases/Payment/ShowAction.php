<?php

declare(strict_types=1);

namespace App\UseCases\Payment;

use App\Models\Payment;
use App\Models\User;

/**
 * 決済完了画面に表示する購入内容を取得するユースケース。本人の購入だけを返し、見つからなければ null。
 * 表示のためだけの参照で、ここでは残数を変えない（加算は Webhook のみ）。
 */
final class ShowAction
{
    public function __invoke(User $user, ?string $sessionId): ?Payment
    {
        if ($sessionId === null || $sessionId === '') {
            return null;
        }

        return Payment::query()
            ->with('meetingPack')
            ->where('user_id', $user->id)
            ->where('stripe_checkout_session_id', $sessionId)
            ->first();
    }
}
