<?php

declare(strict_types=1);

namespace App\UseCases\AiChatConversation;

use App\Models\AiChatConversation;

/**
 * 会話タイトルの手動編集。編集済みの会話は、AI によるタイトル自動付与で上書きしない。
 */
final class UpdateAction
{
    /**
     * @param array{title: string} $validated AiChatConversation/UpdateRequest::rules() で検証済
     */
    public function __invoke(AiChatConversation $conversation, array $validated): AiChatConversation
    {
        $conversation->update([
            'title' => $validated['title'],
            'title_edited_at' => now(),
        ]);

        return $conversation;
    }
}
