<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        // Stripe からのサーバ間通知。ブラウザのセッションを持たないため CSRF は対象外で、署名検証が正当性を担保する
        'webhooks/stripe',
    ];
}
