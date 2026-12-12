<?php

namespace QalamPayments\Providers;

use QalamPayments\Attempt;
use QalamPayments\PaymentException;
use QalamPayments\Verified;
use QalamStore\Models\Order;

/**
 * Geidea Checkout v2: the site creates a payment session, Geidea's checkout opens on the site's page,
 * and the order Geidea creates is read back by its id and must carry this attempt's reference.
 */
class Geidea extends Provider
{
    public const REGIONS = [
        'ksa' => ['api' => 'https://api.ksamerchant.geidea.net', 'script' => 'https://www.ksamerchant.geidea.net/hpp/geideaCheckout.min.js'],
        'uae' => ['api' => 'https://api.geidea.ae', 'script' => 'https://payments.geidea.ae/hpp/geideaCheckout.min.js'],
        'egypt' => ['api' => 'https://api.merchant.geidea.net', 'script' => 'https://www.merchant.geidea.net/hpp/geideaCheckout.min.js'],
    ];

    private const GUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    public function id(): string
    {
        return 'geidea';
    }

    public function name(): string
    {
        return __('qalam-payments::messages.geidea');
    }

    public function configured(): bool
    {
        return $this->publicKey() !== '' && filled($this->plugin->secret('geidea_api_password'));
    }

    public function lifetime(): int
    {
        return 12;
    }

    public function create(Attempt $attempt, Order $order): void
    {
        $amount = self::decimal($attempt->amount);
        $timestamp = now()->format('Y/m/d H:i:s');
        $response = $this->client()->post($this->region()['api'].'/payment-intent/api/v2/direct/session', [
            'amount' => (float) $amount,
            'currency' => $attempt->currency,
            'timestamp' => $timestamp,
            'merchantReferenceId' => $attempt->uuid,
            'signature' => self::signature($this->publicKey(), $amount, $attempt->currency, $attempt->uuid, $timestamp, (string) $this->plugin->secret('geidea_api_password')),
            'callbackUrl' => route('qalam-payments.webhook', ['gateway' => 'geidea']),
            'returnUrl' => $attempt->returnUrl(),
            'language' => app()->getLocale() === 'ar' ? 'ar' : 'en',
        ]);
        $id = (string) $response->json('session.id', '');

        if (! $response->successful() || (string) $response->json('responseCode') !== '000' || ! preg_match(self::GUID, $id)) {
            throw new PaymentException('Geidea refused the session ('.(string) $response->json('responseCode', 'HTTP '.$response->status()).')');
        }

        $attempt->update(['remote_id' => $id]);
    }

    public static function signature(string $publicKey, string $amount, string $currency, string $reference, string $timestamp, string $password): string
    {
        return base64_encode(hash_hmac('sha256', $publicKey.$amount.$currency.$reference.$timestamp, $password, true));
    }

    public function page(Attempt $attempt, Order $order): ?string
    {
        return view('qalam-payments::geidea', [
            'script' => $this->region()['script'],
            'session' => (string) $attempt->remote_id,
            'action' => $attempt->returnUrl(),
            'order' => $order,
            'amount' => \App\Core\Business\Currency::format($attempt->amount),
        ])->render();
    }

    public function verify(Attempt $attempt, array $hint = []): Verified
    {
        $hinted = is_string($hint['order'] ?? null) && preg_match(self::GUID, $hint['order']) ? $hint['order'] : null;
        $orderId = (string) ($hinted ?? $attempt->payment_id ?? '');

        if (! preg_match(self::GUID, $orderId)) {
            return Verified::pending();
        }

        $response = $this->client()->get($this->region()['api'].'/pgw/api/v1/direct/order/'.$orderId);

        if (! $response->successful() || (string) $response->json('order.orderId') === '') {
            return Verified::pending();
        }

        if (strtolower((string) $response->json('order.merchantReferenceId')) !== strtolower($attempt->uuid)) {
            return Verified::failed();
        }

        $status = strtolower((string) $response->json('order.status', ''));
        $detailed = strtolower((string) $response->json('order.detailedStatus', ''));

        return new Verified(
            match (true) {
                $status === 'success' || in_array($detailed, ['paid', 'captured'], true) => 'paid',
                in_array($status, ['initiated', 'inprogress', 'pending'], true) => 'pending',
                default => 'failed',
            },
            self::minor($response->json('order.amount')),
            (string) $response->json('order.currency', ''),
            $this->reference('geidea:'.$orderId),
            $orderId,
        );
    }

    public function locate(array $payload): ?array
    {
        $reference = $payload['order']['merchantReferenceId'] ?? null;
        $orderId = $payload['order']['orderId'] ?? null;

        return is_string($reference) && preg_match(self::GUID, $reference) ? ['uuid' => $reference, 'hint' => ['order' => is_string($orderId) ? $orderId : '']] : null;
    }

    private function publicKey(): string
    {
        return trim((string) $this->plugin->setting('geidea_public_key', ''));
    }

    private function region(): array
    {
        return self::REGIONS[(string) $this->plugin->setting('geidea_region', 'ksa')] ?? self::REGIONS['ksa'];
    }

    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http()->withBasicAuth($this->publicKey(), (string) $this->plugin->secret('geidea_api_password'));
    }
}
