<?php

namespace QalamNewsletter;

use QalamNewsletter\Models\Campaign;
use QalamNewsletter\Models\Delivery;
use QalamNewsletter\Models\Subscriber;
use Throwable;

class Sender
{
    public function __construct(private Plugin $plugin) {}

    public function start(Campaign $campaign): void
    {
        $campaign->forceFill([
            'status' => Campaign::SENDING,
            'started_at' => $campaign->started_at ?? now(),
            'scheduled_at' => null,
            'recipients' => $campaign->audience()->count(),
        ])->save();
    }

    public function tick(?int $budget = null): int
    {
        Campaign::query()->where('status', Campaign::SCHEDULED)->where('scheduled_at', '<=', now())->get()->each(fn (Campaign $c) => $this->start($c));

        $budget = max(1, $budget ?? (int) $this->plugin->setting('per_minute', 5));
        $sent = 0;
        $mailer = new Mailer($this->plugin);

        foreach (Campaign::query()->where('status', Campaign::SENDING)->orderBy('started_at')->get() as $campaign) {
            $batch = $campaign->audience()
                ->whereNotIn('id', Delivery::query()->select('subscriber_id')->where('campaign_id', $campaign->id))
                ->orderBy('id')
                ->limit($budget - $sent)
                ->get();

            foreach ($batch as $subscriber) {
                $this->deliver($mailer, $campaign, $subscriber);
                $sent++;
            }

            if ($batch->count() === 0 || ! $campaign->audience()->whereNotIn('id', Delivery::query()->select('subscriber_id')->where('campaign_id', $campaign->id))->exists()) {
                $campaign->forceFill(['status' => Campaign::SENT, 'sent_at' => now()])->save();
            }

            if ($sent >= $budget) {
                break;
            }
        }

        return $sent;
    }

    private function deliver(Mailer $mailer, Campaign $campaign, Subscriber $subscriber): void
    {
        $error = null;

        try {
            $mailer->campaign($campaign, $subscriber);
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 255);
            report($e);
        }

        Delivery::query()->create(['campaign_id' => $campaign->id, 'subscriber_id' => $subscriber->id, 'ok' => $error === null, 'error' => $error, 'created_at' => now()]);
        $campaign->increment($error === null ? 'sent_count' : 'failed_count');
    }
}
