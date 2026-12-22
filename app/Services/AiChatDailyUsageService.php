<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AiChat\AiChatDailyLimitExceededException;
use App\Models\AiChatDailyUsage;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * AI 相談の 1 日あたり送信回数の上限を管理する Service。日付の境界はアプリのタイムゾーンの 0:00。
 *
 * 失敗した応答も 1 回として数える(クォータ補正はしない)。会話を削除しても回数は戻らない。
 * 呼出側 Action がトランザクション内で呼ぶ前提(行ロックで同時送信による上限超過を防ぐ)。本 Service 自体は DB::transaction() を持たない。
 */
final class AiChatDailyUsageService
{
    /**
     * 今日の送信回数を 1 増やす。上限に達していれば増やさずに例外を投げる。
     *
     * @throws AiChatDailyLimitExceededException
     */
    public function consume(User $user): void
    {
        $today = now()->toDateString();

        AiChatDailyUsage::query()->insertOrIgnore([
            'id' => (string) Str::ulid(),
            'user_id' => $user->id,
            'used_on' => $today,
            'count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $usage = AiChatDailyUsage::query()
            ->where('user_id', $user->id)
            ->whereDate('used_on', $today)
            ->lockForUpdate()
            ->firstOrFail();

        if ($usage->count >= (int) config('ai-chat.daily_limit')) {
            throw new AiChatDailyLimitExceededException;
        }

        $usage->increment('count');
    }
}
