<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 回答の投稿ユースケース。スレッドの「最終更新」(一覧の最終アクティビティ表示)を回答時刻に更新する。
 */
final class StoreAction
{
    /**
     * @param array{body: string} $validated QaReply/StoreRequest::rules() で検証済
     */
    public function __invoke(QaThread $thread, User $author, array $validated): QaReply
    {
        return DB::transaction(function () use ($thread, $author, $validated): QaReply {
            $reply = $thread->replies()->create([
                'user_id' => $author->id,
                'body' => $validated['body'],
            ]);

            $thread->touch();

            return $reply;
        });
    }
}
