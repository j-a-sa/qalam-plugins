<?php

namespace QalamNewsletter\Filament\Resources\Subscribers\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamNewsletter\Filament\Resources\Subscribers\SubscriberResource;

class CreateSubscriber extends CreateRecord
{
    protected static string $resource = SubscriberResource::class;
}
