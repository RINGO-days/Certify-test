<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * 質問スレッド一覧(新着順・ページネーション)の取得ユースケース。公開側・管理者側で共用する。
 *
 * 一覧カードが参照する投稿者・資格・回答数は with() / withCount() で一括取得し、スレッド件数に比例して
 * クエリが増えないようにする(N+1 防止)。
 */
final class IndexAction
{
    public const PER_PAGE = 15;

    /**
     * @param array{certification_id?: ?string, status?: ?string, keyword?: ?string} $filters
     *
     * @return LengthAwarePaginator<QaThread>
     */
    public function __invoke(User $viewer, array $filters): LengthAwarePaginator
    {
        return QaThread::query()
            ->visibleTo($viewer)
            ->filter($filters)
            ->with(['user', 'certification'])
            ->withCount('replies')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }
}
