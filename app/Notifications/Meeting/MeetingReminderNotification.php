<?php

declare(strict_types=1);

namespace App\Notifications\Meeting;

use App\Enums\MeetingReminderWindow;
use App\Models\Meeting;
use App\Notifications\AppNotification;

/**
 * 予約済み面談の前日 / 1 時間前に、当事者(受講生 / 担当コーチ)へ知らせるリマインダー通知。
 */
final class MeetingReminderNotification extends AppNotification
{
    public function __construct(
        private readonly Meeting $meeting,
        private readonly MeetingReminderWindow $window,
    ) {}

    public function payload(): array
    {
        return [
            'notification_type' => 'meeting_reminder',
            'title' => match ($this->window) {
                MeetingReminderWindow::Eve => '明日は面談の予定があります',
                MeetingReminderWindow::OneHourBefore => 'まもなく面談が始まります',
            },
            'message' => $this->meeting->scheduled_at->format('Y/m/d H:i').' 開始の面談',
            'url' => route('meetings.show', $this->meeting->id, false),
        ];
    }
}
