<?php

namespace QalamPodcast\Filament\Resources\Episodes\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamPodcast\Filament\Resources\Episodes\EpisodeResource;

class CreateEpisode extends CreateRecord
{
    protected static string $resource = EpisodeResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return EpisodeResource::prepare($data);
    }
}
