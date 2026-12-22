<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingQuota;

use App\Enums\PaymentStatus;
use App\Models\MeetingPack;
use App\Models\Payment;
use App\Models\User;
use App\Services\MeetingQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Support\StripeTestHelpers;
use Tests\TestCase;

/**
 * 追加面談購入の動線: 公開中パックの一覧 → 外部決済画面への遷移 → 完了画面。購入開始では残数は変わらない。
 */
class CheckoutTest extends TestCase
{
    use RefreshDatabase;
    use StripeTestHelpers;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->inProgress()->create(['max_meetings' => 2]);
    }

    private function remaining(): int
    {
        return app(MeetingQuotaService::class)->remaining($this->student->fresh());
    }

    public function test_select_lists_only_published_packs_in_order(): void
    {
        MeetingPack::factory()->published()->create(['name' => '二番目パック', 'sort_order' => 20, 'meeting_count' => 5, 'price' => 12000]);
        MeetingPack::factory()->published()->create(['name' => '一番目パック', 'sort_order' => 10, 'meeting_count' => 1, 'price' => 3000]);
        MeetingPack::factory()->draft()->create(['name' => '下書きパック']);
        MeetingPack::factory()->archived()->create(['name' => 'アーカイブパック']);

        $this->actingAs($this->student)
            ->get(route('meeting-quota.checkout.select'))
            ->assertOk()
            ->assertSeeInOrder(['一番目パック', '二番目パック'])
            ->assertSee('¥3,000')
            ->assertSee('¥12,000')
            ->assertDontSee('下書きパック')
            ->assertDontSee('アーカイブパック');
    }

    public function test_select_shows_empty_state_when_no_published_pack(): void
    {
        MeetingPack::factory()->draft()->create();

        $this->actingAs($this->student)
            ->get(route('meeting-quota.checkout.select'))
            ->assertOk()
            ->assertSee('現在ご購入いただける面談パックはありません');
    }

    public function test_create_redirects_to_stripe_checkout_and_records_a_pending_payment(): void
    {
        $fake = $this->fakeStripeCheckout();
        $pack = MeetingPack::factory()->published()->create(['name' => '5 回パック', 'meeting_count' => 5, 'price' => 12000]);

        $response = $this->actingAs($this->student)
            ->post(route('meeting-quota.checkout.create'), ['meeting_pack_id' => $pack->id]);

        $payment = Payment::query()->sole();
        $response->assertRedirect('https://checkout.stripe.test/c/pay/cs_test_fake_'.$payment->id);

        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame($this->student->id, $payment->user_id);
        $this->assertSame($pack->id, $payment->meeting_pack_id);
        $this->assertSame(12000, $payment->amount, '購入時点の金額を控える');
        $this->assertSame(5, $payment->quantity, '購入時点の回数を控える');
        $this->assertSame('jpy', $payment->currency);
        $this->assertSame('cs_test_fake_'.$payment->id, $payment->stripe_checkout_session_id);

        $this->assertCount(1, $fake->calls);
        $this->assertSame(route('meeting-quota.checkout.select'), $fake->calls[0]['cancelUrl']);
        $this->assertSame(route('meeting-quota.success').'?session_id={CHECKOUT_SESSION_ID}', $fake->calls[0]['successUrl']);

        $this->assertSame(2, $this->remaining(), '決済が完了するまで残数は変わらない');
    }

    public function test_create_rejects_unpublished_pack_even_when_posted_directly(): void
    {
        $fake = $this->fakeStripeCheckout();

        foreach ([MeetingPack::factory()->draft()->create(), MeetingPack::factory()->archived()->create()] as $pack) {
            $this->actingAs($this->student)
                ->from(route('meeting-quota.checkout.select'))
                ->post(route('meeting-quota.checkout.create'), ['meeting_pack_id' => $pack->id])
                ->assertSessionHasErrors('meeting_pack_id');
        }

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame([], $fake->calls);
    }

    public function test_create_rejects_missing_or_unknown_pack(): void
    {
        $fake = $this->fakeStripeCheckout();

        $this->actingAs($this->student)
            ->postJson(route('meeting-quota.checkout.create'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('meeting_pack_id');

        $this->actingAs($this->student)
            ->postJson(route('meeting-quota.checkout.create'), ['meeting_pack_id' => '01JZZZZZZZZZZZZZZZZZZZZZZZ'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('meeting_pack_id');

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame([], $fake->calls);
    }

    public function test_create_when_stripe_is_not_configured_explains_and_creates_nothing(): void
    {
        $fake = $this->fakeStripeCheckout(configured: false);
        $pack = MeetingPack::factory()->published()->create();

        $this->actingAs($this->student)
            ->post(route('meeting-quota.checkout.create'), ['meeting_pack_id' => $pack->id])
            ->assertRedirect(route('meeting-quota.checkout.select'))
            ->assertSessionHas('error');

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame([], $fake->calls);
    }

    public function test_create_when_stripe_fails_marks_the_payment_failed_and_keeps_the_quota(): void
    {
        $this->fakeStripeCheckout(throws: new RuntimeException('Stripe is down'));
        $pack = MeetingPack::factory()->published()->create();

        $this->actingAs($this->student)
            ->post(route('meeting-quota.checkout.create'), ['meeting_pack_id' => $pack->id])
            ->assertRedirect(route('meeting-quota.checkout.select'))
            ->assertSessionHas('error');

        $payment = Payment::query()->sole();
        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertSame('session_creation_failed', $payment->failure_reason);
        $this->assertNull($payment->stripe_checkout_session_id);
        $this->assertSame(2, $this->remaining());
    }

    public function test_past_purchase_keeps_its_snapshot_after_the_pack_is_changed(): void
    {
        $this->fakeStripeCheckout();
        $pack = MeetingPack::factory()->published()->create(['meeting_count' => 5, 'price' => 12000]);

        $this->actingAs($this->student)->post(route('meeting-quota.checkout.create'), ['meeting_pack_id' => $pack->id]);
        $pack->update(['meeting_count' => 10, 'price' => 30000]);

        $payment = Payment::query()->sole();
        $this->assertSame(12000, $payment->amount);
        $this->assertSame(5, $payment->quantity);
    }

    public function test_success_shows_own_purchase_but_does_not_add_to_the_quota(): void
    {
        $pack = MeetingPack::factory()->published()->create(['name' => '5 回パック']);
        $payment = Payment::factory()->forPack($pack)->create(['user_id' => $this->student->id, 'amount' => 12000, 'quantity' => 5]);

        $this->actingAs($this->student)
            ->get(route('meeting-quota.success', ['session_id' => $payment->stripe_checkout_session_id]))
            ->assertOk()
            ->assertSee('お支払いが完了しました')
            ->assertSee('5 回パック')
            ->assertSee('¥12,000')
            ->assertSee(PaymentStatus::Pending->label())
            ->assertSee(route('dashboard.index'), false);

        $this->assertSame(2, $this->remaining(), '完了画面への戻りでは加算しない（加算は Webhook のみ）');
    }

    public function test_success_does_not_reveal_another_students_purchase(): void
    {
        $other = User::factory()->student()->inProgress()->create();
        $payment = Payment::factory()->create(['user_id' => $other->id]);

        $this->actingAs($this->student)
            ->get(route('meeting-quota.success', ['session_id' => $payment->stripe_checkout_session_id]))
            ->assertOk()
            ->assertDontSee('決済ステータス');
    }

    public function test_success_without_session_id_still_renders(): void
    {
        $this->actingAs($this->student)
            ->get(route('meeting-quota.success'))
            ->assertOk()
            ->assertSee('お支払いが完了しました')
            ->assertDontSee('決済ステータス');
    }
}
