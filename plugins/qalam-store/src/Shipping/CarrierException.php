<?php

namespace QalamStore\Shipping;

use RuntimeException;

/**
 * A carrier refused a request or answered with something unusable; the message is safe to show staff.
 * $uncertain: the carrier could not be reached, timed out or gave no clear answer, so it may have acted.
 */
final class CarrierException extends RuntimeException
{
    public bool $uncertain = false;

    public static function from(string $carrier, string $message, bool $uncertain = false): self
    {
        $message = trim((string) preg_replace('/\s+/u', ' ', strip_tags($message)));
        $exception = new self(mb_substr($carrier.': '.($message !== '' ? $message : __('qalam-store::shipping.error_unknown')), 0, 400));
        $exception->uncertain = $uncertain;

        return $exception;
    }
}
