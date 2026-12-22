<?php

declare(strict_types=1);

namespace App\Services\Stripe;

use App\Models\MeetingPack;
use App\Models\Payment;
use App\Services\Contracts\StripeCheckoutClient;
use RuntimeException;
use Stripe\StripeClient;

/**
 * Stripe SDK で Checkout Session を作る本番用クライアント。
 *
 * 価格は Stripe 側の Price に依存せず、購入記録（Payment）の控え値で `price_data` を都度組み立てる。
 * 円はゼロ小数通貨のため `unit_amount` に円の値をそのまま渡す。
 */
final class StripeApiCheckoutClient implements StripeCheckoutClient
{
    public function isConfigured(): bool
    {
        $secret = config('services.stripe.secret');

        return is_string($secret) && $secret !== '';
    }

    public function createCheckoutSession(Payment $payment, MeetingPack $pack, string $successUrl, string $cancelUrl): StripeCheckoutSession
    {
        $stripe = new StripeClient((string) config('services.stripe.secret'));

        $session = $stripe->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $payment->currency,
                    'unit_amount' => $payment->amount,
                    'product_data' => [
                        'name' => $pack->name,
                        'description' => '追加面談 '.$payment->quantity.' 回',
                    ],
                ],
            ]],
            'client_reference_id' => $payment->id,
            'metadata' => [
                'payment_id' => $payment->id,
                'user_id' => $payment->user_id,
                'meeting_pack_id' => $pack->id,
            ],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ], [
            // 同じ購入記録に対する再試行で Session が二重に作られないようにする
            'idempotency_key' => 'checkout-'.$payment->id,
        ]);

        if (! is_string($session->id) || ! is_string($session->url) || $session->url === '') {
            throw new RuntimeException('Stripe から決済画面の URL が返されませんでした。');
        }

        return new StripeCheckoutSession($session->id, $session->url);
    }
}
