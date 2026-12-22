<?php

declare(strict_types=1);

namespace App\UseCases\GoogleCalendar;

use App\Services\Contracts\GoogleCalendarGateway;
use Illuminate\Support\Str;

/**
 * Google 連携の開始。CSRF 対策の state を発行してセッションへ保存し、認可画面の URL を返す。
 *
 * state は「ログイン中のコーチ本人が開始した連携」であることの証跡。callback で一致を検証する。
 * 戻り先 `redirect_path` は、サイト内の相対パスだけを許可する(オープンリダイレクト対策)。
 */
final class StartConnectionAction
{
    public const SESSION_KEY = 'google_calendar_oauth';

    public function __construct(private readonly GoogleCalendarGateway $gateway) {}

    public function __invoke(string $userId, ?string $redirectPath): string
    {
        $state = Str::random(40);

        session()->put(self::SESSION_KEY, [
            'state' => $state,
            'user_id' => $userId,
            'redirect_path' => self::safePath($redirectPath),
        ]);

        return $this->gateway->authorizationUrl($state);
    }

    /**
     * サイト内の相対パス(`/` 始まりで、`//` やバックスラッシュ、制御文字を含まない)のみ通し、それ以外は既定の戻り先にする。
     */
    public static function safePath(?string $path): string
    {
        $default = '/settings/availability';

        if ($path === null || $path === '') {
            return $default;
        }

        if (! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return $default;
        }

        if (str_contains($path, '\\') || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return $default;
        }

        return $path;
    }
}
