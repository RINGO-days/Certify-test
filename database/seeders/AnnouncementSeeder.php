<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AnnouncementTargetType;
use App\Enums\CertificationStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Announcement;
use App\Models\User;
use App\Notifications\Announcement\AdminAnnouncementNotification;
use App\Services\AnnouncementRecipientService;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * 開発用 管理者お知らせシーダー。
 *
 * 配信対象の 3 種類を 1 件ずつ投入し、受信対象の受講生全員分のアプリ内通知も作る(配信件数と通知件数を一致させる)。
 * 固定の受講生(student@certify-lms.test)が 3 件とも受信する。メールは送らない。
 *
 * 依存順序: `UserSeeder` → … → `EnrollmentSeeder` → … → `NotificationSeeder` → 本 Seeder。
 */
final class AnnouncementSeeder extends Seeder
{
    public function run(AnnouncementRecipientService $recipients): void
    {
        $admin = User::query()->where('email', 'admin@certify-lms.test')->first();
        $student = User::query()->where('email', 'student@certify-lms.test')->first();

        if ($admin === null || $student === null) {
            return;
        }

        $certificationId = $student->enrollments()
            ->whereIn('status', [EnrollmentStatus::Learning->value, EnrollmentStatus::Passed->value])
            ->whereHas('certification', fn ($query) => $query->where('status', '!=', CertificationStatus::Draft->value))
            ->oldest()
            ->value('certification_id');

        $definitions = [
            [
                'title' => 'システムメンテナンスのお知らせ',
                'body' => "いつも Certify LMS をご利用いただきありがとうございます。\n下記の日程でシステムメンテナンスを実施します。\n\n日時: 毎月第 1 月曜日 2:00 〜 4:00\n\nメンテナンス中はログインできません。学習の予定にご注意ください。",
                'target_type' => AnnouncementTargetType::AllStudents,
                'days_ago' => 10,
            ],
            [
                'title' => '試験の出題範囲と教材の更新について',
                'body' => "受講中の資格の出題範囲が一部変更されます。\n教材を順次更新しますので、学習の際は最新の内容をご確認ください。",
                'target_type' => AnnouncementTargetType::Certification,
                'target_certification_id' => $certificationId,
                'days_ago' => 5,
            ],
            [
                'title' => '学習状況のフォローについて',
                'body' => "学習お疲れさまです。\n進め方で困っていることがあれば、担当コーチとの面談やチャットをご利用ください。",
                'target_type' => AnnouncementTargetType::User,
                'target_user_id' => $student->id,
                'days_ago' => 1,
            ],
        ];

        foreach ($definitions as $definition) {
            $targets = $recipients->resolve(
                $definition['target_type'],
                $definition['target_certification_id'] ?? null,
                $definition['target_user_id'] ?? null,
            );

            if ($targets->isEmpty()) {
                continue;
            }

            $dispatchedAt = now()->subDays($definition['days_ago']);

            $announcement = Announcement::query()->create([
                'title' => $definition['title'],
                'body' => $definition['body'],
                'target_type' => $definition['target_type'],
                'target_certification_id' => $definition['target_certification_id'] ?? null,
                'target_user_id' => $definition['target_user_id'] ?? null,
                'created_by_user_id' => $admin->id,
                'dispatched_count' => $targets->count(),
                'dispatched_at' => $dispatchedAt,
            ]);

            foreach ($targets as $user) {
                $notification = new AdminAnnouncementNotification($announcement);
                $notification->id = strtolower((string) Str::ulid());

                DatabaseNotification::query()->create([
                    'id' => $notification->id,
                    'type' => AdminAnnouncementNotification::class,
                    'notifiable_type' => $user->getMorphClass(),
                    'notifiable_id' => $user->getKey(),
                    'data' => $notification->payload(),
                    'read_at' => null,
                    'created_at' => $dispatchedAt,
                    'updated_at' => $dispatchedAt,
                ]);
            }
        }
    }
}
