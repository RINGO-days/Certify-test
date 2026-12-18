<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 状態遷移（publish / archive / unarchive）の正常系・不正な開始状態の拒否（409）・updated_by の記録を検証する。
 */
class TransitionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function validTransitions(): array
    {
        return [
            'publish draft' => ['publish', 'draft', 'published'],
            'archive published' => ['archive', 'published', 'archived'],
            'unarchive archived' => ['unarchive', 'archived', 'draft'],
        ];
    }

    #[DataProvider('validTransitions')]
    public function test_valid_transition_changes_status_and_records_admin(string $action, string $from, string $to): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->state(['status' => $from])->create();

        $this->actingAs($admin)->post(route("admin.plans.{$action}", $plan))
            ->assertRedirect(route('admin.plans.show', $plan));

        $fresh = $plan->fresh();
        $this->assertSame($to, $fresh->status->value);
        $this->assertSame($admin->id, $fresh->updated_by_user_id);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidTransitions(): array
    {
        return [
            'publish published' => ['publish', 'published'],
            'publish archived' => ['publish', 'archived'],
            'archive draft' => ['archive', 'draft'],
            'archive archived' => ['archive', 'archived'],
            'unarchive draft' => ['unarchive', 'draft'],
            'unarchive published' => ['unarchive', 'published'],
        ];
    }

    #[DataProvider('invalidTransitions')]
    public function test_invalid_transition_is_rejected_with_409_and_status_unchanged(string $action, string $from): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->state(['status' => $from])->create();

        $this->actingAs($admin)->postJson(route("admin.plans.{$action}", $plan))
            ->assertStatus(409);

        $this->assertSame($from, $plan->fresh()->status->value);
    }

    public function test_archiving_keeps_enrolled_users_reference(): void
    {
        $admin = User::factory()->admin()->create();
        $plan = Plan::factory()->published()->create();
        $user = User::factory()->create(['plan_id' => $plan->id]);

        $this->actingAs($admin)->post(route('admin.plans.archive', $plan))->assertRedirect();

        $this->assertSame($plan->id, $user->fresh()->plan_id);
        $this->assertNotContains($plan->id, Plan::query()->published()->pluck('id')->all());
    }
}
