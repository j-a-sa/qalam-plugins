<?php

namespace QalamPayments\Providers;

use Illuminate\Http\Client\ConnectionException;
use QalamPayments\Attempt;
use QalamPayments\PaymentException;
use QalamPayments\PaymentPending;
use QalamPayments\Verified;
use QalamStore\Models\Order;

/**
 * Tap charges with source src_all: Tap's hosted page offers every method enabled on the account. With saved
 * cards on, a subscription's first charge saves the card (save_card, 3-D Secure) and renewals are charged on it.
 */
class Tap extends Provider
{
    public const API = 'https://api.tap.company/v2';

    public function id(): string
    {
        return 'tap';
    }

    public function name(): string
    {
        return __('qalam-payments::messages.tap');
    }

    public function configured(): bool
    {
        return str_starts_with((string) $this->plugin->secret('tap_secret_key'), 'sk_');
    }

    public function create(Attempt $attempt, Order $order): void
    {
        $name = trim((string) $order->customer_name);
        $customer = ['first_name' => $name !== '' ? mb_substr($name, 0, 60) : 'Customer'];

        if (filter_var($order->email, FILTER_VALIDATE_EMAIL)) {
            $customer['email'] = (string) $order->email;
        }

        if (preg_match('/^0?(5\d{8})$/', (string) $order->phone, $m)) {
            $customer['phone'] = ['country_code' => '966', 'number' => $m[1]];
        }

        $save = $order->savesCard() && $this->savesCards() ? ['save_card' => true, 'threeDSecure' => true, 'customer_initiated' => true] : [];
        $response = $this->client()->post(self::API.'/charges', [
            'amount' => self::decimal($attempt->amount),
            'currency' => $attempt->currency,
            'customer' => $customer,
            'source' => ['id' => 'src_all'],
            'redirect' => ['url' => $attempt->returnUrl()],
            'post' => ['url' => route('qalam-payments.webhook', ['gateway' => 'tap'])],
            'reference' => ['transaction' => $attempt->uuid, 'order' => $order->number],
            'description' => __('qalam-payments::messages.description_order', ['number' => $order->number]),
            'metadata' => ['attempt' => $attempt->uuid],
        ] + $save);
        $id = (string) $response->json('id', '');
        $url = (string) $response->json('transaction.url', '');

        if (! $response->successful() || ! str_starts_with($id, 'chg_') || ! str_starts_with($url, 'https://')) {
            throw new PaymentException('Tap refused the charge (HTTP '.$response->status().')');
        }

        $attempt->update(['remote_id' => $id, 'url' => $url]);
    }

    /**
     * Reads the charge back from Tap. A saved card charge whose answer was lost has the attempt's uuid as its
     * remote id until Tap's webhook names the charge, which counts only when Tap reports this attempt on it.
     */
    public function verify(Attempt $attempt, array $hint = []): Verified
    {
        $known = preg_match('/^chg_[A-Za-z0-9]+$/D', (string) $attempt->remote_id) === 1;
        $hinted = is_string($hint['id'] ?? null) && preg_match('/^chg_[A-Za-z0-9]+$/D', $hint['id']) ? $hint['id'] : null;

        if (! $known && ($attempt->remote_id !== $attempt->uuid || $hinted === null)) {
            return $attempt->remote_id === $attempt->uuid ? Verified::pending() : Verified::failed();
        }

        $id = $known ? (string) $attempt->remote_id : $hinted;
        $response = $this->client()->get(self::API.'/charges/'.$id);

        if (! $response->successful() || (string) $response->json('id') !== $id) {
            return Verified::pending();
        }

        if (! $known) {
            if ((string) $response->json('reference.transaction', '') !== $attempt->uuid) {
                return Verified::pending();
            }

            Attempt::query()->whereKey($attempt->id)->update(['remote_id' => $id]);
            $attempt->remote_id = $id;
        }

        $live = $response->json('live_mode');
        $status = match (strtoupper((string) $response->json('status', ''))) {
            'CAPTURED' => $this->testing() || $live === true ? 'paid' : 'failed',
            'INITIATED', 'IN_PROGRESS' => 'pending',
            default => 'failed',
        };
        $card = [
            'card' => (string) $response->json('card.id', ''),
            'customer' => (string) $response->json('customer.id', ''),
            'agreement' => (string) $response->json('payment_agreement.id', ''),
        ];
        $saved = $status === 'paid' && $attempt->brand !== 'token' && str_starts_with($card['card'], 'card_') && str_starts_with($card['customer'], 'cus_') && $card['agreement'] !== '';

        return new Verified(
            $status,
            self::minor($response->json('amount')),
            (string) $response->json('currency', ''),
            $this->reference('tap:'.$attempt->remote_id),
            null,
            $saved ? $card : [],
        );
    }

