<?php

namespace QalamStore\Payments;

use QalamStore\Models\Order;
use Symfony\Component\HttpFoundation\Response;

interface Gateway
{
    public function id(): string;

    public function label(): string;

    public function description(): string;

    public function available(): bool;

    public function start(Order $order): ?Response;

    public function instructions(Order $order): string;
}
