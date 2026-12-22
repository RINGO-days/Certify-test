<?php

declare(strict_types=1);

namespace App\UseCases\Payment;

use App\Enums\PaymentStatus;
use App\Exceptions\Payment\CheckoutUnavailableException;
use App\Models\MeetingPack;
use App\Models\Payment;
use App\Models\User;
use App\Services\Contracts\StripeCheckoutClient;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 面談パックの購入を開始するユースケース。購入記録（pending）を作り、Stripe の外部決済画面の URL を返す。
 *
 * 購入記録の金額 / 回数はこの時点のパックの値を控える。残数はここでは一切変わらず、
 * 決済完了の通知（Webhook）を受けて初めて加算される（CompletePaymentAction）。
 */
final class CreateCheckoutSessionAction
{
    public function __construct(private readonly StripeCheckoutClient $client) {}

    /**
     * @return string 受講生を遷移させる外部決済画面の URL
     *
     * @throws CheckoutUnavailableException API キー未設定 / Stripe との通信失敗
     */
    public function __invoke(User $user, MeetingPack $pack): string
    {
        if (! $this->client->isConfigured()) {
            throw new CheckoutUnavailableException('決済サービスが設定されていません。管理者にお問い合わせください。');
        }

        $payment = Payment::create([
            'user_id' => $user->id,
            'meeting_pack_id' => $pack->id,
            'status' => PaymentStatus::Pending,
            'amount' => $pack->price,
            'quantity' => $pack->meeting_count,
            'currency' => 'jpy',
        ]);

        try {
            $session = $this->client->createCheckoutSession(
                $payment,
                $pack,
                // {CHECKOUT_SESSION_ID} は Stripe が実際の ID に置き換えるプレースホルダなので、そのまま残す
                route('meeting-quota.success').'?session_id={CHECKOUT_SESSION_ID}',
                route('meeting-quota.checkout.select'),
            );
        } catch (Throwable $e) {
            Log::error('Stripe Checkout Session の作成に失敗しました。', [
                'payment_id' => $payment->id,
                'exception' => $e,
            ]);

            $payment->update([
                'status' => PaymentStatus::Failed,
                'failure_reason' => 'session_creation_failed',
                'failed_at' => now(),
            ]);

            throw new CheckoutUnavailableException(previous: $e);
        }

        $payment->update(['stripe_checkout_session_id' => $session->id]);

        return $session->url;
    }
}
