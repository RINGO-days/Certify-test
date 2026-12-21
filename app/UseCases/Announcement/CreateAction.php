<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Enums\CertificationStatus;
use App\Models\Certification;
use App\Models\User;
use App\Services\AnnouncementRecipientService;
use Illuminate\Database\Eloquent\Collection;

/**
 * 新規配信フォームの選択肢(下書き以外の資格 / 受講中の受講生)を取得するユースケース。
 */
final class CreateAction
{
    public function __construct(private readonly AnnouncementRecipientService $recipients) {}

    /**
     * @return array{certifications: Collection<int, Certification>, students: Collection<int, User>}
     */
    public function __invoke(): array
    {
        return [
            'certifications' => Certification::query()
                ->where('status', '!=', CertificationStatus::Draft->value)
                ->orderBy('name')
                ->get(['id', 'name']),
            'students' => $this->recipients->studentsInProgress()
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
        ];
    }
}
