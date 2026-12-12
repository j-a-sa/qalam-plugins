<?php

namespace QalamMemberships\Models;

use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use QalamMemberships\Notifications\ResetPassword;
use QalamMemberships\Notifications\VerifyEmail;

class Member extends Authenticatable implements CanResetPasswordContract
{
    use CanResetPassword, Notifiable;

    protected $table = 'qalam_members';

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'email_verified_at' => 'datetime', 'expires_at' => 'datetime', 'last_login_at' => 'datetime', 'free_plans_used' => 'array'];
    }

    public static function statuses(): array
    {
        return collect(['pending', 'active', 'expired', 'suspended'])->mapWithKeys(fn ($s) => [$s => __('qalam-memberships::messages.status_'.$s)])->all();
    }

    /** Only a self sign-up (Accounts::register) starts unconfirmed; members staff or imports create are confirmed. */
    protected static function booted(): void
    {
        static::creating(function (self $member) {
            if (! array_key_exists('email_verified_at', $member->getAttributes())) {
                $member->email_verified_at = now();
            }
        });
    }

    public function isVerified(): bool
    {
        return $this->email_verified_at !== null;
    }

    /** Mail problems are reported, not shown: the member can ask for a new link by signing in. */
    public function sendVerification(): void
    {
        rescue(fn () => $this->notify(new VerifyEmail));
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function requestedPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'requested_plan_id');
    }

    /**
     * Approves the pending plan request. When $expectedPlanId is given (the plan staff saw
     * in the confirmation), nothing happens unless the request still names that plan.
     */
    public function approveRequest(?int $expectedPlanId = null): bool
    {
        if ($expectedPlanId !== null && (int) $this->requested_plan_id !== $expectedPlanId) {
            return false;
        }

        // A plan request never lifts a suspension; staff use "Activate" for that on purpose.
        if ($this->isSuspended()) {
            $this->forceFill(['requested_plan_id' => null])->save();

            return false;
        }

        $plan = $this->requested_plan_id ? Plan::query()->find($this->requested_plan_id) : null;

        if (! $plan) {
            $this->forceFill(['requested_plan_id' => null])->save();

            return false;
        }

        // Switching to a different plan starts a fresh period; renewing the same plan extends it.
        if ((int) $this->plan_id !== (int) $plan->id) {
            $this->forceFill(['expires_at' => null, 'status' => 'pending']);
        }

        $this->forceFill(['requested_plan_id' => null]);
        $this->activate($plan);

        return true;
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    /**
     * Activates the member on a plan. With $selfService (the member acting on their own
     * account) a suspended member stays suspended: only staff can lift a suspension.
     */
    public function activate(?Plan $plan = null, bool $selfService = false): void
    {
        if ($selfService && $this->isSuspended()) {
            return;
        }

        $plan ??= $this->plan;
        $start = $this->isActive() && $this->expires_at ? $this->expires_at : now();

        $used = array_values(array_map('intval', (array) ($this->free_plans_used ?? [])));

        if ($selfService && $plan?->is_free && (int) $plan->duration_days > 0 && ! in_array((int) $plan->id, $used, true)) {
            $used[] = (int) $plan->id;
        }

        $this->forceFill([
            'plan_id' => $plan?->id,
            'status' => 'active',
            'expires_at' => $plan?->duration_days ? $start->copy()->addDays($plan->duration_days) : null,
            'free_plans_used' => $used === [] ? null : $used,
        ])->save();

        \App\Plugins\Hooks::doAction('qalam-memberships.activated', $this);
    }

    public function hasUsedFreePlan(Plan $plan): bool
    {
        return in_array((int) $plan->id, array_map('intval', (array) ($this->free_plans_used ?? [])), true);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPassword($token));
    }
}
