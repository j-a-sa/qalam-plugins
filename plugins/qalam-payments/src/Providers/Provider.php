<?php

namespace QalamPayments\Providers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use QalamPayments\Attempt;
use QalamPayments\Plugin;
use QalamPayments\Verified;
use QalamStore\Models\Order;

abstract class Provider
{
    public function __construct(protected Plugin $plugin) {}

    abstract public function id(): string;

    abstract public function name(): string;

    abstract public function configured(): bool;

    /** Creates the payment at the gateway and stores its id (and page address) on the attempt. */
    abstract public function create(Attempt $attempt, Order $order): void;

    /** Asks the gateway for the payment's real state. $hint holds untrusted values from the shopper's return. */
    abstract public function verify(Attempt $attempt, array $hint = []): Verified;

    /** Finds the attempt a webhook is about: ['remote_id' => ...] or ['uuid' => ..., 'hint' => [...]]. */
    public function locate(array $payload): ?array
    {
        return null;
    }

    /** HTML for gateways whose card form runs on the site's own page, or null to redirect to the attempt's url. */
    public function page(Attempt $attempt, Order $order): ?string
    {
        return null;
    }

    /** Payment choices that need their own checkout (HyperPay's mada and credit card accounts). */
    public function brands(): array
    {
        return [];
    }

    /** Whether the plugin can send a paid attempt's money back through the gateway's API. */
    public function refunds(): bool
    {
        return false;
    }

    /** Refunds the whole attempt; null when the gateway accepted it, else the reason it gave. */
    public function refund(Attempt $attempt): ?string
    {
        return 'unsupported';
    }

    /** Whether a subscription's first payment (with 3-D Secure) saves the card at the gateway for its renewals. */
    public function savesCards(): bool
    {
        return false;
    }

    /** Whether the plugin can charge a card the gateway saved, without the customer, through its API. */
    public function chargesSavedCards(): bool
    {
        return false;
    }

    /** Charges a saved card for the attempt (a merchant-initiated payment) and stores the gateway's payment id on it. */
    public function charge(Attempt $attempt, Order $order, array $card): void
    {
        throw new \QalamPayments\PaymentException('This gateway cannot charge saved cards');
    }

    /** Deletes a saved card at the gateway; true when the gateway confirmed it. */
    public function forget(array $card): bool
    {
        return false;
    }

    /** The smallest amount, in halalas, the gateway accepts. */
    public function minimum(): int
    {
        return 1;
    }

    /** Payment references of test-credential payments start with "TEST " so staff never ship them. */
    protected function reference(string $reference): string
    {
        return ($this->testing() ? 'TEST ' : '').$reference;
    }

    /** True while the gateway runs on test credentials, so the checkout can say so. */
    public function testing(): bool
    {
        return false;
    }

    /** Minutes an unused checkout can be offered again. */
    public function lifetime(): int
    {
        return 20;
    }

    protected function http(): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(20)->withUserAgent('Qalam-Payments');
    }

    protected static function minor(mixed $amount): int
    {
        return is_numeric($amount) ? (int) round(((float) $amount) * 100) : -1;
    }

    protected static function decimal(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }
}
