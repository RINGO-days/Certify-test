<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingQuota;

use App\Models\MeetingPack;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\StripeTestHelpers;
use Tests\TestCase;

/**
 * 追加面談購入の 3 ルートは学習中の受講生のみ。コーチ・管理者・修了者・退会者・未ログインは利用できず、購入記録も作られない。
 * （`active-learning` ミドルウェアは現状 in_progress 以外を弾かないため、状態の拒否は Gate で担保している）
 */
class CheckoutAccessControlTest extends TestCase
{
    use RefreshDatabase;
    use StripeTestHelpers;

    /**
     * @return array<string, array{0: string, 1: string}> [HTTP メソッド, ルート名]
     */
    public static function routes(): array
    {
        return [
            'select' => ['get', 'meeting-quota.checkout.select'],
            'create' => ['post', 'meeting-quota.checkout.create'],
            'success' => ['get', 'meeting-quota.success'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function forbiddenUsers(): array
    {
        return [
            'coach' => ['coach'],
            'admin' => ['admin'],
            'graduated student' => ['graduated'],
            'withdrawn student' => ['withdrawn'],
        ];
    }

    private function makeForbiddenUser(string $kind): User
    {
        return match ($kind) {
            'coach' => User::factory()->coach()->create(),
            'admin' => User::factory()->admin()->create(),
            'graduated' => User::factory()->student()->graduated()->create(),
            'withdrawn' => User::factory()->student()->withdrawn()->create(),
        };
    }

    /**
     * @dataProvider forbiddenUsers
     */
    public function test_non_learning_users_get_403_and_nothing_is_created(string $kind): void
    {
        $fake = $this->fakeStripeCheckout();
        $pack = MeetingPack::factory()->published()->create();
        $user = $this->makeForbiddenUser($kind);

        foreach (self::routes() as [$method, $name]) {
            $this->actingAs($user)
                ->{$method}(route($name), ['meeting_pack_id' => $pack->id])
                ->assertForbidden();
        }

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame([], $fake->calls);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->fakeStripeCheckout();

        foreach (self::routes() as [$method, $name]) {
            $this->{$method}(route($name))->assertRedirect(route('login'));
        }

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_learning_student_can_open_select_and_success(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)->get(route('meeting-quota.checkout.select'))->assertOk();
        $this->actingAs($student)->get(route('meeting-quota.success'))->assertOk();
    }

    public function test_purchase_entry_is_not_shown_to_coach_and_admin(): void
    {
        $checkoutUrl = route('meeting-quota.checkout.select');

        foreach ([User::factory()->coach()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->get(route('dashboard.index'))->assertOk()->assertDontSee($checkoutUrl, false);
        }
    }
}
