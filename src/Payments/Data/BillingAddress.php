<?php

namespace NewTags\FilamentModularSubscriptions\Payments\Data;

final readonly class BillingAddress
{
    public function __construct(
        public ?string $street = null,
        public ?string $city = null,
        public ?string $state = null,
        public ?string $country = null,
        public ?string $postcode = null,
    ) {}
}
