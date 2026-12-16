<?php

namespace QalamContracts\Filament\Resources\Contracts\Pages;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use QalamContracts\Contracts;
use QalamContracts\Filament\Resources\Contracts\ContractResource;
use QalamContracts\Models\Contract;

class ViewContract extends ViewRecord
{
    protected static string $resource = ContractResource::class;

    protected string $view = 'qalam-contracts::admin';

    public function getTitle(): string
    {
        return $this->record->number.' · '.$this->record->title;
    }

    public function quotationUrl(): ?string
    {
        if (! $this->record->quotation_id || ! app(\App\Plugins\PluginManager::class)->isActive('qalam-quotations')) {
            return null;
        }

        $quotation = \QalamQuotations\Models\Quotation::query()->find($this->record->quotation_id);

        return $quotation ? \QalamQuotations\Filament\Resources\Quotations\QuotationResource::getUrl('edit', ['record' => $quotation]) : null;
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => ContractResource::t($key);

        return [
            Action::make('send')->label(fn () => $this->record->status === 'sent' ? $t('resend') : $t('send'))->icon('heroicon-o-paper-airplane')
                ->visible(fn () => $this->record->isEditable())
                ->requiresConfirmation()->modalDescription(fn () => $t('send_confirm').' '.$this->record->client_email)
                ->action(function () use ($t) {
                    Contracts::send($this->record);
                    $this->record->refresh();
                    Notification::make()->title($t('sent_done'))->success()->send();
                }),
            Action::make('pdf')->label($t('pdf'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => in_array($this->record->status, ['sent', 'signed', 'declined'], true))
                ->url(fn () => $this->record->pdfLink(), shouldOpenInNewTab: true),
            ActionGroup::make([
                EditAction::make()->visible(fn () => $this->record->isEditable()),
                Action::make('cancel')->label($t('cancel'))->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn () => $this->record->status === 'sent')->requiresConfirmation()
                    ->action(function () use ($t) {
                        $this->record->update(['status' => 'cancelled']);
                        Notification::make()->title($t('cancelled_done'))->success()->send();
                    }),
                Action::make('copy')->label($t('duplicate'))->icon('heroicon-o-document-duplicate')
                    ->action(function () {
                        $copy = Contract::query()->create($this->record->only(['title', 'client_name', 'client_email', 'client_company', 'client_phone', 'locale', 'quotation_id']) + [
                            'body' => (string) ($this->record->status === 'signed' ? ($this->record->snapshot['body'] ?? $this->record->body) : $this->record->body),
                            'valid_until' => now()->addDays(30),
                            'created_by' => auth()->id(),
                        ]);

                        return redirect(ContractResource::getUrl('edit', ['record' => $copy]));
                    }),
                DeleteAction::make()->visible(fn () => $this->record->status !== 'signed'),
            ])->label($t('more'))->icon('heroicon-o-ellipsis-vertical')->button()->color('gray'),
        ];
    }
}
