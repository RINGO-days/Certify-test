<?php

declare(strict_types=1);

namespace App\UseCases\Profile;

use App\Enums\UserRole;
use App\Models\User;

/**
 * 本人のプロフィール(氏名 / 自己紹介、コーチは固定面談 URL)を更新するユースケース。
 *
 * 固定面談 URL を変えても、予約済み面談の `meeting_url_snapshot` は変更しない。
 */
final class UpdateAction
{
    /**
     * @param array{name: string, bio?: ?string, meeting_url?: string} $validated
     */
    public function __invoke(User $user, array $validated): User
    {
        $attributes = ['name' => $validated['name']];

        if (array_key_exists('bio', $validated)) {
            $attributes['bio'] = $validated['bio'];
        }

        if ($user->role === UserRole::Coach && array_key_exists('meeting_url', $validated)) {
            $attributes['meeting_url'] = $validated['meeting_url'];
        }

        $user->update($attributes);

        return $user;
    }
}
