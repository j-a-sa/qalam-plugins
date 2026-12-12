<?php

namespace QalamForms\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Submission extends Model
{
    public const PAYMENT_STATUSES = ['pending', 'paid', 'failed', 'refunded'];

    protected $table = 'qalam_forms_submissions';

    protected $fillable = ['form_id', 'data', 'page_url', 'ip_hash', 'user_agent', 'read_at', 'payment_status', 'amount', 'currency', 'payment_reference', 'paid_at', 'token', 'locale'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
            'paid_at' => 'datetime',
            'amount' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (Submission $submission) => \Illuminate\Support\Facades\Storage::disk('local')->delete($submission->files()));
    }

    /** Paths of the files attached to this submission. */
    public function files(): array
    {
        return array_values(array_filter(array_map(fn ($item) => is_array($item) && is_string($item['file'] ?? null) && str_starts_with($item['file'], 'qalam-forms/') ? $item['file'] : null, (array) $this->data)));
    }

    public function paymentLabel(): string
    {
        return in_array($this->payment_status, self::PAYMENT_STATUSES, true) ? (string) __('qalam-forms::messages.payment_statuses.'.$this->payment_status) : '';
    }

    /** Checkouts at the payment gateway; only used while Qalam Payments is active. */
    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\QalamForms\Payments\FormAttempt::class);
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }
}
