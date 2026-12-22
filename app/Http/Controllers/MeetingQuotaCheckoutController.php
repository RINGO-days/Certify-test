<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\MeetingQuota\CheckoutShowRequest;
use App\Http\Requests\MeetingQuota\CheckoutStoreRequest;
use App\UseCases\MeetingPack\PurchasableIndexAction;
use App\UseCases\Payment\CreateCheckoutSessionAction;
use App\UseCases\Payment\ShowAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 追加面談パックの購入 Controller（受講生・学習中のみ）。
 * パック選択 → Stripe の外部決済画面へ遷移 → 完了画面、の流れ。残数の加算は Webhook（StripeWebhookController）でのみ行う。
 */
class MeetingQuotaCheckoutController extends Controller
{
    public function select(CheckoutShowRequest $request, PurchasableIndexAction $action): View
    {
        return view('meeting-quota.checkout-select', ['plans' => $action()]);
    }

    public function create(CheckoutStoreRequest $request, CreateCheckoutSessionAction $action): RedirectResponse
    {
        $url = $action($request->user(), $request->meetingPack());

        return redirect()->away($url, 303);
    }

    public function success(CheckoutShowRequest $request, ShowAction $action): View
    {
        return view('meeting-quota.success', [
            'payment' => $action($request->user(), $request->validated('session_id')),
        ]);
    }
}
