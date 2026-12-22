<?php

declare(strict_types=1);

namespace App\Services\AiChat;

use App\Exceptions\AiChat\AiChatUpstreamException;
use App\Services\Contracts\AiChatClient;

/**
 * 実 API に接続しない AiChatClient 実装(ローカル開発 / テスト用)。常に「設定済み」として固定の応答を返す。
 *
 * 失敗系を動作確認するための合図(質問文に含めると該当のエラーになる):
 * - `[fake-429]`: Gemini のリクエスト制限(429)
 * - `[fake-503]`: Gemini の一時的な停止(503)
 * - `[fake-error]`: 原因不明の失敗(通信失敗扱い)
 */
final class FakeAiChatClient implements AiChatClient
{
    public function isConfigured(): bool
    {
        return true;
    }

    public function reply(string $systemPrompt, array $messages): AiChatReply
    {
        $question = (string) (end($messages)['content'] ?? '');

        if (str_contains($question, '[fake-429]')) {
            throw new AiChatUpstreamException('Fake: rate limited', 429);
        }
        if (str_contains($question, '[fake-503]')) {
            throw new AiChatUpstreamException('Fake: service unavailable', 503);
        }
        if (str_contains($question, '[fake-error]')) {
            throw new AiChatUpstreamException('Fake: connection failed');
        }

        return new AiChatReply(
            content: "(フェイク応答)ご質問ありがとうございます。\n\n> ".mb_substr($question, 0, 80)."\n\nこれは実際の AI ではなく、開発用の固定応答です。",
            model: 'fake-model',
            inputTokens: mb_strlen($systemPrompt) + mb_strlen($question),
            outputTokens: 42,
        );
    }

    public function generateTitle(string $question, string $answer): string
    {
        return mb_substr('相談: '.preg_replace('/\s+/u', ' ', $question), 0, 30);
    }
}
