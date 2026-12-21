<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

/**
 * ログインユーザー本人のパスワードを変更する Controller。全ロール共通。
 *
 * 入力検証と更新は Fortify の契約(実装は `App\Actions\Fortify\UpdateUserPassword`)に委譲する。
 * 検証エラーは `updatePassword` エラーバッグに入る。
 */
class PasswordController extends Controller
{
    public function update(Request $request, UpdatesUserPasswords $updater): RedirectResponse
    {
        $updater->update($request->user(), $request->all());

        return redirect()
            ->route('settings.profile.edit', ['tab' => 'password'])
            ->with('success', 'パスワードを変更しました。');
    }
}
