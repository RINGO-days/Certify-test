<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Payment;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\PaymentStatus;
use App\Models\MeetingQuotaTransaction;
use App\Models\Payment;
use App\Models\User;
use App\UseCases\Payment\CompletePaymentAction;
use App\UseCases\Payment\FailPaymentAction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 決済の完了 / 失敗の確定。冪等で、同じ購入に対して残数が加算されるのは 1 回だけ。
 */
class CompletePaymentActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_completes_a_pending_payment_and_records_one_purchase(): void
    {
        $payment = Payment::factory()->create(['quantity' => 5]);

        $credited = app(CompletePaymentAction::class)($payment, 'pi_abc');

        $this->assertTrue($credited);
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertSame('pi_abc', $payment->fresh()->stripe_payment_intent_id);

        $transaction = MeetingQuotaTransaction::query()->sole();
        $this->assertSame(MeetingQuotaTransactionType::Purchased, $transaction->type);
        $this->assertSame(5, $transaction->amount);
        $this->assertSame($payment->user_id, $transaction->user_id);
        $this->assertSame($payment->id, $transaction->related_payment_id);
    }

    public function test_calling_it_repeatedly_credits_only_once(): void
    {
        $payment = Payment::factory()->create(['quantity' => 5]);
        $action = app(CompletePaymentAction::class);

        $this->assertTrue($action($payment));
        $this->assertFalse($action($payment));
        $this->assertFalse($action($payment->fresh()));

        $this->assertSame(1, MeetingQuotaTransaction::query()->count());
    }

    public function test_a_stale_pending_instance_cannot_credit_twice(): void
    {
        $payment = Payment::factory()->create();
        $stale = Payment::query()->findOrFail($payment->id);
        $action = app(CompletePaymentAction::class);

        $action($payment);

        // 先に別の処理が完了させた後に、古い（pending のままの）インスタンスで呼ばれても、DB の状態を見て何もしない
        $this->assertSame(PaymentStatus::Pending, $stale->status);
        $this->assertFalse($action($stale));
        $this->assertSame(1, MeetingQuotaTransaction::query()->count());
    }

    public function test_it_does_not_complete_a_failed_payment(): void
    {
        $payment = Payment::factory()->failed()->create();

        $this->assertFalse(app(CompletePaymentAction::class)($payment));
        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        $this->assertSame(0, MeetingQuotaTransaction::query()->count());
    }

    public function test_the_database_itself_refuses_a_second_purchase_for_the_same_payment(): void
    {
        $payment = Payment::factory()->succeeded()->create();
        MeetingQuotaTransaction::factory()->purchased(5, $payment->id)->create(['user_id' => $payment->user_id]);

        $this->expectException(UniqueConstraintViolationException::class);

        MeetingQuotaTransaction::factory()->purchased(5, $payment->id)->create(['user_id' => $payment->user_id]);
    }

    public function test_fail_marks_a_pending_payment_failed_once(): void
    {
        $payment = Payment::factory()->create();
        $action = app(FailPaymentAction::class);

        $this->assertTrue($action($payment, 'expired'));
        $this->assertFalse($action($payment, 'other'));

        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        $this->assertSame('expired', $payment->fresh()->failure_reason);
        $this->assertSame(0, MeetingQuotaTransaction::query()->count());
    }

    public function test_fail_does_not_overwrite_a_completed_payment(): void
    {
        $payment = Payment::factory()->create();
        app(CompletePaymentAction::class)($payment);

        $this->assertFalse(app(FailPaymentAction::class)($payment->fresh(), 'expired'));
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
    }

    public function test_deleting_the_pack_keeps_the_purchase_record(): void
    {
        $payment = Payment::factory()->succeeded()->create();

        $payment->meetingPack->delete();

        $this->assertNull($payment->fresh()->meeting_pack_id);
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertNotNull(User::query()->find($payment->user_id));
    }
}
