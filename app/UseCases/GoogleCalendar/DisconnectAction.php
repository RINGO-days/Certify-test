<?php

declare(strict_types=1);

namespace App\UseCases\GoogleCalendar;

use App\Models\User;
use App\Services\Contracts\GoogleCalendarGateway;

/**
 * Google 連携の解除。連携情報を削除し、Google 側のトークン失効をベストエフォートで試みる。
 *
 * 解除前に登録済みの Google 側の予定は削除しない(LMS 内の予約も残る)。未連携でも何も起きない(冪等)。
 */
final class DisconnectAction
{
    public function __construct(private readonly GoogleCalendarGateway $gateway) {}

    public function __invoke(User $user): void
    {
        $credential = $user->googleCredential;
        if ($credential === null) {
            return;
        }

        $token = $credential->refresh_token ?? $credential->access_token;
        $credential->delete();

        $this->gateway->revoke($token);
    }
}
