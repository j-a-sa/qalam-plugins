<?php

namespace QalamForms\Payments;

use QalamForms\Models\Submission;
use QalamStore\Models\Order;

/**
 * What the Qalam Payments gateways read about the payer: a store order shape that is never saved.
 * It carries the submission's reference, amount and contact details, and points back to the
 * submission's payment page instead of a store order page.
 */
class PayOrder extends Order
{
    private string $back = '';

    public static function for(Submission $submission, string $back): self
    {
        $contact = \QalamForms\Plugin::contact((array) $submission->data);
        $order = new self;
        $order->forceFill([
            'number' => 'F-'.$submission->id,
            'customer_name' => $contact['name'],
            'email' => $contact['email'],
            'phone' => $contact['phone'],
            'address' => [],
            'total' => (int) $submission->amount,
        ]);
        $order->back = $back;

        return $order;
    }

    public function url(): string
    {
        return $this->back;
    }

    public function save(array $options = []): bool
    {
        return false;
    }
}
