<?php

declare(strict_types=1);

namespace App\Exceptions\Payment;

use RuntimeException;
use Throwable;

/**
 * Stripe からの通知の署名を検証できなかったときの例外。通知は一切処理せず 400 で拒否する。
 */
final class InvalidStripeSignatureException extends RuntimeException
{
    public function __construct(string $message = '通知の署名を検証できませんでした。', ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
