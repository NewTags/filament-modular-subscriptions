<?php

namespace NewTags\FilamentModularSubscriptions\Payments\Gateways\HyperPay;

use NewTags\FilamentModularSubscriptions\Payments\Enums\GatewayPaymentStatus;

/**
 * Maps OPPWA result codes onto the gateway-agnostic status, using the
 * groups HyperPay documents for classifying a transaction outcome.
 *
 * @see https://hyperpay.docs.oppwa.com/reference/resultCodes
 */
final class HyperPayResultCode
{
    public const SUCCESS = '/^(000\.000\.|000\.100\.1|000\.[36]|000\.400\.[1][12]0|000\.500\.)/';

    public const SUCCESS_NEEDS_REVIEW = '/^(000\.400\.0[^3]|000\.400\.100)/';

    public const PENDING = '/^(000\.200)/';

    public const PENDING_ASYNC = '/^(800\.400\.5|100\.400\.500)/';

    /**
     * Communication errors: the acquirer outcome is unknown and money may have moved.
     */
    public const UNCERTAIN = '/^(900\.[1234]00|000\.400\.030)/';

    /**
     * Our own request was refused (rate limit), which says nothing about the payment.
     */
    public const THROTTLED = ['800.120.100'];

    public const CHECKOUT_NOT_PAID = ['200.300.404'];

    public const CANCELLED = ['100.396.101', '100.396.102'];

    public const EXPIRED = ['100.396.103', '100.396.104', '100.396.106'];

    public static function status(?string $code): GatewayPaymentStatus
    {
        $code = trim((string) $code);

        return match (true) {
            $code === '', in_array($code, self::THROTTLED, true) => GatewayPaymentStatus::UNKNOWN,
            self::isSuccessful($code) => GatewayPaymentStatus::PAID,
            preg_match(self::PENDING, $code) === 1,
            preg_match(self::PENDING_ASYNC, $code) === 1,
            preg_match(self::UNCERTAIN, $code) === 1,
            in_array($code, self::CHECKOUT_NOT_PAID, true) => GatewayPaymentStatus::PENDING,
            in_array($code, self::CANCELLED, true) => GatewayPaymentStatus::CANCELLED,
            in_array($code, self::EXPIRED, true) => GatewayPaymentStatus::EXPIRED,
            default => GatewayPaymentStatus::FAILED,
        };
    }

    public static function isSuccessful(string $code): bool
    {
        return preg_match(self::SUCCESS, $code) === 1
            || preg_match(self::SUCCESS_NEEDS_REVIEW, $code) === 1;
    }

    /**
     * The checkout session cannot say what happened (already queried, expired,
     * or the acquirer timed out), so the transaction report must be asked.
     */
    public static function needsTransactionReport(?string $code): bool
    {
        return in_array((string) $code, self::CHECKOUT_NOT_PAID, true)
            || preg_match(self::UNCERTAIN, (string) $code) === 1;
    }
}
