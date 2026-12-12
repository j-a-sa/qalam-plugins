<?php

namespace QalamStore\Payments;

use QalamStore\Models\Order;
use QalamStore\Plugin;
use Symfony\Component\HttpFoundation\Response;

class CashOnDelivery implements Gateway
{
    public function __construct(private Plugin $plugin) {}

    public function id(): string
    {
        return 'cod';
    }

    public function label(): string
    {
        return __('qalam-store::messages.method_cod');
    }

    public function description(): string
    {
        return __('qalam-store::messages.method_cod_help');
    }

    public function available(): bool
    {
        return (bool) $this->plugin->setting('cod_enabled', true);
    }

    public function start(Order $order): ?Response
    {
        return null;
    }

    public function instructions(Order $order): string
    {
        return $order->payment_status === 'paid' ? '' : '<p>'.e(__('qalam-store::messages.cod_instructions')).'</p>';
    }
}
