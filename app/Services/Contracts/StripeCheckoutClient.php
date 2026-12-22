<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\MeetingPack;
use App\Models\Payment;
use App\Services\Stripe\StripeCheckoutSession;

/**
 * 追加面談パックの外部決済画面（Stripe Checkout）を作る生成クライアントの契約。
 * 呼び出し側（Action）は Stripe SDK を知らず、テストでは差し替えられる。
 */
interface StripeCheckoutClient
{
    /**
     * Stripe の API キーが設定済みか。false のとき Action は外部通信も購入記録の作成もしない。
     */
    public function isConfigured(): bool;

    /**
     * 外部決済画面（Checkout Session）を作る。通貨は円、都度購入（subscription ではなく payment モード）。
     *
     * @throws \Throwable Stripe との通信失敗・API エラー
     */
    public function createCheckoutSession(Payment $payment, MeetingPack $pack, string $successUrl, string $cancelUrl): StripeCheckoutSession;
}
