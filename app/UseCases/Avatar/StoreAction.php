<?php

declare(strict_types=1);

namespace App\UseCases\Avatar;

use App\Exceptions\Profile\AvatarStorageException;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * アイコン画像のアップロードユースケース。
 *
 * public disk の `avatars/` に保存して `users.avatar_url` を差し替え、古いファイルを削除する。
 * DB 更新に失敗した場合は保存した新ファイルを削除して orphan ファイルを残さない。
 */
final class StoreAction
{
    /**
     * @throws AvatarStorageException
     */
    public function __invoke(User $user, UploadedFile $file): User
    {
        $disk = Storage::disk('public');

        // ファイル名と拡張子はクライアント申告値を使わず、内容から生成する
        $path = $disk->putFile('avatars', $file);

        if ($path === false) {
            throw new AvatarStorageException;
        }

        $oldPath = $user->avatarPath();

        try {
            $user->update(['avatar_url' => $disk->url($path)]);
        } catch (\Throwable $e) {
            $disk->delete($path);
            throw $e;
        }

        if ($oldPath !== null) {
            $disk->delete($oldPath);
        }

        return $user;
    }
}
