<?php

namespace QalamPush\Filament\Resources\Messages\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamPush\Filament\Resources\Messages\MessageResource;
use QalamPush\Models\Subscription;

class ListMessages extends ListRecords
{
    protected static string $resource = MessageResource::class;

    public function getSubheading(): ?string
    {
        $count = Subscription::query()->count();

        return trans_choice('qalam-push::messages.subscriber_count', $count, ['count' => $count]);
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('qalam-push::messages.send_new'))->icon('heroicon-o-paper-airplane')];
    }
}
