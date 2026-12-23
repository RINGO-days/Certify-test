<?php

declare(strict_types=1);

namespace App\Services\Stripe;

use App\Exceptions\Payment\InvalidStripeSignatureException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Stripe からの通知（Webhook）の署名を検証する。署名検証だけが通知の正当性の担保になる。
 *
 * 署名は「生のリクエストボディ」に対して計算されるため、JSON をパースし直した値ではなく生の文字列を渡すこと。
 * Webhook シークレットが空の環境では、空のキーで署名を偽造されないよう検証せずに拒否する。
 */
final class StripeWebhookVerifier
{
    /**
     * @return array<string, mixed> 検証済みのイベント（`type` / `data.object` など）
     *
     * @throws InvalidStripeSignatureException シークレット未設定 / 署名なし・不一致 / 許容時間外 / 不正なペイロード
     */
    public function verify(string $payload, ?string $signatureHeader): array
    {
        $secret = config('services.stripe.webhook_secret');
        if (! is_string($secret) || $secret === '') {
            throw new InvalidStripeSignatureException('STRIPE_WEBHOOK_SECRET が未設定のため、通知の署名を検証できません。');
        }

        if ($signatureHeader === null || $signatureHeader === '') {
            throw new InvalidStripeSignatureException('Stripe-Signature ヘッダがありません。');
        }

        try {
            $event = Webhook::constructEvent(
                $payload,
                $signatureHeader,
                $secret,
                (int) config('services.stripe.webhook_tolerance', 300),
            );
        } catch (SignatureVerificationException|UnexpectedValueException $e) {
            throw new InvalidStripeSignatureException('通知の署名を検証できませんでした。', $e);
        }

        return $event->toArray();
    }
}
