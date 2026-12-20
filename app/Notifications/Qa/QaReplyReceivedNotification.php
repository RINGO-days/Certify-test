<?php

declare(strict_types=1);

namespace App\Notifications\Qa;

use App\Models\QaReply;
use App\Notifications\AppNotification;
use Illuminate\Support\Str;

/**
 * 質問掲示板のスレッドに回答が投稿されたことを、スレッド投稿者へ知らせる通知。
 */
final class QaReplyReceivedNotification extends AppNotification
{
    public function __construct(private readonly QaReply $reply) {}

    public function payload(): array
    {
        $thread = $this->reply->thread;

        return [
            'notification_type' => 'qa_reply_received',
            'title' => '質問「'.Str::limit($thread->title, 40).'」に回答がありました',
            'message' => Str::limit($this->reply->body, 80),
            'url' => route('qa-board.show', $thread->id, false).'#reply-'.$this->reply->id,
        ];
    }
}
