<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * AI 相談メッセージの状態を表す Enum。
 *
 * - Pending: 生成待ち(同期版では通常この状態で保存しないが、Blade の表示分岐のために定義)
 * - Completed: 正常に保存済み(受講生の質問は常にこの状態)
 * - Error: AI 応答の生成に失敗(content は空、原因は error_detail)
 */
enum AiChatMessageStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Error = 'error';
}
