<?php

declare(strict_types=1);

namespace App\Services\Stripe;

/**
 * 作成した Checkout Session の ID と、受講生を遷移させる外部決済画面の URL。
 */
final class StripeCheckoutSession
{
    public function __construct(
        public readonly string $id,
        public readonly string $url,
    ) {}
}
