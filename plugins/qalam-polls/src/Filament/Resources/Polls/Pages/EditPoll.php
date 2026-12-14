<?php

namespace QalamPolls\Filament\Resources\Polls\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use QalamPolls\Filament\Resources\Polls\PollResource;

class EditPoll extends EditRecord
{
    protected static string $resource = PollResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('results')->label(__('qalam-polls::messages.view_results'))->icon('heroicon-o-chart-bar')->color('gray')
                ->url(fn () => PollResource::getUrl('results', ['record' => $this->record])),
            DeleteAction::make(),
        ];
    }
}
