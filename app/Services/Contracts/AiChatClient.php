<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Exceptions\AiChat\AiChatUpstreamException;
use App\Services\AiChat\AiChatReply;

/**
 * AI 相談が使う生成 AI クライアントの契約。呼び出し側(Action / Service)は実装(Gemini / フェイク)を知らない。
 * 実装は `config('ai-chat.driver')` で AppServiceProvider が切り替える。
 */
interface AiChatClient
{
    /**
     * 呼び出せる状態か(API キー設定済みか)。false のとき Action は外部通信せずに「利用できない」を案内する。
     */
    public function isConfigured(): bool;

    /**
     * 会話の続きとなる AI 応答を同期で 1 件生成する。
     *
     * @param array<int, array{role: 'user'|'assistant', content: string}> $messages 古い順。末尾が今回の質問
     *
     * @throws AiChatUpstreamException 通信失敗 / タイムアウト / 上流のエラー応答 / 空応答
     */
    public function reply(string $systemPrompt, array $messages): AiChatReply;

    /**
     * 最初のやり取りから会話タイトル(短い見出し)を生成する。
     *
     * @throws AiChatUpstreamException
     */
    public function generateTitle(string $question, string $answer): string;
}
