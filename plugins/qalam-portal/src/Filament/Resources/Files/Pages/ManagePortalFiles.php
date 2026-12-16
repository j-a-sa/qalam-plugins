<?php

namespace QalamPortal\Filament\Resources\Files\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use QalamPortal\Filament\Resources\Files\PortalFileResource;
use QalamPortal\Portal;

class ManagePortalFiles extends ManageRecords
{
    protected static string $resource = PortalFileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')->label(PortalFileResource::t('open_portal'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => Portal::url(), shouldOpenInNewTab: true),
            CreateAction::make()->label(PortalFileResource::t('share_file'))
                ->mutateDataUsing(fn (array $data) => PortalFileResource::withMeta($data + ['uploaded_by' => auth()->id()])),
        ];
    }

    public function getSubheading(): ?string
    {
        return PortalFileResource::t('files_intro');
    }
}
