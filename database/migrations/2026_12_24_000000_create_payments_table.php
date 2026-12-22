<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->restrictOnDelete();
            // パックが物理削除（下書き / アーカイブのみ可能）されても購入記録は監査のため残す
            $table->foreignUlid('meeting_pack_id')->nullable()->constrained('meeting_packs')->nullOnDelete();
            // pending / succeeded / failed / refunded。succeeded になった購入だけが残数に反映される
            $table->string('status', 20)->index();
            // 購入時点の控え（円 / 回数）。後からマスタを変更しても過去の購入を監査できるよう、マスタを参照せず値を保存する
            $table->unsignedInteger('amount');
            $table->unsignedInteger('quantity');
            $table->string('currency', 3)->default('jpy');
            // Stripe Checkout Session の ID。Webhook はこの ID で購入を特定する（NULL は複数可）
            $table->string('stripe_checkout_session_id')->nullable()->unique();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::table('meeting_quota_transactions', function (Blueprint $table) {
            // 1 つの決済が残数に加算されるのは 1 回だけ（NULL は複数可）。Webhook の重複 / 同時受信に対する最後の砦
            $table->unique('related_payment_id', 'meeting_quota_transactions_related_payment_id_unique');
            $table->foreign('related_payment_id')->references('id')->on('payments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('meeting_quota_transactions', function (Blueprint $table) {
            $table->dropForeign(['related_payment_id']);
            $table->dropUnique('meeting_quota_transactions_related_payment_id_unique');
        });

        Schema::dropIfExists('payments');
    }
};
