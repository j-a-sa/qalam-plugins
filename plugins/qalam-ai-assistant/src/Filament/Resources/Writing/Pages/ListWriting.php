<?php

namespace QalamAiAssistant\Filament\Resources\Writing\Pages;

use App\Models\Post;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use QalamAiAssistant\Ai;
use QalamAiAssistant\Filament\Resources\Writing\WritingResource;
use QalamAiAssistant\Tools;

class ListWriting extends ListRecords
{
    protected static string $resource = WritingResource::class;

    public function getSubheading(): ?string
    {
        return Ai::configured() ? null : __('qalam-ai-assistant::messages.no_key');
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-ai-assistant::messages.'.$key);

        return [
            Action::make('write')->label($t('write'))->icon('heroicon-o-sparkles')
                ->visible(fn () => Ai::configured() && auth()->user()->can('create', Post::class))
                ->modalWidth('2xl')
                ->schema([
                    TextInput::make('topic')->label($t('topic'))->required()->maxLength(300),
                    Textarea::make('points')->label($t('points'))->helperText($t('points_help'))->rows(4)->maxLength(3000),
                    Select::make('locale')->label($t('language'))->options(WritingResource::locales())->default(app()->getLocale())->required()->native(false),
                    Radio::make('length')->label($t('length'))->options(['short' => $t('short'), 'medium' => $t('medium'), 'long' => $t('long')])->default('medium')->inline(),
                ])
                ->action(function (array $data, Action $action) use ($t) {
                    $post = WritingResource::attempt(fn () => Tools::draft($data['topic'], (string) ($data['points'] ?? ''), $data['locale'], $data['length'], auth()->id()));
                    Notification::make()->title($t('drafted'))->body($t('drafted_help'))->success()->send();
                    $action->redirect(WritingResource::editUrl($post));
                }),
        ];
    }
}
