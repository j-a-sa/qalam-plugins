<?php

namespace QalamPayments;

use Illuminate\Database\Eloquent\Model;

class Attempt extends Model
{
    protected $table = 'qalam_payments_attempts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    public function returnUrl(): string
    {
        return route('qalam-payments.return', ['uuid' => $this->uuid]);
    }
}
