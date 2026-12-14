<?php

namespace QalamHelpdesk\Filament\Resources\Tickets\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use QalamHelpdesk\Desk;
use QalamHelpdesk\Filament\Resources\Tickets\TicketResource;
use QalamHelpdesk\Models\Message;
use QalamHelpdesk\Models\Ticket;

class ViewTicket extends ViewRecord
{
    protected static string $resource = TicketResource::class;

    protected string $view = 'qalam-helpdesk::admin-ticket';

    public function getTitle(): string
    {
        return (string) $this->record->subject;
    }

    public function thread(): \Illuminate\Support\Collection
    {
        return $this->record->messages()->with('user:id,name')->get();
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-helpdesk::messages.'.$key);

        return [
            Action::make('reply')->label($t('reply'))->icon('heroicon-o-paper-airplane')
                ->schema([
                    Textarea::make('body')->label($t('reply'))->required()->rows(7)->maxLength(Desk::BODY_MAX),
                    Toggle::make('internal')->label($t('internal'))->helperText($t('internal_help'))->live(),
                    Select::make('status')->label($t('status_after'))->options(Ticket::statuses())->default('answered')->required()
                        ->visible(fn (Get $get) => ! $get('internal')),
                    FileUpload::make('file')->label($t('file'))->disk(Message::DISK)->directory('qalam-helpdesk/'.now()->format('Y/m'))->visibility('private')
                        ->storeFileNamesIn('file_name')->maxSize(Desk::FILE_MAX_KB)->acceptedFileTypes(['application/pdf', 'image/png', 'image/jpeg', 'image/webp']),
                ])
                ->action(function (array $data) use ($t) {
                    Desk::staffReply($this->record, auth()->user(), trim($data['body']), (bool) ($data['internal'] ?? false), (string) ($data['status'] ?? 'answered'), $data['file'] ?? null, isset($data['file_name']) ? mb_substr((string) $data['file_name'], 0, 150) : null);
                    Notification::make()->title($data['internal'] ?? false ? $t('note_saved') : $t('reply_sent'))->success()->send();
                    $this->record->refresh();
                }),
            Action::make('manage')->label($t('manage'))->icon('heroicon-o-adjustments-horizontal')->color('gray')
                ->fillForm(fn () => $this->record->only(['status', 'priority', 'category', 'assigned_to']))
                ->schema([
                    Select::make('status')->label($t('status'))->options(Ticket::statuses())->required(),
                    Select::make('priority')->label($t('priority'))->options(Ticket::priorities())->required(),
                    Select::make('category')->label($t('category'))->options(fn () => array_combine(Desk::categories(), Desk::categories()) ?: [])->placeholder('—'),
                    Select::make('assigned_to')->label($t('assigned'))->options(fn () => TicketResource::agents())->placeholder('—'),
                ])
                ->action(function (array $data) use ($t) {
                    $this->record->update([
                        'status' => $data['status'], 'priority' => $data['priority'],
                        'category' => in_array($data['category'] ?? null, Desk::categories(), true) ? $data['category'] : $this->record->category,
                        'assigned_to' => array_key_exists((int) ($data['assigned_to'] ?? 0), TicketResource::agents()) ? (int) $data['assigned_to'] : null,
                    ]);
                    Notification::make()->title($t('saved'))->success()->send();
                }),
            Action::make('email')->label($t('email_customer'))->icon('heroicon-o-envelope')->color('gray')
                ->url(fn () => 'mailto:'.rawurlencode((string) $this->record->email)),
            DeleteAction::make(),
        ];
    }
}
