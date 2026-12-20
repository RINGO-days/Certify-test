<?php

declare(strict_types=1);

namespace App\Notifications\Chat;

use App\Models\ChatMessage;
use App\Notifications\AppNotification;
use Illuminate\Support\Str;

/**
 * チャットに新着メッセージが投稿されたことを、同じルームの他メンバーへ知らせる通知。
 */
final class ChatMessageReceivedNotification extends AppNotification
{
    public function __construct(private readonly ChatMessage $message) {}

    public function payload(): array
    {
        $senderName = $this->message->sender?->name ?? '参加者';

        return [
            'notification_type' => 'chat_message_received',
            'title' => $senderName.' さんから新着メッセージ',
            'message' => Str::limit($this->message->body, 80),
            'url' => route('chat.show', $this->message->chat_room_id, false),
        ];
    }
}
