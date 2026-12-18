<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * プラン管理の全エンドポイントが admin 専用であること（student / coach は 403、未ログインはログインへ）を検証する。
 */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<array{0: string, 1: string, 2: bool}> [HTTP メソッド, ルート名, プラン指定の有無]
     */
    private function endpoints(): array
    {
        return [
            ['get', 'admin.plans.index', false],
            ['get', 'admin.plans.create', false],
            ['post', 'admin.plans.store', false],
            ['get', 'admin.plans.show', true],
            ['get', 'admin.plans.edit', true],
            ['put', 'admin.plans.update', true],
            ['delete', 'admin.plans.destroy', true],
            ['post', 'admin.plans.publish', true],
            ['post', 'admin.plans.archive', true],
            ['post', 'admin.plans.unarchive', true],
        ];
    }

    public function test_student_and_coach_get_403_on_every_endpoint(): void
    {
        $plan = Plan::factory()->draft()->create();

        foreach (['student', 'coach'] as $role) {
            $user = User::factory()->{$role}()->create();

            foreach ($this->endpoints() as [$method, $name, $needsPlan]) {
                $url = $needsPlan ? route($name, $plan) : route($name);

                $this->actingAs($user)->{$method}($url)->assertForbidden();
            }
        }

        $this->assertDatabaseCount('plans', 1);
        $this->assertSame('draft', $plan->fresh()->status->value);
    }

    public function test_guest_is_redirected_to_login_on_every_endpoint(): void
    {
        $plan = Plan::factory()->draft()->create();

        foreach ($this->endpoints() as [$method, $name, $needsPlan]) {
            $url = $needsPlan ? route($name, $plan) : route($name);

            $this->{$method}($url)->assertRedirect(route('login'));
        }
    }
}
