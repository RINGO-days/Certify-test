<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * コーチ本人の Google アカウント連携情報(OAuth トークン)。1 コーチにつき 1 件。
 *
 * 連携済み = 行が存在すること。解除すると行ごと削除する。
 * トークンは平文で保存する(暗号化は本チケットのスコープ外。本番運用では暗号化を推奨 / README 参照)。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_credentials', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('calendar_id', 255);
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->dateTime('expires_at');
            $table->text('scopes')->nullable();
            $table->dateTime('connected_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_credentials');
    }
};
