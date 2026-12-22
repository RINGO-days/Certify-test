<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * AI 相談の機能スイッチ(`config('ai-chat.enabled')`)が OFF のとき、関連ルートを 404 にする Middleware。
 * OFF の間は画面・ルートが存在しないものとして扱う(ウィジェット / サイドバーの導線は layout 側で同じ設定を見て消える)。
 */
final class EnsureAiChatEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('ai-chat.enabled')) {
            abort(404);
        }

        return $next($request);
    }
}
