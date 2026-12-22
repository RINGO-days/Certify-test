<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\GoogleCalendar\GoogleAuthorizationRevokedException;
use App\Models\GoogleCredential;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarGateway;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 連携済コーチの Google カレンダーに対する、面談機能向けの窓口。
 *
 * - トークン管理: 期限切れ(または直前)のアクセストークンをリフレッシュトークンで更新して保存し直す
 * - フォールバック: Google との通信失敗はすべてここで捕捉し、ログに残して「利用不可」として返す。
 *   面談の空き枠表示 / 予約 / キャンセルといった根幹機能を Google の障害で止めないための境界
 * - 未連携コーチ(googleCredential なし)は常に「利用不可」として扱い、Google には一切触れない
 */
final class GoogleCalendarService
{
    /** 面談 1 件の長さ(分)。面談は 60 分固定。 */
    private const MEETING_MINUTES = 60;

    public function __construct(private readonly GoogleCalendarGateway $gateway) {}

    /**
     * [$from, $to) に重なる、コーチの Google カレンダー上の「埋まっている」時間帯を返す。
     * 未連携 / 通信失敗の場合は null(= 呼び出し側は従来の空き判定にフォールバックする)。
     *
     * @return list<array{start: CarbonInterface, end: CarbonInterface}>|null
     */
    public function busyIntervals(User $coach, CarbonInterface $from, CarbonInterface $to): ?array
    {
        $credential = $coach->googleCredential;
        if ($credential === null) {
            return null;
        }

        try {
            $token = $this->validAccessToken($credential);

            return $this->gateway->busyIntervals($token, $credential->calendar_id, $from, $to);
        } catch (Throwable $e) {
            $this->logFailure('busy_intervals', $coach, $e);

            return null;
        }
    }

    /**
     * 60 分スロット [$slotStart, +60 分) が、コーチの Google の予定と 1 分でも重なるか。
     * 未連携 / 通信失敗の場合は false(= 埋まっていない扱い)。
     */
    public function isBusy(User $coach, CarbonInterface $slotStart): bool
    {
        $slotEnd = $slotStart->copy()->addMinutes(self::MEETING_MINUTES);
        $busy = $this->busyIntervals($coach, $slotStart, $slotEnd);

        return $busy !== null && self::overlaps($busy, $slotStart);
    }

    /**
     * 60 分スロットの開始時刻 $slotStart が、$busy のいずれかと重なるか。
     *
     * @param list<array{start: CarbonInterface, end: CarbonInterface}> $busy
     */
    public static function overlaps(array $busy, CarbonInterface $slotStart): bool
    {
        $slotEnd = $slotStart->copy()->addMinutes(self::MEETING_MINUTES);

        foreach ($busy as $interval) {
            if ($interval['start']->lt($slotEnd) && $interval['end']->gt($slotStart)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 担当コーチが連携済なら、その Google カレンダーへ面談の予定を登録し、予定 ID を面談に保存する。
     * 失敗しても例外は投げない(ログのみ)。
     */
    public function createMeetingEvent(Meeting $meeting): void
    {
        $coach = $meeting->coach;
        $credential = $coach?->googleCredential;
        if ($coach === null || $credential === null) {
            return;
        }

        try {
            $token = $this->validAccessToken($credential);

            $eventId = $this->gateway->createEvent(
                $token,
                $credential->calendar_id,
                '【Certify LMS】1on1 面談',
                $this->description($meeting),
                $meeting->scheduled_at,
                $meeting->scheduled_at->copy()->addMinutes(self::MEETING_MINUTES),
            );

            $meeting->forceFill(['google_event_id' => $eventId])->save();
        } catch (Throwable $e) {
            $this->logFailure('create_event', $coach, $e, $meeting);
        }
    }

    /**
     * 面談に紐づく Google 側の予定を削除し、予定 ID を面談から外す。
     * 予定 ID が無い / コーチが未連携(連携解除済み)の場合は何もしない。失敗しても例外は投げない(ログのみ)。
     */
    public function deleteMeetingEvent(Meeting $meeting): void
    {
        if ($meeting->google_event_id === null) {
            return;
        }

        $coach = $meeting->coach;
        $credential = $coach?->googleCredential;
        if ($coach === null || $credential === null) {
            return;
        }

        try {
            $token = $this->validAccessToken($credential);

            $this->gateway->deleteEvent($token, $credential->calendar_id, $meeting->google_event_id);

            $meeting->forceFill(['google_event_id' => null])->save();
        } catch (Throwable $e) {
            $this->logFailure('delete_event', $coach, $e, $meeting);
        }
    }

    /**
     * 有効なアクセストークンを返す。期限切れ(または 60 秒以内)なら更新して保存し直す。
     *
     * リフレッシュトークンが取り消されている(invalid_grant)場合は再連携しない限り復旧しないため、
     * 連携情報を削除して「未連携」に戻す(画面は連携情報の有無で状態を出し分ける)。
     * 一時的な通信失敗では連携情報を残し、次回の呼び出しで再試行する。
     */
    private function validAccessToken(GoogleCredential $credential): string
    {
        if (! $credential->isExpired()) {
            return $credential->access_token;
        }

        if ($credential->refresh_token === null) {
            throw new GoogleAuthorizationRevokedException('リフレッシュトークンがありません。');
        }

        try {
            $token = $this->gateway->refreshAccessToken($credential->refresh_token);
        } catch (GoogleAuthorizationRevokedException $e) {
            $credential->delete();

            throw $e;
        }

        $credential->update([
            'access_token' => $token['access_token'],
            'refresh_token' => $token['refresh_token'] ?? $credential->refresh_token,
            'expires_at' => $token['expires_at'],
            'scopes' => $token['scopes'] ?? $credential->scopes,
        ]);

        return $credential->access_token;
    }

    private function description(Meeting $meeting): string
    {
        $lines = ['トピック: '.$meeting->topic];

        if ($meeting->meeting_url_snapshot !== null && $meeting->meeting_url_snapshot !== '') {
            $lines[] = '面談 URL: '.$meeting->meeting_url_snapshot;
        }

        $lines[] = '詳細: '.route('meetings.show', $meeting);

        return implode("\n", $lines);
    }

    private function logFailure(string $operation, User $coach, Throwable $e, ?Meeting $meeting = null): void
    {
        Log::warning('Google Calendar 連携の処理に失敗しました。', [
            'operation' => $operation,
            'coach_id' => $coach->id,
            'meeting_id' => $meeting?->id,
            'exception' => $e::class,
            'message' => $e->getMessage(),
        ]);
    }
}
