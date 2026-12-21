<?php

declare(strict_types=1);

namespace App\Exceptions\Announcement;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * 配信対象となる受講生が 0 人のお知らせを配信しようとした際の例外(HTTP 422)。
 */
final class AnnouncementNoRecipientException extends UnprocessableEntityHttpException
{
    public function __construct()
    {
        parent::__construct('対象となる受講生がいません。');
    }

    /**
     * 共通の Handler は入力を保持しないため、作成フォームの内容を残して戻す。
     * JSON 経由は false を返してデフォルト挙動に任せる。
     */
    public function render(Request $request): RedirectResponse|false
    {
        if ($request->expectsJson()) {
            return false;
        }

        return redirect()->back()->withInput()->with('error', $this->getMessage());
    }
}
