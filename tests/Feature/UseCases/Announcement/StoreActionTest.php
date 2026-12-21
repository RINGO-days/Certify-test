<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Announcement;

use App\Exceptions\Announcement\AnnouncementNoRecipientException;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use App\UseCases\Announcement\StoreAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class StoreActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param array<string, mixed> $overrides
     */
    private function dispatchAnnouncement(array $overrides = []): Announcement
    {
        return app(StoreAction::class)(
            User::factory()->admin()->inProgress()->create(),
            array_merge(['title' => 'お知らせ', 'body' => '本文です', 'target_type' => 'all_students'], $overrides),
        );
    }

    /**
     * @return array<int, Email>
     */
    private function sentMails(): array
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())
            ->map(fn ($message) => $message->getOriginalMessage())
            ->all();
    }

    /**
     * @param array<int, User> $users
     */
    private function assertDeliveredOnlyTo(array $users, Announcement $announcement): void
    {
        $expectedIds = collect($users)->pluck('id')->all();
        $this->assertEqualsCanonicalizing($expectedIds, \DB::table('notifications')->pluck('notifiable_id')->all());
        $this->assertEqualsCanonicalizing(
            collect($users)->pluck('email')->all(),
            collect($this->sentMails())->map(fn (Email $mail) => $mail->getTo()[0]->getAddress())->all(),
        );
        $this->assertSame(count($users), $announcement->dispatched_count);
    }

    public function test_all_students_reaches_only_in_progress_students(): void
    {
        $students = User::factory()->student()->inProgress()->count(2)->create()->all();
        User::factory()->student()->invited()->create();
        User::factory()->student()->graduated()->create();
        User::factory()->student()->withdrawn()->create();
        User::factory()->student()->inProgress()->create()->delete();
        User::factory()->coach()->inProgress()->create();

        $announcement = $this->dispatchAnnouncement();

        $this->assertDeliveredOnlyTo($students, $announcement);
    }

    public function test_certification_target_reaches_learning_and_passed_enrollments_only(): void
    {
        $certification = Certification::factory()->published()->create();
        $enroll = fn (User $user, string $state, ?Certification $to = null): Enrollment => Enrollment::factory()
            ->for($user)
            ->for($to ?? $certification)
            ->{$state}()
            ->create();
        $student = fn (): User => User::factory()->student()->inProgress()->create();

        $learning = $student();
        $enroll($learning, 'learning');
        $passed = $student();
        $enroll($passed, 'passed');
        $enroll($student(), 'failed');
        $enroll($student(), 'learning')->delete();
        $enroll($student(), 'learning', Certification::factory()->published()->create());
        $enroll(User::factory()->student()->graduated()->create(), 'passed');

        $announcement = $this->dispatchAnnouncement([
            'target_type' => 'certification',
            'target_certification_id' => $certification->id,
        ]);

        $this->assertDeliveredOnlyTo([$learning, $passed], $announcement);
        $this->assertSame($certification->id, $announcement->target_certification_id);
    }

    public function test_user_target_reaches_only_the_selected_student(): void
    {
        $target = User::factory()->student()->inProgress()->create();
        User::factory()->student()->inProgress()->create();

        $announcement = $this->dispatchAnnouncement(['target_type' => 'user', 'target_user_id' => $target->id]);

        $this->assertDeliveredOnlyTo([$target], $announcement);
        $this->assertSame($target->id, $announcement->target_user_id);
    }

    public function test_no_recipient_throws_and_records_nothing(): void
    {
        try {
            $this->dispatchAnnouncement();
            $this->fail('例外が送出されていません。');
        } catch (AnnouncementNoRecipientException) {
        }

        $this->assertDatabaseCount('announcements', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertCount(0, $this->sentMails());
    }

    public function test_notification_data_links_to_its_own_detail_page(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $body = "1 行目\n".str_repeat('長', 100);

        $this->dispatchAnnouncement(['title' => '重要なお知らせ', 'body' => $body]);

        $notification = $student->notifications()->sole();
        $this->assertSame('admin_announcement', $notification->data['notification_type']);
        $this->assertSame('重要なお知らせ', $notification->data['title']);
        $this->assertSame($body, $notification->data['body']);
        $this->assertStringStartsWith('1 行目 長', $notification->data['message']);
        $this->assertLessThan(mb_strlen($body), mb_strlen($notification->data['message']));
        $this->assertSame(route('notifications.show', $notification->id, false), $notification->data['url']);
    }

    public function test_mail_contains_full_body_as_plain_text_with_newlines(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $body = "1 行目 **強調ではない**\n\n    <b>タグ</b> & 記号\n".str_repeat('長', 100).'末尾';

        $this->dispatchAnnouncement(['body' => $body]);

        $mail = $this->sentMails()[0];
        $url = url(route('notifications.show', $student->notifications()->sole()->id, false));
        $this->assertSame('【Certify LMS】お知らせ', $mail->getSubject());
        $this->assertStringContainsString($body, str_replace("\r\n", "\n", $mail->getTextBody()));
        $this->assertStringContainsString($url, $mail->getTextBody());
        $this->assertStringContainsString(e($body), $mail->getHtmlBody());
        $this->assertStringNotContainsString('<b>タグ</b>', $mail->getHtmlBody());
        $this->assertStringContainsString($url, $mail->getHtmlBody());
    }

    public function test_mail_failure_for_one_student_does_not_stop_the_others(): void
    {
        $failing = User::factory()->student()->inProgress()->create();
        User::factory()->student()->inProgress()->count(2)->create();
        Event::listen(MessageSending::class, function (MessageSending $event) use ($failing): void {
            if ($event->message->getTo()[0]->getAddress() === $failing->email) {
                throw new \RuntimeException('smtp down');
            }
        });
        Log::spy();

        $announcement = $this->dispatchAnnouncement();

        $this->assertSame(3, $announcement->dispatched_count);
        $this->assertDatabaseCount('notifications', 3);
        $this->assertCount(2, $this->sentMails());
        Log::shouldHaveReceived('error')->once();
    }
}
