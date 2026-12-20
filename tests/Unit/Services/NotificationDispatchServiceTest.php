<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\ChatMessage;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\Chat\ChatMessageReceivedNotification;
use App\Services\NotificationDispatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class NotificationDispatchServiceTest extends TestCase
{
    use RefreshDatabase;

    private function notification(): ChatMessageReceivedNotification
    {
        return new ChatMessageReceivedNotification(ChatMessage::factory()->create());
    }

    public function test_each_recipient_gets_a_distinct_ulid_notification(): void
    {
        $a = User::factory()->student()->inProgress()->create();
        $b = User::factory()->coach()->inProgress()->create();

        app(NotificationDispatchService::class)->send([$a, $b], $this->notification());

        $ids = DatabaseNotification::query()->pluck('id');
        $this->assertCount(2, $ids->unique());
        $ids->each(fn (string $id) => $this->assertSame(26, strlen($id)));
    }

    public function test_ineligible_recipients_get_neither_database_nor_mail(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $graduated = User::factory()->student()->graduated()->create();

        app(NotificationDispatchService::class)->send([$admin, $graduated], $this->notification());

        $this->assertDatabaseCount('notifications', 0);
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
    }

    public function test_is_sent_only_after_commit_and_not_when_rolled_back(): void
    {
        $user = User::factory()->coach()->inProgress()->create();
        $service = app(NotificationDispatchService::class);
        $notification = $this->notification();

        try {
            DB::transaction(function () use ($service, $user, $notification): void {
                $service->send([$user], $notification);
                $this->assertDatabaseCount('notifications', 0); // コミット前は送らない
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertDatabaseCount('notifications', 0);

        DB::transaction(fn () => $service->send([$user], $notification));
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_mail_failure_is_logged_and_keeps_the_in_app_notification(): void
    {
        $user = User::factory()->coach()->inProgress()->create();
        Log::spy();
        $failingMail = new class extends AppNotification
        {
            public function payload(): array
            {
                return ['notification_type' => 'chat_message_received', 'title' => 't', 'message' => 'm', 'url' => '/x'];
            }

            public function toMail(object $notifiable): MailMessage
            {
                throw new \RuntimeException('smtp down');
            }
        };

        app(NotificationDispatchService::class)->send([$user], $failingMail);

        $this->assertDatabaseCount('notifications', 1);
        Log::shouldHaveReceived('error')->once();
    }
}
