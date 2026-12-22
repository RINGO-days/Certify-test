<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Contracts\GoogleCalendarGateway;
use App\Services\GoogleCalendar\FakeGoogleCalendarGateway;
use App\Services\GoogleCalendar\GoogleApiCalendarGateway;
use Illuminate\Support\ServiceProvider;

/**
 * Google カレンダー連携の通信実装を `GOOGLE_CALENDAR_DRIVER`(config('services.google.driver'))で切り替える。
 *
 * - google: 実 Google に接続する本番用実装
 * - fake  : ローカル / テスト用(実 Google に接続しない)。singleton のため、テストから同じインスタンスを操作できる
 */
final class GoogleCalendarServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FakeGoogleCalendarGateway::class);

        $this->app->bind(GoogleCalendarGateway::class, function ($app) {
            return config('services.google.driver') === 'fake'
                ? $app->make(FakeGoogleCalendarGateway::class)
                : $app->make(GoogleApiCalendarGateway::class);
        });
    }
}
