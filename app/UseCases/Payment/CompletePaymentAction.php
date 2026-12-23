<?php

declare(strict_types=1);

namespace App\UseCases\Payment;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\PaymentStatus;
use App\Models\MeetingQuotaTransaction;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * 決済完了を確定し、購入回数分の面談回数を加算するユースケース。冪等で、同じ購入に対して何度呼ばれても加算は 1 回だけ。
 *
 * 購入記録を行ロックして状態を確認し、pending のときだけ succeeded に進めて MeetingQuotaTransaction(purchased) を作る。
 * 同時に同じ通知が処理されても、後続は完了済みの状態を見て何もしない。
 * さらに `meeting_quota_transactions.related_payment_id` の UNIQUE 制約が、二重加算の最後の砦になる。
 */
final class CompletePaymentAction
{
    /**
     * @param ?string $paymentIntentId Stripe の PaymentIntent ID（控え用）
     *
     * @return bool 今回の呼び出しで残数を加算したら true、既に処理済み（完了 / 失敗）なら false
     */
    public function __invoke(Payment $payment, ?string $paymentIntentId = null): bool
    {
        return DB::transaction(function () use ($payment, $paymentIntentId): bool {
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentStatus::Pending) {
                return false;
            }

            $locked->update([
                'status' => PaymentStatus::Succeeded,
                'stripe_payment_intent_id' => $paymentIntentId,
                'paid_at' => now(),
            ]);

            MeetingQuotaTransaction::create([
                'user_id' => $locked->user_id,
                'type' => MeetingQuotaTransactionType::Purchased,
                'amount' => $locked->quantity,
                'related_payment_id' => $locked->id,
                'note' => '追加面談パックの購入'.($locked->meetingPack?->name !== null ? '（'.$locked->meetingPack->name.'）' : ''),
                'occurred_at' => now(),
            ]);

            return true;
        });
    }
}
