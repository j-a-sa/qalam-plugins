<?php

namespace QalamPayments;

/**
 * What the gateway itself reports for a payment, read with the site's own credentials. $card holds the
 * gateway's own ids of a card it saved for later charges (a token, never card details), or nothing.
 */
final class Verified
{
    public function __construct(
        public readonly string $status,
        public readonly int $amount = 0,
        public readonly string $currency = '',
        public readonly string $reference = '',
        public readonly ?string $paymentId = null,
        public readonly array $card = [],
    ) {}

    public static function pending(): self
    {
        return new self('pending');
    }

    public static function failed(): self
    {
        return new self('failed');
    }
}
