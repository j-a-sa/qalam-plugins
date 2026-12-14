<?php

namespace QalamJobs\Filament\Resources\Applications\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use QalamJobs\Filament\Resources\Applications\ApplicationResource;
use QalamJobs\Models\Application;

class ViewApplication extends ViewRecord
{
    protected static string $resource = ApplicationResource::class;

    protected string $view = 'qalam-jobs::application';

    public function mount(int|string $record): void
    {
        parent::mount($record);

        if ($this->record->status === 'new') {
            $this->record->forceFill(['status' => 'reviewing'])->save();
        }
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-jobs::messages.'.$key);

        return [
            Action::make('cv')->label($t('download_cv'))->icon('heroicon-o-document-arrow-down')
                ->visible(fn () => filled($this->record->cv_path))
                ->url(fn () => route('qalam-jobs.cv', $this->record->id)),
            Action::make('update')->label($t('update'))->icon('heroicon-o-pencil-square')->color('gray')
                ->fillForm(fn () => ['status' => $this->record->status, 'notes' => $this->record->notes])
                ->schema([
                    Select::make('status')->label($t('status'))->options(Application::statuses())->required(),
                    Textarea::make('notes')->label($t('notes'))->helperText($t('notes_help'))->rows(5)->maxLength(5000),
                ])
                ->action(function (array $data) use ($t) {
                    $this->record->update(['status' => $data['status'], 'notes' => $data['notes'] ?: null]);
                    Notification::make()->title($t('saved'))->success()->send();
                }),
            Action::make('email')->label($t('reply_email'))->icon('heroicon-o-envelope')->color('gray')
                ->url(fn () => 'mailto:'.rawurlencode((string) $this->record->email)),
            DeleteAction::make(),
        ];
    }
}
