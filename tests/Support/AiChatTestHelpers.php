<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AiChatConversation;
use App\Models\Certification;
use App\Models\Chapter;
use App\Models\Enrollment;
use App\Models\Part;
use App\Models\Section;
use App\Models\User;

/**
 * AI 相談テスト共通のデータ作成ヘルパー(学習中の受講生 / 受講登録 + 公開済み教材 / 会話)。
 */
trait AiChatTestHelpers
{
    protected function makeStudent(): User
    {
        return User::factory()->student()->inProgress()->create();
    }

    /**
     * 受講生を資格に学習中で登録し、その資格の公開済み Section を返す。
     *
     * @return array{0: Enrollment, 1: Section}
     */
    protected function enrollWithSection(User $student, string $certificationName = '基本情報技術者試験', string $sectionTitle = '2 進数と 16 進数'): array
    {
        $certification = Certification::factory()->published()->create(['name' => $certificationName]);
        $enrollment = Enrollment::factory()->learning()->create([
            'user_id' => $student->id,
            'certification_id' => $certification->id,
        ]);

        $part = Part::factory()->published()->forCertification($certification)->create();
        $chapter = Chapter::factory()->published()->forPart($part)->create();
        $section = Section::factory()->published()->forChapter($chapter)->create(['title' => $sectionTitle]);

        return [$enrollment, $section];
    }

    protected function makeConversation(User $student, array $attributes = []): AiChatConversation
    {
        return AiChatConversation::factory()->forUser($student)->create($attributes);
    }
}
