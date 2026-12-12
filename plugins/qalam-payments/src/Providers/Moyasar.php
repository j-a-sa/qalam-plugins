<?php

namespace QalamPayments\Providers;

use Illuminate\Http\Client\ConnectionException;
use QalamPayments\Attempt;
use QalamPayments\PaymentException;
use QalamPayments\PaymentPending;
use QalamPayments\Verified;
use QalamStore\Models\Order;

/**
 * Moyasar invoices: a hosted payment page for mada, Visa, Mastercard and Apple Pay. A subscription order,
 * when the publishable key is set, is paid on the site with Moyasar's payment form instead (an attempt whose
 * remote id is its own uuid), which saves the card as a token after 3-D Secure; renewals charge that token
 * (brand "token") with the attempt's uuid as the payment's given_id, so the payment can always be read back.
 */
class Moyasar extends Provider
{
    public const API = 'https://api.moyasar.com/v1';

    public const FORM = 'https://cdn.moyasar.com/mpf/1.14.0/moyasar';

    private const ID = '/^[0-9a-f-]{36}$/iD';

    public function id(): string
    {
        return 'moyasar';
    }

    public function name(): string
    {
        return __('qalam-payments::messages.moyasar');
    }

    public function configured(): bool
    {
        return str_starts_with((string) $this->plugin->secret('moyasar_secret_key'), 'sk_');
    }

    public function savesCards(): bool
    {
        return $this->configured() && str_starts_with($this->publishableKey(), 'pk_');
    }

    public function chargesSavedCards(): bool
    {
        return $this->configured();
    }

    public function create(Attempt $attempt, Order $order): void
    {
        if ($order->savesCard() && $this->savesCards()) {
            $attempt->update(['remote_id' => $attempt->uuid]);

            return;
        }

        $response = $this->client()->post(self::API.'/invoices', [
            'amount' => $attempt->amount,
            'currency' => $attempt->currency,
            'description' => __('qalam-payments::messages.description_order', ['number' => $order->number]),
            'success_url' => $attempt->returnUrl(),
            'back_url' => $attempt->returnUrl(),
            'expired_at' => now()->addMinutes($this->lifetime() + 10)->toIso8601String(),
            'callback_url' => route('qalam-payments.webhook', ['gateway' => 'moyasar']),
        ]);
        $id = (string) $response->json('id', '');
        $url = (string) $response->json('url', '');

        if (! $response->successful() || $id === '' || ! str_starts_with($url, 'https://')) {
            throw new PaymentException('Moyasar refused the invoice (HTTP '.$response->status().')');
        }

        $attempt->update(['remote_id' => $id, 'url' => $url]);
    }

    public function page(Attempt $attempt, Order $order): ?string
    {
        if (! self::isForm($attempt)) {
            return null;
        }

        return view('qalam-payments::moyasar', [
            'form' => self::FORM,
            'order' => $order,
            'amount' => \App\Core\Business\Currency::format($attempt->amount),
            'config' => [
                'element' => '.mysr-form',
                'amount' => (int) $attempt->amount,
                'currency' => $attempt->currency,
                'description' => __('qalam-payments::messages.description_order', ['number' => $order->number]),
                'publishable_api_key' => $this->publishableKey(),
                'callback_url' => $attempt->returnUrl(),
                'language' => app()->getLocale() === 'ar' ? 'ar' : 'en',
                'methods' => ['creditcard'],
                'credit_card' => ['save_card' => true],
                'metadata' => ['attempt' => $attempt->uuid, 'order' => $order->number],
            ],
        ])->render();
    }

    public function verify(Attempt $attempt, array $hint = []): Verified
    {
        if ($attempt->brand === 'token' || self::isForm($attempt)) {
            return $this->verifyPayment($attempt, $hint);
        }

        if (! preg_match(self::ID, (string) $attempt->remote_id)) {
            return Verified::failed();
        }

        $response = $this->client()->get(self::API.'/invoices/'.$attempt->remote_id);

        if (! $response->successful() || (string) $response->json('id') !== $attempt->remote_id) {
            return Verified::pending();
        }

        $status = (string) $response->json('status', '');
        $payment = collect((array) $response->json('payments', []))->firstWhere('status', 'paid');

        return new Verified(
            match ($status) {
                'paid' => 'paid',
                'initiated', 'on_hold' => 'pending',
                default => 'failed',
            },
            is_int($response->json('amount')) ? $response->json('amount') : -1,
            (string) $response->json('currency', ''),
            $this->reference('moyasar:'.(is_array($payment) && filled($payment['id'] ?? null) ? $payment['id'] : $attempt->remote_id)),
            is_array($payment) && is_string($payment['id'] ?? null) ? $payment['id'] : null,
        );
    }

    /** A form attempt: paid on the site with Moyasar's form, so its remote id is its own uuid until a payment is known. */
    public static function isForm(Attempt $attempt): bool
    {
        return $attempt->brand !== 'token' && $attempt->remote_id !== null && $attempt->remote_id === $attempt->uuid;
    }

