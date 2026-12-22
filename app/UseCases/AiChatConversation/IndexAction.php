<?php

declare(strict_types=1);

namespace App\UseCases\AiChatConversation;

use App\Models\AiChatConversation;
use App\Models\User;

/**
 * AI 相談の入口。過去の相談があれば直近の会話を返す(すぐ再開できる)。1 件も無ければ null。
 */
final class IndexAction
{
    public function __invoke(User $user): ?AiChatConversation
    {
        return $user->aiChatConversations()
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->first();
    }
}
