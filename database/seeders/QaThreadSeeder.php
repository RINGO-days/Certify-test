<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * 開発用 質問掲示板シーダー。
 *
 * 公開済の資格ごとに、未解決 / 解決済・回答 0 件 / 数件・作成日時を散らしたスレッドを投入する
 * (絞り込み・新着順・ページネーション・削除条件(回答が付いたら削除不可)を実機で確認するため)。
 * 一部のスレッドは固定受講生(student@certify-lms.test)の投稿にし、自分のスレッドだけに編集 / 削除 / 解決の
 * 操作が出ることを確認できるようにする。回答者は資格の担当コーチと他の受講生を混在させる。
 *
 * 依存順序: `UserSeeder` → `CertificationSeeder`(担当コーチ割当含む)→ 本 Seeder。
 */
final class QaThreadSeeder extends Seeder
{
    private const FIXED_STUDENT_EMAIL = 'student@certify-lms.test';

    /**
     * 1 資格あたりのスレッド定義。
     * title は資格名を埋め込み、replies は回答数、days_ago は作成からの経過日数。
     *
     * @var array<int, array{title: string, body: string, resolved: bool, replies: int, days_ago: int, fixed_student: bool}>
     */
    private const TEMPLATES = [
        [
            'title' => '%s の学習の進め方で迷っています',
            'body' => "教材を読み始めたばかりですが、どの順番で進めると効率的でしょうか。\n過去問は教材をひと通り終えてからのほうがよいですか？",
            'resolved' => false,
            'replies' => 0,
            'days_ago' => 1,
            'fixed_student' => true,
        ],
        [
            'title' => '%s の頻出分野と対策を教えてください',
            'body' => '試験まであと 2 か月です。得点源にすべき分野と、優先度の低い分野の目安があれば知りたいです。',
            'resolved' => false,
            'replies' => 2,
            'days_ago' => 3,
            'fixed_student' => false,
        ],
        [
            'title' => '%s の模擬試験で点数が伸びません',
            'body' => "模擬試験を 3 回受けましたが、毎回同じ分野で間違えます。\n復習のやり方を見直したいので、アドバイスをお願いします。",
            'resolved' => true,
            'replies' => 3,
            'days_ago' => 7,
            'fixed_student' => true,
        ],
        [
            'title' => '%s の用語の違いがうまく整理できません',
            'body' => '似た用語が多くて混同してしまいます。覚え方のコツや、比較表のようなものがあれば教えてください。',
            'resolved' => true,
            'replies' => 1,
            'days_ago' => 14,
            'fixed_student' => false,
        ],
        [
            'title' => '%s の勉強時間はどれくらい確保すべきですか',
            'body' => '平日は 1 時間ほどしか取れません。この時間で合格を目指すのは現実的でしょうか。',
            'resolved' => false,
            'replies' => 4,
            'days_ago' => 30,
            'fixed_student' => true,
        ],
    ];

    /**
     * @var array<int, string>
     */
    private const REPLY_BODIES = [
        '私も同じところでつまずきました。まず教材の該当 Section を読み直してから、演習問題で確認すると整理しやすいです。',
        '過去の傾向を見ると、その分野は毎回出題されています。苦手分野ドリルを繰り返すのがおすすめです。',
        '用語は表にまとめて、違いを一言で書き出すと覚えやすくなります。',
        'ありがとうございます、参考になりました。もう少し自分でも試してみます。',
        '平日は短時間でも毎日続けることが大切です。週末にまとめて模擬試験を解くとよいと思います。',
    ];

    public function run(): void
    {
        $certifications = Certification::query()->published()->with('coaches')->orderBy('name')->get();

        $students = User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value)
            ->orderBy('email')
            ->get();

        $fixedStudent = $students->firstWhere('email', self::FIXED_STUDENT_EMAIL);

        if ($certifications->isEmpty() || $students->isEmpty() || $fixedStudent === null) {
            $this->command?->warn('QaThreadSeeder: 公開済の資格または受講生(student@certify-lms.test)が存在しません。先に UserSeeder / CertificationSeeder を実行してください。');

            return;
        }

        $otherStudents = $students->where('id', '!=', $fixedStudent->id)->values();

        foreach ($certifications as $certification) {
            foreach (self::TEMPLATES as $index => $template) {
                $author = $template['fixed_student'] || $otherStudents->isEmpty()
                    ? $fixedStudent
                    : $otherStudents[$index % $otherStudents->count()];

                $this->createThread($certification, $author, $template, $otherStudents);
            }
        }
    }

    /**
     * @param array{title: string, body: string, resolved: bool, replies: int, days_ago: int, fixed_student: bool} $template
     * @param Collection<int, User> $otherStudents
     */
    private function createThread(Certification $certification, User $author, array $template, Collection $otherStudents): void
    {
        $createdAt = now()->subDays($template['days_ago'])->subMinutes(random_int(0, 600));

        $thread = new QaThread([
            'user_id' => $author->id,
            'certification_id' => $certification->id,
            'title' => sprintf($template['title'], $certification->name),
            'body' => $template['body'],
            'status' => QaThreadStatus::Unresolved,
        ]);
        $thread->created_at = $createdAt;
        $thread->updated_at = $createdAt;
        $thread->save();

        $repliers = $this->repliers($certification, $author, $otherStudents);
        $lastReplyAt = $createdAt;

        for ($i = 0; $i < $template['replies']; $i++) {
            $lastReplyAt = $lastReplyAt->copy()->addHours(random_int(1, 12));

            $reply = new QaReply([
                'qa_thread_id' => $thread->id,
                'user_id' => $repliers[$i % $repliers->count()]->id,
                'body' => self::REPLY_BODIES[$i % count(self::REPLY_BODIES)],
            ]);
            $reply->created_at = $lastReplyAt;
            $reply->updated_at = $lastReplyAt;
            $reply->save();
        }

        // 最終アクティビティ(updated_at)を過去日時で固定するため、保存時の自動更新を止める
        $thread->timestamps = false;
        $thread->updated_at = $lastReplyAt;
        if ($template['resolved']) {
            $thread->status = QaThreadStatus::Resolved;
            $thread->resolved_at = $lastReplyAt->copy()->addHour();
        }
        $thread->save();
    }

    /**
     * 回答者の候補: 当該資格の担当コーチを先頭に、投稿者以外の受講生を続ける(コーチ回答と受講生回答を混在させる)。
     *
     * @param Collection<int, User> $otherStudents
     *
     * @return Collection<int, User>
     */
    private function repliers(Certification $certification, User $author, Collection $otherStudents): Collection
    {
        $candidates = $certification->coaches->values()
            ->concat($otherStudents->where('id', '!=', $author->id)->values());

        return $candidates->isEmpty() ? collect([$author]) : $candidates->values();
    }
}
