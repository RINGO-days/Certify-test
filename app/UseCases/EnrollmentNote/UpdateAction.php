<?php

declare(strict_types=1);

namespace App\UseCases\EnrollmentNote;

use App\Models\EnrollmentNote;

/**
 * 受講生メモの編集 Action。本文のみ更新し、作成者は書き換えない(admin が編集しても元の作成者のまま)。
 */
final class UpdateAction
{
    /**
     * @param array{body: string} $validated
     */
    public function __invoke(EnrollmentNote $note, array $validated): EnrollmentNote
    {
        $note->update(['body' => $validated['body']]);

        return $note;
    }
}
