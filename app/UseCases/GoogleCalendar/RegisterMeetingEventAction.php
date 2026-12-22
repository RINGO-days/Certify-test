<?php

declare(strict_types=1);

namespace App\UseCases\GoogleCalendar;

use App\Models\Meeting;
use App\Services\GoogleCalendarService;

/**
 * 面談の成立に伴い、担当コーチ(連携済の場合のみ)の Google カレンダーへ予定を登録する。
 * Google との通信失敗は GoogleCalendarService が握りつぶしてログに残す(面談の予約は成功させる)。
 */
final class RegisterMeetingEventAction
{
    public function __construct(private readonly GoogleCalendarService $calendar) {}

    public function __invoke(Meeting $meeting): void
    {
        $meeting->loadMissing('coach.googleCredential');

        $this->calendar->createMeetingEvent($meeting);
    }
}
