<?php

namespace QalamAbTesting\Filament\Resources\Tests\Pages;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use QalamAbTesting\Ab;
use QalamAbTesting\Filament\Resources\Tests\AbTestResource;
use QalamAbTesting\Models\AbTest;

class ViewAbTest extends ViewRecord
{
    protected static string $resource = AbTestResource::class;

    protected string $view = 'qalam-ab-testing::results';

    public function getTitle(): string
    {
        return (string) $this->record->name;
    }

    public function results(): array
    {
        return Ab::results($this->record);
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => AbTestResource::t($key);

        return [
            Action::make('start')->label(fn () => $this->record->status === 'stopped' ? $t('resume') : $t('start'))->icon('heroicon-o-play')->color('success')
                ->visible(fn () => $this->record->status !== 'running')->requiresConfirmation()
                ->modalDescription(fn () => AbTest::query()->where('status', 'running')->whereKeyNot($this->record->id)
                    ->where(fn ($q) => $q->whereIn('page_path', [$this->record->page_path, $this->record->variant_path])->orWhereIn('variant_path', [$this->record->page_path, $this->record->variant_path]))->exists()
                    ? $t('overlap') : $t('start_confirm'))
                ->action(function () use ($t) {
                    $this->record->update(['status' => 'running', 'started_at' => $this->record->started_at ?? now(), 'ended_at' => null, 'winner' => null]);
                    Notification::make()->title($t('started'))->success()->send();
                }),
            Action::make('stop')->label($t('stop'))->icon('heroicon-o-stop')->color('danger')
                ->visible(fn () => $this->record->status === 'running')
                ->schema([
                    Select::make('winner')->label($t('winner'))->options(['a' => $t('variant_a'), 'b' => $t('variant_b')])->placeholder($t('no_winner'))->native(false)
                        ->default(fn () => Ab::results($this->record)['significant'] ? Ab::results($this->record)['leader'] : null),
                ])
                ->action(function (array $data) use ($t) {
                    $this->record->update(['status' => 'stopped', 'ended_at' => now(), 'winner' => in_array($data['winner'] ?? null, ['a', 'b'], true) ? $data['winner'] : null]);
                    Notification::make()->title($t('stopped'))->success()->send();
                }),
            Action::make('reset')->label($t('reset'))->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(fn () => $this->record->visitors()->exists())->requiresConfirmation()->modalDescription($t('reset_confirm'))
                ->action(function () use ($t) {
                    $this->record->visitors()->delete();
                    $this->record->update(['started_at' => $this->record->status === 'running' ? now() : null]);
                    Notification::make()->title($t('reset_done'))->success()->send();
                }),
            EditAction::make()->color('gray'),
        ];
    }
}
