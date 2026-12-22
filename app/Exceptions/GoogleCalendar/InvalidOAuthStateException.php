<?php

declare(strict_types=1);

namespace App\Exceptions\GoogleCalendar;

use RuntimeException;

/**
 * OAuth コールバックの state が、連携開始時にセッションへ保存した値と一致しない場合の例外。
 * なりすまし / CSRF / セッション切れのいずれかとして、連携を拒否する。
 */
final class InvalidOAuthStateException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Google 連携の検証に失敗しました。もう一度やり直してください。');
    }
}
