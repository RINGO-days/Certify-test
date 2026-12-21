<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AnnouncementTargetType;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * お知らせの配信対象タイプから、受信する受講生を解決する単一の定義元。
 *
 * - どのタイプでも、対象は利用状態が「受講中」の受講生のみ
 * - 資格指定: 指定資格の受講登録が学習中または修了(学習中止と削除済みの受講登録は除く)
 * - 最後に通知基盤の受信対象判定(`NotificationRecipientService`)を通し、配信件数と実際の送信先を一致させる
 */
final class AnnouncementRecipientService
{
    public function __construct(private readonly NotificationRecipientService $eligibility) {}

    /**
     * @return Collection<int, User>
     */
    public function resolve(AnnouncementTargetType $type, ?string $certificationId = null, ?string $userId = null): Collection
    {
        $query = $this->studentsInProgress();

        match ($type) {
            AnnouncementTargetType::AllStudents => null,
            AnnouncementTargetType::Certification => $query->whereHas(
                'enrollments',
                fn (Builder $enrollments) => $enrollments
                    ->where('certification_id', $certificationId)
                    ->whereIn('status', [EnrollmentStatus::Learning->value, EnrollmentStatus::Passed->value]),
            ),
            AnnouncementTargetType::User => $query->whereKey($userId),
        };

        return $this->eligibility->filter($query->get());
    }

    /**
     * 利用状態が「受講中」の受講生。配信フォームの対象受講生の選択肢にも使う。
     *
     * @return Builder<User>
     */
    public function studentsInProgress(): Builder
    {
        return User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value);
    }
}
