<?php

declare(strict_types=1);

namespace App\UseCases\MeetingPack;

use App\Models\MeetingPack;
use Illuminate\Database\Eloquent\Collection;

/**
 * 受講生の購入画面に並べる、公開中の面談パックを表示順で返すユースケース。
 */
final class PurchasableIndexAction
{
    /**
     * @return Collection<int, MeetingPack>
     */
    public function __invoke(): Collection
    {
        return MeetingPack::query()->published()->ordered()->get();
    }
}
