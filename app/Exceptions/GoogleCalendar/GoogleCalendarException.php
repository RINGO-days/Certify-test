<?php

declare(strict_types=1);

namespace App\Exceptions\GoogleCalendar;

use RuntimeException;

/**
 * Google との通信(トークン取得・予定の取得 / 登録 / 削除)に失敗した場合の例外。
 *
 * 面談機能の根幹を止めないため、呼び出し側(GoogleCalendarService)が捕捉してフォールバックする。
 */
class GoogleCalendarException extends RuntimeException {}
