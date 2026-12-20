<?php

declare(strict_types=1);

namespace App\Notifications\Meeting;

use App\Models\Meeting;
use App\Notifications\AppNotification;

/**
 * 面談がキャンセルされたことを、キャンセルした本人以外の当事者へ知らせる通知。
 */
final class MeetingCanceledNotification extends AppNotification
{
    public function __construct(private readonly Meeting $meeting) {}

    public function payload(): array
    {
        $canceler = $this->meeting->canceledBy?->name ?? '当事者';

        return [
            'notification_type' => 'meeting_canceled',
            'title' => $canceler.' さんが面談をキャンセルしました',
            'message' => $this->meeting->scheduled_at->format('Y/m/d H:i').' 開始の面談',
            'url' => route('meetings.show', $this->meeting->id, false),
        ];
    }
}
