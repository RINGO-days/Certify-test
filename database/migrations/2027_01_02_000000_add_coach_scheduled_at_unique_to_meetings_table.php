<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * meetings に (coach_id, scheduled_at) の UNIQUE を追加し、同一コーチ × 同一時刻の二重予約を DB レベルで禁止する。
 *
 * 面談予約(MeetingController::store)は「空きコーチを探す → INSERT」の check-then-act で、
 * 2 つのトランザクションが同時に空き確認を通過すると同じコーチへ 2 件 INSERT できてしまう。
 * create_meetings_table の docblock は UNIQUE を前提にしていたが定義が無かったため、ここで補う。
 * store() は本制約の違反(UniqueConstraintViolationException)を MeetingNoAvailableCoachException(409)へ変換する。
 *
 * 制約は status を問わず効く(canceled の面談も同コーチ・同時刻の枠を占有し続ける)。
 *
 * 既に同一コーチ・同一時刻の重複行がある DB では本マイグレーションは失敗する。
 * 重複行は業務判断(どちらを残すか・面談回数の返却)が要るため、自動削除はせず手で解消してから実行する。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->unique(['coach_id', 'scheduled_at'], 'meetings_coach_id_scheduled_at_unique');
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropUnique('meetings_coach_id_scheduled_at_unique');
        });
    }
};
