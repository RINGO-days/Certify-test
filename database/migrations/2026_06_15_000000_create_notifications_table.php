<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * アプリ内通知(Laravel 標準の database 通知)。
 *
 * 主キーはプロジェクト規約に合わせて ULID(標準の UUID ではない)。採番は NotificationDispatchService が
 * 通知送信前に `$notification->id` へ ULID を入れることで行う(Laravel は id が空のときだけ UUID を採番する)。
 * 通知先は users のみなので notifiable は ULID の morph とし、一覧(自分宛・新しい順・未読絞り込み)用の複合 index を持つ。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('type');
            $table->ulidMorphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'read_at', 'created_at'], 'notifications_notifiable_read_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
