<?php

declare(strict_types=1);

namespace App\Exceptions\AiChat;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * 1 日の AI 相談の送信回数上限に達した状態で送信しようとした場合の例外(429)。
 * JSON(ウィジェット / フル画面の非同期送信)は 429、HTML(新規会話モーダルの POST)は直前ページへ戻して Flash 表示する。
 */
final class AiChatDailyLimitExceededException extends HttpException
{
    public function __construct(?string $message = null, ?\Throwable $previous = null)
    {
        parent::__construct(
            statusCode: 429,
            message: $message ?? '本日の AI 相談の利用上限に達しました。明日 0:00 以降に再度ご利用ください。',
            previous: $previous,
        );
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 429);
        }

        return redirect()->back()->with('error', $this->getMessage());
    }
}
