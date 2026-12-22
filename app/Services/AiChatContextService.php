<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Models\AiChatConversation;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\User;

/**
 * AI 相談の文脈(閲覧中の教材 / 受講中の資格)を解決し、AI へ渡すシステムプロンプトを組み立てる Service。
 *
 * 付与する文脈は会話の作り方で決まる:
 * - 教材から始めた会話: その Section(見出し・概要・本文の冒頭)+ その資格
 * - 教材によらない会話: 受講中の資格(デフォルト受講登録)
 * - どちらも無ければ文脈なし(全般相談)
 */
final class AiChatContextService
{
    /**
     * 受講生がその Section の資格を受講中(学習中 / 修了)ならその受講登録を返す。受講していなければ null。
     */
    public function enrollmentForSection(User $user, Section $section): ?Enrollment
    {
        $section->loadMissing('chapter.part');
        $certificationId = $section->chapter?->part?->certification_id;

        if ($certificationId === null) {
            return null;
        }

        return Enrollment::query()
            ->where('user_id', $user->id)
            ->where('certification_id', $certificationId)
            ->whereIn('status', $this->activeStatuses())
            ->first();
    }

    /**
     * 教材によらない会話の文脈となる受講登録(デフォルト受講登録が学習中 / 修了のときのみ)。
     */
    public function defaultEnrollment(User $user): ?Enrollment
    {
        $enrollment = $user->defaultEnrollment;

        return $enrollment !== null && in_array($enrollment->status, $this->activeStatuses(), true)
            ? $enrollment
            : null;
    }

    public function systemPrompt(AiChatConversation $conversation): string
    {
        $conversation->loadMissing('section.chapter.part.certification', 'enrollment.certification');

        $prompt = (string) config('ai-chat.system_prompt');
        $lines = [];

        $certification = $conversation->enrollment?->certification
            ?? $conversation->section?->chapter?->part?->certification;
        if ($certification !== null) {
            $lines[] = '受講生が目指している資格: '.$certification->name;
        }

        $section = $conversation->section;
        if ($section !== null) {
            $lines[] = '受講生が読んでいる教材(Section): '.$section->title;
            if ((string) $section->description !== '') {
                $lines[] = '教材の概要: '.$section->description;
            }
            $body = mb_substr((string) $section->body, 0, (int) config('ai-chat.context_section_body_limit'));
            if ($body !== '') {
                $lines[] = "教材の本文(冒頭):\n".$body;
            }
        }

        if ($lines === []) {
            return $prompt;
        }

        return $prompt."\n\n# 受講生の文脈\n".implode("\n", $lines);
    }

    /**
     * @return array<int, EnrollmentStatus>
     */
    private function activeStatuses(): array
    {
        return [EnrollmentStatus::Learning, EnrollmentStatus::Passed];
    }
}