    /**
     * A payment made with the form or a saved token, read back from Moyasar. A form payment's id comes from the
     * shopper's return or the webhook, or else from Moyasar's payment search by this attempt's metadata; it
     * counts only when Moyasar reports this attempt in the payment's metadata.
     */
    private function verifyPayment(Attempt $attempt, array $hint): Verified
    {
        $form = $attempt->brand !== 'token';
        $hinted = is_string($hint['id'] ?? null) && preg_match(self::ID, $hint['id']) ? $hint['id'] : null;
        $id = $form ? ($hinted ?? (string) $attempt->payment_id) : (string) $attempt->remote_id;

        if (preg_match(self::ID, $id)) {
            $response = $this->client()->get(self::API.'/payments/'.$id);
            $payment = $response->successful() && (string) $response->json('id') === $id ? (array) $response->json() : [];
        } elseif ($form) {
            $payment = $this->search($attempt);
        } else {
            return Verified::pending();
        }

        $id = is_string($payment['id'] ?? null) ? $payment['id'] : '';

        if (! preg_match(self::ID, $id) || (string) data_get($payment, 'metadata.attempt', '') !== $attempt->uuid) {
            return Verified::pending();
        }

        if ($form && $attempt->payment_id !== $id) {
            Attempt::query()->whereKey($attempt->id)->update(['payment_id' => $id]);
        }

        $status = match ((string) ($payment['status'] ?? '')) {
            'paid', 'captured' => 'paid',
            'initiated', 'authorized' => 'pending',
            default => 'failed',
        };
        $token = (string) data_get($payment, 'source.token', '');

        return new Verified(
            $status,
            is_int($payment['amount'] ?? null) ? $payment['amount'] : -1,
            (string) ($payment['currency'] ?? ''),
            $this->reference('moyasar:'.$id),
            $id,
            $status === 'paid' && $form && preg_match('/^token_[A-Za-z0-9]+$/D', $token) ? ['token' => $token] : [],
        );
    }

    /** The attempt's payment found by its metadata, as Moyasar's payment list allows: a paid one first. */
    private function search(Attempt $attempt): array
    {
        $response = $this->client()->get(self::API.'/payments', ['metadata[attempt]' => $attempt->uuid]);

        if (! $response->successful()) {
            return [];
        }

        $payments = collect((array) $response->json('payments', []))
            ->filter(fn ($p) => is_array($p) && (string) data_get($p, 'metadata.attempt', '') === $attempt->uuid);

        return (array) ($payments->first(fn (array $p) => in_array($p['status'] ?? '', ['paid', 'captured'], true)) ?? $payments->first() ?? []);
    }

    /**
     * A merchant-initiated payment with the saved token: no 3-D Secure, as Moyasar documents for token payments.
     * The attempt's uuid is the payment's given_id, so the payment can be read back even when Moyasar's answer is lost.
     */
    public function charge(Attempt $attempt, Order $order, array $card): void
    {
        $token = (string) ($card['token'] ?? '');

        if (! preg_match('/^token_[A-Za-z0-9]+$/D', $token)) {
            throw new PaymentException('No Moyasar token');
        }

        $attempt->update(['remote_id' => $attempt->uuid]);

        try {
            $response = $this->client()->post(self::API.'/payments', [
                'given_id' => $attempt->uuid,
                'amount' => $attempt->amount,
                'currency' => $attempt->currency,
                'description' => __('qalam-payments::messages.description_order', ['number' => $order->number]),
                'callback_url' => $attempt->returnUrl(),
                'source' => ['type' => 'token', 'token' => $token],
                'metadata' => ['attempt' => $attempt->uuid, 'order' => $order->number],
            ]);
        } catch (ConnectionException $e) {
            throw new PaymentPending('Moyasar did not answer the token payment: '.$e->getMessage());
        }

        $id = (string) $response->json('id', '');

        if ($response->serverError()) {
            throw new PaymentPending('Moyasar answered the token payment with HTTP '.$response->status());
        }

        if (! preg_match(self::ID, $id)) {
            throw new PaymentException('Moyasar refused the token payment (HTTP '.$response->status().')');
        }

        $attempt->update(['remote_id' => $id]);
    }

    public function forget(array $card): bool
    {
        $token = (string) ($card['token'] ?? '');

        return preg_match('/^token_[A-Za-z0-9]+$/D', $token) === 1 && $this->client()->delete(self::API.'/tokens/'.$token)->successful();
    }

    public function locate(array $payload): ?array
    {
        $invoice = $payload['data']['invoice_id'] ?? $payload['invoice_id'] ?? null;

        if (is_string($invoice) && preg_match(self::ID, $invoice)) {
            return ['remote_id' => $invoice];
        }

        $attempt = $payload['data']['metadata']['attempt'] ?? null;
        $payment = $payload['data']['id'] ?? null;

        if (is_string($attempt) && preg_match(self::ID, $attempt)) {
            return ['uuid' => $attempt, 'hint' => ['id' => is_string($payment) ? $payment : '']];
        }

        $id = $payload['id'] ?? null;

        return is_string($id) && preg_match(self::ID, $id) ? ['remote_id' => $id] : null;
    }

    public function refunds(): bool
    {
        return true;
    }

    public function refund(Attempt $attempt): ?string
    {
        if (! preg_match(self::ID, (string) $attempt->payment_id)) {
            return 'no payment id';
        }

        $response = $this->client()->post(self::API.'/payments/'.$attempt->payment_id.'/refund', ['amount' => $attempt->amount]);

        return $response->successful() && in_array($response->json('status'), ['refunded', 'paid'], true) && (int) $response->json('refunded') >= $attempt->amount
            ? null : (string) ($response->json('message') ?: 'HTTP '.$response->status());
    }

    public function minimum(): int
    {
        return 100;
    }

    public function testing(): bool
    {
        return str_starts_with((string) $this->plugin->secret('moyasar_secret_key'), 'sk_test_');
    }

    private function publishableKey(): string
    {
        return trim((string) $this->plugin->setting('moyasar_publishable_key', ''));
    }

    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http()->withBasicAuth((string) $this->plugin->secret('moyasar_secret_key'), '');
    }
}
