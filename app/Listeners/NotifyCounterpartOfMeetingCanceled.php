<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\MeetingCanceled;
use App\Notifications\Meeting\MeetingCanceledNotification;
use App\Services\NotificationDispatchService;

/**
 * 面談のキャンセルを、キャンセルした本人以外の当事者(受講生 / 担当コーチ)へ通知する(アプリ内 + メール)。
 */
final class NotifyCounterpartOfMeetingCanceled
{
    public function __construct(private readonly NotificationDispatchService $notifications) {}

    public function handle(MeetingCanceled $event): void
    {
        $meeting = $event->meeting->loadMissing(['coach', 'student', 'canceledBy']);

        $recipients = collect([$meeting->coach, $meeting->student])
            ->reject(fn ($user): bool => $user->id === $meeting->canceled_by_user_id);

        $this->notifications->send($recipients, new MeetingCanceledNotification($meeting));
    }
}
