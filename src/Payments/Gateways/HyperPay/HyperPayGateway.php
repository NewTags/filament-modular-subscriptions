<?php

namespace NewTags\FilamentModularSubscriptions\Payments\Gateways\HyperPay;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use NewTags\FilamentModularSubscriptions\Enums\PaymentMethod;
use NewTags\FilamentModularSubscriptions\Payments\Contracts\PaymentGateway;
use NewTags\FilamentModularSubscriptions\Payments\Data\ChargePayload;
use NewTags\FilamentModularSubscriptions\Payments\Data\ChargeResult;
use NewTags\FilamentModularSubscriptions\Payments\Data\CheckoutSession;
use NewTags\FilamentModularSubscriptions\Payments\Data\GatewayCredentials;
use NewTags\FilamentModularSubscriptions\Payments\Enums\GatewayPaymentStatus;
use NewTags\FilamentModularSubscriptions\Payments\Exceptions\GatewayRequestException;
use NewTags\FilamentModularSubscriptions\Payments\Support\CurrencyDecimals;

/**
 * HyperPay (OPPWA) COPYandPAY driver. A checkout is prepared server-side,
 * the payer fills the hosted widget on our own page, and the outcome is
 * confirmed only by re-fetching the payment with the access token.
 *
 * Credentials: secret key = access token, public key = entity id.
 * The charge id is `{checkoutId}|{merchantTransactionId}` so the transaction
 * report can still be asked once the checkout session stops answering.
 *
 * @see https://hyperpay.docs.oppwa.com/integrations/widget
 */
class HyperPayGateway implements PaymentGateway
{
    protected HyperPayClient $client;

    public function __construct(
        protected readonly GatewayCredentials $credentials,
    ) {
        $this->client = new HyperPayClient($credentials, $this->setting('base_url'));
    }

    public function name(): string
    {
        return 'hyperpay';
    }

    public function label(): string
    {
        return __('filament-modular-subscriptions::fms.payments.gateways.hyperpay');
    }

