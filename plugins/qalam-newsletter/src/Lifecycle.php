<?php

namespace QalamNewsletter;

use App\Plugins\PluginManager;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Models\Tag;
use Throwable;

/**
 * Subscriber events from the models: confirming, unsubscribing and tag changes. Unsubscribing stops
 * running automations at once; every event is queued for Mailchimp and the webhook when set up.
 */
final class Lifecycle
{
    public static function confirmed(Subscriber $subscriber): void
    {
        self::sync($subscriber, Sync::CONFIRMED);
    }

    public static function unsubscribed(Subscriber $subscriber): void
    {
        Automations::stop($subscriber);
        self::sync($subscriber, Sync::UNSUBSCRIBED);
    }

    public static function tagged(int $subscriberId, int $tagId, bool $added): void
    {
        $subscriber = Subscriber::query()->find($subscriberId);

        if (! $subscriber || $subscriber->status !== Subscriber::ACTIVE) {
            return;
        }

        $tag = (string) Tag::query()->whereKey($tagId)->value('name');
        self::sync($subscriber, $added ? Sync::TAG_ADDED : Sync::TAG_REMOVED, $tag);
    }

    private static function sync(Subscriber $subscriber, string $event, ?string $tag = null): void
    {
        try {
            $plugin = app(PluginManager::class)->instance('qalam-newsletter');
        } catch (Throwable) {
            return;
        }

        if ($plugin instanceof Plugin) {
            (new Sync($plugin))->queue($subscriber, $event, $tag);
        }
    }
}
