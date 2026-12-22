<?php

declare(strict_types=1);

namespace App\Services\AiChat;

use App\Models\AiChatConversation;

/**
 * 会話の作成(または既存会話の再開)の結果。
 * 最初の質問が付いていた場合は、その送信結果も持つ。
 */
final readonly class StoreConversationResult
{
    public function __construct(
        public AiChatConversation $conversation,
        public bool $created,
        public ?SendMessageResult $sendResult,
    ) {}
}
