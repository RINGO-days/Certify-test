<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\MeetingPack;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->student(),
            'meeting_pack_id' => MeetingPack::factory()->published(),
            'status' => PaymentStatus::Pending->value,
            'amount' => 12000,
            'quantity' => 5,
            'currency' => 'jpy',
            'stripe_checkout_session_id' => 'cs_test_'.fake()->unique()->regexify('[A-Za-z0-9]{24}'),
            'stripe_payment_intent_id' => null,
            'failure_reason' => null,
            'paid_at' => null,
            'failed_at' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => PaymentStatus::Pending->value]);
    }

    public function succeeded(): static
    {
        return $this->state(fn () => [
            'status' => PaymentStatus::Succeeded->value,
            'stripe_payment_intent_id' => 'pi_test_'.fake()->unique()->regexify('[A-Za-z0-9]{24}'),
            'paid_at' => now(),
        ]);
    }

    public function failed(string $reason = 'expired'): static
    {
        return $this->state(fn () => [
            'status' => PaymentStatus::Failed->value,
            'failure_reason' => $reason,
            'failed_at' => now(),
        ]);
    }

    public function forPack(MeetingPack $pack): static
    {
        return $this->state(fn () => [
            'meeting_pack_id' => $pack->id,
            'amount' => $pack->price,
            'quantity' => $pack->meeting_count,
        ]);
    }
}
