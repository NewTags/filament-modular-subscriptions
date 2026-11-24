<?php

namespace NewTags\FilamentModularSubscriptions\Payments\Gateways\HyperPay;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use NewTags\FilamentModularSubscriptions\Payments\Data\GatewayCredentials;
use NewTags\FilamentModularSubscriptions\Payments\Exceptions\GatewayRequestException;

/**
 * Thin HTTP wrapper around the HyperPay (OPPWA) REST API. Requests are
 * form-encoded and authenticated with the access token. Declined or unpaid
 * outcomes come back as HTTP 400 with a `result.code`, so those are returned
 * for the driver to classify; only transport and auth failures throw.
 *
 * @see https://hyperpay.docs.oppwa.com/reference/parameters
 */
class HyperPayClient
{
    public const TEST_BASE_URL = 'https://eu-test.oppwa.com';

    public const LIVE_BASE_URL = 'https://eu-prod.oppwa.com';

    public function __construct(
        protected readonly GatewayCredentials $credentials,
        protected readonly ?string $baseUrl = null,
    ) {}

    public function baseUrl(): string
    {
        return rtrim($this->baseUrl ?: ($this->credentials->mode->isLive() ? self::LIVE_BASE_URL : self::TEST_BASE_URL), '/');
    }

    /**
     * @param  array<string, scalar|null>  $parameters
     * @return array<string, mixed>
     */
    public function prepareCheckout(array $parameters): array
    {
        return $this->send(fn (PendingRequest $request) => $request->post('/v1/checkouts', $parameters));
    }

    /**
     * @return array<string, mixed>
     */
    public function checkoutPayment(string $checkoutId, string $entityId): array
    {
        return $this->send(fn (PendingRequest $request) => $request->get(
            '/v1/checkouts/' . rawurlencode($checkoutId) . '/payment',
            ['entityId' => $entityId],
        ));
    }

    /**
     * Transaction report lookup by our own reference, for when the checkout
     * session can no longer answer (already queried once, or expired).
     *
     * @return array<string, mixed>
     */
    public function queryByMerchantTransactionId(string $merchantTransactionId, string $entityId): array
    {
        return $this->send(fn (PendingRequest $request) => $request->get('/v1/query', [
            'entityId' => $entityId,
            'merchantTransactionId' => $merchantTransactionId,
        ]));
    }

    /**
     * @param  callable(PendingRequest): Response  $callback
     * @return array<string, mixed>
     */
    protected function send(callable $callback): array
    {
        $response = $callback($this->request());

        if ($response->successful() || $this->isClassifiableDecline($response)) {
            return (array) $response->json();
        }

        throw GatewayRequestException::fromResponse('hyperpay', $response);
    }

    protected function isClassifiableDecline(Response $response): bool
    {
        return $response->clientError()
            && ! in_array($response->status(), [401, 403], true)
            && filled(data_get($response->json(), 'result.code'));
    }

    protected function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())
            ->withToken((string) $this->credentials->secretKey())
            ->acceptJson()
            ->asForm()
            ->timeout((int) config('filament-modular-subscriptions.payments.http_timeout', 15))
            ->retry(2, 250, fn (\Throwable $exception) => $exception instanceof ConnectionException, throw: false);
    }
}
