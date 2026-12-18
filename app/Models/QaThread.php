<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use Database\Factories\QaThreadFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 質問掲示板のスレッド。受講生が資格を選んで投稿し、受講生・コーチが回答する。
 *
 * 関連: User(投稿者) / Certification / QaReply
 * 可視範囲は `scopeVisibleTo` が単一の定義元(admin=全件 / student=公開済資格 / coach=担当かつ公開済資格)。
 */
class QaThread extends Model
{
    /** @use HasFactory<QaThreadFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'certification_id',
        'title',
        'body',
        'status',
        'resolved_at',
    ];

    protected $casts = [
        'status' => QaThreadStatus::class,
        'resolved_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Certification, $this>
     */
    public function certification(): BelongsTo
    {
        return $this->belongsTo(Certification::class);
    }

    /**
     * 回答は古い順(会話の流れ順)に並べる。
     *
     * @return HasMany<QaReply, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(QaReply::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function isResolved(): bool
    {
        return $this->status === QaThreadStatus::Resolved;
    }

    /**
     * 閲覧者が見てよいスレッドに絞り込む。公開停止中の資格は admin 以外に見せない。
     *
     * @param Builder<QaThread> $query
     *
     * @return Builder<QaThread>
     */
    public function scopeVisibleTo(Builder $query, User $viewer): Builder
    {
        return match ($viewer->role) {
            UserRole::Admin => $query,
            UserRole::Student => $query->whereHas('certification', fn (Builder $q) => $q->published()),
            UserRole::Coach => $query->whereHas(
                'certification',
                fn (Builder $q) => $q->published()->assignedTo($viewer),
            ),
        };
    }

    /**
     * 一覧の絞り込み。キーワードはタイトル・本文の部分一致(LIKE のワイルドカードはエスケープする)。
     *
     * @param Builder<QaThread> $query
     * @param array{certification_id?: ?string, status?: ?string, keyword?: ?string} $filters
     *
     * @return Builder<QaThread>
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $certificationId = $filters['certification_id'] ?? null;
        $status = $filters['status'] ?? null;
        $keyword = $filters['keyword'] ?? null;

        return $query
            ->when($certificationId !== null && $certificationId !== '', fn (Builder $q) => $q->where('certification_id', $certificationId))
            ->when($status !== null && $status !== '', fn (Builder $q) => $q->where('status', $status))
            ->when($keyword !== null && $keyword !== '', function (Builder $q) use ($keyword) {
                $like = '%'.addcslashes((string) $keyword, '\\%_').'%';

                $q->where(fn (Builder $w) => $w->where('title', 'LIKE', $like)->orWhere('body', 'LIKE', $like));
            });
    }
}
