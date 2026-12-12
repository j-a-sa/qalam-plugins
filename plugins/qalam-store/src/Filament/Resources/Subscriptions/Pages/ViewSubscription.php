<?php

namespace QalamStore\Filament\Resources\Subscriptions\Pages;

use Filament\Resources\Pages\ViewRecord;
use QalamStore\Filament\Resources\Subscriptions\SubscriptionResource;

class ViewSubscription extends ViewRecord
{
    protected static string $resource = SubscriptionResource::class;

    public function getTitle(): string
    {
        return $this->record->number();
    }

    protected function getHeaderActions(): array
    {
        return array_map(fn ($action) => $action->record(fn () => $this->record)->after(fn () => $this->record->refresh()), SubscriptionResource::actions());
    }
}
