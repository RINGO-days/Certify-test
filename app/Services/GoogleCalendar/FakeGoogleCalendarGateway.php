<?php

declare(strict_types=1);

namespace App\Services\GoogleCalendar;

use App\Exceptions\GoogleCalendar\GoogleAuthorizationRevokedException;
use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Services\Contracts\GoogleCalendarGateway;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * ローカル開発 / テスト用の Google 通信実装(`GOOGLE_CALENDAR_DRIVER=fake`)。実 Google には一切接続しない。
 *
 * - 認可: 認可画面を経由せず、すぐ自アプリの callback へ戻す(連携 → 解除の画面動作を確認できる)
 * - 空き判定: 既定では「毎日 20:00〜21:00 が埋まっている」ことにする(Seeder の coach@ の面談可能枠 19:00〜21:00 内)
 * - 予定の登録 / 削除: 呼び出しを配列に記録するだけ
 *
 * テストでは singleton として取り出し、`withBusy()` / `failing()` / `revoked()` で挙動を差し替え、
 * `createdEvents` / `deletedEvents` で呼び出しを検証する。
 */
final class FakeGoogleCalendarGateway implements GoogleCalendarGateway
{
    /** @var list<array{start: CarbonInterface, end: CarbonInterface}>|null null の場合は既定(毎日 20:00〜21:00) */
    private ?array $busy = null;

    private bool $failing = false;

    private bool $revoked = false;

    private bool $omitRefreshToken = false;

    /** @var list<array{access_token: string, calendar_id: string, summary: string, description: string, start: CarbonInterface, end: CarbonInterface, id: string}> */
    public array $createdEvents = [];

    /** @var list<array{access_token: string, calendar_id: string, event_id: string}> */
    public array $deletedEvents = [];

    /** @var list<string> */
    public array $refreshedWith = [];

    public int $busyCalls = 0;

    /**
     * @param list<array{start: CarbonInterface, end: CarbonInterface}> $busy
     */
    public function withBusy(array $busy): self
    {
        $this->busy = $busy;

        return $this;
    }

    /**
     * 以降のすべての Google 通信を失敗させる。
     */
    public function failing(bool $failing = true): self
    {
        $this->failing = $failing;

        return $this;
    }

    /**
     * 以降のトークン更新を「連携が取り消されている」失敗にする。
     */
    public function revoked(bool $revoked = true): self
    {
        $this->revoked = $revoked;

        return $this;
    }

    /**
     * 認可コード交換で refresh_token を返さない(再連携時に Google が再発行しないケース)ようにする。
     */
    public function withoutRefreshToken(bool $omit = true): self
    {
        $this->omitRefreshToken = $omit;

        return $this;
    }

    public function authorizationUrl(string $state): string
    {
        return route('settings.google-calendar.callback', ['code' => 'fake-code', 'state' => $state]);
    }

    public function exchangeCode(string $code): array
    {
        $this->guard();

        return [
            'access_token' => 'fake-access-'.bin2hex(random_bytes(4)),
            'refresh_token' => $this->omitRefreshToken ? null : 'fake-refresh-'.bin2hex(random_bytes(4)),
            'expires_at' => Carbon::now()->addHour(),
            'scopes' => 'fake-scope',
        ];
    }

    public function refreshAccessToken(string $refreshToken): array
    {
        $this->refreshedWith[] = $refreshToken;
        $this->guard();

        if ($this->revoked) {
            throw new GoogleAuthorizationRevokedException('fake: revoked');
        }

        return [
            'access_token' => 'fake-access-'.bin2hex(random_bytes(4)),
            'refresh_token' => $refreshToken,
            'expires_at' => Carbon::now()->addHour(),
            'scopes' => 'fake-scope',
        ];
    }

    public function primaryCalendarId(string $accessToken): string
    {
        $this->guard();

        return 'fake-coach@example.test';
    }

    public function busyIntervals(string $accessToken, string $calendarId, CarbonInterface $from, CarbonInterface $to): array
    {
        $this->busyCalls++;
        $this->guard();

        $source = $this->busy ?? $this->defaultBusy($from, $to);

        return array_values(array_filter(
            $source,
            fn (array $i) => $i['start']->lt($to) && $i['end']->gt($from),
        ));
    }

    public function createEvent(string $accessToken, string $calendarId, string $summary, string $description, CarbonInterface $start, CarbonInterface $end): string
    {
        $this->guard();

        $id = 'fake-event-'.bin2hex(random_bytes(4));
        $this->createdEvents[] = [
            'access_token' => $accessToken,
            'calendar_id' => $calendarId,
            'summary' => $summary,
            'description' => $description,
            'start' => $start,
            'end' => $end,
            'id' => $id,
        ];

        return $id;
    }

    public function deleteEvent(string $accessToken, string $calendarId, string $eventId): void
    {
        $this->guard();

        $this->deletedEvents[] = [
            'access_token' => $accessToken,
            'calendar_id' => $calendarId,
            'event_id' => $eventId,
        ];
    }

    public function revoke(string $token): void
    {
        // 何もしない
    }

    private function guard(): void
    {
        if ($this->failing) {
            throw new GoogleCalendarException('fake: Google との通信に失敗しました。');
        }
    }

    /**
     * @return list<array{start: CarbonInterface, end: CarbonInterface}>
     */
    private function defaultBusy(CarbonInterface $from, CarbonInterface $to): array
    {
        $intervals = [];
        $day = Carbon::instance($from)->startOfDay();

        while ($day->lt($to)) {
            $intervals[] = [
                'start' => $day->copy()->setTime(20, 0),
                'end' => $day->copy()->setTime(21, 0),
            ];
            $day = $day->copy()->addDay();
        }

        return $intervals;
    }
}
