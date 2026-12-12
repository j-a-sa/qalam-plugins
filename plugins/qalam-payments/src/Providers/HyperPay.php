<?php

namespace QalamPayments\Providers;

use QalamPayments\Attempt;
use QalamPayments\PaymentException;
use QalamPayments\Verified;
use QalamStore\Models\Order;

/**
 * HyperPay COPYandPAY. HyperPay gives mada its own entity, so the shopper first picks mada or a
 * credit card, then the card form loads on the site's page and returns to the return address.
 */
class HyperPay extends Provider
{
    public const TEST = 'https://eu-test.oppwa.com';

    public const LIVE = 'https://eu-prod.oppwa.com';

    private const PAID = '/^(000\.000\.|000\.100\.1|000\.[36]|000\.400\.[1][12]0|000\.500\.)/';

    private const TEST_ONLY = '/^(000\.100\.1|000\.500\.)/';

    private const PENDING = '/^(000\.200|800\.400\.5|100\.400\.500|000\.400\.0[^3]|000\.400\.100|200\.300\.404)/';

    public function id(): string
    {
        return 'hyperpay';
    }

    public function name(): string
    {
        return __('qalam-payments::messages.hyperpay');
    }

    public function configured(): bool
    {
        return filled($this->plugin->secret('hyperpay_token')) && $this->brands() !== [];
    }

    public function brands(): array
    {
        return array_filter([
            'mada' => self::entity((string) $this->plugin->setting('hyperpay_entity_mada', '')),
            'card' => self::entity((string) $this->plugin->setting('hyperpay_entity_card', '')),
        ]);
    }

    public function lifetime(): int
    {
        return 25;
    }

    public function create(Attempt $attempt, Order $order): void
    {
        $entity = $this->brands()[(string) $attempt->brand] ?? null;

        if ($entity === null) {
            throw new PaymentException('No HyperPay entity for this card type');
        }

        $address = (array) $order->address;
        $names = preg_split('/\s+/u', trim((string) $order->customer_name), 2) ?: [''];
        $data = array_filter([
            'entityId' => $entity,
            'amount' => self::decimal($attempt->amount),
            'currency' => $attempt->currency,
            'paymentType' => 'DB',
            'merchantTransactionId' => $attempt->uuid,
            'customer.email' => filter_var($order->email, FILTER_VALIDATE_EMAIL) ? (string) $order->email : null,
            'customer.givenName' => mb_substr($names[0], 0, 48) ?: null,
            'customer.surname' => mb_substr($names[1] ?? $names[0], 0, 48) ?: null,
            'billing.street1' => mb_substr(trim(($address['street'] ?? '').' '.($address['district'] ?? '')), 0, 100) ?: null,
            'billing.city' => mb_substr((string) ($address['city'] ?? ''), 0, 80) ?: null,
            'billing.postcode' => (string) ($address['postal_code'] ?? '') ?: null,
            'billing.country' => $attempt->currency === 'SAR' ? 'SA' : null,
            'testMode' => $this->test() ? 'EXTERNAL' : null,
        ], fn ($v) => $v !== null && $v !== '');

        $response = $this->client()->asForm()->post($this->host().'/v1/checkouts', $data);
        $id = (string) $response->json('id', '');

        if (! $response->successful() || ! preg_match('/^[A-Za-z0-9.\-]{10,64}$/D', $id)) {
            throw new PaymentException('HyperPay refused the checkout ('.(string) $response->json('result.code', 'HTTP '.$response->status()).')');
        }

        $attempt->update(['remote_id' => $id]);
    }

    public function page(Attempt $attempt, Order $order): ?string
    {
        return view('qalam-payments::hyperpay', [
            'script' => $this->host().'/v1/paymentWidgets.js?checkoutId='.rawurlencode((string) $attempt->remote_id),
            'action' => $attempt->returnUrl(),
            'brands' => $attempt->brand === 'mada' ? 'MADA' : 'VISA MASTER',
            'locale' => app()->getLocale() === 'ar' ? 'ar' : 'en',
            'order' => $order,
            'amount' => \App\Core\Business\Currency::format($attempt->amount),
        ])->render();
    }

    public function verify(Attempt $attempt, array $hint = []): Verified
    {
        $entity = $this->brands()[(string) $attempt->brand] ?? null;

        if ($entity === null || ! preg_match('/^[A-Za-z0-9.\-]{10,64}$/D', (string) $attempt->remote_id)) {
            return Verified::failed();
        }

        $response = $this->client()->get($this->host().'/v1/checkouts/'.$attempt->remote_id.'/payment', ['entityId' => $entity]);
        $code = (string) $response->json('result.code', '');

        if ($code === '') {
            return Verified::pending();
        }

        $status = preg_match(self::PAID, $code) && ($this->test() || ! preg_match(self::TEST_ONLY, $code)) ? 'paid' : (preg_match(self::PENDING, $code) ? 'pending' : 'failed');
        $payment = (string) $response->json('id', '');

        return new Verified(
            $status,
            preg_match('/^\d{1,10}\.\d{2}$/D', (string) $response->json('amount', '')) ? self::minor($response->json('amount')) : -1,
            (string) $response->json('currency', ''),
            $this->reference('hyperpay:'.($payment !== '' ? $payment : $attempt->remote_id)),
            $payment !== '' ? $payment : null,
        );
    }

    public function refunds(): bool
    {
        return true;
    }

    public function refund(Attempt $attempt): ?string
    {
        $entity = $this->brands()[(string) $attempt->brand] ?? null;

        if ($entity === null || ! preg_match('/^[A-Za-z0-9.\-]{10,64}$/D', (string) $attempt->payment_id)) {
            return 'no payment id';
        }

        $response = $this->client()->asForm()->post($this->host().'/v1/payments/'.$attempt->payment_id, [
            'entityId' => $entity, 'amount' => self::decimal($attempt->amount), 'currency' => $attempt->currency, 'paymentType' => 'RF',
        ]);
        $code = (string) $response->json('result.code', '');

        return preg_match(self::PAID, $code) ? null : (string) ($response->json('result.description') ?: $code ?: 'HTTP '.$response->status());
    }

    public function testing(): bool
    {
        return $this->test();
    }

    private function test(): bool
    {
        return (bool) $this->plugin->setting('hyperpay_test', true);
    }

    private function host(): string
    {
        return $this->test() ? self::TEST : self::LIVE;
    }

    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http()->withToken((string) $this->plugin->secret('hyperpay_token'));
    }

    private static function entity(string $value): ?string
    {
        $value = strtolower(trim($value));

        return preg_match('/^[a-f0-9]{32}$/D', $value) ? $value : null;
    }
}
