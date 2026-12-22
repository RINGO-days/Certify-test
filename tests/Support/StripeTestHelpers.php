<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Payment;
use App\Services\Contracts\StripeCheckoutClient;
use Illuminate\Testing\TestResponse;
use Throwable;

/**
 * 追加面談購入（Stripe）テスト共通のヘルパー。Checkout クライアントのフェイク差し替えと、署名付き Webhook の送信。
 */
trait StripeTestHelpers
{
    protected const WEBHOOK_SECRET = 'whsec_test_secret';

    protected function fakeStripeCheckout(bool $configured = true, ?Throwable $throws = null): FakeStripeCheckoutClient
    {
        $fake = new FakeStripeCheckoutClient($configured, $throws);
        $this->app->instance(StripeCheckoutClient::class, $fake);

        return $fake;
    }

    /**
     * 購入記録に対する Checkout Session のイベントを組み立てる。
     *
     * @param array<string, mixed> $sessionOverrides data.object へ上書きする値
     *
     * @return array<string, mixed>
     */
    protected function stripeEvent(string $type, Payment $payment, array $sessionOverrides = [], string $eventId = 'evt_test_1'): array
    {
        return [
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'data' => [
                'object' => array_merge([
                    'id' => $payment->stripe_checkout_session_id,
                    'object' => 'checkout.session',
                    'payment_status' => 'paid',
                    'amount_total' => $payment->amount,
                    'currency' => 'jpy',
                    'payment_intent' => 'pi_test_123',
                ], $sessionOverrides),
            ],
        ];
    }

    /**
     * Stripe と同じ方式（`t=<時刻>,v1=HMAC-SHA256(<時刻>.<本文>)`）の署名ヘッダを作る。
     */
    protected function stripeSignature(string $payload, string $secret = self::WEBHOOK_SECRET, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    }

    /**
     * 通知を `POST /webhooks/stripe` へ送る（認証なし）。署名は既定で正しいシークレットで付ける。
     *
     * @param array<string, mixed>|string $body
     */
    protected function postStripeWebhook(array|string $body, ?string $signature = null, bool $sign = true): TestResponse
    {
        config(['services.stripe.webhook_secret' => self::WEBHOOK_SECRET]);

        $payload = is_array($body) ? json_encode($body, JSON_THROW_ON_ERROR) : $body;
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($signature !== null || $sign) {
            $server['HTTP_STRIPE_SIGNATURE'] = $signature ?? $this->stripeSignature($payload);
        }

        return $this->call('POST', route('webhooks.stripe'), [], [], [], $server, $payload);
    }
}