    public function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::HYPERPAY;
    }

    public function widgetScriptUrl(string $checkoutId): string
    {
        return $this->client->baseUrl() . '/v1/paymentWidgets.js?checkoutId=' . rawurlencode($checkoutId);
    }

    public function brands(): string
    {
        return (string) $this->setting('brands', 'MADA VISA MASTER');
    }

    public function createCharge(ChargePayload $payload): CheckoutSession
    {
        $merchantTransactionId = $this->merchantTransactionId($payload->reference);

        $response = $this->client->prepareCheckout($this->buildCheckoutParameters($payload, $merchantTransactionId));

        $checkoutId = (string) data_get($response, 'id', '');

        if ($checkoutId === '' || ! preg_match('/^000\.200\.100/', (string) data_get($response, 'result.code'))) {
            throw GatewayRequestException::missingCheckoutUrl($this->name());
        }

        return new CheckoutSession(
            chargeId: $checkoutId . '|' . $merchantTransactionId,
            checkoutUrl: route('fms.payments.hyperpay', array_filter([
                'checkout' => $payload->reference,
                'integrity' => data_get($response, 'integrity'),
            ])),
            status: GatewayPaymentStatus::PENDING,
            raw: $response,
        );
    }

    public function fetchCharge(string $chargeId): ChargeResult
    {
        [$checkoutId, $merchantTransactionId] = self::splitChargeId($chargeId);

        $payment = $this->client->checkoutPayment($checkoutId, $this->entityId());
        $code = (string) data_get($payment, 'result.code');

        if (HyperPayResultCode::needsTransactionReport($code) && filled($merchantTransactionId)) {
            $payment = $this->latestReportedPayment($merchantTransactionId) ?? $payment;
            $code = (string) data_get($payment, 'result.code');
        }

        return new ChargeResult(
            chargeId: $chargeId,
            status: $this->statusFor($payment, $code, $merchantTransactionId),
            amount: (float) data_get($payment, 'amount', 0),
            currencyCode: (string) data_get($payment, 'currency', ''),
            gatewayMessage: data_get($payment, 'result.description'),
            raw: $this->normalize($payment, $checkoutId),
        );
    }

    public function verifyWebhookSignature(array $payload, ?string $signature): bool
    {
        return false;
    }

    public function chargeIdFromWebhook(array $payload): ?string
    {
        return null;
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    public static function splitChargeId(string $chargeId): array
    {
        $parts = explode('|', $chargeId, 2);

        return [$parts[0], $parts[1] ?? null];
    }

    /**
     * @return array<string, scalar|null>
     */
    protected function buildCheckoutParameters(ChargePayload $payload, string $merchantTransactionId): array
    {
        [$givenName, $surname] = $this->splitName($payload->customer->name);
        $billing = $payload->customer->billing;

        $parameters = [
            'entityId' => $this->entityId(),
            'amount' => CurrencyDecimals::format($payload->amount, $payload->currencyCode),
            'currency' => strtoupper($payload->currencyCode),
            'paymentType' => $this->paymentType(),
            'merchantTransactionId' => $merchantTransactionId,
            'integrity' => 'true',
            'customer.email' => $payload->customer->email,
            'customer.givenName' => $givenName,
            'customer.surname' => $surname,
            'customer.mobile' => $payload->customer->hasPhone()
                ? '+' . $payload->customer->phoneCountryCode . $payload->customer->phoneNumber
                : null,
            'billing.street1' => Str::limit($billing?->street ?: (string) $this->setting('billing.street'), 97),
            'billing.city' => Str::limit($billing?->city ?: (string) $this->setting('billing.city'), 47),
            'billing.state' => Str::limit($billing?->state ?: (string) $this->setting('billing.state'), 47),
            'billing.country' => strtoupper($billing?->country ?: (string) $this->setting('billing.country', 'SA')),
            'billing.postcode' => $billing?->postcode ?: $this->setting('billing.postcode'),
        ];

        if (! $this->credentials->mode->isLive()) {
            $parameters['testMode'] = $this->setting('test_mode');
            $parameters['customParameters[3DS2_enrolled]'] = $this->setting('threeds_enrolled') ? 'true' : null;
        }

        return array_filter($parameters, fn ($value) => filled($value));
    }

    /**
     * A refused, throttled or foreign answer must never settle an invoice, so
     * a success code only counts when it is our debit for our reference.
     *
     * @param  array<string, mixed>  $payment
     */
    protected function statusFor(array $payment, string $code, ?string $merchantTransactionId): GatewayPaymentStatus
    {
        $status = HyperPayResultCode::status($code);

        if (! $status->isPaid()) {
            return $status;
        }

        $reference = data_get($payment, 'merchantTransactionId');
        $type = data_get($payment, 'paymentType');

        $isOtherReference = filled($reference) && $reference !== $merchantTransactionId;
        $isOtherType = filled($type) && $type !== $this->paymentType();

        if ($isOtherReference || $isOtherType) {
            Log::warning('fms.payments.hyperpay_unexpected_payment', [
                'payment_id' => data_get($payment, 'id'),
                'expected' => ['reference' => $merchantTransactionId, 'type' => $this->paymentType()],
                'received' => ['reference' => $reference, 'type' => $type],
            ]);

            return GatewayPaymentStatus::UNKNOWN;
        }

        return $status;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function latestReportedPayment(string $merchantTransactionId): ?array
    {
        $report = $this->client->queryByMerchantTransactionId($merchantTransactionId, $this->entityId());

        $payments = collect(data_get($report, 'payments', []))
            ->filter(fn ($payment) => is_array($payment) && data_get($payment, 'paymentType', $this->paymentType()) === $this->paymentType());

        return $payments->first(fn (array $payment) => HyperPayResultCode::isSuccessful((string) data_get($payment, 'result.code')))
            ?? $payments->sortByDesc(fn (array $payment) => (string) data_get($payment, 'timestamp'))->first();
    }

    /**
     * Shapes the answer like the other drivers so settlement keeps only safe,
     * reconciliation-relevant fields (masked card data, never the full PAN).
     *
     * @param  array<string, mixed>  $payment
     * @return array<string, mixed>
     */
    protected function normalize(array $payment, string $checkoutId): array
    {
        return [
            'id' => data_get($payment, 'id'),
            'status' => data_get($payment, 'result.code'),
            'amount' => data_get($payment, 'amount'),
            'currency' => data_get($payment, 'currency'),
            'reference' => data_get($payment, 'merchantTransactionId'),
            'response' => [
                'code' => data_get($payment, 'result.code'),
                'message' => data_get($payment, 'result.description'),
            ],
            'transaction' => [
                'checkout_id' => $checkoutId,
                'payment_type' => data_get($payment, 'paymentType'),
                'descriptor' => data_get($payment, 'descriptor'),
            ],
            'card' => [
                'brand' => data_get($payment, 'paymentBrand'),
                'first_six' => data_get($payment, 'card.bin'),
                'last_four' => data_get($payment, 'card.last4Digits'),
            ],
            'created' => data_get($payment, 'timestamp'),
        ];
    }

    /**
     * HyperPay's acquirers accept short alphanumeric references only.
     */
    protected function merchantTransactionId(string $reference): string
    {
        return substr(preg_replace('/[^A-Za-z0-9]/', '', $reference), 0, 20);
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), 2) ?: [];
        $givenName = $parts[0] ?? '';

        return [Str::limit($givenName, 47), Str::limit($parts[1] ?? $givenName, 47)];
    }

    protected function entityId(): string
    {
        return (string) $this->credentials->publicKey();
    }

    protected function paymentType(): string
    {
        return (string) $this->setting('payment_type', 'DB');
    }

    protected function setting(string $key, mixed $default = null): mixed
    {
        return config("filament-modular-subscriptions.payment_methods.hyperpay.{$key}", $default);
    }
}
