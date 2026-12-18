<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問スレッドの新規投稿ユースケース。未解決状態で作成する。
 */
final class StoreAction
{
    /**
     * @param array{certification_id: string, title: string, body: string} $validated QaThread/StoreRequest::rules() で検証済
     */
    public function __invoke(User $author, array $validated): QaThread
    {
        return QaThread::create([
            'user_id' => $author->id,
            'certification_id' => $validated['certification_id'],
            'title' => $validated['title'],
            'body' => $validated['body'],
            'status' => QaThreadStatus::Unresolved,
        ]);
    }
}
