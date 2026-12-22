<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\GoogleCredential;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Google カレンダー連携のデモデータシーダー。
 *
 * 連携済コーチと未連携コーチの両方を用意し、予約画面での空き枠反映・連携状態の表示・連携解除を確認できる状態にする。
 *
 * - coach@certify-lms.test : 連携済(ダミートークン)
 * - coach2@certify-lms.test: 未連携
 *
 * トークンはダミーのため、`GOOGLE_CALENDAR_DRIVER=google`(実 Google)では通信に失敗し、従来の空き判定にフォールバックする。
 * `GOOGLE_CALENDAR_DRIVER=fake`(.env.example の既定)では、毎日 20:00〜21:00 が埋まっているコーチとして動作する。
 *
 * 依存: UserSeeder の後(MentoringSeeder と同じ位置で実行する)。
 */
final class GoogleCalendarSeeder extends Seeder
{
    public function run(): void
    {
        $coach = User::query()->where('email', 'coach@certify-lms.test')->first();
        if ($coach === null) {
            return;
        }

        GoogleCredential::query()->updateOrCreate(
            ['user_id' => $coach->id],
            [
                'calendar_id' => $coach->email,
                'access_token' => 'dummy-access-token',
                'refresh_token' => 'dummy-refresh-token',
                'expires_at' => now()->addYear(),
                'scopes' => 'https://www.googleapis.com/auth/calendar.events',
                'connected_at' => now()->subDays(3),
            ],
        );
    }
}
