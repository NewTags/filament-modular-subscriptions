<?php

namespace NewTags\FilamentModularSubscriptions\Http\Controllers;

use Illuminate\Http\Request;
use NewTags\FilamentModularSubscriptions\Enums\PaymentCheckoutStatus;
use NewTags\FilamentModularSubscriptions\Models\PaymentCheckout;
use NewTags\FilamentModularSubscriptions\Payments\Gateways\HyperPay\HyperPayGateway;
use NewTags\FilamentModularSubscriptions\Payments\PaymentGatewayManager;

/**
 * Hosts the HyperPay COPYandPAY widget for a prepared checkout. The widget
 * posts the card to HyperPay and sends the payer back to the callback, which
 * settles from the API like every other gateway.
 */
class HyperPayCheckoutController
{
    public function __construct(
        protected PaymentGatewayManager $manager,
    ) {}

    public function __invoke(Request $request, PaymentCheckout $checkout)
    {
        abort_unless($checkout->gateway === 'hyperpay' && filled($checkout->charge_id), 404);

        if ($checkout->isProcessed() || filled($checkout->gateway_response) || $checkout->status !== PaymentCheckoutStatus::INITIATED || $checkout->expires_at?->isPast()) {
            return redirect()->route('fms.payments.callback', ['checkout' => $checkout->uuid]);
        }

        /** @var HyperPayGateway $gateway */
        $gateway = $this->manager->gateway('hyperpay');
        [$checkoutId] = HyperPayGateway::splitChargeId($checkout->charge_id);
        $integrity = (string) $request->query('integrity', '');
        $logo = config('filament-modular-subscriptions.checkout_logo');

        return response()->view('filament-modular-subscriptions::pages.hyperpay-checkout', [
            'checkout' => $checkout,
            'logoUrl' => filled($logo) ? asset($logo) : null,
            'logoAlt' => config('app.name'),
            'scriptUrl' => $gateway->widgetScriptUrl($checkoutId),
            'integrity' => preg_match('/^sha(256|384|512)-[A-Za-z0-9+\/=]+$/', $integrity) ? $integrity : null,
            'brands' => $gateway->brands(),
            'resultUrl' => route('fms.payments.callback', ['checkout' => $checkout->uuid]),
        ]);
    }
}
