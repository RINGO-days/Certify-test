<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Exceptions\GoogleCalendar\InvalidOAuthStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\GoogleCalendar\CallbackRequest;
use App\Http\Requests\GoogleCalendar\ConnectRequest;
use App\Http\Requests\GoogleCalendar\DestroyRequest;
use App\UseCases\GoogleCalendar\CompleteConnectionAction;
use App\UseCases\GoogleCalendar\DisconnectAction;
use App\UseCases\GoogleCalendar\StartConnectionAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

/**
 * コーチ本人の Google カレンダー連携(連携開始 / コールバック / 解除)。
 *
 * 入口は設定画面の面談設定タブ(`/settings/availability`)。`role:coach` Middleware と
 * FormRequest::authorize(GoogleCredentialPolicy)で、コーチ以外は 403。
 */
class GoogleCalendarController extends Controller
{
    /**
     * Google の認可画面へ遷移する。
     */
    public function redirect(ConnectRequest $request, StartConnectionAction $action): RedirectResponse
    {
        $url = $action($request->user()->id, $request->validated('redirect_path'));

        return redirect()->away($url);
    }

    /**
     * Google 認可後の戻り先。state を検証して連携情報を保存する。
     */
    public function callback(CallbackRequest $request, CompleteConnectionAction $action): RedirectResponse
    {
        $fallback = redirect()->route('settings.availability.index');

        // ユーザーが Google 側で許可を拒否した(error=access_denied など)。連携せず、開始時の state も破棄する
        if ($request->filled('error') || ! $request->filled('code')) {
            $request->session()->forget(StartConnectionAction::SESSION_KEY);

            return $fallback->with('error', 'Google カレンダーの連携がキャンセルされました。');
        }

        try {
            $path = $action($request->user(), $request->validated('code'), $request->validated('state'));
        } catch (InvalidOAuthStateException $e) {
            return $fallback->with('error', $e->getMessage());
        } catch (GoogleCalendarException $e) {
            Log::warning('Google Calendar の連携完了に失敗しました。', [
                'coach_id' => $request->user()->id,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return $fallback->with('error', 'Google との通信に失敗したため、連携できませんでした。時間をおいて再度お試しください。');
        }

        return redirect($path)->with('success', 'Google カレンダーと連携しました。');
    }

    /**
     * 連携を解除する。
     */
    public function destroy(DestroyRequest $request, DisconnectAction $action): RedirectResponse
    {
        $action($request->user());

        return redirect()
            ->route('settings.availability.index')
            ->with('success', 'Google カレンダーの連携を解除しました。');
    }
}
