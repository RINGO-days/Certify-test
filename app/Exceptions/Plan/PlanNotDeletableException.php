<?php

declare(strict_types=1);

namespace App\Exceptions\Plan;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * 削除条件を満たさないプランを削除しようとした際の例外（HTTP 409）。
 * `Plan\DestroyAction` が「下書きかつ受講者・プラン履歴の紐づきなし」のドメインルールから throw する。
 */
final class PlanNotDeletableException extends ConflictHttpException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('削除できるのは、下書きで受講者・プラン履歴が紐づいていないプランのみです。', $previous);
    }
}
