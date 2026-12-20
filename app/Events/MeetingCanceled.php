<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Meeting;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * 面談がキャンセルされた際に発火するイベント(`canceled_by_user_id` 設定済みであること)。
 * キャンセルした本人以外の当事者への通知リスナーが本イベントを受ける。
 */
final class MeetingCanceled
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Meeting $meeting) {}
}
