<?php

declare(strict_types=1);

namespace App\UseCases\Payment;

use App\Enums\PaymentStatus;
use App\Exceptions\Payment\InvalidStripeSignatureException;
use App\Models\Payment;
use App\Services\Stripe\StripeWebhookVerifier;
use Illuminate\Support\Facades\Log;

/**
 * Stripe からの通知（Webhook）を検証し、決済の結果に応じて購入記録と残数を更新するユースケース。
 *
 * 扱う通知は Checkout Session の結果のみ:
 *   - completed（支払い済み）/ async_payment_succeeded → 完了（残数加算）
 *   - async_payment_failed / expired → 失敗（残数は変えない）
 * それ以外の通知、対応する購入記録が無い通知、金額・通貨が控えと一致しない通知は、
 * 例外にせずログだけ残して正常終了する（Stripe に再送を繰り返させない）。
 */
final class HandleStripeEventAction
{
    public function __construct(
        private readonly StripeWebhookVerifier $verifier,
        private readonly CompletePaymentAction $completePayment,
        private readonly FailPaymentAction $failPayment,
    ) {}

    /**
     * @param string $payload 生のリクエストボディ（署名は生の文字列に対して計算される）
     *
     * @throws InvalidStripeSignatureException 署名を検証できなかったとき（何も処理しない）
     */
    public function __invoke(string $payload, ?string $signatureHeader): void
    {
        $event = $this->verifier->verify($payload, $signatureHeader);

        $type = is_string($event['type'] ?? null) ? $event['type'] : '';
        $session = $event['data']['object'] ?? null;
        $eventId = is_string($event['id'] ?? null) ? $event['id'] : null;

        if (! in_array($type, [
            'checkout.session.completed',
            'checkout.session.async_payment_succeeded',
            'checkout.session.async_payment_failed',
            'checkout.session.expired',
        ], true) || ! is_array($session)) {
            Log::info('Stripe の通知を無視しました（対象外のイベント）。', ['event_id' => $eventId, 'type' => $type]);

            return;
        }

        $sessionId = is_string($session['id'] ?? null) ? $session['id'] : null;
        $payment = $sessionId !== null
            ? Payment::query()->where('stripe_checkout_session_id', $sessionId)->first()
            : null;

        if ($payment === null) {
            Log::warning('Stripe の通知に対応する購入記録がありません。', ['event_id' => $eventId, 'type' => $type, 'session_id' => $sessionId]);

            return;
        }

        match ($type) {
            'checkout.session.completed' => ($session['payment_status'] ?? null) === 'paid'
                ? $this->handleCompleted($payment, $session, $eventId)
                // コンビニ払いなど、入金待ちの完了通知。入金されたら async_payment_succeeded が届く
                : Log::info('Stripe の決済はまだ入金待ちです。', ['event_id' => $eventId, 'payment_id' => $payment->id]),
            'checkout.session.async_payment_succeeded' => $this->handleCompleted($payment, $session, $eventId),
            'checkout.session.async_payment_failed' => $this->handleFailed($payment, 'async_payment_failed', $eventId),
            'checkout.session.expired' => $this->handleFailed($payment, 'expired', $eventId),
        };
    }

    /**
     * @param array<string, mixed> $session
     */
    private function handleCompleted(Payment $payment, array $session, ?string $eventId): void
    {
        if ($payment->status !== PaymentStatus::Pending) {
            Log::info('Stripe の通知を無視しました（処理済みの購入）。', ['event_id' => $eventId, 'payment_id' => $payment->id, 'status' => $payment->status->value]);

            return;
        }

        $currency = is_string($session['currency'] ?? null) ? strtolower($session['currency']) : null;
        if (($session['amount_total'] ?? null) !== $payment->amount || $currency !== $payment->currency) {
            Log::error('Stripe の通知の金額 / 通貨が購入記録と一致しないため、残数を加算しませんでした。', [
                'event_id' => $eventId,
                'payment_id' => $payment->id,
                'expected' => [$payment->amount, $payment->currency],
                'actual' => [$session['amount_total'] ?? null, $session['currency'] ?? null],
            ]);

            return;
        }

        $paymentIntent = is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null;

        if (! ($this->completePayment)($payment, $paymentIntent)) {
            Log::info('Stripe の通知を無視しました（処理済みの購入）。', ['event_id' => $eventId, 'payment_id' => $payment->id]);
        }
    }

    private function handleFailed(Payment $payment, string $reason, ?string $eventId): void
    {
        if (! ($this->failPayment)($payment, $reason)) {
            Log::info('Stripe の通知を無視しました（処理済みの購入）。', ['event_id' => $eventId, 'payment_id' => $payment->id]);
        }
    }
}
