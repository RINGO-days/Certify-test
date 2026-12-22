<?php

declare(strict_types=1);

namespace App\UseCases\GoogleCalendar;

use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Exceptions\GoogleCalendar\InvalidOAuthStateException;
use App\Models\GoogleCredential;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarGateway;

/**
 * Google 連携の完了。state を検証し、認可コードをトークンへ交換して連携情報を保存する。
 *
 * - state はセッションに保存した値と照合し、一度きりで破棄する(再利用 / 他人のセッションからの流用を拒否)
 * - 再連携は user_id で upsert する(連携情報は常に 1 件)。Google がリフレッシュトークンを再発行しない場合は既存値を保つ
 */
final class CompleteConnectionAction
{
    public function __construct(private readonly GoogleCalendarGateway $gateway) {}

    /**
     * @return string 連携後に戻るサイト内パス
     *
     * @throws InvalidOAuthStateException state が不一致 / 欠落 / 他ユーザーのもの
     * @throws GoogleCalendarException Google との通信に失敗
     */
    public function __invoke(User $user, string $code, ?string $state): string
    {
        $stored = session()->pull(StartConnectionAction::SESSION_KEY);

        if (
            ! is_array($stored)
            || ! is_string($state) || $state === ''
            || ! is_string($stored['state'] ?? null)
            || ! hash_equals($stored['state'], $state)
            || ($stored['user_id'] ?? null) !== $user->id
        ) {
            throw new InvalidOAuthStateException;
        }

        $token = $this->gateway->exchangeCode($code);
        $calendarId = $this->gateway->primaryCalendarId($token['access_token']);

        $existing = GoogleCredential::query()->where('user_id', $user->id)->first();

        GoogleCredential::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'calendar_id' => $calendarId,
                'access_token' => $token['access_token'],
                'refresh_token' => $token['refresh_token'] ?? $existing?->refresh_token,
                'expires_at' => $token['expires_at'],
                'scopes' => $token['scopes'],
                'connected_at' => now(),
            ],
        );

        return StartConnectionAction::safePath(is_string($stored['redirect_path'] ?? null) ? $stored['redirect_path'] : null);
    }
}
