<?php

declare(strict_types=1);

namespace App\Exceptions\AiChat;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * AI の API キー未設定など、環境側の都合で AI 相談を実行できないときの例外(503)。
 * 外部通信は行わず、利用できない旨を受講生へ案内する。
 */
final class AiChatUnavailableException extends HttpException
{
    public function __construct(?string $message = null, ?\Throwable $previous = null)
    {
        parent::__construct(
            statusCode: 503,
            message: $message ?? 'AI 相談は現在ご利用いただけません(AI の API キーが設定されていません)。管理者にお問い合わせください。',
            previous: $previous,
        );
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 503);
        }

        return redirect()->back()->with('error', $this->getMessage());
    }
}
