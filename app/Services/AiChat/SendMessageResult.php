<?php

declare(strict_types=1);

namespace App\Services\AiChat;

use App\Enums\AiChatMessageStatus;
use App\Models\AiChatConversation;
use App\Models\AiChatMessage;

/**
 * メッセージ送信(質問の保存 + AI 応答の生成)の結果。
 * AI 応答に失敗した場合も受講生の質問は保存済みで、assistant 側が status=error の行として入る。
 */
final readonly class SendMessageResult
{
    public function __construct(
        public AiChatConversation $conversation,
        public AiChatMessage $userMessage,
        public AiChatMessage $assistantMessage,
        public ?int $upstreamStatus,
    ) {}

    public function failed(): bool
    {
        return $this->assistantMessage->status === AiChatMessageStatus::Error;
    }
}
