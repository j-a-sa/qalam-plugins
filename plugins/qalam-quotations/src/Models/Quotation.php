<?php

namespace QalamQuotations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use QalamQuotations\Config;
use QalamQuotations\Support\Calculator;

class Quotation extends Model
{
    public const STATUSES = ['draft', 'sent', 'accepted', 'rejected', 'expired'];

    protected $table = 'qalam_quotations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'valid_until' => 'date',
            'sent_at' => 'datetime',
            'prices_include_vat' => 'boolean',
            'vat_rate' => 'float',
            'display' => 'array',
            'gross' => 'integer',
            'discount' => 'integer',
            'subtotal' => 'integer',
            'vat' => 'integer',
            'total' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Quotation $q) {
            $config = Config::get();
            $q->issue_date ??= now()->toDateString();
            $q->valid_until ??= now()->parse($q->issue_date)->addDays(max(0, (int) $config['validity_days']))->toDateString();
            $q->status ??= 'draft';
            $q->vat_rate ??= \App\Core\Business\Vat::rate();
            $q->prices_include_vat ??= \App\Core\Business\Vat::inclusive();
            $q->created_by ??= auth()->id();

            if (blank($q->number)) {
                $q->number = static::nextNumber((int) now()->parse($q->issue_date)->format('Y'));
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class, 'quotation_id')->orderBy('sort')->orderBy('id');
    }

    public static function nextNumber(int $year): string
    {
        $prefix = Config::prefix().'-'.$year.'-';
        $last = static::query()->where('number', 'like', $prefix.'%')->pluck('number')
            ->map(fn (string $n) => (int) substr($n, strlen($prefix)))->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    public static function createWithNumber(array $attributes): self
    {
        for ($attempt = 0; ; $attempt++) {
            try {
                return DB::transaction(fn () => static::query()->create($attributes));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 4 || filled($attributes['number'] ?? null)) {
                    throw $e;
                }
            }
        }
    }

    public function recalculate(): void
    {
        $items = $this->items()->get();
        $result = Calculator::totals(
            $items->mapWithKeys(fn (QuotationItem $i) => [$i->id => $i->only(['quantity', 'unit_price', 'discount_percent', 'taxable'])])->all(),
            (float) $this->vat_rate,
            (bool) $this->prices_include_vat,
        );

        foreach ($items as $item) {
            $line = $result['lines'][$item->id];
            $item->forceFill(['line_discount' => $line['discount'], 'line_vat' => $line['vat'], 'line_total' => $line['total']])->saveQuietly();
        }

        $this->forceFill([
            'gross' => $result['gross'],
            'discount' => $result['discount'],
            'subtotal' => $result['subtotal'],
            'vat' => $result['vat'],
            'total' => $result['total'],
        ])->saveQuietly();
    }

    public function duplicate(): self
    {
        $copy = $this->replicate(['number', 'status', 'sent_at', 'issue_date', 'valid_until', 'created_by']);
        $copy->number = null;
        $copy->status = 'draft';
        $copy->save();

        foreach ($this->items as $item) {
            $copy->items()->create($item->replicate(['quotation_id'])->getAttributes());
        }

        $copy->recalculate();

        return $copy;
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->endOfDay()->isPast() && in_array($this->status, ['draft', 'sent'], true);
    }

    public function filename(): string
    {
        return 'quotation-'.preg_replace('/[^A-Za-z0-9\-]/', '', $this->number).'.pdf';
    }
}
