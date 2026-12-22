<?php

declare(strict_types=1);

namespace App\Services\GoogleCalendar;

use App\Exceptions\GoogleCalendar\GoogleAuthorizationRevokedException;
use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Services\Contracts\GoogleCalendarGateway;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Google\Client;
use Google\Service\Calendar;
use Google\Service\Calendar\Event;
use Google\Service\Calendar\EventDateTime;
use Google\Service\Exception as GoogleServiceException;
use GuzzleHttp\Client as HttpClient;
use Throwable;

/**
 * google/apiclient を使った本番用の Google 通信実装。
 *
 * スコープは最小限: 予定の取得 / 登録 / 削除(calendar.events)と、プライマリカレンダー ID の取得
 * (calendar.calendarlist.readonly)。リフレッシュトークンを得るため access_type=offline + prompt=consent を指定する。
 * 外部通信には短いタイムアウトを設け、あらゆる失敗を GoogleCalendarException に包んで返す。
 */
final class GoogleApiCalendarGateway implements GoogleCalendarGateway
{
    private const SCOPES = [
        Calendar::CALENDAR_EVENTS,
        Calendar::CALENDAR_CALENDARLIST_READONLY,
    ];

    private const CONNECT_TIMEOUT_SECONDS = 3;

    private const TIMEOUT_SECONDS = 5;

    public function __construct(private readonly BusyEventFilter $busyFilter) {}

    public function authorizationUrl(string $state): string
    {
        $client = $this->client();
        $client->setState($state);

        return $client->createAuthUrl();
    }

    public function exchangeCode(string $code): array
    {
        try {
            $token = $this->client()->fetchAccessTokenWithAuthCode($code);
        } catch (Throwable $e) {
            throw new GoogleCalendarException('Google の認可コードの交換に失敗しました。', 0, $e);
        }

        return $this->normalizeToken($token, null);
    }

    public function refreshAccessToken(string $refreshToken): array
    {
        try {
            $token = $this->client()->fetchAccessTokenWithRefreshToken($refreshToken);
        } catch (Throwable $e) {
            throw new GoogleCalendarException('Google のアクセストークン更新に失敗しました。', 0, $e);
        }

        return $this->normalizeToken($token, $refreshToken);
    }

    public function primaryCalendarId(string $accessToken): string
    {
        try {
            $entry = $this->calendar($accessToken)->calendarList->get('primary');
        } catch (Throwable $e) {
            throw new GoogleCalendarException('Google のカレンダー情報の取得に失敗しました。', 0, $e);
        }

        $id = $entry->getId();
        if (! is_string($id) || $id === '') {
            throw new GoogleCalendarException('Google のカレンダー ID を取得できませんでした。');
        }

        return $id;
    }

    public function busyIntervals(string $accessToken, string $calendarId, CarbonInterface $from, CarbonInterface $to): array
    {
        try {
            $events = [];
            $pageToken = null;
            $service = $this->calendar($accessToken);

            do {
                $params = [
                    'timeMin' => $from->toRfc3339String(),
                    'timeMax' => $to->toRfc3339String(),
                    'singleEvents' => true,
                    'orderBy' => 'startTime',
                    'maxResults' => 250,
                ];
                if ($pageToken !== null) {
                    $params['pageToken'] = $pageToken;
                }

                $page = $service->events->listEvents($calendarId, $params);
                foreach ($page->getItems() as $item) {
                    $events[] = $this->toArray($item);
                }
                $pageToken = $page->getNextPageToken();
            } while ($pageToken);
        } catch (Throwable $e) {
            throw new GoogleCalendarException('Google カレンダーの予定取得に失敗しました。', 0, $e);
        }

        return $this->busyFilter->intervals($events);
    }

    public function createEvent(string $accessToken, string $calendarId, string $summary, string $description, CarbonInterface $start, CarbonInterface $end): string
    {
        $timezone = (string) config('app.timezone');

        $event = new Event;
        $event->setSummary($summary);
        $event->setDescription($description);
        $event->setStart($this->dateTime($start, $timezone));
        $event->setEnd($this->dateTime($end, $timezone));

        try {
            $created = $this->calendar($accessToken)->events->insert($calendarId, $event, ['sendUpdates' => 'none']);
        } catch (Throwable $e) {
            throw new GoogleCalendarException('Google カレンダーへの予定登録に失敗しました。', 0, $e);
        }

        $id = $created->getId();
        if (! is_string($id) || $id === '') {
            throw new GoogleCalendarException('Google の予定 ID を取得できませんでした。');
        }

        return $id;
    }

