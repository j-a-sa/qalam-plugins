<?php

namespace QalamInventory\Filament\Resources\PurchaseOrders\Pages;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;
use QalamInventory\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use QalamInventory\Inventory;
use RuntimeException;

class ViewPurchaseOrder extends ViewRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected string $view = 'qalam-inventory::order';

    public function getTitle(): string
    {
        return $this->record->number.' · '.$this->record->supplier?->name;
    }

    public function lines(): Collection
    {
        return $this->record->lines()->with('item')->get();
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => PurchaseOrderResource::t($key);

        return [
            Action::make('place')->label($t('place'))->icon('heroicon-o-paper-airplane')
                ->visible(fn () => $this->record->isEditable())->requiresConfirmation()
                ->modalDescription(fn () => $this->record->supplier?->email ? $t('place_email').' '.$this->record->supplier->email : $t('place_no_email'))
                ->action(function () use ($t) {
                    try {
                        Inventory::place($this->record);
                    } catch (RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->title($t('placed'))->success()->send();
                }),
            Action::make('receive')->label($t('receive'))->icon('heroicon-o-inbox-arrow-down')->color('success')
                ->visible(fn () => $this->record->canReceive())
                ->fillForm(fn () => ['lines' => $this->record->lines()->get()->mapWithKeys(fn ($l) => [$l->id => $l->remaining()])->all()])
                ->schema(fn () => [
                    ...$this->record->lines()->with('item')->get()->filter(fn ($l) => $l->remaining() > 0)->map(fn ($l) => TextInput::make('lines.'.$l->id)
                        ->label($l->item->name.' ('.$t('remaining').': '.$l->remaining().')')->integer()->minValue(0)->maxValue($l->remaining())->required())->values()->all(),
                    TextInput::make('note')->label($t('note'))->maxLength(300),
                ])
                ->action(function (array $data) use ($t) {
                    try {
                        $count = Inventory::receive($this->record, (array) ($data['lines'] ?? []), $data['note'] ?? null);
                    } catch (RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->title(__('qalam-inventory::messages.received_count', ['count' => $count]))->success()->send();
                }),
            Action::make('cancel')->label($t('cancel_order'))->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn () => in_array($this->record->status, ['draft', 'ordered'], true))->requiresConfirmation()
                ->action(function () use ($t) {
                    $this->record->forceFill(['status' => 'cancelled'])->save();
                    Notification::make()->title($t('cancelled'))->success()->send();
                }),
            EditAction::make()->color('gray'),
        ];
    }
}
