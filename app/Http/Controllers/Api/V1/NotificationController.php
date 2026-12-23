<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\IndexRequest;
use App\Http\Requests\Notification\MarkAllAsReadRequest;
use App\Http\Requests\Notification\MarkAsReadRequest;
use App\Http\Resources\NotificationResource;
use App\UseCases\Notification\CountUnreadAction;
use App\UseCases\Notification\ListRecentAction;
use App\UseCases\Notification\MarkAllAsReadAction;
use App\UseCases\Notification\MarkAsReadAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知ポップオーバー向けの JSON API(Sanctum Cookie 認証)。
 * 認証ユーザー本人の通知のみを扱い、Web の NotificationController と同じ Action / Policy を共有する。
 */
class NotificationController extends Controller
{
    public function index(IndexRequest $request, ListRecentAction $action): AnonymousResourceCollection
    {
        $result = $action($request->user(), $request->tab());

        return NotificationResource::collection($result['notifications'])
            ->additional(['meta' => ['unread_count' => $result['unreadCount']]]);
    }

    public function markAsRead(
        MarkAsReadRequest $request,
        DatabaseNotification $notification,
        MarkAsReadAction $markAsRead,
        CountUnreadAction $countUnread,
    ): NotificationResource {
        $redirectUrl = $markAsRead($notification);

        return (new NotificationResource($notification->refresh()))->additional([
            'meta' => [
                'unread_count' => $countUnread($request->user()),
                'redirect_url' => $redirectUrl,
            ],
        ]);
    }

    public function markAllAsRead(MarkAllAsReadRequest $request, MarkAllAsReadAction $action): JsonResponse
    {
        $action($request->user());

        return response()->json(['meta' => ['unread_count' => 0]]);
    }
}
