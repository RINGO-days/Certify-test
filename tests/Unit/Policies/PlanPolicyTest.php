<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Plan;
use App\Models\User;
use App\Models\UserPlanLog;
use App\Policies\PlanPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * PlanPolicy の ability × Role マトリクス検証。全 ability が admin のみ true。
 * `delete` のみ、加えて削除可否（下書き・受講者なし・履歴なし）を満たす場合に限り true。
 */
class PlanPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function matrix(): array
    {
        $cases = [];
        foreach (['viewAny', 'view', 'create', 'update', 'delete', 'publish', 'archive', 'unarchive'] as $ability) {
            foreach (['admin' => true, 'coach' => false, 'student' => false] as $role => $expected) {
                $cases["{$ability} / {$role}"] = [$ability, $role, $expected];
            }
        }

        return $cases;
    }

    #[DataProvider('matrix')]
    public function test_ability_is_admin_only(string $ability, string $role, bool $expected): void
    {
        $actor = User::factory()->{$role}()->create();
        $plan = Plan::factory()->draft()->create();
        $policy = new PlanPolicy;

        $result = in_array($ability, ['viewAny', 'create'], true)
            ? $policy->{$ability}($actor)
            : $policy->{$ability}($actor, $plan);

        $this->assertSame($expected, $result);
    }

    public function test_delete_requires_draft_without_users_or_logs(): void
    {
        $admin = User::factory()->admin()->create();
        $policy = new PlanPolicy;

        $this->assertTrue($policy->delete($admin, Plan::factory()->draft()->create()));
        $this->assertFalse($policy->delete($admin, Plan::factory()->published()->create()));
        $this->assertFalse($policy->delete($admin, Plan::factory()->archived()->create()));

        $withUser = Plan::factory()->draft()->create();
        User::factory()->create(['plan_id' => $withUser->id]);
        $this->assertFalse($policy->delete($admin, $withUser));

        $withLog = Plan::factory()->draft()->create();
        UserPlanLog::factory()->create(['plan_id' => $withLog->id]);
        $this->assertFalse($policy->delete($admin, $withLog));
    }
}
