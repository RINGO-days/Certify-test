<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Exceptions\GoogleCalendar\GoogleAuthorizationRevokedException;
use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use Carbon\CarbonInterface;

/**
 * Google(OAuth / Calendar API)との通信を担う境界。トークンの保存・更新判断は持たない(呼び出し側の責務)。
 *
 * 実装は本番用の `GoogleApiCalendarGateway` と、ローカル / テスト用の `FakeGoogleCalendarGateway`。
 * `GOOGLE_CALENDAR_DRIVER`(google / fake)で切り替える。通信失敗は GoogleCalendarException で表す。
 *
 * トークン配列の形: ['access_token' => string, 'refresh_token' => ?string, 'expires_at' => CarbonInterface, 'scopes' => ?string]
 */
interface GoogleCalendarGateway
{
    /**
     * 認可画面の URL を作る。
     */
    public function authorizationUrl(string $state): string;

    /**
     * 認可コードをトークンへ交換する。
     *
     * @return array{access_token: string, refresh_token: ?string, expires_at: CarbonInterface, scopes: ?string}
     *
     * @throws GoogleCalendarException
     */
    public function exchangeCode(string $code): array;

    /**
     * リフレッシュトークンでアクセストークンを更新する。refresh_token は返らない場合がある。
     *
     * @return array{access_token: string, refresh_token: ?string, expires_at: CarbonInterface, scopes: ?string}
     *
     * @throws GoogleAuthorizationRevokedException 取り消し / 失効(invalid_grant)
     * @throws GoogleCalendarException
     */
    public function refreshAccessToken(string $refreshToken): array;

    /**
     * 連携したアカウントのプライマリカレンダー ID(通常はメールアドレス)を返す。
     *
     * @throws GoogleCalendarException
     */
    public function primaryCalendarId(string $accessToken): string;

    /**
     * [$from, $to) に重なる「埋まっている」時間帯を返す。
     * 終日予定 / 空き時間 / 辞退済み / キャンセル済みの予定は含めない。
     *
     * @return list<array{start: CarbonInterface, end: CarbonInterface}>
     *
     * @throws GoogleCalendarException
     */
    public function busyIntervals(string $accessToken, string $calendarId, CarbonInterface $from, CarbonInterface $to): array;

    /**
     * 予定を登録して Google 側の予定 ID を返す。参加者は招待しない(招待メールを出さない)。
     *
     * @throws GoogleCalendarException
     */
    public function createEvent(string $accessToken, string $calendarId, string $summary, string $description, CarbonInterface $start, CarbonInterface $end): string;

    /**
     * 予定を削除する。Google 側で既に削除済み(404 / 410)の場合は成功扱い。
     *
     * @throws GoogleCalendarException
     */
    public function deleteEvent(string $accessToken, string $calendarId, string $eventId): void;

    /**
     * 連携解除時にトークンを失効させる(ベストエフォート)。
     */
    public function revoke(string $token): void;
}
