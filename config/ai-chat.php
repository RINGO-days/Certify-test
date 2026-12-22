<?php

declare(strict_types=1);

/**
 * AI 相談(Gemini)の設定。システムプロンプトも DB / 管理画面ではなくここ(環境設定)で完結させる。
 */
return [
    // 機能全体のスイッチ。false にすると画面・ルート・ウィジェットが利用できなくなる
    'enabled' => (bool) env('AI_CHAT_ENABLED', true),

    // 'gemini' = 実 API に接続 / 'fake' = 接続せず固定応答を返す(ローカル・テスト用)
    'driver' => env('AI_CHAT_DRIVER', 'gemini'),

    // 受講生 1 人あたりの 1 日の送信回数上限(アプリのタイムゾーンで 0:00 に切り替わる)
    'daily_limit' => (int) env('AI_CHAT_DAILY_LIMIT', 30),

    // AI へ引き継ぐ直近のやり取りの件数(トークン数での切り詰めはしない)
    'history_limit' => (int) env('AI_CHAT_HISTORY_LIMIT', 10),

    // 会話タイトルの AI 自動付与。false なら質問文の冒頭をタイトルにする
    'title_generation_enabled' => (bool) env('AI_CHAT_TITLE_GENERATION', true),

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        'endpoint' => env('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta'),
        // 同期応答のため短めに切る(秒)
        'timeout' => (int) env('GEMINI_TIMEOUT', 30),
    ],

    // 教材文脈として AI へ渡す Section 本文の最大文字数
    'context_section_body_limit' => 3000,

    'system_prompt' => <<<'PROMPT'
あなたは資格学習プラットフォーム「Certify LMS」の学習サポート AI です。
受講生の学習上の疑問に、日本語で、簡潔かつ正確に答えてください。

- 教材や資格の文脈が与えられた場合は、それを踏まえて回答してください。
- 確信が持てないことは断定せず、分からないと伝えてください。
- 試験の合格を保証するような表現はしないでください。
- 回答は Markdown で書いてかまいません。
PROMPT,
];
