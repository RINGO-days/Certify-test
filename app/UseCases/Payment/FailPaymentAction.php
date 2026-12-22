<?php

declare(strict_types=1);

namespace App\UseCases\Payment;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * 決済の失敗 / 期限切れを記録するユースケース。残数は変えない。pending のときだけ failed に進める（冪等）。
 */
final class FailPaymentAction
{
    /**
     * @return bool 今回の呼び出しで failed にしたら true、既に pending でなければ false
     */
    public function __invoke(Payment $payment, string $reason): bool
    {
        return DB::transaction(function () use ($payment, $reason): bool {
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentStatus::Pending) {
                return false;
            }

            $locked->update([
                'status' => PaymentStatus::Failed,
                'failure_reason' => $reason,
                'failed_at' => now(),
            ]);

            return true;
        });
    }
}
