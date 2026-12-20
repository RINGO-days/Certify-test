<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ChatMember;
use App\Models\Meeting;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * 開発用 アプリ内通知シーダー。
 *
 * 固定の受講生(student@certify-lms.test)とコーチ(coach@certify-lms.test)に、既読 / 未読を混在させた通知を
 * 1 ページ(15 件)を超える件数で投入する(一覧・「未読のみ」タブ・ページネーション・全件既読を実機で確認するため)。
 * 通知種別(チャット / Q&A 回答 / 面談予約 / 面談キャンセル)を混在させ、遷移先は既存シードの実在データを参照する
 * (行クリック時の既読化と画面遷移を確認するため)。通知の発火そのものは各業務の Action / Listener が担う。
 *
 * 依存順序: `UserSeeder` → … → `MentoringSeeder`(面談)→ `ChatSeeder` → `QaThreadSeeder` → 本 Seeder。
 */
final class NotificationSeeder extends Seeder
{
    private const FIXED_STUDENT_EMAIL = 'student@certify-lms.test';

    private const FIXED_COACH_EMAIL = 'coach@certify-lms.test';

    private const COUNT_PER_USER = 24;

    public function run(): void
    {
        $student = User::query()->where('email', self::FIXED_STUDENT_EMAIL)->first();
        $coach = User::query()->where('email', self::FIXED_COACH_EMAIL)->first();

        if ($student !== null) {
            $this->seedFor($student);
        }
        if ($coach !== null) {
            $this->seedFor($coach);
        }
    }

    private function seedFor(User $user): void
    {
        $templates = $this->templatesFor($user);

        if ($templates === []) {
            return;
        }

        for ($i = 0; $i < self::COUNT_PER_USER; $i++) {
            $template = $templates[$i % count($templates)];
            $createdAt = now()->subHours(($i * 7) + 1);
            // 新しい 8 件は未読、以降は 3 件に 1 件だけ未読にして、既読 / 未読が混在する並びにする
            $isUnread = $i < 8 || $i % 3 === 0;

            DatabaseNotification::query()->create([
                'id' => strtolower((string) Str::ulid()),
                'type' => $template['class'],
                'notifiable_type' => $user->getMorphClass(),
                'notifiable_id' => $user->getKey(),
                'data' => $template['data'],
                'read_at' => $isUnread ? null : $createdAt->copy()->addMinutes(30),
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }
    }

    /**
     * 通知先ユーザーに関係する実在データから、種別の異なる通知テンプレートを作る。
     *
     * @return array<int, array{class: string, data: array<string, string>}>
     */
    private function templatesFor(User $user): array
    {
        $templates = [];

        $roomIds = ChatMember::query()->where('user_id', $user->id)->pluck('chat_room_id');
        foreach ($roomIds->take(2) as $roomId) {
            $templates[] = [
                'class' => 'App\\Notifications\\Chat\\ChatMessageReceivedNotification',
                'data' => [
                    'notification_type' => 'chat_message_received',
                    'title' => '田中 さんから新着メッセージ',
                    'message' => '次回の面談までに、第 2 章の演習問題を一通り解いておいてください。',
                    'url' => route('chat.show', $roomId, false),
                ],
            ];
        }

        $reply = QaReply::query()
            ->whereHas('thread', fn ($q) => $q->where('user_id', $user->id))
            ->with('thread')
            ->latest('created_at')
            ->first()
            ?? QaReply::query()->with('thread')->latest('created_at')->first();
        if ($reply !== null) {
            $templates[] = [
                'class' => 'App\\Notifications\\Qa\\QaReplyReceivedNotification',
                'data' => [
                    'notification_type' => 'qa_reply_received',
                    'title' => '質問「'.Str::limit($reply->thread->title, 40).'」に回答がありました',
                    'message' => Str::limit($reply->body, 80),
                    'url' => route('qa-board.show', $reply->thread->id, false).'#reply-'.$reply->id,
                ],
            ];
        } elseif (($thread = QaThread::query()->latest('created_at')->first()) !== null) {
            $templates[] = [
                'class' => 'App\\Notifications\\Qa\\QaReplyReceivedNotification',
                'data' => [
                    'notification_type' => 'qa_reply_received',
                    'title' => '質問「'.Str::limit($thread->title, 40).'」に回答がありました',
                    'message' => '回答が投稿されました。',
                    'url' => route('qa-board.show', $thread->id, false),
                ],
            ];
        }

        $meetings = Meeting::query()
            ->where(fn ($q) => $q->where('student_id', $user->id)->orWhere('coach_id', $user->id))
            ->latest('scheduled_at')
            ->limit(2)
            ->get();
        foreach ($meetings as $index => $meeting) {
            $isReserved = $index % 2 === 0;
            $templates[] = [
                'class' => $isReserved
                    ? 'App\\Notifications\\Meeting\\MeetingReservedNotification'
                    : 'App\\Notifications\\Meeting\\MeetingCanceledNotification',
                'data' => [
                    'notification_type' => $isReserved ? 'meeting_reserved' : 'meeting_canceled',
                    'title' => $isReserved ? '面談が予約されました' : '面談がキャンセルされました',
                    'message' => $meeting->scheduled_at->format('Y/m/d H:i').' 開始の面談',
                    'url' => route('meetings.show', $meeting->id, false),
                ],
            ];
        }

        return $templates;
    }
}
