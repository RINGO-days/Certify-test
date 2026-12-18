<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;

/**
 * スレッド詳細の表示用データ(投稿者・資格・回答と回答者・回答数)を読み込むユースケース。
 */
final class ShowAction
{
    public function __invoke(QaThread $thread): QaThread
    {
        return $thread
            ->load(['user', 'certification', 'replies.user'])
            ->loadCount('replies');
    }
}
