<?php

namespace QalamNewsletter\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use QalamNewsletter\Lifecycle;

/**
 * The subscriber/tag link. Adding or removing a tag through the relation goes through this model,
 * so tag automations and the Mailchimp and webhook sync hear about it.
 */
class SubscriberTag extends Pivot
{
    public $timestamps = false;

    protected $table = 'qalam_newsletter_subscriber_tag';

    protected static function booted(): void
    {
        static::creating(function (SubscriberTag $link) {
            $link->created_at ??= now();
        });

        static::created(fn (SubscriberTag $link) => Lifecycle::tagged((int) $link->subscriber_id, (int) $link->tag_id, true));
        static::deleted(fn (SubscriberTag $link) => Lifecycle::tagged((int) $link->subscriber_id, (int) $link->tag_id, false));
    }
}