    /** Off unless the owner turns it on: Tap enables saved cards per merchant account. */
    public function savesCards(): bool
    {
        return $this->configured() && (bool) $this->plugin->setting('tap_save_cards', false);
    }

    public function chargesSavedCards(): bool
    {
        return $this->configured();
    }

    /**
     * A merchant-initiated charge on the saved card: a one-time token made from the card and customer ids,
     * charged under the payment agreement Tap created on the first (3-D Secure) payment. The attempt's uuid is the
     * charge's idempotent reference, so Tap never makes a second charge for it.
     */
    public function charge(Attempt $attempt, Order $order, array $card): void
    {
        $cardId = (string) ($card['card'] ?? '');
        $customerId = (string) ($card['customer'] ?? '');
        $agreement = (string) ($card['agreement'] ?? '');

        if (! str_starts_with($cardId, 'card_') || ! str_starts_with($customerId, 'cus_') || $agreement === '') {
            throw new PaymentException('No Tap saved card');
        }

        try {
            $token = (string) $this->client()->post(self::API.'/tokens', ['saved_card' => ['card_id' => $cardId, 'customer_id' => $customerId]])->json('id', '');
        } catch (ConnectionException) {
            throw new PaymentException('Tap did not answer the saved card token request');
        }

        if (! str_starts_with($token, 'tok_')) {
            throw new PaymentException('Tap refused the saved card token');
        }

        $attempt->update(['remote_id' => $attempt->uuid]);

        try {
            $response = $this->client()->post(self::API.'/charges', [
                'amount' => self::decimal($attempt->amount),
                'currency' => $attempt->currency,
                'customer' => ['id' => $customerId],
                'source' => ['id' => $token],
                'payment_agreement' => ['id' => $agreement],
                'customer_initiated' => false,
                'threeDSecure' => false,
                'save_card' => false,
                'redirect' => ['url' => $attempt->returnUrl()],
                'post' => ['url' => route('qalam-payments.webhook', ['gateway' => 'tap'])],
                'reference' => ['transaction' => $attempt->uuid, 'order' => $order->number, 'idempotent' => $attempt->uuid],
                'description' => __('qalam-payments::messages.description_order', ['number' => $order->number]),
                'metadata' => ['attempt' => $attempt->uuid],
            ]);
        } catch (ConnectionException $e) {
            throw new PaymentPending('Tap did not answer the saved card charge: '.$e->getMessage());
        }

        $id = (string) $response->json('id', '');

        if ($response->serverError()) {
            throw new PaymentPending('Tap answered the saved card charge with HTTP '.$response->status());
        }

        if (! preg_match('/^chg_[A-Za-z0-9]+$/D', $id)) {
            throw new PaymentException('Tap refused the saved card charge (HTTP '.$response->status().')');
        }

        $attempt->update(['remote_id' => $id]);
    }

    public function forget(array $card): bool
    {
        $cardId = (string) ($card['card'] ?? '');
        $customerId = (string) ($card['customer'] ?? '');

        return preg_match('/^card_[A-Za-z0-9]+$/D', $cardId) === 1 && preg_match('/^cus_[A-Za-z0-9]+$/D', $customerId) === 1
            && $this->client()->delete(self::API.'/card/'.$customerId.'/'.$cardId)->successful();
    }

    public function refunds(): bool
    {
        return true;
    }

    public function refund(Attempt $attempt): ?string
    {
        $response = $this->client()->post(self::API.'/refunds', [
            'charge_id' => $attempt->remote_id,
            'amount' => self::decimal($attempt->amount),
            'currency' => $attempt->currency,
            'reason' => 'requested_by_customer',
            'reference' => ['merchant' => $attempt->uuid],
        ]);

        return $response->successful() && in_array(strtoupper((string) $response->json('status')), ['REFUNDED', 'PENDING', 'IN_PROGRESS'], true)
            ? null : (string) ($response->json('errors.0.description') ?: $response->json('status') ?: 'HTTP '.$response->status());
    }

    public function locate(array $payload): ?array
    {
        $id = $payload['id'] ?? null;

        if (! is_string($id) || ! preg_match('/^chg_[A-Za-z0-9]+$/D', $id)) {
            return null;
        }

        $attempt = $payload['reference']['transaction'] ?? null;

        return is_string($attempt) && preg_match('/^[0-9a-f-]{36}$/iD', $attempt) ? ['uuid' => $attempt, 'hint' => ['id' => $id]] : ['remote_id' => $id];
    }

    public function testing(): bool
    {
        return str_starts_with((string) $this->plugin->secret('tap_secret_key'), 'sk_test_');
    }

    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http()->withToken((string) $this->plugin->secret('tap_secret_key'));
    }
}
