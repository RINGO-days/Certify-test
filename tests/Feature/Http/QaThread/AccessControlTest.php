<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Models\QaThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * 受講生 / コーチ向け全エンドポイントに共通のアクセス制御(認証・ロール・active-learning の適用)を検証する。
 *
 * 注意: `EnsureActiveLearning` 自体の「修了者 / 退会者を弾く」挙動はミドルウェア側の責務(別チケット)であり、
 * ここでは qa-board の全ルートに適用されていることだけを確認する。
 */
class AccessControlTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_all_public_qa_board_routes_require_auth_role_and_active_learning(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'qa-board.'));

        $this->assertCount(13, $routes, '受講生 / コーチ向けエンドポイントは 13 本のはず');

        foreach ($routes as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth', $middleware, $route->getName());
            $this->assertContains('role:student,coach', $middleware, $route->getName());
            $this->assertContains('active-learning', $middleware, $route->getName());
        }
    }

    public function test_guest_is_redirected_from_every_public_route(): void
    {
        $thread = QaThread::factory()->create();

        $this->get(route('qa-board.index'))->assertRedirect('/login');
        $this->get(route('qa-board.create'))->assertRedirect('/login');
        $this->get(route('qa-board.show', $thread))->assertRedirect('/login');
        $this->get(route('qa-board.edit', $thread))->assertRedirect('/login');
        $this->post(route('qa-board.replies.store', $thread), ['body' => 'x'])->assertRedirect('/login');
    }
}
