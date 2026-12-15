<?php

namespace QalamCrm\Filament\Resources\Contacts\Pages;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;
use QalamCrm\Crm;
use QalamCrm\Filament\Resources\Contacts\ContactResource;
use QalamCrm\Filament\Resources\Deals\DealResource;
use QalamCrm\Models\Activity;
use QalamCrm\Models\Deal;
use QalamCrm\Models\Task;

class ViewContact extends ViewRecord
{
    protected static string $resource = ContactResource::class;

    protected string $view = 'qalam-crm::contact';

    public function getTitle(): string
    {
        return (string) $this->record->name;
    }

    public function timeline(): Collection
    {
        return $this->record->activities()->with(['user:id,name', 'deal:id,title'])->limit(200)->get();
    }

    public function deals(): Collection
    {
        return $this->record->deals()->get();
    }

    public function tasks(): Collection
    {
        return $this->record->tasks()->with('assignee:id,name')->limit(100)->get();
    }

    public function documents(): array
    {
        return Crm::documents($this->record);
    }

    public function dealUrl(Deal $deal): string
    {
        return DealResource::getUrl('edit', ['record' => $deal]);
    }

    public function completeTask(int $id): void
    {
        $task = Task::query()->where('contact_id', $this->record->id)->whereNull('done_at')->find($id);

        if ($task) {
            $task->update(['done_at' => now()]);
            Notification::make()->title(__('qalam-crm::messages.task_done'))->success()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-crm::messages.'.$key);

        return [
            Action::make('log')->label($t('log_activity'))->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->schema([
                    Select::make('kind')->label($t('kind'))->options(Activity::manualKinds())->default('note')->required()->selectablePlaceholder(false),
                    Textarea::make('body')->label($t('details'))->required()->rows(5)->maxLength(Crm::BODY_MAX),
                    Select::make('deal_id')->label($t('deal'))->options(fn () => $this->record->deals()->pluck('title', 'id')->all())->placeholder('—'),
                ])
                ->action(function (array $data) use ($t) {
                    $deal = isset($data['deal_id']) && $this->record->deals()->whereKey($data['deal_id'])->exists() ? (int) $data['deal_id'] : null;
                    Crm::log($this->record->id, $data['kind'], (string) $data['body'], null, $deal, auth()->id());
                    Notification::make()->title($t('logged'))->success()->send();
                }),
            Action::make('task')->label($t('add_task'))->icon('heroicon-o-clipboard-document-check')->color('gray')
                ->schema([
                    TextInput::make('title')->label($t('task_title'))->required()->maxLength(200),
                    DateTimePicker::make('due_at')->label($t('due_at'))->seconds(false)->native(false)->default(now()->addDay()->setTime(10, 0)),
                    Select::make('assigned_to')->label($t('assigned'))->options(fn () => Crm::team())->default(fn () => auth()->id())->placeholder('—'),
                    Textarea::make('notes')->label($t('notes'))->rows(3)->maxLength(5000),
                ])
                ->action(function (array $data) use ($t) {
                    Task::query()->create($data + ['contact_id' => $this->record->id]);
                    Notification::make()->title($t('task_added'))->success()->send();
                }),
            ActionGroup::make([
                Action::make('deal')->label($t('add_deal'))->icon('heroicon-o-banknotes')
                    ->schema([
                        TextInput::make('title')->label($t('deal_title'))->required()->maxLength(200)->default(fn () => $this->record->company?->name ?? $this->record->name),
                        TextInput::make('value')->label($t('value'))->numeric()->minValue(0)->maxValue(999999999999)->default(0),
                        Select::make('stage')->label($t('stage'))->options(Deal::stages())->default('new')->required()->selectablePlaceholder(false),
                        DatePicker::make('expected_close')->label($t('expected_close'))->native(false),
                    ])
                    ->action(function (array $data) use ($t) {
                        Deal::query()->create($data + ['contact_id' => $this->record->id, 'owner_id' => $this->record->owner_id ?? auth()->id()]);
                        Notification::make()->title($t('deal_added'))->success()->send();
                    }),
                Action::make('email')->label($t('send_email'))->icon('heroicon-o-envelope')
                    ->visible(fn () => filled($this->record->email))->url(fn () => 'mailto:'.rawurlencode((string) $this->record->email)),
                Action::make('whatsapp')->label($t('whatsapp'))->icon('heroicon-o-device-phone-mobile')
                    ->visible(fn () => filled($this->record->phone))->url(fn () => 'https://wa.me/'.ltrim((string) $this->record->phone, '+0'), shouldOpenInNewTab: true),
                EditAction::make(),
                DeleteAction::make(),
            ])->label($t('more'))->button()->color('gray'),
        ];
    }
}
