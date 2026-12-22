<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AiChatMessage\StoreRequest;
use App\Models\AiChatConversation;
use App\UseCases\AiChatMessage\StoreAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * AI 相談のメッセージ送信 Controller(会話オーナーのみ)。AI 応答を同期で取得して返す。
 *
 * JSON のレスポンス:
 * - 成功: 200 `{ user_message, assistant_message, conversation }`
 * - AI 失敗: 502 `{ message, upstream_status, user_message, assistant_message, conversation }`(質問は保存済み)
 * - 日次上限: 429 / 入力不正: 422 / API キー未設定: 503(いずれも例外 / FormRequest が変換)
 */
class AiChatMessageController extends Controller
{
    public function store(StoreRequest $request, AiChatConversation $conversation, StoreAction $action): JsonResponse|RedirectResponse
    {
        $result = $action($request->user(), $conversation, $request->validated('content'));

        if (! $request->expectsJson()) {
            return redirect()->route('ai-chat.conversations.show', $result->conversation);
        }

        $payload = [
            'user_message' => $result->userMessage->toChatPayload(),
            'assistant_message' => $result->assistantMessage->toChatPayload(),
            'conversation' => $result->conversation->toChatPayload(),
        ];

        if ($result->failed()) {
            return response()->json([
                'message' => $result->assistantMessage->errorMessage(),
                'upstream_status' => $result->upstreamStatus,
                ...$payload,
            ], 502);
        }

        return response()->json($payload);
    }
}
