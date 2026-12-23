<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 追加面談パックの購入（Stripe Checkout での決済）記録。
 *
 * `amount`（円）と `quantity`（回数）は購入時点の控えで、後から MeetingPack を変更しても変わらない。
 * 状態遷移は pending → succeeded / failed（refunded は管理者の手動返金を表す表示用）。succeeded になる瞬間に MeetingQuotaTransaction(purchased) を 1 件だけ作る。
 *
 * 関連: User(購入者) / MeetingPack / MeetingQuotaTransaction(残数加算の履歴)
 */
class Payment extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'meeting_pack_id',
        'status',
        'amount',
        'quantity',
        'currency',
        'stripe_checkout_session_id',
        'stripe_payment_intent_id',
        'failure_reason',
        'paid_at',
        'failed_at',
    ];

    protected $casts = [
        'status' => PaymentStatus::class,
        'amount' => 'integer',
        'quantity' => 'integer',
        'paid_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<MeetingPack, $this>
     */
    public function meetingPack(): BelongsTo
    {
        return $this->belongsTo(MeetingPack::class);
    }

    /**
     * @return HasOne<MeetingQuotaTransaction>
     */
    public function quotaTransaction(): HasOne
    {
        return $this->hasOne(MeetingQuotaTransaction::class, 'related_payment_id');
    }
}
