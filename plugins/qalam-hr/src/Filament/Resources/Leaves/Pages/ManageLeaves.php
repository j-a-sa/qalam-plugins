<?php

namespace QalamHr\Filament\Resources\Leaves\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use QalamHr\Filament\Resources\Leaves\LeaveResource;

class ManageLeaves extends ManageRecords
{
    protected static string $resource = LeaveResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(LeaveResource::t('add_leave'))];
    }

    public function getSubheading(): ?string
    {
        return LeaveResource::t('leaves_intro');
    }
}
