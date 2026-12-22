<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\MeetingPack;
use App\Models\Payment;
use App\Services\Contracts\StripeCheckoutClient;
use App\Services\Stripe\StripeCheckoutSession;
use Throwable;

/**
 * テスト用の Stripe Checkout クライアント。Stripe には接続せず、受け取った引数を記録して固定の決済画面 URL を返す。
 */
final class FakeStripeCheckoutClient implements StripeCheckoutClient
{
    /** @var list<array{payment: Payment, pack: MeetingPack, successUrl: string, cancelUrl: string}> */
    public array $calls = [];

    public function __construct(
        private readonly bool $configured = true,
        private readonly ?Throwable $throws = null,
    ) {}

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function createCheckoutSession(Payment $payment, MeetingPack $pack, string $successUrl, string $cancelUrl): StripeCheckoutSession
    {
        $this->calls[] = compact('payment', 'pack', 'successUrl', 'cancelUrl');

        if ($this->throws !== null) {
            throw $this->throws;
        }

        return new StripeCheckoutSession('cs_test_fake_'.$payment->id, 'https://checkout.stripe.test/c/pay/cs_test_fake_'.$payment->id);
    }
}
