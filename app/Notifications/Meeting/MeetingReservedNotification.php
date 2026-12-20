<?php

declare(strict_types=1);

namespace App\Notifications\Meeting;

use App\Models\Meeting;
use App\Notifications\AppNotification;
use Illuminate\Support\Str;

/**
 * 面談が予約されたことを、担当コーチへ知らせる通知。
 */
final class MeetingReservedNotification extends AppNotification
{
    public function __construct(private readonly Meeting $meeting) {}

    public function payload(): array
    {
        $studentName = $this->meeting->student?->name ?? '受講生';
        $message = $this->meeting->scheduled_at->format('Y/m/d H:i').' 開始';
        if ($this->meeting->topic) {
            $message .= '(相談内容: '.Str::limit($this->meeting->topic, 40).')';
        }

        return [
            'notification_type' => 'meeting_reserved',
            'title' => $studentName.' さんが面談を予約しました',
            'message' => $message,
            'url' => route('meetings.show', $this->meeting->id, false),
        ];
    }
}
