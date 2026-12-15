<?php

namespace QalamAbTesting\Filament\Resources\Tests\Pages;

use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use QalamAbTesting\Filament\Resources\Tests\AbTestResource;

class EditAbTest extends EditRecord
{
    protected static string $resource = AbTestResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make()];
    }

    public function getSubheading(): ?string
    {
        return $this->record->status === 'running' ? AbTestResource::t('edit_running') : null;
    }

    protected function getRedirectUrl(): string
    {
        return AbTestResource::getUrl('view', ['record' => $this->record]);
    }
}
