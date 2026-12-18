<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\User;

/**
 * 質問掲示板テスト共通のデータ作成ヘルパー(受講中ユーザー / 公開状態別の資格 / コーチ担当割当)。
 */
trait QaBoardTestHelpers
{
    protected function makeStudent(): User
    {
        return User::factory()->student()->inProgress()->create();
    }

    protected function makeCoach(): User
    {
        return User::factory()->coach()->inProgress()->create();
    }

    protected function makeAdmin(): User
    {
        return User::factory()->admin()->inProgress()->create();
    }

    protected function makePublishedCertification(string $name = '基本情報技術者試験'): Certification
    {
        return Certification::factory()->published()->create(['name' => $name]);
    }

    protected function makeDraftCertification(string $name = '準備中の資格'): Certification
    {
        return Certification::factory()->draft()->create(['name' => $name]);
    }

    protected function assignCoach(User $coach, Certification $certification): void
    {
        CertificationCoachAssignment::factory()->create([
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
        ]);
    }
}
