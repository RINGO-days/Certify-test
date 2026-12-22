<?php

declare(strict_types=1);

namespace App\UseCases\AiChatConversation;

use App\Models\AiChatConversation;

/**
 * 会話の削除(物理削除)。メッセージは外部キーの cascade で一緒に消える。日次の送信回数は戻らない。
 */
final class DestroyAction
{
    public function __invoke(AiChatConversation $conversation): void
    {
        $conversation->delete();
    }
}
