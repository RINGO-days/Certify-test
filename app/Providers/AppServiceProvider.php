<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Contracts\StripeCheckoutClient;
use App\Services\Stripe\StripeApiCheckoutClient;
use App\View\Composers\EnrollmentSwitcherComposer;
use App\View\Composers\NotificationBadgeComposer;
use App\View\Composers\SectionPageMetaComposer;
use App\View\Composers\SidebarBadgeComposer;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // 追加面談購入の外部決済（Stripe Checkout）。テストでは差し替えて Stripe に接続しない
        $this->app->bind(StripeCheckoutClient::class, StripeApiCheckoutClient::class);
    }

    public function boot(): void
    {
        View::composer('layouts._partials.sidebar-*', SidebarBadgeComposer::class);
        View::composer('layouts._partials.topbar', NotificationBadgeComposer::class);
        View::composer('components.enrollment-switcher', EnrollmentSwitcherComposer::class);
        View::composer('learning.sections.show', SectionPageMetaComposer::class);
    }
}
