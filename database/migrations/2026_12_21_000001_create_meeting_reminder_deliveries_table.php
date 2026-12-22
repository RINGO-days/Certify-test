<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 面談リマインダーの送信済み記録。
 *
 * 「面談 × 受信者 × 配信タイミング × チャネル」の UNIQUE 制約が、コマンドの再実行・多重起動による
 * 二重配信を DB レベルで防ぐ。行があるのは送信に成功したものだけ。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_reminder_deliveries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('window', 20);
            $table->string('channel', 20);
            $table->timestamps();

            $table->unique(['meeting_id', 'user_id', 'window', 'channel'], 'meeting_reminder_deliveries_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_reminder_deliveries');
    }
};
