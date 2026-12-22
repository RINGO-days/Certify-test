<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\AiChat\AiChatUnavailableException;
use App\Http\Requests\AiChatConversation\StoreRequest;
use App\Http\Requests\AiChatConversation\UpdateRequest;
use App\Models\AiChatConversation;
use App\Services\Contracts\AiChatClient;
use App\UseCases\AiChatConversation\DestroyAction;
use App\UseCases\AiChatConversation\IndexAction;
use App\UseCases\AiChatConversation\ShowAction;
use App\UseCases\AiChatConversation\StoreAction;
use App\UseCases\AiChatConversation\UpdateAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * AI 相談(Gemini)の会話 Controller。受講生(学習中)専用で、会話はオーナー本人のみ操作できる。
 * フローティングウィジェットは `Accept: application/json` で呼び、フル画面は通常の HTML(リダイレクト / Blade)で呼ぶ。
 */
class AiChatConversationController extends Controller
{
    public function index(Request $request, IndexAction $action, AiChatClient $client): RedirectResponse|View
    {
        $this->authorize('viewAny', AiChatConversation::class);

        $latest = $action($request->user());
        if ($latest !== null) {
            return redirect()->route('ai-chat.conversations.show', $latest);
        }

        $this->warnIfUnavailable($client);

        return view('ai-chat.empty-state');
    }

    public function store(StoreRequest $request, StoreAction $action): JsonResponse|RedirectResponse
    {
        $result = $action($request->user(), $request->validated());

        if ($request->expectsJson()) {
            return response()->json(
                ['conversation' => $result->conversation->toChatPayload()],
                $result->created ? 201 : 200,
            );
        }

        return redirect()->route('ai-chat.conversations.show', $result->conversation);
    }

    public function show(Request $request, AiChatConversation $conversation, ShowAction $action, AiChatClient $client): JsonResponse|View
    {
        $this->authorize('view', $conversation);

        $conversation = $action($conversation);

        if ($request->expectsJson()) {
            return response()->json([
                'conversation' => $conversation->toChatPayload(),
                'messages' => $conversation->messages->map(fn ($message) => $message->toChatPayload())->all(),
            ]);
        }

        $this->warnIfUnavailable($client);

        return view('ai-chat.show', ['conversation' => $conversation]);
    }

    public function update(UpdateRequest $request, AiChatConversation $conversation, UpdateAction $action): JsonResponse|RedirectResponse
    {
        $conversation = $action($conversation, $request->validated());

        if ($request->expectsJson()) {
            return response()->json(['conversation' => $conversation->toChatPayload()]);
        }

        return redirect()
            ->route('ai-chat.conversations.show', $conversation)
            ->with('success', 'タイトルを更新しました。');
    }

    public function destroy(Request $request, AiChatConversation $conversation, DestroyAction $action): JsonResponse|RedirectResponse
    {
        $this->authorize('delete', $conversation);

        $action($conversation);

        if ($request->expectsJson()) {
            return response()->json(null, 204);
        }

        return redirect()
            ->route('ai-chat.index')
            ->with('success', '会話を削除しました。');
    }

    /**
     * API キー未設定の環境では、画面を開いた時点で利用できない旨を案内する(次のリクエストには残さない)。
     */
    private function warnIfUnavailable(AiChatClient $client): void
    {
        if (! $client->isConfigured()) {
            session()->now('warning', (new AiChatUnavailableException)->getMessage());
        }
    }
}
