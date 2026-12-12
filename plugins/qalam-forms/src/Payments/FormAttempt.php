<?php

namespace QalamForms\Payments;

use QalamForms\Models\Submission;
use QalamPayments\Attempt;

/**
 * A checkout at the payment gateway for one form submission. It is a Qalam Payments attempt kept in
 * this plugin's own table, so the gateways create and verify it exactly as they do for store orders
 * while the store never sees it. Only loaded while Qalam Payments is active.
 */
class FormAttempt extends Attempt
{
    protected $table = 'qalam_forms_payments';

    public function returnUrl(): string
    {
        return route('qalam-forms.payment.return', ['uuid' => $this->uuid]);
    }

    public function submission(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }
}
