<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateRequest;
use App\UseCases\Profile\UpdateAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ログインユーザー本人の設定画面(`/settings/profile`)を扱う Controller。全ロール共通。
 *
 * 対象は常にログインユーザー自身で、URL にユーザー ID を持たないため他人の情報は操作できない。
 * タブ(プロフィール / パスワード)の切り替えは Blade 側が `?tab=` で行う。
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('settings.profile', ['user' => $request->user()]);
    }

    public function update(UpdateRequest $request, UpdateAction $action): RedirectResponse
    {
        ($action)($request->user(), $request->validated());

        return redirect()
            ->route('settings.profile.edit')
            ->with('success', 'プロフィールを更新しました。');
    }
}
