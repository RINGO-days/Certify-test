<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Notification\IndexRequest;
use App\Http\Requests\Notification\MarkAllAsReadRequest;
use App\Http\Requests\Notification\MarkAsReadRequest;
use App\UseCases\Notification\IndexAction;
use App\UseCases\Notification\MarkAllAsReadAction;
use App\UseCases\Notification\MarkAsReadAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

/**
 * アプリ内通知の Controller。認証ユーザーが自分宛の通知を確認・既読化する。
 * 通知の発火は各業務の Action / Listener 側が担い、本 Controller は一覧・詳細・既読化のみを扱う。
 */
class NotificationController extends Controller
{
    public function index(IndexRequest $request, IndexAction $action): View
    {
        $tab = $request->tab();

        return view('notifications.index', [
            ...$action($request->user(), $tab),
            'tab' => $tab,
        ]);
    }

    /**
     * 通知詳細(お知らせの全文表示)。閲覧だけでは既読にしない(既読化は一覧のクリックが担う)。
     */
    public function show(DatabaseNotification $notification): View
    {
        $this->authorize('view', $notification);

        return view('notifications.show', ['notification' => $notification]);
    }

    public function markAsRead(MarkAsReadRequest $request, DatabaseNotification $notification, MarkAsReadAction $action): RedirectResponse
    {
        return redirect()->to($action($notification));
    }

    public function markAllAsRead(MarkAllAsReadRequest $request, MarkAllAsReadAction $action): RedirectResponse
    {
        $action($request->user());

        return redirect()
            ->route('notifications.index')
            ->with('success', 'すべての通知を既読にしました。');
    }
}
