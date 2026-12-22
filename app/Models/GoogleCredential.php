<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\GoogleCredentialFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * コーチ本人の Google アカウント連携情報(OAuth トークン)。
 *
 * 行が存在する = 連携済み。`calendar_id` は連携したプライマリカレンダーの ID(通常はメールアドレス)。
 * トークンは平文保存(暗号化は別途検討 / README 参照)のため、シリアライズ時は隠す。
 */
class GoogleCredential extends Model
{
    /** @use HasFactory<GoogleCredentialFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'calendar_id',
        'access_token',
        'refresh_token',
        'expires_at',
        'scopes',
        'connected_at',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'connected_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * アクセストークンが失効済み、または失効まで $leewaySeconds 秒を切っているか。
     */
    public function isExpired(int $leewaySeconds = 60): bool
    {
        return $this->expires_at->lessThanOrEqualTo(now()->addSeconds($leewaySeconds));
    }
}
