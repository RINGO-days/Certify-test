<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Payment;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\PaymentStatus;
use App\Models\MeetingPack;
use App\Models\MeetingQuotaTransaction;
use App\Models\Payment;
use App\Models\User;
use App\Services\MeetingQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\StripeTestHelpers;
use Tests\TestCase;

/**
 * `POST /webhooks/stripe`: 認証なしの公開窓口。署名検証のみが正当性の担保で、
 * 決済完了の通知を受けた購入分だけ残数を加算する。重複・想定外の通知でも会計が崩れない。
 */
class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;
    use StripeTestHelpers;

    private User $student;

    private Payment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->inProgress()->create(['max_meetings' => 2]);
        $pack = MeetingPack::factory()->published()->create(['name' => '5 回パック', 'meeting_count' => 5, 'price' => 12000]);
        $this->payment = Payment::factory()->forPack($pack)->create(['user_id' => $this->student->id]);
    }

    private function remaining(): int
    {
        return app(MeetingQuotaService::class)->remaining($this->student->fresh());
    }

    private function purchasedCount(): int
    {
        return MeetingQuotaTransaction::query()->where('type', MeetingQuotaTransactionType::Purchased)->count();
    }

    // ===== 署名検証 =====

    public function test_it_is_reachable_without_login_or_csrf_token(): void
    {
        $this->postStripeWebhook($this->stripeEvent('checkout.session.completed', $this->payment))->assertNoContent();
    }

    public function test_a_request_without_signature_is_rejected_and_changes_nothing(): void
    {
        $event = $this->stripeEvent('checkout.session.completed', $this->payment);

        $this->postStripeWebhook($event, sign: false)->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $this->payment->fresh()->status);
        $this->assertSame(2, $this->remaining());
    }

    public function test_a_forged_signature_is_rejected_and_changes_nothing(): void
    {
        $event = $this->stripeEvent('checkout.session.completed', $this->payment);
        $payload = json_encode($event, JSON_THROW_ON_ERROR);

        $this->postStripeWebhook($payload, $this->stripeSignature($payload, 'whsec_attacker'))->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $this->payment->fresh()->status);
        $this->assertSame(2, $this->remaining());
    }

    public function test_a_tampered_body_is_rejected(): void
    {
        $original = json_encode($this->stripeEvent('checkout.session.completed', $this->payment), JSON_THROW_ON_ERROR);
        $signature = $this->stripeSignature($original);
        $tampered = str_replace('"amount_total":12000', '"amount_total":1', $original);

        $this->assertNotSame($original, $tampered);
        $this->postStripeWebhook($tampered, $signature)->assertStatus(400);

        $this->assertSame(2, $this->remaining());
    }

    public function test_a_stale_signature_timestamp_is_rejected(): void
    {
        $payload = json_encode($this->stripeEvent('checkout.session.completed', $this->payment), JSON_THROW_ON_ERROR);

        $this->postStripeWebhook($payload, $this->stripeSignature($payload, timestamp: time() - 3600))->assertStatus(400);

        $this->assertSame(2, $this->remaining());
    }

    public function test_when_the_webhook_secret_is_not_configured_every_notification_is_rejected(): void
    {
        $payload = json_encode($this->stripeEvent('checkout.session.completed', $this->payment), JSON_THROW_ON_ERROR);
        // 空のシークレットで計算した「正しく見える」署名でも通らない（空のキーでの偽造を許さない）
        $signature = $this->stripeSignature($payload, '');
        config(['services.stripe.webhook_secret' => '']);

        $this->call('POST', route('webhooks.stripe'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $signature,
        ], $payload)->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $this->payment->fresh()->status);
        $this->assertSame(2, $this->remaining());
    }

    public function test_a_validly_signed_but_malformed_body_is_rejected(): void
    {
        $this->postStripeWebhook('not-json')->assertStatus(400);
    }

    // ===== 決済完了 =====

    public function test_a_completed_checkout_adds_the_purchased_quantity_to_the_quota(): void
    {
        $this->postStripeWebhook($this->stripeEvent('checkout.session.completed', $this->payment))->assertNoContent();

        $payment = $this->payment->fresh();
        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertSame('pi_test_123', $payment->stripe_payment_intent_id);
        $this->assertNotNull($payment->paid_at);

        $transaction = MeetingQuotaTransaction::query()->sole();
        $this->assertSame($this->student->id, $transaction->user_id);
        $this->assertSame(MeetingQuotaTransactionType::Purchased, $transaction->type);
        $this->assertSame(5, $transaction->amount);
        $this->assertSame($payment->id, $transaction->related_payment_id);

        $this->assertSame(7, $this->remaining(), '加算した瞬間から残数に反映される');
    }

    public function test_the_purchase_appears_in_the_history_screen(): void
    {
        $this->postStripeWebhook($this->stripeEvent('checkout.session.completed', $this->payment))->assertNoContent();

        $this->actingAs($this->student)
            ->get(route('meeting-quota.history'))
            ->assertOk()
            ->assertSee('5 回パック')
            ->assertSee('7 回');
    }

    public function test_a_duplicate_notification_does_not_add_the_quota_twice(): void
    {
        $event = $this->stripeEvent('checkout.session.completed', $this->payment);

        $this->postStripeWebhook($event)->assertNoContent();
        $this->postStripeWebhook($event)->assertNoContent();
        $this->postStripeWebhook($event)->assertNoContent();

        $this->assertSame(1, $this->purchasedCount());
        $this->assertSame(7, $this->remaining());
    }

    public function test_a_different_event_for_an_already_completed_purchase_is_ignored(): void
    {
        $this->postStripeWebhook($this->stripeEvent('checkout.session.completed', $this->payment, eventId: 'evt_a'))->assertNoContent();
        $this->postStripeWebhook($this->stripeEvent('checkout.session.async_payment_succeeded', $this->payment, eventId: 'evt_b'))->assertNoContent();

        $this->assertSame(1, $this->purchasedCount());
        $this->assertSame(7, $this->remaining());
    }

    public function test_an_unpaid_completion_waits_and_the_later_async_success_adds_the_quota(): void
    {
        $this->postStripeWebhook($this->stripeEvent('checkout.session.completed', $this->payment, ['payment_status' => 'unpaid']))->assertNoContent();

        $this->assertSame(PaymentStatus::Pending, $this->payment->fresh()->status);
        $this->assertSame(2, $this->remaining(), '入金待ちの間は加算しない');

        $this->postStripeWebhook($this->stripeEvent('checkout.session.async_payment_succeeded', $this->payment, eventId: 'evt_later'))->assertNoContent();

        $this->assertSame(PaymentStatus::Succeeded, $this->payment->fresh()->status);
        $this->assertSame(7, $this->remaining());
    }

    // ===== 失敗 / 中断 =====

    public function test_an_expired_checkout_marks_the_payment_failed_and_keeps_the_quota(): void
    {
        $this->postStripeWebhook($this->stripeEvent('checkout.session.expired', $this->payment, ['payment_status' => 'unpaid']))->assertNoContent();

        $payment = $this->payment->fresh();
        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertSame('expired', $payment->failure_reason);
        $this->assertNotNull($payment->failed_at);
        $this->assertSame(0, $this->purchasedCount());
        $this->assertSame(2, $this->remaining());
    }

    public function test_an_async_payment_failure_keeps_the_quota(): void
    {
        $this->postStripeWebhook($this->stripeEvent('checkout.session.async_payment_failed', $this->payment, ['payment_status' => 'unpaid']))->assertNoContent();

        $this->assertSame(PaymentStatus::Failed, $this->payment->fresh()->status);
        $this->assertSame('async_payment_failed', $this->payment->fresh()->failure_reason);
        $this->assertSame(2, $this->remaining());
    }

    public function test_a_failed_purchase_is_not_revived_by_a_late_completion(): void
    {
        $this->payment->update(['status' => PaymentStatus::Failed, 'failure_reason' => 'expired', 'failed_at' => now()]);

        $this->postStripeWebhook($this->stripeEvent('checkout.session.completed', $this->payment))->assertNoContent();

        $this->assertSame(PaymentStatus::Failed, $this->payment->fresh()->status);
        $this->assertSame(0, $this->purchasedCount());
        $this->assertSame(2, $this->remaining());
    }

    // ===== 想定外の通知 =====

    public function test_an_unrelated_event_type_is_accepted_and_ignored(): void
    {
        $event = $this->stripeEvent('payment_intent.succeeded', $this->payment);

        $this->postStripeWebhook($event)->assertNoContent();

        $this->assertSame(PaymentStatus::Pending, $this->payment->fresh()->status);
        $this->assertSame(2, $this->remaining());
    }

    public function test_a_notification_for_an_unknown_session_is_accepted_and_ignored(): void
    {
        $event = $this->stripeEvent('checkout.session.completed', $this->payment, ['id' => 'cs_test_unknown']);

        $this->postStripeWebhook($event)->assertNoContent();

        $this->assertSame(PaymentStatus::Pending, $this->payment->fresh()->status);
        $this->assertSame(2, $this->remaining());
    }

    public function test_an_event_without_a_session_object_does_not_break(): void
    {
        $this->postStripeWebhook(['id' => 'evt_x', 'object' => 'event', 'type' => 'checkout.session.completed', 'data' => ['object' => null]])
            ->assertNoContent();
        $this->postStripeWebhook(['id' => 'evt_y', 'object' => 'event', 'type' => 'checkout.session.completed', 'data' => ['object' => ['object' => 'checkout.session']]])
            ->assertNoContent();

        $this->assertSame(2, $this->remaining());
    }

    public function test_an_amount_that_differs_from_the_recorded_purchase_is_not_credited(): void
    {
        $this->postStripeWebhook($this->stripeEvent('checkout.session.completed', $this->payment, ['amount_total' => 100]))->assertNoContent();

        $this->assertSame(PaymentStatus::Pending, $this->payment->fresh()->status);
        $this->assertSame(0, $this->purchasedCount());
        $this->assertSame(2, $this->remaining());
    }

    public function test_a_currency_that_differs_from_the_recorded_purchase_is_not_credited(): void
    {
        $this->postStripeWebhook($this->stripeEvent('checkout.session.completed', $this->payment, ['currency' => 'usd']))->assertNoContent();

        $this->assertSame(PaymentStatus::Pending, $this->payment->fresh()->status);
        $this->assertSame(2, $this->remaining());
    }

    public function test_only_the_matching_purchase_is_credited(): void
    {
        $other = Payment::factory()->create(['user_id' => $this->student->id]);

        $this->postStripeWebhook($this->stripeEvent('checkout.session.completed', $this->payment))->assertNoContent();

        $this->assertSame(PaymentStatus::Succeeded, $this->payment->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $other->fresh()->status);
        $this->assertSame(1, $this->purchasedCount());
    }

    public function test_the_quota_follows_the_amount_recorded_at_purchase_even_if_the_pack_changed_later(): void
    {
        $this->payment->meetingPack->update(['meeting_count' => 99, 'price' => 99999]);

        $this->postStripeWebhook($this->stripeEvent('checkout.session.completed', $this->payment))->assertNoContent();

        $this->assertSame(7, $this->remaining());
    }
}
