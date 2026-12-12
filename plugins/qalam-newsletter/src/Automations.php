<?php

namespace QalamNewsletter;

use QalamNewsletter\Models\Automation;
use QalamNewsletter\Models\AutomationRun;
use QalamNewsletter\Models\AutomationSend;
use QalamNewsletter\Models\AutomationStep;
use QalamNewsletter\Models\Subscriber;
use Throwable;

/**
 * The automation sweep, run every minute by the scheduler. Each subscriber has one progress row per
 * automation; a step is claimed in the sends table (unique per step and subscriber) before it is
 * mailed, so it goes out at most once even when two sweeps overlap or one dies half way.
 */
class Automations
{
    public const ENROL_LIMIT = 500;

    public function __construct(private Plugin $plugin) {}

    public function sweep(?int $budget = null): int
    {
        $budget ??= max(1, (int) $this->plugin->setting('per_minute', 5));
        $this->enrol();

        if ($budget <= 0) {
            return 0;
        }

        $sent = 0;
        $mailer = new Mailer($this->plugin);
        $runs = AutomationRun::query()
            ->where('status', AutomationRun::ACTIVE)
            ->where('next_at', '<=', now())
            ->whereHas('automation', fn ($a) => $a->where('status', Automation::ACTIVE))
            ->with(['automation.steps', 'subscriber'])
            ->orderBy('next_at')->orderBy('id')
            ->limit($budget * 4)
            ->get();

        foreach ($runs as $run) {
            if ($sent >= $budget) {
                break;
            }

            $sent += $this->advance($run, $mailer);
        }

        return $sent;
    }

    public function enrol(): int
    {
        $count = 0;

        foreach (Automation::query()->where('status', Automation::ACTIVE)->with('steps')->get() as $automation) {
            $first = $automation->steps->first();

            foreach ($automation->newcomers()->orderBy('id')->limit(self::ENROL_LIMIT)->pluck('id') as $id) {
                $count += AutomationRun::query()->insertOrIgnore([
                    'automation_id' => $automation->id,
                    'subscriber_id' => $id,
                    'step' => 0,
                    'status' => AutomationRun::ACTIVE,
                    'next_at' => now()->addMinutes($first?->delayMinutes() ?? 0),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return $count;
    }

    public static function stop(Subscriber $subscriber): void
    {
        AutomationRun::query()->where('subscriber_id', $subscriber->id)->where('status', AutomationRun::ACTIVE)
            ->update(['status' => AutomationRun::STOPPED, 'next_at' => null, 'updated_at' => now()]);
    }

    private function advance(AutomationRun $run, Mailer $mailer): int
    {
        $subscriber = $run->subscriber;

        if (! $subscriber || $subscriber->status !== Subscriber::ACTIVE) {
            $run->forceFill(['status' => AutomationRun::STOPPED, 'next_at' => null])->save();

            return 0;
        }

        $steps = $run->automation->steps->values();
        $step = $steps->get($run->step);

        if (! $step instanceof AutomationStep) {
            $run->forceFill(['status' => AutomationRun::DONE, 'next_at' => null])->save();

            return 0;
        }

        $claimed = AutomationSend::query()->insertOrIgnore(['step_id' => $step->id, 'subscriber_id' => $subscriber->id, 'ok' => false, 'created_at' => now()]) > 0;
        $sent = 0;

        if ($claimed) {
            $step->setRelation('automation', $run->automation);
            $error = null;

            try {
                $mailer->step($step, $subscriber);
            } catch (Throwable $e) {
                $error = mb_substr($e->getMessage(), 0, 255);
                report($e);
            }

            AutomationSend::query()->where('step_id', $step->id)->where('subscriber_id', $subscriber->id)->update(['ok' => $error === null, 'error' => $error]);
            $step->increment($error === null ? 'sent_count' : 'failed_count');
            $sent = 1;
        }

        $next = $steps->get($run->step + 1);
        AutomationRun::query()->whereKey($run->id)->where('step', $run->step)->update(array_filter([
            'step' => $run->step + 1,
            'last_sent_at' => $claimed ? now() : null,
            'status' => $next ? AutomationRun::ACTIVE : AutomationRun::DONE,
            'next_at' => $next ? now()->addMinutes($next->delayMinutes()) : null,
            'updated_at' => now(),
        ], fn ($value, string $key) => $value !== null || $key === 'next_at', ARRAY_FILTER_USE_BOTH));

        return $sent;
    }
}
