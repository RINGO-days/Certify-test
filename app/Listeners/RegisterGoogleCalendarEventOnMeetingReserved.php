<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\MeetingReserved;
use App\UseCases\GoogleCalendar\RegisterMeetingEventAction;

/**
 * 面談予約の確定(コミット後に発火する MeetingReserved)を受けて、担当コーチの Google カレンダーへ予定を登録する。
 */
final class RegisterGoogleCalendarEventOnMeetingReserved
{
    public function __construct(private readonly RegisterMeetingEventAction $action) {}

    public function handle(MeetingReserved $event): void
    {
        ($this->action)($event->meeting);
    }
}
