<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use App\Notifications\Qa\QaReplyReceivedNotification;
use App\Services\NotificationDispatchService;
use Illuminate\Support\Facades\DB;

/**
 * 回答の投稿ユースケース。スレッドの「最終更新」(一覧の最終アクティビティ表示)を回答時刻に更新する。
 * スレッド投稿者へ回答通知(アプリ内 + メール)を送る(コミット後。自分のスレッドへの自己回答は通知しない)。
 */
final class StoreAction
{
    public function __construct(private readonly NotificationDispatchService $notifications) {}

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

            if ($thread->user_id !== $author->id) {
                $this->notifications->send(
                    [$thread->user],
                    new QaReplyReceivedNotification($reply->setRelation('thread', $thread)),
                );
            }

            return $reply;
        });
    }
}
