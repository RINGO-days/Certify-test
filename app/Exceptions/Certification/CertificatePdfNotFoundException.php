<?php

declare(strict_types=1);

namespace App\Exceptions\Certification;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * 修了証 PDF の実体が保管領域に見つからない際の例外（HTTP 404）。
 */
final class CertificatePdfNotFoundException extends NotFoundHttpException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('修了証 PDF が見つかりません。', $previous);
    }
}
