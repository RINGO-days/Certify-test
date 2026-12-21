<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * 開発用シードユーザー。
 *
 * **設計思想（Seeder 業界標準: 状態網羅 + 固定アカウント）**:
 *
 * 1. **固定アカウント**(deterministic email + password='password'): 動作確認・スクショ撮影で安定して参照できる「決まったユーザー」。
 *    - admin@certify-lms.test (admin)
 *    - coach@certify-lms.test / coach2@certify-lms.test (coach、複数指導者シナリオ)
 *    - student@certify-lms.test (student、in_progress、Plan は PlanSeeder で紐づけ)
 *    - student-noquota@certify-lms.test (student、in_progress、面談残数 0 = 予約拒否の確認用。Plan / 消化は依存 Seeder で紐づけ)
 *    - graduated@certify-lms.test (student、graduated、修了後も設定画面を使えることの確認用)
 *    アイコン画像は student / coach のみ設定し、他は未設定(イニシャル表示の確認用)。
 *
 * 2. **状態網羅 demo データ**(Factory 生成): admin / coach 視点で「一覧画面に各 status が並ぶ」「フィルタが効く」を担保する。
 *    - student × invited × 2 (招待中、Plan 未確定)
 *    - student × in_progress × 8 (受講中、PlanSeeder で異なる Plan / 期間進捗に紐づけ)
 *    - student × graduated × 3 (卒業、修了証 DL のみ可、プラン機能ロック)
 *    - student × withdrawn × 2 (退会、soft delete)
 *
 * Plan / Enrollment 等への紐づけは依存 Seeder(PlanSeeder / EnrollmentSeeder 等) で行う。
 * 本 Seeder は **User + UserStatus** の網羅性のみ担保する(単一責任)。
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $this->createFixedAccounts();
        $this->createDemoStudents();
        $this->attachAvatars();
    }

    /**
     * 固定アカウント(deterministic email + password='password')。
     * 動作確認や PR のスクリーンショットで安定して参照される。
     */
    private function createFixedAccounts(): void
    {
        $defaultPassword = Hash::make('password');
        $now = now();

        User::factory()
            ->admin()
            ->state([
                'name' => '管理者',
                'email' => 'admin@certify-lms.test',
                'password' => $defaultPassword,
                'status' => UserStatus::InProgress->value,
                'profile_setup_completed' => true,
                'email_verified_at' => $now,
            ])
            ->create();

        User::factory()
            ->coach()
            ->state([
                'name' => 'コーチ太郎',
                'email' => 'coach@certify-lms.test',
                'password' => $defaultPassword,
                'status' => UserStatus::InProgress->value,
                'bio' => '5 年以上のコーチング経験。基本情報・応用情報を中心に指導。',
                'profile_setup_completed' => true,
                'email_verified_at' => $now,
                'meeting_url' => 'https://meet.google.com/coach-taro-room',
            ])
            ->create();

        User::factory()
            ->coach()
            ->state([
                'name' => 'コーチ花子',
                'email' => 'coach2@certify-lms.test',
                'password' => $defaultPassword,
                'status' => UserStatus::InProgress->value,
                'bio' => 'PMP・AWS 系を中心にビジネスサイドの資格を指導。',
                'profile_setup_completed' => true,
                'email_verified_at' => $now,
                'meeting_url' => 'https://meet.google.com/coach-hanako-room',
            ])
            ->create();

        User::factory()
            ->student()
            ->state([
                'name' => '受講生花子',
                'email' => 'student@certify-lms.test',
                'password' => $defaultPassword,
                'status' => UserStatus::InProgress->value,
                'bio' => '基本情報を 3 ヶ月で合格目標。',
                'profile_setup_completed' => true,
                'email_verified_at' => $now,
            ])
            ->create();

        // 面談残数 0 の受講生(残数 0 での予約拒否を実機確認するためのアカウント)。
        // Plan 紐づけ・受講登録・面談回数の消化は PlanSeeder / EnrollmentSeeder / MentoringSeeder が行う。
        User::factory()
            ->student()
            ->state([
                'name' => '受講生(面談残数なし)',
                'email' => 'student-noquota@certify-lms.test',
                'password' => $defaultPassword,
                'status' => UserStatus::InProgress->value,
                'bio' => '面談回数を使い切った状態の受講生。',
                'profile_setup_completed' => true,
                'email_verified_at' => $now,
            ])
            ->create();

        // 修了済の受講生(プラン機能ロック中でも設定画面を使えることを確認するアカウント)。
        // Plan 紐づけは PlanSeeder が plan_expires_at を起点に行う。
        User::factory()
            ->student()
            ->graduated()
            ->state([
                'name' => '修了生次郎',
                'email' => 'graduated@certify-lms.test',
                'password' => $defaultPassword,
                'bio' => '基本情報を取得して修了しました。',
                'profile_setup_completed' => true,
                'email_verified_at' => $now,
                'plan_expires_at' => $now->copy()->subDays(14),
            ])
            ->create();
    }

    /**
     * 一部の固定アカウントにアイコン画像を設定し、設定済 / 未設定のユーザーを混在させる。
     * ファイル名を固定しているため、再 seed しても画像は増えない。
     */
    private function attachAvatars(): void
    {
        $avatars = [
            'student@certify-lms.test' => ['file' => 'seed-student.png', 'color' => [37, 99, 235]],
            'coach@certify-lms.test' => ['file' => 'seed-coach.png', 'color' => [5, 150, 105]],
        ];

        $disk = Storage::disk('public');

        foreach ($avatars as $email => $avatar) {
            $path = "avatars/{$avatar['file']}";
            $disk->put($path, $this->drawAvatar(...$avatar['color']));
            User::query()->where('email', $email)->update(['avatar_url' => $disk->url($path)]);
        }
    }

    /**
     * 単色背景に人型を描いた PNG のバイナリを返す(画像ファイルをリポジトリに持たないため)。
     */
    private function drawAvatar(int $red, int $green, int $blue): string
    {
        $image = imagecreatetruecolor(256, 256);
        imagefill($image, 0, 0, imagecolorallocate($image, $red, $green, $blue));

        $white = imagecolorallocate($image, 255, 255, 255);
        imagefilledellipse($image, 128, 100, 100, 100, $white);
        imagefilledellipse($image, 128, 256, 180, 180, $white);

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * 状態網羅 demo データ(Factory 生成、ランダムな name / email)。
     * 一覧画面のフィルタ・並び順・各 status のバッジ表示を実機確認するために投入する。
     */
    private function createDemoStudents(): void
    {
        // 招待中(invited): 招待発行されたがまだオンボーディング未完了。Plan 未確定、name / password NULL。
        User::factory()
            ->student()
            ->invited()
            ->count(2)
            ->create();

        // 受講中(in_progress): プラン進行中。Plan / 期限の多様化は PlanSeeder で実施。
        // ここでは name + email_verified だけ確定。
        User::factory()
            ->student()
            ->inProgress()
            ->count(8)
            ->create();

        // 卒業(graduated): 期限満了で自動卒業 or 修了証受領済み。プラン機能はロック、ログインのみ可。
        User::factory()
            ->student()
            ->graduated()
            ->count(3)
            ->create([
                'plan_expires_at' => now()->subDays(fake()->numberBetween(1, 90)),
            ]);

        // 退会(withdrawn): 手動退会 or 招待期限切れで cascade 退会。SoftDelete 適用。
        User::factory()
            ->student()
            ->withdrawn()
            ->count(2)
            ->create([
                'deleted_at' => now()->subDays(fake()->numberBetween(1, 60)),
                'email' => fn () => 'withdrawn_'.now()->timestamp.'_'.fake()->unique()->randomNumber(5).'@certify-lms.test',
            ]);
    }
}
