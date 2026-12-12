<?php

namespace QalamStore\Filament\Resources\Orders\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use QalamStore\Filament\Resources\Orders\OrderResource;
use QalamStore\Models\Order;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    public array $loaded = [];

    protected function getHeaderActions(): array
    {
        return [
            Action::make('invoice')->label(__('qalam-store::messages.invoice'))->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => $this->record->url(), shouldOpenInNewTab: true),
            \QalamStore\Filament\Resources\Orders\OrderResource::refundAction()->after(fn () => $this->refreshFormData(['payment_status'])),
            ...\QalamStore\Shipping\ShipmentActions::make($this),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Order $record */
        $data = array_intersect_key($data, array_flip(['status', 'payment_status', 'payment_reference', 'admin_notes', 'tracking_carrier', 'tracking_number', 'tracking_url']));

        foreach (['status', 'payment_status'] as $field) {
            if (array_key_exists($field, $data) && array_key_exists($field, $this->loaded) && $data[$field] === $this->loaded[$field]) {
                unset($data[$field]);
            }
        }

        $fresh = DB::transaction(function () use ($record, $data) {
            $locked = Order::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $this->applyUpdate($locked, $data);

            return $locked;
        });

        $record->setRawAttributes($fresh->getAttributes(), true);
        $this->loaded = ['status' => $fresh->status, 'payment_status' => $fresh->payment_status];

        return $record;
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->loaded = array_intersect_key($data, array_flip(['status', 'payment_status']));

        return $data;
    }

    private function applyUpdate(Order $record, array $data): void
    {
        $wasCancelled = $record->status === 'cancelled';
        $status = $data['status'] ?? $record->status;

        if ($status === 'cancelled' && ($data['payment_status'] ?? null) === 'paid' && $record->payment_status !== 'paid') {
            unset($data['payment_status']);
            Notification::make()->title(__('qalam-store::messages.paid_cancelled'))->warning()->send();
        }

        if ($wasCancelled && $status !== 'cancelled' && ! $record->reserve()) {
            $data['status'] = 'cancelled';
            Notification::make()->title(__('qalam-store::messages.reopen_no_stock'))->danger()->send();
        }

        if (($data['payment_status'] ?? null) === 'paid' && ! $record->paid_at) {
            $data['paid_at'] = now();
        }

        $record->update($data);

        if (! $wasCancelled && $record->status === 'cancelled') {
            $record->restock();
        }
    }
}
