<?php

namespace QalamInvoice\Models;

use Illuminate\Database\Eloquent\Model;
use QalamInvoice\Zatca\Certificate;
use QalamInvoice\Zatca\Xml;
use Throwable;

class Egs extends Model
{
    protected $table = 'qalam_invoice_egs';

    protected $guarded = ['id'];

    protected $hidden = ['private_key', 'compliance_secret', 'production_secret'];

    protected function casts(): array
    {
        return [
            'private_key' => 'encrypted',
            'compliance_secret' => 'encrypted',
            'production_secret' => 'encrypted',
            'expires_at' => 'datetime',
            'onboarded_at' => 'datetime',
            'icv' => 'integer',
            'checks' => 'array',
        ];
    }

    public static function for(string $environment): ?self
    {
        return static::query()->where('environment', $environment)->first();
    }

    public function ready(): bool
    {
        return filled($this->production_token) && filled($this->production_secret) && filled($this->private_key)
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function productionCertificate(): ?Certificate
    {
        return $this->certificate($this->production_token);
    }

    public function complianceCertificate(): ?Certificate
    {
        return $this->certificate($this->compliance_token);
    }

    public function previousHash(): string
    {
        return $this->last_hash ?: Xml::INITIAL_PIH;
    }

    private function certificate(?string $token): ?Certificate
    {
        if (blank($token)) {
            return null;
        }

        try {
            return Certificate::fromToken($token);
        } catch (Throwable) {
            return null;
        }
    }
}
