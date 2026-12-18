<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;

/**
 * 質問スレッドの編集ユースケース。タイトルと本文のみ更新し、資格は変更しない。
 */
final class UpdateAction
{
    /**
     * @param array{title: string, body: string} $validated QaThread/UpdateRequest::rules() で検証済
     */
    public function __invoke(QaThread $thread, array $validated): QaThread
    {
        $thread->update([
            'title' => $validated['title'],
            'body' => $validated['body'],
        ]);

        return $thread;
    }
}
