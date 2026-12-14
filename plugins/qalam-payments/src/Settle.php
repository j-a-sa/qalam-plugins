<?php

namespace QalamPayments;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use QalamStore\Models\Order;

/**
 * Applies a verified gateway result to the order. The order is marked paid only when the gateway
 * reports the payment as paid for exactly the amount and currency this attempt asked for, and that
 * amount is still what the order leaves to pay. A payment for an order the store already cancelled reserves the
 * stock again; when the stock is gone the order stays cancelled and staff are told to refund it.
 */
final class Settle
{
    public const FINAL = ['paid', 'mismatch', 'refunding', 'refunded'];

    public static function apply(Attempt $attempt, Verified $result): string
    {
        if (in_array($attempt->status, self::FINAL, true)) {
            return $attempt->status;
        }

        if ($result->status !== 'paid') {
            $status = $result->status === 'failed' ? 'failed' : 'pending';
            Attempt::query()->whereKey($attempt->id)->whereNotIn('status', self::FINAL)->update(['status' => $status]);

            return $status;
        }

        return DB::transaction(function () use ($attempt, $result) {
            $attempt = Attempt::query()->whereKey($attempt->id)->lockForUpdate()->first();
            $order = Order::query()->whereKey($attempt?->order_id)->lockForUpdate()->first();

            if (! $attempt || ! $order) {
                return 'failed';
            }

            if (in_array($attempt->status, self::FINAL, true)) {
                return $attempt->status;
            }

            $reference = mb_substr($result->reference, 0, 120);

            if ($result->amount !== (int) $attempt->amount || strtoupper($result->currency) !== $attempt->currency || (int) $attempt->amount !== $order->due()) {
                $attempt->update(['status' => 'mismatch']);
                self::note($order, __('qalam-payments::messages.note_mismatch', ['reference' => $reference]));
                Log::warning('Payment amount or currency does not match the order', ['order' => $order->number, 'gateway' => $attempt->gateway]);

                return 'mismatch';
            }

            $attempt->update(['status' => 'paid', 'payment_id' => $result->paymentId !== null && $result->paymentId !== '' ? mb_substr($result->paymentId, 0, 120) : $attempt->payment_id]);

            if ($order->payment_status !== 'unpaid') {
                self::note($order, __('qalam-payments::messages.note_duplicate', ['reference' => $reference]));

                return 'paid';
            }

            $status = $order->status;

            if ($status === 'cancelled') {
                if ($order->load('items')->reserve()) {
                    $status = 'processing';
                    self::note($order, __('qalam-payments::messages.note_reopened', ['reference' => $reference]));
                } else {
                    self::note($order, __('qalam-payments::messages.note_paid_after_cancel', ['reference' => $reference]));
                }
            } elseif ($status === 'pending') {
                $status = 'processing';
            }

            $order->update(['payment_status' => 'paid', 'paid_at' => now(), 'payment_reference' => $reference, 'status' => $status]);

            if ($status !== 'cancelled' && $result->card !== [] && $order->savesCard() && class_exists(\QalamStore\Subscriptions\Billing::class)) {
                \QalamStore\Subscriptions\Billing::rememberCard($order, $attempt->gateway, $result->card);
            }

            return 'paid';
        });
    }

    private static function note(Order $order, string $text): void
    {
        $notes = trim(trim((string) $order->admin_notes)."\n".$text);
        $order->forceFill(['admin_notes' => mb_substr($notes, -1000)])->saveQuietly();
    }
}
