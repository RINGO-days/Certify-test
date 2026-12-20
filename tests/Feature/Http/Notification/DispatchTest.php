<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Enums\MeetingStatus;
use App\Events\MeetingCanceled;
use App\Models\Certification;
use App\Models\ChatMember;
use App\Models\ChatRoom;
use App\Models\CoachAvailability;
use App\Models\Enrollment;
use App\Models\Meeting;
use App\Models\QaThread;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 業務イベント(チャット投稿 / Q&A 回答 / 面談の予約・キャンセル)で、当事者へアプリ内通知とメールが届くこと、
 * および受信対象外(管理者 / 学習中以外の受講生)・送信者本人には届かないことを HTTP 経由で検証する。
 */
class DispatchTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: User, 2: Certification}
     */
    private function studentAndCoach(): array
    {
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $admin = User::factory()->admin()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);

        return [$student, $coach, $certification];
    }

    private function chatRoom(User $student, User $coach, Certification $certification): ChatRoom
    {
        $enrollment = Enrollment::factory()->for($student)->for($certification)->create();
        $room = ChatRoom::factory()->for($enrollment)->create();
        ChatMember::factory()->create(['chat_room_id' => $room->id, 'user_id' => $student->id]);
        ChatMember::factory()->create(['chat_room_id' => $room->id, 'user_id' => $coach->id]);

        return $room;
    }

    private function sentMailCount(): int
    {
        return count(app('mailer')->getSymfonyTransport()->messages());
    }

    private function notificationsOf(User $user): Collection
    {
        return DatabaseNotification::query()->where('notifiable_id', $user->id)->get();
    }

    public function test_chat_message_notifies_the_other_member_by_database_and_mail(): void
    {
        [$student, $coach, $certification] = $this->studentAndCoach();
        $room = $this->chatRoom($student, $coach, $certification);

        $this->actingAs($student)->post(route('chat.storeMessage', $room), ['body' => 'こんにちは、相談です。'])->assertRedirect();

        $received = $this->notificationsOf($coach);
        $this->assertCount(1, $received);
        $data = $received->first()->data;
        $this->assertSame('chat_message_received', $data['notification_type']);
        $this->assertSame(route('chat.show', $room, false), $data['url']);
        $this->assertStringContainsString('こんにちは、相談です。', $data['message']);
        $this->assertSame(26, strlen($received->first()->id), '通知 ID は ULID');
        $this->assertSame(1, $this->sentMailCount());
        $this->assertCount(0, $this->notificationsOf($student), '送信者本人には通知しない');
    }

    public function test_chat_message_does_not_notify_ineligible_members(): void
    {
        [$student, $coach, $certification] = $this->studentAndCoach();
        $room = $this->chatRoom($student, $coach, $certification);
        $student->update(['status' => 'graduated']);

        $this->actingAs($coach)->post(route('chat.storeMessage', $room), ['body' => '修了後のメッセージ'])->assertRedirect();

        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame(0, $this->sentMailCount());
    }

    public function test_qa_reply_notifies_thread_author_but_not_on_self_reply(): void
    {
        [$student, $coach, $certification] = $this->studentAndCoach();
        $thread = QaThread::factory()->create(['user_id' => $student->id, 'certification_id' => $certification->id]);

        $this->actingAs($coach)->post(route('qa-board.replies.store', $thread), ['body' => 'コーチからの回答です'])->assertRedirect();

        $received = $this->notificationsOf($student);
        $this->assertCount(1, $received);
        $this->assertSame('qa_reply_received', $received->first()->data['notification_type']);
        $this->assertStringStartsWith(route('qa-board.show', $thread, false).'#reply-', $received->first()->data['url']);
        $this->assertSame(1, $this->sentMailCount());

        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => '自己回答'])->assertRedirect();

        $this->assertDatabaseCount('notifications', 1);
        $this->assertCount(0, $this->notificationsOf($coach));
    }

    public function test_meeting_reservation_notifies_the_assigned_coach(): void
    {
        [$student, $coach, $certification] = $this->studentAndCoach();
        $student->update(['max_meetings' => 3]);
        $coach->update(['meeting_url' => 'https://meet.example.com/coach-room']);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '18:00:00')->create();
        $enrollment = Enrollment::factory()->for($student, 'user')->for($certification)->learning()->create();
        $scheduledAt = now()->startOfDay()->next(Carbon::MONDAY)->setTime(10, 0);

        $this->actingAs($student)->post(route('meetings.store', $enrollment), [
            'scheduled_at' => $scheduledAt->format('Y-m-d\TH:i:s'),
            'topic' => '学習計画の相談',
        ])->assertRedirect();

        $meeting = Meeting::query()->firstOrFail();
        $received = $this->notificationsOf($coach);
        $this->assertCount(1, $received);
        $this->assertSame('meeting_reserved', $received->first()->data['notification_type']);
        $this->assertSame(route('meetings.show', $meeting, false), $received->first()->data['url']);
        $this->assertCount(0, $this->notificationsOf($student));
        $this->assertSame(1, $this->sentMailCount());
    }

    public function test_meeting_cancel_notifies_the_counterpart_only(): void
    {
        [$student, $coach] = $this->studentAndCoach();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
        ]);

        $this->actingAs($student)->post(route('meetings.cancel', $meeting))->assertRedirect();

        $this->assertSame(MeetingStatus::Canceled, $meeting->fresh()->status);
        $this->assertCount(1, $this->notificationsOf($coach));
        $this->assertSame('meeting_canceled', $this->notificationsOf($coach)->first()->data['notification_type']);
        $this->assertCount(0, $this->notificationsOf($student));
        $this->assertSame(1, $this->sentMailCount());
    }

    public function test_coach_cancel_notifies_the_student(): void
    {
        [$student, $coach] = $this->studentAndCoach();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
        ]);

        $this->actingAs($coach)->post(route('meetings.cancel', $meeting))->assertRedirect();

        $this->assertCount(1, $this->notificationsOf($student));
        $this->assertCount(0, $this->notificationsOf($coach));
    }

    public function test_no_notification_when_the_business_operation_is_rejected(): void
    {
        [$student, $coach] = $this->studentAndCoach();
        $other = User::factory()->student()->inProgress()->create();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
        ]);

        $this->actingAs($other)->post(route('meetings.cancel', $meeting))->assertForbidden();

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_events_are_dispatched_for_meeting_flows(): void
    {
        Event::fake([MeetingCanceled::class]);
        [$student, $coach] = $this->studentAndCoach();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
        ]);

        $this->actingAs($student)->post(route('meetings.cancel', $meeting));

        Event::assertDispatched(MeetingCanceled::class, fn ($e) => $e->meeting->is($meeting));
    }
}
