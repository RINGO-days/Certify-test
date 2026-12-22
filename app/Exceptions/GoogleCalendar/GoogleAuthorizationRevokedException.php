<?php

declare(strict_types=1);

namespace App\Exceptions\GoogleCalendar;

/**
 * リフレッシュトークンが取り消し / 失効している(`invalid_grant`)ことを表す例外。
 *
 * 一時的な通信障害と違い、再連携しない限り復旧しない。
 */
final class GoogleAuthorizationRevokedException extends GoogleCalendarException {}
