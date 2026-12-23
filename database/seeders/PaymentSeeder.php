<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\MeetingPack;
use App\Models\MeetingQuotaTransaction;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * 開発用 追加面談の購入記録シーダー。
 *
 * **設計思想(状態網羅)**: 決済状態の異なる購入記録を投入し、状態ごとの履歴表示と
 * 「完了分のみ残数に反映される」ことを実機確認できるようにする。
 *
 * - student@certify-lms.test: 完了(5 回パック)/ 保留 / 失敗 を 1 件ずつ。完了分だけ MeetingQuotaTransaction(purchased) が付く
 * - student-noquota@certify-lms.test: 保留 + 失敗のみ(残数 0 のまま。購入しないと予約できない状態の確認用)
 * - デモ受講生(受講中): 1 人に完了(1 回パック)、もう 1 人に保留
 *
 * 保留・失敗は MeetingQuotaTransaction を作らない(残数に反映されない)。
 * 依存順序: UserSeeder → MeetingPackSeeder → MentoringSeeder(面談の消化)→ 本 Seeder。
 */
class PaymentSeeder extends Seeder
{
    public function run(): void
    {
        $packs = MeetingPack::query()->published()->ordered()->get();
        $one = $packs->firstWhere('meeting_count', 1);
        $five = $packs->firstWhere('meeting_count', 5);
        $ten = $packs->firstWhere('meeting_count', 10);

        if ($one === null || $five === null || $ten === null) {
            $this->command?->warn('PaymentSeeder: 公開中の面談パックが揃っていません。先に MeetingPackSeeder を実行してください。');

            return;
        }

        $student = User::query()->where('email', 'student@certify-lms.test')->first();
        $noQuota = User::query()->where('email', 'student-noquota@certify-lms.test')->first();

        if ($student !== null) {
            $this->seedPayment($student, $five, PaymentStatus::Succeeded, now()->subDays(12));
            $this->seedPayment($student, $ten, PaymentStatus::Pending, now()->subHours(2));
            $this->seedPayment($student, $one, PaymentStatus::Failed, now()->subDays(20), 'expired');
        }

        if ($noQuota !== null) {
            $this->seedPayment($noQuota, $five, PaymentStatus::Pending, now()->subMinutes(30));
            $this->seedPayment($noQuota, $one, PaymentStatus::Failed, now()->subDays(3), 'async_payment_failed');
        }

        $demoStudents = User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value)
            ->whereNotIn('email', ['student@certify-lms.test', 'student-noquota@certify-lms.test'])
            ->orderBy('created_at')
            ->limit(2)
            ->get();

        if (($first = $demoStudents->get(0)) !== null) {
            $this->seedPayment($first, $one, PaymentStatus::Succeeded, now()->subDays(5));
        }
        if (($second = $demoStudents->get(1)) !== null) {
            $this->seedPayment($second, $five, PaymentStatus::Pending, now()->subHour());
        }
    }

    private function seedPayment(User $user, MeetingPack $pack, PaymentStatus $status, \DateTimeInterface $at, ?string $failureReason = null): void
    {
        $payment = Payment::factory()->forPack($pack)->create([
            'user_id' => $user->id,
            'status' => $status,
            'failure_reason' => $status === PaymentStatus::Failed ? $failureReason : null,
            'stripe_payment_intent_id' => $status === PaymentStatus::Succeeded ? 'pi_seed_'.strtolower((string) Str::ulid()) : null,
            'paid_at' => $status === PaymentStatus::Succeeded ? $at : null,
            'failed_at' => $status === PaymentStatus::Failed ? $at : null,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        if ($status !== PaymentStatus::Succeeded) {
            return;
        }

        MeetingQuotaTransaction::create([
            'user_id' => $user->id,
            'type' => MeetingQuotaTransactionType::Purchased,
            'amount' => $payment->quantity,
            'related_payment_id' => $payment->id,
            'note' => '追加面談パックの購入（'.$pack->name.'）',
            'occurred_at' => $at,
        ]);
    }
}
