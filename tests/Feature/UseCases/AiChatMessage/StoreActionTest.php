<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\AiChatMessage;

use App\Exceptions\AiChat\AiChatUpstreamException;
use App\Models\AiChatMessage;
use App\Services\AiChat\AiChatReply;
use App\Services\Contracts\AiChatClient;
use App\UseCases\AiChatMessage\StoreAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AiChatTestHelpers;
use Tests\TestCase;

/**
 * メッセージ送信 Action: AI へ渡す入力(履歴の引き継ぎ・資格 / 教材の文脈)とタイトル生成失敗時の扱い。
 */
class StoreActionTest extends TestCase
{
    use AiChatTestHelpers;
    use RefreshDatabase;

    /**
     * 受け取った入力を記録する AiChatClient を bind して返す。
     *
     * @return object{calls: array<int, array{system: string, messages: array<int, array{role: string, content: string}>}>, titleFails: bool}
     */
    private function recordingClient(bool $titleFails = false): object
    {
        $client = new class($titleFails) implements AiChatClient
        {
            /** @var array<int, array{system: string, messages: array<int, array{role: string, content: string}>}> */
            public array $calls = [];

            public function __construct(public bool $titleFails) {}

            public function isConfigured(): bool
            {
                return true;
            }

            public function reply(string $systemPrompt, array $messages): AiChatReply
            {
                $this->calls[] = ['system' => $systemPrompt, 'messages' => $messages];

                return new AiChatReply('回答', 'test-model', 10, 20);
            }

            public function generateTitle(string $question, string $answer): string
            {
                if ($this->titleFails) {
                    throw new AiChatUpstreamException('title failed', 500);
                }

                return '題';
            }
        };
        $this->app->instance(AiChatClient::class, $client);

        return $client;
    }

    public function test_recent_history_is_passed_to_ai_without_failed_replies(): void
    {
        config(['ai-chat.history_limit' => 3]);
        $client = $this->recordingClient();
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);
        AiChatMessage::factory()->inConversation($conversation)->create(['content' => '古い質問', 'created_at' => now()->subMinutes(10)]);
        AiChatMessage::factory()->inConversation($conversation)->fromAssistant()->create(['content' => '古い回答', 'created_at' => now()->subMinutes(9)]);
        AiChatMessage::factory()->inConversation($conversation)->create(['content' => '失敗した質問', 'created_at' => now()->subMinutes(8)]);
        AiChatMessage::factory()->inConversation($conversation)->failed()->create(['created_at' => now()->subMinutes(7)]);
        AiChatMessage::factory()->inConversation($conversation)->create(['content' => '直前の質問', 'created_at' => now()->subMinutes(6)]);

        app(StoreAction::class)($student, $conversation, '今回の質問');

        // history_limit=3: 失敗した応答(エラー)は数えず、直近の 3 件 + 今回の質問
        $this->assertSame([
            ['role' => 'assistant', 'content' => '古い回答'],
            ['role' => 'user', 'content' => '失敗した質問'],
            ['role' => 'user', 'content' => '直前の質問'],
            ['role' => 'user', 'content' => '今回の質問'],
        ], $client->calls[0]['messages'] ?? null);
    }

    public function test_section_and_certification_context_is_added_to_system_prompt(): void
    {
        $client = $this->recordingClient();
        $student = $this->makeStudent();
        [$enrollment, $section] = $this->enrollWithSection($student, '基本情報技術者試験', '2 進数と 16 進数');
        $section->update(['description' => '基数変換の基本', 'body' => '本文: 2 進数は 0 と 1 だけで数を表す']);
        $conversation = $this->makeConversation($student, ['enrollment_id' => $enrollment->id, 'section_id' => $section->id]);

        app(StoreAction::class)($student, $conversation, '質問');

        $system = $client->calls[0]['system'];
        $this->assertStringContainsString('基本情報技術者試験', $system);
        $this->assertStringContainsString('2 進数と 16 進数', $system);
        $this->assertStringContainsString('基数変換の基本', $system);
        $this->assertStringContainsString('2 進数は 0 と 1 だけで数を表す', $system);
    }

    public function test_certification_only_context_has_no_section_lines(): void
    {
        $client = $this->recordingClient();
        $student = $this->makeStudent();
        [$enrollment] = $this->enrollWithSection($student, '応用情報技術者試験');
        $conversation = $this->makeConversation($student, ['enrollment_id' => $enrollment->id]);

        app(StoreAction::class)($student, $conversation, '質問');

        $system = $client->calls[0]['system'];
        $this->assertStringContainsString('応用情報技術者試験', $system);
        $this->assertStringNotContainsString('教材(Section)', $system);
    }

    public function test_context_free_conversation_uses_base_prompt_only(): void
    {
        $client = $this->recordingClient();
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);

        app(StoreAction::class)($student, $conversation, '質問');

        $this->assertSame((string) config('ai-chat.system_prompt'), $client->calls[0]['system']);
    }

    public function test_title_generation_failure_does_not_fail_the_reply(): void
    {
        $this->recordingClient(titleFails: true);
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student, ['title' => '新しい相談']);

        $result = app(StoreAction::class)($student, $conversation, '質問');

        $this->assertFalse($result->failed());
        $this->assertSame('質問', $result->conversation->fresh()->title);
    }
}
