<?php

namespace QalamNewsletter\Filament\Resources\Subscribers\Pages;

use Filament\Resources\Pages\EditRecord;
use QalamNewsletter\Filament\Resources\Subscribers\SubscriberResource;

class EditSubscriber extends EditRecord
{
    protected static string $resource = SubscriberResource::class;
}
