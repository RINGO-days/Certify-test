<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\MeetingReserved;
use App\Notifications\Meeting\MeetingReservedNotification;
use App\Services\NotificationDispatchService;

/**
 * 面談の予約を担当コーチへ通知する(アプリ内 + メール)。
 */
final class NotifyCoachOfMeetingReserved
{
    public function __construct(private readonly NotificationDispatchService $notifications) {}

    public function handle(MeetingReserved $event): void
    {
        $meeting = $event->meeting->loadMissing(['coach', 'student']);

        $this->notifications->send([$meeting->coach], new MeetingReservedNotification($meeting));
    }
}
