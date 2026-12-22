<?php

declare(strict_types=1);

namespace App\UseCases\GoogleCalendar;

use App\Models\Meeting;
use App\Services\GoogleCalendarService;

/**
 * 面談のキャンセルに伴い、Google カレンダーに登録済みの予定を削除する。
 * 予定が無い / コーチが連携解除済みの場合は何もしない。通信失敗はログのみ(キャンセルは成功させる)。
 */
final class RemoveMeetingEventAction
{
    public function __construct(private readonly GoogleCalendarService $calendar) {}

    public function __invoke(Meeting $meeting): void
    {
        $meeting->loadMissing('coach.googleCredential');

        $this->calendar->deleteMeetingEvent($meeting);
    }
}
