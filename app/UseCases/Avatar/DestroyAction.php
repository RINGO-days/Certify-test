<?php

declare(strict_types=1);

namespace App\UseCases\Avatar;

use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * アイコン画像の削除ユースケース。未設定の場合は何もしない。
 */
final class DestroyAction
{
    public function __invoke(User $user): User
    {
        $oldPath = $user->avatarPath();

        $user->update(['avatar_url' => null]);

        if ($oldPath !== null) {
            Storage::disk('public')->delete($oldPath);
        }

        return $user;
    }
}
