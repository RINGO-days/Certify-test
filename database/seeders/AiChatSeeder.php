<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AiChatMessageRole;
use App\Enums\AiChatMessageStatus;
use App\Enums\EnrollmentStatus;
use App\Models\AiChatConversation;
use App\Models\AiChatMessage;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

/**
 * 開発用 AI 相談(Gemini)シーダー。固定受講生(student@certify-lms.test)に複数の会話を投入する。
 *
 * - 教材(Section)から始めた会話 2 件 / 教材によらない会話 2 件(文脈の資格あり・なし)
 * - AI 応答がエラー状態の会話を含める(429 / 503。エラー表示と「同じ内容の再送」を確認するため)
 * - last_message_at を「今日 / 過去 7 日 / 過去 30 日」に散らし、履歴サイドバーのグルーピングを確認できるようにする
 *
 * 依存順序: `EnrollmentSeeder` → `ContentSeeder`(教材)→ 本 Seeder。
 */
final class AiChatSeeder extends Seeder
{
    private const FIXED_STUDENT_EMAIL = 'student@certify-lms.test';

    public function run(): void
    {
        $student = User::query()->where('email', self::FIXED_STUDENT_EMAIL)->first();

        if ($student === null) {
            $this->command?->warn('AiChatSeeder: 固定受講生が存在しません。先に UserSeeder を実行してください。');

            return;
        }

        $enrollment = Enrollment::query()
            ->where('user_id', $student->id)
            ->where('status', EnrollmentStatus::Learning->value)
            ->first();

        $sections = Section::query()
            ->published()
            ->whereHas('chapter.part', fn ($q) => $q->whereIn(
                'certification_id',
                Enrollment::query()->where('user_id', $student->id)->select('certification_id'),
            ))
            ->with('chapter.part')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(2)
            ->get();

        // 教材から始めた会話(1 件目は正常、2 件目は AI 応答がエラー)
        foreach ($sections->values() as $index => $section) {
            $sectionEnrollment = Enrollment::query()
                ->where('user_id', $student->id)
                ->where('certification_id', $section->chapter->part->certification_id)
                ->first();

            $conversation = $this->conversation($student, $sectionEnrollment, $section, $section->title, $index === 0 ? now()->subHour() : now()->subDays(2));

            if ($index === 0) {
                $this->exchange($conversation, 'このセクションの要点を 3 行でまとめて', "1. 基数の考え方を押さえる\n2. 2 進数と 16 進数は相互に変換できる\n3. 試験では変換問題が頻出", $conversation->last_message_at->subMinutes(3));
                $this->exchange($conversation, '2 進数から 16 進数への変換のコツは?', "**4 ビットずつ区切る**と簡単です。\n\n- `1011 0110` → `B6`\n- 区切れない場合は先頭を 0 で埋めます", $conversation->last_message_at);
            } else {
                $this->exchange($conversation, 'この概念を中学生でもわかるように説明して', "身近な例で説明します。\n\nたとえば…", $conversation->last_message_at->subMinute());
                $this->failedExchange($conversation, 'もう少し具体例を増やして', 'HTTP 503: Service Unavailable', $conversation->last_message_at);
            }
        }

        // 教材によらない会話(資格の文脈あり)
        $general = $this->conversation($student, $enrollment, null, '学習計画の立て方', now()->subDays(10));
        $this->exchange($general, '試験まで 2 か月で、毎日 1 時間しか勉強できません。どう進めればいい?', "### 提案\n\n1. 最初の 2 週間で教材を一周\n2. 次の 4 週間は演習問題中心\n3. 最後の 2 週間は模試で弱点を潰す", $general->last_message_at);

        // 教材によらない会話(文脈なし・リクエスト制限でエラー)
        $noContext = $this->conversation($student, null, null, '勉強のモチベーション', now()->subDays(20));
        $this->failedExchange($noContext, 'やる気が出ないときはどうすればいい?', 'HTTP 429: Resource has been exhausted', $noContext->last_message_at);
    }

    private function conversation(User $student, ?Enrollment $enrollment, ?Section $section, string $title, CarbonInterface $lastMessageAt): AiChatConversation
    {
        $conversation = new AiChatConversation([
            'user_id' => $student->id,
            'enrollment_id' => $enrollment?->id,
            'section_id' => $section?->id,
            'title' => $title,
            'last_message_at' => $lastMessageAt,
        ]);
        $conversation->created_at = $lastMessageAt->copy()->subMinutes(5);
        $conversation->save();

        return $conversation;
    }

    private function exchange(AiChatConversation $conversation, string $question, string $answer, CarbonInterface $at): void
    {
        $this->message($conversation, AiChatMessageRole::User, AiChatMessageStatus::Completed, $question, $at->copy()->subSeconds(20));

        $reply = $this->message($conversation, AiChatMessageRole::Assistant, AiChatMessageStatus::Completed, $answer, $at);
        $reply->forceFill([
            'model' => 'gemini-2.5-flash',
            'input_tokens' => 180,
            'output_tokens' => 120,
            'response_time_ms' => 2300,
        ])->save();
    }

    private function failedExchange(AiChatConversation $conversation, string $question, string $detail, CarbonInterface $at): void
    {
        $this->message($conversation, AiChatMessageRole::User, AiChatMessageStatus::Completed, $question, $at->copy()->subSeconds(20));

        $failed = $this->message($conversation, AiChatMessageRole::Assistant, AiChatMessageStatus::Error, '', $at);
        $failed->forceFill([
            'error_detail' => $detail,
            'model' => 'gemini-2.5-flash',
            'response_time_ms' => 1200,
        ])->save();
    }

    private function message(AiChatConversation $conversation, AiChatMessageRole $role, AiChatMessageStatus $status, string $content, CarbonInterface $at): AiChatMessage
    {
        $message = new AiChatMessage([
            'conversation_id' => $conversation->id,
            'role' => $role,
            'status' => $status,
            'content' => $content,
        ]);
        $message->created_at = $at;
        $message->updated_at = $at;
        $message->save();

        return $message;
    }
}
