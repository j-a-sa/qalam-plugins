<?php

namespace QalamContracts\Models;

use App\Models\User;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class Contract extends Model
{
    public const STATUSES = ['draft', 'sent', 'signed', 'declined', 'cancelled'];

    public const EDITABLE = ['draft', 'sent'];

    protected $table = 'qalam_contracts';

    protected $guarded = ['id'];

    protected $hidden = ['access_key', 'signature'];

    protected function casts(): array
    {
        return [
            'access_key' => 'encrypted',
            'valid_until' => 'date',
            'sent_at' => 'datetime',
            'viewed_at' => 'datetime',
            'signed_at' => 'datetime',
            'declined_at' => 'datetime',
            'snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Contract $contract) {
            $contract->access_key ??= Str::random(40);
            $contract->status ??= 'draft';

            do {
                $reference = 'K-'.strtoupper(Str::random(8));
            } while (static::query()->where('reference', $reference)->exists());

            $contract->reference ??= $reference;
            $contract->number ??= self::nextNumber();
        });

        static::updating(function (Contract $contract) {
            if ($contract->getOriginal('status') === 'signed') {
                throw new LogicException('A signed contract cannot be changed.');
            }
        });

        static::deleting(function (Contract $contract) {
            if ($contract->getOriginal('status') === 'signed') {
                throw new LogicException('A signed contract cannot be deleted.');
            }
        });
    }

    public static function nextNumber(): string
    {
        $prefix = 'CT-'.now()->format('Y').'-';

        return DB::transaction(function () use ($prefix) {
            $last = static::query()->where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('id')->value('number');
            $next = $last ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;

            return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function opensWith(mixed $key): bool
    {
        return is_string($key) && $key !== '' && hash_equals((string) $this->access_key, $key);
    }

    public function link(?string $locale = null): string
    {
        $locale ??= $this->locale && Locales::isEnabled($this->locale) ? $this->locale : null;

        return Locales::url('/contract/'.$this->reference, $locale).'?k='.rawurlencode((string) $this->access_key);
    }

    public function pdfLink(): string
    {
        return route('qalam-contracts.pdf', $this->reference).'?k='.rawurlencode((string) $this->access_key);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->copy()->endOfDay()->isPast();
    }

    public function canBeSigned(): bool
    {
        return $this->status === 'sent' && ! $this->isExpired();
    }

    public function html(): string
    {
        $body = $this->status === 'signed' && is_array($this->snapshot) ? (string) ($this->snapshot['body'] ?? $this->body) : (string) $this->body;

        return (string) preg_replace('/<img\b[^>]*>/i', '', Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false]));
    }

    public function payload(): array
    {
        return [
            'number' => (string) $this->number,
            'title' => (string) $this->title,
            'client_name' => (string) $this->client_name,
            'client_email' => (string) $this->client_email,
            'client_company' => (string) $this->client_company,
            'body' => (string) $this->body,
            'valid_until' => $this->valid_until?->format('Y-m-d'),
            'signer_name' => (string) $this->signer_name,
            'signer_email' => (string) $this->signer_email,
            'signer_ip' => (string) $this->signer_ip,
            'signed_at' => $this->signed_at?->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'signature' => $this->signature ? hash('sha256', (string) $this->signature) : null,
        ];
    }

    public static function hashOf(array $payload): string
    {
        return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function fingerprint(): string
    {
        return self::hashOf($this->payload());
    }

    public function intact(): bool
    {
        if ($this->status !== 'signed' || ! is_string($this->signed_hash) || ! is_array($this->snapshot)) {
            return false;
        }

        return hash_equals($this->signed_hash, $this->fingerprint()) && hash_equals($this->signed_hash, self::hashOf($this->snapshot));
    }

    public static function statuses(): array
    {
        return collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('qalam-contracts::messages.status_'.$s)])->all();
    }
}
