<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * AI 相談メッセージの発話者を表す Enum。
 *
 * - User: 受講生の質問
 * - Assistant: AI(Gemini)の応答
 */
enum AiChatMessageRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
}
