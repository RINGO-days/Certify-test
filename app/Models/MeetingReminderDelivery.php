<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MeetingReminderWindow;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * 面談リマインダーの送信済み記録 1 件(面談 × 受信者 × 配信タイミング × チャネル)。
 */
class MeetingReminderDelivery extends Model
{
    use HasUlids;

    protected $fillable = [
        'meeting_id',
        'user_id',
        'window',
        'channel',
    ];

    protected $casts = [
        'window' => MeetingReminderWindow::class,
    ];
}
