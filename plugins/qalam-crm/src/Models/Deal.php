<?php

namespace QalamCrm\Models;

use App\Models\User;
use App\Plugins\Hooks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Deal extends Model
{
    public const STAGES = ['new', 'qualified', 'proposal', 'negotiation', 'won', 'lost'];

    public const OPEN = ['new', 'qualified', 'proposal', 'negotiation'];

    protected $table = 'qalam_crm_deals';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'expected_close' => 'date', 'closed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (Deal $deal) {
            if (! in_array($deal->stage, self::STAGES, true)) {
                $deal->stage = 'new';
            }

            if ($deal->isDirty('stage')) {
                $deal->closed_at = in_array($deal->stage, ['won', 'lost'], true) ? ($deal->closed_at ?? now()) : null;
            }

            if ($deal->contact_id && ! $deal->company_id) {
                $deal->company_id = Contact::query()->whereKey($deal->contact_id)->value('company_id');
            }
        });

        static::saved(function (Deal $deal) {
            if (! $deal->wasChanged('stage') && ! $deal->wasRecentlyCreated) {
                return;
            }

            $from = $deal->wasRecentlyCreated ? null : (string) $deal->getOriginal('stage');

            if ($deal->contact_id) {
                \QalamCrm\Crm::log($deal->contact_id, 'stage', __('qalam-crm::messages.log_stage', ['deal' => $deal->title, 'stage' => __('qalam-crm::messages.deal_'.$deal->stage)]), null, $deal->id, auth()->id());
            }

            Hooks::doAction('qalam-crm.deal_stage', $deal, $from);

            if ($deal->stage === 'won') {
                if ($deal->contact_id) {
                    Contact::query()->whereKey($deal->contact_id)->whereIn('stage', ['lead', 'prospect'])->update(['stage' => 'customer', 'updated_at' => now()]);
                }

                Hooks::doAction('qalam-crm.deal_won', $deal);
            }
        });
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->stage, self::OPEN, true);
    }

    public static function stages(): array
    {
        return collect(self::STAGES)->mapWithKeys(fn ($s) => [$s => __('qalam-crm::messages.deal_'.$s)])->all();
    }
}
