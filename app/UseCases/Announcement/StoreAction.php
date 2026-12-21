<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Exceptions\Announcement\AnnouncementNoRecipientException;
use App\Models\Announcement;
use App\Models\User;
use App\Notifications\Announcement\AdminAnnouncementNotification;
use App\Services\AnnouncementRecipientService;
use App\Services\NotificationDispatchService;
use Illuminate\Support\Facades\DB;

/**
 * お知らせを配信するユースケース。配信実績を記録してから、対象の受講生へアプリ内通知とメールを同期で送る。
 *
 * 一部の受講生への送信失敗は `NotificationDispatchService` がログに残して継続する(配信実績は取り消さない)。
 */
final class StoreAction
{
    public function __construct(
        private readonly AnnouncementRecipientService $recipients,
        private readonly NotificationDispatchService $dispatcher,
    ) {}

    /**
     * @param array{title: string, body: string, target_type: string, target_certification_id?: string, target_user_id?: string} $validated
     *
     * @throws AnnouncementNoRecipientException 配信対象の受講生が 0 人
     */
    public function __invoke(User $admin, array $validated): Announcement
    {
        $type = AnnouncementTargetType::from($validated['target_type']);
        $certificationId = $validated['target_certification_id'] ?? null;
        $userId = $validated['target_user_id'] ?? null;

        $targets = $this->recipients->resolve($type, $certificationId, $userId);

        if ($targets->isEmpty()) {
            throw new AnnouncementNoRecipientException;
        }

        $announcement = DB::transaction(fn () => Announcement::create([
            'title' => $validated['title'],
            'body' => $validated['body'],
            'target_type' => $type,
            'target_certification_id' => $certificationId,
            'target_user_id' => $userId,
            'created_by_user_id' => $admin->id,
            'dispatched_count' => $targets->count(),
            'dispatched_at' => now(),
        ]));

        $this->dispatcher->send($targets, new AdminAnnouncementNotification($announcement));

        return $announcement;
    }
}
