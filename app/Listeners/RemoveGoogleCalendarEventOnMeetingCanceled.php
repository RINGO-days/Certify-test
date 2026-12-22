<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\MeetingCanceled;
use App\UseCases\GoogleCalendar\RemoveMeetingEventAction;

/**
 * 面談キャンセルの確定(コミット後に発火する MeetingCanceled)を受けて、Google カレンダーの予定を削除する。
 */
final class RemoveGoogleCalendarEventOnMeetingCanceled
{
    public function __construct(private readonly RemoveMeetingEventAction $action) {}

    public function handle(MeetingCanceled $event): void
    {
        ($this->action)($event->meeting);
    }
}
