<?php

declare(strict_types=1);

namespace App\Exceptions\Payment;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Stripe の API キー未設定・Stripe との通信失敗などで、決済画面へ進めなかったときの例外(503)。
 * 購入記録は残数に影響しないため、受講生には「時間をおいて再度お試しください」と案内して購入画面へ戻す。
 */
final class CheckoutUnavailableException extends HttpException
{
    public function __construct(?string $message = null, ?\Throwable $previous = null)
    {
        parent::__construct(
            statusCode: 503,
            message: $message ?? '現在、決済画面に進めません。時間をおいて再度お試しください。',
            previous: $previous,
        );
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 503);
        }

        return redirect()->route('meeting-quota.checkout.select')->with('error', $this->getMessage());
    }
}
