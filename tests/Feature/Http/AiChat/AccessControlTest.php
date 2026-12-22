<?php

declare(strict_types=1);

namespace Tests\Feature\Http\AiChat;

use App\Models\AiChatConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\AiChatTestHelpers;
use Tests\TestCase;

/**
 * AI 相談 6 ルートのアクセス制御: 学習中の受講生のみ / 会話はオーナーのみ / 機能スイッチ OFF で 404。
 */
class AccessControlTest extends TestCase
{
    use AiChatTestHelpers;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function routes(): array
    {
        return [
            'index' => ['get', 'ai-chat.index', []],
            'store' => ['post', 'ai-chat.conversations.store', []],
            'show' => ['get', 'ai-chat.conversations.show', []],
            'update' => ['patch', 'ai-chat.conversations.update', ['title' => '新しい題']],
            'destroy' => ['delete', 'ai-chat.conversations.destroy', []],
            'messages' => ['post', 'ai-chat.conversations.messages.store', ['content' => 'こんにちは']],
        ];
    }

    /**
     * 会話(オーナー判定)を取るルートだけ。
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function conversationRoutes(): array
    {
        return array_filter(
            self::routes(),
            fn (array $route): bool => ! in_array($route[1], ['ai-chat.index', 'ai-chat.conversations.store'], true),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function request(?User $user, string $method, string $route, array $data, ?AiChatConversation $conversation): TestResponse
    {
        $url = $conversation === null ? route($route) : route($route, $conversation);
        $request = $user === null ? $this : $this->actingAs($user);

        return $request->{$method.'Json'}($url, $data);
    }

    /**
     * @dataProvider routes
     *
     * @param array<string, mixed> $data
     */
    public function test_guest_is_rejected(string $method, string $route, array $data): void
    {
        $conversation = $route === 'ai-chat.index' || $route === 'ai-chat.conversations.store'
            ? null
            : $this->makeConversation($this->makeStudent());

        $this->request(null, $method, $route, $data, $conversation)->assertUnauthorized();
    }

    /**
     * @dataProvider routes
     *
     * @param array<string, mixed> $data
     */
    public function test_coach_and_admin_cannot_use_any_route(string $method, string $route, array $data): void
    {
        $conversation = $route === 'ai-chat.index' || $route === 'ai-chat.conversations.store'
            ? null
            : $this->makeConversation($this->makeStudent());

        foreach ([User::factory()->coach()->inProgress()->create(), User::factory()->admin()->inProgress()->create()] as $user) {
            $this->request($user, $method, $route, $data, $conversation)->assertForbidden();
        }
    }

    /**
     * @dataProvider routes
     *
     * @param array<string, mixed> $data
     */
    public function test_graduated_and_withdrawn_students_cannot_use_any_route(string $method, string $route, array $data): void
    {
        foreach ([User::factory()->student()->graduated()->create(), User::factory()->student()->withdrawn()->create()] as $user) {
            // 自分の会話であっても、学習中でなければ操作できない(active-learning ミドルウェアには頼らない)
            $conversation = $route === 'ai-chat.index' || $route === 'ai-chat.conversations.store'
                ? null
                : $this->makeConversation($user);

            $this->request($user, $method, $route, $data, $conversation)->assertForbidden();
        }
    }

    /**
     * @dataProvider conversationRoutes
     *
     * @param array<string, mixed> $data
     */
    public function test_other_students_conversation_is_forbidden(string $method, string $route, array $data): void
    {
        $conversation = $this->makeConversation($this->makeStudent());

        $this->request($this->makeStudent(), $method, $route, $data, $conversation)->assertForbidden();

        $this->assertDatabaseHas('ai_chat_conversations', ['id' => $conversation->id]);
        $this->assertDatabaseCount('ai_chat_messages', 0);
    }

    /**
     * @dataProvider routes
     *
     * @param array<string, mixed> $data
     */
    public function test_feature_switch_off_makes_every_route_not_found(string $method, string $route, array $data): void
    {
        config(['ai-chat.enabled' => false]);

        $student = $this->makeStudent();
        $conversation = $route === 'ai-chat.index' || $route === 'ai-chat.conversations.store'
            ? null
            : $this->makeConversation($student);

        $this->request($student, $method, $route, $data, $conversation)->assertNotFound();
    }

    public function test_active_learning_and_feature_switch_middleware_are_applied(): void
    {
        $route = app('router')->getRoutes()->getByName('ai-chat.conversations.messages.store');

        $this->assertContains('active-learning', $route->gatherMiddleware());
        $this->assertContains('ai-chat-enabled', $route->gatherMiddleware());
        $this->assertContains('role:student', $route->gatherMiddleware());
    }

    public function test_floating_widget_is_shown_only_to_learning_students_when_enabled(): void
    {
        $student = $this->makeStudent();

        $this->actingAs($student)->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('data-fullscreen-base-url', false);

        config(['ai-chat.enabled' => false]);
        $this->actingAs($student)->get(route('dashboard.index'))
            ->assertOk()
            ->assertDontSee('data-fullscreen-base-url', false);

        config(['ai-chat.enabled' => true]);
        $this->actingAs(User::factory()->coach()->inProgress()->create())->get(route('dashboard.index'))
            ->assertOk()
            ->assertDontSee('data-fullscreen-base-url', false);
        $this->actingAs(User::factory()->admin()->inProgress()->create())->get(route('dashboard.index'))
            ->assertOk()
            ->assertDontSee('data-fullscreen-base-url', false);
    }
}
