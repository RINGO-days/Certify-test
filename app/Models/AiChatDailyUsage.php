<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 受講生ごと・日ごとの AI 相談の送信回数。1 日の上限判定に使う。
 * 会話やメッセージを削除しても回数が戻らないよう、メッセージ数ではなく専用の行で数える。
 *
 * 関連: User
 */
class AiChatDailyUsage extends Model
{
    use HasUlids;

    protected $fillable = [
        'user_id',
        'used_on',
        'count',
    ];

    protected $casts = [
        'used_on' => 'date',
        'count' => 'integer',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
