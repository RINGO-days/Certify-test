<?php

declare(strict_types=1);

namespace App\Services\AiChat;

use App\Exceptions\AiChat\AiChatUpstreamException;
use App\Services\Contracts\AiChatClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Gemini API(generateContent)を呼ぶ AiChatClient 実装。同期応答のみ(ストリーミングはスコープ外)。
 *
 * - API キーは `x-goog-api-key` ヘッダで渡し、URL・ログには出さない
 * - 失敗(接続失敗 / タイムアウト / 非 2xx / 空応答)はすべて AiChatUpstreamException に変換する
 * - Gemini は先頭が user で、同じ role が連続しない形を求めるため、渡された履歴をその形に整える
 */
final class GeminiAiChatClient implements AiChatClient
{
    private const TITLE_PROMPT = '次の質問と回答の内容を表す、日本語の短い会話タイトルを 1 つだけ出力してください。20 文字以内。記号・引用符・句点・説明文は付けないでください。';

    public function isConfigured(): bool
    {
        return (string) config('ai-chat.gemini.api_key') !== '';
    }

    public function reply(string $systemPrompt, array $messages): AiChatReply
    {
        return $this->generate($systemPrompt, $messages);
    }

    public function generateTitle(string $question, string $answer): string
    {
        $reply = $this->generate(self::TITLE_PROMPT, [[
            'role' => 'user',
            'content' => "質問:\n".mb_substr($question, 0, 500)."\n\n回答:\n".mb_substr($answer, 0, 500),
        ]]);

        // 前後の空白・括弧・引用符を落とす(日本語の括弧を含むためバイト単位の trim は使わない)
        $title = (string) preg_replace('/^[\s「」『』"\']+|[\s「」『』"\']+$/u', '', $reply->content);

        return mb_substr($title, 0, 50);
    }

    /**
     * @param array<int, array{role: 'user'|'assistant', content: string}> $messages
     */
    private function generate(string $systemPrompt, array $messages): AiChatReply
    {
        $model = (string) config('ai-chat.gemini.model');
        $url = rtrim((string) config('ai-chat.gemini.endpoint'), '/').'/models/'.$model.':generateContent';

        try {
            $response = Http::withHeaders(['x-goog-api-key' => (string) config('ai-chat.gemini.api_key')])
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('ai-chat.gemini.timeout'))
                ->post($url, [
                    'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
                    'contents' => $this->toContents($messages),
                ]);
        } catch (ConnectionException $e) {
            throw new AiChatUpstreamException('Gemini API に接続できませんでした(タイムアウトを含む)', null, $e);
        }

        if ($response->failed()) {
            throw new AiChatUpstreamException($this->errorMessage($response), $response->status());
        }

        return $this->toReply($response, $model);
    }

    /**
     * 先頭を user に揃え、同じ role の連続を 1 つにまとめた Gemini の contents へ変換する。
     * 失敗した応答は履歴に入れない方針のため、user が連続するケースがある。
     *
     * @param array<int, array{role: 'user'|'assistant', content: string}> $messages
     *
     * @return array<int, array{role: string, parts: array<int, array{text: string}>}>
     */
    private function toContents(array $messages): array
    {
        $contents = [];

        foreach ($messages as $message) {
            $role = $message['role'] === 'assistant' ? 'model' : 'user';

            if ($contents === [] && $role === 'model') {
                continue;
            }

            $last = array_key_last($contents);
            if ($last !== null && $contents[$last]['role'] === $role) {
                $contents[$last]['parts'][0]['text'] .= "\n\n".$message['content'];

                continue;
            }

            $contents[] = ['role' => $role, 'parts' => [['text' => $message['content']]]];
        }

        return $contents;
    }

    private function toReply(Response $response, string $model): AiChatReply
    {
        $parts = (array) $response->json('candidates.0.content.parts', []);
        $text = '';
        foreach ($parts as $part) {
            $text .= (string) ($part['text'] ?? '');
        }

        if (trim($text) === '') {
            $reason = (string) ($response->json('candidates.0.finishReason') ?? $response->json('promptFeedback.blockReason') ?? 'unknown');

            throw new AiChatUpstreamException('Gemini API の応答が空でした(reason: '.$reason.')', $response->status());
        }

        $input = $response->json('usageMetadata.promptTokenCount');
        $output = $response->json('usageMetadata.candidatesTokenCount');

        return new AiChatReply(
            content: $text,
            model: $model,
            inputTokens: is_numeric($input) ? (int) $input : null,
            outputTokens: is_numeric($output) ? (int) $output : null,
        );
    }

    private function errorMessage(Response $response): string
    {
        $message = (string) ($response->json('error.message') ?? '');

        return $message !== '' ? mb_substr($message, 0, 300) : 'Gemini API がエラーを返しました';
    }
}
