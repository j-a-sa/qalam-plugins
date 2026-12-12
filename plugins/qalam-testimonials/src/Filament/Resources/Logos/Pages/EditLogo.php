<?php

namespace QalamTestimonials\Filament\Resources\Logos\Pages;

use Filament\Resources\Pages\EditRecord;
use QalamTestimonials\Filament\Resources\Logos\LogoResource;
use QalamTestimonials\Locales;

class EditLogo extends EditRecord
{
    protected static string $resource = LogoResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // A logo not migrated yet still shows its single name in the default language.
        $names = (array) ($data['names'] ?? []);

        if (trim((string) ($names[Locales::default()] ?? '')) === '' && trim((string) ($data['name'] ?? '')) !== '') {
            $names[Locales::default()] = $data['name'];
        }

        $data['names'] = $names;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Keep names in languages the form doesn't show right now (e.g. a language that was switched off).
        $data['names'] = array_replace((array) ($this->getRecord()->names ?? []), (array) ($data['names'] ?? []));

        return $data;
    }
}
