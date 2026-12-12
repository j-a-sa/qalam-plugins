<?php

namespace QalamStore\Payments;

use QalamStore\Models\Order;
use QalamStore\Plugin;
use QalamStore\Support\Money;
use Symfony\Component\HttpFoundation\Response;

class BankTransfer implements Gateway
{
    public function __construct(private Plugin $plugin) {}

    public function id(): string
    {
        return 'bank';
    }

    public function label(): string
    {
        return __('qalam-store::messages.method_bank');
    }

    public function description(): string
    {
        return __('qalam-store::messages.method_bank_help');
    }

    public function available(): bool
    {
        return (bool) $this->plugin->setting('bank_enabled', true) && trim((string) $this->plugin->setting('bank_iban')) !== '';
    }

    public function start(Order $order): ?Response
    {
        return null;
    }

    public function instructions(Order $order): string
    {
        if ($order->payment_status === 'paid') {
            return '';
        }

        return view('qalam-store::bank', [
            'bank' => (string) $this->plugin->setting('bank_name'),
            'holder' => (string) $this->plugin->setting('bank_holder'),
            'iban' => strtoupper(preg_replace('/\s+/', '', (string) $this->plugin->setting('bank_iban'))),
            'amount' => Money::format($order->total),
            'reference' => $order->number,
        ])->render();
    }
}
