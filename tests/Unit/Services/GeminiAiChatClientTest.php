<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Exceptions\AiChat\AiChatUpstreamException;
use App\Services\AiChat\GeminiAiChatClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Gemini API クライアント: リクエストの組み立て、応答 / 使用量の読み取り、あらゆる失敗の AiChatUpstreamException への変換。
 */
class GeminiAiChatClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ai-chat.driver' => 'gemini',
            'ai-chat.gemini.api_key' => 'secret-key',
            'ai-chat.gemini.model' => 'gemini-test',
            'ai-chat.gemini.endpoint' => 'https://gemini.test/v1beta',
        ]);
    }

    public function test_is_configured_depends_on_api_key(): void
    {
        $this->assertTrue((new GeminiAiChatClient)->isConfigured());

        config(['ai-chat.gemini.api_key' => '']);
        $this->assertFalse((new GeminiAiChatClient)->isConfigured());
    }

    public function test_reply_sends_system_prompt_and_alternating_contents_and_reads_usage(): void
    {
        Http::fake(['gemini.test/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'こんにちは'], ['text' => '!']]]]],
            'usageMetadata' => ['promptTokenCount' => 12, 'candidatesTokenCount' => 34],
        ])]);

        $reply = (new GeminiAiChatClient)->reply('SYSTEM', [
            ['role' => 'assistant', 'content' => '先頭の回答は捨てる'],
            ['role' => 'user', 'content' => '失敗した質問'],
            ['role' => 'user', 'content' => '今回の質問'],
        ]);

        $this->assertSame('こんにちは!', $reply->content);
        $this->assertSame('gemini-test', $reply->model);
        $this->assertSame(12, $reply->inputTokens);
        $this->assertSame(34, $reply->outputTokens);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://gemini.test/v1beta/models/gemini-test:generateContent'
                && $request->header('x-goog-api-key') === ['secret-key']
                && ! str_contains($request->url(), 'secret-key')
                && $request['systemInstruction']['parts'][0]['text'] === 'SYSTEM'
                && count($request['contents']) === 1
                && $request['contents'][0]['role'] === 'user'
                && $request['contents'][0]['parts'][0]['text'] === "失敗した質問\n\n今回の質問";
        });
    }

    public function test_upstream_error_status_is_kept_on_the_exception(): void
    {
        Http::fake(['gemini.test/*' => Http::response(['error' => ['message' => 'Resource exhausted']], 429)]);

        try {
            (new GeminiAiChatClient)->reply('S', [['role' => 'user', 'content' => 'q']]);
            $this->fail('例外が投げられていません');
        } catch (AiChatUpstreamException $e) {
            $this->assertSame(429, $e->upstreamStatus);
            $this->assertStringContainsString('429', $e->detail());
            $this->assertStringNotContainsString('secret-key', $e->detail());
        }
    }

    public function test_timeout_becomes_upstream_exception_without_status(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));

        try {
            (new GeminiAiChatClient)->reply('S', [['role' => 'user', 'content' => 'q']]);
            $this->fail('例外が投げられていません');
        } catch (AiChatUpstreamException $e) {
            $this->assertNull($e->upstreamStatus);
        }
    }

    public function test_empty_or_blocked_response_is_a_failure(): void
    {
        Http::fake(['gemini.test/*' => Http::response(['candidates' => [['finishReason' => 'SAFETY']]])]);

        $this->expectException(AiChatUpstreamException::class);

        (new GeminiAiChatClient)->reply('S', [['role' => 'user', 'content' => 'q']]);
    }

    public function test_generate_title_trims_quotes_and_limits_length(): void
    {
        Http::fake(['gemini.test/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => "「二分探索木の計算量」\n"]]]]],
        ])]);

        $this->assertSame('二分探索木の計算量', (new GeminiAiChatClient)->generateTitle('質問', '回答'));
    }
}
