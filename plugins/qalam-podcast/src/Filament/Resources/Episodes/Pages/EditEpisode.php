<?php

namespace QalamPodcast\Filament\Resources\Episodes\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use QalamPodcast\Filament\Resources\Episodes\EpisodeResource;

class EditEpisode extends EditRecord
{
    protected static string $resource = EpisodeResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return EpisodeResource::prepare($data);
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
