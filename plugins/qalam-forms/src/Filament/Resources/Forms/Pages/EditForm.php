<?php

namespace QalamForms\Filament\Resources\Forms\Pages;

use Filament\Resources\Pages\EditRecord;
use QalamForms\Filament\Resources\Forms\FormResource;
use QalamForms\Models\Form;

class EditForm extends EditRecord
{
    protected static string $resource = FormResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach (Form::FORM_TEXTS as $column) {
            $data[$column] = (array) ($data[$column] ?? []);
        }

        $data['fields'] = array_values(array_map(function (array $field) {
            $field = Form::localizeField($field);
            $values = Form::options($field['options'] ?? null);

            // Option translations are edited as one line per option, in the order of the default-language options.
            $field['option_labels'] = collect((array) ($field['option_labels'] ?? []))
                ->map(fn ($labels) => implode("\n", array_map(fn (string $value) => (string) ($labels[$value] ?? ''), $values)))
                ->all();

            return $field;
        }, array_filter((array) ($data['fields'] ?? []), 'is_array')));

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $record = $this->getRecord();

        // Keep texts in languages the form doesn't show right now (e.g. a language that was switched off).
        foreach (Form::FORM_TEXTS as $column) {
            $data[$column] = array_replace((array) ($record->{$column} ?? []), (array) ($data[$column] ?? []));
        }

        // Fields keep their other translations too, matched by field key.
        $stored = collect((array) $record->fields)
            ->filter(fn ($field) => is_array($field) && filled($field['name'] ?? null))
            ->mapWithKeys(fn (array $field) => [(string) $field['name'] => Form::localizeField($field)]);

        $data['fields'] = array_values(array_map(function (array $field) use ($stored) {
            $old = (array) $stored->get((string) ($field['name'] ?? ''), []);

            foreach ([...array_values(Form::FIELD_TEXTS), 'option_labels'] as $key) {
                $field[$key] = array_replace((array) ($old[$key] ?? []), (array) ($field[$key] ?? []));
            }

            return $field;
        }, array_filter((array) ($data['fields'] ?? []), 'is_array')));

        return $data;
    }
}
