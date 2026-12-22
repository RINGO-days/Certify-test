<?php

declare(strict_types=1);

namespace App\UseCases\AiChatConversation;

use App\Models\AiChatConversation;

/**
 * 会話詳細の表示に必要な関連(メッセージ・教材・資格)をまとめて読み込む。
 */
final class ShowAction
{
    public function __invoke(AiChatConversation $conversation): AiChatConversation
    {
        return $conversation->load(['messages', 'section', 'enrollment.certification']);
    }
}
