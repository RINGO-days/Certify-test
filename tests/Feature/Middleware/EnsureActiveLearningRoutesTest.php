<?php

declare(strict_types=1);

namespace Tests\Feature\Middleware;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 実ルートでの `active-learning` ガードの検証(B-B-16)。
 *
 * 修了(graduated)ユーザーは、プラン機能(学習 / 模試 / 面談 / チャット / 質問掲示板 / AI 相談など)に
 * 入ると 403 になる。一方でダッシュボード / 通知 / プロフィール設定 / 受講登録の閲覧は
 * ガード対象外のため、修了後も 403 にならない。
 */
class EnsureActiveLearningRoutesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function planFeatureRoutes(): array
    {
        return [
            '学習' => ['learning.index'],
            '資格一覧' => ['certifications.index'],
            '教材検索' => ['contents.search'],
            '模試' => ['mock-exam-sessions.index'],
            '面談' => ['meetings.index'],
            '面談回数履歴' => ['meeting-quota.history'],
            'チャット' => ['chat.index'],
            '質問掲示板' => ['qa-board.index'],
            '質問投稿フォーム' => ['qa-board.create'],
            'AI 相談' => ['ai-chat.index'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonPlanFeatureRoutes(): array
    {
        return [
            'ダッシュボード' => ['dashboard.index'],
            '通知' => ['notifications.index'],
            'プロフィール設定' => ['settings.profile.edit'],
            '受講登録の閲覧' => ['enrollments.index'],
        ];
    }

    #[DataProvider('planFeatureRoutes')]
    public function test_graduated_student_is_forbidden_from_plan_features(string $routeName): void
    {
        $user = User::factory()->student()->graduated()->create();

        $this->actingAs($user)
            ->get(route($routeName))
            ->assertForbidden();
    }

    #[DataProvider('planFeatureRoutes')]
    public function test_in_progress_student_is_not_forbidden_from_plan_features(string $routeName): void
    {
        $user = User::factory()->student()->inProgress()->create();

        $response = $this->actingAs($user)->get(route($routeName));

        $this->assertNotSame(403, $response->getStatusCode());
    }

    #[DataProvider('nonPlanFeatureRoutes')]
    public function test_graduated_student_can_access_non_plan_features(string $routeName): void
    {
        $user = User::factory()->student()->graduated()->create();

        $response = $this->actingAs($user)->get(route($routeName));

        $this->assertNotSame(403, $response->getStatusCode());
    }
}
