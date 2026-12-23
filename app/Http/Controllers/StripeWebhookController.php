<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\Payment\InvalidStripeSignatureException;
use App\UseCases\Payment\HandleStripeEventAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Stripe からの決済結果の通知（Webhook）を受け取る公開エンドポイント。認証なしで、署名検証だけが正当性の担保。
 * 署名は生のリクエストボディに対して計算されているため、`$request->getContent()` をそのまま Action へ渡す。
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, HandleStripeEventAction $action): Response|JsonResponse
    {
        try {
            $action($request->getContent(), $request->header('Stripe-Signature'));
        } catch (InvalidStripeSignatureException) {
            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        return response()->noContent();
    }
}
