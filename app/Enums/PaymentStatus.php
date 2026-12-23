<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * 追加面談パックの決済状態。成功（Succeeded）になった購入だけが残面談回数に反映される。
 *
 * Refunded は、管理者が Stripe ダッシュボードから手動で返金した購入を表す。返金の通知を受けた自動反映は
 * スコープ外のため、このチケットの処理では Refunded へ遷移しない（提供済みの管理画面が表示に使う）。
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => '決済待ち',
            self::Succeeded => '決済完了',
            self::Failed => '決済失敗',
            self::Refunded => '返金済み',
        };
    }
}
