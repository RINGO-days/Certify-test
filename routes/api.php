<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\NotificationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| JSON API のルート定義。
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

/*
|--------------------------------------------------------------------------
| 通知 JSON API (v1)
|--------------------------------------------------------------------------
|
| 通知ポップオーバー(受講生 / コーチ)向け。Sanctum の SPA Cookie 認証(同一オリジン)で保護する。
| 管理者は通知の受信側ではないため対象外(403)。他人宛の通知は Policy で 403。
| `read-all` は `{notification}/read` と衝突しない(セグメント数が違う)が、可読性のため先に定義する。
|
*/
Route::middleware(['auth:sanctum', 'role:student,coach'])
    ->prefix('v1/notifications')
    ->name('api.v1.notifications.')
    ->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('read-all', [NotificationController::class, 'markAllAsRead'])->name('markAllAsRead');
        Route::post('{notification}/read', [NotificationController::class, 'markAsRead'])->name('markAsRead');
    });