    public function deleteEvent(string $accessToken, string $calendarId, string $eventId): void
    {
        try {
            $this->calendar($accessToken)->events->delete($calendarId, $eventId, ['sendUpdates' => 'none']);
        } catch (GoogleServiceException $e) {
            // 既に Google 側で削除済みなら目的は達成されている
            if (in_array($e->getCode(), [404, 410], true)) {
                return;
            }

            throw new GoogleCalendarException('Google カレンダーの予定削除に失敗しました。', 0, $e);
        } catch (Throwable $e) {
            throw new GoogleCalendarException('Google カレンダーの予定削除に失敗しました。', 0, $e);
        }
    }

    public function revoke(string $token): void
    {
        try {
            $this->client()->revokeToken($token);
        } catch (Throwable) {
            // ベストエフォート: 失効に失敗しても連携解除は進める
        }
    }

    private function client(): Client
    {
        $client = new Client;
        $client->setClientId((string) config('services.google.client_id'));
        $client->setClientSecret((string) config('services.google.client_secret'));
        $client->setRedirectUri((string) config('services.google.redirect'));
        $client->setScopes(self::SCOPES);
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setHttpClient(new HttpClient([
            'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
            'timeout' => self::TIMEOUT_SECONDS,
        ]));

        return $client;
    }

    private function calendar(string $accessToken): Calendar
    {
        $client = $this->client();
        $client->setAccessToken(['access_token' => $accessToken]);

        return new Calendar($client);
    }

    /**
     * @param array<string, mixed>|mixed $token
     *
     * @return array{access_token: string, refresh_token: ?string, expires_at: CarbonInterface, scopes: ?string}
     */
    private function normalizeToken(mixed $token, ?string $fallbackRefreshToken): array
    {
        if (! is_array($token)) {
            throw new GoogleCalendarException('Google のトークン応答が不正です。');
        }

        if (isset($token['error'])) {
            if ($token['error'] === 'invalid_grant') {
                throw new GoogleAuthorizationRevokedException('Google の連携が取り消されています。');
            }

            throw new GoogleCalendarException('Google がトークンの発行を拒否しました: '.(string) $token['error']);
        }

        $accessToken = $token['access_token'] ?? null;
        if (! is_string($accessToken) || $accessToken === '') {
            throw new GoogleCalendarException('Google のトークン応答に access_token がありません。');
        }

        return [
            'access_token' => $accessToken,
            'refresh_token' => is_string($token['refresh_token'] ?? null) ? $token['refresh_token'] : $fallbackRefreshToken,
            'expires_at' => Carbon::now()->addSeconds((int) ($token['expires_in'] ?? 3600)),
            'scopes' => is_string($token['scope'] ?? null) ? $token['scope'] : null,
        ];
    }

    private function dateTime(CarbonInterface $at, string $timezone): EventDateTime
    {
        $dateTime = new EventDateTime;
        $dateTime->setDateTime($at->toRfc3339String());
        $dateTime->setTimeZone($timezone);

        return $dateTime;
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(Event $event): array
    {
        $attendees = [];
        foreach ($event->getAttendees() ?? [] as $attendee) {
            $attendees[] = [
                'self' => (bool) $attendee->getSelf(),
                'responseStatus' => $attendee->getResponseStatus(),
            ];
        }

        return [
            'status' => $event->getStatus(),
            'transparency' => $event->getTransparency(),
            'start' => [
                'dateTime' => $event->getStart()?->getDateTime(),
                'date' => $event->getStart()?->getDate(),
            ],
            'end' => [
                'dateTime' => $event->getEnd()?->getDateTime(),
                'date' => $event->getEnd()?->getDate(),
            ],
            'attendees' => $attendees,
        ];
    }
}
